<?php
/**
 * Shared helpers: statuses, tokens, uploads, design versions, review history.
 *
 * @package WooCommerce_Design_Approval
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WDA_Helpers {

	const STATUS_AWAITING  = 'awaiting-design';
	const STATUS_REVISION  = 'design-revision';
	const STATUS_APPROVED  = 'design-approved';
	const META_REQUIRES    = '_wda_requires_design_approval';
	const META_DESIGNS     = '_wda_design_versions';
	const META_HISTORY     = '_wda_review_history';
	const META_TOKEN_HASH  = '_wda_revision_token_hash';
	const META_TOKEN_EXP   = '_wda_revision_token_expiry';
	const META_LOCALE      = '_wda_customer_locale';
	const MAX_UPLOAD_BYTES = 10485760; // 10 MB.
	const TOKEN_TTL        = 1209600;  // 14 days, in seconds.

	/**
	 * Allowed design file extensions mapped to mime types.
	 *
	 * @return array<string,string>
	 */
	public static function allowed_mimes() {
		return array(
			'jpg'  => 'image/jpeg',
			'jpeg' => 'image/jpeg',
			'png'  => 'image/png',
			'gif'  => 'image/gif',
			'webp' => 'image/webp',
			'pdf'  => 'application/pdf',
		);
	}

	/**
	 * Pure check: is this filename extension allowed for a design upload?
	 *
	 * @param string $filename File name to check.
	 * @return bool
	 */
	public static function is_allowed_extension( $filename ) {
		$ext = strtolower( pathinfo( (string) $filename, PATHINFO_EXTENSION ) );
		return isset( self::allowed_mimes()[ $ext ] );
	}

	/**
	 * Allowed order-status transitions for the review workflow.
	 * Key: current status (without wc- prefix). Value: reachable statuses.
	 *
	 * @return array<string,string[]>
	 */
	public static function allowed_transitions() {
		return array(
			self::STATUS_AWAITING => array( self::STATUS_APPROVED, self::STATUS_REVISION, 'cancelled', 'on-hold' ),
			self::STATUS_REVISION => array( self::STATUS_AWAITING, 'cancelled', 'on-hold' ),
			self::STATUS_APPROVED => array( 'processing', 'completed', self::STATUS_REVISION ),
		);
	}

	/**
	 * Pure check: may an order move from one status to another in this workflow?
	 * Statuses outside the workflow map are not restricted by this plugin.
	 *
	 * @param string $from Current status slug.
	 * @param string $to   Target status slug.
	 * @return bool
	 */
	public static function can_transition( $from, $to ) {
		$map = self::allowed_transitions();
		if ( ! isset( $map[ $from ] ) ) {
			return true;
		}
		return in_array( $to, $map[ $from ], true );
	}

	/**
	 * Generate a fresh revision token. Only its hash is ever stored.
	 *
	 * @return string 64-character hex token.
	 */
	public static function make_token() {
		return bin2hex( random_bytes( 32 ) );
	}

	/**
	 * Hash a token for storage/comparison.
	 *
	 * @param string $token Plain token.
	 * @return string
	 */
	public static function hash_token( $token ) {
		return hash( 'sha256', (string) $token );
	}

	/**
	 * Pure check: does a presented token match the stored hash and expiry?
	 *
	 * @param string $stored_hash Hash stored in order meta.
	 * @param string $token       Token presented by the customer.
	 * @param int    $expiry      Unix timestamp when the token expires.
	 * @param int    $now         Current Unix timestamp.
	 * @return bool
	 */
	public static function token_is_valid( $stored_hash, $token, $expiry, $now ) {
		if ( '' === (string) $stored_hash || '' === (string) $token ) {
			return false;
		}
		if ( (int) $expiry <= (int) $now ) {
			return false;
		}
		return hash_equals( (string) $stored_hash, self::hash_token( $token ) );
	}

	/**
	 * Does a product (or its parent, for variations) require design approval?
	 *
	 * @param WC_Product|null $product Product object.
	 * @return bool
	 */
	public static function product_requires_approval( $product ) {
		if ( ! $product || ! is_a( $product, 'WC_Product' ) ) {
			return false;
		}
		$id = $product->get_parent_id() ? $product->get_parent_id() : $product->get_id();
		return 'yes' === get_post_meta( $id, self::META_REQUIRES, true );
	}

	/**
	 * Validate and store one uploaded design file through WordPress media handling.
	 *
	 * @param array $file One entry from $_FILES (already unslashed by caller).
	 * @return int|WP_Error Attachment ID on success.
	 */
	public static function handle_design_upload( $file ) {
		if ( ! is_array( $file ) || empty( $file['tmp_name'] ) || ! isset( $file['error'] ) ) {
			return new WP_Error( 'wda_no_file', __( 'Please choose a design file to upload.', 'woocommerce-design-approval' ) );
		}
		if ( UPLOAD_ERR_OK !== (int) $file['error'] ) {
			return new WP_Error( 'wda_upload_error', __( 'The design file could not be uploaded. Please try again.', 'woocommerce-design-approval' ) );
		}
		if ( empty( $file['size'] ) || (int) $file['size'] > self::MAX_UPLOAD_BYTES ) {
			return new WP_Error( 'wda_too_large', __( 'The design file is too large. Maximum size is 10 MB.', 'woocommerce-design-approval' ) );
		}
		$name = sanitize_file_name( $file['name'] ?? '' );
		if ( ! self::is_allowed_extension( $name ) ) {
			return new WP_Error( 'wda_bad_type', __( 'Only JPG, PNG, GIF, WebP or PDF design files are allowed.', 'woocommerce-design-approval' ) );
		}

		// Verify the real mime type, not just the extension.
		$check = wp_check_filetype_and_ext( $file['tmp_name'], $name, self::allowed_mimes() );
		if ( empty( $check['ext'] ) || empty( $check['type'] ) ) {
			return new WP_Error( 'wda_bad_mime', __( 'That file does not look like a valid image or PDF.', 'woocommerce-design-approval' ) );
		}

		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		$upload = wp_handle_upload(
			array(
				'name'     => $name,
				'type'     => $check['type'],
				'tmp_name' => $file['tmp_name'],
				'error'    => 0,
				'size'     => (int) $file['size'],
			),
			array(
				'test_form' => false,
				'mimes'     => self::allowed_mimes(),
			)
		);
		if ( ! empty( $upload['error'] ) ) {
			return new WP_Error( 'wda_handle_error', $upload['error'] );
		}

		$attachment_id = wp_insert_attachment(
			array(
				'post_mime_type' => $upload['type'],
				'post_title'     => sanitize_text_field( pathinfo( $name, PATHINFO_FILENAME ) ),
				'post_content'   => '',
				'post_status'    => 'private',
			),
			$upload['file']
		);
		if ( is_wp_error( $attachment_id ) || ! $attachment_id ) {
			return new WP_Error( 'wda_attachment_error', __( 'The design file could not be saved. Please try again.', 'woocommerce-design-approval' ) );
		}
		wp_update_attachment_metadata( $attachment_id, wp_generate_attachment_metadata( $attachment_id, $upload['file'] ) );
		return (int) $attachment_id;
	}

	/**
	 * All design versions recorded on an order.
	 *
	 * @param WC_Order $order Order object.
	 * @return array<int,array> List of version entries.
	 */
	public static function get_design_versions( $order ) {
		$versions = $order->get_meta( self::META_DESIGNS );
		return is_array( $versions ) ? $versions : array();
	}

	/**
	 * Append a design version to an order and point the order item at it.
	 *
	 * @param WC_Order $order         Order object.
	 * @param int      $item_id       Order item ID the design belongs to.
	 * @param int      $attachment_id Uploaded attachment ID.
	 * @param string   $uploaded_by   'customer' or 'admin'.
	 * @return array The stored version entry.
	 */
	public static function add_design_version( $order, $item_id, $attachment_id, $uploaded_by ) {
		$versions = self::get_design_versions( $order );
		$entry    = array(
			'version'       => count( $versions ) + 1,
			'item_id'       => (int) $item_id,
			'attachment_id' => (int) $attachment_id,
			'filename'      => sanitize_file_name( basename( (string) get_attached_file( $attachment_id ) ) ),
			'uploaded_by'   => sanitize_key( $uploaded_by ),
			'uploaded_at'   => current_time( 'mysql' ),
		);
		$versions[] = $entry;
		$order->update_meta_data( self::META_DESIGNS, $versions );

		$item = $order->get_item( $item_id );
		if ( $item ) {
			$item->update_meta_data( '_wda_design_attachment_id', (int) $attachment_id );
			$item->save();
		}
		$order->save();
		return $entry;
	}

	/**
	 * Append an entry to the order review history log.
	 *
	 * @param WC_Order $order  Order object.
	 * @param string   $action Action key (uploaded, approved, revision_requested, rejected, ...).
	 * @param string   $note   Optional note/reason.
	 * @param int      $version Design version the action refers to (0 if none).
	 */
	public static function add_history( $order, $action, $note = '', $version = 0 ) {
		$history   = $order->get_meta( self::META_HISTORY );
		$history   = is_array( $history ) ? $history : array();
		$user      = wp_get_current_user();
		$history[] = array(
			'action'  => sanitize_key( $action ),
			'note'    => sanitize_textarea_field( $note ),
			'version' => (int) $version,
			'user_id' => $user ? (int) $user->ID : 0,
			'user'    => $user && $user->ID ? $user->display_name : __( 'Customer', 'woocommerce-design-approval' ),
			'at'      => current_time( 'mysql' ),
		);
		$order->update_meta_data( self::META_HISTORY, $history );
		$order->save();
	}

	/**
	 * Order items that require design approval.
	 *
	 * @param WC_Order $order Order object.
	 * @return WC_Order_Item_Product[]
	 */
	public static function items_requiring_approval( $order ) {
		$items = array();
		foreach ( $order->get_items() as $item ) {
			if ( self::product_requires_approval( $item->get_product() ) ) {
				$items[] = $item;
			}
		}
		return $items;
	}

	/**
	 * Create a fresh revision token for an order and return the upload URL.
	 *
	 * @param WC_Order $order Order object.
	 * @return string Tokenized revision upload URL.
	 */
	public static function create_revision_link( $order ) {
		$token = self::make_token();
		$order->update_meta_data( self::META_TOKEN_HASH, self::hash_token( $token ) );
		$order->update_meta_data( self::META_TOKEN_EXP, time() + self::TOKEN_TTL );
		$order->save();
		return add_query_arg(
			array(
				'wda-revision' => $token,
				'order'        => $order->get_id(),
			),
			home_url( '/' )
		);
	}

	/**
	 * Invalidate any outstanding revision token for an order.
	 *
	 * @param WC_Order $order Order object.
	 */
	public static function clear_revision_token( $order ) {
		$order->delete_meta_data( self::META_TOKEN_HASH );
		$order->delete_meta_data( self::META_TOKEN_EXP );
		$order->save();
	}
}

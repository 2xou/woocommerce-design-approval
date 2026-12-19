<?php
/**
 * Customer revision upload page, reached through a secure tokenized link.
 *
 * URL shape: https://store.example/?wda-revision=TOKEN&order=123
 * The token is stored only as a SHA-256 hash, expires after 14 days,
 * and is single-use. No account is required.
 *
 * @package WooCommerce_Design_Approval
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WDA_Revision {

	public static function init() {
		add_filter( 'query_vars', array( __CLASS__, 'add_query_var' ) );
		add_action( 'template_redirect', array( __CLASS__, 'maybe_render_page' ) );
	}

	public static function add_query_var( $vars ) {
		$vars[] = 'wda-revision';
		return $vars;
	}

	/**
	 * Render/handle the revision upload page when the token is present.
	 */
	public static function maybe_render_page() {
		$token = get_query_var( 'wda-revision' );
		if ( ! $token ) {
			return;
		}
		$token    = sanitize_text_field( wp_unslash( $token ) );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the token itself is the credential; form posts are nonce-checked below.
		$order_id = isset( $_GET['order'] ) ? absint( $_GET['order'] ) : 0;
		$order    = $order_id ? wc_get_order( $order_id ) : null;

		$valid = $order && WDA_Helpers::token_is_valid(
			$order->get_meta( WDA_Helpers::META_TOKEN_HASH ),
			$token,
			(int) $order->get_meta( WDA_Helpers::META_TOKEN_EXP ),
			time()
		);

		$message = '';
		$error   = '';

		if ( $valid && 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
			if ( ! isset( $_POST['wda_revision_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['wda_revision_nonce'] ) ), 'wda_revision_upload' ) ) {
				$error = __( 'Security check failed. Please open the link from your email again.', 'woocommerce-design-approval' );
			} else {
				$result = self::process_upload( $order );
				if ( is_wp_error( $result ) ) {
					$error = $result->get_error_message();
				} else {
					$message = __( 'Thank you. Your revised design was uploaded and is waiting for review.', 'woocommerce-design-approval' );
					$valid   = false; // Token was consumed.
				}
			}
		}

		wp_enqueue_style( 'wda-frontend', WDA_PLUGIN_URL . 'assets/css/frontend.css', array(), WDA_VERSION );
		get_header();
		echo '<main class="wda-revision-page">';
		echo '<h1>' . esc_html__( 'Upload your design', 'woocommerce-design-approval' ) . '</h1>';
		if ( $message ) {
			echo '<p class="wda-success">' . esc_html( $message ) . '</p>';
		} elseif ( ! $order || ( ! $valid && '' === $error ) ) {
			echo '<p class="wda-error">' . esc_html__( 'This upload link is invalid or has expired. Please contact the store for a new link.', 'woocommerce-design-approval' ) . '</p>';
		} else {
			if ( $error ) {
				echo '<p class="wda-error">' . esc_html( $error ) . '</p>';
			}
			/* translators: %s: order number */
			echo '<p>' . esc_html( sprintf( __( 'Order #%s', 'woocommerce-design-approval' ), $order->get_order_number() ) ) . '</p>';
			$items = WDA_Helpers::items_requiring_approval( $order );
			echo '<form method="post" enctype="multipart/form-data" class="wda-revision-form">';
			wp_nonce_field( 'wda_revision_upload', 'wda_revision_nonce' );
			if ( count( $items ) > 1 ) {
				echo '<p><label for="wda-item">' . esc_html__( 'Which item is this design for?', 'woocommerce-design-approval' ) . '</label><br />';
				echo '<select id="wda-item" name="wda_item_id">';
				foreach ( $items as $item ) {
					echo '<option value="' . esc_attr( $item->get_id() ) . '">' . esc_html( $item->get_name() ) . '</option>';
				}
				echo '</select></p>';
			} elseif ( $items ) {
				echo '<input type="hidden" name="wda_item_id" value="' . esc_attr( $items[0]->get_id() ) . '" />';
			}
			echo '<p><label for="wda-file">' . esc_html__( 'Design file (JPG, PNG, GIF, WebP or PDF, max 10 MB)', 'woocommerce-design-approval' ) . '</label><br />';
			echo '<input type="file" id="wda-file" name="wda_design_file" required accept=".jpg,.jpeg,.png,.gif,.webp,.pdf,image/jpeg,image/png,image/gif,image/webp,application/pdf" /></p>';
			echo '<p><button type="submit">' . esc_html__( 'Upload design', 'woocommerce-design-approval' ) . '</button></p>';
			echo '</form>';
		}
		echo '</main>';
		get_footer();
		exit;
	}

	/**
	 * Validate and store the customer's revised design.
	 *
	 * @param WC_Order $order Order object.
	 * @return true|WP_Error
	 */
	private static function process_upload( $order ) {
		$items   = WDA_Helpers::items_requiring_approval( $order );
		$item_id = isset( $_POST['wda_item_id'] ) ? absint( $_POST['wda_item_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified by caller.
		$target  = null;
		foreach ( $items as $item ) {
			if ( (int) $item->get_id() === $item_id ) {
				$target = $item;
				break;
			}
		}
		if ( ! $target ) {
			return new WP_Error( 'wda_bad_item', __( 'Please choose which item this design is for.', 'woocommerce-design-approval' ) );
		}
		if ( empty( $_FILES['wda_design_file'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified by caller.
			return new WP_Error( 'wda_no_file', __( 'Please choose a design file to upload.', 'woocommerce-design-approval' ) );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- validated in handle_design_upload().
		$file   = wp_unslash( $_FILES['wda_design_file'] );
		$result = WDA_Helpers::handle_design_upload( $file );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$entry = WDA_Helpers::add_design_version( $order, $target->get_id(), $result, 'customer' );
		WDA_Helpers::add_history( $order, 'uploaded', '', $entry['version'] );
		WDA_Helpers::clear_revision_token( $order ); // Single use.
		$order->delete_meta_data( '_wda_review_completed' );
		$order->save();
		$order->update_status( WDA_Helpers::STATUS_AWAITING, __( 'Revised design uploaded by customer.', 'woocommerce-design-approval' ) );
		WDA_Emails::admin_design_uploaded( $order, $entry['version'] );
		return true;
	}
}

<?php
/**
 * Classic checkout design upload, order item meta, and post-order routing.
 *
 * Block checkout note: the upload fields below are classic-checkout only.
 * Orders placed through the Checkout block are still handled: after the
 * order is created the customer is emailed a secure upload link and the
 * order waits in "Awaiting design review". See README.
 *
 * @package WooCommerce_Design_Approval
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WDA_Cart_Checkout {

	/** @var bool Recursion guard for status changes. */
	private static $transitioning = false;

	public static function init() {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
		add_action( 'woocommerce_checkout_after_customer_details', array( __CLASS__, 'render_upload_fields' ) );
		add_action( 'woocommerce_after_checkout_validation', array( __CLASS__, 'validate_and_store_uploads' ), 10, 2 );
		add_action( 'woocommerce_checkout_create_order', array( __CLASS__, 'store_customer_locale' ) );
		add_action( 'woocommerce_checkout_create_order_line_item', array( __CLASS__, 'attach_design_to_line_item' ), 10, 4 );
		add_action( 'woocommerce_checkout_order_created', array( __CLASS__, 'route_new_order' ) );
		add_action( 'woocommerce_store_api_checkout_order_processed', array( __CLASS__, 'route_new_order' ) );
		add_action( 'woocommerce_order_status_changed', array( __CLASS__, 'maybe_route_after_payment' ), 10, 3 );
		add_filter( 'woocommerce_get_item_data', array( __CLASS__, 'cart_item_note' ), 10, 2 );
		// WooCommerce classic checkout submits via AJAX serialization, which
		// drops file inputs. Designs are therefore uploaded via AJAX as soon
		// as the customer picks a file, and stashed in the session.
		add_action( 'wp_ajax_wda_upload_design', array( __CLASS__, 'ajax_upload_design' ) );
		add_action( 'wp_ajax_nopriv_wda_upload_design', array( __CLASS__, 'ajax_upload_design' ) );
	}

	/**
	 * Cart items that require a design upload.
	 *
	 * @return array<string,array> Cart items keyed by cart item key.
	 */
	private static function cart_items_requiring_design() {
		$items = array();
		if ( ! function_exists( 'WC' ) || ! WC() || ! WC()->cart ) {
			return $items;
		}
		foreach ( WC()->cart->get_cart() as $key => $cart_item ) {
			if ( WDA_Helpers::product_requires_approval( $cart_item['data'] ) ) {
				$items[ $key ] = $cart_item;
			}
		}
		return $items;
	}

	public static function enqueue_assets() {
		if ( function_exists( 'is_checkout' ) && is_checkout() && self::cart_items_requiring_design() ) {
			wp_enqueue_script( 'wda-checkout', WDA_PLUGIN_URL . 'assets/js/checkout.js', array( 'jquery' ), WDA_VERSION, true );
			wp_localize_script(
				'wda-checkout',
				'wdaCheckout',
				array(
					'ajaxUrl'   => admin_url( 'admin-ajax.php' ),
					'nonce'     => wp_create_nonce( 'wda_upload_design' ),
					'uploading' => __( 'Uploading design…', 'woocommerce-design-approval' ),
					'uploaded'  => __( 'Design uploaded. You can place your order now.', 'woocommerce-design-approval' ),
					'failed'    => __( 'Upload failed. Please try a JPG, PNG, GIF, WebP or PDF file up to 10 MB.', 'woocommerce-design-approval' ),
				)
			);
			wp_enqueue_style( 'wda-frontend', WDA_PLUGIN_URL . 'assets/css/frontend.css', array(), WDA_VERSION );
		}
	}

	/**
	 * Note in cart/checkout review that a design upload is needed.
	 *
	 * @param array $item_data Existing item data rows.
	 * @param array $cart_item Cart item.
	 * @return array
	 */
	public static function cart_item_note( $item_data, $cart_item ) {
		if ( WDA_Helpers::product_requires_approval( $cart_item['data'] ) ) {
			$item_data[] = array(
				'key'   => __( 'Design', 'woocommerce-design-approval' ),
				'value' => __( 'Upload at checkout, reviewed before production', 'woocommerce-design-approval' ),
			);
		}
		return $item_data;
	}

	/**
	 * One file input per cart item that requires design approval.
	 */
	public static function render_upload_fields() {
		$items = self::cart_items_requiring_design();
		if ( ! $items ) {
			return;
		}
		$stashed = self::stashed_designs();
		echo '<div class="wda-design-uploads">';
		echo '<h3>' . esc_html__( 'Upload your design', 'woocommerce-design-approval' ) . '</h3>';
		echo '<p>' . esc_html__( 'These items are made from your design. Upload JPG, PNG, GIF, WebP or PDF files (max 10 MB). We review every design before production.', 'woocommerce-design-approval' ) . '</p>';
		foreach ( $items as $key => $cart_item ) {
			$product = $cart_item['data'];
			echo '<p class="form-row form-row-wide wda-design-field">';
			echo '<label for="wda-design-' . esc_attr( $key ) . '">' . esc_html( $product->get_name() ) . ' <abbr class="required" title="required">*</abbr></label>';
			if ( ! empty( $stashed[ $key ] ) ) {
				echo '<span class="wda-design-uploaded">' . esc_html__( 'Design uploaded:', 'woocommerce-design-approval' ) . ' ' . esc_html( basename( (string) get_attached_file( $stashed[ $key ] ) ) ) . '</span> ';
				echo '<span class="wda-design-replace">' . esc_html__( 'Choose a file to replace it, or leave empty to keep it.', 'woocommerce-design-approval' ) . '</span>';
			}
			echo '<input type="file" class="wda-design-input" data-cart-key="' . esc_attr( $key ) . '" id="wda-design-' . esc_attr( $key ) . '" name="wda_design[' . esc_attr( $key ) . ']" accept=".jpg,.jpeg,.png,.gif,.webp,.pdf,image/jpeg,image/png,image/gif,image/webp,application/pdf" />';
			echo ' <span class="wda-design-status" aria-live="polite"></span>';
			echo '</p>';
		}
		echo '</div>';
	}

	/**
	 * Designs already uploaded in this session, keyed by cart item key.
	 *
	 * @return array<string,int>
	 */
	private static function stashed_designs() {
		if ( ! WC() || ! WC()->session ) {
			return array();
		}
		$stashed = WC()->session->get( 'wda_designs' );
		return is_array( $stashed ) ? $stashed : array();
	}

	/**
	 * Normalize one nested $_FILES entry for a cart item key.
	 *
	 * @param string $key Cart item key.
	 * @return array|null
	 */
	private static function uploaded_file_for( $key ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce checkout nonce is verified by WooCommerce.
		if ( empty( $_FILES['wda_design']['name'][ $key ] ) ) {
			return null;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- validated in WDA_Helpers::handle_design_upload().
		return array(
			'name'     => wp_unslash( $_FILES['wda_design']['name'][ $key ] ),
			'type'     => isset( $_FILES['wda_design']['type'][ $key ] ) ? wp_unslash( $_FILES['wda_design']['type'][ $key ] ) : '',
			'tmp_name' => isset( $_FILES['wda_design']['tmp_name'][ $key ] ) ? wp_unslash( $_FILES['wda_design']['tmp_name'][ $key ] ) : '',
			'error'    => isset( $_FILES['wda_design']['error'][ $key ] ) ? (int) $_FILES['wda_design']['error'][ $key ] : UPLOAD_ERR_NO_FILE,
			'size'     => isset( $_FILES['wda_design']['size'][ $key ] ) ? (int) $_FILES['wda_design']['size'][ $key ] : 0,
		);
		// phpcs:enable
	}

	/**
	 * AJAX: upload one design file for one cart item and stash it in session.
	 * Guests are allowed (guest checkout), but the request must carry our
	 * nonce and reference a cart item that actually requires a design.
	 */
	public static function ajax_upload_design() {
		check_ajax_referer( 'wda_upload_design' );
		$key   = isset( $_POST['cart_key'] ) ? sanitize_text_field( wp_unslash( $_POST['cart_key'] ) ) : '';
		$items = self::cart_items_requiring_design();
		if ( ! $key || ! isset( $items[ $key ] ) ) {
			wp_send_json_error( array( 'message' => __( 'This cart item does not need a design upload.', 'woocommerce-design-approval' ) ), 400 );
		}
		if ( empty( $_FILES['wda_design_file'] ) ) {
			wp_send_json_error( array( 'message' => __( 'Please choose a design file to upload.', 'woocommerce-design-approval' ) ), 400 );
		}
		// Simple abuse guard: at most 10 design uploads per session.
		$count = WC() && WC()->session ? (int) WC()->session->get( 'wda_upload_count' ) : 0;
		if ( $count >= 10 ) {
			wp_send_json_error( array( 'message' => __( 'Too many uploads in this session. Please contact the store.', 'woocommerce-design-approval' ) ), 429 );
		}
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- validated in handle_design_upload().
		$result = WDA_Helpers::handle_design_upload( wp_unslash( $_FILES['wda_design_file'] ) );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ), 400 );
		}
		$stashed         = self::stashed_designs();
		$stashed[ $key ] = $result;
		if ( WC() && WC()->session ) {
			WC()->session->set( 'wda_designs', $stashed );
			WC()->session->set( 'wda_upload_count', $count + 1 );
		}
		wp_send_json_success(
			array(
				'filename' => basename( (string) get_attached_file( $result ) ),
			)
		);
	}

	/**
	 * Classic checkout validation: every design-required item needs a file.
	 * Uploaded files are stashed in the session so a failed checkout (for an
	 * unrelated reason) does not force the customer to upload again.
	 *
	 * @param array    $data   Posted checkout data.
	 * @param WP_Error $errors Validation errors.
	 */
	public static function validate_and_store_uploads( $data, $errors ) {
		$items = self::cart_items_requiring_design();
		if ( ! $items ) {
			return;
		}
		$stashed = self::stashed_designs();
		foreach ( $items as $key => $cart_item ) {
			$file = self::uploaded_file_for( $key );
			if ( $file ) {
				$result = WDA_Helpers::handle_design_upload( $file );
				if ( is_wp_error( $result ) ) {
					$errors->add( 'wda_design_' . $key, $result->get_error_message() );
				} else {
					$stashed[ $key ] = $result;
				}
			} elseif ( empty( $stashed[ $key ] ) ) {
				/* translators: %s: product name */
				$errors->add( 'wda_design_missing_' . $key, sprintf( __( 'Please upload your design for "%s".', 'woocommerce-design-approval' ), $cart_item['data']->get_name() ) );
			}
		}
		if ( WC() && WC()->session ) {
			WC()->session->set( 'wda_designs', $stashed );
		}
	}

	/**
	 * Remember the customer's locale so emails match their language.
	 *
	 * @param WC_Order $order Order being created.
	 */
	public static function store_customer_locale( $order ) {
		$order->update_meta_data( WDA_Helpers::META_LOCALE, get_locale() );
	}

	/**
	 * Attach the stashed design to the order line item.
	 *
	 * @param WC_Order_Item_Product $item          Order line item.
	 * @param string                $cart_item_key Cart item key.
	 * @param array                 $values        Cart item values.
	 * @param WC_Order              $order         Order object.
	 */
	public static function attach_design_to_line_item( $item, $cart_item_key, $values, $order ) {
		$stashed = self::stashed_designs();
		if ( ! empty( $stashed[ $cart_item_key ] ) ) {
			$item->update_meta_data( '_wda_design_attachment_id', (int) $stashed[ $cart_item_key ] );
		}
	}

	/**
	 * After order creation (classic or block checkout): record design
	 * versions, move the order into the review workflow, and email the
	 * customer an upload link for any design that is still missing.
	 *
	 * @param WC_Order $order New order.
	 */
	public static function route_new_order( $order ) {
		if ( ! $order || ! is_a( $order, 'WC_Order' ) ) {
			return;
		}
		$items = WDA_Helpers::items_requiring_approval( $order );
		if ( ! $items ) {
			return;
		}
		if ( ! $order->get_meta( WDA_Helpers::META_LOCALE ) ) {
			$order->update_meta_data( WDA_Helpers::META_LOCALE, get_locale() );
			$order->save();
		}

		$missing = false;
		foreach ( $items as $item ) {
			$attachment_id = (int) $item->get_meta( '_wda_design_attachment_id' );
			if ( $attachment_id ) {
				$already = false;
				foreach ( WDA_Helpers::get_design_versions( $order ) as $version ) {
					if ( (int) $version['attachment_id'] === $attachment_id ) {
						$already = true;
						break;
					}
				}
				if ( ! $already ) {
					$entry = WDA_Helpers::add_design_version( $order, $item->get_id(), $attachment_id, 'customer' );
					WDA_Helpers::add_history( $order, 'uploaded', '', $entry['version'] );
					WDA_Emails::admin_design_uploaded( $order, $entry['version'] );
				}
			} else {
				$missing = true;
			}
		}

		if ( $missing ) {
			$link = WDA_Helpers::create_revision_link( $order );
			WDA_Helpers::add_history( $order, 'upload_link_sent' );
			WDA_Emails::design_upload_needed( $order, $link );
		}

		if ( WC() && WC()->session ) {
			WC()->session->set( 'wda_designs', array() );
		}
		self::maybe_move_to_awaiting( $order );
	}

	/**
	 * When payment completes, orders with designs waiting move to review
	 * instead of straight to processing.
	 *
	 * @param int      $order_id   Order ID.
	 * @param string   $old_status Previous status.
	 * @param string   $new_status New status.
	 */
	public static function maybe_route_after_payment( $order_id, $old_status, $new_status ) {
		if ( self::$transitioning || ! in_array( $new_status, array( 'processing', 'on-hold' ), true ) ) {
			return;
		}
		$order = wc_get_order( $order_id );
		if ( $order && WDA_Helpers::items_requiring_approval( $order ) && ! $order->get_meta( '_wda_review_completed' ) ) {
			self::maybe_move_to_awaiting( $order );
		}
	}

	/**
	 * Move an order to "Awaiting design review" unless it is still pending
	 * payment or already in the review workflow/finished.
	 *
	 * @param WC_Order $order Order object.
	 */
	private static function maybe_move_to_awaiting( $order ) {
		$status = $order->get_status();
		if ( in_array( $status, array( 'pending', 'failed', 'cancelled', 'refunded', WDA_Helpers::STATUS_AWAITING, WDA_Helpers::STATUS_REVISION, WDA_Helpers::STATUS_APPROVED ), true ) ) {
			return;
		}
		self::$transitioning = true;
		$order->update_status( WDA_Helpers::STATUS_AWAITING, __( 'Design uploaded and waiting for review.', 'woocommerce-design-approval' ) );
		self::$transitioning = false;
	}
}

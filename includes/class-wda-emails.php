<?php
/**
 * Customer/admin notification emails, in the customer's locale when known.
 *
 * @package WooCommerce_Design_Approval
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WDA_Emails {

	/**
	 * Send a plain HTML email through the WooCommerce mailer (falls back to wp_mail).
	 *
	 * @param string $to      Recipient email.
	 * @param string $subject Subject line.
	 * @param string $body    HTML body paragraphs.
	 */
	private static function send( $to, $subject, $body ) {
		if ( ! is_email( $to ) ) {
			return;
		}
		$heading = esc_html( $subject );
		if ( function_exists( 'WC' ) && WC() && WC()->mailer() ) {
			$mailer  = WC()->mailer();
			$message = $mailer->wrap_message( $heading, $body );
			$mailer->send( $to, $subject, $message );
		} else {
			wp_mail( $to, $subject, $body, array( 'Content-Type: text/html; charset=UTF-8' ) );
		}
	}

	/**
	 * Run a callback in the customer's locale (stored at checkout), then restore.
	 *
	 * @param WC_Order $order    Order object.
	 * @param callable $callback Callback that composes and sends the email.
	 */
	private static function in_customer_locale( $order, $callback ) {
		$locale = $order->get_meta( WDA_Helpers::META_LOCALE );
		if ( $locale && function_exists( 'switch_to_locale' ) ) {
			switch_to_locale( sanitize_text_field( $locale ) );
			// Reload our translations for the switched locale.
			load_plugin_textdomain( 'woocommerce-design-approval', false, dirname( plugin_basename( WDA_PLUGIN_FILE ) ) . '/languages' );
			$callback();
			restore_previous_locale();
		} else {
			$callback();
		}
	}

	/**
	 * Tell the customer their design was approved.
	 *
	 * @param WC_Order $order Order object.
	 */
	public static function design_approved( $order ) {
		self::in_customer_locale(
			$order,
			function () use ( $order ) {
				/* translators: %s: order number */
				$subject = sprintf( __( 'Your design for order #%s was approved', 'woocommerce-design-approval' ), $order->get_order_number() );
				$body    = '<p>' . esc_html__( 'Good news: we reviewed your design and approved it. Your order will now move into production.', 'woocommerce-design-approval' ) . '</p>';
				self::send( $order->get_billing_email(), $subject, $body );
			}
		);
	}

	/**
	 * Tell the customer a revision is needed, with the secure upload link.
	 *
	 * @param WC_Order $order Order object.
	 * @param string   $note  Merchant note explaining what to change.
	 * @param string   $link  Tokenized revision upload URL.
	 */
	public static function revision_requested( $order, $note, $link ) {
		self::in_customer_locale(
			$order,
			function () use ( $order, $note, $link ) {
				/* translators: %s: order number */
				$subject = sprintf( __( 'A change is needed to your design for order #%s', 'woocommerce-design-approval' ), $order->get_order_number() );
				$body    = '<p>' . esc_html__( 'We reviewed your design and need a small change before production:', 'woocommerce-design-approval' ) . '</p>';
				if ( '' !== trim( $note ) ) {
					$body .= '<blockquote>' . esc_html( $note ) . '</blockquote>';
				}
				$body .= '<p><a href="' . esc_url( $link ) . '">' . esc_html__( 'Upload the revised design', 'woocommerce-design-approval' ) . '</a></p>';
				$body .= '<p>' . esc_html__( 'This link works without an account and expires in 14 days.', 'woocommerce-design-approval' ) . '</p>';
				self::send( $order->get_billing_email(), $subject, $body );
			}
		);
	}

	/**
	 * Ask the customer to upload a design (e.g. block checkout orders).
	 *
	 * @param WC_Order $order Order object.
	 * @param string   $link  Tokenized upload URL.
	 */
	public static function design_upload_needed( $order, $link ) {
		self::in_customer_locale(
			$order,
			function () use ( $order, $link ) {
				/* translators: %s: order number */
				$subject = sprintf( __( 'Please upload your design for order #%s', 'woocommerce-design-approval' ), $order->get_order_number() );
				$body    = '<p>' . esc_html__( 'Your order includes a custom product. Please upload your design so we can review it before production:', 'woocommerce-design-approval' ) . '</p>';
				$body   .= '<p><a href="' . esc_url( $link ) . '">' . esc_html__( 'Upload your design', 'woocommerce-design-approval' ) . '</a></p>';
				$body   .= '<p>' . esc_html__( 'This link works without an account and expires in 14 days.', 'woocommerce-design-approval' ) . '</p>';
				self::send( $order->get_billing_email(), $subject, $body );
			}
		);
	}

	/**
	 * Tell the customer their design was rejected and the order cancelled.
	 *
	 * @param WC_Order $order  Order object.
	 * @param string   $reason Rejection reason.
	 */
	public static function design_rejected( $order, $reason ) {
		self::in_customer_locale(
			$order,
			function () use ( $order, $reason ) {
				/* translators: %s: order number */
				$subject = sprintf( __( 'About your design for order #%s', 'woocommerce-design-approval' ), $order->get_order_number() );
				$body    = '<p>' . esc_html__( 'We are sorry, but we cannot produce the design you uploaded, so this order has been cancelled.', 'woocommerce-design-approval' ) . '</p>';
				if ( '' !== trim( $reason ) ) {
					$body .= '<blockquote>' . esc_html( $reason ) . '</blockquote>';
				}
				$body .= '<p>' . esc_html__( 'If you paid already, we will contact you about your refund. You are welcome to place a new order with a different design.', 'woocommerce-design-approval' ) . '</p>';
				self::send( $order->get_billing_email(), $subject, $body );
			}
		);
	}

	/**
	 * Notify the store admin that a (revised) design is waiting for review.
	 *
	 * @param WC_Order $order   Order object.
	 * @param int      $version Design version number.
	 */
	public static function admin_design_uploaded( $order, $version ) {
		$to = get_option( 'admin_email' );
		/* translators: 1: design version, 2: order number */
		$subject = sprintf( __( 'Design version %1$d uploaded for order #%2$s', 'woocommerce-design-approval' ), $version, $order->get_order_number() );
		$body    = '<p>' . esc_html__( 'A customer design is waiting for your review.', 'woocommerce-design-approval' ) . '</p>';
		$body   .= '<p><a href="' . esc_url( $order->get_edit_order_url() ) . '">' . esc_html__( 'Review the design', 'woocommerce-design-approval' ) . '</a></p>';
		self::send( $to, $subject, $body );
	}
}

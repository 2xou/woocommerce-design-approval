<?php
/**
 * Product-level "Requires design approval" setting.
 *
 * @package WooCommerce_Design_Approval
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WDA_Product {

	public static function init() {
		add_action( 'woocommerce_product_options_general_product_data', array( __CLASS__, 'add_checkbox' ) );
		add_action( 'woocommerce_process_product_meta', array( __CLASS__, 'save_checkbox' ) );
	}

	/**
	 * Checkbox on the product edit screen (General tab). Variations inherit
	 * the setting from their parent product.
	 */
	public static function add_checkbox() {
		echo '<div class="options_group">';
		woocommerce_wp_checkbox(
			array(
				'id'          => WDA_Helpers::META_REQUIRES,
				'label'       => __( 'Requires design approval', 'woocommerce-design-approval' ),
				'description' => __( 'Customers must upload a design at checkout. The order waits for your review before production. Applies to all variations of this product.', 'woocommerce-design-approval' ),
				'desc_tip'    => true,
			)
		);
		echo '</div>';
	}

	/**
	 * Save the checkbox. WooCommerce verifies its own product nonce before
	 * firing woocommerce_process_product_meta; we still check capabilities.
	 *
	 * @param int $post_id Product ID.
	 */
	public static function save_checkbox( $post_id ) {
		if ( ! current_user_can( 'edit_product', $post_id ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce product save nonce is verified by WooCommerce itself.
		$value = isset( $_POST[ WDA_Helpers::META_REQUIRES ] ) ? 'yes' : 'no';
		update_post_meta( $post_id, WDA_Helpers::META_REQUIRES, $value );
	}
}

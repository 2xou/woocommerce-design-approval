<?php
/**
 * Custom order statuses for the design review workflow.
 *
 * @package WooCommerce_Design_Approval
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WDA_Order_Statuses {

	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_statuses' ) );
		add_filter( 'wc_order_statuses', array( __CLASS__, 'add_to_order_statuses' ) );
		add_filter( 'woocommerce_admin_order_statuses', array( __CLASS__, 'add_to_order_statuses' ) );
		add_action( 'admin_head', array( __CLASS__, 'status_colors' ) );
	}

	/**
	 * Register the three design workflow statuses.
	 */
	public static function register_statuses() {
		register_post_status(
			'wc-' . WDA_Helpers::STATUS_AWAITING,
			array(
				'label'                     => __( 'Awaiting design review', 'woocommerce-design-approval' ),
				'public'                    => true,
				'exclude_from_search'       => false,
				'show_in_admin_all_list'    => true,
				'show_in_admin_status_list' => true,
				/* translators: %s: number of orders */
				'label_count'               => _n_noop( 'Awaiting design review <span class="count">(%s)</span>', 'Awaiting design review <span class="count">(%s)</span>', 'woocommerce-design-approval' ),
			)
		);
		register_post_status(
			'wc-' . WDA_Helpers::STATUS_REVISION,
			array(
				'label'                     => __( 'Design revision requested', 'woocommerce-design-approval' ),
				'public'                    => true,
				'exclude_from_search'       => false,
				'show_in_admin_all_list'    => true,
				'show_in_admin_status_list' => true,
				/* translators: %s: number of orders */
				'label_count'               => _n_noop( 'Design revision requested <span class="count">(%s)</span>', 'Design revision requested <span class="count">(%s)</span>', 'woocommerce-design-approval' ),
			)
		);
		register_post_status(
			'wc-' . WDA_Helpers::STATUS_APPROVED,
			array(
				'label'                     => __( 'Design approved', 'woocommerce-design-approval' ),
				'public'                    => true,
				'exclude_from_search'       => false,
				'show_in_admin_all_list'    => true,
				'show_in_admin_status_list' => true,
				/* translators: %s: number of orders */
				'label_count'               => _n_noop( 'Design approved <span class="count">(%s)</span>', 'Design approved <span class="count">(%s)</span>', 'woocommerce-design-approval' ),
			)
		);
	}

	/**
	 * Insert the statuses into WooCommerce's status list (also powers the
	 * admin order list filters and the status dropdown).
	 *
	 * @param array $statuses Existing statuses.
	 * @return array
	 */
	public static function add_to_order_statuses( $statuses ) {
		$new = array();
		foreach ( $statuses as $key => $label ) {
			$new[ $key ] = $label;
			if ( 'wc-processing' === $key ) {
				$new[ 'wc-' . WDA_Helpers::STATUS_AWAITING ] = __( 'Awaiting design review', 'woocommerce-design-approval' );
				$new[ 'wc-' . WDA_Helpers::STATUS_REVISION ] = __( 'Design revision requested', 'woocommerce-design-approval' );
				$new[ 'wc-' . WDA_Helpers::STATUS_APPROVED ] = __( 'Design approved', 'woocommerce-design-approval' );
			}
		}
		// Fallback if processing was removed by another plugin.
		if ( ! isset( $new[ 'wc-' . WDA_Helpers::STATUS_AWAITING ] ) ) {
			$new[ 'wc-' . WDA_Helpers::STATUS_AWAITING ] = __( 'Awaiting design review', 'woocommerce-design-approval' );
			$new[ 'wc-' . WDA_Helpers::STATUS_REVISION ] = __( 'Design revision requested', 'woocommerce-design-approval' );
			$new[ 'wc-' . WDA_Helpers::STATUS_APPROVED ] = __( 'Design approved', 'woocommerce-design-approval' );
		}
		return $new;
	}

	/**
	 * Small color accents for the status pills in the orders list.
	 */
	public static function status_colors() {
		$screen = get_current_screen();
		if ( ! $screen || false === strpos( $screen->id, 'shop_order' ) && false === strpos( $screen->id, 'wc-orders' ) ) {
			return;
		}
		echo '<style>'
			. '.order-status.status-' . esc_attr( WDA_Helpers::STATUS_AWAITING ) . '{background:#f8dda7;color:#573b00}'
			. '.order-status.status-' . esc_attr( WDA_Helpers::STATUS_REVISION ) . '{background:#f5c6cb;color:#721c24}'
			. '.order-status.status-' . esc_attr( WDA_Helpers::STATUS_APPROVED ) . '{background:#c6e1c6;color:#1e4620}'
			. '</style>';
	}
}

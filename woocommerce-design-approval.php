<?php
/**
 * Plugin Name:       WooCommerce Design Approval
 * Plugin URI:        https://github.com/2xou
 * Description:       Require customers to upload a design for custom products, review and approve it from the order screen, and request revisions with a secure upload link. Arabic and English.
 * Version:           0.1.0
 * Author:            Mohammed (2xou)
 * Author URI:        https://github.com/2xou
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       woocommerce-design-approval
 * Domain Path:       /languages
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * WC requires at least: 7.0
 * WC tested up to:   9.0
 *
 * @package WooCommerce_Design_Approval
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'WDA_VERSION', '0.1.0' );
define( 'WDA_PLUGIN_FILE', __FILE__ );
define( 'WDA_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'WDA_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

/**
 * Declare WooCommerce feature compatibility (HPOS yes, Cart/Checkout blocks no).
 */
add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', WDA_PLUGIN_FILE, true );
			// Classic (shortcode) checkout is fully supported in 0.1.0. Block
			// checkout orders still work: the customer is emailed a secure
			// upload link after ordering. See README "Known limitations".
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', WDA_PLUGIN_FILE, false );
		}
	}
);

/**
 * Load translations.
 */
add_action(
	'init',
	function () {
		load_plugin_textdomain( 'woocommerce-design-approval', false, dirname( plugin_basename( WDA_PLUGIN_FILE ) ) . '/languages' );
	}
);

/**
 * Boot the plugin once WooCommerce is available; otherwise show an admin notice.
 */
add_action(
	'plugins_loaded',
	function () {
		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action(
				'admin_notices',
				function () {
					if ( current_user_can( 'activate_plugins' ) ) {
						echo '<div class="notice notice-error"><p>' . esc_html__( 'WooCommerce Design Approval requires WooCommerce to be installed and active.', 'woocommerce-design-approval' ) . '</p></div>';
					}
				}
			);
			return;
		}

		require_once WDA_PLUGIN_DIR . 'includes/class-wda-helpers.php';
		require_once WDA_PLUGIN_DIR . 'includes/class-wda-emails.php';
		require_once WDA_PLUGIN_DIR . 'includes/class-wda-order-statuses.php';
		require_once WDA_PLUGIN_DIR . 'includes/class-wda-product.php';
		require_once WDA_PLUGIN_DIR . 'includes/class-wda-cart-checkout.php';
		require_once WDA_PLUGIN_DIR . 'includes/class-wda-admin-order.php';
		require_once WDA_PLUGIN_DIR . 'includes/class-wda-revision.php';

		WDA_Order_Statuses::init();
		WDA_Product::init();
		WDA_Cart_Checkout::init();
		WDA_Admin_Order::init();
		WDA_Revision::init();
	}
);

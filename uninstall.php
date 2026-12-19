<?php
/**
 * Uninstall: remove plugin settings. Order design history and uploaded
 * files are kept on purpose — they are part of the store's order records.
 *
 * @package WooCommerce_Design_Approval
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

global $wpdb;

// Product-level setting.
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- uninstall cleanup.
$wpdb->delete( $wpdb->postmeta, array( 'meta_key' => '_wda_requires_design_approval' ) );

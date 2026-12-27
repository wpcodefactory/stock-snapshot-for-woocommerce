<?php
/**
 * Stock History & Reports for WooCommerce - Uninstall
 *
 * Removes the plugin's data only when "Remove all data when the plugin is deleted" is on, and only when the other
 * edition (free or Pro) is not installed, since both share the same data.
 *
 * @version 3.0.0
 * @since   3.0.0
 *
 * @author  WPFactory
 *
 * @package WPFactory\WC_Stock_Snapshot
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

if ( 'yes' !== get_option( 'alg_wc_stock_snapshot_delete_on_uninstall', 'no' ) ) {
	return;
}

foreach ( array( 'stock-snapshot-for-woocommerce/stock-snapshot-for-woocommerce.php', 'stock-snapshot-for-woocommerce-pro/stock-snapshot-for-woocommerce-pro.php' ) as $alg_wc_ss_plugin ) {
	if ( WP_UNINSTALL_PLUGIN !== $alg_wc_ss_plugin && file_exists( WP_PLUGIN_DIR . '/' . $alg_wc_ss_plugin ) ) {
		return;
	}
}

global $wpdb;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- removing the plugin's own data on uninstall.
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}alg_wc_stock_log" );
$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->postmeta} WHERE meta_key = %s", '_alg_wc_stock_snapshot' ) );
$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->usermeta} WHERE meta_key LIKE %s", $wpdb->esc_like( 'alg_wc_stock_snapshot_' ) . '%' ) );
$wpdb->query(
	$wpdb->prepare(
		"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s",
		$wpdb->esc_like( 'alg_wc_stock_snapshot_' ) . '%',
		$wpdb->esc_like( '_transient_alg_wc_stock_snapshot_' ) . '%',
		$wpdb->esc_like( '_transient_timeout_alg_wc_stock_snapshot_' ) . '%'
	)
);
// phpcs:enable

if ( function_exists( 'as_unschedule_all_actions' ) ) {
	foreach ( array( 'alg_wc_stock_snapshot_action', 'alg_wc_stock_snapshot_check_batch', 'alg_wc_stock_snapshot_import_batch', 'alg_wc_stock_snapshot_repair_batch', 'alg_wc_stock_snapshot_prune', 'alg_wc_stock_snapshot_report_email_action' ) as $alg_wc_ss_hook ) {
		as_unschedule_all_actions( $alg_wc_ss_hook );
	}
}
wp_cache_flush();

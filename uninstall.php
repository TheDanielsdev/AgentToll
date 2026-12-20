<?php
/**
 * Clean up on plugin deletion.
 *
 * Removes plugin options, scheduled hooks, and the crawler access log table.
 * The payments ledger table (`{prefix}agenttoll_payments`) is retained by
 * default for financial audit records unless `delete_ledger_on_uninstall` is enabled.
 *
 * @package AgentToll
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

global $wpdb;

$agenttoll_opts          = get_option( 'agenttoll_settings', array() );
$agenttoll_delete_ledger = is_array( $agenttoll_opts ) && ! empty( $agenttoll_opts['delete_ledger_on_uninstall'] );

delete_option( 'agenttoll_settings' );
delete_option( 'agenttoll_db_version' );
delete_option( 'agenttoll_facilitator_status' );
delete_option( 'agenttoll_payai_credits_status' );

if ( function_exists( 'wp_clear_scheduled_hook' ) ) {
	wp_clear_scheduled_hook( 'agenttoll_reconcile_pending' );
}

// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Uninstall cleanup drops plugin log table.
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}agenttoll_logs" );

if ( $agenttoll_delete_ledger ) {
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Uninstall cleanup drops payments ledger only when explicitly enabled by admin.
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}agenttoll_payments" );
}

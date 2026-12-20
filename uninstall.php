<?php
/**
 * Clean up on plugin deletion.
 *
 * @package AgentToll
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

global $wpdb;

delete_option( 'agenttoll_settings' );
delete_option( 'agenttoll_db_version' );
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Uninstall cleanup drops plugin table.
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}agenttoll_logs" );
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Uninstall cleanup drops plugin table.
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}agenttoll_payments" );

<?php
/**
 * Removes all plugin data when the plugin is deleted from the Plugins screen.
 *
 * @package BounceBridge
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

global $wpdb;

delete_option( 'bbfc_settings' );
delete_option( 'bbfc_token' );
delete_option( 'bbfc_db_version' );
delete_transient( 'bbfc_latest_release' );

// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}bbfc_log" );

// Dedupe transients.
// phpcs:ignore WordPress.DB.DirectDatabaseQuery
$wpdb->query(
	"DELETE FROM {$wpdb->options} WHERE option_name LIKE '\_transient\_bbfc\_evt\_%' OR option_name LIKE '\_transient\_timeout\_bbfc\_evt\_%'"
);

wp_clear_scheduled_hook( 'bbfc_prune_log' );

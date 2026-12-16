<?php
/**
 * Removes plugin data on uninstall - only if the administrator opted in (Settings > Advanced).
 *
 * @package HundredDaysChallenge
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

( static function () {
	global $wpdb;

	if ( get_option( 'hundreddays_remove_data' ) ) {
		foreach ( array( 'challenges', 'goals', 'records', 'penalties' ) as $table ) {
			$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'hundreddays_' . $table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
		}
		foreach ( array( 'prefs', 'public', 'pub_ver', 'last_reminder' ) as $key ) {
			delete_metadata( 'user', 0, 'hundreddays_' . $key, '', true );
		}
		foreach ( array( 'db_version', 'log', 'pub_index', 'plugin_ver', 'legacy_checked', 'legacy_shortcode', 'penalties_default' ) as $option ) {
			delete_option( 'hundreddays_' . $option );
		}
		delete_transient( 'hundreddays_sc_posts' );
	}

	delete_option( 'hundreddays_remove_data' );
	wp_clear_scheduled_hook( 'hundreddays_hourly' );
} )();

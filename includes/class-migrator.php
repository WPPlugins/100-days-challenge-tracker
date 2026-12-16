<?php
/**
 * One-time move of data from the pre-release version of this plugin (tables and keys that began with "hdc_").
 * Nothing is ever overwritten: if the new tables already hold data, the old ones are left alone.
 *
 * @package HundredDaysChallenge
 */

namespace HundredDaysChallenge;

defined( 'ABSPATH' ) || exit;

/**
 * Legacy data migration.
 */
final class Migrator {

	const CHECKED = 'hundreddays_legacy_checked';

	/**
	 * Hook the check. It runs once per site.
	 */
	public static function init(): void {
		add_action( 'init', array( __CLASS__, 'maybe_run' ), 1 );
	}

	/**
	 * Rename the old tables / keys when they exist.
	 */
	public static function maybe_run(): void {
		if ( get_option( self::CHECKED ) ) {
			return;
		}
		update_option( self::CHECKED, 1, false ); // Whatever happens below, never try twice.

		// Only sites that ran the pre-release version have this option; everyone else skips every query below.
		if ( false === get_option( 'hdc_db_version', false ) ) {
			return;
		}

		global $wpdb;
		$legacy = $wpdb->prefix . 'hdc_';
		$new    = Repository::tables();

		$found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $legacy . 'challenges' ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		if ( $legacy . 'challenges' !== $found ) {
			return;
		}
		$existing = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $new['challenges'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		if ( $existing > 0 ) {
			return;
		}

		foreach ( array( 'challenges', 'goals', 'records', 'penalties' ) as $table ) {
			$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $new[ $table ] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
			$wpdb->query( $wpdb->prepare( 'ALTER TABLE %i RENAME TO %i', $legacy . $table, $new[ $table ] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
		}
		Installer::create_tables(); // Bring an older schema up to date.

		foreach ( array( 'pub_index', 'log', 'remove_data' ) as $key ) {
			$value = get_option( 'hdc_' . $key, null );
			if ( null !== $value ) {
				update_option( 'hundreddays_' . $key, $value, false );
				delete_option( 'hdc_' . $key );
			}
		}
		foreach ( array( 'prefs', 'public', 'pub_ver', 'last_reminder' ) as $key ) {
			$wpdb->update( $wpdb->usermeta, array( 'meta_key' => 'hundreddays_' . $key ), array( 'meta_key' => 'hdc_' . $key ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.SlowDBQuery.slow_db_query_meta_key
		}
		delete_option( 'hdc_db_version' );
		wp_clear_scheduled_hook( 'hdc_hourly' );
		update_option( 'hundreddays_legacy_shortcode', 1, false ); // Keeps old [hundred_days] shortcodes working.
	}
}

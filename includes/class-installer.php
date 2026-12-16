<?php
/**
 * Database setup and upgrades.
 *
 * @package HundredDaysChallenge
 */

namespace HundredDaysChallenge;

defined( 'ABSPATH' ) || exit;

final class Installer {
	const DB_VERSION = '1.0';

	public static function activate(): void {
		self::create_tables();
		if ( ! wp_next_scheduled( 'hundreddays_hourly' ) ) {
			wp_schedule_event( time() + 300, 'hourly', 'hundreddays_hourly' );
		}
	}

	public static function deactivate(): void {
		wp_clear_scheduled_hook( 'hundreddays_hourly' );
	}

	public static function maybe_upgrade(): void {
		if ( get_option( 'hundreddays_db_version' ) !== self::DB_VERSION ) {
			self::create_tables();
		}
	}

	/**
	 * Custom tables are used because daily records are queried by challenge/day/goal
	 * and aggregated constantly - post meta would make that slow and awkward.
	 */
	public static function create_tables(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$t = Repository::tables();
		$c = $wpdb->get_charset_collate();

		dbDelta(
			"CREATE TABLE {$t['challenges']} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  user_id bigint(20) unsigned NOT NULL,
  title varchar(190) NOT NULL DEFAULT '',
  description text NULL,
  start_date date NOT NULL,
  duration smallint(5) unsigned NOT NULL DEFAULT 100,
  end_date date NOT NULL,
  status varchar(20) NOT NULL DEFAULT 'active',
  focus varchar(255) NOT NULL DEFAULT '',
  celebrated varchar(255) NOT NULL DEFAULT '',
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY user_status (user_id,status)
) $c;"
		);
		dbDelta(
			"CREATE TABLE {$t['goals']} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  challenge_id bigint(20) unsigned NOT NULL,
  title varchar(190) NOT NULL DEFAULT '',
  description text NULL,
  icon varchar(32) NOT NULL DEFAULT '',
  tracking_type varchar(20) NOT NULL DEFAULT 'boolean',
  target_value decimal(10,2) NOT NULL DEFAULT 0,
  target_unit varchar(40) NOT NULL DEFAULT '',
  frequency varchar(20) NOT NULL DEFAULT 'daily',
  frequency_days varchar(20) NOT NULL DEFAULT '',
  consequence varchar(20) NOT NULL DEFAULT 'none',
  consequence_text varchar(255) NOT NULL DEFAULT '',
  detail_type varchar(10) NOT NULL DEFAULT 'none',
  detail_label varchar(60) NOT NULL DEFAULT '',
  detail_options varchar(500) NOT NULL DEFAULT '',
  start_day smallint(5) unsigned NOT NULL DEFAULT 1,
  sort_order int(11) NOT NULL DEFAULT 0,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY challenge_sort (challenge_id,sort_order)
) $c;"
		);
		dbDelta(
			"CREATE TABLE {$t['records']} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  challenge_id bigint(20) unsigned NOT NULL,
  goal_id bigint(20) unsigned NOT NULL,
  day_number smallint(5) unsigned NOT NULL,
  record_date date NOT NULL,
  status varchar(10) NOT NULL DEFAULT 'done',
  value decimal(10,2) NULL,
  note text NULL,
  completed_at datetime NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY goal_day (goal_id,day_number),
  KEY challenge_day (challenge_id,day_number)
) $c;"
		);
		dbDelta(
			"CREATE TABLE {$t['penalties']} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  challenge_id bigint(20) unsigned NOT NULL,
  goal_id bigint(20) unsigned NOT NULL,
  trigger_day smallint(5) unsigned NOT NULL,
  apply_day smallint(5) unsigned NOT NULL,
  type varchar(20) NOT NULL DEFAULT 'extra',
  description varchar(255) NOT NULL DEFAULT '',
  status varchar(20) NOT NULL DEFAULT 'active',
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY goal_trigger (goal_id,trigger_day),
  KEY challenge_apply (challenge_id,apply_day)
) $c;"
		);

		update_option( 'hundreddays_db_version', self::DB_VERSION );
	}
}

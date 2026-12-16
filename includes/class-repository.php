<?php
/**
 * Data access layer. All SQL lives here.
 *
 * @package HundredDaysChallenge
 */

namespace HundredDaysChallenge;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared

final class Repository {

	public static function tables(): array {
		global $wpdb;
		$p = $wpdb->prefix . 'hundreddays_';
		return array(
			'challenges' => $p . 'challenges',
			'goals'      => $p . 'goals',
			'records'    => $p . 'records',
			'penalties'  => $p . 'penalties',
		);
	}

	private static function t( string $key ): string {
		return self::tables()[ $key ];
	}

	private static function now(): string {
		return gmdate( 'Y-m-d H:i:s' );
	}

	/** Throws when the last query failed so callers can log and show a friendly message. */
	private static function check(): void {
		global $wpdb;
		if ( $wpdb->last_error ) {
			throw new \RuntimeException( 'DB error: ' . $wpdb->last_error ); // phpcs:ignore WordPress.Security.EscapeOutput
		}
	}

	/* ---------------------------------------------------------------- Challenges */

	public static function get_challenge( int $user_id ): ?array {
		global $wpdb;
		$row = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM %i WHERE user_id = %d AND status = 'active' ORDER BY id DESC LIMIT 1", self::t( 'challenges' ), $user_id ),
			ARRAY_A
		);
		return $row ? $row : null;
	}

	/**
	 * Every challenge (any status) that belongs to a user - used by the privacy eraser.
	 *
	 * @param int $user_id User ID.
	 * @return int[]
	 */
	public static function challenge_ids_for_user( int $user_id ): array {
		global $wpdb;
		return array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE user_id = %d', self::t( 'challenges' ), $user_id ) ) );
	}

	public static function create_challenge( int $user_id, string $title, string $start, int $duration, string $focus ): int {
		global $wpdb;
		$wpdb->insert(
			self::t( 'challenges' ),
			array(
				'user_id'    => $user_id,
				'title'      => $title,
				'start_date' => $start,
				'duration'   => $duration,
				'end_date'   => self::end_date( $start, $duration ),
				'status'     => 'active',
				'focus'      => $focus,
				'created_at' => self::now(),
				'updated_at' => self::now(),
			),
			array( '%d', '%s', '%s', '%d', '%s', '%s', '%s', '%s', '%s' )
		);
		self::check();
		return (int) $wpdb->insert_id;
	}

	public static function update_challenge( array $ch, string $title, string $start, int $duration ): void {
		global $wpdb;
		$id = (int) $ch['id'];
		$wpdb->update(
			self::t( 'challenges' ),
			array(
				'title'      => $title,
				'start_date' => $start,
				'duration'   => $duration,
				'end_date'   => self::end_date( $start, $duration ),
				'updated_at' => self::now(),
			),
			array( 'id' => $id ),
			array( '%s', '%s', '%d', '%s', '%s' ),
			array( '%d' )
		);
		self::check();
		if ( $start !== $ch['start_date'] ) {
			// Keep stored dates aligned with day numbers (portable: no database-specific date maths).
			$days = $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT day_number FROM %i WHERE challenge_id = %d', self::t( 'records' ), $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			foreach ( $days as $day ) {
				$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
					self::t( 'records' ),
					array( 'record_date' => gmdate( 'Y-m-d', strtotime( $start . ' +' . ( (int) $day - 1 ) . ' days UTC' ) ) ),
					array(
						'challenge_id' => $id,
						'day_number'   => (int) $day,
					),
					array( '%s' ),
					array( '%d', '%d' )
				);
			}
			self::check();
		}
	}

	public static function set_celebrated( int $id, string $csv ): void {
		global $wpdb;
		$wpdb->update( self::t( 'challenges' ), array( 'celebrated' => $csv ), array( 'id' => $id ), array( '%s' ), array( '%d' ) );
	}

	public static function delete_challenge( int $id ): void {
		global $wpdb;
		foreach ( array( 'records', 'penalties', 'goals' ) as $key ) {
			$wpdb->delete( self::t( $key ), array( 'challenge_id' => $id ), array( '%d' ) );
		}
		$wpdb->delete( self::t( 'challenges' ), array( 'id' => $id ), array( '%d' ) );
		self::check();
	}

	private static function end_date( string $start, int $duration ): string {
		return gmdate( 'Y-m-d', strtotime( $start . ' +' . ( $duration - 1 ) . ' days UTC' ) );
	}

	/* --------------------------------------------------------------------- Goals */

	public static function goals( int $challenge_id ): array {
		global $wpdb;
		return (array) $wpdb->get_results(
			$wpdb->prepare( 'SELECT * FROM %i WHERE challenge_id = %d ORDER BY sort_order ASC, id ASC', self::t( 'goals' ), $challenge_id ),
			ARRAY_A
		);
	}

	/** Returns the goal only if it belongs to the given user. */
	public static function goal( int $goal_id, int $user_id ): ?array {
		global $wpdb;
		$row = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT g.* FROM %i g INNER JOIN %i c ON c.id = g.challenge_id WHERE g.id = %d AND c.user_id = %d',
				self::t( 'goals' ),
				self::t( 'challenges' ),
				$goal_id,
				$user_id
			),
			ARRAY_A
		);
		return $row ? $row : null;
	}

	public static function insert_goal( int $challenge_id, array $d ): int {
		global $wpdb;
		$max = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(sort_order) FROM %i WHERE challenge_id = %d', self::t( 'goals' ), $challenge_id ) );
		$wpdb->insert(
			self::t( 'goals' ),
			array_merge( $d, array( 'challenge_id' => $challenge_id, 'sort_order' => $max + 1, 'created_at' => self::now() ) ) // phpcs:ignore
		);
		self::check();
		return (int) $wpdb->insert_id;
	}

	public static function update_goal( int $goal_id, array $d ): void {
		global $wpdb;
		$wpdb->update( self::t( 'goals' ), $d, array( 'id' => $goal_id ) );
		self::check();
	}

	public static function delete_goal( int $goal_id ): void {
		global $wpdb;
		$wpdb->delete( self::t( 'records' ), array( 'goal_id' => $goal_id ), array( '%d' ) );
		$wpdb->delete( self::t( 'penalties' ), array( 'goal_id' => $goal_id ), array( '%d' ) );
		$wpdb->delete( self::t( 'goals' ), array( 'id' => $goal_id ), array( '%d' ) );
		self::check();
	}

	/** Makes every goal that started later count from $day (earlier history is kept, never lost). */
	public static function backfill_goals( int $challenge_id, int $day ): int {
		global $wpdb;
		$n = $wpdb->query( $wpdb->prepare( 'UPDATE %i SET start_day = %d WHERE challenge_id = %d AND start_day > %d', self::t( 'goals' ), $day, $challenge_id, $day ) );
		self::check();
		return (int) $n;
	}

	public static function reorder_goals( int $challenge_id, array $ids ): void {
		global $wpdb;
		foreach ( array_values( $ids ) as $i => $id ) {
			$wpdb->update( self::t( 'goals' ), array( 'sort_order' => $i ), array( 'id' => (int) $id, 'challenge_id' => $challenge_id ), array( '%d' ), array( '%d', '%d' ) ); // phpcs:ignore
		}
		self::check();
	}

	/* ------------------------------------------------------------------- Records */

	public static function records( int $challenge_id ): array {
		global $wpdb;
		return (array) $wpdb->get_results(
			$wpdb->prepare( 'SELECT goal_id, day_number, status, value, note FROM %i WHERE challenge_id = %d', self::t( 'records' ), $challenge_id ),
			ARRAY_A
		);
	}

	public static function set_record( int $challenge_id, int $goal_id, int $day, string $date, string $status, ?float $value ): void {
		global $wpdb;
		if ( 'pending' === $status ) {
			$wpdb->delete( self::t( 'records' ), array( 'goal_id' => $goal_id, 'day_number' => $day ), array( '%d', '%d' ) ); // phpcs:ignore
			self::check();
			return;
		}
		$existing = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE goal_id = %d AND day_number = %d', self::t( 'records' ), $goal_id, $day ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$data     = array(
			'record_date'  => $date,
			'status'       => $status,
			'value'        => $value,
			'completed_at' => 'done' === $status ? self::now() : null,
		);
		if ( 'done' !== $status ) {
			$data['note'] = null; // A detail only belongs to a day that is done.
		}
		if ( $existing ) {
			$wpdb->update( self::t( 'records' ), $data, array( 'id' => $existing ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		} else {
			$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				self::t( 'records' ),
				array_merge(
					$data,
					array(
						'challenge_id' => $challenge_id,
						'goal_id'      => $goal_id,
						'day_number'   => $day,
					)
				)
			);
		}
		self::check();
	}

	/** Saves the detail (e.g. "Gym", a book name) on a day that is already marked done. */
	public static function set_note( int $goal_id, int $day, string $note ): void {
		global $wpdb;
		$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			self::t( 'records' ),
			array( 'note' => '' === $note ? null : $note ),
			array(
				'goal_id'    => $goal_id,
				'day_number' => $day,
				'status'     => 'done',
			)
		);
		self::check();
	}

	/* ----------------------------------------------------------------- Penalties */

	public static function penalties( int $challenge_id ): array {
		global $wpdb;
		return (array) $wpdb->get_results(
			$wpdb->prepare( 'SELECT * FROM %i WHERE challenge_id = %d', self::t( 'penalties' ), $challenge_id ),
			ARRAY_A
		);
	}

	public static function has_boost( int $goal_id, int $day ): bool {
		global $wpdb;
		return (bool) $wpdb->get_var(
			$wpdb->prepare( "SELECT id FROM %i WHERE goal_id = %d AND apply_day = %d AND type = 'extra' LIMIT 1", self::t( 'penalties' ), $goal_id, $day )
		);
	}

	public static function save_penalty( int $challenge_id, int $goal_id, int $trigger, int $apply, string $type, string $text ): void {
		global $wpdb;
		self::clear_penalty( $goal_id, $trigger );
		$wpdb->insert(
			self::t( 'penalties' ),
			array(
				'challenge_id' => $challenge_id,
				'goal_id'      => $goal_id,
				'trigger_day'  => $trigger,
				'apply_day'    => $apply,
				'type'         => $type,
				'description'  => $text,
				'status'       => 'active',
				'created_at'   => self::now(),
			),
			array( '%d', '%d', '%d', '%d', '%s', '%s', '%s', '%s' )
		);
		self::check();
	}

	public static function clear_penalty( int $goal_id, int $trigger ): void {
		global $wpdb;
		$wpdb->delete( self::t( 'penalties' ), array( 'goal_id' => $goal_id, 'trigger_day' => $trigger ), array( '%d', '%d' ) ); // phpcs:ignore
	}

	public static function resolve_penalty( int $id, int $user_id, string $status ): bool {
		global $wpdb;
		$ok = $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				'UPDATE %i SET status = %s WHERE id = %d AND challenge_id IN ( SELECT id FROM %i WHERE user_id = %d )',
				self::t( 'penalties' ),
				$status,
				$id,
				self::t( 'challenges' ),
				$user_id
			)
		);
		self::check();
		return (bool) $ok;
	}
}

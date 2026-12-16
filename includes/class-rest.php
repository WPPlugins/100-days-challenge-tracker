<?php
/**
 * REST API. Every route: capability check + cookie nonce (X-WP-Nonce), sanitised input,
 * friendly errors for users, technical details only in the admin log.
 *
 * @package HundredDaysChallenge
 */

namespace HundredDaysChallenge;

defined( 'ABSPATH' ) || exit;

final class Rest {
	const NS = 'hundreddays/v1';

	public static function init(): void {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	public static function capability(): string {
		return (string) apply_filters( 'hundreddays_capability', 'read' );
	}

	public static function can(): bool {
		return is_user_logged_in() && current_user_can( self::capability() );
	}

	public static function can_admin(): bool {
		return current_user_can( 'manage_options' );
	}

	public static function routes(): void {
		$p = array( __CLASS__, 'can' );
		$r = array(
			array( '/state', 'GET', 'state' ),
			array( '/onboard', 'POST', 'onboard' ),
			array( '/challenge', 'POST', 'challenge_update' ),
			array( '/challenge/delete', 'POST', 'challenge_delete' ),
			array( '/goals', 'POST', 'goal_create' ),
			array( '/goals/reorder', 'POST', 'goal_reorder' ),
			array( '/goals/backfill', 'POST', 'goal_backfill' ),
			array( '/goals/(?P<id>\d+)', 'POST', 'goal_update' ),
			array( '/goals/(?P<id>\d+)/delete', 'POST', 'goal_delete' ),
			array( '/records', 'POST', 'record' ),
			array( '/records/note', 'POST', 'record_note' ),
			array( '/penalties/(?P<id>\d+)', 'POST', 'penalty' ),
			array( '/prefs', 'POST', 'prefs' ),
			array( '/celebrated', 'POST', 'celebrated' ),
			array( '/public', 'GET', 'public_get' ),
			array( '/public', 'POST', 'public_save' ),
		);
		foreach ( $r as $route ) {
			register_rest_route(
				self::NS,
				$route[0],
				array(
					'methods'             => $route[1],
					'callback'            => self::wrap( 'do_' . $route[2] ),
					'permission_callback' => $p,
				)
			);
		}
		register_rest_route(
			self::NS,
			'/log',
			array(
				'methods'             => 'GET',
				'callback'            => self::wrap( 'do_log' ),
				'permission_callback' => array( __CLASS__, 'can_admin' ),
			)
		);
		register_rest_route(
			self::NS,
			'/log/clear',
			array(
				'methods'             => 'POST',
				'callback'            => self::wrap( 'do_log_clear' ),
				'permission_callback' => array( __CLASS__, 'can_admin' ),
			)
		);
	}

	/** Catches every failure so users never see technical errors. */
	private static function wrap( string $method ): callable {
		return static function ( \WP_REST_Request $req ) use ( $method ) {
			try {
				$result = self::$method( $req );
				if ( 'GET' !== $req->get_method() && ! is_wp_error( $result ) ) {
					Frontend::bust( get_current_user_id() ); // Public widget must never show stale progress.
				}
				return rest_ensure_response( $result );
			} catch ( \Throwable $e ) {
				Logger::log(
					$e->getMessage(),
					array(
						'route' => $method,
						'file'  => basename( $e->getFile() ),
						'line'  => $e->getLine(),
					)
				);
				return new \WP_Error( 'hundreddays_error', __( 'Something went wrong. Please try again.', '100-days-challenge-tracker' ), array( 'status' => 500 ) );
			}
		};
	}

	private static function bad( string $message ): \WP_Error {
		return new \WP_Error( 'hundreddays_invalid', $message, array( 'status' => 400 ) );
	}

	private static function uid(): int {
		return get_current_user_id();
	}

	private static function body( \WP_REST_Request $req ): array {
		$b = $req->get_json_params();
		return is_array( $b ) ? $b : array();
	}

	private static function valid_date( $v ): ?string {
		$v = is_string( $v ) ? $v : '';
		$d = \DateTime::createFromFormat( '!Y-m-d', $v );
		return ( $d && $d->format( 'Y-m-d' ) === $v ) ? $v : null;
	}

	private static function clean_text( $v, int $max ): string {
		$v = sanitize_text_field( is_scalar( $v ) ? (string) $v : '' );
		return function_exists( 'mb_substr' ) ? mb_substr( $v, 0, $max ) : substr( $v, 0, $max );
	}

	/* ---------------------------------------------------------------- Handlers */

	private static function do_state(): array {
		return Engine::state( self::uid() );
	}

	private static function do_onboard( \WP_REST_Request $req ) {
		$b = self::body( $req );
		if ( Repository::get_challenge( self::uid() ) ) {
			return Engine::state( self::uid() );
		}
		$title = self::clean_text( $b['title'] ?? '', 80 );
		$start = self::valid_date( $b['start_date'] ?? '' );
		if ( '' === $title ) {
			return self::bad( __( 'Please give your challenge a name.', '100-days-challenge-tracker' ) );
		}
		if ( ! $start ) {
			return self::bad( __( 'Please choose a start date.', '100-days-challenge-tracker' ) );
		}
		$allowed = array( 'faith', 'fitness', 'reading', 'learning', 'career', 'content', 'mindset', 'other' );
		$focus   = array_values( array_intersect( $allowed, array_map( 'sanitize_key', (array) ( $b['focus'] ?? array() ) ) ) );
		$cid     = Repository::create_challenge( self::uid(), $title, $start, 100, implode( ',', $focus ) );

		$goal = isset( $b['goal'] ) && is_array( $b['goal'] ) ? $b['goal'] : array();
		if ( '' !== self::clean_text( $goal['title'] ?? '', 80 ) ) {
			$data = self::clean_goal( $goal );
			if ( is_array( $data ) ) {
				$data['start_day'] = 1;
				Repository::insert_goal( $cid, $data );
			}
		}
		return Engine::state( self::uid() );
	}

	private static function do_challenge_update( \WP_REST_Request $req ) {
		$ch = Repository::get_challenge( self::uid() );
		if ( ! $ch ) {
			return self::bad( __( 'Please create a challenge first.', '100-days-challenge-tracker' ) );
		}
		$b     = self::body( $req );
		$title = self::clean_text( $b['title'] ?? $ch['title'], 80 );
		$start = self::valid_date( $b['start_date'] ?? $ch['start_date'] );
		$dur   = max( 7, min( 365, (int) ( $b['duration'] ?? $ch['duration'] ) ) );
		if ( '' === $title || ! $start ) {
			return self::bad( __( 'Please check the name and the start date.', '100-days-challenge-tracker' ) );
		}
		Repository::update_challenge( $ch, $title, $start, $dur );
		return Engine::state( self::uid() );
	}

	private static function do_challenge_delete() {
		$ch = Repository::get_challenge( self::uid() );
		if ( $ch ) {
			Repository::delete_challenge( (int) $ch['id'] );
		}
		return Engine::state( self::uid() );
	}

	/** @return array|\WP_Error */
	private static function clean_goal( array $in ) {
		$title = self::clean_text( $in['title'] ?? '', 80 );
		if ( '' === $title ) {
			return self::bad( __( 'Please tell us what you want to achieve.', '100-days-challenge-tracker' ) );
		}
		$type = in_array( $in['type'] ?? '', array( 'boolean', 'quantity', 'count', 'duration', 'custom' ), true ) ? $in['type'] : 'boolean';
		$freq = in_array( $in['frequency'] ?? '', array( 'daily', 'weekdays', 'custom' ), true ) ? $in['frequency'] : 'daily';
		$days = array_values(
			array_unique(
				array_filter(
					array_map( 'intval', (array) ( $in['days'] ?? array() ) ),
					static function ( $d ) {
						return $d >= 1 && $d <= 7;
					}
				)
			)
		);
		if ( 'custom' === $freq && ! $days ) {
			$freq = 'daily';
		}
		$cons = in_array( $in['consequence'] ?? '', array( 'none', 'extra', 'penalty', 'custom' ), true ) ? $in['consequence'] : 'none';
		if ( 'extra' === $cons && 'boolean' === $type ) {
			$cons = 'none';
		}
		$dtype = in_array( $in['detail_type'] ?? '', array( 'none', 'choice', 'text' ), true ) ? $in['detail_type'] : 'none';
		$dopts = array();
		if ( 'choice' === $dtype ) {
			$raw = is_array( $in['detail_options'] ?? '' ) ? implode( ',', $in['detail_options'] ) : (string) ( $in['detail_options'] ?? '' );
			foreach ( preg_split( '/[,\n]+/', $raw, -1, PREG_SPLIT_NO_EMPTY ) as $o ) {
				$o = self::clean_text( $o, 40 );
				if ( '' !== $o && ! in_array( $o, $dopts, true ) ) {
					$dopts[] = $o;
				}
			}
			$dopts = array_slice( $dopts, 0, 8 );
			if ( count( $dopts ) < 2 ) {
				return self::bad( __( 'Please add at least two choices, for example: Home workout, Gym.', '100-days-challenge-tracker' ) );
			}
		}
		$dlabel = self::clean_text( $in['detail_label'] ?? '', 60 );
		if ( 'none' !== $dtype && '' === $dlabel ) {
			$dlabel = 'choice' === $dtype ? __( 'Which one?', '100-days-challenge-tracker' ) : __( 'Note', '100-days-challenge-tracker' );
		}
		$target = 'boolean' === $type ? 0 : max( 0, min( 100000, (float) ( $in['target'] ?? 0 ) ) );
		return array(
			'title'            => $title,
			'icon'             => self::clean_text( $in['icon'] ?? '🎯', 8 ),
			'tracking_type'    => $type,
			'target_value'     => $target,
			'target_unit'      => 'boolean' === $type ? '' : self::clean_text( $in['unit'] ?? '', 40 ),
			'frequency'        => $freq,
			'frequency_days'   => 'custom' === $freq ? implode( ',', $days ) : '',
			'consequence'      => $cons,
			'consequence_text' => in_array( $cons, array( 'penalty', 'custom' ), true ) ? self::clean_text( $in['cons_text'] ?? '', 255 ) : '',
			'detail_type'      => $dtype,
			'detail_label'     => 'none' === $dtype ? '' : $dlabel,
			'detail_options'   => implode( ',', $dopts ),
		);
	}

	/** A goal can start on any day from 1 up to today (never in the future). */
	private static function clean_start_day( array $ch, $value, int $fallback ): int {
		$latest = max( 1, min( (int) $ch['duration'], Engine::day_number( $ch ) ) );
		$day    = is_numeric( $value ) ? (int) $value : $fallback;
		return max( 1, min( $latest, $day ) );
	}

	private static function do_goal_backfill( \WP_REST_Request $req ) {
		$ch = Repository::get_challenge( self::uid() );
		if ( ! $ch ) {
			return self::bad( __( 'Please create a challenge first.', '100-days-challenge-tracker' ) );
		}
		$day = self::clean_start_day( $ch, self::body( $req )['day'] ?? 1, 1 );
		Repository::backfill_goals( (int) $ch['id'], $day );
		return Engine::state( self::uid() );
	}

	private static function do_goal_create( \WP_REST_Request $req ) {
		$ch = Repository::get_challenge( self::uid() );
		if ( ! $ch ) {
			return self::bad( __( 'Please create a challenge first.', '100-days-challenge-tracker' ) );
		}
		$data = self::clean_goal( self::body( $req ) );
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		$data['start_day'] = self::clean_start_day( $ch, self::body( $req )['start_day'] ?? null, max( 1, Engine::day_number( $ch ) ) );
		Repository::insert_goal( (int) $ch['id'], $data );
		return Engine::state( self::uid() );
	}

	private static function do_goal_update( \WP_REST_Request $req ) {
		$goal = Repository::goal( (int) $req['id'], self::uid() );
		if ( ! $goal ) {
			return self::bad( __( 'We could not find that goal.', '100-days-challenge-tracker' ) );
		}
		$data = self::clean_goal( self::body( $req ) );
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		$ch = Repository::get_challenge( self::uid() );
		if ( $ch && isset( self::body( $req )['start_day'] ) ) {
			$data['start_day'] = self::clean_start_day( $ch, self::body( $req )['start_day'], (int) $goal['start_day'] );
		}
		Repository::update_goal( (int) $goal['id'], $data );
		return Engine::state( self::uid() );
	}

	private static function do_goal_delete( \WP_REST_Request $req ) {
		$goal = Repository::goal( (int) $req['id'], self::uid() );
		if ( $goal ) {
			Repository::delete_goal( (int) $goal['id'] );
		}
		return Engine::state( self::uid() );
	}

	private static function do_goal_reorder( \WP_REST_Request $req ) {
		$ch = Repository::get_challenge( self::uid() );
		if ( $ch ) {
			$ids = array_map( 'intval', (array) ( self::body( $req )['ids'] ?? array() ) );
			Repository::reorder_goals( (int) $ch['id'], $ids );
		}
		return Engine::state( self::uid() );
	}

	private static function do_record( \WP_REST_Request $req ) {
		$ch   = Repository::get_challenge( self::uid() );
		$b    = self::body( $req );
		$goal = Repository::goal( (int) ( $b['goal_id'] ?? 0 ), self::uid() );
		if ( ! $ch || ! $goal || (int) $goal['challenge_id'] !== (int) $ch['id'] ) {
			return self::bad( __( 'We could not find that goal.', '100-days-challenge-tracker' ) );
		}
		$day    = (int) ( $b['day'] ?? 0 );
		$tday   = Engine::day_number( $ch );
		$status = in_array( $b['status'] ?? '', array( 'done', 'missed', 'pending' ), true ) ? $b['status'] : '';
		if ( '' === $status || $day < 1 || $day > (int) $ch['duration'] ) {
			return self::bad( __( 'That day is not part of your challenge.', '100-days-challenge-tracker' ) );
		}
		if ( $day > $tday ) {
			return self::bad( __( 'That day has not happened yet. 🌱', '100-days-challenge-tracker' ) );
		}

		$gid   = (int) $goal['id'];
		$value = null;
		if ( 'done' === $status && 'boolean' !== $goal['tracking_type'] ) {
			$eff   = (float) $goal['target_value'] * ( Repository::has_boost( $gid, $day ) ? 2 : 1 );
			$value = isset( $b['value'] ) && is_numeric( $b['value'] ) ? max( 0, min( 100000, (float) $b['value'] ) ) : $eff;
		}
		Repository::set_record( (int) $ch['id'], $gid, $day, Engine::date_for_day( $ch, $day ), $status, $value );
		if ( 'done' === $status && isset( $b['note'] ) ) {
			Repository::set_note( $gid, $day, self::clean_note( $goal, $b['note'] ) ); // Detail chosen before pressing Done.
		}

		$penalty = null;
		if ( 'missed' === $status && 'none' !== $goal['consequence'] ) {
			$apply = Engine::next_scheduled_day( $goal, $ch, $day );
			if ( $apply && $apply >= $tday ) {
				$type = $goal['consequence'];
				if ( 'extra' === $type ) {
					/* translators: %s: goal title */
					$text = sprintf( __( 'Your %s goal doubles next time.', '100-days-challenge-tracker' ), $goal['title'] );
				} else {
					$text = '' !== $goal['consequence_text'] ? $goal['consequence_text'] : __( 'Do your penalty.', '100-days-challenge-tracker' );
				}
				Repository::save_penalty( (int) $ch['id'], $gid, $day, $apply, $type, 'extra' === $type ? '' : $text );
				$penalty = array(
					'type'       => $type,
					'text'       => $text,
					'apply_day'  => $apply,
					'goal_id'    => $gid,
					'new_target' => (float) $goal['target_value'] * 2,
				);
			}
		} else {
			Repository::clear_penalty( $gid, $day );
		}

		$state           = Engine::state( self::uid() );
		$cell            = $state['grid'][ $day - 1 ] ?? null;
		$state['result'] = array(
			'penalty'      => $penalty,
			'day_complete' => $cell && 'done' === $cell['st'],
		);
		return $state;
	}

	/** Keeps only valid details: one of the owner's own choices, or a short text note. */
	private static function clean_note( array $goal, $raw ): string {
		$note = self::clean_text( $raw, 120 );
		if ( 'choice' === $goal['detail_type'] ) {
			return in_array( $note, explode( ',', (string) $goal['detail_options'] ), true ) ? $note : '';
		}
		return 'text' === $goal['detail_type'] ? $note : '';
	}

	/** Saves the optional detail (e.g. "Gym", a book name) for a day that is already done. */
	private static function do_record_note( \WP_REST_Request $req ) {
		$ch   = Repository::get_challenge( self::uid() );
		$b    = self::body( $req );
		$goal = Repository::goal( (int) ( $b['goal_id'] ?? 0 ), self::uid() );
		if ( ! $ch || ! $goal || (int) $goal['challenge_id'] !== (int) $ch['id'] ) {
			return self::bad( __( 'We could not find that goal.', '100-days-challenge-tracker' ) );
		}
		$day = (int) ( $b['day'] ?? 0 );
		if ( $day < 1 || $day > min( (int) $ch['duration'], Engine::day_number( $ch ) ) ) {
			return self::bad( __( 'That day is not part of your challenge.', '100-days-challenge-tracker' ) );
		}
		Repository::set_note( (int) $goal['id'], $day, self::clean_note( $goal, $b['note'] ?? '' ) );
		return Engine::state( self::uid() );
	}

	private static function do_penalty( \WP_REST_Request $req ) {
		$status = in_array( self::body( $req )['status'] ?? '', array( 'done', 'skipped' ), true ) ? self::body( $req )['status'] : 'done';
		Repository::resolve_penalty( (int) $req['id'], self::uid(), $status );
		return Engine::state( self::uid() );
	}

	private static function do_prefs( \WP_REST_Request $req ) {
		$b = self::body( $req );
		Prefs::save( self::uid(), $b );
		if ( self::can_admin() && isset( $b['remove_data'] ) ) {
			update_option( 'hundreddays_remove_data', $b['remove_data'] ? 1 : 0, false );
		}
		return Engine::state( self::uid() );
	}

	private static function do_celebrated( \WP_REST_Request $req ) {
		$ch = Repository::get_challenge( self::uid() );
		if ( $ch ) {
			$day  = (int) ( self::body( $req )['day'] ?? 0 );
			$seen = array_map( 'intval', array_filter( explode( ',', (string) $ch['celebrated'] ) ) );
			foreach ( Engine::milestones( (int) $ch['duration'] ) as $m ) {
				if ( $m <= $day ) {
					$seen[] = $m;
				}
			}
			Repository::set_celebrated( (int) $ch['id'], implode( ',', array_unique( $seen ) ) );
		}
		return array( 'ok' => true );
	}

	private static function do_public_get(): array {
		return Frontend::admin_payload( self::uid() );
	}

	private static function do_public_save( \WP_REST_Request $req ) {
		$r = Frontend::save( self::uid(), self::body( $req ) );
		return is_wp_error( $r ) ? $r : Frontend::admin_payload( self::uid() );
	}

	private static function do_log(): array {
		return array( 'log' => Logger::all() );
	}

	private static function do_log_clear(): array {
		Logger::clear();
		return array( 'log' => array() );
	}
}

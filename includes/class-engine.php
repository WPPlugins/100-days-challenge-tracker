<?php
/**
 * Business logic: day numbers, schedules, streaks, stages, achievements.
 * Everything the UI needs is computed here, once, and sent as a single "state" payload.
 *
 * @package HundredDaysChallenge
 */

namespace HundredDaysChallenge;

defined( 'ABSPATH' ) || exit;

final class Engine {

	/* ------------------------------------------------------------------ Dates */

	public static function today(): \DateTimeImmutable {
		return ( new \DateTimeImmutable( 'now', wp_timezone() ) )->setTime( 0, 0, 0 );
	}

	public static function parse( string $ymd ): \DateTimeImmutable {
		return new \DateTimeImmutable( $ymd . ' 00:00:00', wp_timezone() );
	}

	/** Day number of "today" in the challenge. 1 = start date. Can be < 1 (not started) or > duration. */
	public static function day_number( array $ch ): int {
		return (int) self::parse( $ch['start_date'] )->diff( self::today() )->format( '%r%a' ) + 1;
	}

	public static function date_for_day( array $ch, int $day ): string {
		return self::parse( $ch['start_date'] )->modify( '+' . ( $day - 1 ) . ' days' )->format( 'Y-m-d' );
	}

	public static function is_scheduled( array $g, \DateTimeImmutable $date ): bool {
		$w = (int) $date->format( 'N' );
		switch ( $g['frequency'] ) {
			case 'weekdays':
				return $w <= 5;
			case 'custom':
				return in_array( $w, array_map( 'intval', explode( ',', (string) $g['frequency_days'] ) ), true );
			default:
				return true;
		}
	}

	/** Next day (after $day) on which the goal is scheduled, or null. */
	public static function next_scheduled_day( array $g, array $ch, int $day ): ?int {
		$dur = (int) $ch['duration'];
		for ( $d = $day + 1; $d <= $dur; $d++ ) {
			if ( self::is_scheduled( $g, self::parse( self::date_for_day( $ch, $d ) ) ) ) {
				return $d;
			}
		}
		return null;
	}

	public static function milestones( int $dur ): array {
		$list = array( 1, 7, (int) round( $dur * 0.25 ), (int) round( $dur * 0.5 ), (int) round( $dur * 0.75 ), (int) round( $dur * 0.9 ), $dur );
		$list = array_values(
			array_unique(
				array_filter(
					$list,
					static function ( $d ) use ( $dur ) {
						return $d >= 1 && $d <= $dur;
					}
				)
			)
		);
		sort( $list );
		return $list;
	}

	private static function first_name( int $user_id ): string {
		$u = get_userdata( $user_id );
		if ( ! $u ) {
			return '';
		}
		return $u->first_name ? $u->first_name : $u->display_name;
	}

	/* ------------------------------------------------------------------ State */

	public static function state( int $user_id ): array {
		$out = array(
			'challenge' => null,
			'prefs'     => Prefs::get( $user_id ),
			'user'      => array( 'name' => self::first_name( $user_id ) ),
			'today'     => self::today()->format( 'Y-m-d' ),
		);
		if ( current_user_can( 'manage_options' ) ) {
			$out['admin'] = array( 'remove_data' => (bool) get_option( 'hundreddays_remove_data' ) );
		}

		$ch = Repository::get_challenge( $user_id );
		if ( ! $ch ) {
			return $out;
		}

		$cid   = (int) $ch['id'];
		$dur   = (int) $ch['duration'];
		$tday  = self::day_number( $ch );
		$goals = Repository::goals( $cid );

		$rec = array();
		foreach ( Repository::records( $cid ) as $r ) {
			$rec[ (int) $r['goal_id'] ][ (int) $r['day_number'] ] = array(
				's' => $r['status'],
				'v' => $r['value'],
				'n' => $r['note'],
			);
		}

		$boost = array();
		$open  = array();
		$plog  = array();
		foreach ( Repository::penalties( $cid ) as $p ) {
			$plog[] = array(
				'id'      => (int) $p['id'],
				'goal_id' => (int) $p['goal_id'],
				'trigger' => (int) $p['trigger_day'],
				'apply'   => (int) $p['apply_day'],
				'type'    => $p['type'],
				'text'    => $p['description'],
				'status'  => $p['status'],
			);
			if ( 'extra' === $p['type'] ) {
				$boost[ (int) $p['goal_id'] ][ (int) $p['apply_day'] ] = true;
			} elseif ( 'active' === $p['status'] ) {
				$open[] = array(
					'id'        => (int) $p['id'],
					'goal_id'   => (int) $p['goal_id'],
					'type'      => $p['type'],
					'text'      => $p['description'],
					'apply_day' => (int) $p['apply_day'],
				);
			}
		}

		$gs = array();
		foreach ( $goals as $g ) {
			$gs[ (int) $g['id'] ] = array(
				'done'   => 0,
				'missed' => 0,
				'total'  => 0,
				'due'    => 0,
				'run'    => 0,
				'best'   => 0,
			);
		}

		// One forward pass over every day builds the grid, goal stats and overall streaks.
		$grid       = array();
		$date       = self::parse( $ch['start_date'] );
		$run        = 0;
		$best       = 0;
		$done_days  = 0;
		$due_days   = 0;
		$check_ins  = 0;
		$unrecorded = 0;

		for ( $d = 1; $d <= $dur; $d++, $date = $date->modify( '+1 day' ) ) {
			$items = array();
			$nd    = 0;
			$nm    = 0;
			foreach ( $goals as $g ) {
				$gid = (int) $g['id'];
				if ( $d < (int) $g['start_day'] || ! self::is_scheduled( $g, $date ) ) {
					continue;
				}
				$r       = isset( $rec[ $gid ][ $d ] ) ? $rec[ $gid ][ $d ] : null;
				$s       = $r ? $r['s'] : 'pending';
				$b       = ! empty( $boost[ $gid ][ $d ] );
				$items[] = array(
					'g' => $gid,
					's' => $s,
					'v' => ( $r && null !== $r['v'] ) ? (float) $r['v'] : null,
					't' => (float) $g['target_value'] * ( $b ? 2 : 1 ),
					'n' => ( $r && ! empty( $r['n'] ) ) ? (string) $r['n'] : '',
					'b' => $b,
				);
				++$gs[ $gid ]['total'];
				if ( 'done' === $s ) {
					++$nd;
				} elseif ( 'missed' === $s ) {
					++$nm;
				}
				if ( $d <= $tday ) {
					$st = &$gs[ $gid ];
					if ( 'done' === $s ) {
						++$st['done'];
						++$st['due'];
						++$st['run'];
						$st['best'] = max( $st['best'], $st['run'] );
						++$check_ins;
					} elseif ( 'missed' === $s ) {
						++$st['missed'];
						++$st['due'];
						$st['run'] = 0;
					} elseif ( $d < $tday ) {
						++$st['due'];
						$st['run'] = 0; // Unrecorded past day: not "failed", but the streak can't continue.
					}
					unset( $st );
				}
			}

			$n = count( $items );
			if ( $d > $tday ) {
				$cell  = 'future';
				$items = array();
			} elseif ( 0 === $n ) {
				$cell = 'rest';
			} elseif ( $nd === $n ) {
				$cell = 'done';
			} elseif ( 0 === $nd && $nm > 0 ) {
				$cell = 'missed';
			} elseif ( $nd > 0 ) {
				$cell = 'partial';
			} else {
				$cell = ( $d === $tday ) ? 'today' : 'open';
			}

			if ( $d <= $tday && 'rest' !== $cell ) {
				if ( 'done' === $cell ) {
					++$run;
					++$done_days;
					++$due_days;
					$best = max( $best, $run );
				} elseif ( $d === $tday && 0 === $nm ) {
					// Today is still in progress - don't break the streak yet.
					null;
				} else {
					$run = 0;
					++$due_days;
				}
				if ( 'open' === $cell ) {
					++$unrecorded;
				}
			}

			$grid[] = array(
				'd'    => $d,
				'date' => $date->format( 'Y-m-d' ),
				'st'   => $cell,
				'it'   => $items,
			);
		}

		// Goals with their stats and lifecycle stage.
		$goal_out = array();
		foreach ( $goals as $g ) {
			$gid    = (int) $g['id'];
			$s      = $gs[ $gid ];
			$start  = (int) $g['start_day'];
			$window = max( 1, $dur - $start + 1 );
			$jd     = min( $tday, $dur ) - $start + 1;
			if ( $tday < 1 || ( 0 === $s['done'] + $s['missed'] ) ) {
				$stage = 'goals';
			} else {
				$ratio = max( 0, $jd ) / $window;
				$stage = $ratio >= 1 ? 'finished' : ( $ratio >= 0.75 ? 'almost' : ( $ratio >= 0.5 ? 'halfway' : 'started' ) );
			}
			$goal_out[] = array(
				'id'          => $gid,
				'title'       => $g['title'],
				'icon'        => $g['icon'],
				'type'        => $g['tracking_type'],
				'target'      => (float) $g['target_value'],
				'unit'        => $g['target_unit'],
				'frequency'   => $g['frequency'],
				'days'        => array_values( array_filter( array_map( 'intval', explode( ',', (string) $g['frequency_days'] ) ) ) ),
				'consequence' => $g['consequence'],
				'cons_text'   => $g['consequence_text'],
				'detail'      => array(
					'type'    => $g['detail_type'] ?? 'none',
					'label'   => $g['detail_label'] ?? '',
					'options' => array_values( array_filter( array_map( 'trim', explode( ',', (string) ( $g['detail_options'] ?? '' ) ) ) ) ),
				),
				'start_day'   => $start,
				'stage'       => $stage,
				'stats'       => array(
					'done'      => $s['done'],
					'missed'    => $s['missed'],
					'total'     => $s['total'],
					'remaining' => max( 0, $s['total'] - $s['done'] - $s['missed'] ),
					'pct'       => $s['total'] ? (int) round( $s['done'] / $s['total'] * 100 ) : 0,
					'rate'      => $s['due'] ? (int) round( $s['done'] / $s['due'] * 100 ) : 0,
					'streak'    => $s['run'],
					'best'      => $s['best'],
				),
			);
		}

		$shown               = max( 0, min( $tday, $dur ) );
		$stage               = $tday < 1 ? 'goals' : ( $tday >= $dur ? 'finished' : ( $tday >= $dur * 0.75 ? 'almost' : ( $tday >= $dur * 0.5 ? 'halfway' : 'started' ) ) );
		$out['challenge']    = array(
			'id'            => $cid,
			'title'         => $ch['title'],
			'start_date'    => $ch['start_date'],
			'end_date'      => ( $ch['end_date'] ?? '' ),
			'duration'      => $dur,
			'today_day'     => $tday,
			'stage'         => $stage,
			'days_to_start' => max( 0, 1 - $tday ),
		);
		$out['summary']      = array(
			'streak'     => $run,
			'best'       => $best,
			'done_days'  => $done_days,
			'rate'       => $due_days ? (int) round( $done_days / $due_days * 100 ) : 0,
			'time_pct'   => (int) round( $shown / $dur * 100 ),
			'check_ins'  => $check_ins,
			'unrecorded' => $unrecorded,
		);
		$out['goals']        = $goal_out;
		$out['grid']         = $grid;
		$out['penalties']    = $open;
		$out['penalty_log']  = $plog;
		$out['achievements'] = self::achievements( $tday, $dur, $run, $best, $done_days, $check_ins );
		$out['journey']      = self::journey( $ch, $tday, $best );
		$out['celebration']  = self::celebration( $ch, $tday, $out['prefs'] );
		return $out;
	}

	/* ------------------------------------------------------------ Celebrations */

	private static function celebration( array $ch, int $tday, array $prefs ): ?array {
		if ( empty( $prefs['milestones'] ) || $tday < 1 ) {
			return null;
		}
		$dur  = (int) $ch['duration'];
		$seen = array_map( 'intval', array_filter( explode( ',', (string) $ch['celebrated'] ) ) );
		$new  = array_filter(
			self::milestones( $dur ),
			static function ( $m ) use ( $tday, $seen ) {
				return $m <= $tday && ! in_array( $m, $seen, true );
			}
		);
		if ( ! $new ) {
			return null;
		}
		$m = max( $new );
		return array(
			'day' => $m,
			'big' => ( $m === $dur ),
		);
	}

	/* ------------------------------------------------------------ Achievements */

	private static function achievements( int $tday, int $dur, int $run, int $best, int $done_days, int $check_ins ): array {
		$list = array(
			array( 'first', '🌱', __( 'First step', '100-days-challenge-tracker' ), __( 'Complete your first goal.', '100-days-challenge-tracker' ), $check_ins >= 1 ),
			array( 'streak3', '🔥', __( '3-day streak', '100-days-challenge-tracker' ), __( 'Finish every goal 3 days in a row.', '100-days-challenge-tracker' ), $best >= 3 ),
			array( 'streak7', '🚀', __( 'One full week', '100-days-challenge-tracker' ), __( 'Finish every goal 7 days in a row.', '100-days-challenge-tracker' ), $best >= 7 ),
			array( 'streak14', '⚡', __( 'Two weeks strong', '100-days-challenge-tracker' ), __( 'Finish every goal 14 days in a row.', '100-days-challenge-tracker' ), $best >= 14 ),
			array( 'streak30', '💎', __( '30-day streak', '100-days-challenge-tracker' ), __( 'Finish every goal 30 days in a row.', '100-days-challenge-tracker' ), $best >= 30 ),
			array( 'perfect', '⭐', __( 'Perfect day', '100-days-challenge-tracker' ), __( 'Finish all goals in a single day.', '100-days-challenge-tracker' ), $done_days >= 1 ),
			array( 'days10', '🎯', __( '10 perfect days', '100-days-challenge-tracker' ), __( 'Have 10 days where every goal is done.', '100-days-challenge-tracker' ), $done_days >= 10 ),
			array( 'days50', '🏅', __( '50 perfect days', '100-days-challenge-tracker' ), __( 'Have 50 days where every goal is done.', '100-days-challenge-tracker' ), $done_days >= 50 ),
			array( 'checks50', '💪', __( '50 goals done', '100-days-challenge-tracker' ), __( 'Tick off 50 goals in total.', '100-days-challenge-tracker' ), $check_ins >= 50 ),
			array( 'checks200', '🏋️', __( '200 goals done', '100-days-challenge-tracker' ), __( 'Tick off 200 goals in total.', '100-days-challenge-tracker' ), $check_ins >= 200 ),
			array( 'half', '🟡', __( 'Halfway there', '100-days-challenge-tracker' ), __( 'Reach the middle of your challenge.', '100-days-challenge-tracker' ), $tday >= (int) round( $dur / 2 ) ),
			array( 'finish', '🏆', __( 'Challenge complete', '100-days-challenge-tracker' ), __( 'Reach the last day.', '100-days-challenge-tracker' ), $tday >= $dur ),
		);
		$out  = array();
		foreach ( $list as $a ) {
			$out[] = array(
				'id'     => $a[0],
				'icon'   => $a[1],
				'title'  => $a[2],
				'text'   => $a[3],
				'earned' => (bool) $a[4],
			);
		}
		return $out;
	}

	/* ----------------------------------------------------------------- Journey */

	private static function journey( array $ch, int $tday, int $best ): array {
		$dur  = (int) $ch['duration'];
		$ms   = self::milestones( $dur );
		$info = array(
			1   => array( '🚀', __( 'Started the challenge', '100-days-challenge-tracker' ) ),
			7   => array( '🔥', __( 'First 7-day streak', '100-days-challenge-tracker' ) ),
			'q' => array( '🎯', __( 'Quarter completed', '100-days-challenge-tracker' ) ),
			'h' => array( '🏆', __( 'Halfway!', '100-days-challenge-tracker' ) ),
			'a' => array( '🔥', __( 'Almost there!', '100-days-challenge-tracker' ) ),
			'n' => array( '⚡', __( 'Final stretch', '100-days-challenge-tracker' ) ),
			'f' => array( '🎉', __( 'Completed!', '100-days-challenge-tracker' ) ),
		);
		$keys = array(
			1                          => 1,
			7                          => 7,
			(int) round( $dur * 0.25 ) => 'q',
			(int) round( $dur * 0.5 )  => 'h',
			(int) round( $dur * 0.75 ) => 'a',
			(int) round( $dur * 0.9 )  => 'n',
			$dur                       => 'f',
		);
		$out  = array();
		foreach ( $ms as $d ) {
			$k     = $keys[ $d ] ?? 'f';
			$reach = $tday >= $d;
			if ( 7 === $d ) {
				$reach = $best >= 7;
			}
			$out[] = array(
				'day'     => $d,
				'date'    => self::date_for_day( $ch, $d ),
				'icon'    => $info[ $k ][0],
				'title'   => $info[ $k ][1],
				'reached' => $reach,
			);
		}
		return $out;
	}
}

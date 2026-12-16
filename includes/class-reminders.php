<?php
/**
 * Optional daily e-mail reminder, sent once per day at the hour the user chose (site time zone).
 *
 * @package HundredDaysChallenge
 */

namespace HundredDaysChallenge;

defined( 'ABSPATH' ) || exit;

final class Reminders {

	public static function init(): void {
		add_action( 'hundreddays_hourly', array( __CLASS__, 'run' ) );
		if ( ! wp_next_scheduled( 'hundreddays_hourly' ) ) {
			wp_schedule_event( time() + 300, 'hourly', 'hundreddays_hourly' );
		}
	}

	public static function run(): void {
		$now   = new \DateTimeImmutable( 'now', wp_timezone() );
		$hour  = (int) $now->format( 'G' );
		$today = $now->format( 'Y-m-d' );
		$users = get_users(
			array(
				'meta_key' => Prefs::KEY,
				'fields'   => 'ID',
			)
		); // phpcs:ignore WordPress.DB.SlowDBQuery

		foreach ( $users as $uid ) {
			$uid   = (int) $uid;
			$prefs = Prefs::get( $uid );
			if ( empty( $prefs['remind_daily'] ) || (int) $prefs['remind_hour'] !== $hour || get_user_meta( $uid, 'hundreddays_last_reminder', true ) === $today ) {
				continue;
			}
			try {
				$state = Engine::state( $uid );
				if ( empty( $state['challenge'] ) ) {
					continue;
				}
				$day  = (int) $state['challenge']['today_day'];
				$cell = $state['grid'][ $day - 1 ] ?? null;
				if ( $day < 1 || ! $cell || empty( $cell['it'] ) ) {
					continue;
				}
				$left = count(
					array_filter(
						$cell['it'],
						static function ( $i ) {
							return 'pending' === $i['s'];
						}
					)
				);
				if ( 0 === $left ) {
					continue;
				}
				$user   = get_userdata( $uid );
				$streak = (int) $state['summary']['streak'];
				/* translators: %d: number of goals left today */
				$body = sprintf( _n( 'You have %d goal waiting for you today.', 'You have %d goals waiting for you today.', $left, '100-days-challenge-tracker' ), $left );
				if ( ! empty( $prefs['remind_streak'] ) && $streak > 0 ) {
					/* translators: %d: streak length in days */
					$body .= "\n\n" . sprintf( _n( '🔥 Your streak is %d day. Keep it alive!', '🔥 Your streak is %d days. Keep it alive!', $streak, '100-days-challenge-tracker' ), $streak );
				}
				$body .= "\n\n" . admin_url( 'admin.php?page=hundreddays-today' );
				wp_mail( $user->user_email, __( '☀️ Time for your 100 Days Challenge', '100-days-challenge-tracker' ), $body );
				update_user_meta( $uid, 'hundreddays_last_reminder', $today );
			} catch ( \Throwable $e ) {
				Logger::log( 'Reminder failed: ' . $e->getMessage(), array( 'user' => $uid ) );
			}
		}
	}
}

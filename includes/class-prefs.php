<?php
/**
 * Per-user preferences (stored in user meta).
 *
 * @package HundredDaysChallenge
 */

namespace HundredDaysChallenge;

defined( 'ABSPATH' ) || exit;

final class Prefs {
	const KEY = 'hundreddays_prefs';

	public static function defaults(): array {
		return array(
			'theme'         => 'light',
			'density'       => 'comfortable',
			'remind_daily'  => false,
			'remind_hour'   => 20,
			'remind_streak' => true,
			'milestones'    => true,
		);
	}

	public static function get( int $user_id ): array {
		$saved = get_user_meta( $user_id, self::KEY, true );
		return wp_parse_args( is_array( $saved ) ? $saved : array(), self::defaults() );
	}

	public static function save( int $user_id, array $in ): array {
		$prefs = self::get( $user_id );
		if ( isset( $in['theme'] ) && in_array( $in['theme'], array( 'light', 'dark' ), true ) ) {
			$prefs['theme'] = $in['theme'];
		}
		if ( isset( $in['density'] ) && in_array( $in['density'], array( 'comfortable', 'compact' ), true ) ) {
			$prefs['density'] = $in['density'];
		}
		foreach ( array( 'remind_daily', 'remind_streak', 'milestones' ) as $flag ) {
			if ( isset( $in[ $flag ] ) ) {
				$prefs[ $flag ] = (bool) $in[ $flag ];
			}
		}
		if ( isset( $in['remind_hour'] ) ) {
			$prefs['remind_hour'] = max( 0, min( 23, (int) $in['remind_hour'] ) );
		}
		update_user_meta( $user_id, self::KEY, $prefs );
		return $prefs;
	}
}

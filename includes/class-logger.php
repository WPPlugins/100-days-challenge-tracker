<?php
/**
 * Technical log for administrators (never shown to normal users).
 *
 * @package HundredDaysChallenge
 */

namespace HundredDaysChallenge;

defined( 'ABSPATH' ) || exit;

final class Logger {
	const OPTION = 'hundreddays_log';
	const MAX    = 50;

	public static function log( string $message, array $context = array() ): void {
		$log = self::all();
		array_unshift(
			$log,
			array(
				't' => gmdate( 'c' ),
				'm' => $message,
				'c' => wp_json_encode( $context ),
			)
		);
		update_option( self::OPTION, array_slice( $log, 0, self::MAX ), false );
	}

	public static function all(): array {
		$log = get_option( self::OPTION, array() );
		return is_array( $log ) ? $log : array();
	}

	public static function clear(): void {
		delete_option( self::OPTION );
	}
}

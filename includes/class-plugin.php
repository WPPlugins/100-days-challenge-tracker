<?php
/**
 * Paths, URLs and the version number.
 *
 * @package HundredDaysChallenge
 */

namespace HundredDaysChallenge;

defined( 'ABSPATH' ) || exit;

/**
 * Small bootstrap helper.
 */
final class Plugin {

	const VERSION = '1.0.2';

	/**
	 * Absolute path of the main plugin file.
	 *
	 * @var string
	 */
	private static $file = '';

	/**
	 * Remember the main plugin file.
	 *
	 * @param string $file Main plugin file (__FILE__).
	 */
	public static function boot( string $file ): void {
		self::$file = $file;
	}

	/**
	 * Absolute path inside the plugin folder.
	 *
	 * @param string $rel Relative path.
	 */
	public static function path( string $rel = '' ): string {
		return plugin_dir_path( self::$file ) . ltrim( $rel, '/' );
	}

	/**
	 * URL inside the plugin folder.
	 *
	 * @param string $rel Relative path.
	 */
	public static function url( string $rel = '' ): string {
		return plugin_dir_url( self::$file ) . ltrim( $rel, '/' );
	}
}

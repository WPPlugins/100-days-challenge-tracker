<?php
/**
 * Plugin Name:       100 Days Challenge Tracker
 * Description:       Track daily goals, habits and streaks in a 100-day challenge, with a public progress page and share buttons.
 * Version:           1.0.2
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            Owadud Bhuiyan
 * Author URI:        https://owadud.com
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       100-days-challenge-tracker
 * Domain Path:       /languages
 *
 * @package HundredDaysChallenge
 */

namespace HundredDaysChallenge;

defined( 'ABSPATH' ) || exit;

require_once plugin_dir_path( __FILE__ ) . 'includes/class-plugin.php';

Plugin::boot( __FILE__ );

require_once Plugin::path( 'includes/class-logger.php' );
require_once Plugin::path( 'includes/class-prefs.php' );
require_once Plugin::path( 'includes/class-installer.php' );
require_once Plugin::path( 'includes/class-repository.php' );
require_once Plugin::path( 'includes/class-engine.php' );
require_once Plugin::path( 'includes/class-migrator.php' );
require_once Plugin::path( 'includes/class-privacy.php' );
require_once Plugin::path( 'includes/class-rest.php' );
require_once Plugin::path( 'includes/class-reminders.php' );
require_once Plugin::path( 'admin/class-admin.php' );
require_once Plugin::path( 'public/class-frontend.php' );

register_activation_hook( __FILE__, array( Installer::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( Installer::class, 'deactivate' ) );

add_action(
	'plugins_loaded',
	static function () {
		Installer::maybe_upgrade();
		Migrator::init();
		Privacy::init();
		Admin::init();
		Rest::init();
		Reminders::init();
		Frontend::init();
	}
);

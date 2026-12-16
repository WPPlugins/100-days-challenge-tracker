<?php
/**
 * Admin menu, assets and the single mount point for the app.
 *
 * @package HundredDaysChallenge
 */

namespace HundredDaysChallenge;

defined( 'ABSPATH' ) || exit;

final class Admin {

	/** @return array<string,string> slug => view */
	private static function views(): array {
		return array(
			'hundreddays'              => 'dashboard',
			'hundreddays-today'        => 'today',
			'hundreddays-goals'        => 'goals',
			'hundreddays-progress'     => 'progress',
			'hundreddays-achievements' => 'achievements',
			'hundreddays-settings'     => 'settings',
		);
	}

	public static function init(): void {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_filter( 'admin_body_class', array( __CLASS__, 'body_class' ) );
	}

	private static function slug(): string {
		return isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	}

	private static function is_ours(): bool {
		return array_key_exists( self::slug(), self::views() );
	}

	public static function menu(): void {
		$cap    = Rest::capability();
		$labels = array(
			'hundreddays'              => __( 'Dashboard', '100-days-challenge-tracker' ),
			'hundreddays-today'        => __( 'Today', '100-days-challenge-tracker' ),
			'hundreddays-goals'        => __( 'My Goals', '100-days-challenge-tracker' ),
			'hundreddays-progress'     => __( 'Progress', '100-days-challenge-tracker' ),
			'hundreddays-achievements' => __( 'Achievements', '100-days-challenge-tracker' ),
			'hundreddays-settings'     => __( 'Settings', '100-days-challenge-tracker' ),
		);
		add_menu_page( __( '100 Days Challenge', '100-days-challenge-tracker' ), __( '100 Days Challenge', '100-days-challenge-tracker' ), $cap, 'hundreddays', array( __CLASS__, 'render' ), 'dashicons-flag' );
		foreach ( $labels as $slug => $label ) {
			add_submenu_page( 'hundreddays', $label, $label, $cap, $slug, array( __CLASS__, 'render' ) );
		}
	}

	public static function body_class( $classes ) {
		return self::is_ours() ? $classes . ' hdc-admin' : $classes;
	}

	public static function assets(): void {
		if ( ! self::is_ours() ) {
			return;
		}
		wp_enqueue_style( 'hundreddays-app', Plugin::url( 'admin/css/app.css' ), array(), Plugin::VERSION );
		wp_enqueue_script( 'hundreddays-app', Plugin::url( 'admin/js/app.js' ), array( 'wp-i18n' ), Plugin::VERSION, true );
		wp_set_script_translations( 'hundreddays-app', '100-days-challenge-tracker' );

		$pages = array();
		foreach ( self::views() as $slug => $view ) {
			$pages[ $view ] = admin_url( 'admin.php?page=' . $slug );
		}
		$config = array(
			'root'    => esc_url_raw( rest_url( Rest::NS ) ),
			'nonce'   => wp_create_nonce( 'wp_rest' ),
			'view'    => self::views()[ self::slug() ],
			'pages'   => $pages,
			'isAdmin' => current_user_can( 'manage_options' ),
		);
		wp_add_inline_script( 'hundreddays-app', 'window.hundreddaysApp = ' . wp_json_encode( $config ) . ';', 'before' );
	}

	public static function render(): void {
		?>
		<h1 class="screen-reader-text"><?php esc_html_e( '100 Days Challenge', '100-days-challenge-tracker' ); ?></h1>
		<div id="hdc-app" class="hdc-root">
			<noscript><p><?php esc_html_e( 'Please turn on JavaScript to use your 100 Days Challenge.', '100-days-challenge-tracker' ); ?></p></noscript>
			<p class="hdc-boot" role="status"><?php esc_html_e( 'Loading your challenge…', '100-days-challenge-tracker' ); ?></p>
		</div>
		<?php
	}
}

<?php
/**
 * Public, read-only "challenge update" for the front-end.
 * Two ways to show it: automatically on a chosen page, or with the [hundred_days_challenge] shortcode.
 * Privacy first: nothing is shared until the owner turns it on, and the owner picks what visitors see.
 *
 * @package HundredDaysChallenge
 */

namespace HundredDaysChallenge;

defined( 'ABSPATH' ) || exit;

final class Frontend {
	const META     = 'hundreddays_public';
	const INDEX    = 'hundreddays_pub_index';
	const SECTIONS = array( 'today', 'stats', 'goals', 'penalties', 'grid', 'journey' );

	public static function init(): void {
		add_shortcode( 'hundred_days_challenge', array( __CLASS__, 'shortcode' ) );
		if ( get_option( 'hundreddays_legacy_shortcode' ) ) {
			add_shortcode( 'hundred_days', array( __CLASS__, 'shortcode' ) ); // Only on sites upgraded from the pre-release version.
		}
		add_filter( 'the_content', array( __CLASS__, 'inject' ) );
		add_action( 'wp_head', array( __CLASS__, 'social_meta' ), 5 );
		add_action(
			'save_post',
			static function () {
				delete_transient( 'hundreddays_sc_posts' );
			}
		);
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'maybe_enqueue' ) );
		add_filter( 'script_loader_tag', array( __CLASS__, 'no_optimize_tag' ), 10, 2 );
		add_filter( 'style_loader_tag', array( __CLASS__, 'no_optimize_tag' ), 10, 2 );
		add_action( 'init', array( __CLASS__, 'maybe_purge_on_upgrade' ), 20 );
		add_action( 'init', array( __CLASS__, 'maybe_enable_penalties' ), 21 );
		add_action( 'template_redirect', array( __CLASS__, 'go' ), 1 );
	}

	/* ---------------------------------------------------------------- Settings */

	public static function defaults(): array {
		return array(
			'enabled'        => false,
			'mode'           => 'page',
			'page_id'        => 0,
			'position'       => 'after',
			'sections'       => array( 'stats', 'goals', 'penalties', 'grid' ),
			'hide_missed'    => false,
			'visibility'     => 'everyone',
			'show_details'   => true,
			'share_enabled'  => true,
			'share_networks' => array( 'facebook', 'linkedin', 'x', 'whatsapp', 'copy' ),
			'share_tags'     => '',
		);
	}

	public static function settings( int $uid ): array {
		$s = get_user_meta( $uid, self::META, true );
		return wp_parse_args( is_array( $s ) ? $s : array(), self::defaults() );
	}

	/** @return array|\WP_Error */
	public static function save( int $uid, array $in ) {
		$s                = self::settings( $uid );
		$s['enabled']     = ! empty( $in['enabled'] );
		$s['mode']        = in_array( $in['mode'] ?? '', array( 'page', 'shortcode' ), true ) ? $in['mode'] : 'page';
		$s['position']    = in_array( $in['position'] ?? '', array( 'after', 'before', 'replace' ), true ) ? $in['position'] : 'after';
		$s['sections']    = array_values( array_intersect( self::SECTIONS, (array) ( $in['sections'] ?? array() ) ) );
		$s['hide_missed'] = ! empty( $in['hide_missed'] );
		$s['visibility']  = in_array( $in['visibility'] ?? '', array( 'everyone', 'logged_in' ), true ) ? $in['visibility'] : 'everyone';

		if ( array_key_exists( 'details', $in ) ) {
			$s['show_details'] = ! empty( $in['details'] );
		}
		if ( array_key_exists( 'share', $in ) ) {
			$s['share_enabled'] = ! empty( $in['share'] );
		}
		if ( isset( $in['networks'] ) ) {
			$s['share_networks'] = array_values( array_intersect( array_keys( self::networks() ), (array) $in['networks'] ) );
		}
		if ( isset( $in['tags'] ) ) {
			$s['share_tags'] = self::clean_tags( (string) $in['tags'] );
		}

		$pid = (int) ( $in['page_id'] ?? 0 );
		if ( $pid && ( 'page' !== get_post_type( $pid ) || 'publish' !== get_post_status( $pid ) ) ) {
			$pid = 0;
		}
		$s['page_id'] = $pid;

		if ( $s['enabled'] && 'page' === $s['mode'] && ! $pid ) {
			return new \WP_Error( 'hundreddays_invalid', __( 'Please choose which page should show your challenge.', '100-days-challenge-tracker' ), array( 'status' => 400 ) );
		}
		update_user_meta( $uid, self::META, $s );
		self::reindex( $uid, $s );
		self::bust( $uid, true );
		return $s;
	}

	/** Share targets: label, badge text. Colours live in the stylesheet. */
	public static function networks(): array {
		return array(
			'facebook' => array( 'Facebook', 'f' ),
			'linkedin' => array( 'LinkedIn', 'in' ),
			'x'        => array( 'X', 'X' ),
			'whatsapp' => array( 'WhatsApp', 'W' ),
			'telegram' => array( 'Telegram', 'T' ),
			'email'    => array( __( 'Email', '100-days-challenge-tracker' ), '✉' ),
			'copy'     => array( __( 'Copy link', '100-days-challenge-tracker' ), '🔗' ),
		);
	}

	/** "100days, my goals" -> "#100days #mygoals" (letters, numbers, underscore; max 5). */
	private static function clean_tags( string $v ): string {
		$out = array();
		foreach ( preg_split( '/[\s,]+/', $v, -1, PREG_SPLIT_NO_EMPTY ) as $t ) {
			$t = preg_replace( '/[^\p{L}\p{N}_]/u', '', $t );
			if ( '' !== $t ) {
				$out[] = '#' . $t;
			}
			if ( count( $out ) >= 5 ) {
				break;
			}
		}
		return implode( ' ', $out );
	}

	/** Small lookup table so front-end requests never need a user query. */
	private static function index(): array {
		$idx = get_option( self::INDEX, array() );
		return array(
			'pages' => isset( $idx['pages'] ) && is_array( $idx['pages'] ) ? $idx['pages'] : array(),
			'users' => isset( $idx['users'] ) && is_array( $idx['users'] ) ? array_map( 'intval', $idx['users'] ) : array(),
		);
	}

	private static function reindex( int $uid, array $s ): void {
		$idx          = self::index();
		$idx['users'] = array_values( array_diff( $idx['users'], array( $uid ) ) );
		$idx['pages'] = array_filter(
			$idx['pages'],
			static function ( $u ) use ( $uid ) {
				return (int) $u !== $uid;
			}
		);
		if ( $s['enabled'] ) {
			$idx['users'][] = $uid;
			if ( 'page' === $s['mode'] && $s['page_id'] ) {
				$idx['pages'][ (int) $s['page_id'] ] = $uid;
			}
		}
		update_option( self::INDEX, $idx );
	}

	/** Everything the settings screen needs. */
	public static function admin_payload( int $uid ): array {
		$s     = self::settings( $uid );
		$pages = array();
		foreach ( get_pages(
			array(
				'post_status' => 'publish',
				'number'      => 300,
				'sort_column' => 'post_title',
			)
		) as $p ) {
			$pages[] = array(
				'id'    => (int) $p->ID,
				'title' => '' !== $p->post_title ? $p->post_title : __( '(no title)', '100-days-challenge-tracker' ),
			);
		}
		return array(
			'settings'     => $s,
			'pages'        => $pages,
			'shortcode'    => '[hundred_days_challenge]',
			'page_url'     => $s['page_id'] ? (string) get_permalink( $s['page_id'] ) : '',
			'new_page_url' => admin_url( 'post-new.php?post_type=page' ),
			'networks'     => array_map(
				static function ( $n ) {
					return $n[0]; },
				self::networks()
			),
		);
	}

	/** Called after any change so visitors see fresh data. */
	public static function bust( int $uid, bool $force = false ): void {
		update_user_meta( $uid, 'hundreddays_pub_ver', (string) microtime( true ) );
		if ( $force || ! get_transient( 'hundreddays_purge_lock_' . $uid ) ) {
			set_transient( 'hundreddays_purge_lock_' . $uid, 1, 30 ); // At most one purge per 30 s while the owner taps through goals.
			self::purge_caches( $uid );
		}
	}

	/** Posts/pages that use the shortcode (cached; refreshed when any post is saved). */
	private static function shortcode_post_ids(): array {
		$ids = get_transient( 'hundreddays_sc_posts' );
		if ( ! is_array( $ids ) ) {
			$ids = get_posts(
				array(
					'post_type'      => 'any',
					'post_status'    => 'publish',
					's'              => '[hundred_days_challenge',
					'posts_per_page' => 30,
					'fields'         => 'ids',
					'no_found_rows'  => true,
				)
			);
			set_transient( 'hundreddays_sc_posts', array_map( 'intval', (array) $ids ), 6 * HOUR_IN_SECONDS );
		}
		return $ids;
	}

	/**
	 * Full-page caches (WP Rocket, LiteSpeed, W3TC, WP Super Cache, SiteGround...) would otherwise keep serving
	 * the old widget to guests. Best effort: purge the pages that show it. Other setups can hook `hundreddays_purge_caches`.
	 */
	public static function purge_caches( int $uid ): void {
		$s   = self::settings( $uid );
		$ids = self::shortcode_post_ids();
		if ( ! empty( $s['page_id'] ) ) {
			$ids[] = (int) $s['page_id'];
		}
		foreach ( array_unique( array_map( 'intval', (array) $ids ) ) as $id ) {
			if ( function_exists( 'rocket_clean_post' ) ) {
				rocket_clean_post( $id ); }
			if ( function_exists( 'w3tc_flush_post' ) ) {
				w3tc_flush_post( $id ); }
			if ( function_exists( 'wp_cache_post_change' ) ) {
				wp_cache_post_change( $id ); }
			if ( function_exists( 'sg_cachepress_purge_cache' ) ) {
				sg_cachepress_purge_cache( get_permalink( $id ) ); }
			do_action( 'litespeed_purge_post', $id ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Documented hook of the LiteSpeed Cache plugin.
			clean_post_cache( $id );
		}
		do_action( 'hundreddays_purge_caches', $uid, $ids );
	}

	/* --------------------------------------------------------------- Delivery */

	/**
	 * Tells minify / combine / "delay JavaScript" features (WP Rocket, Autoptimize, LiteSpeed, SiteGround,
	 * Cloudflare Rocket Loader) to leave our two small files alone, so the popup and share buttons always run.
	 */
	public static function no_optimize_tag( $tag, $handle ) {
		if ( ! in_array( $handle, array( 'hundreddays-front', 'hundreddays-app' ), true ) ) {
			return $tag;
		}
		return preg_replace( '/<(script|link) /', '<$1 data-no-optimize="1" data-no-defer="1" data-no-minify="1" data-cfasync="false" data-wpfc-render="false" ', $tag, 1 );
	}

	/**
	 * Once: owners who already publish their goals also get the new "Penalties" part switched on
	 * (they can still turn it off in the settings).
	 */
	public static function maybe_enable_penalties(): void {
		if ( get_option( 'hundreddays_penalties_default' ) ) {
			return;
		}
		update_option( 'hundreddays_penalties_default', 1, false );
		foreach ( self::index()['users'] as $uid ) {
			$s = self::settings( (int) $uid );
			if ( in_array( 'goals', $s['sections'], true ) && ! in_array( 'penalties', $s['sections'], true ) ) {
				$s['sections'][] = 'penalties';
				update_user_meta( (int) $uid, self::META, $s );
				self::bust( (int) $uid );
			}
		}
	}

	/** After every plugin update, drop cached copies of the public page so visitors get the new markup. */
	public static function maybe_purge_on_upgrade(): void {
		if ( get_option( 'hundreddays_plugin_ver' ) !== Plugin::VERSION ) {
			update_option( 'hundreddays_plugin_ver', Plugin::VERSION );
			foreach ( self::index()['users'] as $uid ) {
				self::purge_caches( (int) $uid );
			}
		}
	}

	public static function maybe_enqueue(): void {
		if ( ! is_singular() ) {
			return;
		}
		$post = get_queried_object();
		$idx  = self::index();
		if ( $post && ( isset( $idx['pages'][ $post->ID ] ) || self::has_widget( (string) $post->post_content ) ) ) {
			self::enqueue();
		}
	}

	/**
	 * Does this content contain the widget shortcode?
	 *
	 * @param string $content Post content.
	 */
	private static function has_widget( string $content ): bool {
		return has_shortcode( $content, 'hundred_days_challenge' ) || ( get_option( 'hundreddays_legacy_shortcode' ) && has_shortcode( $content, 'hundred_days' ) );
	}

	/**
	 * Load the widget stylesheet and script (regular enqueue, in the footer).
	 */
	private static function enqueue(): void {
		wp_enqueue_style( 'hundreddays-front', Plugin::url( 'public/css/front.css' ), array(), Plugin::VERSION );
		wp_enqueue_script( 'hundreddays-front', Plugin::url( 'public/js/front.js' ), array(), Plugin::VERSION, true );
	}

	public static function inject( $content ) {
		if ( is_admin() || ! is_singular( 'page' ) || ! in_the_loop() || ! is_main_query() ) {
			return $content;
		}
		$idx = self::index();
		$pid = (int) get_the_ID();
		if ( empty( $idx['pages'][ $pid ] ) || self::has_widget( $content ) ) {
			return $content;
		}
		$html = self::render_for( (int) $idx['pages'][ $pid ], array() );
		if ( '' === $html ) {
			return $content;
		}
		$s = self::settings( (int) $idx['pages'][ $pid ] );
		if ( 'replace' === $s['position'] ) {
			return $html;
		}
		return 'before' === $s['position'] ? $html . $content : $content . $html;
	}

	public static function shortcode( $atts ): string {
		$atts = shortcode_atts(
			array(
				'user'     => '',
				'sections' => '',
				'share'    => '',
			),
			(array) $atts,
			'hundred_days_challenge'
		);
		$idx  = self::index();
		$uid  = (int) $atts['user'];
		if ( ! $uid ) {
			$post = get_post();
			if ( $post && in_array( (int) $post->post_author, $idx['users'], true ) ) {
				$uid = (int) $post->post_author;
			} elseif ( $idx['users'] ) {
				$uid = (int) $idx['users'][0];
			} else {
				$uid = get_current_user_id(); // Lets the owner preview before turning sharing on.
			}
		}
		return $uid ? self::render_for( $uid, $atts ) : '';
	}

	private static function render_for( int $uid, array $atts ): string {
		$s        = self::settings( $uid );
		$is_owner = get_current_user_id() === $uid;

		if ( ! $s['enabled'] ) {
			return $is_owner ? '<p class="hdc-pub-note">' . esc_html__( '👀 Only you can see this. Sharing is turned off — turn it on in 100 Days Challenge → Settings.', '100-days-challenge-tracker' ) . '</p>' : '';
		}
		if ( 'logged_in' === $s['visibility'] && ! is_user_logged_in() ) {
			return '';
		}

		$sections = $s['sections'];
		if ( ! empty( $atts['sections'] ) ) {
			$sections = array_values( array_intersect( self::SECTIONS, array_map( 'trim', explode( ',', (string) $atts['sections'] ) ) ) );
		}

		$share = array(
			'enabled'  => ! empty( $s['share_enabled'] ) && ! empty( $s['share_networks'] ) && 'no' !== strtolower( (string) ( $atts['share'] ?? '' ) ),
			'networks' => $s['share_networks'],
			'tags'     => $s['share_tags'],
			'url'      => self::current_url(),
			'uid'      => $uid,
			'pid'      => is_singular() ? (int) get_queried_object_id() : 0,
		);

		$cache = 'hundreddays_pub_' . md5( wp_json_encode( array( $uid, $sections, $s['hide_missed'], $s['show_details'], $share, Engine::today()->format( 'Ymd' ), get_user_meta( $uid, 'hundreddays_pub_ver', true ) ) ) );
		$html  = get_transient( $cache );
		if ( false === $html ) {
			$state = Engine::state( $uid );
			$html  = empty( $state['challenge'] ) ? '' : self::build( $state, $sections, (bool) $s['hide_missed'], $state['prefs']['theme'], $share, (bool) $s['show_details'] );
			set_transient( $cache, $html, 5 * MINUTE_IN_SECONDS );
		}
		if ( '' !== $html ) {
			self::enqueue();
		}
		return (string) $html;
	}

	/* ----------------------------------------------------------------- Sharing */

	private static function current_url(): string {
		$url = is_singular() ? (string) get_permalink() : '';
		return '' !== $url ? $url : home_url( '/' );
	}

	/** Plain-text update used for sharing and for the page preview. */
	public static function share_text( array $st, string $tags = '' ): array {
		$c    = $st['challenge'];
		$s    = $st['summary'];
		$dur  = (int) $c['duration'];
		$tday = (int) $c['today_day'];
		if ( $tday < 1 ) {
			/* translators: 1: challenge name, 2: days until start */
			$text = sprintf( _n( '🎯 My %1$s challenge starts in %2$d day!', '🎯 My %1$s challenge starts in %2$d days!', (int) $c['days_to_start'], '100-days-challenge-tracker' ), $c['title'], (int) $c['days_to_start'] );
		} elseif ( $tday > $dur ) {
			/* translators: 1: challenge name, 2: number of days */
			$text = sprintf( __( '🏆 I completed my %1$s challenge — %2$d days!', '100-days-challenge-tracker' ), $c['title'], $dur );
		} else {
			/* translators: 1: challenge name, 2: current day, 3: total days, 4: percent */
			$text = sprintf( __( '🎯 %1$s — Day %2$d of %3$d (%4$d%% complete)', '100-days-challenge-tracker' ), $c['title'], $tday, $dur, (int) $s['time_pct'] );
			if ( (int) $s['streak'] > 0 ) {
				/* translators: %d: streak in days */
				$text .= ' 🔥 ' . sprintf( __( '%d-day streak', '100-days-challenge-tracker' ), (int) $s['streak'] );
			}
		}
		/* translators: 1: perfect days, 2: completion rate */
		$desc = sprintf( __( '%1$d perfect days · %2$d%% completion rate', '100-days-challenge-tracker' ), (int) $s['done_days'], (int) $s['rate'] );
		return array(
			'title' => $c['title'],
			'text'  => trim( $text . ' ' . $tags ),
			'desc'  => $desc,
		);
	}

	/** Final destination for a network. Built on the server only - never put in the page HTML. */
	public static function share_url( string $net, array $msg, string $url ): string {
		$u = rawurlencode( $url );
		$t = rawurlencode( $msg['text'] );
		switch ( $net ) {
			case 'facebook':
				return 'https://www.facebook.com/sharer/sharer.php?u=' . $u . '&quote=' . $t;
			case 'linkedin':
				return 'https://www.linkedin.com/sharing/share-offsite/?url=' . $u;
			case 'x':
				return 'https://x.com/intent/post?text=' . $t . '&url=' . $u;
			case 'whatsapp':
				return 'https://wa.me/?text=' . rawurlencode( $msg['text'] . ' ' . $url );
			case 'telegram':
				return 'https://t.me/share/url?url=' . $u . '&text=' . $t;
			case 'email':
				return 'mailto:?subject=' . rawurlencode( $msg['title'] ) . '&body=' . rawurlencode( $msg['text'] . "\n\n" . $url );
		}
		return '';
	}

	/**
	 * Share row. Network buttons are ordinary links to THIS site (?hundreddays_go=facebook...), which then redirects to the network.
	 * That works with JavaScript off, delayed or broken, and ad / tracker blockers see no social-network address in the HTML.
	 * Only "Copy link" and the phone's share sheet need the script.
	 */
	private static function share_bar( array $st, array $share ): string {
		if ( empty( $share['enabled'] ) ) {
			return '';
		}
		$msg = self::share_text( $st, (string) $share['tags'] );
		$all = self::networks();
		$url = (string) $share['url'];

		$o  = '<div class="hdc-pub-out" data-title="' . esc_attr( $msg['title'] ) . '" data-text="' . esc_attr( $msg['text'] ) . '" data-url="' . esc_url( $url ) . '" data-copied="' . esc_attr__( '✅ Link copied!', '100-days-challenge-tracker' ) . '" data-failed="' . esc_attr__( 'Press Ctrl+C to copy the link.', '100-days-challenge-tracker' ) . '">';
		$o .= '<p class="hdc-pub-out-h">📣 ' . esc_html__( 'Share my progress', '100-days-challenge-tracker' ) . '</p><ul class="hdc-pub-out-list">';
		$o .= '<li><button type="button" class="hdc-pub-out-btn" data-net="native" hidden><span class="hdc-pub-out-ico" aria-hidden="true">↗</span><span>' . esc_html__( 'Share…', '100-days-challenge-tracker' ) . '</span></button></li>';
		foreach ( (array) $share['networks'] as $key ) {
			if ( ! isset( $all[ $key ] ) ) {
				continue;
			}
			$badge = '<span class="hdc-pub-out-ico" aria-hidden="true">' . esc_html( $all[ $key ][1] ) . '</span><span>' . esc_html( $all[ $key ][0] ) . '</span>';
			if ( 'copy' === $key ) {
				$o .= '<li><button type="button" class="hdc-pub-out-btn" data-net="copy" aria-label="' . esc_attr( $all[ $key ][0] ) . '">' . $badge . '</button></li>';
				continue;
			}
			/* translators: %s: network name */
			$aria = sprintf( __( 'Share on %s (opens in a new tab)', '100-days-challenge-tracker' ), $all[ $key ][0] );
			if ( 'email' === $key ) {
				$o .= '<li><a class="hdc-pub-out-btn" data-net="email" href="' . esc_url( self::share_url( 'email', $msg, $url ), array( 'mailto' ) ) . '" aria-label="' . esc_attr( $all[ $key ][0] ) . '">' . $badge . '</a></li>';
				continue;
			}
			$go = add_query_arg(
				array(
					'hundreddays_go' => $key,
					'hundreddays_u'  => (int) ( $share['uid'] ?? 0 ),
					'hundreddays_p'  => (int) ( $share['pid'] ?? 0 ),
				),
				home_url( '/' )
			);
			$o .= '<li><a class="hdc-pub-out-btn" data-net="' . esc_attr( $key ) . '" href="' . esc_url( $go ) . '" target="_blank" rel="noopener noreferrer nofollow" aria-label="' . esc_attr( $aria ) . '">' . $badge . '</a></li>';
		}
		return $o . '</ul><p class="hdc-pub-out-note" role="status" aria-live="polite"></p></div>';
	}

	/** Which owner's challenge does this post/page show? 0 = none. */
	private static function owner_for_post( $post ): int {
		$idx = self::index();
		if ( $post && isset( $idx['pages'][ $post->ID ] ) ) {
			return (int) $idx['pages'][ $post->ID ];
		}
		if ( $post && self::has_widget( (string) $post->post_content ) ) {
			return in_array( (int) $post->post_author, $idx['users'], true ) ? (int) $post->post_author : ( $idx['users'] ? (int) $idx['users'][0] : 0 );
		}
		return 0;
	}

	/** Cached plain-text update for an owner (also used for the page preview tags). */
	private static function message_for( int $uid ): array {
		$s   = self::settings( $uid );
		$key = 'hundreddays_pub_og_' . md5( wp_json_encode( array( $uid, Engine::today()->format( 'Ymd' ), get_user_meta( $uid, 'hundreddays_pub_ver', true ) ) ) );
		$msg = get_transient( $key );
		if ( ! is_array( $msg ) ) {
			$st  = Engine::state( $uid );
			$msg = empty( $st['challenge'] ) ? array() : self::share_text( $st, '' );
			set_transient( $key, $msg, 5 * MINUTE_IN_SECONDS );
		}
		if ( $msg && '' !== $s['share_tags'] ) {
			$msg['text'] = trim( $msg['text'] . ' ' . $s['share_tags'] );
		}
		return $msg;
	}

	/** Where a share link should send the visitor, or '' if sharing is not allowed. Pure logic, easy to test. */
	public static function resolve_share( string $net, int $uid, int $pid ): array {
		$idx = self::index();
		$all = self::networks();
		$url = $pid && 'publish' === get_post_status( $pid ) ? (string) get_permalink( $pid ) : '';
		$url = '' !== $url ? $url : home_url( '/' );
		if ( ! isset( $all[ $net ] ) || in_array( $net, array( 'copy', 'email' ), true ) || ! in_array( $uid, $idx['users'], true ) ) {
			return array(
				'to'   => '',
				'back' => $url,
			);
		}
		$s = self::settings( $uid );
		if ( empty( $s['enabled'] ) || empty( $s['share_enabled'] ) || ! in_array( $net, (array) $s['share_networks'], true ) || ( 'logged_in' === $s['visibility'] && ! is_user_logged_in() ) ) {
			return array(
				'to'   => '',
				'back' => $url,
			);
		}
		$msg = self::message_for( $uid );
		return array(
			'to'   => $msg ? self::share_url( $net, $msg, $url ) : '',
			'back' => $url,
		);
	}

	/**
	 * Hosts a share link may redirect to (nothing else is ever allowed).
	 *
	 * @param string[] $hosts Allowed hosts.
	 * @return string[]
	 */
	public static function share_hosts( $hosts ) {
		return array_merge( (array) $hosts, array( 'www.facebook.com', 'www.linkedin.com', 'x.com', 'wa.me', 't.me' ) );
	}

	/**
	 * Remove everything this plugin stores about a user (used by the privacy eraser).
	 *
	 * @param int $uid User ID.
	 */
	public static function forget_user( int $uid ): void {
		foreach ( array( self::META, 'hundreddays_prefs', 'hundreddays_pub_ver', 'hundreddays_last_reminder' ) as $key ) {
			delete_user_meta( $uid, $key );
		}
		self::reindex( $uid, array( 'enabled' => false ) );
	}

	/** Front controller for ?hundreddays_go=facebook&hundreddays_u=1&hundreddays_p=7 . The destination is built from stored data, never from the query string. */
	public static function go(): void {
		if ( empty( $_GET['hundreddays_go'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		$r = self::resolve_share(
			sanitize_key( wp_unslash( $_GET['hundreddays_go'] ) ), // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			absint( $_GET['hundreddays_u'] ?? 0 ), // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			absint( $_GET['hundreddays_p'] ?? 0 ) // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		);
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Standard constant honoured by page-cache plugins.
		}
		do_action( 'litespeed_control_set_nocache', 'share redirect' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Documented hook of the LiteSpeed Cache plugin.
		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow' );
		add_filter( 'allowed_redirect_hosts', array( __CLASS__, 'share_hosts' ) );
		wp_safe_redirect( '' !== $r['to'] ? $r['to'] : $r['back'], 302, '100 Days Challenge Tracker' );
		exit;
	}

	/**
	 * Labels for the penalty status chips.
	 *
	 * @return array<string,string>
	 */
	private static function penalty_labels(): array {
		return array(
			'done'     => __( '✅ Done', '100-days-challenge-tracker' ),
			'pending'  => __( '⏳ Pending', '100-days-challenge-tracker' ),
			'upcoming' => __( '📅 Upcoming', '100-days-challenge-tracker' ),
			'skipped'  => __( 'Skipped', '100-days-challenge-tracker' ),
			'missed'   => __( '❌ Not done', '100-days-challenge-tracker' ),
		);
	}

	/**
	 * Turns the stored penalties into display rows (text and status).
	 *
	 * @param array $st      Engine state.
	 * @param array $goalmap Goals by ID.
	 * @return array<int,array>
	 */
	private static function penalty_rows( array $st, array $goalmap ): array {
		$tday = (int) $st['challenge']['today_day'];
		$out  = array();
		foreach ( (array) ( $st['penalty_log'] ?? array() ) as $p ) {
			if ( empty( $goalmap[ (int) $p['goal_id'] ] ) ) {
				continue;
			}
			$g = $goalmap[ (int) $p['goal_id'] ];
			if ( 'extra' === $p['type'] ) {
				$unit   = trim( (string) $g['unit'] );
				$target = rtrim( rtrim( number_format( (float) $g['target'] * 2, 2, '.', '' ), '0' ), '.' ) . ( '' !== $unit ? ' ' . $unit : '' );
				/* translators: 1: doubled target, e.g. "60 minutes", 2: day number */
				$text   = sprintf( __( 'Target doubled to %1$s on Day %2$d', '100-days-challenge-tracker' ), $target, (int) $p['apply'] );
				$status = (int) $p['apply'] > $tday ? 'upcoming' : 'pending';
				foreach ( (array) ( $st['grid'][ (int) $p['apply'] - 1 ]['it'] ?? array() ) as $it ) {
					if ( (int) $it['g'] === (int) $g['id'] && in_array( $it['s'], array( 'done', 'missed' ), true ) ) {
						$status = $it['s'];
					}
				}
			} else {
				$text   = '' !== $p['text'] ? $p['text'] : __( 'Penalty', '100-days-challenge-tracker' );
				$status = 'done' === $p['status'] ? 'done' : ( 'skipped' === $p['status'] ? 'skipped' : 'pending' );
			}
			$out[] = array(
				'g'       => $g,
				'trigger' => (int) $p['trigger'],
				'apply'   => (int) $p['apply'],
				'type'    => $p['type'],
				'text'    => $text,
				'status'  => $status,
			);
		}
		return $out;
	}

	/** Open Graph / Twitter tags so shared links show a real preview. Skipped when an SEO plugin already does this. */
	public static function social_meta(): void {
		if ( ! is_singular() || apply_filters( 'hundreddays_output_social_meta', ! ( defined( 'WPSEO_VERSION' ) || defined( 'RANK_MATH_VERSION' ) || defined( 'AIOSEO_VERSION' ) ) ) === false ) {
			return;
		}
		$uid = self::owner_for_post( get_queried_object() );
		if ( ! $uid ) {
			return;
		}
		$s = self::settings( $uid );
		if ( empty( $s['enabled'] ) || 'everyone' !== $s['visibility'] || empty( $s['share_enabled'] ) ) {
			return;
		}
		$msg = self::message_for( $uid );
		if ( ! $msg ) {
			return;
		}
		$tags = array(
			'og:type'             => 'article',
			'og:title'            => $msg['text'],
			'og:description'      => $msg['desc'],
			'og:url'              => self::current_url(),
			'og:site_name'        => get_bloginfo( 'name' ),
			'twitter:card'        => 'summary',
			'twitter:title'       => $msg['text'],
			'twitter:description' => $msg['desc'],
		);
		foreach ( $tags as $k => $v ) {
			echo '<meta ' . esc_attr( 0 === strpos( $k, 'og:' ) ? 'property' : 'name' ) . '="' . esc_attr( $k ) . '" content="' . esc_attr( $v ) . '" />' . "\n";
		}
	}

	/* ------------------------------------------------------------------ HTML */

	private static function bar( int $p, string $label ): string {
		return '<div class="hdc-pub-bar" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="' . $p . '" aria-label="' . esc_attr( $label ) . '"><span style="width:' . $p . '%"></span></div>';
	}

	private static function date( string $ymd ): string {
		return wp_date( get_option( 'date_format' ), ( new \DateTimeImmutable( $ymd . ' 12:00:00', wp_timezone() ) )->getTimestamp() );
	}

	private static function build( array $st, array $sections, bool $hide_missed, string $theme, array $share = array(), bool $show_details = true ): string {
		$c    = $st['challenge'];
		$s    = $st['summary'];
		$dur  = (int) $c['duration'];
		$tday = (int) $c['today_day'];

		if ( $tday < 1 ) {
			/* translators: %d: days until the challenge starts */
			$line = sprintf( _n( 'Starts in %d day', 'Starts in %d days', (int) $c['days_to_start'], '100-days-challenge-tracker' ), (int) $c['days_to_start'] );
		} elseif ( $tday > $dur ) {
			$line = __( 'Challenge complete! 🎉', '100-days-challenge-tracker' );
		} else {
			/* translators: 1: current day, 2: total days */
			$line = sprintf( __( 'Day %1$s of %2$s', '100-days-challenge-tracker' ), $tday, $dur );
		}
		/* translators: %d: streak in days */
		$streak = sprintf( __( '%d-day streak', '100-days-challenge-tracker' ), (int) $s['streak'] );

		$shared  = false;
		$goalmap = array();
		foreach ( $st['goals'] as $g ) {
			$goalmap[ (int) $g['id'] ] = $g;
		}
		// Penalties name goals and reveal misses, so they need the Goals part and are hidden in "wins only" mode.
		$pens     = ( in_array( 'penalties', $sections, true ) && in_array( 'goals', $sections, true ) && ! $hide_missed ) ? self::penalty_rows( $st, $goalmap ) : array();
		$pen_trig = array();
		$pen_app  = array();
		foreach ( $pens as $row ) {
			$pen_trig[ (int) $row['g']['id'] ][ $row['trigger'] ] = $row;
			if ( 'extra' === $row['type'] ) {
				$pen_app[ (int) $row['g']['id'] ][ $row['apply'] ] = $row;
			}
		}
		$o  = '<section class="hdc-pub" data-theme="' . esc_attr( $theme ) . '" aria-label="' . esc_attr( $c['title'] ) . '">';
		$o .= '<p class="hdc-pub-warn" role="note">' . esc_html__( '⚠️ Shown only to logged-in users: the interactive part of this widget has not started. Exclude the 100 Days Challenge script from your cache / optimization plugin (minify, combine, delay JavaScript).', '100-days-challenge-tracker' ) . '</p>';
		$o .= '<div class="hdc-pub-block hdc-pub-top">';
		$o .= '<header class="hdc-pub-head"><div><p class="hdc-pub-kicker">🎯 ' . esc_html( $c['title'] ) . '</p><h2 class="hdc-pub-title">' . esc_html( $line ) . '</h2></div>';
		$o .= '<span class="hdc-pub-chip">🔥 ' . esc_html( $streak ) . '</span></header>';
		$o .= self::bar( (int) $s['time_pct'], __( 'Challenge progress', '100-days-challenge-tracker' ) );
		/* translators: %d: percent */
		$o .= '<p class="hdc-pub-muted"><strong>' . (int) $s['time_pct'] . '%</strong> ' . esc_html__( 'complete', '100-days-challenge-tracker' ) . '</p>';

		if ( in_array( 'today', $sections, true ) && $tday >= 1 && $tday <= $dur ) {
			$items = $st['grid'][ $tday - 1 ]['it'];
			if ( $items ) {
				$done = count(
					array_filter(
						$items,
						static function ( $i ) {
							return 'done' === $i['s'];
						}
					)
				);
				/* translators: 1: goals done today, 2: goals planned today */
				$o .= '<p class="hdc-pub-today">' . esc_html( sprintf( __( 'Today: ✅ %1$d of %2$d goals done', '100-days-challenge-tracker' ), $done, count( $items ) ) ) . '</p>';
			}
		}

		$o .= '</div>'; // End of top block.

		if ( in_array( 'stats', $sections, true ) ) {
			$stats = array(
				/* translators: %d: number of days */
				array( '🏅', __( 'Best streak', '100-days-challenge-tracker' ), sprintf( _n( '%d day', '%d days', (int) $s['best'], '100-days-challenge-tracker' ), (int) $s['best'] ) ),
				array( '✅', __( 'Perfect days', '100-days-challenge-tracker' ), (string) (int) $s['done_days'] ),
				array( '📊', __( 'Completion rate', '100-days-challenge-tracker' ), (int) $s['rate'] . '%' ),
			);
			$o    .= '<dl class="hdc-pub-stats">';
			foreach ( $stats as $x ) {
				$o .= '<div><dt>' . esc_html( $x[1] ) . '</dt><dd><span aria-hidden="true">' . $x[0] . '</span> ' . esc_html( $x[2] ) . '</dd></div>';
			}
			$o .= '</dl>';
		}

		if ( in_array( 'goals', $sections, true ) && $st['goals'] ) {
			$o .= '<div class="hdc-pub-block"><h3 class="hdc-pub-h">' . esc_html__( 'Goals', '100-days-challenge-tracker' ) . '</h3><ul class="hdc-pub-goals">';
			foreach ( $st['goals'] as $g ) {
				$o .= '<li><div class="hdc-pub-goal-top"><span>' . esc_html( $g['icon'] . ' ' . $g['title'] ) . '</span><strong>' . (int) $g['stats']['pct'] . '%</strong></div>' . self::bar( (int) $g['stats']['pct'], $g['title'] );
				if ( $g['stats']['streak'] > 0 ) {
					/* translators: %d: streak length in days */
					$o .= '<span class="hdc-pub-muted">🔥 ' . esc_html( sprintf( __( '%d-day streak', '100-days-challenge-tracker' ), (int) $g['stats']['streak'] ) ) . '</span>';
				}
				$o .= '</li>';
			}
			$o .= '</ul></div>';
		}

		if ( $pens ) {
			$labels = self::penalty_labels();
			$open_n = count(
				array_filter(
					$pens,
					static function ( $r ) {
						return in_array( $r['status'], array( 'pending', 'upcoming' ), true );
					}
				)
			);
			$done_n = count(
				array_filter(
					$pens,
					static function ( $r ) {
						return 'done' === $r['status'];
					}
				)
			);
			usort(
				$pens,
				static function ( $a, $b ) {
					$ao = in_array( $a['status'], array( 'pending', 'upcoming' ), true ) ? 0 : 1;
					$bo = in_array( $b['status'], array( 'pending', 'upcoming' ), true ) ? 0 : 1;
					return $ao <=> $bo ? $ao <=> $bo : ( 0 === $ao ? $a['apply'] <=> $b['apply'] : $b['trigger'] <=> $a['trigger'] );
				}
			);
			/* translators: 1: number of pending penalties, 2: number of completed penalties */
			$summary = sprintf( __( '%1$d pending · %2$d completed', '100-days-challenge-tracker' ), $open_n, $done_n );
			$o      .= '<div class="hdc-pub-block"><h3 class="hdc-pub-h">⚠️ ' . esc_html__( 'Penalties', '100-days-challenge-tracker' ) . '</h3><p class="hdc-pub-muted">' . esc_html( $summary ) . '</p><ul class="hdc-pub-pens">';
			foreach ( array_slice( $pens, 0, 12 ) as $row ) {
				$when_date = isset( $st['grid'][ $row['trigger'] - 1 ]['date'] ) ? self::date( $st['grid'][ $row['trigger'] - 1 ]['date'] ) : '';
				/* translators: 1: day number, 2: date */
				$when = sprintf( __( 'Missed on Day %1$d (%2$s)', '100-days-challenge-tracker' ), $row['trigger'], $when_date );
				$o   .= '<li><div class="hdc-pub-pen-top"><span>' . esc_html( $row['g']['icon'] . ' ' . $row['g']['title'] ) . '</span><span class="hdc-pub-pen is-' . esc_attr( $row['status'] ) . '">' . esc_html( $labels[ $row['status'] ] ) . '</span></div><span class="hdc-pub-muted">' . esc_html( $when ) . '</span><span class="hdc-pub-pen-text">' . esc_html( $row['text'] ) . '</span></li>';
			}
			$o .= '</ul>';
			if ( count( $pens ) > 12 ) {
				/* translators: %d: number of older penalties not listed */
				$o .= '<p class="hdc-pub-muted">' . esc_html( sprintf( __( '+ %d earlier', '100-days-challenge-tracker' ), count( $pens ) - 12 ) ) . '</p>';
			}
			$o .= '</div>';
		}

		if ( in_array( 'grid', $sections, true ) ) {
			$sym        = array(
				'done'    => '✓',
				'missed'  => '✕',
				'partial' => '◐',
				'open'    => '',
				'today'   => '★',
				'future'  => '',
				'rest'    => '–',
			);
			$lab        = array(
				'done'    => __( 'Done', '100-days-challenge-tracker' ),
				'missed'  => __( 'Missed', '100-days-challenge-tracker' ),
				'partial' => __( 'Some goals done', '100-days-challenge-tracker' ),
				'open'    => __( 'Not recorded', '100-days-challenge-tracker' ),
				'today'   => __( 'Today — not done yet', '100-days-challenge-tracker' ),
				'future'  => __( 'Coming up', '100-days-challenge-tracker' ),
				'rest'    => __( 'No goals', '100-days-challenge-tracker' ),
			);
			$show_items = in_array( 'goals', $sections, true ); // Goal names stay private unless the owner chose to show goals.
			$days       = array();
			$cells      = '';

			foreach ( $st['grid'] as $idx => $cell ) {
				$k = $cell['st'];
				if ( $hide_missed && 'missed' === $k ) {
					$k = 'open'; // Wins-only mode: a missed day looks like a day with no record.
				}
				$day = array(
					'n'     => (int) $cell['d'],
					'date'  => self::date( $cell['date'] ),
					'st'    => $k,
					'label' => $lab[ $k ],
				);
				if ( $show_items && 'future' !== $cell['st'] && $cell['it'] ) {
					$items = array();
					foreach ( $cell['it'] as $it ) {
						if ( empty( $goalmap[ (int) $it['g'] ] ) ) {
							continue;
						}
						$g = $goalmap[ (int) $it['g'] ];
						$x = $it['s'];
						if ( 'missed' === $x && $hide_missed ) {
							$x = 'unrecorded';
						}
						if ( 'pending' === $x && (int) $cell['d'] !== $tday ) {
							$x = 'unrecorded';
						}
						$v = '';
						if ( 'done' === $x && 'boolean' !== $g['type'] && null !== $it['v'] ) {
							$v = rtrim( rtrim( number_format( (float) $it['v'], 2, '.', '' ), '0' ), '.' ) . ' ' . $g['unit'];
						}
						$d     = ( $show_details && 'done' === $x && ! empty( $it['n'] ) ) ? $it['n'] : '';
						$gid   = (int) $g['id'];
						$dayno = (int) $cell['d'];
						$notes = array();
						if ( isset( $pen_trig[ $gid ][ $dayno ] ) ) {
							/* translators: %s: penalty rule, e.g. "20 push-ups" */
							$notes[] = sprintf( __( 'Penalty: %s', '100-days-challenge-tracker' ), $pen_trig[ $gid ][ $dayno ]['text'] );
						}
						if ( isset( $pen_app[ $gid ][ $dayno ] ) ) {
							/* translators: %s: penalty rule, e.g. "Target doubled to 60 minutes on Day 11" */
							$notes[] = sprintf( __( 'Penalty applies: %s', '100-days-challenge-tracker' ), $pen_app[ $gid ][ $dayno ]['text'] );
						}
						$items[] = array(
							'i' => $g['icon'],
							't' => $g['title'],
							's' => $x,
							'v' => $v,
							'd' => $d,
							'p' => implode( ' · ', $notes ),
						);
					}
					$day['items'] = $items;
				}
				$days[] = $day;
				/* translators: 1: day number, 2: date, 3: status */
				$aria   = sprintf( __( 'Day %1$d, %2$s: %3$s', '100-days-challenge-tracker' ), $cell['d'], $day['date'], $lab[ $k ] );
				$cells .= '<li><button type="button" class="hdc-pub-cell is-' . esc_attr( $k ) . '" data-i="' . (int) $idx . '" title="' . esc_attr( $aria ) . '" aria-label="' . esc_attr( $aria ) . '"><span>' . (int) $cell['d'] . '</span><span class="hdc-pub-sym" aria-hidden="true">' . $sym[ $k ] . '</span></button></li>';
			}

			$data = array(
				'start'  => $tday > $dur ? $dur - 1 : max( 0, $tday - 1 ),
				'days'   => $days,
				/* translators: %d: day number */
				'dayFmt' => __( 'Day %d', '100-days-challenge-tracker' ),
				'close'  => __( 'Close', '100-days-challenge-tracker' ),
				'icons'  => array(
					'done'    => '🟢',
					'missed'  => '🔴',
					'partial' => '🟡',
					'open'    => '⏳',
					'today'   => '⏳',
					'future'  => '⚪',
					'rest'    => '🌴',
				),
				'status' => array(
					'done'       => __( '✅ Done', '100-days-challenge-tracker' ),
					'missed'     => __( '❌ Missed', '100-days-challenge-tracker' ),
					'pending'    => __( '⏳ Not done yet', '100-days-challenge-tracker' ),
					'unrecorded' => __( '⏳ Not recorded', '100-days-challenge-tracker' ),
				),
			);
			/* translators: %d: total number of days in the challenge */
			$o     .= '<div class="hdc-pub-block"><h3 class="hdc-pub-h">' . esc_html( sprintf( __( 'The %d days', '100-days-challenge-tracker' ), $dur ) ) . '</h3>';
			$o     .= '<ol class="hdc-pub-grid" data-hdc-days="' . esc_attr( wp_json_encode( $data ) ) . '">' . $cells . '</ol>';
			$o     .= '<p class="hdc-pub-hint">' . esc_html__( 'Hover or tap a day to see its update.', '100-days-challenge-tracker' ) . '</p><div class="hdc-pub-detail hdc-pub-sr" role="status" aria-live="polite"></div>';
			$o     .= '<p class="hdc-pub-legend">✓ ' . esc_html__( 'Done', '100-days-challenge-tracker' ) . ' · ' . ( $hide_missed ? '' : '✕ ' . esc_html__( 'Missed', '100-days-challenge-tracker' ) . ' · ' ) . '◐ ' . esc_html__( 'Some done', '100-days-challenge-tracker' ) . '</p>';
			$o     .= '</div>'; // End of day grid block.
			$o     .= self::share_bar( $st, $share ); // Directly under the table.
			$shared = true;
		}

		if ( in_array( 'journey', $sections, true ) ) {
			$o .= '<div class="hdc-pub-block"><h3 class="hdc-pub-h">' . esc_html__( 'Journey', '100-days-challenge-tracker' ) . '</h3><ol class="hdc-pub-journey">';
			foreach ( $st['journey'] as $j ) {
				/* translators: %d: day number */
				$o .= '<li class="' . ( $j['reached'] ? 'is-on' : '' ) . '"><strong>' . esc_html( sprintf( __( 'Day %d', '100-days-challenge-tracker' ), $j['day'] ) ) . '</strong> ' . esc_html( $j['icon'] . ' ' . $j['title'] ) . ' <span class="hdc-pub-muted">' . esc_html( $j['reached'] ? __( '✓ Reached', '100-days-challenge-tracker' ) : __( 'Coming up', '100-days-challenge-tracker' ) ) . '</span></li>';
			}
			$o .= '</ol></div>';
		}

		if ( ! $shared ) {
			$o .= self::share_bar( $st, $share );
		}
		/* translators: %s: date */
		$o .= '<p class="hdc-pub-foot">' . esc_html( sprintf( __( 'Updated %s', '100-days-challenge-tracker' ), self::date( $st['today'] ) ) ) . '</p></section>';
		return $o;
	}
}

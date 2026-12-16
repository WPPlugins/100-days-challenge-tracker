<?php
/**
 * WordPress privacy tools: personal data export, erase and suggested privacy-policy text.
 *
 * @package HundredDaysChallenge
 */

namespace HundredDaysChallenge;

defined( 'ABSPATH' ) || exit;

/**
 * Privacy integration.
 */
final class Privacy {

	/**
	 * Register the hooks.
	 */
	public static function init(): void {
		add_filter( 'wp_privacy_personal_data_exporters', array( __CLASS__, 'register_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( __CLASS__, 'register_eraser' ) );
		add_action( 'admin_init', array( __CLASS__, 'policy_text' ) );
	}

	/**
	 * Suggested text for Settings > Privacy.
	 */
	public static function policy_text(): void {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		wp_add_privacy_policy_content(
			__( '100 Days Challenge Tracker', '100-days-challenge-tracker' ),
			wp_kses_post(
				wpautop(
					__( 'This plugin stores each user\'s challenge (name, start date), goals and daily check-ins in the site database. Nothing is sent to third parties. If the site owner turns on the optional public progress page, the challenge name, day count, streak and the parts chosen in the settings are visible to visitors. The share buttons are plain links: a social network only receives information when a visitor clicks one.', '100-days-challenge-tracker' )
				)
			)
		);
	}

	/**
	 * Add our exporter.
	 *
	 * @param array $exporters Registered exporters.
	 */
	public static function register_exporter( $exporters ) {
		$exporters['100-days-challenge-tracker'] = array(
			'exporter_friendly_name' => __( '100 Days Challenge Tracker', '100-days-challenge-tracker' ),
			'callback'               => array( __CLASS__, 'export' ),
		);
		return $exporters;
	}

	/**
	 * Add our eraser.
	 *
	 * @param array $erasers Registered erasers.
	 */
	public static function register_eraser( $erasers ) {
		$erasers['100-days-challenge-tracker'] = array(
			'eraser_friendly_name' => __( '100 Days Challenge Tracker', '100-days-challenge-tracker' ),
			'callback'             => array( __CLASS__, 'erase' ),
		);
		return $erasers;
	}

	/**
	 * Personal data export for one e-mail address.
	 *
	 * @param string $email User e-mail.
	 */
	public static function export( $email ) {
		$user  = get_user_by( 'email', $email );
		$items = array();
		if ( $user ) {
			$challenge = Repository::get_challenge( (int) $user->ID );
			if ( $challenge ) {
				$goals   = Repository::goals( (int) $challenge['id'] );
				$names   = array();
				$items[] = array(
					'group_id'    => 'hundreddays-challenge',
					'group_label' => __( 'Challenge', '100-days-challenge-tracker' ),
					'item_id'     => 'challenge-' . (int) $challenge['id'],
					'data'        => array(
						array(
							'name'  => __( 'Name', '100-days-challenge-tracker' ),
							'value' => $challenge['title'],
						),
						array(
							'name'  => __( 'Start date', '100-days-challenge-tracker' ),
							'value' => $challenge['start_date'],
						),
						array(
							'name'  => __( 'Duration (days)', '100-days-challenge-tracker' ),
							'value' => $challenge['duration'],
						),
					),
				);
				foreach ( $goals as $goal ) {
					$names[ (int) $goal['id'] ] = $goal['title'];
					$items[]                    = array(
						'group_id'    => 'hundreddays-goals',
						'group_label' => __( 'Goals', '100-days-challenge-tracker' ),
						'item_id'     => 'goal-' . (int) $goal['id'],
						'data'        => array(
							array(
								'name'  => __( 'Goal', '100-days-challenge-tracker' ),
								'value' => $goal['title'],
							),
							array(
								'name'  => __( 'How often', '100-days-challenge-tracker' ),
								'value' => $goal['frequency'],
							),
						),
					);
				}
				foreach ( Repository::penalties( (int) $challenge['id'] ) as $penalty ) {
					$items[] = array(
						'group_id'    => 'hundreddays-penalties',
						'group_label' => __( 'Penalties', '100-days-challenge-tracker' ),
						'item_id'     => 'penalty-' . (int) $penalty['id'],
						'data'        => array(
							array(
								'name'  => __( 'Goal', '100-days-challenge-tracker' ),
								'value' => $names[ (int) $penalty['goal_id'] ] ?? '',
							),
							array(
								'name'  => __( 'Missed on day', '100-days-challenge-tracker' ),
								'value' => $penalty['trigger_day'],
							),
							array(
								'name'  => __( 'Rule', '100-days-challenge-tracker' ),
								'value' => '' !== $penalty['description'] ? $penalty['description'] : $penalty['type'],
							),
							array(
								'name'  => __( 'Status', '100-days-challenge-tracker' ),
								'value' => $penalty['status'],
							),
						),
					);
				}
				foreach ( Repository::records( (int) $challenge['id'] ) as $i => $record ) {
					$items[] = array(
						'group_id'    => 'hundreddays-checkins',
						'group_label' => __( 'Daily check-ins', '100-days-challenge-tracker' ),
						'item_id'     => 'checkin-' . (int) $i,
						'data'        => array(
							array(
								'name'  => __( 'Goal', '100-days-challenge-tracker' ),
								'value' => $names[ (int) $record['goal_id'] ] ?? '',
							),
							array(
								'name'  => __( 'Day', '100-days-challenge-tracker' ),
								'value' => $record['day_number'],
							),
							array(
								'name'  => __( 'Result', '100-days-challenge-tracker' ),
								'value' => $record['status'],
							),
							array(
								'name'  => __( 'Detail', '100-days-challenge-tracker' ),
								'value' => (string) $record['note'],
							),
						),
					);
				}
			}
		}
		return array(
			'data' => $items,
			'done' => true,
		);
	}

	/**
	 * Personal data erase for one e-mail address.
	 *
	 * @param string $email User e-mail.
	 */
	public static function erase( $email ) {
		$user    = get_user_by( 'email', $email );
		$removed = false;
		if ( $user ) {
			foreach ( Repository::challenge_ids_for_user( (int) $user->ID ) as $id ) {
				Repository::delete_challenge( (int) $id );
				$removed = true;
			}
			Frontend::forget_user( (int) $user->ID );
		}
		return array(
			'items_removed'  => $removed,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => true,
		);
	}
}

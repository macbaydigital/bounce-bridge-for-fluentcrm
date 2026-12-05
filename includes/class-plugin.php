<?php
/**
 * Bootstrap, activation and scheduled tasks.
 *
 * @package BounceBridge
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class BBFC_Plugin {

	const CRON_HOOK = 'bbfc_prune_log';

	public static function boot() {
		BBFC_Log::maybe_upgrade();

		register_setting(
			'bbfc_settings_group',
			BBFC_Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( 'BBFC_Settings', 'sanitize' ),
				'default'           => BBFC_Settings::defaults(),
			)
		);

		add_action( 'rest_api_init', array( 'BBFC_REST_Controller', 'register_routes' ) );
		add_action( self::CRON_HOOK, array( 'BBFC_Log', 'prune' ) );

		if ( class_exists( 'BBFC_Updater' ) ) {
			BBFC_Updater::init();
		}

		if ( is_admin() ) {
			BBFC_Admin::init();
		}
	}

	public static function activate() {
		BBFC_Log::create_table();
		BBFC_Settings::get_token();
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON_HOOK );
		}
	}

	public static function deactivate() {
		wp_clear_scheduled_hook( self::CRON_HOOK );
	}
}

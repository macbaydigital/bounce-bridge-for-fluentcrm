<?php
/**
 * Public webhook endpoint:
 * POST /wp-json/bounce-bridge/v1/webhook/{provider}/{token}
 *
 * @package BounceBridge
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class BBFC_REST_Controller {

	public static function register_routes() {
		register_rest_route(
			'bounce-bridge/v1',
			'/webhook/(?P<provider>[a-z0-9_-]+)/(?P<token>[A-Za-z0-9]+)',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'handle' ),
				// Public by design: the provider is not a WordPress user.
				// Requests are authenticated by the secret URL token plus the
				// provider's cryptographic signature, checked in handle().
				'permission_callback' => '__return_true',
			)
		);
	}

	public static function handle( WP_REST_Request $request ) {
		$provider = BBFC_Providers::get( (string) $request['provider'] );

		if ( ! $provider || ! hash_equals( BBFC_Settings::get_token(), (string) $request['token'] ) ) {
			return new WP_Error( 'bbfc_not_found', __( 'Not found.', 'bounce-bridge-for-fluentcrm' ), array( 'status' => 404 ) );
		}

		$secret = BBFC_Settings::get_secret( $provider->get_id() );
		if ( '' === $secret ) {
			self::reject( $provider, __( 'No signing secret saved in settings yet.', 'bounce-bridge-for-fluentcrm' ) );
			return new WP_Error( 'bbfc_no_secret', __( 'Webhook not configured.', 'bounce-bridge-for-fluentcrm' ), array( 'status' => 401 ) );
		}

		$verified = $provider->verify_request( $request, $secret, (int) BBFC_Settings::get( 'tolerance' ) );
		if ( is_wp_error( $verified ) ) {
			self::reject( $provider, $verified->get_error_message() );
			return $verified;
		}

		$events = $provider->parse_events( $request->get_body() );
		if ( is_wp_error( $events ) ) {
			self::reject( $provider, $events->get_error_message() );
			return $events;
		}

		$handled = BBFC_Event_Processor::process( $provider, $events );

		// Any 2xx tells the provider not to retry.
		return new WP_REST_Response( array( 'received' => $handled ), 200 );
	}

	private static function reject( BBFC_Provider $provider, $message ) {
		BBFC_Log::add(
			array(
				'provider' => $provider->get_id(),
				'result'   => BBFC_Log::REJECTED,
				'message'  => $message,
			)
		);
	}
}

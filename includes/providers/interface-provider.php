<?php
/**
 * Contract every email provider integration implements.
 *
 * To add a provider: implement this interface and register it with the
 * `bbfc_providers` filter (see BBFC_Providers).
 *
 * @package BounceBridge
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

interface BBFC_Provider {

	/**
	 * Short lowercase slug, used in the webhook URL and settings. e.g. "emailit".
	 *
	 * @return string
	 */
	public function get_id();

	/**
	 * Human readable name.
	 *
	 * @return string
	 */
	public function get_label();

	/**
	 * Label for the secret/credential field shown in settings.
	 *
	 * @return string
	 */
	public function get_secret_label();

	/**
	 * Verify an incoming webhook request is genuinely from the provider.
	 *
	 * @param WP_REST_Request $request   The request (use get_body() for the raw body).
	 * @param string          $secret    Stored secret for this provider.
	 * @param int             $tolerance Allowed clock skew in seconds.
	 * @return true|WP_Error
	 */
	public function verify_request( WP_REST_Request $request, $secret, $tolerance );

	/**
	 * Turn a raw request body into normalised events. Events of types the
	 * plugin does not act on must be skipped, not returned.
	 *
	 * Each event: array(
	 *   'id'         => string provider event id (may be empty),
	 *   'type'       => string one of BBFC_Settings::event_labels() keys,
	 *   'raw_type'   => string provider's own type name,
	 *   'from'       => string bare lower-case sender address,
	 *   'recipients' => string[] bare lower-case recipient addresses,
	 * )
	 *
	 * @param string $raw_body Raw request body.
	 * @return array[]|WP_Error
	 */
	public function parse_events( $raw_body );

	/**
	 * Setup instructions shown in the Setup Guide tab. Each item is one step
	 * (limited HTML allowed).
	 *
	 * @param string $webhook_url This site's webhook URL for this provider.
	 * @return string[]
	 */
	public function get_setup_steps( $webhook_url );
}

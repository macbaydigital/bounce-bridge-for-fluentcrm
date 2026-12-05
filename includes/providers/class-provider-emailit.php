<?php
/**
 * Emailit provider.
 *
 * Docs: https://emailit.com/docs/webhooks/
 *
 * @package BounceBridge
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class BBFC_Provider_Emailit implements BBFC_Provider {

	/** Emailit event type => normalised type. Anything else is ignored. */
	const TYPE_MAP = array(
		'email.bounced'      => 'bounced',
		'email.failed'       => 'failed',
		'email.suppressed'   => 'suppressed',
		'email.complained'   => 'complained',
	);

	public function get_id() {
		return 'emailit';
	}

	public function get_label() {
		return 'Emailit';
	}

	public function get_secret_label() {
		return __( 'Signing secret (starts with whsec_)', 'bounce-bridge-for-fluentcrm' );
	}

	/**
	 * Emailit signs `{timestamp}.{raw body}` with HMAC-SHA256 (hex) using the
	 * webhook's signing secret and sends X-Emailit-Signature / X-Emailit-Timestamp.
	 */
	public function verify_request( WP_REST_Request $request, $secret, $tolerance ) {
		$signature = (string) $request->get_header( 'x_emailit_signature' );
		$timestamp = (string) $request->get_header( 'x_emailit_timestamp' );

		if ( '' === $signature || '' === $timestamp ) {
			return new WP_Error( 'bbfc_missing_signature', __( 'Missing signature headers.', 'bounce-bridge-for-fluentcrm' ), array( 'status' => 401 ) );
		}

		$time = ctype_digit( $timestamp ) ? (int) $timestamp : (int) strtotime( $timestamp );
		if ( $time > 100000000000 ) { // Milliseconds.
			$time = (int) floor( $time / 1000 );
		}
		if ( $time <= 0 || abs( time() - $time ) > $tolerance ) {
			return new WP_Error( 'bbfc_stale_timestamp', __( 'Timestamp missing or outside the allowed window.', 'bounce-bridge-for-fluentcrm' ), array( 'status' => 401 ) );
		}

		$expected = hash_hmac( 'sha256', $timestamp . '.' . $request->get_body(), $secret );
		$given    = strtolower( trim( $signature ) );
		if ( 0 === strpos( $given, 'sha256=' ) ) {
			$given = substr( $given, 7 );
		}

		if ( ! hash_equals( $expected, $given ) ) {
			return new WP_Error( 'bbfc_bad_signature', __( 'Signature does not match. Check the signing secret.', 'bounce-bridge-for-fluentcrm' ), array( 'status' => 401 ) );
		}

		return true;
	}

	/**
	 * Accepts either a JSON array of events or a single event object.
	 */
	public function parse_events( $raw_body ) {
		$decoded = json_decode( (string) $raw_body, true );
		if ( ! is_array( $decoded ) ) {
			return new WP_Error( 'bbfc_bad_json', __( 'Request body is not valid JSON.', 'bounce-bridge-for-fluentcrm' ), array( 'status' => 400 ) );
		}

		$list = isset( $decoded['type'] ) ? array( $decoded ) : $decoded;

		$events = array();
		foreach ( $list as $item ) {
			if ( ! is_array( $item ) || empty( $item['type'] ) || ! is_string( $item['type'] ) ) {
				continue;
			}
			if ( ! isset( self::TYPE_MAP[ $item['type'] ] ) ) {
				continue;
			}

			if ( isset( $item['data']['object'] ) && is_array( $item['data']['object'] ) ) {
				$object = $item['data']['object'];
			} elseif ( isset( $item['object'] ) && is_array( $item['object'] ) ) {
				$object = $item['object'];
			} else {
				$object = array();
			}

			$recipients = array();
			foreach ( (array) ( isset( $object['to'] ) ? $object['to'] : array() ) as $to ) {
				$address = BBFC_Util::extract_address( $to );
				if ( '' !== $address ) {
					$recipients[] = $address;
				}
			}

			$events[] = array(
				'id'         => isset( $item['event_id'] ) && is_string( $item['event_id'] ) ? $item['event_id'] : '',
				'type'       => self::TYPE_MAP[ $item['type'] ],
				'raw_type'   => $item['type'],
				'from'       => BBFC_Util::extract_address( isset( $object['from'] ) ? $object['from'] : '' ),
				'recipients' => array_values( array_unique( $recipients ) ),
			);
		}

		return $events;
	}

	public function get_setup_steps( $webhook_url ) {
		return array(
			__( 'Log in to your Emailit dashboard and open <strong>Webhooks</strong>, then create a new webhook.', 'bounce-bridge-for-fluentcrm' ),
			sprintf(
				/* translators: %s: webhook URL. */
				__( 'Give it a name you will recognise (for example the name of this site) and paste this URL as the endpoint: <code>%s</code>', 'bounce-bridge-for-fluentcrm' ),
				esc_html( $webhook_url )
			),
			__( 'Select the events to send: <code>email.bounced</code> and <code>email.complained</code>. Optionally add <code>email.suppressed</code> and <code>email.failed</code>. Other events are ignored by this plugin, so selecting them only adds traffic.', 'bounce-bridge-for-fluentcrm' ),
			__( 'Save the webhook, then copy its <strong>signing secret</strong> (it starts with <code>whsec_</code>).', 'bounce-bridge-for-fluentcrm' ),
			__( 'Paste the signing secret into the Emailit field on this plugin\'s <strong>Settings</strong> tab and save.', 'bounce-bridge-for-fluentcrm' ),
			__( 'Running several sites on one Emailit account? Create a separate webhook for each site (each gets its own URL and secret) and list only that site\'s sending domains under <strong>Watched sending domains</strong>.', 'bounce-bridge-for-fluentcrm' ),
		);
	}
}

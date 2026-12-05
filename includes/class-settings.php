<?php
/**
 * Settings storage and sanitising.
 *
 * @package BounceBridge
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class BBFC_Settings {

	const OPTION       = 'bbfc_settings';
	const TOKEN_OPTION = 'bbfc_token';

	/**
	 * Normalised event types any provider may emit.
	 *
	 * @return array<string,string> type => label
	 */
	public static function event_labels() {
		return array(
			'bounced'      => __( 'Bounced', 'bounce-bridge-for-fluentcrm' ),
			'failed'       => __( 'Failed (may include temporary failures)', 'bounce-bridge-for-fluentcrm' ),
			'suppressed'   => __( 'Suppressed (address already on provider suppression list)', 'bounce-bridge-for-fluentcrm' ),
			'complained'   => __( 'Spam complaint', 'bounce-bridge-for-fluentcrm' ),
		);
	}

	/**
	 * FluentCRM statuses an event can be mapped to ('none' = do nothing).
	 *
	 * @return array<string,string>
	 */
	public static function action_choices() {
		return array(
			'none'         => __( 'Do nothing', 'bounce-bridge-for-fluentcrm' ),
			'soft_bounce'  => __( 'Count as soft bounce (FluentCRM bounces the contact after its limit)', 'bounce-bridge-for-fluentcrm' ),
			'bounced'      => __( 'Set to Bounced', 'bounce-bridge-for-fluentcrm' ),
			'complained'   => __( 'Set to Complained', 'bounce-bridge-for-fluentcrm' ),
		);
	}

	public static function defaults() {
		return array(
			'secrets'            => array(),
			'watched_senders'    => '',
			'actions'            => array(
				'bounced'      => 'bounced',
				'failed'       => 'soft_bounce',
				'suppressed'   => 'bounced',
				'complained'   => 'complained',
			),
			'updates'            => true,
			'tolerance'          => 300,
			'log_retention_days' => 30,
		);
	}

	/**
	 * All settings merged over defaults.
	 *
	 * @return array
	 */
	public static function all() {
		$saved    = get_option( self::OPTION, array() );
		$saved    = is_array( $saved ) ? $saved : array();
		$defaults = self::defaults();
		$out      = array_merge( $defaults, $saved );

		$out['actions'] = array_merge( $defaults['actions'], is_array( $out['actions'] ) ? $out['actions'] : array() );
		$out['secrets'] = is_array( $out['secrets'] ) ? $out['secrets'] : array();
		return $out;
	}

	public static function get( $key ) {
		$all = self::all();
		return isset( $all[ $key ] ) ? $all[ $key ] : null;
	}

	public static function get_secret( $provider_id ) {
		$secrets = self::get( 'secrets' );
		return isset( $secrets[ $provider_id ] ) ? (string) $secrets[ $provider_id ] : '';
	}

	/**
	 * @return string[] Parsed watched sender entries.
	 */
	public static function watched_senders() {
		return BBFC_Util::parse_senders( (string) self::get( 'watched_senders' ) );
	}

	/**
	 * URL token that makes the endpoint unguessable. Created on first use.
	 *
	 * @return string
	 */
	public static function get_token() {
		$token = get_option( self::TOKEN_OPTION );
		if ( ! is_string( $token ) || strlen( $token ) < 20 ) {
			$token = self::regenerate_token();
		}
		return $token;
	}

	public static function regenerate_token() {
		$token = wp_generate_password( 32, false, false );
		update_option( self::TOKEN_OPTION, $token, false );
		return $token;
	}

	public static function webhook_url( $provider_id ) {
		return rest_url( 'bounce-bridge/v1/webhook/' . rawurlencode( $provider_id ) . '/' . self::get_token() );
	}

	/**
	 * Settings API sanitise callback. Also runs for any programmatic
	 * update_option() so it must cope with already-clean data.
	 *
	 * @param mixed $input Posted (already unslashed) settings.
	 * @return array
	 */
	public static function sanitize( $input ) {
		$existing = self::all();
		$input    = is_array( $input ) ? $input : array();
		$out      = $existing;

		// Secrets: a blank field keeps the stored secret.
		$secrets = $existing['secrets'];
		foreach ( array_keys( BBFC_Providers::all() ) as $id ) {
			if ( isset( $input['secrets'][ $id ] ) ) {
				$value = trim( sanitize_text_field( $input['secrets'][ $id ] ) );
				if ( '' !== $value ) {
					$secrets[ $id ] = $value;
				}
			}
		}
		$out['secrets'] = $secrets;

		// Watched senders.
		if ( isset( $input['watched_senders'] ) ) {
			$raw     = sanitize_textarea_field( $input['watched_senders'] );
			$clean   = BBFC_Util::parse_senders( $raw );
			$dropped = array();
			foreach ( preg_split( '/[\r\n,]+/', $raw ) as $line ) {
				$line = ltrim( strtolower( trim( $line ) ), '@' );
				if ( '' !== $line && '#' !== $line[0] && ! BBFC_Util::is_valid_sender_entry( $line ) ) {
					$dropped[] = $line;
				}
			}
			if ( $dropped ) {
				add_settings_error(
					'bbfc_settings',
					'bbfc_bad_sender',
					sprintf(
						/* translators: %s: comma separated list of rejected entries. */
						__( 'These watched sender entries were not valid and were removed: %s', 'bounce-bridge-for-fluentcrm' ),
						esc_html( implode( ', ', $dropped ) )
					)
				);
			}
			$out['watched_senders'] = implode( "\n", $clean );
		}

		// Event actions. (Drop the mapping for the removed 'unsubscribed' event if an older version saved one.)
		unset( $out['actions']['unsubscribed'] );
		if ( isset( $input['actions'] ) && is_array( $input['actions'] ) ) {
			$choices = array_keys( self::action_choices() );
			foreach ( array_keys( self::event_labels() ) as $type ) {
				if ( isset( $input['actions'][ $type ] ) && in_array( $input['actions'][ $type ], $choices, true ) ) {
					$out['actions'][ $type ] = $input['actions'][ $type ];
				}
			}
		}

		if ( isset( $input['updates'] ) ) {
			$out['updates'] = (bool) absint( $input['updates'] );
		}

		if ( isset( $input['tolerance'] ) ) {
			$out['tolerance'] = max( 60, min( 3600, absint( $input['tolerance'] ) ) );
		}
		if ( isset( $input['log_retention_days'] ) ) {
			$out['log_retention_days'] = max( 1, min( 365, absint( $input['log_retention_days'] ) ) );
		}

		return $out;
	}
}

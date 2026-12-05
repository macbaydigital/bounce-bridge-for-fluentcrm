<?php
/**
 * Turns normalised provider events into FluentCRM updates and log rows.
 *
 * @package BounceBridge
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class BBFC_Event_Processor {

	/**
	 * Process events from a verified request.
	 *
	 * @param BBFC_Provider $provider Provider.
	 * @param array[]       $events   Normalised events.
	 * @return int Number of events handled.
	 */
	public static function process( BBFC_Provider $provider, array $events ) {
		foreach ( $events as $event ) {
			// Mail from a sender that is not on the watched list (typically another site on the same provider
			// account) is not ours: skip it silently, with no log entry and no dedupe record.
			if ( ! self::is_relevant( $event ) ) {
				continue;
			}

			$dedupe_key = '';
			if ( '' !== $event['id'] ) {
				$dedupe_key = 'bbfc_evt_' . md5( $provider->get_id() . '|' . $event['id'] );
				if ( get_transient( $dedupe_key ) ) {
					self::log( $provider, $event, '', BBFC_Log::IGNORED, __( 'Duplicate event (already processed).', 'bounce-bridge-for-fluentcrm' ) );
					continue;
				}
			}

			$reason = sprintf(
				/* translators: 1: provider name, 2: provider event type, 3: date/time. */
				__( 'Set by Bounce Bridge from %1$s webhook event %2$s. Recorded at: %3$s', 'bounce-bridge-for-fluentcrm' ),
				$provider->get_label(),
				$event['raw_type'],
				current_time( 'mysql' )
			);

			foreach ( self::evaluate( $event, false, $reason ) as $outcome ) {
				self::log( $provider, $event, $outcome['email'], $outcome['result'], $outcome['message'] );
			}

			if ( '' !== $dedupe_key ) {
				set_transient( $dedupe_key, 1, DAY_IN_SECONDS );
			}
		}
		return count( $events );
	}

	/**
	 * Is this event about mail sent from one of this site's watched senders?
	 *
	 * With no watched senders configured nothing can be told apart, so events
	 * are treated as relevant and logged as ignored. That surfaces the missing
	 * setting instead of silently doing nothing.
	 *
	 * @param array $event Normalised event.
	 * @return bool
	 */
	public static function is_relevant( array $event ) {
		$watched = BBFC_Settings::watched_senders();
		return ! $watched || BBFC_Util::sender_matches( $event['from'], $watched );
	}

	/**
	 * Decide what to do with one event and (unless $dry_run) do it.
	 *
	 * @param array $event   Normalised event.
	 * @param bool  $dry_run Report only.
	 * @param string $reason Reason text stored on the contact in FluentCRM.
	 * @return array[] One outcome per recipient: email, result, message.
	 */
	public static function evaluate( array $event, $dry_run, $reason = '' ) {
		$settings = BBFC_Settings::all();
		$action   = isset( $settings['actions'][ $event['type'] ] ) ? $settings['actions'][ $event['type'] ] : 'none';

		if ( 'none' === $action ) {
			return array(
				array(
					'email'   => '',
					'result'  => BBFC_Log::IGNORED,
					'message' => __( 'This event type is set to "Do nothing" in settings.', 'bounce-bridge-for-fluentcrm' ),
				),
			);
		}

		$watched = BBFC_Settings::watched_senders();
		if ( ! $watched ) {
			return array(
				array(
					'email'   => '',
					'result'  => BBFC_Log::IGNORED,
					'message' => __( 'No watched sending domains are configured, so all events are ignored.', 'bounce-bridge-for-fluentcrm' ),
				),
			);
		}

		if ( ! BBFC_Util::sender_matches( $event['from'], $watched ) ) {
			return array(
				array(
					'email'   => '',
					'result'  => BBFC_Log::IGNORED,
					'message' => __( 'Sender is not in the watched list (probably belongs to another site).', 'bounce-bridge-for-fluentcrm' ),
				),
			);
		}

		if ( empty( $event['recipients'] ) ) {
			return array(
				array(
					'email'   => '',
					'result'  => BBFC_Log::IGNORED,
					'message' => __( 'Event has no recipient address.', 'bounce-bridge-for-fluentcrm' ),
				),
			);
		}

		$outcomes = array();
		foreach ( $event['recipients'] as $email ) {
			$result     = BBFC_Contact_Updater::apply( $email, $action, $dry_run, $reason );
			$outcomes[] = array(
				'email'   => $email,
				'result'  => $result['result'],
				'message' => $result['message'],
			);
		}
		return $outcomes;
	}

	private static function log( BBFC_Provider $provider, array $event, $email, $result, $message ) {
		BBFC_Log::add(
			array(
				'provider'   => $provider->get_id(),
				'event_type' => $event['raw_type'],
				'event_id'   => $event['id'],
				'email'      => $email,
				'sender'     => $event['from'],
				'result'     => $result,
				'message'    => $message,
			)
		);
	}
}

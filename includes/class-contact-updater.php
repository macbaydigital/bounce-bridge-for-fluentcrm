<?php
/**
 * Applies a status change to a FluentCRM contact, using FluentCRM's own
 * handlers so the campaign email is marked bounced, the reason is stored on
 * the contact and all status-change hooks (automations, cleanup) fire exactly
 * as they do for FluentCRM's built-in bounce handlers.
 *
 * @package BounceBridge
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class BBFC_Contact_Updater {

	/** Pseudo-status: count a soft bounce instead of changing status. */
	const SOFT_BOUNCE = 'soft_bounce';

	/**
	 * Higher rank wins. A contact is only ever moved up, never down, so a
	 * later "bounced" can't undo an unsubscribe or a spam complaint.
	 */
	private static function rank( $status ) {
		$ranks = array(
			'bounced'      => 1,
			'unsubscribed' => 2,
			'complained'   => 3,
		);
		return isset( $ranks[ $status ] ) ? $ranks[ $status ] : 0;
	}

	public static function fluentcrm_available() {
		return class_exists( '\FluentCrm\App\Models\Subscriber' );
	}

	/**
	 * @param string $email   Contact email.
	 * @param string $action  'bounced', 'complained' or 'soft_bounce'.
	 * @param bool   $dry_run When true, report what would happen without saving.
	 * @param string $reason  Reason text stored on the contact in FluentCRM.
	 * @return array{result:string,message:string}
	 */
	public static function apply( $email, $action, $dry_run = false, $reason = '' ) {
		if ( ! self::fluentcrm_available() ) {
			return array(
				'result'  => BBFC_Log::ERROR,
				'message' => __( 'FluentCRM is not active.', 'bounce-bridge-for-fluentcrm' ),
			);
		}

		try {
			$subscriber = \FluentCrm\App\Models\Subscriber::where( 'email', $email )->first();

			if ( ! $subscriber ) {
				return array(
					'result'  => BBFC_Log::IGNORED,
					'message' => __( 'No contact with this email on this site.', 'bounce-bridge-for-fluentcrm' ),
				);
			}

			$old = (string) $subscriber->status;

			if ( self::SOFT_BOUNCE === $action ) {
				return self::apply_soft_bounce( $subscriber, $old, $dry_run, $reason );
			}

			if ( $old === $action || self::rank( $action ) <= self::rank( $old ) ) {
				return array(
					'result'  => BBFC_Log::IGNORED,
					/* translators: %s: current FluentCRM status. */
					'message' => sprintf( __( 'Contact is already "%s"; status not changed.', 'bounce-bridge-for-fluentcrm' ), $old ),
				);
			}

			if ( $dry_run ) {
				return array(
					'result'  => 'dry-run',
					/* translators: 1: old status, 2: new status. */
					'message' => sprintf( __( 'Would change status from "%1$s" to "%2$s".', 'bounce-bridge-for-fluentcrm' ), $old, $action ),
				);
			}

			if ( class_exists( '\FluentCrm\App\Hooks\Handlers\ExternalPages' ) ) {
				$handler = new \FluentCrm\App\Hooks\Handlers\ExternalPages();
				$handler->recordUnsubscribe(
					array(
						'email'  => $email,
						'status' => $action,
						'reason' => $reason,
					)
				);
			} else {
				$subscriber->updateStatus( $action );
			}

			return array(
				'result'  => BBFC_Log::APPLIED,
				/* translators: 1: old status, 2: new status. */
				'message' => sprintf( __( 'Status changed from "%1$s" to "%2$s".', 'bounce-bridge-for-fluentcrm' ), $old, $action ),
			);
		} catch ( \Throwable $e ) {
			return array(
				'result'  => BBFC_Log::ERROR,
				'message' => $e->getMessage(),
			);
		}
	}

	/**
	 * FluentCRM counts soft bounces per contact and only marks the contact
	 * bounced once its limit (default 5, filter fluent_crm/soft_bounce_limit)
	 * is exceeded. Unsubscribed/complained contacts are never touched.
	 */
	private static function apply_soft_bounce( $subscriber, $old, $dry_run, $reason ) {
		if ( ! in_array( $old, array( 'subscribed', 'pending', 'transactional' ), true ) ) {
			return array(
				'result'  => BBFC_Log::IGNORED,
				/* translators: %s: current FluentCRM status. */
				'message' => sprintf( __( 'Contact status is "%s"; soft bounce not counted.', 'bounce-bridge-for-fluentcrm' ), $old ),
			);
		}

		if ( $dry_run ) {
			return array(
				'result'  => 'dry-run',
				'message' => __( 'Would count a soft bounce (FluentCRM marks the contact bounced once its soft bounce limit is exceeded).', 'bounce-bridge-for-fluentcrm' ),
			);
		}

		if ( ! class_exists( '\FluentCrm\App\Hooks\Handlers\ExternalPages' ) ) {
			return array(
				'result'  => BBFC_Log::ERROR,
				'message' => __( 'This FluentCRM version has no soft bounce handler.', 'bounce-bridge-for-fluentcrm' ),
			);
		}

		$handler = new \FluentCrm\App\Hooks\Handlers\ExternalPages();
		$handler->recordSoftBounce(
			array(
				'email'  => $subscriber->email,
				'reason' => $reason,
			)
		);

		$fresh = \FluentCrm\App\Models\Subscriber::where( 'email', $subscriber->email )->first();
		$new   = $fresh ? (string) $fresh->status : $old;
		$count = function_exists( 'fluentcrm_get_subscriber_meta' ) ? (int) fluentcrm_get_subscriber_meta( $subscriber->id, '_soft_bounce_count', 0 ) : 0;

		if ( $new !== $old ) {
			return array(
				'result'  => BBFC_Log::APPLIED,
				/* translators: %s: new status. */
				'message' => sprintf( __( 'Soft bounce limit exceeded; status changed to "%s".', 'bounce-bridge-for-fluentcrm' ), $new ),
			);
		}

		return array(
			'result'  => BBFC_Log::APPLIED,
			/* translators: %d: soft bounce count. */
			'message' => sprintf( __( 'Soft bounce counted (%d so far).', 'bounce-bridge-for-fluentcrm' ), $count ),
		);
	}
}

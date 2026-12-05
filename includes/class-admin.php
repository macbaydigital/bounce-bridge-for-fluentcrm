<?php
/**
 * Admin screens: Settings, Activity Log, Test, Setup Guide.
 * Lives under Settings > Bounce Bridge.
 *
 * @package BounceBridge
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class BBFC_Admin {

	const SLUG = 'bounce-bridge';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_post_bbfc_clear_log', array( __CLASS__, 'handle_clear_log' ) );
		add_action( 'admin_post_bbfc_regenerate_token', array( __CLASS__, 'handle_regenerate_token' ) );
		if ( class_exists( 'BBFC_Updater' ) ) {
			add_action( 'admin_post_bbfc_check_updates', array( __CLASS__, 'handle_check_updates' ) );
		}
		add_filter( 'plugin_action_links_' . plugin_basename( BBFC_FILE ), array( __CLASS__, 'action_links' ) );
		add_filter( 'plugin_row_meta', array( __CLASS__, 'row_meta' ), 10, 2 );
	}

	public static function menu() {
		add_options_page(
			__( 'Bounce Bridge', 'bounce-bridge-for-fluentcrm' ),
			__( 'Bounce Bridge', 'bounce-bridge-for-fluentcrm' ),
			'manage_options',
			self::SLUG,
			array( __CLASS__, 'render' )
		);
	}

	public static function action_links( $links ) {
		$url = admin_url( 'options-general.php?page=' . self::SLUG );
		array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'bounce-bridge-for-fluentcrm' ) . '</a>' );
		return $links;
	}

	/**
	 * Extra links under the plugin description on the Plugins screen.
	 */
	public static function row_meta( $links, $file ) {
		if ( plugin_basename( BBFC_FILE ) === $file ) {
			$links[] = '<a href="' . esc_url( self::tab_url( 'guide' ) ) . '">' . esc_html__( 'Setup guide', 'bounce-bridge-for-fluentcrm' ) . '</a>';
		}
		return $links;
	}

	private static function tab_url( $tab, array $extra = array() ) {
		return add_query_arg( array_merge( array( 'page' => self::SLUG, 'tab' => $tab ), $extra ), admin_url( 'options-general.php' ) );
	}

	/* ------------------------------------------------------------------ */
	/* Actions                                                            */
	/* ------------------------------------------------------------------ */

	public static function handle_clear_log() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'bounce-bridge-for-fluentcrm' ) );
		}
		check_admin_referer( 'bbfc_clear_log' );
		BBFC_Log::clear();
		wp_safe_redirect( self::tab_url( 'log', array( 'cleared' => 1 ) ) );
		exit;
	}

	public static function handle_regenerate_token() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'bounce-bridge-for-fluentcrm' ) );
		}
		check_admin_referer( 'bbfc_regenerate_token' );
		BBFC_Settings::regenerate_token();
		wp_safe_redirect( self::tab_url( 'settings', array( 'regenerated' => 1 ) ) );
		exit;
	}

	public static function handle_check_updates() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'bounce-bridge-for-fluentcrm' ) );
		}
		check_admin_referer( 'bbfc_check_updates' );
		BBFC_Updater::clear_cache();
		BBFC_Updater::latest_release( true );
		delete_site_transient( 'update_plugins' );
		wp_safe_redirect( self::tab_url( 'settings', array( 'checked' => 1 ) ) );
		exit;
	}

	/* ------------------------------------------------------------------ */
	/* Page                                                               */
	/* ------------------------------------------------------------------ */

	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$tabs = array(
			'settings' => __( 'Settings', 'bounce-bridge-for-fluentcrm' ),
			'log'      => __( 'Activity Log', 'bounce-bridge-for-fluentcrm' ),
			'test'     => __( 'Test', 'bounce-bridge-for-fluentcrm' ),
			'guide'    => __( 'Setup Guide', 'bounce-bridge-for-fluentcrm' ),
		);
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$current = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'settings';
		if ( ! isset( $tabs[ $current ] ) ) {
			$current = 'settings';
		}

		echo '<div class="wrap"><h1>' . esc_html__( 'Bounce Bridge for FluentCRM', 'bounce-bridge-for-fluentcrm' ) . '</h1>';

		if ( ! BBFC_Contact_Updater::fluentcrm_available() ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'FluentCRM is not active. Bounce Bridge needs FluentCRM to update contacts.', 'bounce-bridge-for-fluentcrm' ) . '</p></div>';
		}

		echo '<nav class="nav-tab-wrapper">';
		foreach ( $tabs as $slug => $label ) {
			printf(
				'<a href="%s" class="nav-tab%s">%s</a>',
				esc_url( self::tab_url( $slug ) ),
				$slug === $current ? ' nav-tab-active' : '',
				esc_html( $label )
			);
		}
		echo '</nav>';

		settings_errors( 'bbfc_settings' );

		switch ( $current ) {
			case 'log':
				self::render_log();
				break;
			case 'test':
				self::render_test();
				break;
			case 'guide':
				self::render_guide();
				break;
			default:
				self::render_settings();
		}

		echo '</div>';
	}

	/* ------------------------------------------------------------------ */
	/* Settings tab                                                       */
	/* ------------------------------------------------------------------ */

	private static function render_status() {
		$settings = BBFC_Settings::all();
		$last     = BBFC_Log::last_verified_event();
		$rows     = array();

		$rows[] = array( BBFC_Contact_Updater::fluentcrm_available(), __( 'FluentCRM is active', 'bounce-bridge-for-fluentcrm' ) );
		$rows[] = array( (bool) BBFC_Settings::watched_senders(), __( 'At least one watched sending domain is set', 'bounce-bridge-for-fluentcrm' ) );
		foreach ( BBFC_Providers::all() as $id => $provider ) {
			$rows[] = array(
				'' !== BBFC_Settings::get_secret( $id ),
				/* translators: %s: provider name. */
				sprintf( __( '%s signing secret is saved', 'bounce-bridge-for-fluentcrm' ), $provider->get_label() ),
			);
		}

		echo '<h2>' . esc_html__( 'Status', 'bounce-bridge-for-fluentcrm' ) . '</h2><ul>';
		foreach ( $rows as $row ) {
			printf(
				'<li><span class="dashicons %s" style="color:%s"></span> %s</li>',
				$row[0] ? 'dashicons-yes-alt' : 'dashicons-warning',
				$row[0] ? '#00a32a' : '#dba617',
				esc_html( $row[1] )
			);
		}
		echo '<li><span class="dashicons dashicons-clock"></span> ';
		if ( $last ) {
			/* translators: %s: date/time of the last verified webhook. */
			printf( esc_html__( 'Last verified webhook received: %s', 'bounce-bridge-for-fluentcrm' ), esc_html( get_date_from_gmt( $last, 'Y-m-d H:i:s' ) ) );
		} else {
			esc_html_e( 'No verified webhook received yet.', 'bounce-bridge-for-fluentcrm' );
		}
		echo '</li></ul>';
		unset( $settings );
	}

	private static function render_settings() {
		$settings = BBFC_Settings::all();
		$name     = BBFC_Settings::OPTION;

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['regenerated'] ) ) {
			echo '<div class="notice notice-warning is-dismissible"><p>' . esc_html__( 'A new webhook URL was generated. Update the URL in your provider\'s webhook settings or events will be rejected.', 'bounce-bridge-for-fluentcrm' ) . '</p></div>';
		}

		self::render_status();

		echo '<form method="post" action="options.php">';
		settings_fields( 'bbfc_settings_group' );

		echo '<h2>' . esc_html__( 'Providers', 'bounce-bridge-for-fluentcrm' ) . '</h2>';
		echo '<table class="form-table" role="presentation">';
		foreach ( BBFC_Providers::all() as $id => $provider ) {
			$has_secret = '' !== BBFC_Settings::get_secret( $id );
			echo '<tr><th scope="row">' . esc_html( $provider->get_label() ) . '</th><td>';

			echo '<p><label>' . esc_html__( 'Webhook URL', 'bounce-bridge-for-fluentcrm' ) . '<br>';
			printf(
				'<input type="text" class="large-text code" readonly value="%s" onclick="this.select()"></label></p>',
				esc_attr( BBFC_Settings::webhook_url( $id ) )
			);

			printf(
				'<p><label for="bbfc-secret-%1$s">%2$s</label><br><input type="password" id="bbfc-secret-%1$s" class="regular-text" autocomplete="new-password" name="%3$s[secrets][%1$s]" value="" placeholder="%4$s"></p>',
				esc_attr( $id ),
				esc_html( $provider->get_secret_label() ),
				esc_attr( $name ),
				esc_attr( $has_secret ? __( 'Saved. Leave blank to keep it.', 'bounce-bridge-for-fluentcrm' ) : '' )
			);
			echo '</td></tr>';
		}
		echo '</table>';

		echo '<h2>' . esc_html__( 'Watched sending domains', 'bounce-bridge-for-fluentcrm' ) . '</h2>';
		echo '<p>' . esc_html__( 'Only events for emails sent FROM these domains or addresses are applied on this site. Everything else is ignored. This is what keeps several sites sharing one provider account from touching each other\'s contacts.', 'bounce-bridge-for-fluentcrm' ) . '</p>';
		printf(
			'<textarea name="%s[watched_senders]" rows="5" class="large-text code" placeholder="example.com">%s</textarea>',
			esc_attr( $name ),
			esc_textarea( (string) $settings['watched_senders'] )
		);
		echo '<p class="description">' . wp_kses_post( __( 'One per line. <code>example.com</code> matches that exact domain only. <code>*.example.com</code> matches any subdomain (not the bare domain). <code>news@example.com</code> matches a single address. Use the domain in your FluentCRM "From" address.', 'bounce-bridge-for-fluentcrm' ) ) . '</p>';

		echo '<h2>' . esc_html__( 'What to do for each event', 'bounce-bridge-for-fluentcrm' ) . '</h2>';
		echo '<table class="form-table" role="presentation">';
		foreach ( BBFC_Settings::event_labels() as $type => $label ) {
			echo '<tr><th scope="row">' . esc_html( $label ) . '</th><td>';
			printf( '<select name="%s[actions][%s]">', esc_attr( $name ), esc_attr( $type ) );
			foreach ( BBFC_Settings::action_choices() as $value => $choice_label ) {
				printf(
					'<option value="%s"%s>%s</option>',
					esc_attr( $value ),
					selected( $settings['actions'][ $type ], $value, false ),
					esc_html( $choice_label )
				);
			}
			echo '</select></td></tr>';
		}
		echo '</table>';
		echo '<p class="description">' . esc_html__( 'A contact is only ever moved "up" (Bounced, then Unsubscribed, then Complained). A later bounce will never undo an unsubscribe or complaint.', 'bounce-bridge-for-fluentcrm' ) . '</p>';

		echo '<h2>' . esc_html__( 'Advanced', 'bounce-bridge-for-fluentcrm' ) . '</h2>';
		echo '<table class="form-table" role="presentation">';
		if ( class_exists( 'BBFC_Updater' ) ) {
			printf(
				'<tr><th scope="row">%1$s</th><td><input type="hidden" name="%2$s[updates]" value="0"><label><input type="checkbox" name="%2$s[updates]" value="1"%3$s> %4$s</label><p class="description">%5$s</p></td></tr>',
				esc_html__( 'Plugin updates', 'bounce-bridge-for-fluentcrm' ),
				esc_attr( $name ),
				checked( ! empty( $settings['updates'] ), true, false ),
				esc_html__( 'Check for new versions and show them on the Plugins screen', 'bounce-bridge-for-fluentcrm' ),
				esc_html__( 'Only the plugin name and version are requested from github.com. No information about your site is sent.', 'bounce-bridge-for-fluentcrm' )
			);
		}
		printf(
			'<tr><th scope="row"><label for="bbfc-tol">%s</label></th><td><input type="number" id="bbfc-tol" min="60" max="3600" name="%s[tolerance]" value="%d"> <span class="description">%s</span></td></tr>',
			esc_html__( 'Timestamp tolerance (seconds)', 'bounce-bridge-for-fluentcrm' ),
			esc_attr( $name ),
			(int) $settings['tolerance'],
			esc_html__( 'Requests older or newer than this are rejected. Keep your server clock accurate.', 'bounce-bridge-for-fluentcrm' )
		);
		printf(
			'<tr><th scope="row"><label for="bbfc-ret">%s</label></th><td><input type="number" id="bbfc-ret" min="1" max="365" name="%s[log_retention_days]" value="%d"></td></tr>',
			esc_html__( 'Keep activity log for (days)', 'bounce-bridge-for-fluentcrm' ),
			esc_attr( $name ),
			(int) $settings['log_retention_days']
		);
		echo '</table>';

		submit_button();
		echo '</form>';

		echo '<hr><h2>' . esc_html__( 'Regenerate webhook URL', 'bounce-bridge-for-fluentcrm' ) . '</h2>';
		echo '<p>' . esc_html__( 'If the webhook URL has leaked, generate a new one. You must then update the URL in your provider.', 'bounce-bridge-for-fluentcrm' ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" onsubmit="return confirm(\'' . esc_js( __( 'Generate a new webhook URL? The old one will stop working.', 'bounce-bridge-for-fluentcrm' ) ) . '\');">';
		echo '<input type="hidden" name="action" value="bbfc_regenerate_token">';
		wp_nonce_field( 'bbfc_regenerate_token' );
		submit_button( __( 'Regenerate URL', 'bounce-bridge-for-fluentcrm' ), 'secondary', 'submit', false );
		echo '</form>';

		if ( class_exists( 'BBFC_Updater' ) ) {
			self::render_updates();
		}
	}

	private static function render_updates() {
		echo '<hr><h2>' . esc_html__( 'Updates', 'bounce-bridge-for-fluentcrm' ) . '</h2>';

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$just_checked = isset( $_GET['checked'] );

		if ( ! BBFC_Updater::enabled() ) {
			echo '<p>' . esc_html__( 'Update checks are turned off.', 'bounce-bridge-for-fluentcrm' ) . '</p>';
			return;
		}

		$release = BBFC_Updater::cached_release();
		echo '<p>';
		/* translators: %s: installed plugin version. */
		printf( esc_html__( 'Installed version: %s.', 'bounce-bridge-for-fluentcrm' ), '<strong>' . esc_html( BBFC_VERSION ) . '</strong>' );
		echo ' ';
		if ( $release ) {
			if ( version_compare( $release['version'], BBFC_VERSION, '>' ) ) {
				/* translators: %s: latest version. */
				printf( esc_html__( 'Version %s is available: update it from the Plugins screen.', 'bounce-bridge-for-fluentcrm' ), '<strong>' . esc_html( $release['version'] ) . '</strong>' );
			} else {
				esc_html_e( 'You have the latest version.', 'bounce-bridge-for-fluentcrm' );
			}
		} elseif ( $just_checked ) {
			esc_html_e( 'Could not reach the release server, or no release is published yet.', 'bounce-bridge-for-fluentcrm' );
		} else {
			esc_html_e( 'Latest version not checked yet.', 'bounce-bridge-for-fluentcrm' );
		}
		echo '</p>';

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="bbfc_check_updates">';
		wp_nonce_field( 'bbfc_check_updates' );
		submit_button( __( 'Check for updates now', 'bounce-bridge-for-fluentcrm' ), 'secondary', 'submit', false );
		echo '</form>';
	}

	/* ------------------------------------------------------------------ */
	/* Log tab                                                            */
	/* ------------------------------------------------------------------ */

	private static function render_log() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$page   = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
		$result = isset( $_GET['result'] ) ? sanitize_key( wp_unslash( $_GET['result'] ) ) : '';
		$cleared = isset( $_GET['cleared'] );
		// phpcs:enable

		$allowed = array( BBFC_Log::APPLIED, BBFC_Log::IGNORED, BBFC_Log::REJECTED, BBFC_Log::ERROR );
		if ( ! in_array( $result, $allowed, true ) ) {
			$result = '';
		}

		if ( $cleared ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Activity log cleared.', 'bounce-bridge-for-fluentcrm' ) . '</p></div>';
		}

		$per_page = 50;
		$data     = BBFC_Log::query( $page, $per_page, $result );

		echo '<ul class="subsubsub" style="margin-top:12px">';
		$filters = array_merge( array( '' => __( 'All', 'bounce-bridge-for-fluentcrm' ) ), array(
			BBFC_Log::APPLIED  => __( 'Applied', 'bounce-bridge-for-fluentcrm' ),
			BBFC_Log::IGNORED  => __( 'Ignored', 'bounce-bridge-for-fluentcrm' ),
			BBFC_Log::REJECTED => __( 'Rejected', 'bounce-bridge-for-fluentcrm' ),
			BBFC_Log::ERROR    => __( 'Error', 'bounce-bridge-for-fluentcrm' ),
		) );
		$links = array();
		foreach ( $filters as $value => $label ) {
			$links[] = sprintf(
				'<li><a href="%s"%s>%s</a></li>',
				esc_url( self::tab_url( 'log', '' === $value ? array() : array( 'result' => $value ) ) ),
				$value === $result ? ' class="current"' : '',
				esc_html( $label )
			);
		}
		echo implode( ' | ', $links ) . '</ul><br class="clear">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

		echo '<p class="description">' . esc_html__( 'Applied = a contact was updated. Ignored = event was for one of your senders but not acted on (unknown contact, setting off, already at that status). Events for senders that are not on your watched list are never logged. Rejected = request failed signature or format checks. Error = something went wrong while updating.', 'bounce-bridge-for-fluentcrm' ) . '</p>';

		echo '<table class="widefat striped"><thead><tr>';
		foreach ( array( 'Time', 'Provider', 'Event', 'Recipient', 'Sender', 'Result', 'Details' ) as $heading ) {
			echo '<th>' . esc_html( $heading ) . '</th>';
		}
		echo '</tr></thead><tbody>';

		if ( ! $data['rows'] ) {
			echo '<tr><td colspan="7">' . esc_html__( 'Nothing logged yet.', 'bounce-bridge-for-fluentcrm' ) . '</td></tr>';
		}
		foreach ( $data['rows'] as $row ) {
			printf(
				'<tr><td>%s</td><td>%s</td><td>%s</td><td>%s</td><td>%s</td><td><strong>%s</strong></td><td>%s</td></tr>',
				esc_html( get_date_from_gmt( $row->created_at, 'Y-m-d H:i:s' ) ),
				esc_html( $row->provider ),
				esc_html( $row->event_type ),
				esc_html( $row->email ),
				esc_html( $row->sender ),
				esc_html( $row->result ),
				esc_html( $row->message )
			);
		}
		echo '</tbody></table>';

		$pages = (int) ceil( $data['total'] / $per_page );
		if ( $pages > 1 ) {
			echo '<div class="tablenav"><div class="tablenav-pages">';
			echo wp_kses_post(
				paginate_links(
					array(
						'base'      => add_query_arg( 'paged', '%#%', self::tab_url( 'log', $result ? array( 'result' => $result ) : array() ) ),
						'format'    => '',
						'current'   => $page,
						'total'     => $pages,
						'prev_text' => '&laquo;',
						'next_text' => '&raquo;',
					)
				)
			);
			echo '</div></div>';
		}

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="margin-top:16px" onsubmit="return confirm(\'' . esc_js( __( 'Delete all log entries?', 'bounce-bridge-for-fluentcrm' ) ) . '\');">';
		echo '<input type="hidden" name="action" value="bbfc_clear_log">';
		wp_nonce_field( 'bbfc_clear_log' );
		submit_button( __( 'Clear log', 'bounce-bridge-for-fluentcrm' ), 'secondary', 'submit', false );
		echo '</form>';
	}

	/* ------------------------------------------------------------------ */
	/* Test tab (dry run)                                                 */
	/* ------------------------------------------------------------------ */

	private static function render_test() {
		$outcomes = null;
		$posted   = array(
			'type' => 'bounced',
			'from' => '',
			'to'   => '',
		);

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified just below.
		if ( isset( $_POST['bbfc_dry_run'] ) && current_user_can( 'manage_options' ) ) {
			check_admin_referer( 'bbfc_dry_run' );

			$type = isset( $_POST['type'] ) ? sanitize_key( wp_unslash( $_POST['type'] ) ) : 'bounced';
			$type = array_key_exists( $type, BBFC_Settings::event_labels() ) ? $type : 'bounced';
			$from = BBFC_Util::extract_address( isset( $_POST['from'] ) ? sanitize_text_field( wp_unslash( $_POST['from'] ) ) : '' );
			$to   = BBFC_Util::extract_address( isset( $_POST['to'] ) ? sanitize_text_field( wp_unslash( $_POST['to'] ) ) : '' );

			$posted = array(
				'type' => $type,
				'from' => $from,
				'to'   => $to,
			);

			if ( '' === $from || '' === $to ) {
				echo '<div class="notice notice-error"><p>' . esc_html__( 'Enter a valid sender and recipient address.', 'bounce-bridge-for-fluentcrm' ) . '</p></div>';
			} else {
				$outcomes = BBFC_Event_Processor::evaluate(
					array(
						'id'         => '',
						'type'       => $type,
						'raw_type'   => 'test.' . $type,
						'from'       => $from,
						'recipients' => array( $to ),
					),
					true
				);
			}
		}

		echo '<h2>' . esc_html__( 'Dry-run test', 'bounce-bridge-for-fluentcrm' ) . '</h2>';
		echo '<p>' . esc_html__( 'Simulates an event against your current settings and FluentCRM contacts. Nothing is changed and nothing is logged. Use it to confirm your watched domains and event actions behave as you expect before relying on real webhooks.', 'bounce-bridge-for-fluentcrm' ) . '</p>';

		echo '<form method="post"><input type="hidden" name="bbfc_dry_run" value="1">';
		wp_nonce_field( 'bbfc_dry_run' );
		echo '<table class="form-table" role="presentation">';

		echo '<tr><th scope="row"><label for="bbfc-t-type">' . esc_html__( 'Event', 'bounce-bridge-for-fluentcrm' ) . '</label></th><td><select id="bbfc-t-type" name="type">';
		foreach ( BBFC_Settings::event_labels() as $value => $label ) {
			printf( '<option value="%s"%s>%s</option>', esc_attr( $value ), selected( $posted['type'], $value, false ), esc_html( $label ) );
		}
		echo '</select></td></tr>';

		printf(
			'<tr><th scope="row"><label for="bbfc-t-from">%s</label></th><td><input type="text" id="bbfc-t-from" class="regular-text" name="from" value="%s" placeholder="hello@example.com"></td></tr>',
			esc_html__( 'Sent from', 'bounce-bridge-for-fluentcrm' ),
			esc_attr( $posted['from'] )
		);
		printf(
			'<tr><th scope="row"><label for="bbfc-t-to">%s</label></th><td><input type="text" id="bbfc-t-to" class="regular-text" name="to" value="%s" placeholder="contact@example.org"></td></tr>',
			esc_html__( 'Recipient (contact email)', 'bounce-bridge-for-fluentcrm' ),
			esc_attr( $posted['to'] )
		);
		echo '</table>';
		submit_button( __( 'Run dry-run', 'bounce-bridge-for-fluentcrm' ) );
		echo '</form>';

		if ( null !== $outcomes ) {
			echo '<h3>' . esc_html__( 'Result', 'bounce-bridge-for-fluentcrm' ) . '</h3><table class="widefat striped"><thead><tr><th>' . esc_html__( 'Outcome', 'bounce-bridge-for-fluentcrm' ) . '</th><th>' . esc_html__( 'Details', 'bounce-bridge-for-fluentcrm' ) . '</th></tr></thead><tbody>';
			foreach ( $outcomes as $outcome ) {
				printf( '<tr><td><strong>%s</strong></td><td>%s</td></tr>', esc_html( $outcome['result'] ), esc_html( $outcome['message'] ) );
			}
			echo '</tbody></table>';
		}
	}

	/* ------------------------------------------------------------------ */
	/* Setup guide tab                                                    */
	/* ------------------------------------------------------------------ */

	private static function render_guide() {
		$allowed = array(
			'strong' => array(),
			'code'   => array(),
			'em'     => array(),
		);

		echo '<h2>' . esc_html__( 'How it works', 'bounce-bridge-for-fluentcrm' ) . '</h2>';
		echo '<p>' . esc_html__( 'Your email provider calls a private URL on this site whenever an email bounces or is reported as spam. Bounce Bridge checks the request is genuine, checks the email was sent from one of your watched domains, and then updates that contact\'s status in FluentCRM.', 'bounce-bridge-for-fluentcrm' ) . '</p>';

		echo '<h2>' . esc_html__( 'Setup', 'bounce-bridge-for-fluentcrm' ) . '</h2><ol>';
		echo '<li>' . wp_kses( __( 'Make sure FluentCRM is installed and sending through your provider.', 'bounce-bridge-for-fluentcrm' ), $allowed ) . '</li>';
		echo '<li>' . wp_kses( __( 'On the <strong>Settings</strong> tab, add your <strong>Watched sending domains</strong>: the domain(s) in the From address FluentCRM uses on this site (for example <code>example.com</code>). Save.', 'bounce-bridge-for-fluentcrm' ), $allowed ) . '</li>';
		echo '<li>' . wp_kses( __( 'Follow the provider steps below to create a webhook in your provider and save its signing secret here.', 'bounce-bridge-for-fluentcrm' ), $allowed ) . '</li>';
		echo '<li>' . wp_kses( __( '<strong>Using Cloudflare or another firewall?</strong> Allow requests to <code>/wp-json/bounce-bridge/</code> through. A managed challenge, Bot Fight Mode or similar check cannot be completed by a webhook, so events are blocked before they reach WordPress. In Cloudflare, add a WAF custom rule with action <em>Skip</em> (skip the remaining security features) when the URI Path starts with <code>/wp-json/bounce-bridge/</code>. The endpoint is still protected by its secret URL and the provider\'s signature check.', 'bounce-bridge-for-fluentcrm' ), $allowed ) . '</li>';
		echo '<li>' . wp_kses( __( 'Review <strong>What to do for each event</strong>. The defaults suit most sites.', 'bounce-bridge-for-fluentcrm' ), $allowed ) . '</li>';
		echo '<li>' . wp_kses( __( 'Open the <strong>Test</strong> tab and dry-run an event for a real contact to confirm it would be updated.', 'bounce-bridge-for-fluentcrm' ), $allowed ) . '</li>';
		echo '<li>' . wp_kses( __( 'Do a live check: send an email from FluentCRM to an address that will bounce (a made-up mailbox on a real domain you control works), wait a few minutes, then check the <strong>Activity Log</strong> and the contact in FluentCRM.', 'bounce-bridge-for-fluentcrm' ), $allowed ) . '</li>';
		echo '</ol>';

		foreach ( BBFC_Providers::all() as $id => $provider ) {
			/* translators: %s: provider name. */
			echo '<h2>' . esc_html( sprintf( __( 'Provider: %s', 'bounce-bridge-for-fluentcrm' ), $provider->get_label() ) ) . '</h2><ol>';
			foreach ( $provider->get_setup_steps( BBFC_Settings::webhook_url( $id ) ) as $step ) {
				echo '<li>' . wp_kses( $step, $allowed ) . '</li>';
			}
			echo '</ol>';
		}

		echo '<h2>' . esc_html__( 'Several sites on one provider account', 'bounce-bridge-for-fluentcrm' ) . '</h2>';
		echo '<p>' . esc_html__( 'Install the plugin on each site and give each site its own webhook (its own URL and secret) in the provider. On each site, list only the domains that site sends from. A site ignores events for any other domain, so a bounce for one site never changes another site\'s contacts. If two sites send from the same domain, use full addresses (for example news@example.com) to tell them apart.', 'bounce-bridge-for-fluentcrm' ) . '</p>';

		echo '<h2>' . esc_html__( 'Troubleshooting', 'bounce-bridge-for-fluentcrm' ) . '</h2><ul style="list-style:disc;margin-left:20px">';
		$tips = array(
			__( 'Nothing in the log: the provider cannot reach the URL. Check the URL was pasted exactly. Cloudflare managed challenges and Bot Fight Mode are the most common cause: add a rule that skips security checks for URI paths starting with /wp-json/bounce-bridge/. Other firewalls and security plugins that restrict the REST API can do the same.', 'bounce-bridge-for-fluentcrm' ),
			__( 'Rejected: signature does not match. Re-copy the signing secret from the provider webhook, and make sure the webhook was not re-created (re-creating changes the secret).', 'bounce-bridge-for-fluentcrm' ),
			__( 'Rejected: timestamp outside window. Your server clock is likely wrong; fix it, or raise the tolerance under Advanced.', 'bounce-bridge-for-fluentcrm' ),
			__( 'An email you expected is missing from the log: events for senders that are not on your watched list are deliberately not logged. Check the From address is covered by your watched domains (the Test tab shows whether a sender matches).', 'bounce-bridge-for-fluentcrm' ),
			__( 'Ignored: no contact. The recipient is not a FluentCRM contact on this site (normal for transactional mail or other mail that was not sent through FluentCRM).', 'bounce-bridge-for-fluentcrm' ),
		);
		foreach ( $tips as $tip ) {
			echo '<li>' . esc_html( $tip ) . '</li>';
		}
		echo '</ul>';
	}
}

<?php
/**
 * Activity log stored in a custom table.
 *
 * @package BounceBridge
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class BBFC_Log {

	const DB_VERSION        = '2';
	const DB_VERSION_OPTION = 'bbfc_db_version';

	/** Result values. */
	const APPLIED  = 'applied';
	const IGNORED  = 'ignored';
	const REJECTED = 'rejected';
	const ERROR    = 'error';

	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'bbfc_log';
	}

	public static function create_table() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table   = self::table();
		$charset = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE {$table} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  created_at datetime NOT NULL,
  provider varchar(32) NOT NULL DEFAULT '',
  event_type varchar(64) NOT NULL DEFAULT '',
  event_id varchar(100) NOT NULL DEFAULT '',
  email varchar(190) NOT NULL DEFAULT '',
  sender varchar(190) NOT NULL DEFAULT '',
  result varchar(20) NOT NULL DEFAULT '',
  message text NOT NULL,
  PRIMARY KEY  (id),
  KEY created_at (created_at),
  KEY result (result)
) {$charset};";

		dbDelta( $sql );
		update_option( self::DB_VERSION_OPTION, self::DB_VERSION, false );
	}

	public static function maybe_upgrade() {
		$installed = get_option( self::DB_VERSION_OPTION );
		if ( self::DB_VERSION !== $installed ) {
			self::create_table();
			if ( $installed && version_compare( (string) $installed, '2', '<' ) ) {
				self::delete_unrelated_sender_rows();
			}
		}
	}

	/**
	 * Versions before 0.3.4 logged events for senders that are not on the
	 * watched list. Remove those rows once.
	 */
	public static function delete_unrelated_sender_rows() {
		global $wpdb;
		$table = self::table();
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE result = %s AND message LIKE %s", self::IGNORED, $wpdb->esc_like( 'Sender is not in the watched list' ) . '%' ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * Record one row.
	 *
	 * @param array $row provider, event_type, event_id, email, sender, result, message.
	 */
	public static function add( array $row ) {
		global $wpdb;
		$row = wp_parse_args(
			$row,
			array(
				'provider'   => '',
				'event_type' => '',
				'event_id'   => '',
				'email'      => '',
				'sender'     => '',
				'result'     => self::IGNORED,
				'message'    => '',
			)
		);

		$wpdb->insert(
			self::table(),
			array(
				'created_at' => gmdate( 'Y-m-d H:i:s' ),
				'provider'   => substr( sanitize_key( $row['provider'] ), 0, 32 ),
				'event_type' => substr( sanitize_text_field( $row['event_type'] ), 0, 64 ),
				'event_id'   => substr( sanitize_text_field( $row['event_id'] ), 0, 100 ),
				'email'      => substr( sanitize_text_field( $row['email'] ), 0, 190 ),
				'sender'     => substr( sanitize_text_field( $row['sender'] ), 0, 190 ),
				'result'     => sanitize_key( $row['result'] ),
				'message'    => sanitize_text_field( $row['message'] ),
			),
			array( '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s' )
		);
	}

	/**
	 * @param int    $page     1-based.
	 * @param int    $per_page Rows per page.
	 * @param string $result   Optional result filter.
	 * @return array{rows:array,total:int}
	 */
	public static function query( $page = 1, $per_page = 50, $result = '' ) {
		global $wpdb;
		$table  = self::table();
		$offset = max( 0, ( $page - 1 ) * $per_page );

		if ( '' !== $result ) {
			$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE result = %s", $result ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE result = %s ORDER BY id DESC LIMIT %d OFFSET %d", $result, $per_page, $offset ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		} else {
			$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} ORDER BY id DESC LIMIT %d OFFSET %d", $per_page, $offset ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}

		return array(
			'rows'  => is_array( $rows ) ? $rows : array(),
			'total' => $total,
		);
	}

	/**
	 * Timestamp (UTC, MySQL format) of the last request that passed
	 * signature verification, or empty string.
	 */
	public static function last_verified_event() {
		global $wpdb;
		$table = self::table();
		$value = $wpdb->get_var( "SELECT created_at FROM {$table} WHERE result IN ('applied','ignored','error') ORDER BY id DESC LIMIT 1" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $value ? (string) $value : '';
	}

	public static function clear() {
		global $wpdb;
		$table = self::table();
		$wpdb->query( "TRUNCATE TABLE {$table}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	public static function prune() {
		global $wpdb;
		$days  = (int) BBFC_Settings::get( 'log_retention_days' );
		$table = self::table();
		$limit = gmdate( 'Y-m-d H:i:s', time() - ( $days * DAY_IN_SECONDS ) );
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE created_at < %s", $limit ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}
}

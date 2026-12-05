<?php
/**
 * Small shared helpers.
 *
 * @package BounceBridge
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class BBFC_Util {

	/**
	 * Pull a bare, lower-cased email address out of "Name <a@b.com>" or "a@b.com".
	 *
	 * @param mixed $value Raw value.
	 * @return string Empty string when no valid address is found.
	 */
	public static function extract_address( $value ) {
		if ( ! is_string( $value ) ) {
			return '';
		}
		$value = trim( $value );
		if ( preg_match( '/<([^>]+)>/', $value, $m ) ) {
			$value = $m[1];
		}
		$value = strtolower( trim( $value ) );
		return is_email( $value ) ? $value : '';
	}

	/**
	 * Parse the watched-senders textarea into a clean list of entries.
	 *
	 * @param string $raw Newline separated entries.
	 * @return string[]
	 */
	public static function parse_senders( $raw ) {
		$entries = array();
		foreach ( preg_split( '/[\r\n,]+/', (string) $raw ) as $line ) {
			$line = strtolower( trim( $line ) );
			$line = ltrim( $line, '@' );
			if ( '' === $line || '#' === $line[0] ) {
				continue;
			}
			if ( self::is_valid_sender_entry( $line ) ) {
				$entries[] = $line;
			}
		}
		return array_values( array_unique( $entries ) );
	}

	/**
	 * Entry is either a full address, a domain, or a *.wildcard.domain.
	 *
	 * @param string $entry Lower-cased entry.
	 * @return bool
	 */
	public static function is_valid_sender_entry( $entry ) {
		if ( false !== strpos( $entry, '@' ) ) {
			return (bool) is_email( $entry );
		}
		return (bool) preg_match( '/^(\*\.)?([a-z0-9]([a-z0-9-]*[a-z0-9])?\.)+[a-z]{2,}$/', $entry );
	}

	/**
	 * Does a From address match any watched entry?
	 *
	 * "acme.com" matches only that exact domain, "*.acme.com" matches any
	 * subdomain (not the bare domain), "hi@acme.com" matches one address.
	 *
	 * @param string   $from    Bare lower-cased From address.
	 * @param string[] $entries Parsed watched entries.
	 * @return bool
	 */
	public static function sender_matches( $from, array $entries ) {
		if ( '' === $from || false === strpos( $from, '@' ) ) {
			return false;
		}
		$domain = substr( strrchr( $from, '@' ), 1 );

		foreach ( $entries as $entry ) {
			if ( false !== strpos( $entry, '@' ) ) {
				if ( $entry === $from ) {
					return true;
				}
			} elseif ( 0 === strpos( $entry, '*.' ) ) {
				$suffix = substr( $entry, 1 ); // ".acme.com".
				if ( strlen( $domain ) > strlen( $suffix ) && substr( $domain, -strlen( $suffix ) ) === $suffix ) {
					return true;
				}
			} elseif ( $entry === $domain ) {
				return true;
			}
		}
		return false;
	}
}

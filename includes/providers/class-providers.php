<?php
/**
 * Provider registry.
 *
 * @package BounceBridge
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class BBFC_Providers {

	/** @var array<string,BBFC_Provider>|null */
	private static $cache = null;

	/**
	 * @return array<string,BBFC_Provider> keyed by provider id.
	 */
	public static function all() {
		if ( null === self::$cache ) {
			$providers = array( new BBFC_Provider_Emailit() );

			/**
			 * Register additional providers.
			 *
			 * @param BBFC_Provider[] $providers Provider instances.
			 */
			$providers = apply_filters( 'bbfc_providers', $providers );

			self::$cache = array();
			foreach ( (array) $providers as $provider ) {
				if ( $provider instanceof BBFC_Provider ) {
					self::$cache[ $provider->get_id() ] = $provider;
				}
			}
		}
		return self::$cache;
	}

	/**
	 * @param string $id Provider id.
	 * @return BBFC_Provider|null
	 */
	public static function get( $id ) {
		$all = self::all();
		return isset( $all[ $id ] ) ? $all[ $id ] : null;
	}
}

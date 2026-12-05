<?php
/**
 * Self-updater: shows new versions published as GitHub releases on the
 * normal WordPress Plugins / Updates screens.
 *
 * Only the plugin version is requested from the release server. The request
 * carries no site URL or other site data (the default WordPress user agent,
 * which includes the site URL, is replaced).
 *
 * @package BounceBridge
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class BBFC_Updater {

	const SLUG        = 'bounce-bridge-for-fluentcrm';
	const API_URL     = 'https://api.github.com/repos/macbaydigital/bounce-bridge-for-fluentcrm/releases/latest';
	const REPO_URL    = 'https://github.com/macbaydigital/bounce-bridge-for-fluentcrm';
	const CACHE_KEY   = 'bbfc_latest_release';
	const CACHE_OK    = 6 * HOUR_IN_SECONDS;
	const CACHE_ERROR = HOUR_IN_SECONDS;

	public static function init() {
		if ( ! self::enabled() ) {
			return;
		}
		add_filter( 'pre_set_site_transient_update_plugins', array( __CLASS__, 'inject_update' ) );
		add_filter( 'site_transient_update_plugins', array( __CLASS__, 'drop_stale_entry' ) );
		add_filter( 'plugins_api', array( __CLASS__, 'plugin_info' ), 20, 3 );
		add_filter( 'upgrader_source_selection', array( __CLASS__, 'fix_source_dir' ), 10, 4 );
		add_action( 'upgrader_process_complete', array( __CLASS__, 'clear_cache' ) );
	}

	/**
	 * Turn off with the settings checkbox or:
	 * add_filter( 'bbfc_enable_updater', '__return_false' );
	 * (Do that for copies distributed through WordPress.org.)
	 */
	public static function enabled() {
		return (bool) apply_filters( 'bbfc_enable_updater', (bool) BBFC_Settings::get( 'updates' ) );
	}

	/**
	 * Version of the plugin file as it is on disk right now.
	 *
	 * Right after an upgrade, WordPress re-checks for updates inside the same
	 * request, which is still running the OLD code, so the BBFC_VERSION
	 * constant is stale. Comparing against that would re-offer the version
	 * that was just installed.
	 */
	public static function installed_version() {
		static $version = null;
		if ( null === $version ) {
			$data    = get_file_data( BBFC_FILE, array( 'Version' => 'Version' ) );
			$version = ! empty( $data['Version'] ) ? $data['Version'] : BBFC_VERSION;
		}
		return $version;
	}

	public static function plugin_file() {
		return plugin_basename( BBFC_FILE );
	}

	public static function api_url() {
		return (string) apply_filters( 'bbfc_update_api_url', self::API_URL );
	}

	/**
	 * Latest release without hitting the network (for the settings screen).
	 *
	 * @return array|null
	 */
	public static function cached_release() {
		$cached = get_transient( self::CACHE_KEY );
		return ( is_array( $cached ) && empty( $cached['error'] ) ) ? $cached : null;
	}

	public static function clear_cache() {
		delete_transient( self::CACHE_KEY );
	}

	/**
	 * Latest release, cached. Returns null when unavailable.
	 *
	 * @param bool $force Skip the cache.
	 * @return array|null version, package, url, notes, published
	 */
	public static function latest_release( $force = false ) {
		if ( ! $force ) {
			$cached = get_transient( self::CACHE_KEY );
			if ( is_array( $cached ) ) {
				return empty( $cached['error'] ) ? $cached : null;
			}
		}

		$release = self::fetch_release();
		set_transient(
			self::CACHE_KEY,
			$release ? $release : array( 'error' => true ),
			$release ? self::CACHE_OK : self::CACHE_ERROR
		);
		return $release;
	}

	private static function fetch_release() {
		$api      = self::api_url();
		$response = wp_remote_get(
			$api,
			array(
				'timeout'    => 10,
				'user-agent' => 'BounceBridgeForFluentCRM/' . BBFC_VERSION,
				'headers'    => array( 'Accept' => 'application/json' ),
			)
		);

		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return null;
		}

		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $data ) || empty( $data['tag_name'] ) || ! is_string( $data['tag_name'] ) ) {
			return null;
		}

		$version = ltrim( $data['tag_name'], 'vV' );
		if ( ! preg_match( '/^\d+(\.\d+){1,3}$/', $version ) ) {
			return null; // Ignore pre-release style tags.
		}

		$package = '';
		if ( ! empty( $data['assets'] ) && is_array( $data['assets'] ) ) {
			foreach ( $data['assets'] as $asset ) {
				if ( ! empty( $asset['name'] ) && ! empty( $asset['browser_download_url'] )
					&& 0 === strpos( $asset['name'], self::SLUG ) && '.zip' === substr( $asset['name'], -4 ) ) {
					$package = (string) $asset['browser_download_url'];
					break;
				}
			}
		}
		if ( '' === $package && ! empty( $data['zipball_url'] ) ) {
			$package = (string) $data['zipball_url'];
		}

		// The download must come from the same host as the release API.
		$api_host = wp_parse_url( $api, PHP_URL_HOST );
		$pkg_host = wp_parse_url( $package, PHP_URL_HOST );
		if ( '' === $package || ! $api_host || ! $pkg_host || strtolower( $api_host ) !== strtolower( $pkg_host ) ) {
			return null;
		}

		return array(
			'version'   => $version,
			'package'   => $package,
			'url'       => ! empty( $data['html_url'] ) ? esc_url_raw( $data['html_url'] ) : self::REPO_URL,
			'notes'     => isset( $data['body'] ) ? (string) $data['body'] : '',
			'published' => isset( $data['published_at'] ) ? (string) $data['published_at'] : '',
		);
	}

	/**
	 * Safety net on every read: never show an update for a version that is
	 * already installed, whatever was stored earlier (for example by the
	 * previous version's code during the upgrade request).
	 */
	public static function drop_stale_entry( $value ) {
		$file = self::plugin_file();
		if ( is_object( $value ) && isset( $value->response[ $file ]->new_version )
			&& version_compare( $value->response[ $file ]->new_version, self::installed_version(), '<=' ) ) {
			unset( $value->response[ $file ] );
		}
		return $value;
	}

	public static function inject_update( $transient ) {
		if ( ! is_object( $transient ) ) {
			return $transient;
		}

		$file      = self::plugin_file();
		$installed = self::installed_version();
		$release   = self::latest_release();
		$item    = (object) array(
			'id'            => 'github.com/macbaydigital/' . self::SLUG,
			'slug'          => self::SLUG,
			'plugin'        => $file,
			'new_version'   => $installed,
			'url'           => self::REPO_URL,
			'package'       => '',
			'icons'         => array(),
			'banners'       => array(),
			'requires_php'  => '7.4',
			'compatibility' => new stdClass(),
		);

		if ( $release && version_compare( $release['version'], $installed, '>' ) ) {
			$item->new_version = $release['version'];
			$item->url         = $release['url'];
			$item->package     = $release['package'];

			if ( ! isset( $transient->response ) || ! is_array( $transient->response ) ) {
				$transient->response = array();
			}
			$transient->response[ $file ] = $item;
			if ( isset( $transient->no_update[ $file ] ) ) {
				unset( $transient->no_update[ $file ] );
			}
		} else {
			if ( ! isset( $transient->no_update ) || ! is_array( $transient->no_update ) ) {
				$transient->no_update = array();
			}
			$transient->no_update[ $file ] = $item;
		}

		return $transient;
	}

	/**
	 * Populate the "View details" popup.
	 */
	public static function plugin_info( $result, $action, $args ) {
		if ( 'plugin_information' !== $action || ! isset( $args->slug ) || self::SLUG !== $args->slug ) {
			return $result;
		}

		$release = self::latest_release();
		$notes   = $release && '' !== trim( $release['notes'] ) ? $release['notes'] : __( 'See the release page for details.', 'bounce-bridge-for-fluentcrm' );

		return (object) array(
			'name'          => 'Bounce Bridge for FluentCRM',
			'slug'          => self::SLUG,
			'version'       => $release ? $release['version'] : self::installed_version(),
			'author'        => 'Macbay Digital',
			'homepage'      => self::REPO_URL,
			'requires'      => '5.8',
			'requires_php'  => '7.4',
			'last_updated'  => $release ? $release['published'] : '',
			'download_link' => $release ? $release['package'] : '',
			'sections'      => array(
				'description' => wpautop( esc_html__( 'Updates FluentCRM contact status from email provider bounce and complaint webhooks.', 'bounce-bridge-for-fluentcrm' ) ),
				'changelog'   => wpautop( esc_html( $notes ) ),
			),
		);
	}

	/**
	 * GitHub's auto-generated source archives unpack into a folder named
	 * after the repo and ref, not the plugin slug. Rename it so the update
	 * replaces the installed plugin instead of creating a second copy.
	 * (A zip built by bin/build-zip.sh already has the right folder.)
	 */
	public static function fix_source_dir( $source, $remote_source, $upgrader, $hook_extra ) {
		if ( empty( $hook_extra['plugin'] ) || self::plugin_file() !== $hook_extra['plugin'] ) {
			return $source;
		}
		if ( self::SLUG === basename( untrailingslashit( $source ) ) ) {
			return $source;
		}

		global $wp_filesystem;
		$target = trailingslashit( $remote_source ) . self::SLUG . '/';
		if ( $wp_filesystem && $wp_filesystem->move( untrailingslashit( $source ), untrailingslashit( $target ), true ) ) {
			return $target;
		}
		return $source;
	}
}

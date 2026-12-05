<?php
/**
 * Lightweight free updater for DNDV plugins (api.dndv.ir/plugins).
 *
 * Shared class name so both plugins can include the same file safely.
 *
 * @package Dndv
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( class_exists( 'Dndv_Plugin_Updater', false ) ) {
	return;
}

/**
 * Hooks into WordPress plugin update transient.
 */
class Dndv_Plugin_Updater {

	/**
	 * Absolute path to main plugin file.
	 *
	 * @var string
	 */
	private $file;

	/**
	 * Plugin basename (folder/file.php).
	 *
	 * @var string
	 */
	private $basename;

	/**
	 * Plugin slug / folder name.
	 *
	 * @var string
	 */
	private $slug;

	/**
	 * Current installed version.
	 *
	 * @var string
	 */
	private $version;

	/**
	 * API base without trailing slash.
	 *
	 * @var string
	 */
	private $api_base;

	/**
	 * Cache key.
	 *
	 * @var string
	 */
	private $cache_key;

	/**
	 * Cache TTL seconds.
	 *
	 * @var int
	 */
	private $cache_ttl = 21600; // 6 hours.

	/**
	 * Register updater for one plugin.
	 *
	 * @param string $file     Main plugin file (__FILE__).
	 * @param string $slug     Plugin slug.
	 * @param string $version  Current version.
	 * @param string $api_base API base URL.
	 */
	public static function register( $file, $slug, $version, $api_base = 'https://api.dndv.ir/plugins' ) {
		new self( $file, $slug, $version, $api_base );
	}

	/**
	 * Constructor.
	 *
	 * @param string $file     Main plugin file.
	 * @param string $slug     Slug.
	 * @param string $version  Version.
	 * @param string $api_base API base.
	 */
	private function __construct( $file, $slug, $version, $api_base ) {
		$this->file      = $file;
		$this->basename  = plugin_basename( $file );
		$this->slug      = sanitize_title( $slug );
		$this->version   = (string) $version;
		$this->api_base  = untrailingslashit( $api_base );
		$this->cache_key = 'dndv_upd_' . md5( $this->slug . '|' . $this->basename );

		add_filter( 'pre_set_site_transient_update_plugins', array( $this, 'check_update' ) );
		add_filter( 'plugins_api', array( $this, 'plugins_api' ), 20, 3 );
		add_action( 'upgrader_process_complete', array( $this, 'clear_cache_after_update' ), 10, 2 );
	}

	/**
	 * Inject update into WP transient when remote version is newer.
	 *
	 * @param object $transient Transient.
	 * @return object
	 */
	public function check_update( $transient ) {
		if ( ! is_object( $transient ) ) {
			$transient = new stdClass();
		}

		if ( empty( $transient->checked ) ) {
			return $transient;
		}

		$remote = $this->get_remote_info();

		if ( ! $remote || empty( $remote->version ) || empty( $remote->download_url ) ) {
			return $transient;
		}

		if ( version_compare( $this->version, $remote->version, '<' ) ) {
			$plugin = (object) array(
				'slug'         => $this->slug,
				'plugin'       => $this->basename,
				'new_version'  => $remote->version,
				'url'          => isset( $remote->homepage ) ? $remote->homepage : '',
				'package'      => $remote->download_url,
				'icons'        => isset( $remote->icons ) && is_object( $remote->icons ) ? (array) $remote->icons : array(),
				'banners'      => isset( $remote->banners ) && is_object( $remote->banners ) ? (array) $remote->banners : array(),
				'tested'       => isset( $remote->tested ) ? $remote->tested : '',
				'requires'     => isset( $remote->requires ) ? $remote->requires : '',
				'requires_php' => isset( $remote->requires_php ) ? $remote->requires_php : '',
			);

			$transient->response[ $this->basename ] = $plugin;
		} else {
			$transient->no_update[ $this->basename ] = (object) array(
				'slug'        => $this->slug,
				'plugin'      => $this->basename,
				'new_version' => $this->version,
				'url'         => isset( $remote->homepage ) ? $remote->homepage : '',
				'package'     => '',
				'icons'       => array(),
				'banners'     => array(),
			);
		}

		return $transient;
	}

	/**
	 * Provide plugin details modal data.
	 *
	 * @param mixed  $result Result.
	 * @param string $action Action.
	 * @param object $args   Args.
	 * @return mixed
	 */
	public function plugins_api( $result, $action, $args ) {
		if ( 'plugin_information' !== $action ) {
			return $result;
		}

		if ( empty( $args->slug ) || $args->slug !== $this->slug ) {
			return $result;
		}

		$remote = $this->get_remote_info( true );

		if ( ! $remote ) {
			return $result;
		}

		return (object) array(
			'name'           => isset( $remote->name ) ? $remote->name : $this->slug,
			'slug'           => $this->slug,
			'version'        => $remote->version,
			'author'         => isset( $remote->author ) ? $remote->author : '',
			'author_profile' => isset( $remote->author_profile ) ? $remote->author_profile : '',
			'homepage'       => isset( $remote->homepage ) ? $remote->homepage : '',
			'requires'       => isset( $remote->requires ) ? $remote->requires : '',
			'tested'         => isset( $remote->tested ) ? $remote->tested : '',
			'requires_php'   => isset( $remote->requires_php ) ? $remote->requires_php : '',
			'last_updated'   => isset( $remote->last_updated ) ? $remote->last_updated : '',
			'download_link'  => $remote->download_url,
			'sections'       => isset( $remote->sections ) ? (array) $remote->sections : array(),
			'banners'        => isset( $remote->banners ) ? (array) $remote->banners : array(),
			'icons'          => isset( $remote->icons ) ? (array) $remote->icons : array(),
		);
	}

	/**
	 * Clear cache after this plugin updates.
	 *
	 * @param WP_Upgrader $upgrader Upgrader.
	 * @param array       $options  Options.
	 */
	public function clear_cache_after_update( $upgrader, $options ) {
		if ( empty( $options['action'] ) || 'update' !== $options['action'] || empty( $options['type'] ) || 'plugin' !== $options['type'] ) {
			return;
		}

		if ( empty( $options['plugins'] ) || ! is_array( $options['plugins'] ) ) {
			return;
		}

		if ( in_array( $this->basename, $options['plugins'], true ) ) {
			delete_transient( $this->cache_key );
		}
	}

	/**
	 * Fetch and cache remote info.json.
	 *
	 * @param bool $force Force refresh.
	 * @return object|false
	 */
	private function get_remote_info( $force = false ) {
		if ( ! $force ) {
			$cached = get_transient( $this->cache_key );
			if ( is_object( $cached ) ) {
				return $cached;
			}
		}

		$url = $this->api_base . '/' . rawurlencode( $this->slug ) . '/info.json';

		$response = wp_remote_get(
			$url,
			array(
				'timeout' => 12,
				'headers' => array(
					'Accept' => 'application/json',
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			return false;
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$body = wp_remote_retrieve_body( $response );

		if ( 200 !== $code || '' === $body ) {
			return false;
		}

		$data = json_decode( $body );

		if ( ! is_object( $data ) || empty( $data->version ) ) {
			return false;
		}

		set_transient( $this->cache_key, $data, $this->cache_ttl );

		return $data;
	}
}

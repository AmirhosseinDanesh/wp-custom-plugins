<?php
/**
 * Main plugin bootstrap.
 *
 * @package MultiAddresses
 */

namespace MultiAddresses;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Plugin singleton.
 */
final class Plugin {

	/**
	 * Instance.
	 *
	 * @var Plugin|null
	 */
	private static $instance = null;

	/**
	 * Get instance.
	 *
	 * @return Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Constructor.
	 */
	private function __construct() {
		add_action( 'plugins_loaded', array( $this, 'boot' ) );
		add_action( 'before_woocommerce_init', array( $this, 'declare_hpos' ) );

		if ( class_exists( 'Dndv_Plugin_Updater', false ) ) {
			\Dndv_Plugin_Updater::register( MAD_FILE, 'multi-addresses', MAD_VERSION );
		}
	}

	/**
	 * Declare HPOS compatibility.
	 */
	public function declare_hpos() {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', MAD_FILE, true );
		}
	}

	/**
	 * Boot after plugins load.
	 */
	public function boot() {
		load_plugin_textdomain( 'multi-addresses', false, dirname( MAD_BASENAME ) . '/languages' );

		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action( 'admin_notices', array( $this, 'missing_wc_notice' ) );
			return;
		}

		Fields::instance();
		Addresses::instance();
		Assets::instance();
		Checkout::instance();
		Account::instance();

		if ( is_admin() ) {
			Admin::instance();
		}
	}

	/**
	 * Admin notice when WooCommerce is missing.
	 */
	public function missing_wc_notice() {
		echo '<div class="notice notice-error"><p>';
		echo esc_html__( 'پلاگین Multi Addresses به ووکامرس نیاز دارد.', 'multi-addresses' );
		echo '</p></div>';
	}

	/**
	 * Activation defaults.
	 */
	public static function activate() {
		if ( null === get_option( MAD_OPTION_FIELDS, null ) ) {
			add_option( MAD_OPTION_FIELDS, Fields::defaults() );
		}

		if ( null === get_option( MAD_OPTION_SETTINGS, null ) ) {
			add_option( MAD_OPTION_SETTINGS, Settings::defaults() );
		}
	}
}

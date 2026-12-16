<?php
/**
 * Plugin Name:       جدول قیمت ایوان
 * Plugin URI:        https://dndv.ir
 * Description:       جدول قیمت شیرآلات با ورود از QR، پاپ‌آپ صفحه محصول، شورت‌کد و تنظیمات درصد قیمت اعتباری و اقساطی.
 * Version:           1.0.6
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * WC requires at least: 5.0
 * Author:            dndv.ir
 * Author URI:        https://dndv.ir
 * Text Domain:       eyvan-price-table
 * License:           GPL-2.0-or-later
 *
 * @package EyvanPriceTable
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'EPT_VERSION', '1.0.6' );
define( 'EPT_FILE', __FILE__ );
define( 'EPT_PATH', plugin_dir_path( __FILE__ ) );
define( 'EPT_URL', plugin_dir_url( __FILE__ ) );
define( 'EPT_OPTION', 'ept_settings' );
define( 'EPT_META_ITEMS', '_ept_table_items' );

require_once EPT_PATH . 'includes/class-settings.php';
require_once EPT_PATH . 'includes/class-prices.php';
require_once EPT_PATH . 'includes/class-admin.php';
require_once EPT_PATH . 'includes/class-frontend.php';

/**
 * Boot the plugin after WooCommerce is available.
 */
function ept_boot() {
	if ( ! class_exists( 'WooCommerce' ) ) {
		add_action(
			'admin_notices',
			static function () {
				echo '<div class="notice notice-error"><p>برای جدول قیمت ایوان باید ووکامرس فعال باشد.</p></div>';
			}
		);
		return;
	}

	EPT_Settings::init();
	EPT_Admin::init();
	EPT_Frontend::init();
}
add_action( 'plugins_loaded', 'ept_boot' );

/**
 * Default settings written on activation.
 */
function ept_activate() {
	if ( false === get_option( EPT_OPTION, false ) ) {
		add_option( EPT_OPTION, EPT_Settings::defaults() );
	}
}
register_activation_hook( __FILE__, 'ept_activate' );

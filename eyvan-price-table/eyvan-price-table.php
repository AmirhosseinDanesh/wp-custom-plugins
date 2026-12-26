<?php
/**
 * Plugin Name:       جدول قیمت ایوان
 * Plugin URI:        https://dndv.ir
 * Description:       جدول قیمت شیرآلات با ورود از QR، صفحهٔ مستقل /pt/{slug}/، پاپ‌آپ صفحه محصول، شورت‌کد، نمایش قیمت‌های نقدی، سایت، اعتباری و اقساطی در سایت و پل ارتباطی REST با برنامهٔ همگام‌ساز اکسل.
 * Version:           2.3.0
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

define( 'EPT_VERSION', '2.3.0' );
define( 'EPT_API_VERSION', 2 );
define( 'EPT_FILE', __FILE__ );
define( 'EPT_PATH', plugin_dir_path( __FILE__ ) );
define( 'EPT_URL', plugin_dir_url( __FILE__ ) );
define( 'EPT_OPTION', 'ept_settings' );
define( 'EPT_META_ITEMS', '_ept_table_items' );

/*
 * Price-table values are stored independently from the WooCommerce site price.
 * Only site_regular/site_sale use WooCommerce native price fields.
 */
define( 'EPT_META_CASH_REGULAR', '_ept_cash_regular' );
define( 'EPT_META_CASH_SALE', '_ept_cash_sale' );
define( 'EPT_META_CREDIT_REGULAR', '_ept_credit_regular' );
define( 'EPT_META_CREDIT_SALE', '_ept_credit_sale' );
define( 'EPT_META_INSTALLMENT_REGULAR', '_ept_installment_regular' );
define( 'EPT_META_INSTALLMENT_SALE', '_ept_installment_sale' );
define( 'EPT_META_UPDATED_AT', '_ept_prices_updated_at' );
define( 'EPT_META_SOURCE', '_ept_prices_source' );
define( 'EPT_META_CREDIT_FROM', '_ept_credit_from' );
define( 'EPT_META_INSTALLMENT_FROM', '_ept_installment_from' );

require_once EPT_PATH . 'includes/class-settings.php';
require_once EPT_PATH . 'includes/class-prices.php';
require_once EPT_PATH . 'includes/functions.php';
require_once EPT_PATH . 'includes/class-prices-api.php';
require_once EPT_PATH . 'includes/class-bulk-edit-api.php';
require_once EPT_PATH . 'includes/class-bulk-edit.php';
require_once EPT_PATH . 'includes/class-admin.php';
require_once EPT_PATH . 'includes/class-frontend.php';
require_once EPT_PATH . 'includes/class-landing.php';
require_once EPT_PATH . 'includes/class-display.php';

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

	EPT_Settings::maybe_upgrade();
	EPT_Prices_API::init();
	EPT_Bulk_Edit_API::init();
	EPT_Bulk_Edit::init();
	EPT_Settings::init();
	EPT_Admin::init();
	EPT_Frontend::init();
	EPT_Landing::init();
	EPT_Display::init();

	add_action( 'init', array( 'EPT_Prices', 'register_meta' ), 20 );
}
add_action( 'plugins_loaded', 'ept_boot' );

/**
 * Default settings written on activation.
 */
function ept_activate() {
	if ( false === get_option( EPT_OPTION, false ) ) {
		add_option( EPT_OPTION, EPT_Settings::defaults() );
	}
	EPT_Settings::maybe_upgrade();
	EPT_Landing::add_rewrite_rules();
	flush_rewrite_rules( false );
	update_option( EPT_Landing::OPTION, EPT_VERSION );
}
register_activation_hook( __FILE__, 'ept_activate' );

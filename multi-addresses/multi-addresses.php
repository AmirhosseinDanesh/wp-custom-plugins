<?php
/**
 * Plugin Name:       Multi Addresses
 * Plugin URI:        https://dndv.ir
 * Description:       Multiple checkout addresses for WooCommerce with field management, unified billing/shipping, and My Account CRUD.
 * Version:           1.3.0
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * WC requires at least: 5.0
 * WC tested up to:   9.0
 * Author:            dndv.ir
 * Author URI:        https://dndv.ir
 * Text Domain:       multi-addresses
 * Domain Path:       /languages
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 *
 * @package MultiAddresses
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Unique prefix (MAD_) avoids collisions with short MA_* constants used by other plugins.
if ( ! defined( 'MAD_VERSION' ) ) {
	define( 'MAD_VERSION', '1.3.0' );
}
if ( ! defined( 'MAD_FILE' ) ) {
	define( 'MAD_FILE', __FILE__ );
}
if ( ! defined( 'MAD_PATH' ) ) {
	define( 'MAD_PATH', plugin_dir_path( __FILE__ ) );
}
if ( ! defined( 'MAD_URL' ) ) {
	define( 'MAD_URL', plugin_dir_url( __FILE__ ) );
}
if ( ! defined( 'MAD_BASENAME' ) ) {
	define( 'MAD_BASENAME', plugin_basename( __FILE__ ) );
}
if ( ! defined( 'MAD_OPTION_FIELDS' ) ) {
	define( 'MAD_OPTION_FIELDS', 'ma_checkout_fields' );
}
if ( ! defined( 'MAD_OPTION_SETTINGS' ) ) {
	define( 'MAD_OPTION_SETTINGS', 'ma_settings' );
}
if ( ! defined( 'MAD_USER_META' ) ) {
	define( 'MAD_USER_META', '_ma_addresses' );
}
if ( ! defined( 'MAD_DEFAULT_META' ) ) {
	define( 'MAD_DEFAULT_META', '_ma_default_address_id' );
}

$mad_includes = array(
	'includes/class-dndv-updater.php',
	'includes/class-settings.php',
	'includes/class-fields.php',
	'includes/class-addresses.php',
	'includes/class-checkout.php',
	'includes/class-account.php',
	'includes/class-admin.php',
	'includes/class-assets.php',
	'includes/class-plugin.php',
);

foreach ( $mad_includes as $mad_file ) {
	$mad_path = MAD_PATH . $mad_file;
	if ( ! file_exists( $mad_path ) ) {
		add_action(
			'admin_notices',
			static function () use ( $mad_file ) {
				echo '<div class="notice notice-error"><p>';
				echo esc_html(
					sprintf(
						/* translators: %s: relative file path */
						__( 'پلاگین Multi Addresses ناقص نصب شده است. فایل پیدا نشد: %s', 'multi-addresses' ),
						$mad_file
					)
				);
				echo '</p></div>';
			}
		);
		return;
	}
	require_once $mad_path;
}

register_activation_hook( __FILE__, array( 'MultiAddresses\\Plugin', 'activate' ) );

MultiAddresses\Plugin::instance();

<?php
/**
 * Admin field settings page.
 *
 * @package MultiAddresses
 */

namespace MultiAddresses;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WooCommerce submenu for field management.
 */
final class Admin {

	/**
	 * Instance.
	 *
	 * @var Admin|null
	 */
	private static $instance = null;

	/**
	 * Get instance.
	 *
	 * @return Admin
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
		add_action( 'admin_menu', array( $this, 'menu' ), 60 );
		add_action( 'admin_init', array( $this, 'handle_save' ) );
		add_action( 'admin_notices', array( $this, 'conflict_notice' ) );
	}

	/**
	 * Warn if another checkout field editor is still active / leftover options exist.
	 */
	public function conflict_notice() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || ( 'woocommerce_page_ma-fields' !== $screen->id && 'plugins' !== $screen->id ) ) {
			return;
		}

		$active = array();
		$plugins = array(
			'woocommerce-checkout-field-editor/checkout-form-editor.php' => 'Checkout Field Editor',
			'woocommerce-checkout-field-editor-pro/woocommerce-checkout-field-editor-pro.php' => 'Checkout Field Editor Pro',
			'woo-checkout-field-editor-pro/checkout-form-designer.php' => 'Checkout Field Editor Pro (ThemeHigh)',
			'th-checkout-field-editor-pro/checkout-form-designer.php' => 'Checkout Field Editor Pro',
			'flexible-checkout-fields/flexible-checkout-fields.php' => 'Flexible Checkout Fields',
		);

		if ( ! function_exists( 'is_plugin_active' ) ) {
			include_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		foreach ( $plugins as $file => $label ) {
			if ( function_exists( 'is_plugin_active' ) && is_plugin_active( $file ) ) {
				$active[] = $label;
			}
		}

		// Also detect by class existence.
		if ( class_exists( 'THWCFE_Public', false ) || class_exists( 'THWCFD_Public', false ) || class_exists( 'WC_Checkout_Field_Editor', false ) ) {
			$active[] = 'Checkout Field Editor (detected)';
		}

		$active = array_unique( $active );

		$leftover = array();
		foreach ( array( 'wc_fields_billing', 'wc_fields_shipping', 'thwcfd_billing', 'thwcfe_billing', 'thwcfe_sections', 'thwcfe_options' ) as $opt ) {
			if ( false !== get_option( $opt, false ) ) {
				$leftover[] = $opt;
			}
		}

		if ( empty( $active ) && empty( $leftover ) ) {
			return;
		}

		echo '<div class="notice notice-warning"><p>';
		echo esc_html__( 'Multi Addresses: تداخل احتمالی با ویرایشگر فیلد چک‌اوت.', 'multi-addresses' );
		echo '</p><ul style="list-style:disc;margin-right:1.5em;">';
		if ( ! empty( $active ) ) {
			echo '<li>' . esc_html__( 'پلاگین فعال:', 'multi-addresses' ) . ' ' . esc_html( implode( '، ', $active ) ) . ' — ' . esc_html__( 'غیرفعال/حذفش کنید.', 'multi-addresses' ) . '</li>';
		}
		if ( ! empty( $leftover ) ) {
			echo '<li>' . esc_html__( 'داده باقی‌مانده در دیتابیس:', 'multi-addresses' ) . ' <code>' . esc_html( implode( ', ', $leftover ) ) . '</code></li>';
		}
		echo '</ul>';
		if ( ! empty( $leftover ) && 'woocommerce_page_ma-fields' === $screen->id ) {
			echo '<p><a class="button" href="' . esc_url( wp_nonce_url( admin_url( 'admin.php?page=ma-fields&ma_cleanup_field_editors=1' ), 'ma_cleanup_field_editors' ) ) . '">';
			echo esc_html__( 'پاک‌سازی داده‌های ویرایشگر قدیمی', 'multi-addresses' );
			echo '</a></p>';
		}
		echo '</div>';
	}

	/**
	 * Register submenu under WooCommerce.
	 */
	public function menu() {
		add_submenu_page(
			'woocommerce',
			__( 'فیلدهای آدرس', 'multi-addresses' ),
			__( 'فیلدهای آدرس', 'multi-addresses' ),
			'manage_woocommerce',
			'ma-fields',
			array( $this, 'render_page' )
		);
	}

	/**
	 * Persist field + general settings.
	 */
	public function handle_save() {
		if ( isset( $_GET['ma_cleanup_field_editors'] ) && current_user_can( 'manage_woocommerce' ) ) {
			check_admin_referer( 'ma_cleanup_field_editors' );
			foreach ( array( 'wc_fields_billing', 'wc_fields_shipping', 'wc_fields_additional', 'thwcfd_billing', 'thwcfd_shipping', 'thwcfd_additional', 'thwcfe_billing', 'thwcfe_shipping', 'thwcfe_additional', 'thwcfe_sections', 'thwcfe_options', 'thwcfe_advanced_settings' ) as $opt ) {
				delete_option( $opt );
			}
			add_settings_error( 'ma_fields', 'ma_cleanup', __( 'داده‌های ویرایشگر فیلد قدیمی پاک شد. کش سایت را هم خالی کنید.', 'multi-addresses' ), 'updated' );
		}

		if ( ! isset( $_POST['ma_fields_nonce'] ) ) {
			return;
		}

		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['ma_fields_nonce'] ) ), 'ma_save_fields' ) ) {
			return;
		}

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		if ( isset( $_POST['ma_reset_fields'] ) ) {
			update_option( MAD_OPTION_FIELDS, Fields::defaults(), false );
			update_option( MAD_OPTION_SETTINGS, Settings::defaults(), false );
			add_settings_error( 'ma_fields', 'ma_reset', __( 'تنظیمات به حالت پیش‌فرض برگشتند.', 'multi-addresses' ), 'updated' );
			return;
		}

		if ( isset( $_POST['ma_settings'] ) && is_array( $_POST['ma_settings'] ) ) {
			Settings::save( wp_unslash( $_POST['ma_settings'] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		}

		$raw = isset( $_POST['ma_fields'] ) && is_array( $_POST['ma_fields'] ) ? wp_unslash( $_POST['ma_fields'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

		Fields::instance()->save( $raw );
		add_settings_error( 'ma_fields', 'ma_saved', __( 'تنظیمات ذخیره شد.', 'multi-addresses' ), 'updated' );
	}

	/**
	 * Settings page markup.
	 */
	public function render_page() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		$fields   = Fields::instance()->get();
		$locked   = Fields::LOCKED_REQUIRED;
		$settings = Settings::get();

		include MAD_PATH . 'templates/admin-fields.php';
	}
}

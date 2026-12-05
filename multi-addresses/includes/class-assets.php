<?php
/**
 * Frontend / admin assets (loaded only where needed).
 *
 * @package MultiAddresses
 */

namespace MultiAddresses;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Assets loader.
 */
final class Assets {

	/**
	 * Instance.
	 *
	 * @var Assets|null
	 */
	private static $instance = null;

	/**
	 * Get instance.
	 *
	 * @return Assets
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
		add_action( 'wp_enqueue_scripts', array( $this, 'frontend' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'admin' ) );
	}

	/**
	 * Checkout + account assets only.
	 */
	public function frontend() {
		$is_checkout = function_exists( 'is_checkout' ) && is_checkout() && ! is_wc_endpoint_url( 'order-received' );
		$is_account  = function_exists( 'is_account_page' ) && is_account_page();

		if ( ! $is_checkout && ! $is_account ) {
			return;
		}

		// Layout CSS on checkout for everyone (guests need two-column fields too).
		if ( $is_checkout || ( $is_account && is_user_logged_in() ) ) {
			wp_enqueue_style(
				'ma-frontend',
				MAD_URL . 'assets/css/frontend.css',
				array(),
				MAD_VERSION
			);

			$accent = Settings::accent();
			wp_add_inline_style(
				'ma-frontend',
				':root{--ma-accent:' . esc_attr( $accent ) . ';}' .
				'.ma-addresses,.ma-modal,.ma-modal__dialog{--ma-accent:' . esc_attr( $accent ) . ';}'
			);
		}

		// Address cards JS only for logged-in users.
		if ( ! is_user_logged_in() ) {
			return;
		}

		$deps = array();
		if ( wp_script_is( 'jquery', 'registered' ) ) {
			$deps[] = 'jquery';
		}

		wp_enqueue_script(
			'ma-frontend',
			MAD_URL . 'assets/js/frontend.js',
			$deps,
			MAD_VERSION,
			true
		);

		$addresses = Addresses::instance();
		$list      = $addresses->get_all();
		$payload   = array();

		foreach ( $list as $row ) {
			$payload[] = array_merge(
				$row,
				array( 'display' => $addresses->display_parts( $row ) )
			);
		}

		$fields  = Fields::instance();
		$country = $fields->base_country();
		$states  = array();

		if ( function_exists( 'WC' ) && WC()->countries ) {
			$all = WC()->countries->get_states();
			if ( is_array( $all ) ) {
				$states = $all;
			}
		}

		wp_localize_script(
			'ma-frontend',
			'maData',
			array(
				'ajaxUrl'        => admin_url( 'admin-ajax.php' ),
				'nonce'          => wp_create_nonce( 'ma_addresses' ),
				'addresses'      => $payload,
				'defaultId'      => $addresses->get_default_id(),
				'fields'         => $fields->enabled(),
				'defaultCountry' => $country,
				'states'         => $states,
				'accent'         => $accent,
				'isCheckout'     => function_exists( 'is_checkout' ) && is_checkout(),
				'i18n'           => array(
					'confirmDelete' => __( 'این آدرس حذف شود؟', 'multi-addresses' ),
					'save'          => __( 'ذخیره آدرس', 'multi-addresses' ),
					'saving'        => __( 'در حال ذخیره...', 'multi-addresses' ),
					'cancel'        => __( 'انصراف', 'multi-addresses' ),
					'addTitle'      => __( 'افزودن آدرس جدید', 'multi-addresses' ),
					'editTitle'     => __( 'ویرایش آدرس', 'multi-addresses' ),
					'error'         => __( 'خطایی رخ داد. دوباره تلاش کنید.', 'multi-addresses' ),
					'sendHere'      => __( 'به این آدرس بفرستید', 'multi-addresses' ),
					'sendingHere'   => __( 'به این آدرس ارسال خواهد شد', 'multi-addresses' ),
					'selectState'   => __( 'انتخاب استان', 'multi-addresses' ),
				),
			)
		);
	}

	/**
	 * Admin field editor assets.
	 *
	 * @param string $hook Current screen.
	 */
	public function admin( $hook ) {
		if ( 'woocommerce_page_ma-fields' !== $hook ) {
			return;
		}

		wp_enqueue_style(
			'ma-admin',
			MAD_URL . 'assets/css/admin.css',
			array(),
			MAD_VERSION
		);

		wp_enqueue_script( 'jquery-ui-sortable' );
		wp_enqueue_script(
			'ma-admin',
			MAD_URL . 'assets/js/admin.js',
			array( 'jquery', 'jquery-ui-sortable' ),
			MAD_VERSION,
			true
		);

		// Sync color picker with text field (single quotes so $ is not PHP interpolation).
		wp_add_inline_script(
			'ma-admin',
			'jQuery(function($){var $c=$("#ma_accent_color"),$t=$("#ma_accent_color_text");$c.on("input change",function(){$t.val(this.value);});$t.on("input change",function(){if(/^#([A-Fa-f0-9]{6})$/.test(this.value)){$c.val(this.value);}});});'
		);
	}
}

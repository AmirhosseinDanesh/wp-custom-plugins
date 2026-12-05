<?php
/**
 * My Account addresses management.
 *
 * @package MultiAddresses
 */

namespace MultiAddresses;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Account page integration.
 */
final class Account {

	/**
	 * Instance.
	 *
	 * @var Account|null
	 */
	private static $instance = null;

	/**
	 * Get instance.
	 *
	 * @return Account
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
		add_action( 'woocommerce_account_edit-address_endpoint', array( $this, 'render' ), 5 );
		add_action( 'template_redirect', array( $this, 'maybe_hijack_address_endpoint' ) );
	}

	/**
	 * On the main addresses screen, replace default WC content.
	 */
	public function maybe_hijack_address_endpoint() {
		if ( ! function_exists( 'is_wc_endpoint_url' ) || ! is_wc_endpoint_url( 'edit-address' ) ) {
			return;
		}

		global $wp;
		$type = isset( $wp->query_vars['edit-address'] ) ? $wp->query_vars['edit-address'] : '';

		// Only replace the list view (empty type), keep edit-billing/edit-shipping for fallback.
		if ( '' !== $type && 'billing' !== $type && 'shipping' !== $type ) {
			return;
		}

		if ( 'billing' === $type || 'shipping' === $type ) {
			// Redirect single billing/shipping editors into our unified manager.
			wp_safe_redirect( wc_get_endpoint_url( 'edit-address', '', wc_get_page_permalink( 'myaccount' ) ) );
			exit;
		}
	}

	/**
	 * Render multi-address manager.
	 *
	 * @param string $type Address type from WC.
	 */
	public function render( $type = '' ) {
		if ( '' !== $type && 'billing' !== $type && 'shipping' !== $type ) {
			return;
		}

		// Prevent default WooCommerce addresses template output after ours.
		remove_action( 'woocommerce_account_edit-address_endpoint', 'woocommerce_account_edit_address', 10 );

		$repo       = Addresses::instance();
		$addresses  = $repo->get_all();
		$default_id = $repo->get_default_id();
		$fields     = Fields::instance()->enabled();

		include MAD_PATH . 'templates/account-addresses.php';
	}
}

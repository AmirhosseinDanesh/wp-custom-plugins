<?php
/**
 * Checkout address cards + unified shipping.
 *
 * @package MultiAddresses
 */

namespace MultiAddresses;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Checkout integration.
 */
final class Checkout {

	/**
	 * Instance.
	 *
	 * @var Checkout|null
	 */
	private static $instance = null;

	/**
	 * Get instance.
	 *
	 * @return Checkout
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
		add_action( 'woocommerce_before_checkout_billing_form', array( $this, 'render_cards' ), 5 );
		add_filter( 'woocommerce_ship_to_different_address_checked', array( $this, 'uncheck_ship_different' ), 99 );
		add_filter( 'woocommerce_cart_needs_shipping_address', array( $this, 'hide_shipping_address' ), 99 );
		add_action( 'woocommerce_checkout_process', array( $this, 'force_same_shipping' ) );
		add_action( 'woocommerce_checkout_update_order_meta', array( $this, 'unify_order_shipping' ), 20 );
		add_action( 'woocommerce_checkout_order_processed', array( $this, 'maybe_save_from_checkout' ), 20, 3 );
	}

	/**
	 * Only force-unify on checkout screens / process.
	 *
	 * @return bool
	 */
	private function is_checkout_context() {
		if ( is_admin() && ! wp_doing_ajax() ) {
			return false;
		}

		if ( function_exists( 'is_checkout' ) && is_checkout() ) {
			return true;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( wp_doing_ajax() && isset( $_REQUEST['wc-ajax'] ) ) {
			return true;
		}

		return false;
	}

	/**
	 * Uncheck "ship to different address" on checkout only.
	 *
	 * @param bool $checked Checked state.
	 * @return bool
	 */
	public function uncheck_ship_different( $checked ) {
		return $this->is_checkout_context() ? false : $checked;
	}

	/**
	 * Hide separate shipping form on checkout only.
	 *
	 * @param bool $needs Whether shipping address is needed.
	 * @return bool
	 */
	public function hide_shipping_address( $needs ) {
		return $this->is_checkout_context() ? false : $needs;
	}

	/**
	 * Copy billing into shipping on the order.
	 *
	 * @param int $order_id Order ID.
	 */
	public function unify_order_shipping( $order_id ) {
		Addresses::instance()->unify_order_shipping( $order_id );
	}

	/**
	 * Ensure POST shipping mirrors billing during checkout.
	 */
	public function force_same_shipping() {
		if ( empty( $_POST ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			return;
		}

		$map = array(
			'shipping_first_name' => 'billing_first_name',
			'shipping_last_name'  => 'billing_last_name',
			'shipping_company'    => 'billing_company',
			'shipping_address_1'  => 'billing_address_1',
			'shipping_address_2'  => 'billing_address_2',
			'shipping_city'       => 'billing_city',
			'shipping_state'      => 'billing_state',
			'shipping_postcode'   => 'billing_postcode',
			'shipping_country'    => 'billing_country',
		);

		foreach ( $map as $ship => $bill ) {
			if ( isset( $_POST[ $bill ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
				$_POST[ $ship ] = wp_unslash( $_POST[ $bill ] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.NonceVerification.Missing
			}
		}

		$_POST['ship_to_different_address'] = 0;
	}

	/**
	 * Render selectable address cards above billing fields.
	 *
	 * @param mixed $checkout Checkout object.
	 */
	public function render_cards( $checkout = null ) {
		if ( ! is_user_logged_in() ) {
			return;
		}

		$repo       = Addresses::instance();
		$addresses  = $repo->get_all();
		$default_id = $repo->get_default_id();

		include MAD_PATH . 'templates/address-cards.php';
	}

	/**
	 * Remember which saved address was selected (default only).
	 * Order always uses checkout form POST — never overwrite address book from form edits.
	 * Address create/update only happens via the modal AJAX save.
	 *
	 * @param int       $order_id Order ID.
	 * @param array     $data     Posted data.
	 * @param \WC_Order $order    Order.
	 */
	public function maybe_save_from_checkout( $order_id, $data, $order ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter
		if ( ! is_user_logged_in() || empty( $_POST['ma_selected_address'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			return;
		}

		$id = sanitize_text_field( wp_unslash( $_POST['ma_selected_address'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing

		if ( 'new' === $id || ! $id ) {
			return;
		}

		if ( ! Addresses::instance()->get( $id ) ) {
			return;
		}

		Addresses::instance()->set_default( $id );
	}
}

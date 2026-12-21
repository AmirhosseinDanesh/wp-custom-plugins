<?php
/**
 * Public helper functions for themes, JetEngine and custom code.
 *
 * @package EyvanPriceTable
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'ept_get_prices' ) ) {
	/**
	 * All three price types for a product/variation.
	 *
	 * Returns an array with keys cash, credit, installment. Each item has:
	 * regular, sale, effective, on_sale, from, text, regular_text, sale_text.
	 * For a variable parent product, cash/credit/installment are "from"
	 * summaries (lowest effective price across published variations).
	 *
	 * @param int $product_id Product or variation ID. Defaults to current post.
	 * @return array
	 */
	function ept_get_prices( $product_id = 0 ) {
		$product_id = absint( $product_id );
		if ( ! $product_id ) {
			$product_id = (int) get_the_ID();
		}
		if ( ! $product_id || ! function_exists( 'wc_get_product' ) ) {
			return array();
		}
		$product = wc_get_product( $product_id );
		if ( ! $product || ! $product->exists() ) {
			return array();
		}
		return EPT_Prices::public_prices( $product );
	}
}

if ( ! function_exists( 'ept_price_html' ) ) {
	/**
	 * Safe HTML for one price type.
	 *
	 * @param int    $product_id Product or variation ID.
	 * @param string $type       cash|credit|installment.
	 * @param bool   $currency   Append currency symbol.
	 * @return string
	 */
	function ept_price_html( $product_id, $type = 'credit', $currency = true ) {
		$prices = ept_get_prices( $product_id );
		if ( empty( $prices ) ) {
			return '';
		}
		$pair = ! empty( $prices[ $type ] ) ? $prices[ $type ] : EPT_Prices::decorate( EPT_Prices::empty_pair() );
		return EPT_Prices::price_html( $pair, $currency );
	}
}

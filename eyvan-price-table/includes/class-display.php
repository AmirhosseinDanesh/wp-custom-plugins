<?php
/**
 * Frontend display of cash, credit and installment prices next to the main price.
 *
 * @package EyvanPriceTable
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class EPT_Display {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_filter( 'woocommerce_get_price_html', array( __CLASS__, 'append_price_extra' ), 20, 2 );
		add_filter( 'woocommerce_available_variation', array( __CLASS__, 'variation_data' ), 10, 3 );
	}

	/**
	 * Append cash/credit/installment rows under the main product price.
	 *
	 * @param string     $html    Price HTML.
	 * @param WC_Product $product Product.
	 * @return string
	 */
	public static function append_price_extra( $html, $product ) {
		if ( ! $product instanceof WC_Product ) {
			return $html;
		}
		if ( is_admin() || wp_doing_cron() || is_feed() ) {
			return $html;
		}
		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			return $html;
		}
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			return $html;
		}
		// Inside WooCommerce email templates (between the email header and footer).
		if ( did_action( 'woocommerce_email_header' ) > did_action( 'woocommerce_email_footer' ) ) {
			return $html;
		}
		if ( 'variation' === $product->get_type() ) {
			return $html;
		}
		if ( self::is_excluded_page() ) {
			return $html;
		}
		if ( ! apply_filters( 'ept_show_price_extra', true, $product ) ) {
			return $html;
		}

		$prices = EPT_Prices::public_prices( $product );
		$extra  = self::render_extra( $prices, $product->get_id() );
		if ( '' === $extra ) {
			return $html;
		}
		return $html . $extra;
	}

	/**
	 * Cash/credit/installment rows (inner HTML) for public prices.
	 * The site price is already the main WooCommerce price above these rows.
	 *
	 * @param array $prices Result of EPT_Prices::public_prices().
	 * @return string
	 */
	public static function rows_html( $prices ) {
		$labels = array(
			'cash'        => 'نقدی',
			'credit'      => 'اعتباری',
			'installment' => 'اقساطی',
		);
		$rows = '';
		foreach ( $labels as $type => $label ) {
			$pair  = ! empty( $prices[ $type ] ) ? $prices[ $type ] : EPT_Prices::decorate( EPT_Prices::empty_pair() );
			$empty = ( null === $pair['effective'] );
			$rows .= '<span class="ept-price-extra-row ept-price-extra-' . esc_attr( $type ) . ( $empty ? ' is-empty' : '' ) . '">'
				. '<span class="ept-price-extra-label">' . esc_html( $label ) . ':</span> '
				. '<span class="ept-price-extra-value">' . EPT_Prices::price_html( $pair, true ) . '</span>'
				. '</span>';
		}
		return $rows;
	}

	/**
	 * Wrapped extra price block.
	 *
	 * @param array $prices       Result of EPT_Prices::public_prices().
	 * @param int   $product_id   Parent/product ID.
	 * @param int   $variation_id Variation ID when relevant.
	 * @return string
	 */
	public static function render_extra( $prices, $product_id, $variation_id = 0 ) {
		$rows = self::rows_html( $prices );
		if ( '' === $rows ) {
			return '';
		}
		return '<span class="ept-price-extra" data-ept-product="' . esc_attr( $product_id ) . '" data-ept-variation="' . esc_attr( $variation_id ) . '">'
			. $rows
			. '</span>';
	}

	/**
	 * Add variation price data for live updates on variable product pages.
	 *
	 * @param array                $data      Variation data.
	 * @param WC_Product           $product   Parent product.
	 * @param WC_Product_Variation $variation Variation.
	 * @return array
	 */
	public static function variation_data( $data, $product, $variation ) {
		if ( is_admin() && ! wp_doing_ajax() ) {
			return $data;
		}
		if ( ! $product instanceof WC_Product || ! $variation instanceof WC_Product ) {
			return $data;
		}
		$prices                     = EPT_Prices::public_prices( $variation );
		$data['ept_product_id']     = $product->get_id();
		$data['ept_variation_id']   = $variation->get_id();
		$data['ept_extra_rows']     = self::rows_html( $prices );
		return $data;
	}

	/**
	 * Pages where the display-only prices must not be appended.
	 *
	 * @return bool
	 */
	private static function is_excluded_page() {
		if ( ! function_exists( 'is_cart' ) ) {
			return false;
		}
		if ( is_cart() || is_checkout() || is_account_page() ) {
			return true;
		}
		if ( function_exists( 'is_wc_endpoint_url' ) && is_wc_endpoint_url() ) {
			return true;
		}
		return false;
	}
}

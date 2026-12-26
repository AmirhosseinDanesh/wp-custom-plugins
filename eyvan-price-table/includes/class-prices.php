<?php
/**
 * Price resolution, storage helpers and display formatting.
 *
 * Prices are never calculated. The site price comes from the WooCommerce
 * native regular price field; cash, credit and installment are single values
 * stored independently in plugin meta by the sync app or edited manually in
 * the product screen. Each price type is a single value.
 *
 * @package EyvanPriceTable
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class EPT_Prices {

	/**
	 * Register price meta so they are available to REST and JetEngine.
	 */
	public static function register_meta() {
		$keys = array(
			EPT_META_CASH,
			EPT_META_CREDIT,
			EPT_META_INSTALLMENT,
			EPT_META_CREDIT_FROM,
			EPT_META_INSTALLMENT_FROM,
		);
		$args = array(
			'type'              => 'string',
			'single'            => true,
			'show_in_rest'      => true,
			'sanitize_callback' => array( __CLASS__, 'sanitize_meta_value' ),
			'auth_callback'     => static function () {
				return current_user_can( 'edit_products' );
			},
		);
		foreach ( array( 'product', 'product_variation' ) as $post_type ) {
			foreach ( $keys as $key ) {
				register_post_meta( $post_type, $key, $args );
			}
		}
	}

	/**
	 * Sanitize a stored price meta value.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public static function sanitize_meta_value( $value ) {
		$parsed = self::parse_input_number( $value );
		if ( null !== $parsed['error'] || null === $parsed['value'] || $parsed['value'] <= 0 ) {
			return '';
		}
		return self::normalize_decimal( $parsed['value'] );
	}

	/* ---------------------------------------------------------------------
	 * Price formatting / display data
	 * ------------------------------------------------------------------ */

	/**
	 * Empty single price shape.
	 *
	 * @param bool $from From prefix.
	 * @return array{value: null, text: string, from: bool}
	 */
	public static function empty_price( $from = false ) {
		return array(
			'value' => null,
			'text'  => '—',
			'from'  => (bool) $from,
		);
	}

	/**
	 * Build a decorated single-price shape.
	 *
	 * @param mixed $value Price value.
	 * @param bool  $from  Prefix with "از".
	 * @return array{value: float|null, text: string, from: bool}
	 */
	public static function decorate_price( $value, $from = false ) {
		$value = self::to_float( $value );
		if ( null !== $value && $value <= 0 ) {
			$value = null;
		}
		$from = (bool) $from;
		return array(
			'value' => $value,
			'text'  => ( null === $value ) ? '—' : self::format_price( $value, $from ),
			'from'  => $from,
		);
	}

	/**
	 * Stored cash, credit and installment single prices for one product or variation.
	 *
	 * @param int $post_id Product or variation ID.
	 * @return array
	 */
	public static function stored_prices( $post_id ) {
		$out = array();
		foreach ( array( 'cash', 'credit', 'installment' ) as $type ) {
			$key          = self::meta_key_for_type( $type );
			$out[ $type ] = self::decorate_price( get_post_meta( $post_id, $key, true ) );
		}
		return $out;
	}

	/**
	 * Site price value from the WooCommerce native regular price (fallback to price).
	 *
	 * @param WC_Product $product Product or variation.
	 * @return float|null
	 */
	public static function site_value( $product ) {
		if ( ! $product instanceof WC_Product ) {
			return null;
		}
		$value = self::to_float( $product->get_regular_price( 'edit' ) );
		if ( null === $value || $value <= 0 ) {
			$value = self::to_float( $product->get_price( 'edit' ) );
		}
		if ( null === $value || $value <= 0 ) {
			return null;
		}
		return $value;
	}

	/**
	 * Published variations of a variable product.
	 *
	 * @param WC_Product $product Parent product.
	 * @return WC_Product[]
	 */
	private static function published_variations( $product ) {
		$out = array();
		if ( ! $product || ! $product->is_type( 'variable' ) ) {
			return $out;
		}
		foreach ( $product->get_children() as $child_id ) {
			$variation = wc_get_product( $child_id );
			if ( $variation && $variation->exists() && 'publish' === $variation->get_status() ) {
				$out[] = $variation;
			}
		}
		return $out;
	}

	/**
	 * Lowest single price across variations for each price type.
	 *
	 * @param WC_Product $product Variable parent.
	 * @return array
	 */
	private static function variable_from_prices( $product ) {
		$min = array(
			'site'        => null,
			'cash'        => null,
			'credit'      => null,
			'installment' => null,
		);

		foreach ( self::published_variations( $product ) as $variation ) {
			$site = self::site_value( $variation );
			if ( null !== $site ) {
				$min['site'] = ( null === $min['site'] ) ? $site : min( $min['site'], $site );
			}
			$stored = self::stored_prices( $variation->get_id() );
			foreach ( array( 'cash', 'credit', 'installment' ) as $type ) {
				$value = $stored[ $type ]['value'];
				if ( null !== $value ) {
					$min[ $type ] = ( null === $min[ $type ] ) ? $value : min( $min[ $type ], $value );
				}
			}
		}

		$out = array();
		foreach ( $min as $type => $value ) {
			$out[ $type ] = self::decorate_price( $value, true );
		}
		return $out;
	}

	/**
	 * Public prices for a product (simple, variation or variable summary).
	 * Returned single prices are decorated with formatted texts.
	 *
	 * @param WC_Product $product Product.
	 * @return array
	 */
	public static function public_prices( $product ) {
		if ( ! $product || ! $product->exists() ) {
			return array(
				'site'        => self::empty_price(),
				'cash'        => self::empty_price(),
				'credit'      => self::empty_price(),
				'installment' => self::empty_price(),
			);
		}

		if ( $product->is_type( 'variable' ) ) {
			return self::variable_from_prices( $product );
		}

		$out = array( 'site' => self::decorate_price( self::site_value( $product ) ) );
		return array_merge( $out, self::stored_prices( $product->get_id() ) );
	}

	/**
	 * Recalculate the summary "from" meta on a variable parent.
	 *
	 * @param int $parent_id Parent product ID.
	 */
	public static function refresh_variable_summary( $parent_id ) {
		$parent_id = absint( $parent_id );
		if ( ! $parent_id ) {
			return;
		}
		$product = wc_get_product( $parent_id );
		if ( ! $product || ! $product->is_type( 'variable' ) ) {
			delete_post_meta( $parent_id, EPT_META_CREDIT_FROM );
			delete_post_meta( $parent_id, EPT_META_INSTALLMENT_FROM );
			return;
		}

		$summary = self::variable_from_prices( $product );
		$map     = array(
			'credit'      => EPT_META_CREDIT_FROM,
			'installment' => EPT_META_INSTALLMENT_FROM,
		);
		foreach ( $map as $type => $key ) {
			$value = $summary[ $type ]['value'];
			if ( null === $value ) {
				delete_post_meta( $parent_id, $key );
			} else {
				update_post_meta( $parent_id, $key, self::normalize_decimal( $value ) );
			}
		}
	}

	/**
	 * Render a single price as safe HTML.
	 *
	 * @param array $price         Decorated single price.
	 * @param bool  $with_currency Append the store currency symbol.
	 * @return string
	 */
	public static function price_html( $price, $with_currency = false ) {
		if ( ! is_array( $price ) || ! isset( $price['value'] ) || null === $price['value'] ) {
			return '<span class="ept-price-empty">—</span>';
		}

		$html = '';
		if ( ! empty( $price['from'] ) ) {
			$html .= '<span class="ept-price-from">از </span>';
		}
		$html .= '<span class="ept-price-current">' . esc_html( self::format_price( $price['value'] ) ) . '</span>';

		if ( $with_currency ) {
			$symbol = self::currency_symbol();
			if ( '' !== $symbol ) {
				$html .= ' <span class="ept-price-currency">' . esc_html( $symbol ) . '</span>';
			}
		}
		return $html;
	}

	/**
	 * WooCommerce currency symbol as plain text.
	 *
	 * @return string
	 */
	public static function currency_symbol() {
		if ( ! function_exists( 'get_woocommerce_currency_symbol' ) ) {
			return '';
		}
		$symbol = get_woocommerce_currency_symbol();
		return html_entity_decode( (string) $symbol, ENT_QUOTES, 'UTF-8' );
	}

	/* ---------------------------------------------------------------------
	 * Number parsing / validation (shared by admin and REST)
	 * ------------------------------------------------------------------ */

	/**
	 * Convert a numeric-ish input to float, or null when empty/invalid.
	 *
	 * @param mixed $value Value.
	 * @return float|null
	 */
	public static function to_float( $value ) {
		if ( null === $value || '' === $value || is_array( $value ) || is_object( $value ) ) {
			return null;
		}
		$value = trim( (string) $value );
		if ( '' === $value || ! is_numeric( $value ) ) {
			return null;
		}
		return (float) $value;
	}

	/**
	 * Parse a price input. Accepts Persian/Arabic digits and separators.
	 *
	 * @param mixed $raw Raw input.
	 * @return array{value: float|null, empty: bool, error: string|null}
	 */
	public static function parse_input_number( $raw ) {
		if ( null === $raw ) {
			return array( 'value' => null, 'empty' => true, 'error' => null );
		}
		if ( is_array( $raw ) || is_object( $raw ) ) {
			return array( 'value' => null, 'empty' => false, 'error' => 'مقدار قیمت معتبر نیست.' );
		}
		if ( is_int( $raw ) || is_float( $raw ) ) {
			$text = (string) $raw;
		} else {
			$text = trim( (string) $raw );
		}
		if ( '' === $text ) {
			return array( 'value' => null, 'empty' => true, 'error' => null );
		}

		$text = strtr(
			$text,
			array(
				'۰' => '0',
				'۱' => '1',
				'۲' => '2',
				'۳' => '3',
				'۴' => '4',
				'۵' => '5',
				'۶' => '6',
				'۷' => '7',
				'۸' => '8',
				'۹' => '9',
				'٠' => '0',
				'١' => '1',
				'٢' => '2',
				'٣' => '3',
				'٤' => '4',
				'٥' => '5',
				'٦' => '6',
				'٧' => '7',
				'٨' => '8',
				'٩' => '9',
				'٫' => '.',
				'٬' => '',
				',' => '',
				'،' => '',
				' ' => '',
				"\xC2\xA0" => '',
			)
		);

		if ( ! preg_match( '/^\d+(?:\.\d+)?$/', $text ) ) {
			return array( 'value' => null, 'empty' => false, 'error' => 'قیمت باید یک عدد مثبت باشد.' );
		}
		$number = (float) $text;
		if ( $number <= 0 ) {
			return array( 'value' => null, 'empty' => false, 'error' => 'قیمت باید بزرگ‌تر از صفر باشد.' );
		}
		return array( 'value' => $number, 'empty' => false, 'error' => null );
	}

	/**
	 * Canonical decimal string rounded to store decimals.
	 *
	 * @param float $number Number.
	 * @return string
	 */
	public static function normalize_decimal( $number ) {
		$decimals = function_exists( 'wc_get_price_decimals' ) ? (int) wc_get_price_decimals() : 0;
		if ( $decimals < 0 ) {
			$decimals = 0;
		}
		$rounded = round( (float) $number, $decimals );
		$string  = number_format( $rounded, $decimals, '.', '' );
		if ( false !== strpos( $string, '.' ) ) {
			$string = rtrim( rtrim( $string, '0' ), '.' );
		}
		return $string;
	}

	/**
	 * Validate a single price input coming from an admin form.
	 *
	 * @param mixed $raw Raw price input.
	 * @return array{value: string, error: string|null}
	 */
	public static function validate_price_input( $raw ) {
		$parsed = self::parse_input_number( $raw );
		if ( null !== $parsed['error'] ) {
			return array( 'value' => '', 'error' => $parsed['error'] );
		}
		if ( null === $parsed['value'] ) {
			return array( 'value' => '', 'error' => null );
		}
		return array( 'value' => self::normalize_decimal( $parsed['value'] ), 'error' => null );
	}

	/**
	 * Single meta key for a stored price type.
	 *
	 * @param string $type "cash", "credit" or "installment".
	 * @return string
	 */
	public static function meta_key_for_type( $type ) {
		if ( 'cash' === $type ) {
			return EPT_META_CASH;
		}
		if ( 'credit' === $type ) {
			return EPT_META_CREDIT;
		}
		if ( 'installment' === $type ) {
			return EPT_META_INSTALLMENT;
		}
		return '';
	}

	/**
	 * Save a validated single price into post meta. Empty string deletes the meta.
	 * Legacy sale meta for the same type is removed when present.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $type    "cash", "credit" or "installment".
	 * @param string $value   Canonical decimal string or empty string.
	 * @return bool Whether anything changed.
	 */
	public static function save_price( $post_id, $type, $value ) {
		$key = self::meta_key_for_type( $type );
		if ( '' === $key ) {
			return false;
		}
		$value   = (string) $value;
		$changed = false;
		$current = (string) get_post_meta( $post_id, $key, true );
		if ( $current !== $value ) {
			if ( '' === $value ) {
				delete_post_meta( $post_id, $key );
			} else {
				update_post_meta( $post_id, $key, $value );
			}
			$changed = true;
		}

		$legacy_sale_keys = array(
			'cash'        => '_ept_cash_sale',
			'credit'      => '_ept_credit_sale',
			'installment' => '_ept_installment_sale',
		);
		if ( isset( $legacy_sale_keys[ $type ] ) ) {
			$legacy_key = $legacy_sale_keys[ $type ];
			if ( metadata_exists( 'post', $post_id, $legacy_key ) ) {
				delete_post_meta( $post_id, $legacy_key );
				$changed = true;
			}
		}
		return $changed;
	}

	/**
	 * Record the last update time and source on a product/variation.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $source  Source label (file name or "manual").
	 */
	public static function touch_updated( $post_id, $source = '' ) {
		update_post_meta( $post_id, EPT_META_UPDATED_AT, gmdate( 'c' ) );
		$source = sanitize_text_field( (string) $source );
		if ( '' === $source ) {
			$source = 'manual';
		}
		if ( function_exists( 'mb_substr' ) ) {
			$source = mb_substr( $source, 0, 190, 'UTF-8' );
		} else {
			$source = substr( $source, 0, 190 );
		}
		update_post_meta( $post_id, EPT_META_SOURCE, $source );
	}

	/* ---------------------------------------------------------------------
	 * Table payload for popup / shortcode
	 * ------------------------------------------------------------------ */

	/**
	 * Product IDs that belong in this product's table, in order.
	 *
	 * @param int $product_id Current product.
	 * @return int[]
	 */
	public static function table_ids( $product_id ) {
		$product_id = absint( $product_id );
		$stored     = get_post_meta( $product_id, EPT_META_ITEMS, true );
		$ids        = array();

		if ( is_array( $stored ) ) {
			foreach ( $stored as $id ) {
				$id = absint( $id );
				if ( $id && ! in_array( $id, $ids, true ) ) {
					$ids[] = $id;
				}
			}
		}

		$show_set = '1' === (string) EPT_Settings::get( 'show_set_row' );
		if ( empty( $ids ) ) {
			return array( $product_id );
		}
		if ( $show_set && ! in_array( $product_id, $ids, true ) ) {
			array_unshift( $ids, $product_id );
		}
		return $ids;
	}

	/**
	 * Build table payload for one product page.
	 *
	 * @param int    $product_id Product ID.
	 * @param string $color      Selected color slug or name. Empty means lowest price.
	 * @return array|WP_Error
	 */
	public static function payload( $product_id, $color = '' ) {
		$product = wc_get_product( $product_id );
		if ( ! $product || 'publish' !== $product->get_status() ) {
			return new WP_Error( 'ept_missing', 'محصول پیدا نشد.', array( 'status' => 404 ) );
		}

		$colors = self::table_colors( $product_id );
		$color  = self::normalize_color( $color );
		if ( ! empty( $colors ) && ( '' === $color || ! self::color_in_list( $colors, $color ) ) ) {
			$color = self::normalize_color( $colors[0]['slug'] );
		}

		$rows    = array();
		$matched = false;

		foreach ( self::table_ids( $product_id ) as $id ) {
			$item = wc_get_product( $id );
			if ( ! $item || 'publish' !== $item->get_status() ) {
				continue;
			}
			$row = self::row_for_product( $item, $color );
			if ( ! empty( $row['color_matched'] ) ) {
				$matched = true;
			}
			$rows[] = $row;
		}

		$settings = EPT_Settings::all();

		return array(
			'product_id'    => $product_id,
			'title'         => $settings['modal_title'],
			'footer_note'   => $settings['footer_note'],
			'button_text'   => $settings['button_text'],
			'color'         => $color,
			'color_label'   => $color ? self::color_label_from_list( $colors, $color, $product ) : '',
			'color_matched' => $matched,
			'from_price'    => '' === $color,
			'colors'        => $colors,
			'rows'          => $rows,
		);
	}

	/**
	 * Whether a normalized color exists in the table color list.
	 *
	 * @param array  $colors Color list.
	 * @param string $color  Normalized color.
	 * @return bool
	 */
	private static function color_in_list( $colors, $color ) {
		foreach ( $colors as $item ) {
			$keys = array(
				self::normalize_color( $item['slug'] ),
				self::normalize_color( $item['name'] ),
			);
			if ( in_array( $color, $keys, true ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Unique colors used by products in this table.
	 *
	 * @param int $product_id Current product.
	 * @return array
	 */
	public static function table_colors( $product_id ) {
		$colors = array();
		$seen   = array();

		foreach ( self::table_ids( $product_id ) as $id ) {
			$item = wc_get_product( $id );
			if ( ! $item || 'publish' !== $item->get_status() ) {
				continue;
			}
			foreach ( self::product_colors( $item ) as $color ) {
				$key = self::normalize_color( $color['slug'] );
				if ( isset( $seen[ $key ] ) ) {
					continue;
				}
				$seen[ $key ] = true;
				$colors[]     = $color;
			}
		}

		return $colors;
	}

	/**
	 * Color terms that have variations on one product.
	 *
	 * @param WC_Product $product Product.
	 * @return array
	 */
	private static function product_colors( $product ) {
		if ( ! $product->is_type( 'variable' ) ) {
			return array();
		}

		$slugs = array();
		$any   = false;

		foreach ( $product->get_children() as $child_id ) {
			$variation = wc_get_product( $child_id );
			if ( ! $variation || ! $variation->exists() || 'publish' !== $variation->get_status() ) {
				continue;
			}
			$value = self::variation_color_value( $variation );
			if ( '' === $value ) {
				$any = true;
				continue;
			}
			$slugs[] = $value;
		}

		if ( $any || empty( $slugs ) ) {
			$terms = wc_get_product_terms( $product->get_id(), 'pa_color', array( 'fields' => 'all' ) );
			if ( ! is_wp_error( $terms ) ) {
				foreach ( $terms as $term ) {
					$slugs[] = $term->slug;
				}
			}
		}

		$colors = array();
		$seen   = array();
		foreach ( $slugs as $slug ) {
			$term = self::color_term( $slug );
			if ( ! $term ) {
				continue;
			}
			$key = self::normalize_color( $term->slug );
			if ( isset( $seen[ $key ] ) ) {
				continue;
			}
			$seen[ $key ] = true;
			$swatch       = self::term_swatch( $term );
			$colors[]     = array(
				'slug' => rawurldecode( $term->slug ),
				'name' => $term->name,
				'hex'  => $swatch['hex'],
				'hex2' => $swatch['hex2'],
			);
		}

		return $colors;
	}

	/**
	 * Color attribute value stored on a variation.
	 *
	 * @param WC_Product_Variation $variation Variation.
	 * @return string
	 */
	private static function variation_color_value( $variation ) {
		foreach ( $variation->get_attributes() as $key => $value ) {
			if ( false === strpos( (string) $key, 'color' ) && 'pa_color' !== $key ) {
				continue;
			}
			return (string) $value;
		}
		return '';
	}

	/**
	 * Resolve a color term from slug or encoded slug.
	 *
	 * @param string $slug Raw slug.
	 * @return WP_Term|null
	 */
	private static function color_term( $slug ) {
		$slug = (string) $slug;
		if ( '' === $slug ) {
			return null;
		}
		$term = get_term_by( 'slug', $slug, 'pa_color' );
		if ( ! $term ) {
			$term = get_term_by( 'slug', rawurldecode( $slug ), 'pa_color' );
		}
		if ( ! $term ) {
			$term = get_term_by( 'name', rawurldecode( $slug ), 'pa_color' );
		}
		return ( $term && ! is_wp_error( $term ) ) ? $term : null;
	}

	/**
	 * Swatch colors for a color term.
	 *
	 * @param WP_Term $term Term.
	 * @return array
	 */
	private static function term_swatch( $term ) {
		$hex  = '';
		$hex2 = '';
		$keys = array( 'product_attribute_color', 'color', 'vi_wpvs_color' );

		foreach ( $keys as $key ) {
			$hex = self::sanitize_swatch_color( get_term_meta( $term->term_id, $key, true ) );
			if ( $hex ) {
				break;
			}
		}

		$dual = get_term_meta( $term->term_id, 'is_dual_color', true );
		if ( 'yes' === $dual || '1' === (string) $dual || true === $dual ) {
			$hex2 = self::sanitize_swatch_color( get_term_meta( $term->term_id, 'secondary_color', true ) );
		}

		if ( ! $hex ) {
			$meta = get_term_meta( $term->term_id );
			if ( is_array( $meta ) ) {
				foreach ( $meta as $values ) {
					$value = is_array( $values ) ? reset( $values ) : $values;
					if ( is_array( $value ) ) {
						if ( ! $hex && isset( $value['color'] ) ) {
							$hex = self::sanitize_swatch_color( $value['color'] );
						}
						if ( ! $hex2 && isset( $value['secondary_color'] ) ) {
							$hex2 = self::sanitize_swatch_color( $value['secondary_color'] );
						}
					} else {
						$found = self::sanitize_swatch_color( $value );
						if ( $found && ! $hex ) {
							$hex = $found;
						}
					}
					if ( $hex && $hex2 ) {
						break;
					}
				}
			}
		}

		if ( ! $hex ) {
			$fallback = self::fallback_swatch( $term );
			$hex      = $fallback['hex'];
			$hex2     = $hex2 ? $hex2 : $fallback['hex2'];
		}

		return array(
			'hex'  => $hex ? $hex : '#d9d4d0',
			'hex2' => $hex2,
		);
	}

	/**
	 * Accept hex or rgb swatch values.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	private static function sanitize_swatch_color( $value ) {
		if ( is_array( $value ) ) {
			if ( isset( $value['color'] ) ) {
				$value = $value['color'];
			} else {
				$value = reset( $value );
			}
		}
		if ( ! is_string( $value ) && ! is_numeric( $value ) ) {
			return '';
		}
		$value = trim( (string) $value );
		if ( preg_match( '/^#([0-9a-f]{3}|[0-9a-f]{6}|[0-9a-f]{8})$/i', $value ) ) {
			return $value;
		}
		if ( preg_match( '/^([0-9a-f]{3}|[0-9a-f]{6})$/i', $value ) ) {
			return '#' . $value;
		}
		if ( preg_match( '/^rgba?\(\s*[\d.]+\s*,\s*[\d.]+\s*,\s*[\d.]+(?:\s*,\s*[\d.]+)?\s*\)$/i', $value ) ) {
			return $value;
		}
		return '';
	}

	/**
	 * Known faucet finish colors when term meta is empty.
	 *
	 * @param WP_Term $term Term.
	 * @return array
	 */
	private static function fallback_swatch( $term ) {
		$map = array(
			'کروم'         => array( '#c0c0c0', '' ),
			'chrome'       => array( '#c0c0c0', '' ),
			'طلایی'        => array( '#efbf04', '' ),
			'golden'       => array( '#efbf04', '' ),
			'سفید'         => array( '#fafbff', '' ),
			'استیل مات'    => array( '#9aa0a6', '' ),
			'مشکی'         => array( '#1f1f1f', '' ),
			'black'        => array( '#1f1f1f', '' ),
			'رزگلد'        => array( '#b76e79', '' ),
			'rosegold'     => array( '#b76e79', '' ),
			'سفید طلایی'   => array( '#fafbff', '#efbf04' ),
			'white-golden' => array( '#fafbff', '#efbf04' ),
			'مشکی طلایی'   => array( '#1f1f1f', '#efbf04' ),
			'black-golden' => array( '#1f1f1f', '#efbf04' ),
			'سفید کروم'    => array( '#fafbff', '#c0c0c0' ),
			'white-chrome' => array( '#fafbff', '#c0c0c0' ),
			'مشکی کروم'    => array( '#1f1f1f', '#c0c0c0' ),
			'black-chrome' => array( '#1f1f1f', '#c0c0c0' ),
			'سفید مات'     => array( '#f3f1ee', '' ),
			'white-matte'  => array( '#f3f1ee', '' ),
			'طلایی مات'    => array( '#c6a15b', '' ),
			'mate-golden'  => array( '#c6a15b', '' ),
			'مشکی مات'     => array( '#2b2b2b', '' ),
			'black-matte'  => array( '#2b2b2b', '' ),
			'شیری طلایی'   => array( '#f4efe4', '#efbf04' ),
			'golden-milky' => array( '#f4efe4', '#efbf04' ),
			'شیری کروم'    => array( '#f4efe4', '#c0c0c0' ),
			'milky-chrome' => array( '#f4efe4', '#c0c0c0' ),
		);

		$keys = array(
			self::normalize_color( $term->name ),
			self::normalize_color( $term->slug ),
			self::normalize_color( rawurldecode( $term->slug ) ),
		);
		foreach ( $keys as $key ) {
			if ( isset( $map[ $key ] ) ) {
				return array(
					'hex'  => $map[ $key ][0],
					'hex2' => $map[ $key ][1],
				);
			}
		}

		return array(
			'hex'  => '#d9d4d0',
			'hex2' => '',
		);
	}

	/**
	 * Human color name from the table color list.
	 *
	 * @param array      $colors  Color list.
	 * @param string     $color   Normalized color.
	 * @param WC_Product $product Fallback product.
	 * @return string
	 */
	private static function color_label_from_list( $colors, $color, $product ) {
		foreach ( $colors as $item ) {
			$keys = array(
				self::normalize_color( $item['slug'] ),
				self::normalize_color( $item['name'] ),
			);
			if ( in_array( $color, $keys, true ) ) {
				return $item['name'];
			}
		}
		return self::color_label( $product, $color );
	}

	/**
	 * One table row with all four price types.
	 *
	 * @param WC_Product $product Product.
	 * @param string     $color   Normalized color.
	 * @return array
	 */
	private static function row_for_product( $product, $color ) {
		$matched = false;

		if ( $product->is_type( 'variable' ) ) {
			$match_variation = null;
			foreach ( self::published_variations( $product ) as $variation ) {
				if ( $color && self::variation_has_color( $variation, $color ) ) {
					$match_variation = $variation;
				}
			}

			if ( $match_variation ) {
				$matched = true;
				$prices  = array_merge(
					array( 'site' => self::decorate_price( self::site_value( $match_variation ) ) ),
					self::stored_prices( $match_variation->get_id() )
				);
			} else {
				$prices = self::variable_from_prices( $product );
			}
		} else {
			$prices = array_merge(
				array( 'site' => self::decorate_price( self::site_value( $product ) ) ),
				self::stored_prices( $product->get_id() )
			);
		}

		return array(
			'id'            => $product->get_id(),
			'name'          => $product->get_name(),
			'prices'        => $prices,
			'color_matched' => $matched,
			'site_label'    => $prices['site']['text'],
			'cash_label'    => $prices['cash']['text'],
			'credit_label'  => $prices['credit']['text'],
			'install_label' => $prices['installment']['text'],
		);
	}

	/**
	 * Match a variation against a color slug or label.
	 *
	 * @param WC_Product_Variation $variation Variation.
	 * @param string               $color     Normalized color.
	 * @return bool
	 */
	private static function variation_has_color( $variation, $color ) {
		$attrs = $variation->get_attributes();
		foreach ( $attrs as $key => $value ) {
			if ( false === strpos( (string) $key, 'color' ) && 'pa_color' !== $key ) {
				continue;
			}
			$candidates = array(
				self::normalize_color( $value ),
				self::normalize_color( urldecode( (string) $value ) ),
			);
			$term = get_term_by( 'slug', $value, 'pa_color' );
			if ( ! $term && $value ) {
				$term = get_term_by( 'slug', urldecode( (string) $value ), 'pa_color' );
			}
			if ( $term && ! is_wp_error( $term ) ) {
				$candidates[] = self::normalize_color( $term->name );
				$candidates[] = self::normalize_color( $term->slug );
				$candidates[] = self::normalize_color( urldecode( $term->slug ) );
			}
			if ( in_array( $color, $candidates, true ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Human color name for the note under the title.
	 *
	 * @param WC_Product $product Product.
	 * @param string     $color   Normalized color.
	 * @return string
	 */
	private static function color_label( $product, $color ) {
		$terms = wc_get_product_terms( $product->get_id(), 'pa_color', array( 'fields' => 'all' ) );
		if ( ! is_wp_error( $terms ) ) {
			foreach ( $terms as $term ) {
				$keys = array(
					self::normalize_color( $term->slug ),
					self::normalize_color( urldecode( $term->slug ) ),
					self::normalize_color( $term->name ),
				);
				if ( in_array( $color, $keys, true ) ) {
					return $term->name;
				}
			}
		}
		return $color;
	}

	/**
	 * Format a price for the table.
	 *
	 * @param float|int|null $price Price.
	 * @param bool           $from  Prefix with "از".
	 * @return string
	 */
	public static function format_price( $price, $from = false ) {
		if ( null === $price || '' === $price ) {
			return '—';
		}
		$formatted = number_format( (float) $price, 0, '.', ',' );
		$formatted = self::fa_digits( $formatted );
		return $from ? 'از ' . $formatted : $formatted;
	}

	/**
	 * Persian digits.
	 *
	 * @param string $value Text.
	 * @return string
	 */
	public static function fa_digits( $value ) {
		return strtr(
			(string) $value,
			array(
				'0' => '۰',
				'1' => '۱',
				'2' => '۲',
				'3' => '۳',
				'4' => '۴',
				'5' => '۵',
				'6' => '۶',
				'7' => '۷',
				'8' => '۸',
				'9' => '۹',
			)
		);
	}

	/**
	 * Normalize color tokens for comparison.
	 *
	 * @param string $color Raw color.
	 * @return string
	 */
	public static function normalize_color( $color ) {
		$color = trim( rawurldecode( (string) $color ) );
		$color = str_replace( array( 'ي', 'ك' ), array( 'ی', 'ک' ), $color );
		if ( function_exists( 'mb_strtolower' ) ) {
			return mb_strtolower( $color, 'UTF-8' );
		}
		return strtolower( $color );
	}

	/**
	 * QR landing URL for a product: /pt/{slug}/
	 *
	 * @param int $product_id Product ID.
	 * @return string
	 */
	public static function qr_url( $product_id ) {
		$product_id = absint( $product_id );
		if ( ! $product_id ) {
			return '';
		}
		$slug = (string) get_post_field( 'post_name', $product_id );
		if ( '' === $slug ) {
			$product = wc_get_product( $product_id );
			$slug    = $product ? (string) $product->get_slug() : '';
		}
		if ( '' === $slug ) {
			return '';
		}
		return home_url( '/pt/' . $slug . '/' );
	}
}

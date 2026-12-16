<?php
/**
 * Price resolution for the table.
 *
 * @package EyvanPriceTable
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class EPT_Prices {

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

		$color   = self::normalize_color( $color );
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
			'product_id'   => $product_id,
			'title'        => $settings['modal_title'],
			'footer_note'  => $settings['footer_note'],
			'button_text'  => $settings['button_text'],
			'color'        => $color,
			'color_label'  => $color ? self::color_label( $product, $color ) : '',
			'color_matched'=> $matched,
			'from_price'   => '' === $color,
			'ready'        => EPT_Settings::percentages_ready(),
			'rows'         => $rows,
		);
	}

	/**
	 * One table row.
	 *
	 * @param WC_Product $product Product.
	 * @param string     $color   Normalized color.
	 * @return array
	 */
	private static function row_for_product( $product, $color ) {
		$resolved = self::cash_price( $product, $color );
		$cash     = $resolved['price'];
		$credit   = null;
		$install  = null;

		if ( null !== $cash && EPT_Settings::percentages_ready() ) {
			$credit  = self::apply_percent( $cash, EPT_Settings::get( 'credit_percent' ) );
			$install = self::apply_percent( $cash, EPT_Settings::get( 'installment_percent' ) );
		}

		return array(
			'id'            => $product->get_id(),
			'name'          => $product->get_name(),
			'cash'          => $cash,
			'credit'        => $credit,
			'installment'   => $install,
			'cash_label'    => self::format_price( $cash, ! empty( $resolved['from'] ) ),
			'credit_label'  => self::format_price( $credit, false ),
			'install_label' => self::format_price( $install, false ),
			'color_matched' => ! empty( $resolved['matched'] ),
			'from'          => ! empty( $resolved['from'] ),
		);
	}

	/**
	 * Cash price for the selected color, or the lowest available price.
	 *
	 * @param WC_Product $product Product.
	 * @param string     $color   Normalized color.
	 * @return array
	 */
	private static function cash_price( $product, $color ) {
		if ( $product->is_type( 'variable' ) ) {
			$min     = null;
			$matched = null;

			foreach ( $product->get_children() as $child_id ) {
				$variation = wc_get_product( $child_id );
				if ( ! $variation || ! $variation->exists() || 'publish' !== $variation->get_status() ) {
					continue;
				}
				if ( ! $variation->is_purchasable() && '' === $variation->get_price() ) {
					continue;
				}
				$price = $variation->get_price();
				if ( '' === $price || ! is_numeric( $price ) ) {
					continue;
				}
				$price = (float) $price;
				if ( null === $min || $price < $min ) {
					$min = $price;
				}
				if ( $color && self::variation_has_color( $variation, $color ) ) {
					$matched = $price;
				}
			}

			if ( null !== $matched ) {
				return array(
					'price'   => $matched,
					'matched' => true,
					'from'    => false,
				);
			}

			return array(
				'price'   => $min,
				'matched' => false,
				'from'    => null !== $min,
			);
		}

		$price = $product->get_price();
		if ( '' === $price || ! is_numeric( $price ) ) {
			return array(
				'price'   => null,
				'matched' => false,
				'from'    => false,
			);
		}

		return array(
			'price'   => (float) $price,
			'matched' => false,
			'from'    => false,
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
	 * Apply a settings percent and round.
	 *
	 * @param float  $cash    Cash price.
	 * @param string $percent Percent from settings.
	 * @return int
	 */
	public static function apply_percent( $cash, $percent ) {
		$raw  = (float) $cash * ( 1 + ( (float) $percent / 100 ) );
		$step = (int) EPT_Settings::get( 'round_to' );
		if ( $step < 1 ) {
			$step = 1;
		}
		return (int) ( round( $raw / $step ) * $step );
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
	 * QR landing URL for a product.
	 *
	 * @param int $product_id Product ID.
	 * @return string
	 */
	public static function qr_url( $product_id ) {
		$url = get_permalink( $product_id );
		return add_query_arg(
			EPT_Settings::get( 'url_param' ),
			EPT_Settings::get( 'url_value' ),
			$url
		);
	}
}

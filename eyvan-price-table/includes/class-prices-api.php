<?php
/**
 * REST bridge between the site and the desktop sync app.
 *
 * Routes live under wc/v3 so they reuse WooCommerce API keys and the
 * read/write permission check of the key itself.
 *
 * @package EyvanPriceTable
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class EPT_Prices_API {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	/**
	 * Register routes.
	 */
	public static function routes() {
		register_rest_route(
			'wc/v3',
			'/ept-prices/status',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'status' ),
				'permission_callback' => array( __CLASS__, 'can_read' ),
			)
		);

		register_rest_route(
			'wc/v3',
			'/ept-prices',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( __CLASS__, 'get_prices' ),
					'permission_callback' => array( __CLASS__, 'can_read' ),
					'args'                => array(
						'include' => array(
							'required' => false,
							'type'     => 'string',
						),
						'sku'     => array(
							'required' => false,
							'type'     => 'string',
						),
					),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( __CLASS__, 'update_prices' ),
					'permission_callback' => array( __CLASS__, 'can_write' ),
				),
			)
		);
	}

	/**
	 * Read permission (read-only API keys are enough for GET).
	 *
	 * @return bool
	 */
	public static function can_read() {
		return current_user_can( 'read' ) || current_user_can( 'edit_products' );
	}

	/**
	 * Write permission. WooCommerce also enforces the key's read/write scope.
	 *
	 * @return bool
	 */
	public static function can_write() {
		return current_user_can( 'edit_products' );
	}

	/**
	 * GET /wc/v3/ept-prices/status
	 *
	 * @return WP_REST_Response
	 */
	public static function status() {
		return rest_ensure_response(
			array(
				'plugin'              => 'eyvan-price-table',
				'version'             => EPT_VERSION,
				'api_version'         => EPT_API_VERSION,
				'woocommerce_version' => defined( 'WC_VERSION' ) ? WC_VERSION : '',
				'currency'            => get_woocommerce_currency(),
				'price_decimals'      => wc_get_price_decimals(),
				'meta_keys'           => array(
					'cash_regular'        => '_regular_price',
					'cash_sale'           => '_sale_price',
					'credit_regular'      => EPT_META_CREDIT_REGULAR,
					'credit_sale'         => EPT_META_CREDIT_SALE,
					'installment_regular' => EPT_META_INSTALLMENT_REGULAR,
					'installment_sale'    => EPT_META_INSTALLMENT_SALE,
					'credit_from'         => EPT_META_CREDIT_FROM,
					'installment_from'    => EPT_META_INSTALLMENT_FROM,
				),
				'endpoints'           => array(
					'prices' => rest_url( 'wc/v3/ept-prices' ),
					'status' => rest_url( 'wc/v3/ept-prices/status' ),
				),
			)
		);
	}

	/**
	 * GET /wc/v3/ept-prices?include=1,2,3 or ?sku=ABC
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function get_prices( $request ) {
		$ids = array();
		$include = $request->get_param( 'include' );
		if ( is_array( $include ) ) {
			$ids = array_merge( $ids, $include );
		} elseif ( is_string( $include ) && '' !== trim( $include ) ) {
			$ids = array_merge( $ids, explode( ',', $include ) );
		}
		$ids = array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) );

		$not_found = array();
		$sku       = trim( (string) $request->get_param( 'sku' ) );
		if ( '' !== $sku ) {
			$sku_id = (int) wc_get_product_id_by_sku( $sku );
			if ( $sku_id ) {
				$ids[] = $sku_id;
			} else {
				$not_found[] = $sku;
			}
		}
		$ids = array_values( array_unique( $ids ) );

		if ( empty( $ids ) && empty( $not_found ) ) {
			return new WP_Error(
				'ept_invalid_request',
				'برای دریافت قیمت‌ها، پارامتر include یا sku را ارسال کنید.',
				array( 'status' => 400 )
			);
		}

		$items = array();
		foreach ( $ids as $id ) {
			$product = wc_get_product( $id );
			if ( ! $product || ! $product->exists() ) {
				$not_found[] = $id;
				continue;
			}
			$items[] = self::item_response( $product );
		}

		return rest_ensure_response(
			array(
				'items'     => $items,
				'not_found' => $not_found,
			)
		);
	}

	/**
	 * POST /wc/v3/ept-prices
	 *
	 * Each item is validated as a whole and applied only if every provided
	 * field is valid (per-product atomicity).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function update_prices( $request ) {
		$params = $request->get_json_params();
		if ( ! is_array( $params ) ) {
			$params = $request->get_params();
		}
		if ( ! isset( $params['items'] ) || ! is_array( $params['items'] ) || empty( $params['items'] ) ) {
			return new WP_Error(
				'ept_invalid_request',
				'فهرست items ارسال نشده یا خالی است.',
				array( 'status' => 400 )
			);
		}
		if ( count( $params['items'] ) > 200 ) {
			return new WP_Error(
				'ept_too_many_items',
				'در هر درخواست حداکثر ۲۰۰ محصول قابل ارسال است.',
				array( 'status' => 400 )
			);
		}

		$source  = isset( $params['source'] ) ? sanitize_text_field( (string) $params['source'] ) : '';
		$results = array();
		$updated = 0;
		$failed  = 0;

		foreach ( $params['items'] as $item ) {
			$item_id = ( is_array( $item ) && isset( $item['id'] ) ) ? absint( $item['id'] ) : 0;
			$item_sku = ( is_array( $item ) && isset( $item['sku'] ) && is_scalar( $item['sku'] ) ) ? (string) $item['sku'] : '';

			$prepared = self::prepare_item( $item );
			if ( is_wp_error( $prepared ) ) {
				$failed++;
				$results[] = array(
					'ok'    => false,
					'id'    => $item_id,
					'sku'   => $item_sku,
					'error' => array(
						'code'    => $prepared->get_error_code(),
						'message' => $prepared->get_error_message(),
					),
				);
				continue;
			}

			$applied = self::apply_item( $prepared['product'], $prepared['plan'], $source );
			if ( is_wp_error( $applied ) ) {
				$failed++;
				$results[] = array(
					'ok'    => false,
					'id'    => $item_id,
					'sku'   => $item_sku,
					'error' => array(
						'code'    => $applied->get_error_code(),
						'message' => $applied->get_error_message(),
					),
				);
				continue;
			}

			$updated++;
			$results[] = array(
				'ok'    => true,
				'id'    => $item_id,
				'sku'   => $item_sku,
				'item'  => $applied,
			);
		}

		return rest_ensure_response(
			array(
				'updated' => $updated,
				'failed'  => $failed,
				'results' => $results,
			)
		);
	}

	/**
	 * Validate one item and build its update plan.
	 *
	 * Only fields present in the item are applied; absent fields stay
	 * untouched. An empty string clears an optional value.
	 *
	 * @param mixed $item Item.
	 * @return array|WP_Error array{product: WC_Product, plan: array}
	 */
	private static function prepare_item( $item ) {
		if ( ! is_array( $item ) ) {
			return new WP_Error( 'ept_invalid_item', 'ساختار آیتم ارسالی معتبر نیست.' );
		}

		$id = isset( $item['id'] ) ? absint( $item['id'] ) : 0;
		$sku_in = isset( $item['sku'] ) && is_scalar( $item['sku'] ) ? trim( (string) $item['sku'] ) : '';
		if ( ! $id && '' !== $sku_in ) {
			$id = (int) wc_get_product_id_by_sku( $sku_in );
		}
		if ( ! $id ) {
			return new WP_Error( 'ept_not_found', 'شناسه یا SKU محصول مشخص نشده یا پیدا نشد.' );
		}

		$product = wc_get_product( $id );
		if ( ! $product || ! $product->exists() ) {
			return new WP_Error( 'ept_not_found', 'محصول یا تنوع پیدا نشد.' );
		}
		if ( 'variable' === $product->get_type() ) {
			return new WP_Error( 'ept_variable_parent', 'برای محصول متغیر باید قیمت‌ها روی شناسهٔ هر تنوع ثبت شوند.' );
		}
		if ( '' !== $sku_in && (string) $product->get_sku() !== $sku_in ) {
			return new WP_Error( 'ept_sku_mismatch', 'SKU ارسالی با SKU محصول روی سایت مطابقت ندارد.' );
		}

		$plan = array(
			'cash'        => null,
			'credit'      => null,
			'installment' => null,
		);

		/* Cash: native WooCommerce regular/sale prices. */
		$has_reg  = array_key_exists( 'cash_regular', $item );
		$has_sale = array_key_exists( 'cash_sale', $item );
		if ( $has_reg || $has_sale ) {
			$current_reg  = EPT_Prices::to_float( $product->get_regular_price( 'edit' ) );
			$current_sale = EPT_Prices::to_float( $product->get_sale_price( 'edit' ) );
			if ( null !== $current_sale && $current_sale <= 0 ) {
				$current_sale = null;
			}

			$reg_val = $current_reg;
			if ( $has_reg ) {
				$parsed = EPT_Prices::parse_input_number( $item['cash_regular'] );
				if ( null !== $parsed['error'] ) {
					return new WP_Error( 'ept_invalid_price', 'قیمت نقدی عادی: ' . $parsed['error'] );
				}
				if ( null === $parsed['value'] ) {
					return new WP_Error( 'ept_invalid_price', 'قیمت نقدی عادی نمی‌تواند خالی باشد.' );
				}
				$reg_val = $parsed['value'];
			}
			if ( null === $reg_val || $reg_val <= 0 ) {
				return new WP_Error( 'ept_invalid_price', 'قیمت نقدی عادی نامعتبر است.' );
			}

			$sale_val = $current_sale;
			if ( $has_sale ) {
				$parsed = EPT_Prices::parse_input_number( $item['cash_sale'] );
				if ( null !== $parsed['error'] ) {
					return new WP_Error( 'ept_invalid_price', 'قیمت تخفیف نقدی: ' . $parsed['error'] );
				}
				$sale_val = $parsed['value'];
			}

			$reg_norm  = EPT_Prices::normalize_decimal( $reg_val );
			$sale_norm = ( null === $sale_val ) ? '' : EPT_Prices::normalize_decimal( $sale_val );
			if ( '' !== $sale_norm && (float) $sale_norm >= (float) $reg_norm ) {
				return new WP_Error( 'ept_sale_not_less_than_regular', 'قیمت تخفیف نقدی باید کمتر از قیمت عادی باشد.' );
			}
			$plan['cash'] = array(
				'regular' => $reg_norm,
				'sale'    => $sale_norm,
			);
		}

		/* Credit and installment stored in meta. */
		$labels = array(
			'credit'      => 'قیمت اعتباری',
			'installment' => 'قیمت اقساطی',
		);
		foreach ( array( 'credit', 'installment' ) as $type ) {
			$reg_field  = $type . '_regular';
			$sale_field = $type . '_sale';
			$has_reg    = array_key_exists( $reg_field, $item );
			$has_sale   = array_key_exists( $sale_field, $item );
			if ( ! $has_reg && ! $has_sale ) {
				continue;
			}

			$keys        = EPT_Prices::meta_keys_for_type( $type );
			$current_reg = EPT_Prices::to_float( get_post_meta( $product->get_id(), $keys['regular'], true ) );
			$current_sale = EPT_Prices::to_float( get_post_meta( $product->get_id(), $keys['sale'], true ) );
			if ( null !== $current_reg && $current_reg <= 0 ) {
				$current_reg = null;
			}
			if ( null !== $current_sale && $current_sale <= 0 ) {
				$current_sale = null;
			}

			$reg_val = $current_reg;
			if ( $has_reg ) {
				$parsed = EPT_Prices::parse_input_number( $item[ $reg_field ] );
				if ( null !== $parsed['error'] ) {
					return new WP_Error( 'ept_invalid_price', $labels[ $type ] . ' (عادی): ' . $parsed['error'] );
				}
				$reg_val = $parsed['value'];
			}

			$sale_val = $current_sale;
			if ( $has_sale ) {
				$parsed = EPT_Prices::parse_input_number( $item[ $sale_field ] );
				if ( null !== $parsed['error'] ) {
					return new WP_Error( 'ept_invalid_price', $labels[ $type ] . ' (تخفیف): ' . $parsed['error'] );
				}
				$sale_val = $parsed['value'];
			}

			if ( null === $reg_val ) {
				if ( $has_sale && null !== $sale_val ) {
					return new WP_Error( 'ept_sale_without_regular', 'برای ثبت ' . $labels[ $type ] . ' تخفیف‌دار، ابتدا قیمت عادی آن را وارد کنید.' );
				}
				$plan[ $type ] = array(
					'regular' => '',
					'sale'    => '',
				);
				continue;
			}

			$reg_norm  = EPT_Prices::normalize_decimal( $reg_val );
			$sale_norm = ( null === $sale_val ) ? '' : EPT_Prices::normalize_decimal( $sale_val );
			if ( '' !== $sale_norm && (float) $sale_norm >= (float) $reg_norm ) {
				return new WP_Error( 'ept_sale_not_less_than_regular', 'تخفیف ' . $labels[ $type ] . ' باید کمتر از قیمت عادی آن باشد.' );
			}
			$plan[ $type ] = array(
				'regular' => $reg_norm,
				'sale'    => $sale_norm,
			);
		}

		if ( null === $plan['cash'] && null === $plan['credit'] && null === $plan['installment'] ) {
			return new WP_Error( 'ept_invalid_request', 'هیچ قیمتی برای به‌روزرسانی در این آیتم ارسال نشده است.' );
		}

		return array(
			'product' => $product,
			'plan'    => $plan,
		);
	}

	/**
	 * Apply a validated plan to one product/variation.
	 *
	 * @param WC_Product $product Product.
	 * @param array      $plan    Update plan.
	 * @param string     $source  Source label.
	 * @return array|WP_Error Item response.
	 */
	private static function apply_item( $product, $plan, $source ) {
		$id      = $product->get_id();
		$applied = array();

		if ( null !== $plan['cash'] ) {
			$product->set_regular_price( $plan['cash']['regular'] );
			$product->set_sale_price( '' === $plan['cash']['sale'] ? '' : $plan['cash']['sale'] );
			try {
				$product->save();
			} catch ( Throwable $e ) {
				return new WP_Error( 'ept_save_failed', 'ذخیرهٔ قیمت نقدی ناموفق بود: ' . $e->getMessage() );
			}
			$applied[] = 'cash';
		}

		$meta_changed = false;
		foreach ( array( 'credit', 'installment' ) as $type ) {
			if ( null === $plan[ $type ] ) {
				continue;
			}
			$changed = EPT_Prices::save_stored_pair(
				$id,
				$type,
				$plan[ $type ]['regular'],
				$plan[ $type ]['sale']
			);
			if ( $changed ) {
				$meta_changed = true;
			}
			$applied[] = $type;
		}

		$parent_id = (int) $product->get_parent_id();
		clean_post_cache( $id );
		if ( function_exists( 'wc_delete_product_transients' ) ) {
			wc_delete_product_transients( $id );
			if ( $parent_id ) {
				wc_delete_product_transients( $parent_id );
			}
		}
		if ( $parent_id && $meta_changed ) {
			clean_post_cache( $parent_id );
			EPT_Prices::refresh_variable_summary( $parent_id );
		}

		EPT_Prices::touch_updated( $id, $source );
		do_action( 'ept_prices_updated', $id, $applied, $source );

		$fresh = wc_get_product( $id );
		if ( ! $fresh ) {
			return new WP_Error( 'ept_not_found', 'محصول پس از ذخیره پیدا نشد.' );
		}
		return self::item_response( $fresh );
	}

	/**
	 * API representation of one product/variation with all six prices.
	 *
	 * @param WC_Product $product Product.
	 * @return array
	 */
	private static function item_response( $product ) {
		$id = $product->get_id();
		$out = array(
			'id'         => $id,
			'parent_id'  => (int) $product->get_parent_id(),
			'type'       => $product->get_type(),
			'sku'        => (string) $product->get_sku(),
			'prices'     => array(
				'cash'        => array(
					'regular' => self::canonical_stored( $product->get_regular_price( 'edit' ) ),
					'sale'    => self::canonical_stored( $product->get_sale_price( 'edit' ) ),
				),
				'credit'      => self::raw_meta_pair( $id, 'credit' ),
				'installment' => self::raw_meta_pair( $id, 'installment' ),
			),
			'updated_at' => (string) get_post_meta( $id, EPT_META_UPDATED_AT, true ),
			'source'     => (string) get_post_meta( $id, EPT_META_SOURCE, true ),
		);

		if ( $product->is_type( 'variable' ) ) {
			$out['summary'] = array(
				'credit_from'      => (string) get_post_meta( $id, EPT_META_CREDIT_FROM, true ),
				'installment_from' => (string) get_post_meta( $id, EPT_META_INSTALLMENT_FROM, true ),
			);
		}
		return $out;
	}

	/**
	 * Raw stored regular/sale meta pair.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $type    Price type.
	 * @return array
	 */
	private static function raw_meta_pair( $post_id, $type ) {
		$keys = EPT_Prices::meta_keys_for_type( $type );
		return array(
			'regular' => self::canonical_stored( get_post_meta( $post_id, $keys['regular'], true ) ),
			'sale'    => self::canonical_stored( get_post_meta( $post_id, $keys['sale'], true ) ),
		);
	}

	/**
	 * Canonical decimal string or empty string.
	 *
	 * @param mixed $raw Raw value.
	 * @return string
	 */
	private static function canonical_stored( $raw ) {
		$value = EPT_Prices::to_float( $raw );
		if ( null === $value || $value <= 0 ) {
			return '';
		}
		return EPT_Prices::normalize_decimal( $value );
	}
}

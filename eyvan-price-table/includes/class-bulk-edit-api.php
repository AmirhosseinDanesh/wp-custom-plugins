<?php
/**
 * Bulk edit REST endpoints: filtered product/variation listing and saving
 * only the changed cells of the current admin table page.
 *
 * @package EyvanPriceTable
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class EPT_Bulk_Edit_API {

	/**
	 * Price fields editable in the bulk table.
	 *
	 * @var string[]
	 */
	const FIELDS = array(
		'site_regular',
		'site_sale',
		'cash_regular',
		'cash_sale',
		'credit_regular',
		'credit_sale',
		'installment_regular',
		'installment_sale',
	);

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
			'ept/v1',
			'/bulk-edit/products',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'get_products' ),
				'permission_callback' => array( __CLASS__, 'can_edit' ),
			)
		);

		register_rest_route(
			'ept/v1',
			'/bulk-edit/save',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'save_items' ),
				'permission_callback' => array( __CLASS__, 'can_edit' ),
			)
		);
	}

	/**
	 * Edit permission.
	 *
	 * @return bool
	 */
	public static function can_edit() {
		return current_user_can( 'manage_woocommerce' ) || current_user_can( 'edit_products' );
	}

	/**
	 * Brand taxonomy detection. `pa_brand` is the attribute taxonomy used by
	 * this store; other common brand taxonomies are kept as fallbacks.
	 *
	 * @return string Taxonomy name or empty string.
	 */
	public static function brand_taxonomy() {
		$candidates = array( 'pa_brand', 'product_brand', 'pwb-brand', 'yith_product_brand' );
		foreach ( $candidates as $taxonomy ) {
			if ( taxonomy_exists( $taxonomy ) ) {
				return $taxonomy;
			}
		}
		return '';
	}

	/**
	 * Global WooCommerce attribute taxonomies (pa_*) except the brand one.
	 *
	 * @return array taxonomy => label
	 */
	public static function attribute_taxonomies() {
		$brand = self::brand_taxonomy();
		$out   = array();
		if ( ! function_exists( 'wc_get_attribute_taxonomies' ) ) {
			return $out;
		}
		foreach ( wc_get_attribute_taxonomies() as $attribute ) {
			$taxonomy = wc_attribute_taxonomy_name( $attribute->attribute_name );
			if ( $taxonomy === $brand || ! taxonomy_exists( $taxonomy ) ) {
				continue;
			}
			$out[ $taxonomy ] = $attribute->attribute_label ? $attribute->attribute_label : $taxonomy;
		}
		return $out;
	}

	/**
	 * Allowed attribute taxonomy map (brand + global attributes).
	 *
	 * @return array taxonomy => label
	 */
	public static function allowed_attribute_taxonomies() {
		$allowed = self::attribute_taxonomies();
		$brand   = self::brand_taxonomy();
		if ( $brand ) {
			$allowed[ $brand ] = 'برند';
		}
		return $allowed;
	}

	/**
	 * GET /ept/v1/bulk-edit/products
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function get_products( $request ) {
		$per_page = absint( $request->get_param( 'per_page' ) );
		if ( ! in_array( $per_page, array( 20, 50, 100, 200 ), true ) ) {
			$per_page = 20;
		}
		$page = max( 1, absint( $request->get_param( 'page' ) ) );

		$search = sanitize_text_field( (string) $request->get_param( 'search' ) );
		$type   = sanitize_key( (string) $request->get_param( 'type' ) );
		if ( ! in_array( $type, array( 'simple', 'variable' ), true ) ) {
			$type = '';
		}
		$status = sanitize_key( (string) $request->get_param( 'status' ) );
		if ( ! in_array( $status, array( 'publish', 'draft', 'any' ), true ) ) {
			$status = 'publish';
		}

		$brand_tax    = self::brand_taxonomy();
		$brand_terms  = self::term_ids_from_param( $request->get_param( 'brand' ) );
		$category_ids = self::term_ids_from_param( $request->get_param( 'category' ) );

		$raw_attrs      = $request->get_param( 'attr' );
		$attr_filters   = array();
		$allowed_attrs  = self::allowed_attribute_taxonomies();
		if ( is_array( $raw_attrs ) ) {
			foreach ( $raw_attrs as $taxonomy => $term_ids ) {
				$taxonomy = (string) $taxonomy;
				if ( ! isset( $allowed_attrs[ $taxonomy ] ) ) {
					continue;
				}
				$ids = self::term_ids_from_param( $term_ids );
				if ( ! empty( $ids ) ) {
					$attr_filters[ $taxonomy ] = $ids;
				}
			}
		}

		$tax_query = array( 'relation' => 'AND' );

		if ( $brand_tax && ! empty( $brand_terms ) ) {
			$tax_query[] = array(
				'taxonomy' => $brand_tax,
				'field'    => 'term_id',
				'terms'    => $brand_terms,
			);
		}
		if ( ! empty( $category_ids ) ) {
			$tax_query[] = array(
				'taxonomy'         => 'product_cat',
				'field'            => 'term_id',
				'terms'            => $category_ids,
				'include_children' => true,
			);
		}
		foreach ( $attr_filters as $taxonomy => $ids ) {
			if ( $taxonomy === $brand_tax ) {
				continue;
			}
			$tax_query[] = array(
				'taxonomy' => $taxonomy,
				'field'    => 'term_id',
				'terms'    => $ids,
			);
		}
		if ( '' !== $type ) {
			$tax_query[] = array(
				'taxonomy' => 'product_type',
				'field'    => 'slug',
				'terms'    => array( $type ),
			);
		}

		$query_args = array(
			'post_type'           => 'product',
			'post_status'         => $status,
			'fields'              => 'ids',
			'posts_per_page'      => $per_page,
			'paged'               => $page,
			'orderby'             => 'title',
			'order'               => 'ASC',
			'ignore_sticky_posts' => true,
			'no_found_rows'       => false,
		);
		if ( count( $tax_query ) > 1 ) {
			$query_args['tax_query'] = $tax_query; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
		}

		$search_filter = null;
		if ( '' !== $search ) {
			global $wpdb;
			$like          = '%' . $wpdb->esc_like( $search ) . '%';
			$search_filter = static function ( $where ) use ( $wpdb, $like ) {
				$where .= $wpdb->prepare(
					" AND ( {$wpdb->posts}.post_title LIKE %s OR {$wpdb->posts}.post_excerpt LIKE %s OR EXISTS ( SELECT 1 FROM {$wpdb->postmeta} ept_be_pm WHERE ept_be_pm.post_id = {$wpdb->posts}.ID AND ept_be_pm.meta_key = '_sku' AND ept_be_pm.meta_value LIKE %s ) )",
					$like,
					$like,
					$like
				);
				return $where;
			};
			add_filter( 'posts_where', $search_filter );
		}

		$query = new WP_Query( $query_args );

		if ( $search_filter ) {
			remove_filter( 'posts_where', $search_filter );
		}

		$rows = array();
		foreach ( $query->posts as $product_id ) {
			$product = wc_get_product( $product_id );
			if ( ! $product || ! $product->exists() ) {
				continue;
			}
			if ( $product->is_type( 'variable' ) ) {
				foreach ( $product->get_children() as $child_id ) {
					$variation = wc_get_product( $child_id );
					if ( ! $variation || ! $variation->exists() ) {
						continue;
					}
					if ( ! self::variation_matches_filters( $variation, $attr_filters ) ) {
						continue;
					}
					$rows[] = self::row_data( $variation, $product );
				}
			} else {
				$rows[] = self::row_data( $product, null );
			}
		}

		$total = (int) $query->found_posts;
		$pages = (int) $query->max_num_pages;

		return rest_ensure_response(
			array(
				'items'      => $rows,
				'total'      => $total,
				'pages'      => max( 1, $pages ),
				'page'       => $page,
				'per_page'   => $per_page,
				'has_prev'   => $page > 1,
				'has_next'   => $page < $pages,
			)
		);
	}

	/**
	 * Normalize a term IDs parameter to a unique positive integer list.
	 *
	 * @param mixed $raw Raw param.
	 * @return int[]
	 */
	private static function term_ids_from_param( $raw ) {
		if ( is_string( $raw ) || is_numeric( $raw ) ) {
			$raw = explode( ',', (string) $raw );
		}
		if ( ! is_array( $raw ) ) {
			return array();
		}
		$ids = array();
		foreach ( $raw as $value ) {
			$id = absint( $value );
			if ( $id && ! in_array( $id, $ids, true ) ) {
				$ids[] = $id;
			}
		}
		return $ids;
	}

	/**
	 * Whether a variation satisfies selected attribute filters.
	 *
	 * @param WC_Product_Variation $variation Variation.
	 * @param array                $attr_filters taxonomy => term IDs.
	 * @return bool
	 */
	private static function variation_matches_filters( $variation, $attr_filters ) {
		if ( empty( $attr_filters ) ) {
			return true;
		}
		$variation_attrs = $variation->get_attributes();
		foreach ( $attr_filters as $taxonomy => $term_ids ) {
			if ( ! isset( $variation_attrs[ $taxonomy ] ) ) {
				continue;
			}
			$value = $variation_attrs[ $taxonomy ];
			if ( '' === $value || false === $value ) {
				continue;
			}
			$term = get_term_by( 'slug', $value, $taxonomy );
			if ( ! $term ) {
				$term = get_term_by( 'slug', rawurldecode( (string) $value ), $taxonomy );
			}
			if ( ! $term || is_wp_error( $term ) ) {
				return false;
			}
			if ( ! in_array( (int) $term->term_id, $term_ids, true ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Build one table row for a simple product or a variation.
	 *
	 * @param WC_Product      $product Product or variation.
	 * @param WC_Product|null $parent  Parent variable product for variations.
	 * @return array
	 */
	private static function row_data( $product, $parent ) {
		$id = $product->get_id();

		$site_regular = self::canonical( $product->get_regular_price( 'edit' ) );
		$site_sale    = self::canonical( $product->get_sale_price( 'edit' ) );

		$cash_keys    = EPT_Prices::meta_keys_for_type( 'cash' );
		$cash_regular = self::canonical( get_post_meta( $id, $cash_keys['regular'], true ) );
		$cash_sale    = self::canonical( get_post_meta( $id, $cash_keys['sale'], true ) );

		$credit_keys      = EPT_Prices::meta_keys_for_type( 'credit' );
		$installment_keys = EPT_Prices::meta_keys_for_type( 'installment' );

		$credit_regular = self::canonical( get_post_meta( $id, $credit_keys['regular'], true ) );
		$credit_sale    = self::canonical( get_post_meta( $id, $credit_keys['sale'], true ) );

		$installment_regular = self::canonical( get_post_meta( $id, $installment_keys['regular'], true ) );
		$installment_sale    = self::canonical( get_post_meta( $id, $installment_keys['sale'], true ) );

		$variation_text = '';
		if ( $parent ) {
			$variation_text = trim( wp_strip_all_tags( (string) wc_get_formatted_variation( $product, true, false, false ) ) );
			if ( '' === $variation_text ) {
				$variation_text = $product->get_name();
			}
		}

		$edit_id = $parent ? $parent->get_id() : $id;

		return array(
			'id'            => $id,
			'parent_id'     => $parent ? $parent->get_id() : 0,
			'type'          => $parent ? 'variation' : $product->get_type(),
			'name'          => $parent ? $parent->get_name() : $product->get_name(),
			'variation'     => $variation_text,
			'sku'           => (string) $product->get_sku(),
			'edit_url'      => get_edit_post_link( $edit_id, 'raw' ),
			'parent'        => $parent
				? array(
					'id'       => $parent->get_id(),
					'name'     => $parent->get_name(),
					'sku'      => (string) $parent->get_sku(),
					'edit_url' => get_edit_post_link( $parent->get_id(), 'raw' ),
				)
				: null,
			'prices'        => array(
				'site_regular'        => $site_regular,
				'site_sale'           => $site_sale,
				'cash_regular'        => $cash_regular,
				'cash_sale'           => $cash_sale,
				'credit_regular'      => $credit_regular,
				'credit_sale'         => $credit_sale,
				'installment_regular' => $installment_regular,
				'installment_sale'    => $installment_sale,
			),
			'updated_at'    => (string) get_post_meta( $id, EPT_META_UPDATED_AT, true ),
			'source'        => (string) get_post_meta( $id, EPT_META_SOURCE, true ),
		);
	}

	/**
	 * Canonical decimal string or empty string.
	 *
	 * @param mixed $raw Raw value.
	 * @return string
	 */
	private static function canonical( $raw ) {
		$value = EPT_Prices::to_float( $raw );
		if ( null === $value || $value <= 0 ) {
			return '';
		}
		return EPT_Prices::normalize_decimal( $value );
	}

	/**
	 * POST /ept/v1/bulk-edit/save
	 *
	 * Only fields present in each item are updated; absent fields are left
	 * untouched. Each item is validated atomically.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function save_items( $request ) {
		$params = $request->get_json_params();
		if ( ! is_array( $params ) ) {
			$params = $request->get_params();
		}
		if ( empty( $params['items'] ) || ! is_array( $params['items'] ) ) {
			return new WP_Error( 'ept_invalid_request', 'فهرست تغییرات ارسال نشده است.', array( 'status' => 400 ) );
		}
		if ( count( $params['items'] ) > 200 ) {
			return new WP_Error( 'ept_too_many_items', 'در هر ذخیره حداکثر ۲۰۰ ردیف قابل ارسال است.', array( 'status' => 400 ) );
		}

		$results = array();
		$updated = 0;
		$failed  = 0;

		foreach ( $params['items'] as $raw ) {
			$id = ( is_array( $raw ) && isset( $raw['id'] ) ) ? absint( $raw['id'] ) : 0;
			if ( ! $id ) {
				$failed++;
				$results[] = array(
					'ok'    => false,
					'id'    => 0,
					'error' => 'شناسه ردیف معتبر نیست.',
				);
				continue;
			}

			$product = wc_get_product( $id );
			if ( ! $product || ! $product->exists() ) {
				$failed++;
				$results[] = array(
					'ok'    => false,
					'id'    => $id,
					'error' => 'محصول یا تنوع پیدا نشد.',
				);
				continue;
			}

			$item_input = array( 'id' => $id );
			foreach ( self::FIELDS as $field ) {
				if ( is_array( $raw ) && array_key_exists( $field, $raw ) ) {
					$value                  = $raw[ $field ];
					$item_input[ $field ]  = is_scalar( $value ) || null === $value ? (string) $value : '';
				}
			}
			if ( count( $item_input ) < 2 ) {
				$failed++;
				$results[] = array(
					'ok'    => false,
					'id'    => $id,
					'error' => 'هیچ قیمتی برای ذخیره ارسال نشده است.',
				);
				continue;
			}

			$prepared = EPT_Prices_API::prepare_item( $item_input );
			if ( is_wp_error( $prepared ) ) {
				$failed++;
				$results[] = array(
					'ok'    => false,
					'id'    => $id,
					'error' => $prepared->get_error_message(),
				);
				continue;
			}

			$applied = EPT_Prices_API::apply_item( $prepared['product'], $prepared['plan'], 'bulk-edit' );
			if ( is_wp_error( $applied ) ) {
				$failed++;
				$results[] = array(
					'ok'    => false,
					'id'    => $id,
					'error' => $applied->get_error_message(),
				);
				continue;
			}

			$updated++;
			$results[] = array(
				'ok'    => true,
				'id'    => $id,
				'item'  => self::fresh_row( $id, $applied ),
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
	 * Fresh editable price values for one saved row.
	 *
	 * @param int   $id      Product or variation ID.
	 * @param array $applied Response from EPT_Prices_API::apply_item().
	 * @return array
	 */
	private static function fresh_row( $id, $applied ) {
		$out = array(
			'id'         => $id,
			'prices'     => array(),
			'updated_at' => isset( $applied['updated_at'] ) ? (string) $applied['updated_at'] : '',
		);
		$prices = isset( $applied['prices'] ) && is_array( $applied['prices'] ) ? $applied['prices'] : array();

		$out['prices']['site_regular'] = isset( $prices['site']['regular'] ) ? (string) $prices['site']['regular'] : '';
		$out['prices']['site_sale']    = isset( $prices['site']['sale'] ) ? (string) $prices['site']['sale'] : '';
		$out['prices']['cash_regular'] = isset( $prices['cash']['regular'] ) ? (string) $prices['cash']['regular'] : '';
		$out['prices']['cash_sale']    = isset( $prices['cash']['sale'] ) ? (string) $prices['cash']['sale'] : '';

		foreach ( array( 'credit', 'installment' ) as $type ) {
			$out['prices'][ $type . '_regular' ] = isset( $prices[ $type ]['regular'] ) ? (string) $prices[ $type ]['regular'] : '';
			$out['prices'][ $type . '_sale' ]    = isset( $prices[ $type ]['sale'] ) ? (string) $prices[ $type ]['sale'] : '';
		}
		return $out;
	}
}

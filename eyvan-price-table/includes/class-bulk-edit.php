<?php
/**
 * Bulk price editor tab: filters, table markup and assets.
 *
 * @package EyvanPriceTable
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class EPT_Bulk_Edit {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
	}

	/**
	 * Admin assets on the bulk edit tab only.
	 *
	 * @param string $hook Current screen hook.
	 */
	public static function assets( $hook ) {
		if ( 'woocommerce_page_eyvan-price-table' !== $hook ) {
			return;
		}
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( 'bulk-edit' !== $tab ) {
			return;
		}

		if ( wp_script_is( 'wc-enhanced-select', 'registered' ) ) {
			wp_enqueue_script( 'wc-enhanced-select' );
		}
		if ( wp_style_is( 'select2', 'registered' ) ) {
			wp_enqueue_style( 'select2' );
		}

		wp_enqueue_style( 'ept-bulk-edit', EPT_URL . 'assets/css/bulk-edit.css', array( 'ept-admin' ), EPT_VERSION );
		wp_enqueue_script(
			'ept-bulk-edit',
			EPT_URL . 'assets/js/bulk-edit.js',
			array( 'jquery' ),
			EPT_VERSION,
			true
		);

		wp_localize_script(
			'ept-bulk-edit',
			'eptBulkEdit',
			array(
				'restBase' => esc_url_raw( rest_url( 'ept/v1/bulk-edit' ) ),
				'nonce'    => wp_create_nonce( 'wp_rest' ),
				'decimals' => function_exists( 'wc_get_price_decimals' ) ? (int) wc_get_price_decimals() : 0,
				'currency' => EPT_Prices::currency_symbol(),
			)
		);
	}

	/**
	 * Flatten hierarchical terms into id/label pairs with depth prefix.
	 *
	 * @param string $taxonomy   Taxonomy.
	 * @param bool   $hierarchical Add depth dashes.
	 * @return array
	 */
	private static function term_options( $taxonomy, $hierarchical = false ) {
		if ( ! taxonomy_exists( $taxonomy ) ) {
			return array();
		}
		$terms = get_terms(
			array(
				'taxonomy'   => $taxonomy,
				'hide_empty' => false,
				'orderby'    => 'name',
			)
		);
		if ( is_wp_error( $terms ) || empty( $terms ) ) {
			return array();
		}

		if ( ! $hierarchical ) {
			$out = array();
			foreach ( $terms as $term ) {
				$out[] = array(
					'id'    => (int) $term->term_id,
					'label' => $term->name,
				);
			}
			return $out;
		}

		$by_parent = array();
		foreach ( $terms as $term ) {
			$parent = (int) $term->parent;
			if ( ! isset( $by_parent[ $parent ] ) ) {
				$by_parent[ $parent ] = array();
			}
			$by_parent[ $parent ][] = $term;
		}

		$out = array();
		$walk = static function ( $parent, $depth ) use ( &$walk, &$out, $by_parent ) {
			if ( empty( $by_parent[ $parent ] ) || $depth > 10 ) {
				return;
			}
			foreach ( $by_parent[ $parent ] as $term ) {
				$out[] = array(
					'id'    => (int) $term->term_id,
					'label' => str_repeat( '— ', $depth ) . $term->name,
				);
				$walk( (int) $term->term_id, $depth + 1 );
			}
		};
		$walk( 0, 0 );

		return $out;
	}

	/**
	 * Render a multi-select filter.
	 *
	 * @param string $name     Field name.
	 * @param string $label    Label.
	 * @param array  $options  id/label pairs.
	 * @param string $empty    Empty placeholder text.
	 */
	private static function render_select( $name, $label, $options, $empty = 'همه' ) {
		if ( empty( $options ) ) {
			return;
		}
		?>
		<label class="ept-be-filter-field">
			<span><?php echo esc_html( $label ); ?></span>
			<select name="<?php echo esc_attr( $name ); ?>[]" multiple="multiple" class="ept-be-select wc-enhanced-select" data-placeholder="<?php echo esc_attr( $empty ); ?>">
				<?php foreach ( $options as $option ) : ?>
					<option value="<?php echo esc_attr( (string) $option['id'] ); ?>"><?php echo esc_html( $option['label'] ); ?></option>
				<?php endforeach; ?>
			</select>
		</label>
		<?php
	}

	/**
	 * Render the bulk edit tab content.
	 */
	public static function render_tab() {
		$brand_tax  = EPT_Bulk_Edit_API::brand_taxonomy();
		$attributes = EPT_Bulk_Edit_API::attribute_taxonomies();
		$brands     = $brand_tax ? self::term_options( $brand_tax ) : array();
		$categories = self::term_options( 'product_cat', true );
		$decimals   = function_exists( 'wc_get_price_decimals' ) ? (int) wc_get_price_decimals() : 0;
		?>
		<div class="ept-be-app" id="ept-be-app">
			<form class="ept-card ept-be-filters" id="ept-be-filters" autocomplete="off">
				<h2>فیلتر محصولات</h2>
				<div class="ept-grid ept-be-filter-grid">
					<label class="ept-be-filter-field">
						<span>جستجو (نام یا SKU)</span>
						<input type="search" name="search" id="ept-be-search" placeholder="مثلاً شیرآلات یا کد کالا">
					</label>
					<label class="ept-be-filter-field">
						<span>نوع محصول</span>
						<select name="type" id="ept-be-type">
							<option value="">همه</option>
							<option value="simple">ساده</option>
							<option value="variable">متغیر</option>
						</select>
					</label>
					<label class="ept-be-filter-field">
						<span>وضعیت</span>
						<select name="status" id="ept-be-status">
							<option value="publish">منتشرشده</option>
							<option value="draft">پیش‌نویس</option>
							<option value="any">همه</option>
						</select>
					</label>
					<?php self::render_select( 'brand', 'برند', $brands, 'همه برندها' ); ?>
					<?php self::render_select( 'category', 'دسته‌بندی', $categories, 'همه دسته‌ها' ); ?>
					<?php
					foreach ( $attributes as $taxonomy => $label ) {
						$options = self::term_options( $taxonomy );
						if ( empty( $options ) ) {
							continue;
						}
						self::render_select( 'attr[' . $taxonomy . ']', $label, $options, 'همه ' . $label );
					}
					?>
				</div>
				<div class="ept-be-filter-actions">
					<button type="submit" class="button button-primary">نمایش محصولات</button>
					<button type="button" class="button" id="ept-be-filter-reset">پاک کردن فیلترها</button>
				</div>
			</form>

			<div class="ept-card ept-be-toolbar">
				<div class="ept-be-bulk">
					<strong>عملیات همگانی (فقط همین صفحه):</strong>
					<label>
						<span>روی</span>
						<select id="ept-be-bulk-target">
							<option value="all">همهٔ ردیف‌های این صفحه</option>
							<option value="selected">فقط ردیف‌های تیک‌خورده</option>
						</select>
					</label>
					<label>
						<span>ستون</span>
						<select id="ept-be-bulk-field">
							<option value="site_regular">قیمت سایت (عادی)</option>
							<option value="site_sale">قیمت سایت (تخفیف)</option>
							<option value="cash_regular">نقدی عادی</option>
							<option value="cash_sale">نقدی تخفیف</option>
							<option value="credit_regular">اعتباری عادی</option>
							<option value="credit_sale">اعتباری تخفیف</option>
							<option value="installment_regular">اقساطی عادی</option>
							<option value="installment_sale">اقساطی تخفیف</option>
						</select>
					</label>
					<label>
						<span>عملیات</span>
						<select id="ept-be-bulk-op">
							<option value="set">تنظیم مقدار ثابت</option>
							<option value="increase">افزایش درصدی</option>
							<option value="decrease">کاهش درصدی</option>
							<option value="discount">تخفیف X٪ از قیمت عادی</option>
							<option value="clear">پاک کردن (خالی)</option>
						</select>
					</label>
					<label id="ept-be-bulk-amount-wrap">
						<span>مقدار / درصد</span>
						<input type="text" id="ept-be-bulk-amount" dir="ltr" inputmode="decimal" placeholder="مثلاً 10">
					</label>
					<button type="button" class="button" id="ept-be-bulk-apply">اعمال به جدول</button>
				</div>
				<div class="ept-be-savebar">
					<span id="ept-be-unsaved" class="ept-be-unsaved">بدون تغییر ذخیره‌نشده</span>
					<button type="button" class="button button-primary ept-be-save" id="ept-be-save" disabled>ذخیره تغییرات</button>
				</div>
			</div>

			<div class="ept-be-notice" id="ept-be-notice" aria-live="polite"></div>

			<div class="ept-card ept-be-results">
				<div class="ept-be-meta" id="ept-be-meta"></div>
				<div class="ept-be-table-wrap">
					<table class="widefat striped ept-be-table" id="ept-be-table">
						<thead>
							<tr>
								<th class="ept-be-col-check"><input type="checkbox" id="ept-be-check-all" title="انتخاب همهٔ این صفحه"></th>
								<th>محصول / تنوع</th>
								<th>SKU</th>
								<th>سایت عادی</th>
								<th>سایت تخفیف</th>
								<th>نقدی عادی</th>
								<th>نقدی تخفیف</th>
								<th>اعتباری عادی</th>
								<th>اعتباری تخفیف</th>
								<th>اقساطی عادی</th>
								<th>اقساطی تخفیف</th>
								<th>تخفیف</th>
								<th>آخرین به‌روزرسانی</th>
								<th>وضعیت</th>
							</tr>
						</thead>
						<tbody id="ept-be-tbody">
							<tr><td colspan="14" class="ept-be-empty">در حال بارگذاری…</td></tr>
						</tbody>
					</table>
				</div>
				<div class="ept-be-pagination" id="ept-be-pagination"></div>
			</div>

			<p class="ept-help ept-be-hint">
				تغییرات فقط با دکمهٔ «ذخیره تغییرات» ذخیره می‌شوند و فقط سلول‌های تغییرکرده به سرور ارسال می‌شوند.
				سلول‌های تغییرکرده با رنگ زرد مشخص می‌شوند. عملیات همگانی فقط روی ردیف‌های همین صفحه اعمال می‌شود؛ برای صفحهٔ بعد، صفحه را عوض کنید.
				<?php if ( $decimals > 0 ) : ?>
					تعداد اعشار قیمت‌ها: <?php echo esc_html( (string) $decimals ); ?>
				<?php endif; ?>
			</p>
		</div>
		<?php
	}
}

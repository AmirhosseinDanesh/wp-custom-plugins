<?php
/**
 * Product editor: table membership, QR link and price fields.
 *
 * @package EyvanPriceTable
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class EPT_Admin {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_filter( 'woocommerce_product_data_tabs', array( __CLASS__, 'tab' ) );
		add_action( 'woocommerce_product_data_panels', array( __CLASS__, 'panel' ) );
		add_action( 'woocommerce_process_product_meta', array( __CLASS__, 'save' ) );
		add_action( 'woocommerce_variation_options_pricing', array( __CLASS__, 'variation_fields' ), 10, 3 );
		add_action( 'woocommerce_save_product_variation', array( __CLASS__, 'save_variation' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_notices', array( __CLASS__, 'render_notices' ) );
	}

	/**
	 * Product data tab.
	 *
	 * @param array $tabs Tabs.
	 * @return array
	 */
	public static function tab( $tabs ) {
		$tabs['ept_price_table'] = array(
			'label'    => 'جدول قیمت',
			'target'   => 'ept_price_table_panel',
			'class'    => array(),
			'priority' => 80,
		);
		return $tabs;
	}

	/**
	 * Panel markup.
	 */
	public static function panel() {
		global $post;
		if ( ! $post ) {
			return;
		}
		$product = wc_get_product( $post->ID );
		$ids     = get_post_meta( $post->ID, EPT_META_ITEMS, true );
		if ( ! is_array( $ids ) ) {
			$ids = array();
		}
		$qr = EPT_Prices::qr_url( $post->ID );
		?>
		<div id="ept_price_table_panel" class="panel woocommerce_options_panel ept-product-panel">
			<?php self::render_prices_section( $post->ID, $product ); ?>
			<div class="options_group">
				<p class="form-field">
					<label>لینک QR</label>
					<input type="text" class="ept-qr-url" dir="ltr" readonly value="<?php echo esc_attr( $qr ); ?>">
					<button type="button" class="button ept-copy-qr">کپی لینک</button>
				</p>
				<div class="ept-qr-box" data-product-id="<?php echo esc_attr( $post->ID ); ?>" data-product-title="<?php echo esc_attr( get_the_title( $post ) ); ?>">
					<div class="ept-qr-preview" id="ept-qr-preview"></div>
					<div class="ept-qr-actions">
						<button type="button" class="button button-primary ept-download-qr">دانلود QR</button>
						<button type="button" class="button ept-print-qr">چاپ QR</button>
					</div>
					<p class="ept-panel-help">QR همین محصول اینجاست. می‌توانید دانلود کنید، چاپ کنید یا از همین صفحه اسکرین‌شات بگیرید. با اسکن، صفحهٔ مستقل <code dir="ltr">/pt/{slug}/</code> باز می‌شود و جدول قیمت بدون نمایش صفحهٔ محصول دیده می‌شود.</p>
				</div>
				<p class="ept-panel-help">محصول را جستجو کنید و روی نتیجه بزنید. لیست بسته نمی‌شود و می‌توانید محصول بعدی را هم انتخاب کنید. هر محصول به صورت برچسب اضافه می‌شود. برای تغییر ترتیب، برچسب‌ها را بکشید. اگر چیزی انتخاب نشود، جدول فقط قیمت همین محصول را نشان می‌دهد.</p>
				<p class="form-field ept-picker-field">
					<label for="ept_add_product">محصولات جدول</label>
					<select id="ept_add_product" class="ept-product-search" name="ept_table_items[]" multiple="multiple" style="width: 100%;" data-placeholder="جستجو و انتخاب محصول">
						<?php foreach ( $ids as $id ) : ?>
							<?php
							$item = wc_get_product( $id );
							if ( ! $item ) {
								continue;
							}
							?>
							<option value="<?php echo esc_attr( $id ); ?>" selected="selected"><?php echo esc_html( $item->get_formatted_name() ); ?></option>
						<?php endforeach; ?>
					</select>
				</p>
			</div>
		</div>
		<?php
	}

	/**
	 * Price section inside the "جدول قیمت" tab.
	 *
	 * @param int        $post_id Product ID.
	 * @param WC_Product $product Product object.
	 */
	private static function render_prices_section( $post_id, $product ) {
		if ( $product && $product->is_type( 'variable' ) ) {
			$children = $product->get_children();
			?>
			<div class="options_group ept-prices-group">
				<p class="form-field ept-prices-note">
					<label>قیمت‌های جدول ایوان</label>
					<span>برای محصول متغیر، قیمت‌ها روی هر تنوع ذخیره می‌شوند. قیمت سایت از فیلدهای ووکامرس و قیمت‌های نقدی، اعتباری و اقساطی از متای افزونه خوانده می‌شوند. برای ویرایش، تب «تنوع‌ها» را باز کنید. مقادیر فعلی:</span>
				</p>
				<?php if ( empty( $children ) ) : ?>
					<p class="ept-panel-help">هنوز تنوعی برای این محصول ساخته نشده است.</p>
				<?php else : ?>
					<div class="ept-variations-table-wrap">
						<table class="widefat striped ept-variations-table">
							<thead>
								<tr>
									<th>تنوع</th>
									<th>SKU</th>
									<th>سایت عادی</th>
									<th>سایت تخفیف</th>
									<th>نقدی عادی</th>
									<th>نقدی تخفیف</th>
									<th>اعتباری عادی</th>
									<th>اعتباری تخفیف</th>
									<th>اقساطی عادی</th>
									<th>اقساطی تخفیف</th>
									<th>آخرین به‌روزرسانی</th>
								</tr>
							</thead>
							<tbody>
								<?php foreach ( $children as $child_id ) : ?>
									<?php
									$variation = wc_get_product( $child_id );
									if ( ! $variation ) {
										continue;
									}
									$child_id   = $variation->get_id();
									$attributes = wc_get_formatted_variation( $variation, true, false, false );
									$name       = trim( wp_strip_all_tags( (string) $attributes ) );
									if ( '' === $name ) {
										$name = $variation->get_name();
									}
									?>
									<tr>
										<td><strong><?php echo esc_html( $name ); ?></strong><br><span class="ept-muted">#<?php echo esc_html( (string) $child_id ); ?></span></td>
										<td dir="ltr"><?php echo esc_html( (string) $variation->get_sku() ); ?></td>
										<td><?php echo esc_html( self::format_meta_price( $variation->get_regular_price( 'edit' ) ) ); ?></td>
										<td><?php echo esc_html( self::format_meta_price( $variation->get_sale_price( 'edit' ) ) ); ?></td>
										<td><?php echo esc_html( self::format_meta_price( get_post_meta( $child_id, EPT_META_CASH_REGULAR, true ) ) ); ?></td>
										<td><?php echo esc_html( self::format_meta_price( get_post_meta( $child_id, EPT_META_CASH_SALE, true ) ) ); ?></td>
										<td><?php echo esc_html( self::format_meta_price( get_post_meta( $child_id, EPT_META_CREDIT_REGULAR, true ) ) ); ?></td>
										<td><?php echo esc_html( self::format_meta_price( get_post_meta( $child_id, EPT_META_CREDIT_SALE, true ) ) ); ?></td>
										<td><?php echo esc_html( self::format_meta_price( get_post_meta( $child_id, EPT_META_INSTALLMENT_REGULAR, true ) ) ); ?></td>
										<td><?php echo esc_html( self::format_meta_price( get_post_meta( $child_id, EPT_META_INSTALLMENT_SALE, true ) ) ); ?></td>
										<td class="ept-sync-cell"><?php echo esc_html( self::sync_label( $child_id ) ); ?></td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					</div>
				<?php endif; ?>
			</div>
			<?php
			return;
		}

		$cash_regular        = (string) get_post_meta( $post_id, EPT_META_CASH_REGULAR, true );
		$cash_sale           = (string) get_post_meta( $post_id, EPT_META_CASH_SALE, true );
		$credit_regular      = (string) get_post_meta( $post_id, EPT_META_CREDIT_REGULAR, true );
		$credit_sale         = (string) get_post_meta( $post_id, EPT_META_CREDIT_SALE, true );
		$installment_regular = (string) get_post_meta( $post_id, EPT_META_INSTALLMENT_REGULAR, true );
		$installment_sale    = (string) get_post_meta( $post_id, EPT_META_INSTALLMENT_SALE, true );
		?>
		<div class="options_group ept-prices-group">
			<p class="form-field ept-prices-note">
				<label>قیمت‌های جدول ایوان</label>
				<span>قیمت اصلی/حراج محصول در تب عمومی ووکامرس تنظیم می‌شود. قیمت نقدی، اعتباری و اقساطی این بخش مستقل‌اند و فقط در جدول نمایش داده می‌شوند؛ قیمت تخفیفی هر جفت باید از قیمت عادی کمتر باشد.</span>
			</p>
			<?php
			self::price_field( 'ept_prices[cash_regular]', 'قیمت نقدی (عادی)', $cash_regular, 'مثلاً 1200000' );
			self::price_field( 'ept_prices[cash_sale]', 'قیمت نقدی (تخفیف)', $cash_sale, 'اختیاری' );
			self::price_field( 'ept_prices[credit_regular]', 'قیمت اعتباری (عادی)', $credit_regular, 'مثلاً 1200000' );
			self::price_field( 'ept_prices[credit_sale]', 'قیمت اعتباری (تخفیف)', $credit_sale, 'اختیاری' );
			self::price_field( 'ept_prices[installment_regular]', 'قیمت اقساطی (عادی)', $installment_regular, 'مثلاً 1350000' );
			self::price_field( 'ept_prices[installment_sale]', 'قیمت اقساطی (تخفیف)', $installment_sale, 'اختیاری' );
			?>
			<p class="form-field ept-prices-sync">
				<label>آخرین به‌روزرسانی</label>
				<span><?php echo esc_html( self::sync_label( $post_id ) ); ?></span>
			</p>
		</div>
		<?php
	}

	/**
	 * One price input in the product panel.
	 *
	 * @param string $name        Input name.
	 * @param string $label       Label.
	 * @param string $value       Current value.
	 * @param string $placeholder Placeholder.
	 */
	private static function price_field( $name, $label, $value, $placeholder ) {
		$id = 'ept_' . sanitize_key( str_replace( array( '[', ']' ), '_', $name ) );
		?>
		<p class="form-field ept-price-field">
			<label for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $label ); ?></label>
			<input type="text" class="short wc_input_price ept-price-input" dir="ltr" inputmode="decimal" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( $value ); ?>" placeholder="<?php echo esc_attr( $placeholder ); ?>">
		</p>
		<?php
	}

	/**
	 * Price fields inside each variation pricing panel.
	 *
	 * @param int     $loop           Variation loop index.
	 * @param array   $variation_data Variation data.
	 * @param WP_Post $variation      Variation post object.
	 */
	public static function variation_fields( $loop, $variation_data, $variation ) {
		$variation_id = 0;
		if ( is_object( $variation ) && isset( $variation->ID ) ) {
			$variation_id = (int) $variation->ID;
		} elseif ( is_array( $variation ) && isset( $variation['ID'] ) ) {
			$variation_id = (int) $variation['ID'];
		} elseif ( is_numeric( $variation ) ) {
			$variation_id = (int) $variation;
		}

		$cash_regular        = $variation_id ? (string) get_post_meta( $variation_id, EPT_META_CASH_REGULAR, true ) : '';
		$cash_sale           = $variation_id ? (string) get_post_meta( $variation_id, EPT_META_CASH_SALE, true ) : '';
		$credit_regular      = $variation_id ? (string) get_post_meta( $variation_id, EPT_META_CREDIT_REGULAR, true ) : '';
		$credit_sale         = $variation_id ? (string) get_post_meta( $variation_id, EPT_META_CREDIT_SALE, true ) : '';
		$installment_regular = $variation_id ? (string) get_post_meta( $variation_id, EPT_META_INSTALLMENT_REGULAR, true ) : '';
		$installment_sale    = $variation_id ? (string) get_post_meta( $variation_id, EPT_META_INSTALLMENT_SALE, true ) : '';
		$loop                = (int) $loop;
		?>
		<div class="ept-variation-prices">
			<p class="form-row form-row-first ept-variation-price-field">
				<label>قیمت نقدی (عادی)</label>
				<input type="text" class="short wc_input_price" dir="ltr" inputmode="decimal" name="ept_variation_prices[<?php echo esc_attr( (string) $loop ); ?>][cash_regular]" value="<?php echo esc_attr( $cash_regular ); ?>" placeholder="اختیاری">
			</p>
			<p class="form-row form-row-last ept-variation-price-field">
				<label>قیمت نقدی (تخفیف)</label>
				<input type="text" class="short wc_input_price" dir="ltr" inputmode="decimal" name="ept_variation_prices[<?php echo esc_attr( (string) $loop ); ?>][cash_sale]" value="<?php echo esc_attr( $cash_sale ); ?>" placeholder="اختیاری">
			</p>
			<p class="form-row form-row-first ept-variation-price-field">
				<label>قیمت اعتباری (عادی)</label>
				<input type="text" class="short wc_input_price" dir="ltr" inputmode="decimal" name="ept_variation_prices[<?php echo esc_attr( (string) $loop ); ?>][credit_regular]" value="<?php echo esc_attr( $credit_regular ); ?>" placeholder="اختیاری">
			</p>
			<p class="form-row form-row-last ept-variation-price-field">
				<label>قیمت اعتباری (تخفیف)</label>
				<input type="text" class="short wc_input_price" dir="ltr" inputmode="decimal" name="ept_variation_prices[<?php echo esc_attr( (string) $loop ); ?>][credit_sale]" value="<?php echo esc_attr( $credit_sale ); ?>" placeholder="اختیاری">
			</p>
			<p class="form-row form-row-first ept-variation-price-field">
				<label>قیمت اقساطی (عادی)</label>
				<input type="text" class="short wc_input_price" dir="ltr" inputmode="decimal" name="ept_variation_prices[<?php echo esc_attr( (string) $loop ); ?>][installment_regular]" value="<?php echo esc_attr( $installment_regular ); ?>" placeholder="اختیاری">
			</p>
			<p class="form-row form-row-last ept-variation-price-field">
				<label>قیمت اقساطی (تخفیف)</label>
				<input type="text" class="short wc_input_price" dir="ltr" inputmode="decimal" name="ept_variation_prices[<?php echo esc_attr( (string) $loop ); ?>][installment_sale]" value="<?php echo esc_attr( $installment_sale ); ?>" placeholder="اختیاری">
			</p>
			<p class="form-row form-row-full ept-variation-sync"><?php echo esc_html( self::sync_label( $variation_id ) ); ?></p>
		</div>
		<?php
	}

	/**
	 * Save selected product IDs and simple product prices.
	 *
	 * @param int $product_id Product ID.
	 */
	public static function save( $product_id ) {
		if ( ! current_user_can( 'edit_product', $product_id ) && ! current_user_can( 'edit_products' ) ) {
			return;
		}

		$ids = array();
		if ( isset( $_POST['ept_table_items'] ) && is_array( $_POST['ept_table_items'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			foreach ( wp_unslash( $_POST['ept_table_items'] ) as $id ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
				$id = absint( $id );
				if ( $id && ! in_array( $id, $ids, true ) ) {
					$ids[] = $id;
				}
			}
		}
		update_post_meta( $product_id, EPT_META_ITEMS, $ids );

		$product = wc_get_product( $product_id );
		if ( ! $product || $product->is_type( 'variable' ) ) {
			return;
		}
		if ( ! isset( $_POST['ept_prices'] ) || ! is_array( $_POST['ept_prices'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			return;
		}
		$data = wp_unslash( $_POST['ept_prices'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

		$labels  = array(
			'cash'        => 'نقدی',
			'credit'      => 'اعتباری',
			'installment' => 'اقساطی',
		);
		$changed = false;
		foreach ( $labels as $type => $label ) {
			$reg_raw  = isset( $data[ $type . '_regular' ] ) ? $data[ $type . '_regular' ] : '';
			$sale_raw = isset( $data[ $type . '_sale' ] ) ? $data[ $type . '_sale' ] : '';
			$result   = EPT_Prices::validate_pair_inputs( $reg_raw, $sale_raw );
			if ( null !== $result['error'] ) {
				self::push_notice( 'قیمت ' . $label . ': ' . $result['error'], 'error' );
				continue;
			}
			if ( EPT_Prices::save_stored_pair( $product_id, $type, $result['regular'], $result['sale'] ) ) {
				$changed = true;
			}
		}

		if ( $changed ) {
			EPT_Prices::touch_updated( $product_id, 'manual' );
			clean_post_cache( $product_id );
			if ( function_exists( 'wc_delete_product_transients' ) ) {
				wc_delete_product_transients( $product_id );
			}
		}
	}

	/**
	 * Save variation prices.
	 *
	 * @param int $variation_id Variation ID.
	 * @param int $loop         Variation loop index.
	 */
	public static function save_variation( $variation_id, $loop ) {
		$variation_id = absint( $variation_id );
		$loop         = (int) $loop;
		if ( ! $variation_id || ( ! current_user_can( 'edit_product', $variation_id ) && ! current_user_can( 'edit_products' ) ) ) {
			return;
		}
		if ( ! isset( $_POST['ept_variation_prices'][ $loop ] ) || ! is_array( $_POST['ept_variation_prices'][ $loop ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			return;
		}
		$data = wp_unslash( $_POST['ept_variation_prices'][ $loop ] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

		$labels  = array(
			'cash'        => 'نقدی',
			'credit'      => 'اعتباری',
			'installment' => 'اقساطی',
		);
		$changed = false;
		foreach ( $labels as $type => $label ) {
			$reg_raw  = isset( $data[ $type . '_regular' ] ) ? $data[ $type . '_regular' ] : '';
			$sale_raw = isset( $data[ $type . '_sale' ] ) ? $data[ $type . '_sale' ] : '';
			$result   = EPT_Prices::validate_pair_inputs( $reg_raw, $sale_raw );
			if ( null !== $result['error'] ) {
				self::push_notice( 'تنوع #' . $variation_id . ' — قیمت ' . $label . ': ' . $result['error'], 'error' );
				continue;
			}
			if ( EPT_Prices::save_stored_pair( $variation_id, $type, $result['regular'], $result['sale'] ) ) {
				$changed = true;
			}
		}

		$parent_id = (int) wp_get_post_parent_id( $variation_id );
		if ( $changed ) {
			EPT_Prices::touch_updated( $variation_id, 'manual' );
			clean_post_cache( $variation_id );
		}
		if ( $parent_id ) {
			clean_post_cache( $parent_id );
			if ( function_exists( 'wc_delete_product_transients' ) ) {
				wc_delete_product_transients( $parent_id );
			}
			EPT_Prices::refresh_variable_summary( $parent_id );
		}
	}

	/**
	 * Queue an admin notice for the current user.
	 *
	 * @param string $message Message.
	 * @param string $type    Notice type.
	 */
	private static function push_notice( $message, $type = 'error' ) {
		$key     = 'ept_admin_notices_' . get_current_user_id();
		$notices = get_transient( $key );
		if ( ! is_array( $notices ) ) {
			$notices = array();
		}
		$notices[] = array(
			'message' => (string) $message,
			'type'    => ( 'success' === $type ) ? 'success' : 'error',
		);
		set_transient( $key, $notices, 120 );
	}

	/**
	 * Print queued admin notices.
	 */
	public static function render_notices() {
		if ( ! is_admin() || ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		$key     = 'ept_admin_notices_' . get_current_user_id();
		$notices = get_transient( $key );
		if ( ! is_array( $notices ) || empty( $notices ) ) {
			return;
		}
		delete_transient( $key );
		foreach ( $notices as $notice ) {
			$type = ( isset( $notice['type'] ) && 'success' === $notice['type'] ) ? 'success' : 'error';
			echo '<div class="notice notice-' . esc_attr( $type ) . ' is-dismissible"><p>' . esc_html( isset( $notice['message'] ) ? $notice['message'] : '' ) . '</p></div>';
		}
	}

	/**
	 * Format a stored meta price for the admin table.
	 *
	 * @param mixed $raw Raw meta.
	 * @return string
	 */
	private static function format_meta_price( $raw ) {
		$value = EPT_Prices::to_float( $raw );
		if ( null === $value || $value <= 0 ) {
			return '—';
		}
		return EPT_Prices::format_price( $value );
	}

	/**
	 * Human readable last update label.
	 *
	 * @param int $post_id Post ID.
	 * @return string
	 */
	private static function sync_label( $post_id ) {
		if ( ! $post_id ) {
			return 'هنوز به‌روزرسانی نشده است.';
		}
		$updated = (string) get_post_meta( $post_id, EPT_META_UPDATED_AT, true );
		if ( '' === $updated ) {
			return 'هنوز به‌روزرسانی نشده است.';
		}
		$source = (string) get_post_meta( $post_id, EPT_META_SOURCE, true );
		$ts     = strtotime( $updated );
		$when   = '';
		if ( $ts ) {
			$when = function_exists( 'wp_date' ) ? wp_date( 'Y/m/d H:i', $ts ) : date_i18n( 'Y/m/d H:i', $ts );
		}
		$source_label = ( '' === $source || 'manual' === $source ) ? 'ویرایش دستی' : $source;
		return 'آخرین به‌روزرسانی: ' . $when . ' — منبع: ' . $source_label;
	}

	/**
	 * Admin assets on product edit and settings.
	 *
	 * @param string $hook Current screen.
	 */
	public static function assets( $hook ) {
		$screen      = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$is_product  = $screen && 'product' === $screen->id;
		$is_settings = ( 'woocommerce_page_eyvan-price-table' === $hook );

		if ( ! $is_product && ! $is_settings ) {
			return;
		}

		wp_enqueue_style( 'ept-admin', EPT_URL . 'assets/css/admin.css', array(), EPT_VERSION );

		if ( $is_product ) {
			wp_enqueue_script( 'wc-enhanced-select' );
			wp_enqueue_script( 'jquery-ui-sortable' );
			wp_enqueue_script( 'ept-qrcode', EPT_URL . 'assets/js/qrcode.js', array(), '2.0.4', true );
			wp_enqueue_script( 'ept-qrcode-utf8', EPT_URL . 'assets/js/qrcode-utf8.js', array( 'ept-qrcode' ), '2.0.4', true );
			wp_enqueue_script( 'ept-admin', EPT_URL . 'assets/js/admin.js', array( 'jquery', 'jquery-ui-sortable', 'wc-enhanced-select', 'ept-qrcode-utf8' ), EPT_VERSION, true );
		}
	}
}

<?php
/**
 * Product editor: choose which products appear in the table.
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
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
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
		$ids = get_post_meta( $post->ID, EPT_META_ITEMS, true );
		if ( ! is_array( $ids ) ) {
			$ids = array();
		}
		$qr = EPT_Prices::qr_url( $post->ID );
		?>
		<div id="ept_price_table_panel" class="panel woocommerce_options_panel ept-product-panel">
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
					<p class="ept-panel-help">QR همین محصول اینجاست. می‌توانید دانلود کنید، چاپ کنید یا از همین صفحه اسکرین‌شات بگیرید. با اسکن، صفحه محصول باز می‌شود و جدول قیمت به صورت پاپ‌آپ دیده می‌شود.</p>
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
	 * Save selected product IDs.
	 *
	 * @param int $product_id Product ID.
	 */
	public static function save( $product_id ) {
		if ( ! current_user_can( 'edit_product', $product_id ) ) {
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
	}

	/**
	 * Admin assets on product edit and settings.
	 *
	 * @param string $hook Current screen.
	 */
	public static function assets( $hook ) {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$is_product = $screen && 'product' === $screen->id;
		$is_settings = ( 'woocommerce_page_eyvan-price-table' === $hook );

		if ( ! $is_product && ! $is_settings ) {
			return;
		}

		wp_enqueue_style( 'ept-admin', EPT_URL . 'assets/css/admin.css', array(), EPT_VERSION );

		if ( $is_settings ) {
			wp_enqueue_script( 'ept-admin', EPT_URL . 'assets/js/admin.js', array(), EPT_VERSION, true );
		}

		if ( $is_product ) {
			wp_enqueue_script( 'wc-enhanced-select' );
			wp_enqueue_script( 'jquery-ui-sortable' );
			wp_enqueue_script( 'ept-qrcode', EPT_URL . 'assets/js/qrcode.js', array(), '2.0.4', true );
			wp_enqueue_script( 'ept-qrcode-utf8', EPT_URL . 'assets/js/qrcode-utf8.js', array( 'ept-qrcode' ), '2.0.4', true );
			wp_enqueue_script( 'ept-admin', EPT_URL . 'assets/js/admin.js', array( 'jquery', 'jquery-ui-sortable', 'wc-enhanced-select', 'ept-qrcode-utf8' ), EPT_VERSION, true );
		}
	}
}

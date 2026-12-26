<?php
/**
 * Plugin settings: table display, QR link and connection info.
 *
 * @package EyvanPriceTable
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class EPT_Settings {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( EPT_FILE ), array( __CLASS__, 'action_link' ) );
	}

	/**
	 * Defaults.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'url_param'    => 'price_table',
			'url_value'    => '1',
			'modal_title'  => 'لیست قیمت محصولات ما',
			'footer_note'  => 'قیمت‌ها به تومان است و مطابق آخرین به‌روزرسانی فروشگاه نمایش داده می‌شود.',
			'button_text'  => 'جدول قیمت',
			'auto_button'  => '1',
			'show_set_row' => '0',
			'logo_url'     => 'https://haypera1.com/wp-content/uploads/2022/05/logo-1-1.png',
		);
	}

	/**
	 * Remove legacy percentage settings from stored option (2.0.0).
	 */
	public static function maybe_upgrade() {
		$saved = get_option( EPT_OPTION, null );
		if ( ! is_array( $saved ) ) {
			return;
		}
		$legacy  = array( 'credit_percent', 'installment_percent', 'round_to' );
		$changed = false;
		foreach ( $legacy as $key ) {
			if ( array_key_exists( $key, $saved ) ) {
				unset( $saved[ $key ] );
				$changed = true;
			}
		}
		if ( $changed ) {
			update_option( EPT_OPTION, $saved );
		}
	}

	/**
	 * Merged settings.
	 *
	 * @return array
	 */
	public static function all() {
		$saved = get_option( EPT_OPTION, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}
		return wp_parse_args( $saved, self::defaults() );
	}

	/**
	 * One setting.
	 *
	 * @param string $key Setting key.
	 * @return mixed
	 */
	public static function get( $key ) {
		$all = self::all();
		return isset( $all[ $key ] ) ? $all[ $key ] : null;
	}

	/**
	 * Settings page under WooCommerce.
	 */
	public static function menu() {
		add_submenu_page(
			'woocommerce',
			'جدول قیمت ایوان',
			'جدول قیمت',
			'manage_woocommerce',
			'eyvan-price-table',
			array( __CLASS__, 'render_page' )
		);
	}

	/**
	 * Register the option and sanitizer.
	 */
	public static function register() {
		register_setting(
			'ept_settings_group',
			EPT_OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize' ),
				'default'           => self::defaults(),
			)
		);
	}

	/**
	 * Sanitize settings.
	 *
	 * @param mixed $input Raw input.
	 * @return array
	 */
	public static function sanitize( $input ) {
		$defaults = self::defaults();
		$input    = is_array( $input ) ? $input : array();
		$out      = $defaults;

		$param            = isset( $input['url_param'] ) ? sanitize_key( $input['url_param'] ) : 'price_table';
		$out['url_param'] = $param ? $param : 'price_table';

		$value            = isset( $input['url_value'] ) ? sanitize_text_field( $input['url_value'] ) : '1';
		$out['url_value'] = '' !== $value ? $value : '1';

		$out['modal_title'] = isset( $input['modal_title'] ) ? sanitize_text_field( $input['modal_title'] ) : $defaults['modal_title'];
		$out['footer_note'] = isset( $input['footer_note'] ) ? sanitize_textarea_field( $input['footer_note'] ) : $defaults['footer_note'];
		$out['button_text'] = isset( $input['button_text'] ) ? sanitize_text_field( $input['button_text'] ) : $defaults['button_text'];
		$out['auto_button'] = empty( $input['auto_button'] ) ? '0' : '1';
		$out['show_set_row'] = empty( $input['show_set_row'] ) ? '0' : '1';

		$logo            = isset( $input['logo_url'] ) ? esc_url_raw( trim( (string) $input['logo_url'] ) ) : '';
		$out['logo_url'] = $logo ? $logo : $defaults['logo_url'];

		if ( '' === $out['modal_title'] ) {
			$out['modal_title'] = $defaults['modal_title'];
		}
		if ( '' === $out['button_text'] ) {
			$out['button_text'] = $defaults['button_text'];
		}

		return $out;
	}

	/**
	 * Shortcut on the plugins screen.
	 *
	 * @param array $links Existing links.
	 * @return array
	 */
	public static function action_link( $links ) {
		$url = admin_url( 'admin.php?page=eyvan-price-table' );
		array_unshift( $links, '<a href="' . esc_url( $url ) . '">تنظیمات</a>' );
		return $links;
	}

	/**
	 * Settings screen.
	 */
	public static function render_page() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		$s    = self::all();
		$tab  = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'settings'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! in_array( $tab, array( 'settings', 'bulk-edit' ), true ) ) {
			$tab = 'settings';
		}
		$base = admin_url( 'admin.php?page=eyvan-price-table' );
		?>
		<div class="wrap ept-admin" dir="rtl">
			<h1><?php echo 'bulk-edit' === $tab ? 'ویرایش گروهی قیمت' : 'تنظیمات جدول قیمت'; ?></h1>
			<nav class="nav-tab-wrapper ept-tabs" aria-label="بخش‌های افزونه">
				<a href="<?php echo esc_url( $base ); ?>" class="nav-tab <?php echo 'settings' === $tab ? 'nav-tab-active' : ''; ?>">تنظیمات</a>
				<a href="<?php echo esc_url( add_query_arg( 'tab', 'bulk-edit', $base ) ); ?>" class="nav-tab <?php echo 'bulk-edit' === $tab ? 'nav-tab-active' : ''; ?>">ویرایش گروهی قیمت</a>
			</nav>
			<?php
			if ( 'bulk-edit' === $tab ) {
				EPT_Bulk_Edit::render_tab();
				echo '</div>';
				return;
			}
			?>
			<p class="ept-lead">قیمت سایت از فیلدهای قیمت ووکامرس و قیمت‌های نقدی، اعتباری و اقساطی از داده‌های ذخیره‌شده (همگام‌سازی با برنامهٔ اکسل یا ویرایش دستی محصول) خوانده می‌شوند. افزونه هیچ قیمتی را محاسبه نمی‌کند.</p>

			<form method="post" action="options.php" class="ept-settings-form">
				<?php settings_fields( 'ept_settings_group' ); ?>

				<section class="ept-card">
					<h2>نمایش جدول</h2>
					<div class="ept-grid">
						<label class="ept-span-2">
							<span>عنوان جدول</span>
							<input type="text" name="<?php echo esc_attr( EPT_OPTION ); ?>[modal_title]" value="<?php echo esc_attr( $s['modal_title'] ); ?>">
						</label>
						<label>
							<span>متن دکمه</span>
							<input type="text" name="<?php echo esc_attr( EPT_OPTION ); ?>[button_text]" value="<?php echo esc_attr( $s['button_text'] ); ?>">
						</label>
						<label class="ept-span-2">
							<span>متن پایین جدول</span>
							<textarea name="<?php echo esc_attr( EPT_OPTION ); ?>[footer_note]" rows="3"><?php echo esc_textarea( $s['footer_note'] ); ?></textarea>
						</label>
						<label class="ept-span-2">
							<span>آدرس لوگو</span>
							<input type="url" dir="ltr" name="<?php echo esc_attr( EPT_OPTION ); ?>[logo_url]" value="<?php echo esc_attr( $s['logo_url'] ); ?>">
							<small>لوگو روی زمینه روشن نشان داده می‌شود تا متن تیره‌اش خوانا بماند.</small>
						</label>
					</div>
					<label class="ept-check">
						<input type="checkbox" name="<?php echo esc_attr( EPT_OPTION ); ?>[auto_button]" value="1" <?php checked( $s['auto_button'], '1' ); ?>>
						<span>اگر شورت‌کد در صفحه نباشد، دکمه جدول کنار افزودن به سبد نشان داده شود.</span>
					</label>
					<label class="ept-check">
						<input type="checkbox" name="<?php echo esc_attr( EPT_OPTION ); ?>[show_set_row]" value="1" <?php checked( $s['show_set_row'], '1' ); ?>>
						<span>اگر برای ست محصول زیرمجموعه انتخاب شده، خود ست هم یک ردیف جدول باشد.</span>
					</label>
				</section>

				<section class="ept-card">
					<h2>لینک QR</h2>
					<p class="ept-help">لینک QR هر محصول به‌صورت خودکار روی مسیر <code dir="ltr">/pt/{slug}/</code> ساخته می‌شود و جدول قیمت را بدون نمایش صفحهٔ محصول باز می‌کند. در موبایل جدول تمام‌صفحه است و دکمهٔ بستن ندارد.</p>
					<p class="ept-help">پارامترهای زیر فقط برای سازگاری با QRهای چاپ‌شدهٔ قبلی هستند؛ آدرس قدیمی <code dir="ltr">?price_table=1</code> به مسیر جدید ریدایرکت می‌شود.</p>
					<div class="ept-grid">
						<label>
							<span>نام پارامتر قدیمی</span>
							<input type="text" dir="ltr" name="<?php echo esc_attr( EPT_OPTION ); ?>[url_param]" value="<?php echo esc_attr( $s['url_param'] ); ?>">
						</label>
						<label>
							<span>مقدار پارامتر قدیمی</span>
							<input type="text" dir="ltr" name="<?php echo esc_attr( EPT_OPTION ); ?>[url_value]" value="<?php echo esc_attr( $s['url_value'] ); ?>">
						</label>
					</div>
				</section>

				<?php submit_button( 'ذخیره تنظیمات' ); ?>
			</form>

			<section class="ept-card ept-connection-card">
				<h2>اتصال برنامهٔ همگام‌ساز و جت‌انجین</h2>
				<p class="ept-help">برنامهٔ دسکتاپ قیمت‌ها را از طریق مسیرهای زیر و همان کلیدهای REST ووکامرس می‌خواند و می‌نویسد. این افزونه پل ارتباطی سایت و برنامه است و نیازی به کلید جداگانه ندارد.</p>
				<div class="ept-grid">
					<label>
						<span>آدرس REST قیمت‌ها</span>
						<input type="text" dir="ltr" readonly value="<?php echo esc_attr( rest_url( 'wc/v3/ept-prices' ) ); ?>">
					</label>
					<label>
						<span>آدرس وضعیت افزونه</span>
						<input type="text" dir="ltr" readonly value="<?php echo esc_attr( rest_url( 'wc/v3/ept-prices/status' ) ); ?>">
					</label>
					<div class="ept-span-2 ept-meta-keys">
						<span>کلیدهای متای قیمت‌ها (برای جت‌انجین و کدنویسی):</span>
						<ul>
							<li><code dir="ltr">_regular_price</code> و <code dir="ltr">_sale_price</code> — قیمت اصلی عادی/تخفیفی سایت ووکامرس</li>
							<li><code dir="ltr"><?php echo esc_html( EPT_META_CASH_REGULAR ); ?></code> و <code dir="ltr"><?php echo esc_html( EPT_META_CASH_SALE ); ?></code> — قیمت نقدی عادی و تخفیف جدول</li>
							<li><code dir="ltr"><?php echo esc_html( EPT_META_CREDIT_REGULAR ); ?></code> و <code dir="ltr"><?php echo esc_html( EPT_META_CREDIT_SALE ); ?></code> — قیمت اعتباری عادی و تخفیف</li>
							<li><code dir="ltr"><?php echo esc_html( EPT_META_INSTALLMENT_REGULAR ); ?></code> و <code dir="ltr"><?php echo esc_html( EPT_META_INSTALLMENT_SALE ); ?></code> — قیمت اقساطی عادی و تخفیف</li>
							<li><code dir="ltr"><?php echo esc_html( EPT_META_CREDIT_FROM ); ?></code> و <code dir="ltr"><?php echo esc_html( EPT_META_INSTALLMENT_FROM ); ?></code> — خلاصهٔ «از» روی محصول متغیر</li>
						</ul>
						<p class="ept-help">در جت‌انجین از منبع Meta Field با همین کلیدها استفاده کنید. شورت‌کد نمایش قیمت: <code dir="ltr">[ept_price type="credit" id="0" label="yes"]</code> (نوع‌ها: site، cash، credit، installment). تابع کمکی: <code dir="ltr">ept_get_prices( $product_id )</code></p>
					</div>
				</div>
			</section>
		</div>
		<?php
	}
}

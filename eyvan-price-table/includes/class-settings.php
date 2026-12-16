<?php
/**
 * Plugin settings. Percentages and later options live here.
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
	 * Defaults. Percentages stay empty until the store sets them.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'credit_percent'      => '',
			'installment_percent' => '',
			'round_to'            => '1',
			'url_param'           => 'price_table',
			'url_value'           => '1',
			'modal_title'         => 'لیست قیمت محصولات ما',
			'footer_note'         => 'قیمت‌ها به تومان است و مطابق آخرین به‌روزرسانی فروشگاه نمایش داده می‌شود.',
			'button_text'         => 'جدول قیمت',
			'auto_button'         => '1',
			'show_set_row'        => '0',
			'logo_url'            => 'https://haypera1.com/wp-content/uploads/2022/05/logo-1-1.png',
		);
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
	 * Whether both percentages are filled.
	 *
	 * @return bool
	 */
	public static function percentages_ready() {
		$credit = self::get( 'credit_percent' );
		$inst   = self::get( 'installment_percent' );
		return '' !== $credit && null !== $credit && is_numeric( $credit )
			&& '' !== $inst && null !== $inst && is_numeric( $inst );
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
	 * Sanitize settings. New fields can be added here later.
	 *
	 * @param mixed $input Raw input.
	 * @return array
	 */
	public static function sanitize( $input ) {
		$defaults = self::defaults();
		$input    = is_array( $input ) ? $input : array();
		$out      = $defaults;

		$out['credit_percent']      = self::sanitize_percent( isset( $input['credit_percent'] ) ? $input['credit_percent'] : '' );
		$out['installment_percent'] = self::sanitize_percent( isset( $input['installment_percent'] ) ? $input['installment_percent'] : '' );

		$round = isset( $input['round_to'] ) ? (string) $input['round_to'] : '1';
		$out['round_to'] = in_array( $round, array( '1', '100', '1000', '10000' ), true ) ? $round : '1';

		$param = isset( $input['url_param'] ) ? sanitize_key( $input['url_param'] ) : 'price_table';
		$out['url_param'] = $param ? $param : 'price_table';

		$value = isset( $input['url_value'] ) ? sanitize_text_field( $input['url_value'] ) : '1';
		$out['url_value'] = '' !== $value ? $value : '1';

		$out['modal_title'] = isset( $input['modal_title'] ) ? sanitize_text_field( $input['modal_title'] ) : $defaults['modal_title'];
		$out['footer_note'] = isset( $input['footer_note'] ) ? sanitize_textarea_field( $input['footer_note'] ) : $defaults['footer_note'];
		$out['button_text'] = isset( $input['button_text'] ) ? sanitize_text_field( $input['button_text'] ) : $defaults['button_text'];
		$out['auto_button'] = empty( $input['auto_button'] ) ? '0' : '1';
		$out['show_set_row'] = empty( $input['show_set_row'] ) ? '0' : '1';

		$logo = isset( $input['logo_url'] ) ? esc_url_raw( trim( (string) $input['logo_url'] ) ) : '';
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
	 * Percent may be empty, or a number from 0 to 1000.
	 *
	 * @param mixed $value Raw percent.
	 * @return string
	 */
	private static function sanitize_percent( $value ) {
		$value = is_string( $value ) || is_numeric( $value ) ? trim( (string) $value ) : '';
		$value = str_replace( array( '٪', '%', ',', '،' ), array( '', '', '.', '.' ), $value );
		$value = strtr(
			$value,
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
			)
		);
		if ( '' === $value || ! is_numeric( $value ) ) {
			return '';
		}
		$number = (float) $value;
		if ( $number < 0 ) {
			$number = 0;
		}
		if ( $number > 1000 ) {
			$number = 1000;
		}
		return (string) $number;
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
		$s = self::all();
		?>
		<div class="wrap ept-admin" dir="rtl">
			<h1>تنظیمات جدول قیمت</h1>
			<p class="ept-lead">درصد قیمت اعتباری و اقساطی فقط از همین صفحه خوانده می‌شود. جدول، قیمت نقدی ووکامرس را مبنا می‌گیرد و این درصدها را روی آن اعمال می‌کند.</p>

			<?php if ( ! self::percentages_ready() ) : ?>
				<div class="notice notice-warning"><p>تا وقتی هر دو درصد را وارد و ذخیره نکنید، ستون‌های اعتباری و اقساطی در جدول خط تیره نشان می‌دهند.</p></div>
			<?php endif; ?>

			<form method="post" action="options.php" class="ept-settings-form">
				<?php settings_fields( 'ept_settings_group' ); ?>

				<section class="ept-card">
					<h2>قیمت‌گذاری</h2>
					<p class="ept-help">قیمت اعتباری = قیمت نقدی × (۱ + درصد اعتباری ÷ ۱۰۰). همین فرمول برای قیمت اقساطی هم استفاده می‌شود.</p>
					<div class="ept-grid">
						<label>
							<span>درصد قیمت اعتباری</span>
							<input type="text" inputmode="decimal" name="<?php echo esc_attr( EPT_OPTION ); ?>[credit_percent]" value="<?php echo esc_attr( $s['credit_percent'] ); ?>" placeholder="مثلاً ۲۵" data-ept-percent="credit">
							<small>درصد افزایش نسبت به قیمت نقدی</small>
						</label>
						<label>
							<span>درصد قیمت اقساطی</span>
							<input type="text" inputmode="decimal" name="<?php echo esc_attr( EPT_OPTION ); ?>[installment_percent]" value="<?php echo esc_attr( $s['installment_percent'] ); ?>" placeholder="مثلاً ۳۵" data-ept-percent="installment">
							<small>درصد افزایش نسبت به قیمت نقدی</small>
						</label>
						<label>
							<span>گرد کردن قیمت محاسبه‌شده</span>
							<select name="<?php echo esc_attr( EPT_OPTION ); ?>[round_to]">
								<?php
								$rounds = array(
									'1'     => 'بدون گرد کردن اضافه',
									'100'   => 'تا ۱۰۰ تومان',
									'1000'  => 'تا ۱٬۰۰۰ تومان',
									'10000' => 'تا ۱۰٬۰۰۰ تومان',
								);
								foreach ( $rounds as $value => $label ) {
									printf(
										'<option value="%s"%s>%s</option>',
										esc_attr( $value ),
										selected( $s['round_to'], $value, false ),
										esc_html( $label )
									);
								}
								?>
							</select>
							<small>قیمت نقدی خود محصول گرد نمی‌شود.</small>
						</label>
					</div>
					<div class="ept-preview" id="ept-formula-preview" data-sample="1000000">
						<strong>نمونه با قیمت نقدی ۱٬۰۰۰٬۰۰۰ تومان</strong>
						<span data-preview="credit">قیمت اعتباری: —</span>
						<span data-preview="installment">قیمت اقساطی: —</span>
					</div>
				</section>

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
					<p class="ept-help">اسکن QR باید همین پارامتر را روی آدرس صفحه محصول باز کند. مثال: <code dir="ltr">?price_table=1</code></p>
					<div class="ept-grid">
						<label>
							<span>نام پارامتر</span>
							<input type="text" dir="ltr" name="<?php echo esc_attr( EPT_OPTION ); ?>[url_param]" value="<?php echo esc_attr( $s['url_param'] ); ?>">
						</label>
						<label>
							<span>مقدار پارامتر</span>
							<input type="text" dir="ltr" name="<?php echo esc_attr( EPT_OPTION ); ?>[url_value]" value="<?php echo esc_attr( $s['url_value'] ); ?>">
						</label>
					</div>
				</section>

				<?php submit_button( 'ذخیره تنظیمات' ); ?>
			</form>
		</div>
		<?php
	}
}

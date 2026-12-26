<?php
/**
 * Public table, shortcodes and QR popup.
 *
 * @package EyvanPriceTable
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class EPT_Frontend {

	/**
	 * Whether the modal shell was printed.
	 *
	 * @var bool
	 */
	private static $printed = false;

	/**
	 * Hooks.
	 */
	public static function init() {
		add_shortcode( 'eyvan_price_table', array( __CLASS__, 'shortcode' ) );
		add_shortcode( 'ept_price', array( __CLASS__, 'price_shortcode' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'wp_footer', array( __CLASS__, 'footer' ) );
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	/**
	 * Shortcode: table icon button.
	 *
	 * @param array $atts Attributes.
	 * @return string
	 */
	public static function shortcode( $atts ) {
		$atts = shortcode_atts(
			array(
				'id' => 0,
			),
			$atts,
			'eyvan_price_table'
		);

		$product_id = absint( $atts['id'] );
		if ( ! $product_id ) {
			$product_id = get_the_ID();
		}
		$product = wc_get_product( $product_id );
		if ( ! $product ) {
			return '';
		}

		self::enqueue();
		return self::button_html( $product_id );
	}

	/**
	 * Shortcode: print one price (site, cash, credit or installment).
	 * Useful inside page builders such as JetEngine or Elementor.
	 *
	 * [ept_price type="credit" id="0" label="yes" currency="yes"]
	 *
	 * @param array $atts Attributes.
	 * @return string
	 */
	public static function price_shortcode( $atts ) {
		$atts = shortcode_atts(
			array(
				'type'     => 'credit',
				'id'       => 0,
				'label'    => 'no',
				'currency' => 'yes',
			),
			$atts,
			'ept_price'
		);

		$type = strtolower( trim( (string) $atts['type'] ) );
		if ( ! in_array( $type, array( 'site', 'cash', 'credit', 'installment' ), true ) ) {
			$type = 'credit';
		}

		$product_id = absint( $atts['id'] );
		if ( ! $product_id ) {
			$product_id = (int) get_the_ID();
		}
		if ( ! $product_id ) {
			return '';
		}
		$product = wc_get_product( $product_id );
		if ( ! $product ) {
			return '';
		}

		$prices = EPT_Prices::public_prices( $product );
		$pair   = ! empty( $prices[ $type ] ) ? $prices[ $type ] : EPT_Prices::decorate( EPT_Prices::empty_pair() );

		$labels = array(
			'site'        => 'قیمت سایت',
			'cash'        => 'نقدی',
			'credit'      => 'اعتباری',
			'installment' => 'اقساطی',
		);
		$show_label = in_array( strtolower( (string) $atts['label'] ), array( 'yes', '1', 'true' ), true );
		$currency   = ! in_array( strtolower( (string) $atts['currency'] ), array( 'no', '0', 'false' ), true );

		$html = '<span class="ept-shortcode-price ept-shortcode-price-' . esc_attr( $type ) . '" dir="rtl">';
		if ( $show_label ) {
			$html .= '<span class="ept-shortcode-label">' . esc_html( $labels[ $type ] ) . ':</span> ';
		}
		$html .= EPT_Prices::price_html( $pair, $currency );
		$html .= '</span>';
		return $html;
	}

	/**
	 * Button markup.
	 *
	 * @param int $product_id Product ID.
	 * @return string
	 */
	public static function button_html( $product_id ) {
		$text = EPT_Settings::get( 'button_text' );
		ob_start();
		?>
		<button type="button" class="ept-open" data-ept-open data-product-id="<?php echo esc_attr( $product_id ); ?>">
			<span class="ept-open-icon" aria-hidden="true">
				<svg viewBox="0 0 24 24" width="22" height="22" fill="none">
					<rect x="3" y="4" width="18" height="16" rx="2.5" stroke="currentColor" stroke-width="1.8"/>
					<path d="M3 9h18M9 9v11M3 14.5h18" stroke="currentColor" stroke-width="1.8"/>
				</svg>
			</span>
			<span><?php echo esc_html( $text ); ?></span>
		</button>
		<?php
		return ob_get_clean();
	}

	/**
	 * Load assets on product pages so QR links can open the popup.
	 */
	public static function assets() {
		if ( is_product() ) {
			self::enqueue();
		}
	}

	/**
	 * Enqueue once.
	 */
	private static function enqueue() {
		if ( wp_style_is( 'ept-frontend', 'enqueued' ) ) {
			return;
		}

		$product_id = is_product() ? get_queried_object_id() : 0;

		wp_enqueue_style( 'ept-frontend', EPT_URL . 'assets/css/frontend.css', array(), EPT_VERSION );
		wp_enqueue_script( 'ept-frontend', EPT_URL . 'assets/js/frontend.js', array(), EPT_VERSION, true );
		wp_localize_script( 'ept-frontend', 'eptTable', self::config( $product_id, false ) );
	}

	/**
	 * Frontend script configuration.
	 *
	 * @param int  $product_id Product ID.
	 * @param bool $standalone Whether this is the standalone /pt/{slug}/ page.
	 * @return array
	 */
	public static function config( $product_id = 0, $standalone = false ) {
		$product_id = absint( $product_id );
		$logo       = self::logo_url();

		return array(
			'rest'       => esc_url_raw( rest_url( 'ept/v1/table/' ) ),
			'productId'  => $product_id,
			'param'      => EPT_Settings::get( 'url_param' ),
			'value'      => EPT_Settings::get( 'url_value' ),
			'autoButton' => $standalone ? false : '1' === (string) EPT_Settings::get( 'auto_button' ),
			'buttonHtml' => ( $product_id && ! $standalone ) ? self::button_html( $product_id ) : '',
			'logo'       => $logo ? $logo : '',
			'siteName'   => 'هایپر ساختمانی ایوان',
			'isProduct'  => (bool) $product_id,
			'standalone' => (bool) $standalone,
		);
	}

	/**
	 * Logo URL from settings, with the site logo as fallback.
	 *
	 * @return string
	 */
	public static function logo_url() {
		$logo = EPT_Settings::get( 'logo_url' );
		if ( $logo ) {
			return $logo;
		}
		$logo_id = get_theme_mod( 'custom_logo' );
		if ( $logo_id ) {
			$url = wp_get_attachment_image_url( $logo_id, 'medium' );
			if ( $url ) {
				return $url;
			}
		}
		return 'https://haypera1.com/wp-content/uploads/2022/05/logo-1-1.png';
	}

	/**
	 * Modal shell.
	 */
	public static function footer() {
		if ( self::$printed ) {
			return;
		}
		if ( ! wp_script_is( 'ept-frontend', 'enqueued' ) ) {
			return;
		}
		self::render_shell( EPT_Settings::all(), false );
	}

	/**
	 * Table shell used by both the product-page popup and the standalone route.
	 *
	 * @param array $settings   Plugin settings.
	 * @param bool  $standalone Standalone /pt/{slug}/ page.
	 */
	public static function render_shell( $settings, $standalone = false ) {
		self::$printed = true;
		?>
		<div class="ept-modal<?php echo $standalone ? ' ept-standalone' : ''; ?>" id="ept-modal"<?php echo $standalone ? '' : ' hidden'; ?>>
			<?php if ( ! $standalone ) : ?>
				<div class="ept-backdrop" data-ept-close></div>
			<?php endif; ?>
			<div class="ept-dialog" role="<?php echo $standalone ? 'main' : 'dialog'; ?>"<?php echo $standalone ? '' : ' aria-modal="true"'; ?> aria-labelledby="ept-title">
				<?php if ( ! $standalone ) : ?>
					<button type="button" class="ept-close" data-ept-close aria-label="بستن جدول">
						<svg viewBox="0 0 24 24" width="14" height="14" aria-hidden="true" focusable="false">
							<path d="M6 6l12 12M18 6L6 18" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"/>
						</svg>
					</button>
				<?php endif; ?>
				<div class="ept-brand">
					<span class="ept-logo-plate">
						<img class="ept-logo" src="<?php echo esc_url( self::logo_url() ); ?>" alt="هایپر ساختمانی ایوان">
					</span>
					<div>
						<strong>هایپر ساختمانی ایوان</strong>
						<span>جدول قیمت محصولات</span>
					</div>
				</div>
				<div class="ept-head">
					<h2 id="ept-title"><?php echo esc_html( $settings['modal_title'] ); ?></h2>
					<p class="ept-sub" id="ept-sub"></p>
				</div>
				<div class="ept-filters" id="ept-filters" hidden role="group" aria-label="فیلتر رنگ"></div>
				<div class="ept-table-wrap">
					<table class="ept-table">
						<thead>
							<tr>
								<th>شرح کالا</th>
								<th>قیمت نقدی</th>
								<th>قیمت سایت</th>
								<th>قیمت اعتباری</th>
								<th>قیمت اقساطی</th>
							</tr>
						</thead>
						<tbody id="ept-rows">
							<tr><td colspan="5" class="ept-empty">در حال بارگذاری…</td></tr>
						</tbody>
					</table>
				</div>
				<p class="ept-note" id="ept-note"><span>!</span><em><?php echo esc_html( $settings['footer_note'] ); ?></em></p>
				<div class="ept-foot">
					<strong>هایپر ساختمانی ایوان</strong>
					<span>قیمت نقدی، سایت، اعتباری و اقساطی</span>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Public read endpoint. Prices are already public on the product page.
	 */
	public static function routes() {
		register_rest_route(
			'ept/v1',
			'/table/(?P<id>\d+)',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'rest_table' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'id'    => array(
						'required' => true,
						'type'     => 'integer',
					),
					'color' => array(
						'required' => false,
						'type'     => 'string',
					),
				),
			)
		);
	}

	/**
	 * REST callback.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function rest_table( $request ) {
		$payload = EPT_Prices::payload( (int) $request['id'], (string) $request->get_param( 'color' ) );
		if ( is_wp_error( $payload ) ) {
			return $payload;
		}
		return rest_ensure_response( $payload );
	}
}

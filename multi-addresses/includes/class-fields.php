<?php
/**
 * Checkout field definitions and settings.
 *
 * @package MultiAddresses
 */

namespace MultiAddresses;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Field manager.
 */
final class Fields {

	/**
	 * Instance.
	 *
	 * @var Fields|null
	 */
	private static $instance = null;

	/**
	 * Keys that must stay enabled + required (order would fail otherwise).
	 * Hidden is still allowed (CSS hide + default value).
	 *
	 * @var string[]
	 */
	const LOCKED_REQUIRED = array(
		'billing_first_name',
		'billing_country',
		'billing_address_1',
		'billing_city',
		'billing_phone',
	);

	/**
	 * Get instance.
	 *
	 * @return Fields
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Constructor.
	 */
	private function __construct() {
		// Highest practical priority — Checkout Field Editor Pro often uses 1000+.
		add_filter( 'woocommerce_checkout_fields', array( $this, 'apply_checkout_fields' ), PHP_INT_MAX );
		add_filter( 'woocommerce_default_address_fields', array( $this, 'apply_default_address_fields' ), PHP_INT_MAX );
		add_filter( 'woocommerce_billing_fields', array( $this, 'apply_billing_fields' ), PHP_INT_MAX );
		add_filter( 'woocommerce_form_field_args', array( $this, 'form_field_args' ), PHP_INT_MAX, 3 );
		add_filter( 'default_checkout_billing_country', array( $this, 'default_hidden_country' ), 20 );
		add_filter( 'woocommerce_checkout_get_value', array( $this, 'checkout_get_value' ), 20, 2 );
		add_action( 'woocommerce_checkout_create_order', array( $this, 'save_custom_order_fields' ), 20, 2 );
		add_action( 'woocommerce_admin_order_data_after_billing_address', array( $this, 'admin_order_custom_fields' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_checkout_layout_css' ), 30 );
		add_action( 'wp_footer', array( $this, 'print_checkout_layout_css_late' ), 99999 );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_checkout_layout_js' ), 40 );
	}

	/**
	 * Normalize a custom field key to billing_*.
	 *
	 * @param string $key Raw key.
	 * @return string Empty if invalid.
	 */
	public static function normalize_custom_key( $key ) {
		$key = strtolower( sanitize_key( (string) $key ) );
		if ( '' === $key ) {
			return '';
		}
		if ( 0 !== strpos( $key, 'billing_' ) ) {
			$key = 'billing_' . $key;
		}
		if ( ! preg_match( '/^billing_[a-z][a-z0-9_]*$/', $key ) ) {
			return '';
		}
		if ( isset( self::defaults()[ $key ] ) ) {
			return '';
		}
		return $key;
	}

	/**
	 * Defaults for a new custom text field.
	 *
	 * @param string $key   Field key.
	 * @param string $label Label.
	 * @return array
	 */
	public static function custom_field_template( $key, $label = '' ) {
		return array(
			'label'       => $label ? $label : $key,
			'type'        => 'text',
			'placeholder' => '',
			'enabled'     => true,
			'required'    => false,
			'hidden'      => false,
			'width'       => 'full',
			'class'       => '',
			'priority'    => 200,
			'custom'      => true,
		);
	}

	/**
	 * Default field config matching common Iran store setup.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'billing_first_name' => array(
				'label'    => 'نام',
				'type'     => 'text',
				'enabled'  => true,
				'required' => true,
				'hidden'   => false,
				'width'    => 'half',
				'class'    => '',
				'priority' => 10,
			),
			'billing_last_name'  => array(
				'label'    => 'نام خانوادگی',
				'type'     => 'text',
				'enabled'  => true,
				'required' => true,
				'hidden'   => false,
				'width'    => 'half',
				'class'    => '',
				'priority' => 20,
			),
			'billing_company'    => array(
				'label'    => 'نام شرکت',
				'type'     => 'text',
				'enabled'  => false,
				'required' => false,
				'hidden'   => false,
				'width'    => 'full',
				'class'    => '',
				'priority' => 30,
			),
			'billing_state'      => array(
				'label'    => 'استان',
				'type'     => 'state',
				'enabled'  => true,
				'required' => true,
				'hidden'   => false,
				'width'    => 'half',
				'class'    => '',
				'priority' => 40,
			),
			'billing_city'       => array(
				'label'    => 'شهر',
				'type'     => 'text',
				'enabled'  => true,
				'required' => true,
				'hidden'   => false,
				'width'    => 'half',
				'class'    => '',
				'priority' => 50,
			),
			'billing_address_1'  => array(
				'label'       => 'آدرس',
				'type'        => 'text',
				'placeholder' => 'نام خیابان و پلاک منزل',
				'enabled'     => true,
				'required'    => true,
				'hidden'      => false,
				'width'       => 'full',
				'class'       => '',
				'priority'    => 60,
			),
			'billing_address_2'  => array(
				'label'    => 'آپارتمان، واحد و غیره',
				'type'     => 'text',
				'enabled'  => false,
				'required' => false,
				'hidden'   => false,
				'width'    => 'full',
				'class'    => '',
				'priority' => 70,
			),
			'billing_postcode'   => array(
				'label'    => 'کد پستی',
				'type'     => 'text',
				'enabled'  => true,
				'required' => true,
				'hidden'   => false,
				'width'    => 'half',
				'class'    => '',
				'priority' => 80,
			),
			'billing_phone'      => array(
				'label'    => 'تلفن',
				'type'     => 'tel',
				'enabled'  => true,
				'required' => true,
				'hidden'   => false,
				'width'    => 'half',
				'class'    => '',
				'priority' => 90,
			),
			'billing_email'      => array(
				'label'    => 'آدرس ایمیل',
				'type'     => 'email',
				'enabled'  => true,
				'required' => false,
				'hidden'   => false,
				'width'    => 'full',
				'class'    => '',
				'priority' => 100,
			),
			'billing_country'    => array(
				'label'    => 'کشور / منطقه',
				'type'     => 'country',
				'enabled'  => true,
				'required' => true,
				'hidden'   => true,
				'width'    => 'full',
				'class'    => '',
				'priority' => 110,
			),
		);
	}

	/**
	 * Saved settings merged with defaults + custom fields, sorted by priority.
	 *
	 * @return array
	 */
	public function get() {
		$saved    = get_option( MAD_OPTION_FIELDS, array() );
		$defaults = self::defaults();

		if ( ! is_array( $saved ) ) {
			$saved = array();
		}

		$out = array();

		foreach ( $defaults as $key => $def ) {
			$row         = isset( $saved[ $key ] ) && is_array( $saved[ $key ] ) ? $saved[ $key ] : array();
			$out[ $key ] = array_merge( $def, $row );
			$out[ $key ]['custom'] = false;

			$out[ $key ]['width']    = in_array( $out[ $key ]['width'] ?? 'full', array( 'full', 'half' ), true ) ? $out[ $key ]['width'] : 'full';
			$out[ $key ]['hidden']   = ! empty( $out[ $key ]['hidden'] );
			$out[ $key ]['class']    = isset( $out[ $key ]['class'] ) ? (string) $out[ $key ]['class'] : '';
			$out[ $key ]['priority'] = isset( $out[ $key ]['priority'] ) ? (int) $out[ $key ]['priority'] : (int) $def['priority'];

			if ( in_array( $key, self::LOCKED_REQUIRED, true ) ) {
				$out[ $key ]['enabled']  = true;
				$out[ $key ]['required'] = true;
			}
		}

		foreach ( $saved as $key => $row ) {
			if ( isset( $out[ $key ] ) || ! is_array( $row ) ) {
				continue;
			}
			$norm = self::normalize_custom_key( $key );
			if ( '' === $norm || $norm !== $key ) {
				continue;
			}
			$out[ $key ] = array_merge( self::custom_field_template( $key ), $row );
			$out[ $key ]['custom']   = true;
			$out[ $key ]['type']     = 'text';
			$out[ $key ]['width']    = in_array( $out[ $key ]['width'] ?? 'full', array( 'full', 'half' ), true ) ? $out[ $key ]['width'] : 'full';
			$out[ $key ]['hidden']   = ! empty( $out[ $key ]['hidden'] );
			$out[ $key ]['class']    = isset( $out[ $key ]['class'] ) ? (string) $out[ $key ]['class'] : '';
			$out[ $key ]['priority'] = isset( $out[ $key ]['priority'] ) ? (int) $out[ $key ]['priority'] : 200;
		}

		uasort(
			$out,
			static function ( $a, $b ) {
				return ( (int) $a['priority'] ) <=> ( (int) $b['priority'] );
			}
		);

		return $out;
	}

	/**
	 * Persist settings with locked-required enforcement + custom fields.
	 *
	 * @param array $fields Incoming fields.
	 * @return array
	 */
	public function save( array $fields ) {
		$defaults = self::defaults();
		$clean    = array();
		$order    = 10;

		// Preserve drag order from POST (PHP keeps insertion order for string keys).
		$keys = array_keys( $fields );
		foreach ( array_keys( $defaults ) as $default_key ) {
			if ( ! in_array( $default_key, $keys, true ) ) {
				$keys[] = $default_key;
			}
		}

		foreach ( $keys as $key ) {
			$is_core   = isset( $defaults[ $key ] );
			$is_custom = ! $is_core && '' !== self::normalize_custom_key( $key ) && self::normalize_custom_key( $key ) === $key;

			if ( ! $is_core && ! $is_custom ) {
				continue;
			}

			$def = $is_core ? $defaults[ $key ] : self::custom_field_template( $key );
			$row = isset( $fields[ $key ] ) && is_array( $fields[ $key ] ) ? $fields[ $key ] : array();

			$enabled  = ! empty( $row['enabled'] );
			$required = ! empty( $row['required'] );
			$hidden   = ! empty( $row['hidden'] );

			if ( in_array( $key, self::LOCKED_REQUIRED, true ) ) {
				$enabled  = true;
				$required = true;
			}

			if ( ! $enabled ) {
				$required = false;
				$hidden   = false;
			}

			$width = isset( $row['width'] ) && 'half' === $row['width'] ? 'half' : 'full';
			$class = '';

			if ( isset( $row['class'] ) && is_string( $row['class'] ) && '' !== $row['class'] ) {
				$class = implode(
					' ',
					array_filter(
						array_map( 'sanitize_html_class', preg_split( '/\s+/', $row['class'] ) )
					)
				);
			}

			$priority = isset( $row['priority'] ) ? (int) $row['priority'] : $order;

			$clean[ $key ] = array(
				'label'       => isset( $row['label'] ) ? sanitize_text_field( $row['label'] ) : $def['label'],
				'type'        => $is_custom ? 'text' : $def['type'],
				'placeholder' => isset( $row['placeholder'] ) ? sanitize_text_field( $row['placeholder'] ) : ( $def['placeholder'] ?? '' ),
				'enabled'     => $enabled,
				'required'    => $required,
				'hidden'      => $hidden,
				'width'       => $width,
				'class'       => $class,
				'priority'    => $priority > 0 ? $priority : $order,
			);

			if ( $is_custom ) {
				$clean[ $key ]['custom'] = true;
			}

			$order += 10;
		}

		update_option( MAD_OPTION_FIELDS, $clean, false );

		return $clean;
	}

	/**
	 * Whether a field key is locked.
	 *
	 * @param string $key Field key.
	 * @return bool
	 */
	public function is_locked( $key ) {
		return in_array( $key, self::LOCKED_REQUIRED, true );
	}

	/**
	 * Address keys without billing_ prefix (for storage).
	 *
	 * @return string[]
	 */
	public function storage_keys() {
		$keys = array();

		foreach ( array_keys( $this->get() ) as $key ) {
			$keys[] = str_replace( 'billing_', '', $key );
		}

		return $keys;
	}

	/**
	 * Enabled fields (including hidden), sorted.
	 *
	 * @return array
	 */
	public function enabled() {
		return array_filter(
			$this->get(),
			static function ( $field ) {
				return ! empty( $field['enabled'] );
			}
		);
	}

	/**
	 * Visible enabled fields for modal UI.
	 *
	 * @return array
	 */
	public function visible() {
		return array_filter(
			$this->enabled(),
			static function ( $field ) {
				return empty( $field['hidden'] );
			}
		);
	}

	/**
	 * Default store country.
	 *
	 * @return string
	 */
	public function base_country() {
		if ( function_exists( 'WC' ) && WC()->countries ) {
			return (string) WC()->countries->get_base_country();
		}

		return 'IR';
	}

	/**
	 * Apply settings to checkout fields.
	 *
	 * @param array $fields Checkout fields.
	 * @return array
	 */
	public function apply_checkout_fields( $fields ) {
		$config = $this->get();

		if ( empty( $fields['billing'] ) || ! is_array( $fields['billing'] ) ) {
			return $fields;
		}

		$fields['billing'] = $this->apply_width_classes( $fields['billing'], $config, 'billing_' );

		// Rebuild array in priority order — some themes ignore WC priority sorting.
		$ordered = array();
		foreach ( $config as $key => $cfg ) {
			if ( isset( $fields['billing'][ $key ] ) ) {
				$ordered[ $key ] = $fields['billing'][ $key ];
			}
		}
		foreach ( $fields['billing'] as $key => $field ) {
			if ( ! isset( $ordered[ $key ] ) ) {
				$ordered[ $key ] = $field;
			}
		}
		$fields['billing'] = $ordered;

		if ( isset( $fields['shipping'] ) && is_array( $fields['shipping'] ) ) {
			foreach ( $fields['shipping'] as $skey => $sfield ) {
				$fields['shipping'][ $skey ]['required'] = false;
			}
		}

		return $fields;
	}

	/**
	 * Assign form-row-first / form-row-last / form-row-wide from settings.
	 * Hidden fields do not participate in half-column pairing.
	 *
	 * @param array  $fields Field defs.
	 * @param array  $config Plugin field config (keyed by billing_*).
	 * @param string $prefix Prefix to build config keys (billing_ or empty).
	 * @return array
	 */
	private function apply_width_classes( array $fields, array $config, $prefix = 'billing_' ) {
		$half_pending = false;

		foreach ( $config as $billing_key => $cfg ) {
			$key = $billing_key;
			if ( '' === $prefix ) {
				$key = str_replace( 'billing_', '', $billing_key );
			} elseif ( 0 !== strpos( $billing_key, $prefix ) ) {
				continue;
			}

			if ( empty( $cfg['enabled'] ) ) {
				unset( $fields[ $key ] );
				continue;
			}

			if ( ! isset( $fields[ $key ] ) ) {
				$fields[ $key ] = array(
					'type' => $cfg['type'],
				);
			}

			$fields[ $key ]['label']    = $cfg['label'];
			$fields[ $key ]['required'] = ! empty( $cfg['required'] );
			$fields[ $key ]['priority'] = (int) $cfg['priority'];

			if ( ! empty( $cfg['placeholder'] ) ) {
				$fields[ $key ]['placeholder'] = $cfg['placeholder'];
			}

			$classes = isset( $fields[ $key ]['class'] ) && is_array( $fields[ $key ]['class'] )
				? $fields[ $key ]['class']
				: array();

			$classes = array_values(
				array_filter(
					$classes,
					static function ( $class ) {
						return ! in_array(
							$class,
							array( 'form-row-first', 'form-row-last', 'form-row-wide', 'ma-field--hidden', 'ma-col-half', 'ma-col-full' ),
							true
						);
					}
				)
			);

			$is_hidden = ! empty( $cfg['hidden'] );

			if ( $is_hidden ) {
				// Keep in DOM for WC validation, but don't break column pairing.
				$classes[] = 'form-row-wide';
				$classes[] = 'ma-field--hidden';
			} elseif ( 'half' === ( $cfg['width'] ?? 'full' ) ) {
				$classes[]     = $half_pending ? 'form-row-last' : 'form-row-first';
				$classes[]     = 'ma-col-half';
				$half_pending  = ! $half_pending;
			} else {
				$classes[]    = 'form-row-wide';
				$classes[]    = 'ma-col-full';
				$half_pending = false;
			}

			if ( ! empty( $cfg['class'] ) ) {
				foreach ( preg_split( '/\s+/', $cfg['class'] ) as $extra ) {
					if ( $extra ) {
						$classes[] = $extra;
					}
				}
			}

			$fields[ $key ]['class'] = array_values( array_unique( $classes ) );
		}

		return $fields;
	}

	/**
	 * Soft-apply to default address fields used in My Account forms.
	 *
	 * @param array $fields Address fields.
	 * @return array
	 */
	public function apply_default_address_fields( $fields ) {
		$config = $this->get();
		$map    = array(
			'first_name' => 'billing_first_name',
			'last_name'  => 'billing_last_name',
			'company'    => 'billing_company',
			'country'    => 'billing_country',
			'state'      => 'billing_state',
			'city'       => 'billing_city',
			'address_1'  => 'billing_address_1',
			'address_2'  => 'billing_address_2',
			'postcode'   => 'billing_postcode',
		);

		foreach ( $map as $akey => $bkey ) {
			if ( ! isset( $config[ $bkey ] ) ) {
				continue;
			}

			$cfg = $config[ $bkey ];

			if ( empty( $cfg['enabled'] ) ) {
				unset( $fields[ $akey ] );
				continue;
			}

			if ( isset( $fields[ $akey ] ) ) {
				$fields[ $akey ]['label']    = $cfg['label'];
				$fields[ $akey ]['required'] = ! empty( $cfg['required'] );
				$fields[ $akey ]['priority'] = (int) $cfg['priority'];
			}
		}

		return $fields;
	}

	/**
	 * Apply to account billing fields.
	 *
	 * @param array $fields Billing fields.
	 * @return array
	 */
	public function apply_billing_fields( $fields ) {
		$config = $this->get();
		return $this->apply_width_classes( is_array( $fields ) ? $fields : array(), $config, 'billing_' );
	}

	/**
	 * Extra args for individual form fields.
	 *
	 * @param array  $args  Field args.
	 * @param string $key   Field key.
	 * @param mixed  $value Value.
	 * @return array
	 */
	public function form_field_args( $args, $key, $value ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter
		$config = $this->get();

		if ( ! isset( $config[ $key ] ) || empty( $config[ $key ]['enabled'] ) ) {
			return $args;
		}

		$cfg = $config[ $key ];

		if ( ! empty( $cfg['hidden'] ) && 'billing_country' === $key && ( null === $value || '' === $value ) ) {
			$args['default'] = $this->base_country();
		}

		// Reinforce markers without destroying first/last pairing from checkout_fields.
		if ( empty( $args['class'] ) || ! is_array( $args['class'] ) ) {
			$args['class'] = array();
		}

		if ( ! empty( $cfg['hidden'] ) ) {
			$args['class'][] = 'ma-field--hidden';
		} elseif ( 'half' === ( $cfg['width'] ?? 'full' ) ) {
			$args['class'][] = 'ma-col-half';
			$has_pair        = in_array( 'form-row-first', $args['class'], true ) || in_array( 'form-row-last', $args['class'], true );
			if ( ! $has_pair ) {
				$args['class'][] = 'form-row-first';
			}
		} else {
			if ( ! in_array( 'form-row-wide', $args['class'], true ) ) {
				$args['class'][] = 'form-row-wide';
			}
			$args['class'][] = 'ma-col-full';
		}

		$args['class'] = array_values( array_unique( $args['class'] ) );

		return $args;
	}

	/**
	 * Whether current request is classic checkout.
	 *
	 * @return bool
	 */
	private function is_checkout_front() {
		return function_exists( 'is_checkout' ) && is_checkout() && ! is_wc_endpoint_url( 'order-received' );
	}

	/**
	 * Checkout column CSS for all visitors (including guests).
	 */
	public function enqueue_checkout_layout_css() {
		if ( ! $this->is_checkout_front() ) {
			return;
		}

		// Reuse handle if already queued by Assets; otherwise register a tiny inline sheet.
		if ( ! wp_style_is( 'ma-frontend', 'enqueued' ) && ! wp_style_is( 'ma-frontend', 'registered' ) ) {
			wp_register_style( 'ma-checkout-layout', false, array(), MAD_VERSION );
			wp_enqueue_style( 'ma-checkout-layout' );
			wp_add_inline_style( 'ma-checkout-layout', $this->checkout_layout_css() );
			return;
		}

		wp_add_inline_style( 'ma-frontend', $this->checkout_layout_css() );
	}

	/**
	 * Print the same CSS at the very end of footer so late theme CSS loses cascade order.
	 */
	public function print_checkout_layout_css_late() {
		if ( ! $this->is_checkout_front() ) {
			return;
		}

		echo '<style id="ma-checkout-layout-late">' . $this->checkout_layout_css() . '</style>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/**
	 * JS enforcer — beats theme overrides after full page load / update_checkout.
	 */
	public function enqueue_checkout_layout_js() {
		if ( ! $this->is_checkout_front() ) {
			return;
		}

		$deps = array();
		if ( wp_script_is( 'jquery', 'registered' ) ) {
			$deps[] = 'jquery';
		}
		if ( wp_script_is( 'wc-checkout', 'registered' ) ) {
			$deps[] = 'wc-checkout';
		}

		wp_enqueue_script(
			'ma-checkout-layout',
			MAD_URL . 'assets/js/checkout-layout.js',
			$deps,
			MAD_VERSION,
			true
		);

		$map = array();
		foreach ( $this->get() as $key => $field ) {
			$map[ $key ] = array(
				'enabled'  => ! empty( $field['enabled'] ),
				'hidden'   => ! empty( $field['hidden'] ),
				'width'    => ( isset( $field['width'] ) && 'half' === $field['width'] ) ? 'half' : 'full',
				'priority' => isset( $field['priority'] ) ? (int) $field['priority'] : 10,
			);
		}

		wp_localize_script(
			'ma-checkout-layout',
			'maLayout',
			array(
				'fields' => $map,
			)
		);
	}

	/**
	 * CSS that forces two-column rows on classic checkout.
	 *
	 * @return string
	 */
	public function checkout_layout_css() {
		return '
.woocommerce-checkout .woocommerce-billing-fields__field-wrapper,
.woocommerce-checkout .woocommerce-billing-fields .woocommerce-billing-fields__field-wrapper,
.woocommerce-checkout form.checkout .col-1 .woocommerce-billing-fields__field-wrapper,
.woocommerce-checkout .wc-block-components-address-form{display:flex!important;flex-wrap:wrap!important;gap:12px 3%!important;align-items:flex-start!important;}
.woocommerce-checkout .woocommerce-billing-fields__field-wrapper .form-row,
.woocommerce-checkout .woocommerce-billing-fields .form-row{float:none!important;clear:none!important;margin-left:0!important;margin-right:0!important;padding:0!important;box-sizing:border-box!important;width:100%!important;max-width:100%!important;}
.woocommerce-checkout .woocommerce-billing-fields__field-wrapper .form-row-first,
.woocommerce-checkout .woocommerce-billing-fields__field-wrapper .form-row-last,
.woocommerce-checkout .woocommerce-billing-fields__field-wrapper .ma-col-half,
.woocommerce-checkout .woocommerce-billing-fields .form-row-first,
.woocommerce-checkout .woocommerce-billing-fields .form-row-last,
.woocommerce-checkout .woocommerce-billing-fields .ma-col-half{width:48.5%!important;max-width:48.5%!important;flex:0 0 48.5%!important;}
.woocommerce-checkout .woocommerce-billing-fields__field-wrapper .form-row-wide,
.woocommerce-checkout .woocommerce-billing-fields__field-wrapper .ma-col-full,
.woocommerce-checkout .woocommerce-billing-fields .form-row-wide,
.woocommerce-checkout .woocommerce-billing-fields .ma-col-full{width:100%!important;max-width:100%!important;flex:0 0 100%!important;}
.woocommerce-checkout .form-row.ma-field--hidden{display:none!important;}
.woocommerce-checkout #ship-to-different-address,
.woocommerce-checkout .shipping_address,
.woocommerce-checkout .woocommerce-shipping-fields{display:none!important;}
@media(max-width:768px){
.woocommerce-checkout .woocommerce-billing-fields__field-wrapper .form-row-first,
.woocommerce-checkout .woocommerce-billing-fields__field-wrapper .form-row-last,
.woocommerce-checkout .woocommerce-billing-fields__field-wrapper .ma-col-half,
.woocommerce-checkout .woocommerce-billing-fields .form-row-first,
.woocommerce-checkout .woocommerce-billing-fields .form-row-last,
.woocommerce-checkout .woocommerce-billing-fields .ma-col-half{width:100%!important;max-width:100%!important;flex:0 0 100%!important;}
}';
	}

	/**
	 * Default country when field is hidden.
	 *
	 * @param string $country Country.
	 * @return string
	 */
	public function default_hidden_country( $country ) {
		$config = $this->get();

		if ( ! empty( $config['billing_country']['hidden'] ) ) {
			return $this->base_country();
		}

		return $country;
	}

	/**
	 * Ensure hidden country has a value during checkout; load custom field user meta.
	 *
	 * @param mixed  $value Value.
	 * @param string $input Input key.
	 * @return mixed
	 */
	public function checkout_get_value( $value, $input ) {
		$config = $this->get();

		if ( 'billing_country' === $input ) {
			if ( ! empty( $config['billing_country']['hidden'] ) && ( null === $value || '' === $value ) ) {
				return $this->base_country();
			}
			return $value;
		}

		if (
			isset( $config[ $input ] )
			&& ! empty( $config[ $input ]['custom'] )
			&& ( null === $value || '' === $value )
			&& is_user_logged_in()
		) {
			$meta = get_user_meta( get_current_user_id(), $input, true );
			if ( '' !== $meta && false !== $meta ) {
				return $meta;
			}
		}

		return $value;
	}

	/**
	 * Persist custom billing fields onto the order.
	 *
	 * @param \WC_Order $order Order.
	 * @param array     $data  Posted checkout data.
	 */
	public function save_custom_order_fields( $order, $data ) {
		if ( ! $order instanceof \WC_Order || ! is_array( $data ) ) {
			return;
		}

		foreach ( $this->get() as $key => $cfg ) {
			if ( empty( $cfg['custom'] ) || empty( $cfg['enabled'] ) ) {
				continue;
			}
			if ( ! isset( $data[ $key ] ) ) {
				continue;
			}
			$order->update_meta_data( '_' . $key, sanitize_text_field( (string) $data[ $key ] ) );
		}
	}

	/**
	 * Show custom fields under billing in admin order screen.
	 *
	 * @param \WC_Order $order Order.
	 */
	public function admin_order_custom_fields( $order ) {
		if ( ! $order instanceof \WC_Order ) {
			return;
		}

		foreach ( $this->get() as $key => $cfg ) {
			if ( empty( $cfg['custom'] ) || empty( $cfg['enabled'] ) ) {
				continue;
			}
			$val = $order->get_meta( '_' . $key, true );
			if ( '' === $val || false === $val ) {
				continue;
			}
			echo '<p><strong>' . esc_html( $cfg['label'] ) . ':</strong> ' . esc_html( (string) $val ) . '</p>';
		}
	}

}

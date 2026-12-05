<?php
/**
 * Address CRUD stored in user meta.
 *
 * @package MultiAddresses
 */

namespace MultiAddresses;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Addresses repository.
 */
final class Addresses {

	/**
	 * Instance.
	 *
	 * @var Addresses|null
	 */
	private static $instance = null;

	/**
	 * Max addresses per user.
	 *
	 * @var int
	 */
	const MAX = 10;

	/**
	 * Get instance.
	 *
	 * @return Addresses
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
		add_action( 'wp_ajax_ma_save_address', array( $this, 'ajax_save' ) );
		add_action( 'wp_ajax_ma_delete_address', array( $this, 'ajax_delete' ) );
		add_action( 'wp_ajax_ma_set_default_address', array( $this, 'ajax_set_default' ) );
	}

	/**
	 * All addresses for a user (auto-seeds from WC billing once).
	 *
	 * @param int $user_id User ID.
	 * @return array
	 */
	public function get_all( $user_id = 0 ) {
		$user_id = $user_id ? (int) $user_id : get_current_user_id();

		if ( ! $user_id ) {
			return array();
		}

		$list = get_user_meta( $user_id, MAD_USER_META, true );

		if ( ! is_array( $list ) ) {
			$list = array();
		}

		$seeded = (string) get_user_meta( $user_id, '_ma_seeded', true );

		if ( empty( $list ) && '1' !== $seeded ) {
			$seed = $this->seed_from_woocommerce( $user_id );
			update_user_meta( $user_id, '_ma_seeded', '1' );
			if ( $seed ) {
				$list = array( $seed );
				update_user_meta( $user_id, MAD_USER_META, $list );
				update_user_meta( $user_id, MAD_DEFAULT_META, $seed['id'] );
			}
		}

		return array_values( $list );
	}

	/**
	 * Default address ID.
	 *
	 * @param int $user_id User ID.
	 * @return string
	 */
	public function get_default_id( $user_id = 0 ) {
		$user_id = $user_id ? (int) $user_id : get_current_user_id();
		$id      = (string) get_user_meta( $user_id, MAD_DEFAULT_META, true );

		if ( $id ) {
			return $id;
		}

		$list = $this->get_all( $user_id );
		return ! empty( $list[0]['id'] ) ? (string) $list[0]['id'] : '';
	}

	/**
	 * Find one address.
	 *
	 * @param string $id      Address ID.
	 * @param int    $user_id User ID.
	 * @return array|null
	 */
	public function get( $id, $user_id = 0 ) {
		foreach ( $this->get_all( $user_id ) as $row ) {
			if ( isset( $row['id'] ) && (string) $row['id'] === (string) $id ) {
				return $row;
			}
		}

		return null;
	}

	/**
	 * Create or update an address.
	 *
	 * @param array $data    Address data.
	 * @param int   $user_id User ID.
	 * @return array|\WP_Error
	 */
	public function save( array $data, $user_id = 0 ) {
		$user_id = $user_id ? (int) $user_id : get_current_user_id();

		if ( ! $user_id ) {
			return new \WP_Error( 'ma_guest', __( 'برای ذخیره آدرس وارد شوید.', 'multi-addresses' ) );
		}

		$list = $this->get_all( $user_id );
		$id   = isset( $data['id'] ) ? sanitize_text_field( (string) $data['id'] ) : '';
		$row  = $this->sanitize_address( $data );

		if ( is_wp_error( $row ) ) {
			return $row;
		}

		if ( $id ) {
			$found = false;
			foreach ( $list as $i => $item ) {
				if ( (string) $item['id'] === (string) $id ) {
					$row['id'] = $id;
					$list[ $i ] = $row;
					$found = true;
					break;
				}
			}
			if ( ! $found ) {
				return new \WP_Error( 'ma_missing', __( 'آدرس پیدا نشد.', 'multi-addresses' ) );
			}
		} else {
			if ( count( $list ) >= self::MAX ) {
				return new \WP_Error( 'ma_limit', __( 'حداکثر تعداد آدرس‌ها پر شده است.', 'multi-addresses' ) );
			}
			$row['id'] = $this->generate_id();
			$list[]    = $row;
		}

		$make_default = ! empty( $data['is_default'] ) || empty( $this->get_default_id( $user_id ) );

		update_user_meta( $user_id, MAD_USER_META, array_values( $list ) );

		if ( $make_default ) {
			$this->set_default( $row['id'], $user_id );
		} elseif ( (string) $this->get_default_id( $user_id ) === (string) $row['id'] ) {
			$this->sync_woocommerce( $row, $user_id );
		}

		return $row;
	}

	/**
	 * Delete address.
	 *
	 * @param string $id      Address ID.
	 * @param int    $user_id User ID.
	 * @return true|\WP_Error
	 */
	public function delete( $id, $user_id = 0 ) {
		$user_id = $user_id ? (int) $user_id : get_current_user_id();
		$list    = $this->get_all( $user_id );
		$new     = array();
		$found   = false;

		foreach ( $list as $item ) {
			if ( (string) $item['id'] === (string) $id ) {
				$found = true;
				continue;
			}
			$new[] = $item;
		}

		if ( ! $found ) {
			return new \WP_Error( 'ma_missing', __( 'آدرس پیدا نشد.', 'multi-addresses' ) );
		}

		update_user_meta( $user_id, MAD_USER_META, array_values( $new ) );

		if ( (string) $this->get_default_id( $user_id ) === (string) $id ) {
			if ( ! empty( $new[0] ) ) {
				$this->set_default( $new[0]['id'], $user_id );
			} else {
				delete_user_meta( $user_id, MAD_DEFAULT_META );
			}
		}

		return true;
	}

	/**
	 * Set default and sync to WooCommerce profile.
	 *
	 * @param string $id      Address ID.
	 * @param int    $user_id User ID.
	 * @return true|\WP_Error
	 */
	public function set_default( $id, $user_id = 0 ) {
		$user_id = $user_id ? (int) $user_id : get_current_user_id();
		$row     = $this->get( $id, $user_id );

		if ( ! $row ) {
			return new \WP_Error( 'ma_missing', __( 'آدرس پیدا نشد.', 'multi-addresses' ) );
		}

		update_user_meta( $user_id, MAD_DEFAULT_META, (string) $id );
		$this->sync_woocommerce( $row, $user_id );

		return true;
	}

	/**
	 * Copy address into both billing and shipping user meta.
	 *
	 * @param array $row     Address.
	 * @param int   $user_id User ID.
	 */
	public function sync_woocommerce( array $row, $user_id ) {
		$keys = Fields::instance()->storage_keys();

		foreach ( $keys as $key ) {
			$value = isset( $row[ $key ] ) ? $row[ $key ] : '';
			update_user_meta( $user_id, 'billing_' . $key, $value );
			update_user_meta( $user_id, 'shipping_' . $key, $value );
		}

		// Shipping has no phone/email in core; still fine if present.
		if ( isset( $row['first_name'] ) ) {
			update_user_meta( $user_id, 'shipping_first_name', $row['first_name'] );
		}
		if ( isset( $row['last_name'] ) ) {
			update_user_meta( $user_id, 'shipping_last_name', $row['last_name'] );
		}
	}

	/**
	 * On order, copy billing into shipping so they stay one.
	 *
	 * @param int $order_id Order ID.
	 */
	public function unify_order_shipping( $order_id ) {
		$order = wc_get_order( $order_id );

		if ( ! $order ) {
			return;
		}

		$map = array(
			'first_name',
			'last_name',
			'company',
			'address_1',
			'address_2',
			'city',
			'state',
			'postcode',
			'country',
		);

		foreach ( $map as $key ) {
			$getter = 'get_billing_' . $key;
			$setter = 'set_shipping_' . $key;
			if ( is_callable( array( $order, $getter ) ) && is_callable( array( $order, $setter ) ) ) {
				$order->{$setter}( $order->{$getter}() );
			}
		}

		$order->save();
	}

	/**
	 * Display line helpers for cards.
	 *
	 * @param array $row Address.
	 * @return array{label:string,name:string,address:string,postcode:string,phone:string}
	 */
	public function display_parts( array $row ) {
		$name = trim( ( $row['first_name'] ?? '' ) . ' ' . ( $row['last_name'] ?? '' ) );

		$bits = array_filter(
			array(
				$row['country'] ?? '',
				$row['state'] ?? '',
				$row['city'] ?? '',
				$row['address_1'] ?? '',
				$row['address_2'] ?? '',
			)
		);

		return array(
			'label'    => $row['label'] ?? '',
			'name'     => $name,
			'address'  => implode( '، ', $bits ),
			'postcode' => $row['postcode'] ?? '',
			'phone'    => $row['phone'] ?? '',
		);
	}

	/**
	 * AJAX: save.
	 */
	public function ajax_save() {
		$this->verify_ajax();

		$data = isset( $_POST['address'] ) && is_array( $_POST['address'] ) ? wp_unslash( $_POST['address'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$result = $this->save( $data );

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ), 400 );
		}

		wp_send_json_success(
			array(
				'address'  => $result,
				'default'  => $this->get_default_id(),
				'addresses'=> $this->get_all(),
			)
		);
	}

	/**
	 * AJAX: delete.
	 */
	public function ajax_delete() {
		$this->verify_ajax();
		$id = isset( $_POST['id'] ) ? sanitize_text_field( wp_unslash( $_POST['id'] ) ) : '';
		$result = $this->delete( $id );

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ), 400 );
		}

		wp_send_json_success(
			array(
				'addresses' => $this->get_all(),
				'default'   => $this->get_default_id(),
			)
		);
	}

	/**
	 * AJAX: set default.
	 */
	public function ajax_set_default() {
		$this->verify_ajax();
		$id = isset( $_POST['id'] ) ? sanitize_text_field( wp_unslash( $_POST['id'] ) ) : '';
		$result = $this->set_default( $id );

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ), 400 );
		}

		wp_send_json_success(
			array(
				'default'   => $id,
				'addresses' => $this->get_all(),
			)
		);
	}

	/**
	 * Shared AJAX auth.
	 */
	private function verify_ajax() {
		check_ajax_referer( 'ma_addresses', 'nonce' );

		if ( ! is_user_logged_in() ) {
			wp_send_json_error( array( 'message' => __( 'لطفاً وارد شوید.', 'multi-addresses' ) ), 403 );
		}
	}

	/**
	 * Seed first address from existing WC billing.
	 *
	 * @param int $user_id User ID.
	 * @return array|null
	 */
	private function seed_from_woocommerce( $user_id ) {
		$first = get_user_meta( $user_id, 'billing_address_1', true );
		$phone = get_user_meta( $user_id, 'billing_phone', true );
		$name  = get_user_meta( $user_id, 'billing_first_name', true );

		if ( ! $first && ! $phone && ! $name ) {
			return null;
		}

		$row = array(
			'id'    => $this->generate_id(),
			'label' => __( 'خانه', 'multi-addresses' ),
		);

		foreach ( Fields::instance()->storage_keys() as $key ) {
			$row[ $key ] = (string) get_user_meta( $user_id, 'billing_' . $key, true );
		}

		return $row;
	}

	/**
	 * Sanitize incoming address payload.
	 *
	 * @param array $data Raw data.
	 * @return array|\WP_Error
	 */
	private function sanitize_address( array $data ) {
		$config = Fields::instance()->get();
		$out    = array(
			'label' => isset( $data['label'] ) ? sanitize_text_field( (string) $data['label'] ) : __( 'آدرس', 'multi-addresses' ),
		);

		if ( '' === trim( $out['label'] ) ) {
			$out['label'] = __( 'آدرس', 'multi-addresses' );
		}

		foreach ( $config as $billing_key => $cfg ) {
			$key   = str_replace( 'billing_', '', $billing_key );
			$raw   = isset( $data[ $key ] ) ? (string) $data[ $key ] : '';
			$value = 'email' === $cfg['type'] ? sanitize_email( $raw ) : sanitize_text_field( $raw );

			// Hidden country gets store default so required validation still passes.
			if ( 'country' === $key && '' === $value ) {
				$value = Fields::instance()->base_country();
			}

			if (
				! empty( $cfg['enabled'] )
				&& empty( $cfg['hidden'] )
				&& ! empty( $cfg['required'] )
				&& '' === $value
			) {
				/* translators: %s field label */
				return new \WP_Error( 'ma_required', sprintf( __( 'فیلد «%s» الزامی است.', 'multi-addresses' ), $cfg['label'] ) );
			}

			$out[ $key ] = $value;
		}

		if ( empty( $out['country'] ) ) {
			$out['country'] = Fields::instance()->base_country();
		}

		return $out;
	}

	/**
	 * Unique short id.
	 *
	 * @return string
	 */
	private function generate_id() {
		return substr( md5( uniqid( (string) wp_rand(), true ) ), 0, 12 );
	}
}

<?php
/**
 * General plugin settings (accent color, etc).
 *
 * @package MultiAddresses
 */

namespace MultiAddresses;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Settings helper.
 */
final class Settings {

	/**
	 * Defaults.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'accent_color' => '#2563eb',
		);
	}

	/**
	 * Get all settings.
	 *
	 * @return array
	 */
	public static function get() {
		$saved = get_option( MAD_OPTION_SETTINGS, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}

		return array_merge( self::defaults(), $saved );
	}

	/**
	 * Accent color hex.
	 *
	 * @return string
	 */
	public static function accent() {
		$settings = self::get();
		$defaults = self::defaults();
		$color    = isset( $settings['accent_color'] ) ? $settings['accent_color'] : $defaults['accent_color'];

		if ( function_exists( 'sanitize_hex_color' ) ) {
			$sanitized = sanitize_hex_color( $color );
			if ( $sanitized ) {
				return $sanitized;
			}
		}

		return $defaults['accent_color'];
	}

	/**
	 * Save settings subset.
	 *
	 * @param array $raw Raw input.
	 * @return array
	 */
	public static function save( array $raw ) {
		$current = self::get();

		if ( isset( $raw['accent_color'] ) ) {
			$color = sanitize_hex_color( (string) $raw['accent_color'] );
			$current['accent_color'] = $color ? $color : self::defaults()['accent_color'];
		}

		update_option( MAD_OPTION_SETTINGS, $current, false );

		return $current;
	}
}

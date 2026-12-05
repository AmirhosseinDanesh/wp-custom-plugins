<?php
/**
 * Uninstall cleanup.
 *
 * @package MultiAddresses
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'ma_checkout_fields' );
delete_option( 'ma_settings' );

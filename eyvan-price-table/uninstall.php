<?php
/**
 * Remove plugin settings. Product table lists stay, so reinstalling keeps the chosen rows.
 *
 * @package EyvanPriceTable
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'ept_settings' );

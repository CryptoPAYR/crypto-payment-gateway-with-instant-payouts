<?php
/**
 * Remove the plugin's settings and cached data. Orders keep their notes and
 * payment references.
 *
 * @package CPGWIP
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'woocommerce_cpgwip_crypto_settings' );
delete_transient( 'cpgwip_payout_pairs' );
wp_clear_scheduled_hook( 'cpgwip_sync' );

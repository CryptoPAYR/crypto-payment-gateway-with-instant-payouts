<?php
/**
 * Plugin Name:       Crypto Payment Gateway with Instant Payouts
 * Plugin URI:        https://cryptopayr.com/docs-reseller#wordpress
 * Description:       Accept Bitcoin, USDT, Ethereum and 100+ coins on your own checkout page: coin picker, QR code and exact amount. Payments go straight to your wallet.
 * Version:           1.0.0
 * Author:            CryptoPayr
 * Author URI:        https://cryptopayr.com
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       crypto-payment-gateway-with-instant-payouts
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * WC requires at least: 8.0
 * WC tested up to:   11.3
 *
 * @package CPGWIP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'CPGWIP_FILE', __FILE__ );
define( 'CPGWIP_VERSION', '1.0.0' );

require_once __DIR__ . '/includes/class-cpgwip-api.php';

add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', CPGWIP_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', CPGWIP_FILE, true );
		}
	}
);

add_action( 'plugins_loaded', 'cpgwip_init', 11 );

/**
 * Load the gateway once WooCommerce is there.
 *
 * @return void
 */
function cpgwip_init() {
	if ( ! class_exists( 'WC_Payment_Gateway' ) ) {
		return;
	}
	require_once __DIR__ . '/includes/class-cpgwip-gateway.php';
	add_filter( 'woocommerce_payment_gateways', 'cpgwip_register_gateway' );
}

/**
 * Add the gateway to WooCommerce.
 *
 * @param array $gateways Gateway class names.
 * @return array
 */
function cpgwip_register_gateway( $gateways ) {
	$gateways[] = 'CPGWIP_Gateway';
	return $gateways;
}

/**
 * The gateway instance WooCommerce made, or null.
 *
 * @return CPGWIP_Gateway|null
 */
function cpgwip_gateway() {
	if ( ! function_exists( 'WC' ) || ! class_exists( 'CPGWIP_Gateway' ) ) {
		return null;
	}
	$all = WC()->payment_gateways()->payment_gateways();
	return isset( $all['cpgwip_crypto'] ) ? $all['cpgwip_crypto'] : null;
}

add_action( 'woocommerce_blocks_loaded', 'cpgwip_blocks' );

/**
 * Register the payment method with the block-based checkout.
 *
 * @return void
 */
function cpgwip_blocks() {
	if ( ! class_exists( '\Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType' ) ) {
		return;
	}
	require_once __DIR__ . '/includes/class-cpgwip-blocks.php';
	add_action(
		'woocommerce_blocks_payment_method_type_registration',
		function ( $registry ) {
			$registry->register( new CPGWIP_Blocks() );
		}
	);
}

add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'cpgwip_action_links' );

/**
 * "Settings" link on the Plugins screen.
 *
 * @param array $links Links.
 * @return array
 */
function cpgwip_action_links( $links ) {
	$url = admin_url( 'admin.php?page=wc-settings&tab=checkout&section=cpgwip_crypto' );
	array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'crypto-payment-gateway-with-instant-payouts' ) . '</a>' );
	return $links;
}

/*
 * Backstop for payments whose confirmation never reached the store (a
 * firewall, a store on a private network): every 5 minutes, re-check the
 * store's unpaid orders of the last two days.
 */
add_filter( 'cron_schedules', 'cpgwip_cron_schedules' );

/**
 * A five-minute schedule.
 *
 * @param array $schedules Schedules.
 * @return array
 */
function cpgwip_cron_schedules( $schedules ) {
	if ( ! isset( $schedules['cpgwip_5min'] ) ) {
		$schedules['cpgwip_5min'] = array(
			'interval' => 300,
			'display'  => __( 'Every 5 minutes', 'crypto-payment-gateway-with-instant-payouts' ),
		);
	}
	return $schedules;
}

add_action( 'cpgwip_sync', 'cpgwip_run_sync' );

/**
 * Whether the store owner switched the payment method on.
 *
 * @return bool
 */
function cpgwip_enabled() {
	$settings = get_option( 'woocommerce_cpgwip_crypto_settings', array() );
	return is_array( $settings ) && isset( $settings['enabled'] ) && 'yes' === $settings['enabled'];
}

/**
 * Re-check unpaid orders. Does nothing (and contacts nobody) unless the
 * payment method is switched on and set up.
 *
 * @return void
 */
function cpgwip_run_sync() {
	if ( ! cpgwip_enabled() ) {
		return;
	}
	$gateway = cpgwip_gateway();
	if ( $gateway && 'yes' === $gateway->enabled && $gateway->configured() ) {
		$gateway->sync_open_orders();
	}
}

add_action( 'init', 'cpgwip_schedule' );

/**
 * Run the re-check only while the payment method is switched on.
 *
 * @return void
 */
function cpgwip_schedule() {
	$next = wp_next_scheduled( 'cpgwip_sync' );
	if ( ! cpgwip_enabled() ) {
		if ( $next ) {
			wp_clear_scheduled_hook( 'cpgwip_sync' );
		}
		return;
	}
	if ( ! $next ) {
		wp_schedule_event( time() + 300, 'cpgwip_5min', 'cpgwip_sync' );
	}
}

register_deactivation_hook( __FILE__, 'cpgwip_deactivate' );

/**
 * Stop the re-check on deactivation.
 *
 * @return void
 */
function cpgwip_deactivate() {
	wp_clear_scheduled_hook( 'cpgwip_sync' );
}
// Coin logos bundled in assets/coins (others show their ticker).
define( 'CPGWIP_COINS', array( 'BTC', 'ETH', 'USDT', 'USDC', 'LTC', 'TRX', 'BNB', 'SOL', 'XMR', 'BCH', 'DAI', 'POL', 'AVAX', 'DASH', 'TON' ) );

add_action( 'wp_ajax_cpgwip_sync_order', 'cpgwip_ajax_sync_order' );
add_action( 'wp_ajax_nopriv_cpgwip_sync_order', 'cpgwip_ajax_sync_order' );

/**
 * The payment page asks the store to re-check an order (after the buyer's
 * browser saw money arrive). The store asks the payment service itself, with
 * the payment's secret; nothing the browser says marks an order paid.
 *
 * @return void
 */
function cpgwip_ajax_sync_order() {
	check_ajax_referer( 'cpgwip_pay', 'nonce' );
	$order_id  = isset( $_POST['order_id'] ) ? absint( $_POST['order_id'] ) : 0;
	$order_key = isset( $_POST['order_key'] ) ? sanitize_text_field( wp_unslash( $_POST['order_key'] ) ) : '';
	$order     = $order_id ? wc_get_order( $order_id ) : false;
	if ( ! $order || '' === $order_key || ! hash_equals( $order->get_order_key(), $order_key ) || 'cpgwip_crypto' !== $order->get_payment_method() ) {
		wp_send_json_error( array( 'message' => __( 'Order not found.', 'crypto-payment-gateway-with-instant-payouts' ) ), 404 );
	}
	$gateway = cpgwip_gateway();
	if ( ! $gateway ) {
		wp_send_json_error( array( 'message' => __( 'Payments are unavailable.', 'crypto-payment-gateway-with-instant-payouts' ) ), 503 );
	}
	// At most one check per order every 10 seconds.
	$lock = 'cpgwip_sync_' . $order->get_id();
	if ( ! get_transient( $lock ) ) {
		set_transient( $lock, 1, 10 );
		$gateway->sync_order( $order );
		$order = wc_get_order( $order->get_id() );
	}
	wp_send_json_success(
		array(
			'paid'     => $order->is_paid(),
			'redirect' => $order->is_paid() ? $gateway->get_return_url( $order ) : '',
		)
	);
}

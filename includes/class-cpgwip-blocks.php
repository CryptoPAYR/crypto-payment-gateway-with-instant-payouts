<?php
/**
 * Block-based checkout support.
 *
 * @package CPGWIP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType;

/**
 * Registers the payment method with the Cart and Checkout blocks.
 */
final class CPGWIP_Blocks extends AbstractPaymentMethodType {

	/**
	 * Payment method id (the gateway id).
	 *
	 * @var string
	 */
	protected $name = 'cpgwip_crypto';

	/**
	 * Load the gateway settings.
	 *
	 * @return void
	 */
	public function initialize() {
		$this->settings = get_option( 'woocommerce_cpgwip_crypto_settings', array() );
	}

	/**
	 * Shown when the gateway itself would be offered.
	 *
	 * @return bool
	 */
	public function is_active() {
		$gateway = cpgwip_gateway();
		return $gateway ? $gateway->is_available() : false;
	}

	/**
	 * Script for the block checkout.
	 *
	 * @return string[]
	 */
	public function get_payment_method_script_handles() {
		wp_register_script(
			'cpgwip-blocks',
			plugins_url( 'assets/blocks.js', CPGWIP_FILE ),
			array( 'wc-blocks-registry', 'wp-element', 'wp-html-entities', 'wc-settings' ),
			CPGWIP_VERSION,
			true
		);
		return array( 'cpgwip-blocks' );
	}

	/**
	 * Data for the block checkout.
	 *
	 * @return array
	 */
	public function get_payment_method_data() {
		return array(
			'name'        => 'cpgwip_crypto',
			'title'       => isset( $this->settings['title'] ) ? $this->settings['title'] : __( 'Crypto', 'crypto-payment-gateway-with-instant-payouts' ),
			'description' => isset( $this->settings['description'] ) ? $this->settings['description'] : __( 'Pay with Bitcoin, USDT, Ethereum and 100+ coins.', 'crypto-payment-gateway-with-instant-payouts' ),
			'icon'        => plugins_url( 'assets/icon.svg', CPGWIP_FILE ),
			'supports'    => array( 'products' ),
		);
	}
}

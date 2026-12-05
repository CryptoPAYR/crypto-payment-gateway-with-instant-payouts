<?php
/**
 * The payment gateway.
 *
 * @package CPGWIP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Crypto Payment Gateway with Instant Payouts.
 *
 * Every payment is opened on the payment service and its money goes straight
 * to the wallet set in the settings. An order is marked paid only after the
 * store itself has asked the service (with the payment's secret) and heard
 * that it is paid: never because a browser or an unsigned request said so.
 */
class CPGWIP_Gateway extends WC_Payment_Gateway {

	/**
	 * Which payments this plugin takes: card, crypto or all.
	 */
	const MODE = 'crypto';

	/**
	 * Order meta: the current payment id.
	 */
	const META_TID = '_cpgwip_tid';

	/**
	 * Order meta: every payment opened for the order (id => secret).
	 */
	const META_PAYMENTS = '_cpgwip_payments';

	/**
	 * Order meta: the last paid share noted on the order.
	 */
	const META_RATIO = '_cpgwip_ratio';

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->id                 = 'cpgwip_crypto';
		$this->method_title       = __( 'Crypto Payment Gateway with Instant Payouts', 'crypto-payment-gateway-with-instant-payouts' );
		$this->method_description = cpgwip_method_description();
		$this->icon               = plugins_url( 'assets/icon.svg', CPGWIP_FILE );
		$this->has_fields         = false;
		$this->supports           = array( 'products' );

		$this->init_form_fields();
		$this->init_settings();

		$this->enabled     = $this->get_option( 'enabled' );
		$this->title       = $this->get_option( 'title' );
		$this->description = $this->get_option( 'description' );

		add_action( 'woocommerce_update_options_payment_gateways_' . $this->id, array( $this, 'process_admin_options' ) );
		add_action( 'woocommerce_api_cpgwip_crypto', array( $this, 'handle_callback' ) );
		add_action( 'woocommerce_thankyou_' . $this->id, array( $this, 'thankyou_page' ) );
		add_action( 'woocommerce_receipt_' . $this->id, array( $this, 'receipt_page' ) );
	}

	/**
	 * Settings.
	 *
	 * @return void
	 */
	public function init_form_fields() {
		$pairs   = CPGWIP_Api::payout_pairs( self::on_settings_screen() );
		$options = array( '' => __( 'Choose a coin and network…', 'crypto-payment-gateway-with-instant-payouts' ) );
		foreach ( $pairs as $key => $p ) {
			$options[ $key ] = $p['min'] > 0
				/* translators: 1: coin, 2: network, 3: smallest payout in USD. */
				? sprintf( __( '%1$s on %2$s (payouts from $%3$s)', 'crypto-payment-gateway-with-instant-payouts' ), $p['coin'], $p['label'], number_format_i18n( $p['min'], 2 ) )
				/* translators: 1: coin, 2: network. */
				: sprintf( __( '%1$s on %2$s', 'crypto-payment-gateway-with-instant-payouts' ), $p['coin'], $p['label'] );
		}

		$this->form_fields = array(
			'enabled'            => array(
				'title'   => __( 'Enable', 'crypto-payment-gateway-with-instant-payouts' ),
				'type'    => 'checkbox',
				'label'   => __( 'Take payments with this method', 'crypto-payment-gateway-with-instant-payouts' ),
				'default' => 'no',
			),
			'title'              => array(
				'title'       => __( 'Title', 'crypto-payment-gateway-with-instant-payouts' ),
				'type'        => 'text',
				'default'     => __( 'Crypto', 'crypto-payment-gateway-with-instant-payouts' ),
				'desc_tip'    => true,
				'description' => __( 'What customers see at checkout.', 'crypto-payment-gateway-with-instant-payouts' ),
			),
			'description'        => array(
				'title'   => __( 'Description', 'crypto-payment-gateway-with-instant-payouts' ),
				'type'    => 'textarea',
				'default' => __( 'Pay with Bitcoin, USDT, Ethereum and 100+ coins.', 'crypto-payment-gateway-with-instant-payouts' ),
			),
			'payout_title'       => array(
				'title'       => __( 'Where your money goes', 'crypto-payment-gateway-with-instant-payouts' ),
				'type'        => 'title',
				'description' => __( 'Payments are sent on to your own wallet automatically. Very small amounts wait until they reach the minimum payout for your coin, then go out together. No account, no sign-up and no waiting for approval.', 'crypto-payment-gateway-with-instant-payouts' ),
			),
			'email'              => array(
				'title'       => __( 'Your email', 'crypto-payment-gateway-with-instant-payouts' ),
				'type'        => 'email',
				'default'     => get_option( 'admin_email' ),
				'desc_tip'    => true,
				'description' => __( 'Your payments are kept under this email. It is never shown to customers.', 'crypto-payment-gateway-with-instant-payouts' ),
			),
			'wallet_pair'        => array(
				'title'   => __( 'Payout coin', 'crypto-payment-gateway-with-instant-payouts' ),
				'type'    => 'select',
				'class'   => 'wc-enhanced-select',
				'default' => '',
				'options' => $options,
			),
			'wallet_address'     => array(
				'title'       => __( 'Your wallet address', 'crypto-payment-gateway-with-instant-payouts' ),
				'type'        => 'text',
				'default'     => '',
				'desc_tip'    => true,
				'description' => __( 'Your own wallet for the coin and network above. Double-check it: payouts to a wrong address can\'t be reversed.', 'crypto-payment-gateway-with-instant-payouts' ),
				'custom_attributes' => array(
					'autocomplete' => 'off',
					'spellcheck'   => 'false',
				),
			),
			'fee_payer'          => array(
				'title'       => __( 'Service fee (7%)', 'crypto-payment-gateway-with-instant-payouts' ),
				'type'        => 'select',
				'default'     => 'buyer',
				'options'     => array(
					'buyer'    => __( 'The customer pays it on top of the order', 'crypto-payment-gateway-with-instant-payouts' ),
					'merchant' => __( 'I pay it (it comes out of my payout)', 'crypto-payment-gateway-with-instant-payouts' ),
				),
			),
			'orders_title'       => array(
				'title' => __( 'Orders', 'crypto-payment-gateway-with-instant-payouts' ),
				'type'  => 'title',
			),
			'complete_underpaid' => array(
				'title'       => __( 'Paid short', 'crypto-payment-gateway-with-instant-payouts' ),
				'type'        => 'checkbox',
				'label'       => __( 'Complete orders that were only partly paid when the payment window closed', 'crypto-payment-gateway-with-instant-payouts' ),
				'default'     => 'no',
				'desc_tip'    => true,
				'description' => __( 'Off: such an order goes on hold with what arrived in a note, so nothing ships until you decide.', 'crypto-payment-gateway-with-instant-payouts' ),
			),
			'debug'              => array(
				'title'   => __( 'Log', 'crypto-payment-gateway-with-instant-payouts' ),
				'type'    => 'checkbox',
				'label'   => __( 'Write a log (WooCommerce → Status → Logs)', 'crypto-payment-gateway-with-instant-payouts' ),
				'default' => 'no',
			),
		);
	}

	/**
	 * Whether this request is this gateway's own settings screen in the admin.
	 *
	 * @return bool
	 */
	public static function on_settings_screen() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only screen check.
		$page    = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		$section = isset( $_GET['section'] ) ? sanitize_key( wp_unslash( $_GET['section'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		return is_admin() && 'wc-settings' === $page && 'cpgwip_crypto' === $section && current_user_can( 'manage_woocommerce' );
	}

	/**
	 * Save settings, refusing a wallet that can't be right.
	 *
	 * @return bool
	 */
	public function process_admin_options() {
		$saved = parent::process_admin_options();
		$this->init_settings();
		$email = (string) $this->get_option( 'email' );
		$pair  = (string) $this->get_option( 'wallet_pair' );
		$addr  = trim( (string) $this->get_option( 'wallet_address' ) );
		$this->update_option( 'wallet_address', $addr );

		$problem = '';
		if ( ! is_email( $email ) ) {
			$problem = __( 'Enter your email.', 'crypto-payment-gateway-with-instant-payouts' );
		} elseif ( '' === $pair || false === strpos( $pair, '|' ) ) {
			$problem = __( 'Choose the coin and network you want to be paid in.', 'crypto-payment-gateway-with-instant-payouts' );
		} else {
			list( , $network ) = explode( '|', $pair );
			if ( '' === $addr ) {
				$problem = __( 'Enter your wallet address.', 'crypto-payment-gateway-with-instant-payouts' );
			} elseif ( ! CPGWIP_Api::plausible_address( $addr, $network ) ) {
				$problem = __( 'That wallet address doesn\'t look right for the network you chose.', 'crypto-payment-gateway-with-instant-payouts' );
			}
		}
		if ( '' !== $problem ) {
			if ( 'yes' === $this->get_option( 'enabled' ) ) {
				$this->update_option( 'enabled', 'no' );
				$problem .= ' ' . __( 'The payment method was switched off until this is fixed.', 'crypto-payment-gateway-with-instant-payouts' );
			}
			WC_Admin_Settings::add_error( $problem );
		}
		return $saved;
	}

	/**
	 * Whether the settings are complete.
	 *
	 * @return bool
	 */
	public function configured() {
		$pair = (string) $this->get_option( 'wallet_pair' );
		return is_email( (string) $this->get_option( 'email' ) ) && false !== strpos( $pair, '|' ) && '' !== trim( (string) $this->get_option( 'wallet_address' ) );
	}

	/**
	 * Offered at checkout only when set up, and for USD orders only within
	 * the service's limits ($5 to $10,000). Other currencies are checked by
	 * the service when the payment opens.
	 *
	 * @return bool
	 */
	public function is_available() {
		if ( ! parent::is_available() || ! $this->configured() ) {
			return false;
		}
		if ( WC()->cart && 'USD' === get_woocommerce_currency() && ! is_wc_endpoint_url( 'order-pay' ) ) {
			$total = (float) WC()->cart->get_total( 'edit' );
			if ( $total > 0 && ( $total < 5 || $total > 10000 ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Settings screen: a line on what the method does before the fields.
	 *
	 * @return void
	 */
	public function admin_options() {
		echo '<h2>' . esc_html( $this->get_method_title() ) . '</h2>';
		echo wp_kses_post( wpautop( $this->get_method_description() ) );
		if ( ! $this->configured() ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'Add your email, payout coin and wallet address below to start taking payments.', 'crypto-payment-gateway-with-instant-payouts' ) . '</p></div>';
		}
		echo '<table class="form-table">';
		$this->generate_settings_html( $this->get_form_fields(), true );
		echo '</table>';
	}

	/**
	 * Open the payment and send the customer to pay.
	 *
	 * @param int $order_id Order id.
	 * @return array
	 */
	public function process_payment( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return array( 'result' => 'failure' );
		}
		if ( ! $this->configured() ) {
			wc_add_notice( __( 'This payment method isn\'t set up yet. Please choose another one.', 'crypto-payment-gateway-with-instant-payouts' ), 'error' );
			return array( 'result' => 'failure' );
		}

		$view = $this->current_payment( $order );
		if ( ! $view ) {
			$view = $this->open_payment( $order );
			if ( is_wp_error( $view ) ) {
				/* translators: %s: reason from the payment service. */
				wc_add_notice( sprintf( __( 'The payment could not be started: %s', 'crypto-payment-gateway-with-instant-payouts' ), $view->get_error_message() ), 'error' );
				return array( 'result' => 'failure' );
			}
		}

		return array(
			'result'   => 'success',
			'redirect' => $order->get_checkout_payment_url( true ),
		);
	}

	/**
	 * The order's payment if it can still be paid and still matches the
	 * order (a customer who comes back to pay gets the same one).
	 *
	 * @param WC_Order $order Order.
	 * @return array|null
	 */
	protected function current_payment( $order ) {
		$tid      = (string) $order->get_meta( self::META_TID );
		$payments = $this->payments( $order );
		if ( '' === $tid || empty( $payments[ $tid ] ) ) {
			return null;
		}
		$view = CPGWIP_Api::request( 'GET', 'status', array( 'tid' => $tid ), $payments[ $tid ] );
		if ( is_wp_error( $view ) || ! in_array( strtoupper( (string) ( $view['status'] ?? '' ) ), array( 'OPEN', 'PARTIAL' ), true ) ) {
			return null;
		}
		if ( ! $this->matches_order( $order, $view ) ) {
			return null;
		}
		$expires = isset( $view['expires_at'] ) ? strtotime( (string) $view['expires_at'] ) : 0;
		if ( $expires && $expires < time() + 600 ) {
			return null;
		}
		return $view;
	}

	/**
	 * Open a payment for the order.
	 *
	 * @param WC_Order $order Order.
	 * @return array|WP_Error
	 */
	protected function open_payment( $order ) {
		list( $coin, $network ) = explode( '|', (string) $this->get_option( 'wallet_pair' ) );

		$body = array(
			'email'        => (string) $this->get_option( 'email' ),
			'order_id'     => 'WC-' . $order->get_id(),
			'amount'       => wc_format_decimal( $order->get_total(), wc_get_price_decimals() ),
			'currency'     => $order->get_currency(),
			'wallet'       => array(
				'address' => trim( (string) $this->get_option( 'wallet_address' ) ),
				'coin'    => $coin,
				'network' => $network,
			),
			'fee_payer'    => 'merchant' === $this->get_option( 'fee_payer' ) ? 'merchant' : 'buyer',
			'allow'        => self::MODE,
			'callback_url' => WC()->api_request_url( 'cpgwip_crypto' ),
			'success_url'  => $this->get_return_url( $order ),
			'failed_url'   => $order->get_cancel_order_url_raw(),
		);

		$view = CPGWIP_Api::request( 'POST', 'create', $body );
		// A store the service can't reach (a test site on a private network)
		// still works: payments are then confirmed by the store checking.
		if ( is_wp_error( $view ) && false !== strpos( $view->get_error_message(), 'callback_url' ) ) {
			unset( $body['callback_url'] );
			$view = CPGWIP_Api::request( 'POST', 'create', $body );
		}
		if ( is_wp_error( $view ) ) {
			$this->log( 'Payment for order ' . $order->get_id() . ' refused: ' . $view->get_error_message() );
			return $view;
		}
		if ( empty( $view['tid'] ) || empty( $view['secret'] ) ) {
			return new WP_Error( 'cpgwip_api', __( 'The payment service gave an unexpected answer. Please try again.', 'crypto-payment-gateway-with-instant-payouts' ) );
		}

		$payments                  = $this->payments( $order );
		$payments[ $view['tid'] ]  = (string) $view['secret'];
		$order->update_meta_data( self::META_PAYMENTS, $payments );
		$order->update_meta_data( self::META_TID, (string) $view['tid'] );
		$order->save();
		if ( empty( $view['reused'] ) ) {
			/* translators: %s: payment id. */
			$order->add_order_note( sprintf( __( 'Payment started (%s). Waiting for the customer to pay.', 'crypto-payment-gateway-with-instant-payouts' ), $view['tid'] ) );
		}
		$this->log( 'Order ' . $order->get_id() . ': payment ' . $view['tid'] . ( empty( $view['reused'] ) ? ' opened' : ' reused' ) );
		return $view;
	}

	/**
	 * Payments opened for an order: id => secret.
	 *
	 * @param WC_Order $order Order.
	 * @return array
	 */
	protected function payments( $order ) {
		$p = $order->get_meta( self::META_PAYMENTS );
		return is_array( $p ) ? $p : array();
	}

	/**
	 * Whether the service's payment is for this order's amount and currency.
	 *
	 * @param WC_Order $order Order.
	 * @param array    $view  Payment.
	 * @return bool
	 */
	protected function matches_order( $order, $view ) {
		return isset( $view['currency'], $view['amount'] )
			&& strtoupper( (string) $view['currency'] ) === strtoupper( $order->get_currency() )
			&& abs( (float) $view['amount'] - (float) $order->get_total() ) < 0.01;
	}

	/**
	 * Callback from the payment service. Checked against the payment's own
	 * secret, then the payment is read back from the service: the order
	 * follows what the service says, not what the request body says.
	 *
	 * @return void
	 */
	public function handle_callback() {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- the raw body is needed to check its signature.
		$raw   = (string) file_get_contents( 'php://input' );
		$ts    = isset( $_SERVER['HTTP_X_CRYPTOPAYR_TIMESTAMP'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_CRYPTOPAYR_TIMESTAMP'] ) ) : '';
		$sig   = isset( $_SERVER['HTTP_X_CRYPTOPAYR_SIGNATURE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_CRYPTOPAYR_SIGNATURE'] ) ) : '';
		$event = json_decode( $raw, true );

		$tid   = is_array( $event ) && isset( $event['tid'] ) ? sanitize_text_field( (string) $event['tid'] ) : '';
		$ref   = is_array( $event ) && isset( $event['order_id'] ) ? (string) $event['order_id'] : '';
		$order = preg_match( '/^WC-(\d+)$/', $ref, $m ) ? wc_get_order( (int) $m[1] ) : false;
		if ( ! $order || $order->get_payment_method() !== $this->id ) {
			$this->reply( 200, 'unknown order' );
		}
		$payments = $this->payments( $order );
		$secret   = isset( $payments[ $tid ] ) ? (string) $payments[ $tid ] : '';
		if ( ! CPGWIP_Api::signature_ok( $raw, $ts, $sig, $secret ) ) {
			$this->log( 'Callback for order ' . $order->get_id() . ' refused: bad signature' );
			$this->reply( 401, 'bad signature' );
		}
		if ( 0 !== strpos( (string) ( $event['event'] ?? '' ), 'payment.' ) ) {
			$this->reply( 200, 'ok' );
		}
		$view = CPGWIP_Api::request( 'GET', 'status', array( 'tid' => $tid ), $secret );
		if ( is_wp_error( $view ) ) {
			// Not answered: the service sends the callback again later.
			$this->reply( 503, 'try again' );
		}
		$this->apply( $order, $view, $tid );
		$this->reply( 200, 'ok' );
	}

	/**
	 * End a callback request.
	 *
	 * @param int    $code HTTP status.
	 * @param string $text Body.
	 * @return void
	 */
	protected function reply( $code, $text ) {
		status_header( $code );
		header( 'Content-Type: text/plain; charset=utf-8' );
		echo esc_html( $text );
		exit;
	}

	/**
	 * Ask the service about the order's current payment and update the order.
	 *
	 * @param WC_Order $order Order.
	 * @return void
	 */
	public function sync_order( $order ) {
		$tid      = (string) $order->get_meta( self::META_TID );
		$payments = $this->payments( $order );
		if ( '' === $tid || empty( $payments[ $tid ] ) || $order->is_paid() ) {
			return;
		}
		$view = CPGWIP_Api::request( 'GET', 'status', array( 'tid' => $tid ), $payments[ $tid ] );
		if ( ! is_wp_error( $view ) ) {
			$this->apply( $order, $view, $tid );
		}
	}

	/**
	 * Re-check the unpaid orders of the last two days (cron).
	 *
	 * @return void
	 */
	public function sync_open_orders() {
		if ( ! function_exists( 'wc_get_orders' ) ) {
			return;
		}
		$orders = wc_get_orders(
			array(
				'payment_method' => $this->id,
				'status'         => array( 'pending' ),
				'date_created'   => '>' . ( time() - 2 * DAY_IN_SECONDS ),
				'limit'          => 25,
				'orderby'        => 'date',
				'order'          => 'DESC',
			)
		);
		foreach ( $orders as $order ) {
			if ( $order->get_meta( self::META_TID ) ) {
				$this->sync_order( $order );
			}
		}
	}

	/**
	 * Bring the order in line with the payment.
	 *
	 * @param WC_Order $order Order.
	 * @param array    $view  Payment as the service shows it.
	 * @param string   $tid   Payment id.
	 * @return void
	 */
	protected function apply( $order, $view, $tid ) {
		$status = strtoupper( (string) ( $view['status'] ?? '' ) );
		$ratio  = isset( $view['paid_ratio'] ) ? (float) $view['paid_ratio'] : 0.0;
		$paid   = isset( $view['amount_paid_usd'] ) ? (float) $view['amount_paid_usd'] : 0.0;
		$latest = (string) $order->get_meta( self::META_TID ) === $tid;
		$this->log( 'Order ' . $order->get_id() . ': payment ' . $tid . ' is ' . $status . ' (' . round( $ratio * 100, 2 ) . '% paid)' );

		if ( 'COMPLETED' === $status ) {
			if ( $order->is_paid() ) {
				return;
			}
			if ( ! $this->matches_order( $order, $view ) ) {
				/* translators: %s: payment id. */
				$order->update_status( 'on-hold', sprintf( __( 'Payment %s is paid, but for a different amount or currency than this order now has. Check the order before shipping.', 'crypto-payment-gateway-with-instant-payouts' ), $tid ) );
				return;
			}
			$order->payment_complete( $tid );
			/* translators: %s: payment id. */
			$order->add_order_note( sprintf( __( 'Payment received (%s). Your share is on its way to your wallet.', 'crypto-payment-gateway-with-instant-payouts' ), $tid ) );
			return;
		}

		if ( 'PARTIAL' === $status ) {
			$noted = (float) $order->get_meta( self::META_RATIO );
			if ( $ratio > $noted + 0.0001 ) {
				$order->update_meta_data( self::META_RATIO, $ratio );
				$order->save();
				/* translators: 1: share paid in percent, 2: amount in USD, 3: payment id. */
				$order->add_order_note( sprintf( __( 'Part paid: %1$s%% so far ($%2$s, %3$s). Waiting for the rest.', 'crypto-payment-gateway-with-instant-payouts' ), number_format_i18n( $ratio * 100, 2 ), number_format_i18n( $paid, 2 ), $tid ) );
			}
			return;
		}

		if ( 'UNDERPAID' === $status ) {
			if ( $order->is_paid() || $order->has_status( 'on-hold' ) ) {
				return;
			}
			$order->update_meta_data( self::META_RATIO, $ratio );
			$order->save();
			if ( 'yes' === $this->get_option( 'complete_underpaid' ) ) {
				$order->payment_complete( $tid );
				/* translators: 1: share paid in percent, 2: amount in USD, 3: payment id. */
				$order->add_order_note( sprintf( __( 'Paid short: %1$s%% of the order arrived ($%2$s, %3$s). Completed as set in the payment settings.', 'crypto-payment-gateway-with-instant-payouts' ), number_format_i18n( $ratio * 100, 2 ), number_format_i18n( $paid, 2 ), $tid ) );
			} else {
				/* translators: 1: share paid in percent, 2: amount in USD, 3: payment id. */
				$order->update_status( 'on-hold', sprintf( __( 'Paid short: only %1$s%% of the order arrived ($%2$s, %3$s) before the payment window closed. Collect the rest or refund the customer, then complete the order yourself.', 'crypto-payment-gateway-with-instant-payouts' ), number_format_i18n( $ratio * 100, 2 ), number_format_i18n( $paid, 2 ), $tid ) );
			}
			return;
		}

		if ( 'EXPIRED' === $status && $latest && $order->has_status( 'pending' ) ) {
			/* translators: %s: payment id. */
			$order->update_status( 'failed', sprintf( __( 'Payment %s expired without being paid.', 'crypto-payment-gateway-with-instant-payouts' ), $tid ) );
		}
	}

	/**
	 * Back from paying: check the payment once, and say where it stands.
	 *
	 * @param int $order_id Order id.
	 * @return void
	 */
	public function thankyou_page( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order || $order->get_payment_method() !== $this->id ) {
			return;
		}
		if ( ! $order->is_paid() ) {
			$this->sync_order( $order );
			$order = wc_get_order( $order_id );
		}
		if ( $order->is_paid() ) {
			echo '<p class="cpgwip-note">' . esc_html__( 'Your payment was received. Thank you!', 'crypto-payment-gateway-with-instant-payouts' ) . '</p>';
		} elseif ( $order->has_status( 'pending' ) ) {
			echo '<p class="cpgwip-note">' . esc_html__( 'We\'re waiting for your payment to be confirmed. You\'ll get an email as soon as it is.', 'crypto-payment-gateway-with-instant-payouts' ) . '</p>';
		}
	}

	/**
	 * The on-site crypto payment page (order-pay endpoint).
	 *
	 * @param int $order_id Order id.
	 * @return void
	 */
	public function receipt_page( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return;
		}
		if ( $order->is_paid() ) {
			echo '<p>' . esc_html__( 'Your payment was received. Thank you!', 'crypto-payment-gateway-with-instant-payouts' ) . '</p>';
			return;
		}
		$tid = (string) $order->get_meta( self::META_TID );
		if ( '' === $tid ) {
			echo '<p>' . esc_html__( 'This payment could not be found. Please go back and try again.', 'crypto-payment-gateway-with-instant-payouts' ) . '</p>';
			return;
		}

		$url = plugins_url( 'assets/', CPGWIP_FILE );
		wp_enqueue_style( 'cpgwip-pay', $url . 'pay.css', array(), CPGWIP_VERSION );
		wp_enqueue_script( 'cpgwip-qrcode', $url . 'qrcode.js', array(), CPGWIP_VERSION, true );
		wp_enqueue_script( 'cpgwip-pay', $url . 'pay.js', array( 'cpgwip-qrcode' ), CPGWIP_VERSION, true );
		wp_localize_script(
			'cpgwip-pay',
			'cpgwipPay',
			array(
				'api'       => CPGWIP_Api::base() . '/api/v1/reseller/',
				'tid'       => $tid,
				'ajaxUrl'   => admin_url( 'admin-ajax.php' ),
				'nonce'     => wp_create_nonce( 'cpgwip_pay' ),
				'orderId'   => $order->get_id(),
				'orderKey'  => $order->get_order_key(),
				'returnUrl' => $this->get_return_url( $order ),
				'icons'     => $url . 'coins/',
				'iconList'  => CPGWIP_COINS,
				'popular'   => array( 'USDT', 'USDC', 'BTC', 'ETH', 'LTC', 'TRX', 'BNB', 'SOL', 'TON', 'XMR', 'BCH', 'DAI', 'POL', 'AVAX', 'DASH' ),
				'i18n'      => array(
					'heading'     => __( 'Pay with crypto', 'crypto-payment-gateway-with-instant-payouts' ),
					'coin'        => __( 'Coin', 'crypto-payment-gateway-with-instant-payouts' ),
					'network'     => __( 'Network', 'crypto-payment-gateway-with-instant-payouts' ),
					'networkHint' => __( 'Pick the network your wallet or exchange sends on.', 'crypto-payment-gateway-with-instant-payouts' ),
					'tooSmall'    => __( '(amount too small)', 'crypto-payment-gateway-with-instant-payouts' ),
					'continue'    => __( 'Continue', 'crypto-payment-gateway-with-instant-payouts' ),
					'loading'     => __( 'Loading…', 'crypto-payment-gateway-with-instant-payouts' ),
					'send'        => __( 'Send exactly', 'crypto-payment-gateway-with-instant-payouts' ),
					'to'          => __( 'To this address', 'crypto-payment-gateway-with-instant-payouts' ),
					'onNetwork'   => __( 'Network', 'crypto-payment-gateway-with-instant-payouts' ),
					'copy'        => __( 'Copy', 'crypto-payment-gateway-with-instant-payouts' ),
					'copied'      => __( 'Copied', 'crypto-payment-gateway-with-instant-payouts' ),
					/* translators: 1: coin, 2: network. */
					'onlySend'    => __( 'Send only %1$s on the %2$s network to this address. Anything else is lost.', 'crypto-payment-gateway-with-instant-payouts' ),
					'priceHeld'   => __( 'Price held for', 'crypto-payment-gateway-with-instant-payouts' ),
					'priceGone'   => __( 'The price hold ended. Get a new amount before you send.', 'crypto-payment-gateway-with-instant-payouts' ),
					'newQuote'    => __( 'Get a new amount', 'crypto-payment-gateway-with-instant-payouts' ),
					'waiting'     => __( 'Waiting for your payment…', 'crypto-payment-gateway-with-instant-payouts' ),
					'seen'        => __( 'Payment seen, waiting for confirmations…', 'crypto-payment-gateway-with-instant-payouts' ),
					/* translators: 1: amount received, 2: amount due, 3: coin, 4: amount still to send. */
					'partial'     => __( 'Received %1$s of %2$s %3$s. Please send the remaining %4$s %3$s to the same address.', 'crypto-payment-gateway-with-instant-payouts' ),
					'confirmed'   => __( 'Payment received! Taking you to your order…', 'crypto-payment-gateway-with-instant-payouts' ),
					'closed'      => __( 'This payment has expired. Please contact the shop.', 'crypto-payment-gateway-with-instant-payouts' ),
					'other'       => __( 'Pay with another coin', 'crypto-payment-gateway-with-instant-payouts' ),
					'none'        => __( 'Crypto payments are unavailable right now. Please try again shortly.', 'crypto-payment-gateway-with-instant-payouts' ),
					'error'       => __( 'Something went wrong. Please try again.', 'crypto-payment-gateway-with-instant-payouts' ),
				),
			)
		);
		echo '<div id="cpgwip-pay" class="cpgwip-pay"><noscript>' . esc_html__( 'Please turn on JavaScript to pay.', 'crypto-payment-gateway-with-instant-payouts' ) . '</noscript></div>';
	}

	/**
	 * Debug log.
	 *
	 * @param string $message Line.
	 * @return void
	 */
	protected function log( $message ) {
		if ( 'yes' === $this->get_option( 'debug' ) && function_exists( 'wc_get_logger' ) ) {
			wc_get_logger()->info( $message, array( 'source' => 'crypto-payment-gateway-with-instant-payouts' ) );
		}
	}
}

/**
 * The method's description on the settings screen.
 *
 * @return string
 */
function cpgwip_method_description() {
	return __( 'Bitcoin, USDT, Ethereum and 100+ coins, paid on your own store: customers pick a coin and network and get a QR code, the address and the exact amount to send. No account needed, and payments are sent on to your wallet automatically.', 'crypto-payment-gateway-with-instant-payouts' );
}

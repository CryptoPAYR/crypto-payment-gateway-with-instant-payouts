<?php
/**
 * Client for the payment service API.
 *
 * @package CPGWIP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Talks to the keyless payments API at cryptopayr.com. No account or API key:
 * each payment carries its own secret, which signs its callbacks.
 */
class CPGWIP_Api {

	/**
	 * Service address. Filterable for a test server.
	 *
	 * @return string
	 */
	public static function base() {
		return untrailingslashit( (string) apply_filters( 'cpgwip_api_base', 'https://cryptopayr.com' ) );
	}

	/**
	 * One API call. Returns the answer's `data` or a WP_Error carrying the
	 * service's own message (safe to show to a buyer).
	 *
	 * @param string $method GET or POST.
	 * @param string $path   Endpoint under /api/v1/reseller/.
	 * @param array  $args   Query (GET) or JSON body (POST).
	 * @param string $secret Payment secret, for the private view.
	 * @return array|WP_Error
	 */
	public static function request( $method, $path, $args = array(), $secret = '' ) {
		$url     = self::base() . '/api/v1/reseller/' . $path;
		$headers = array(
			'Accept'     => 'application/json',
			'User-Agent' => 'crypto-payment-gateway-with-instant-payouts/' . CPGWIP_VERSION,
		);
		if ( '' !== $secret ) {
			$headers['X-Reseller-Secret'] = $secret;
		}
		$req = array(
			'method'  => $method,
			'timeout' => 30,
			'headers' => $headers,
		);
		if ( 'GET' === $method ) {
			if ( $args ) {
				$url .= '?' . http_build_query( $args, '', '&', PHP_QUERY_RFC3986 );
			}
		} else {
			$req['headers']['Content-Type'] = 'application/json';
			$req['body']                    = wp_json_encode( $args );
		}

		$res = wp_remote_request( $url, $req );
		if ( is_wp_error( $res ) ) {
			return new WP_Error( 'cpgwip_http', __( 'The payment service could not be reached. Please try again.', 'crypto-payment-gateway-with-instant-payouts' ), array( 'detail' => $res->get_error_message() ) );
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		$data = json_decode( (string) wp_remote_retrieve_body( $res ), true );
		if ( ! is_array( $data ) || $code >= 400 || ! isset( $data['status'] ) || 'success' !== $data['status'] ) {
			$msg = is_array( $data ) && ! empty( $data['error'] ) ? (string) $data['error'] : __( 'The payment service gave an unexpected answer. Please try again.', 'crypto-payment-gateway-with-instant-payouts' );
			return new WP_Error( 'cpgwip_api', $msg, array( 'status' => $code ) );
		}
		return isset( $data['data'] ) && is_array( $data['data'] ) ? $data['data'] : array();
	}

	/**
	 * Wallets the service can pay out to: coin/network => minimum payout (USD).
	 * Cached for 12 hours; a short built-in list if the service is unreachable.
	 * The service is only asked when $fetch is true, which the gateway passes
	 * on its own settings screen; everywhere else (checkout, cron) the cached
	 * or built-in list is used, so nothing is sent before the store owner
	 * opens the settings.
	 *
	 * @param bool $fetch Ask the service when nothing is cached.
	 * @return array
	 */
	public static function payout_pairs( $fetch = false ) {
		$cached = get_transient( 'cpgwip_payout_pairs' );
		if ( is_array( $cached ) && $cached ) {
			return $cached;
		}
		$pairs = array();
		$data  = $fetch ? self::request( 'GET', 'pairs' ) : null;
		if ( is_array( $data ) && ! empty( $data['payout'] ) && is_array( $data['payout'] ) ) {
			foreach ( $data['payout'] as $p ) {
				if ( empty( $p['coin'] ) || empty( $p['network'] ) ) {
					continue;
				}
				$key           = strtoupper( $p['coin'] ) . '|' . strtoupper( $p['network'] );
				$pairs[ $key ] = array(
					'coin'    => strtoupper( $p['coin'] ),
					'network' => strtoupper( $p['network'] ),
					'label'   => isset( $p['network_label'] ) ? (string) $p['network_label'] : strtoupper( $p['network'] ),
					'min'     => isset( $p['min_forward_usd'] ) ? (float) $p['min_forward_usd'] : 0,
				);
			}
		}
		if ( $pairs ) {
			set_transient( 'cpgwip_payout_pairs', $pairs, 12 * HOUR_IN_SECONDS );
			return $pairs;
		}
		$fallback = array(
			'USDC|POLYGON' => 'Polygon',
			'USDC|BSC'     => 'BNB Smart Chain',
			'USDC|ETH'     => 'Ethereum',
			'BTC|BTC'      => 'Bitcoin',
			'ETH|ETH'      => 'Ethereum',
			'LTC|LTC'      => 'Litecoin',
			'TRX|TRON'     => 'TRON',
			'SOL|SOL'      => 'Solana',
		);
		foreach ( $fallback as $key => $label ) {
			list( $coin, $net ) = explode( '|', $key );
			$pairs[ $key ]      = array(
				'coin'    => $coin,
				'network' => $net,
				'label'   => $label,
				'min'     => 0,
			);
		}
		return $pairs;
	}

	/**
	 * Whether an address can be right for a network (shape only; the service
	 * checks it again).
	 *
	 * @param string $address Address.
	 * @param string $network Network code.
	 * @return bool
	 */
	public static function plausible_address( $address, $network ) {
		$a = trim( (string) $address );
		if ( strlen( $a ) < 12 || strlen( $a ) > 128 || ! preg_match( '/^[A-Za-z0-9:_\-]+$/', $a ) ) {
			return false;
		}
		$n = strtoupper( (string) $network );
		if ( in_array( $n, array( 'ETH', 'BSC', 'POLYGON', 'ARBITRUM', 'AVALANCHE', 'AVAXC', 'BASE', 'OPTIMISM', 'OP', 'LINEA', 'ZKSYNC', 'FTM', 'CELO' ), true ) ) {
			return (bool) preg_match( '/^0x[0-9a-fA-F]{40}$/', $a );
		}
		if ( 'TRON' === $n || 'TRX' === $n ) {
			return (bool) preg_match( '/^T[1-9A-HJ-NP-Za-km-z]{33}$/', $a );
		}
		return true;
	}

	/**
	 * Check a callback's signature: hex HMAC-SHA256 of "{timestamp}.{body}"
	 * keyed with the payment's secret.
	 *
	 * @param string $body      Raw body.
	 * @param string $timestamp X-CryptoPayr-Timestamp.
	 * @param string $signature X-CryptoPayr-Signature.
	 * @param string $secret    Payment secret.
	 * @return bool
	 */
	public static function signature_ok( $body, $timestamp, $signature, $secret ) {
		if ( '' === $secret || '' === $signature || ! ctype_digit( (string) $timestamp ) ) {
			return false;
		}
		return hash_equals( hash_hmac( 'sha256', $timestamp . '.' . $body, $secret ), strtolower( $signature ) );
	}
}

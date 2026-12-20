<?php
/**
 * Pluggable settlement adapters (Mock, x402, L402) and registry.
 *
 * @package AgentToll
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Settlement Adapter.
 */
interface AgentToll_Settlement_Adapter {

	/** Machine identifier stored in settings, e.g. "mock", "x402", "l402". */
	public function id(): string;

	/** Protocol identifier advertised in X-Payment-Protocol and JSON bodies. */
	public function protocol(): string;

	/** Human-readable label for the admin settings dropdown. */
	public function label(): string;

	/**
	 * Adapter-specific fields included under `payment.body` / `payment` in 402 challenges.
	 *
	 * @param string $resource Resource.
	 * @param string $price Price.
	 * @param string $currency Currency.
	 * @return array<string,mixed>
	 */
	public function challenge_data( string $resource, string $price, string $currency ): array;

	/**
	 * Validate payment proof on POST /verify or direct resource request.
	 *
	 * @param WP_REST_Request $request Request.
	 * @param string          $resource Resource.
	 * @param string          $price Price.
	 * @param string          $currency Currency.
	 * @return bool|WP_Error True if settled, false or WP_Error on failure.
	 */
	public function verify( WP_REST_Request $request, string $resource, string $price, string $currency );
}

/**
 * Optional capability interface for adapters that emit spec-compliant 402 headers
 * (e.g. x402 PAYMENT-REQUIRED, L402 WWW-Authenticate) and return settlement receipts.
 */
interface AgentToll_Spec_Headers_Adapter {

	/**
	 * Spec-compliant HTTP headers to emit on a 402 challenge.
	 *
	 * @param string $resource Resource.
	 * @param string $price Price.
	 * @param string $currency Currency.
	 * @param string $request_url Request url.
	 * @return array<string,string>
	 */
	public function challenge_headers( string $resource, string $price, string $currency, string $request_url ): array;

	/**
	 * Last settlement receipt (e.g. transaction hash, network, payer) if available.
	 *
	 * @return array<string,mixed>|null
	 */
	public function last_receipt(): ?array;
}

/**
 * Default v0.1/dev adapter: issues tokens without real payment.
 */
final class AgentToll_Mock_Adapter implements AgentToll_Settlement_Adapter {

	/**
	 * Id.
	 */
	public function id(): string {
		return 'mock';
	}

	/**
	 * Protocol.
	 */
	public function protocol(): string {
		return 'x402-mock';
	}

	/**
	 * Label.
	 */
	public function label(): string {
		return __( 'Mock (dev / protocol testing only)', 'agenttoll' );
	}

	/**
	 * Challenge data.
	 *
	 * @param string $resource Resource.
	 * @param string $price Price.
	 * @param string $currency Currency.
	 */
	public function challenge_data( string $resource, string $price, string $currency ): array {
		return array(
			'body' => array(
				'resource'      => $resource,
				'payment_proof' => '<settlement proof; ignored by the mock adapter>',
			),
		);
	}

	/**
	 * Verify.
	 *
	 * @param WP_REST_Request $request Request.
	 * @param string          $resource Resource.
	 * @param string          $price Price.
	 * @param string          $currency Currency.
	 */
	public function verify( WP_REST_Request $request, string $resource, string $price, string $currency ) {
		return true;
	}
}

/**
 * X402 adapter: verifies EVM/USDC payment payloads via a configured facilitator URL
 * or custom `agenttoll_x402_verify_proof` filter.
 */
final class AgentToll_X402_Adapter implements AgentToll_Settlement_Adapter, AgentToll_Spec_Headers_Adapter {

	/**
	 * $receipt.
	 *
	 * @var array<string,mixed>|null
	 */
	private ?array $receipt = null;

	/**
	 * Id.
	 */
	public function id(): string {
		return 'x402';
	}

	/**
	 * Protocol.
	 */
	public function protocol(): string {
		return 'x402';
	}

	/**
	 * Label.
	 */
	public function label(): string {
		return __( 'x402 (USDC / EVM Facilitator)', 'agenttoll' );
	}

	/**
	 * Last receipt.
	 */
	public function last_receipt(): ?array {
		return $this->receipt;
	}

	/**
	 * Build requirements.
	 *
	 * @param string $resource Resource.
	 * @param string $price Price.
	 * @return array<string,mixed>
	 */
	public function build_requirements( string $resource, string $price ): array {
		$s       = AgentToll_Settings::get();
		$network = (string) ( $s['x402_network'] ?? 'eip155:84532' );
		$asset   = AgentToll_Settings::x402_asset_for( $network );
		return array(
			'scheme'            => 'exact',
			'network'           => $network,
			'amount'            => (string) AgentToll_Settings::price_micro( $price ),
			'asset'             => $asset['asset'],
			'payTo'             => trim( (string) ( $s['x402_pay_to'] ?? '' ) ),
			'maxTimeoutSeconds' => max( 60, (int) ( $s['token_ttl'] ?? 300 ) ),
			'extra'             => array(
				'name'    => $asset['name'],
				'version' => $asset['version'],
			),
		);
	}

	/**
	 * Challenge headers.
	 *
	 * @param string $resource Resource.
	 * @param string $price Price.
	 * @param string $currency Currency.
	 * @param string $request_url Request url.
	 */
	public function challenge_headers( string $resource, string $price, string $currency, string $request_url ): array {
		$req = $this->build_requirements( $resource, $price );
		if ( '' === $req['payTo'] ) {
			return array();
		}
		$payload = array(
			'x402Version' => 2,
			'error'       => 'Payment required',
			'resource'    => array(
				'url'         => $request_url,
				'description' => 'Access to ' . $resource,
				'mimeType'    => 'text/html',
			),
			'accepts'     => array( $req ),
		);
		return array(
			// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Required by x402 v2 PAYMENT-REQUIRED header format.
			'PAYMENT-REQUIRED' => base64_encode( (string) wp_json_encode( $payload, JSON_UNESCAPED_SLASHES ) ),
		);
	}

	/**
	 * Challenge data.
	 *
	 * @param string $resource Resource.
	 * @param string $price Price.
	 * @param string $currency Currency.
	 */
	public function challenge_data( string $resource, string $price, string $currency ): array {
		$s = AgentToll_Settings::get();
		return array(
			'environment'         => (string) ( $s['x402_environment'] ?? 'testnet' ),
			'network'             => (string) ( $s['x402_network'] ?? 'eip155:84532' ),
			'asset'               => (string) ( $s['x402_asset'] ?? '0x036CbD53842c5426634e7929541eC2318f3dCF7e' ),
			'pay_to'              => (string) ( $s['x402_pay_to'] ?? '' ),
			'max_amount_required' => (string) AgentToll_Settings::price_micro( $price ),
			'body'                => array(
				'resource'      => $resource,
				'payment_proof' => '<base64 x402 PAYMENT-SIGNATURE payload>',
			),
		);
	}

	/**
	 * $last payload.
	 *
	 * @var array<string,mixed>|null
	 */
	private ?array $last_payload = null;

	/**
	 * Last payload.
	 */
	public function last_payload(): ?array {
		return $this->last_payload;
	}

	/**
	 * Verify.
	 *
	 * @param WP_REST_Request $request Request.
	 * @param string          $resource Resource.
	 * @param string          $price Price.
	 * @param string          $currency Currency.
	 */
	public function verify( WP_REST_Request $request, string $resource, string $price, string $currency ) {
		$this->receipt      = null;
		$this->last_payload = null;
		$s                  = AgentToll_Settings::get();

		if ( 'mainnet' === ( $s['x402_environment'] ?? 'testnet' ) ) {
			if ( ! AgentToll_Settings::is_mainnet_allowed() ) {
				return new WP_Error( 'agenttoll_mainnet_locked', 'Mainnet is locked. Define AGENTTOLL_ENABLE_MAINNET as true in wp-config.php.', array( 'status' => 503 ) );
			}
			if ( 'x402_org' === ( $s['x402_facilitator_preset'] ?? '' ) || str_contains( (string) ( $s['x402_facilitator_url'] ?? '' ), 'x402.org' ) ) {
				return new WP_Error( 'agenttoll_x402org_testnet_only', 'x402.org facilitator is testnet-only and cannot be used for mainnet.', array( 'status' => 500 ) );
			}
		}

		$proof = trim( (string) $request->get_param( 'payment_proof' ) );
		if ( '' === $proof ) {
			$proof = trim( (string) $request->get_header( 'PAYMENT-SIGNATURE' ) );
		}
		if ( '' === $proof ) {
			$proof = trim( (string) $request->get_header( 'X-PAYMENT' ) );
		}

		if ( '' === $proof ) {
			return new WP_Error( 'agenttoll_missing_proof', 'Missing x402 payment_proof or PAYMENT-SIGNATURE header.', array( 'status' => 402 ) );
		}

		$custom = apply_filters( 'agenttoll_x402_verify_proof', null, $proof, $request, $resource, $price, $currency );
		if ( null !== $custom ) {
			return (bool) $custom;
		}

		$pay_to      = trim( (string) ( $s['x402_pay_to'] ?? '' ) );
		$facilitator = trim( (string) ( $s['x402_facilitator_url'] ?? '' ) );
		if ( '' === $pay_to || '' === $facilitator ) {
			return new WP_Error(
				'agenttoll_x402_unconfigured',
				'x402 recipient address or facilitator URL is not configured.',
				array( 'status' => 500 )
			);
		}
		if ( ! AgentToll_Settings::is_valid_evm_address( $pay_to ) ) {
			return new WP_Error( 'agenttoll_x402_bad_payto', 'Invalid or non-checksummed x402 payTo address.', array( 'status' => 500 ) );
		}
		if ( ! AgentToll_Settings::is_valid_https_url( $facilitator ) ) {
			return new WP_Error( 'agenttoll_x402_bad_facilitator', 'x402 facilitator URL must use HTTPS.', array( 'status' => 500 ) );
		}

		$base = rtrim( $facilitator, '/' );
		if ( ( 'payai' === ( $s['x402_facilitator_preset'] ?? '' ) || str_contains( $base, 'payai.network' ) )
			&& '' === AgentToll_Settings::payai_api_key_id()
			&& '' === AgentToll_Settings::payai_api_key_secret()
		) {
			$credits = $this->check_payai_free_credits( $base, $pay_to );
			if ( ! empty( $credits['exhausted'] ) ) {
				update_option( 'agenttoll_payai_credits_status', $credits );
				return new WP_Error(
					'agenttoll_payai_credits_exhausted',
					'PayAI free credits are exhausted for this payTo wallet. Top up or configure AGENTTOLL_PAYAI_API_KEY_ID / AGENTTOLL_PAYAI_API_KEY_SECRET.',
					array( 'status' => 503 )
				);
			}
		}

		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Required to decode x402 v2 PAYMENT-SIGNATURE header.
		$decoded         = base64_decode( $proof, true );
		$payment_payload = ( false !== $decoded ) ? json_decode( $decoded, true ) : json_decode( $proof, true );
		if ( ! is_array( $payment_payload ) ) {
			$payment_payload = $proof;
		}

		$payload            = array(
			'x402Version'         => 2,
			'paymentPayload'      => $payment_payload,
			'paymentRequirements' => $this->build_requirements( $resource, $price ),
		);
		$this->last_payload = $payload;

		$verify_res = $this->post_facilitator( $base . '/verify', $payload );
		if ( is_wp_error( $verify_res ) ) {
			return $verify_res;
		}
		if ( empty( $verify_res['isValid'] ) && empty( $verify_res['success'] ) ) {
			$reason = (string) ( $verify_res['invalidReason'] ?? 'x402 facilitator rejected the payment proof.' );
			return new WP_Error( 'agenttoll_x402_rejected', $reason, array( 'status' => 402 ) );
		}

		return $this->settle_with_retry( $base . '/settle', $payload );
	}

	/**
	 * Call /settle; on timeout or unknown status (WP_Error / 5xx) or Circle `settlement_pending`,.
	 *
	 * @param string              $settle_url Settle url.
	 * @param array<string,mixed> $payload Payload.
	 * @return bool|WP_Error
	 */
	public function settle_with_retry( string $settle_url, array $payload ) {
		for ( $attempt = 0; $attempt < 2; $attempt++ ) {
			$settle_res = $this->post_facilitator( $settle_url, $payload );
			if ( is_wp_error( $settle_res ) ) {
				$code = $settle_res->get_error_code();
				if ( in_array( $code, array( 'agenttoll_circle_no_key', 'agenttoll_cdp_no_key', 'agenttoll_cdp_crypto_missing' ), true ) ) {
					return $settle_res;
				}
				continue;
			}

			if ( ! empty( $settle_res['success'] ) || ! empty( $settle_res['transaction'] ) || ! empty( $settle_res['txHash'] ) ) {
				$this->receipt = $settle_res;
				return true;
			}

			$err_reason = (string) ( $settle_res['errorReason'] ?? '' );
			if ( 'settlement_pending' === $err_reason || 'pending' === ( $settle_res['status'] ?? '' ) ) {
				return new WP_Error(
					'agenttoll_settle_pending',
					'Settlement is pending on-chain confirmation.',
					array(
						'status'      => 502,
						'pending'     => true,
						'payment_id'  => (string) ( $settle_res['paymentId'] ?? $settle_res['id'] ?? '' ),
						'retry_after' => (int) ( $settle_res['retryAfterMs'] ?? 2000 ),
					)
				);
			}

			$reason = '' !== $err_reason ? $err_reason : 'x402 facilitator failed to settle payment on-chain.';
			return new WP_Error( 'agenttoll_x402_settle_failed', $reason, array( 'status' => 402 ) );
		}

		return new WP_Error(
			'agenttoll_settle_pending',
			'Settlement status unknown after retry; marked pending for reconciliation.',
			array(
				'status'  => 502,
				'pending' => true,
			)
		);
	}

	/**
	 * Probe GET {facilitator}/supported and confirm the selected network, exact scheme, and v2.
	 *
	 * @param string $facilitator_url Facilitator url.
	 * @param string $network Network.
	 * @param string $auth_mode Auth mode.
	 * @return array{ok:bool,reachable:bool,supports_network:bool,message:string}
	 */
	public function check_supported( string $facilitator_url, string $network, string $auth_mode = 'none' ): array {
		if ( ! AgentToll_Settings::is_valid_https_url( $facilitator_url ) ) {
			return array(
				'ok'               => false,
				'reachable'        => false,
				'supports_network' => false,
				'message'          => 'Facilitator URL must use HTTPS.',
			);
		}

		$endpoint = rtrim( $facilitator_url, '/' ) . '/supported';
		$headers  = $this->build_facilitator_headers( 'GET', $endpoint, $auth_mode, array() );
		if ( is_wp_error( $headers ) ) {
			return array(
				'ok'               => false,
				'reachable'        => false,
				'supports_network' => false,
				'message'          => $headers->get_error_message(),
			);
		}

		$getter = function_exists( 'wp_safe_remote_get' ) ? 'wp_safe_remote_get' : 'wp_remote_get';
		$res    = $getter(
			$endpoint,
			array(
				'timeout'     => 6,
				'redirection' => 0,
				'headers'     => $headers,
			)
		);

		if ( is_wp_error( $res ) ) {
			return array(
				'ok'               => false,
				'reachable'        => false,
				'supports_network' => false,
				'message'          => $res->get_error_message(),
			);
		}

		$code = (int) wp_remote_retrieve_response_code( $res );
		$body = json_decode( (string) wp_remote_retrieve_body( $res ), true );
		if ( 200 !== $code || ! is_array( $body ) || ! isset( $body['kinds'] ) || ! is_array( $body['kinds'] ) ) {
			return array(
				'ok'               => false,
				'reachable'        => true,
				'supports_network' => false,
				'message'          => 'Facilitator /supported returned HTTP ' . $code . '.',
			);
		}

		foreach ( $body['kinds'] as $kind ) {
			if (
				is_array( $kind )
				&& 2 === (int) ( $kind['x402Version'] ?? 0 )
				&& 'exact' === (string) ( $kind['scheme'] ?? '' )
				&& (string) ( $kind['network'] ?? '' ) === $network
			) {
				return array(
					'ok'               => true,
					'reachable'        => true,
					'supports_network' => true,
					'message'          => 'Reachable and supports x402 v2 exact on ' . $network . '.',
				);
			}
		}

		return array(
			'ok'               => false,
			'reachable'        => true,
			'supports_network' => false,
			'message'          => 'Facilitator reachable, but does NOT list x402 v2 exact on ' . $network . '.',
		);
	}

	/**
	 * Query Circle status endpoint (GET /status/{paymentId}) for pending reconciliation.
	 *
	 * @param string $status_url Status url.
	 * @return array<string,mixed>|WP_Error
	 */
	public function get_facilitator_status( string $status_url ) {
		$s         = AgentToll_Settings::get();
		$auth_mode = (string) ( $s['x402_auth_mode'] ?? 'none' );
		$headers   = $this->build_facilitator_headers( 'GET', $status_url, $auth_mode, array() );
		if ( is_wp_error( $headers ) ) {
			return $headers;
		}
		$getter = function_exists( 'wp_safe_remote_get' ) ? 'wp_safe_remote_get' : 'wp_remote_get';
		$res    = $getter(
			$status_url,
			array(
				'timeout'     => 8,
				'redirection' => 0,
				'headers'     => $headers,
			)
		);
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		$body = json_decode( (string) wp_remote_retrieve_body( $res ), true );
		if ( 200 !== $code || ! is_array( $body ) ) {
			return new WP_Error( 'agenttoll_status_bad_response', 'Status endpoint returned HTTP ' . $code . '.', array( 'status' => 502 ) );
		}
		return $body;
	}

	/**
	 * Build per-request headers for x402.org, PayAI, Circle (API key), or Coinbase CDP (JWT).
	 *
	 * @param string              $method Method.
	 * @param string              $endpoint Endpoint.
	 * @param string              $auth_mode Auth mode.
	 * @param array<string,mixed> $payload Payload.
	 * @return array<string,string>|WP_Error
	 */
	public function build_facilitator_headers( string $method, string $endpoint, string $auth_mode, array $payload ) {
		$headers = array( 'Content-Type' => 'application/json' );

		if ( 'circle_api_key' === $auth_mode ) {
			$api_key = AgentToll_Settings::circle_api_key();
			if ( '' === $api_key ) {
				return new WP_Error(
					'agenttoll_circle_no_key',
					'Circle API key is missing. Define AGENTTOLL_CIRCLE_API_KEY in wp-config.php.',
					array( 'status' => 500 )
				);
			}
			$headers['Authorization'] = 'Bearer ' . $api_key;
		} elseif ( 'cdp_jwt' === $auth_mode ) {
			$jwt = $this->sign_cdp_jwt( $method, $endpoint );
			if ( is_wp_error( $jwt ) ) {
				return $jwt;
			}
			$headers['Authorization'] = 'Bearer ' . $jwt;
		} elseif ( 'payai_jwt' === $auth_mode ) {
			$jwt = $this->sign_payai_jwt( $method, $endpoint );
			if ( is_wp_error( $jwt ) ) {
				return $jwt;
			}
			if ( '' !== $jwt ) {
				$headers['Authorization'] = 'Bearer ' . $jwt;
			}
		}

		$filtered = apply_filters( 'agenttoll_x402_facilitator_headers', $headers, $endpoint, $payload );
		return is_array( $filtered ) ? $filtered : $headers;
	}

	/**
	 * Sign a short-lived (120s) Coinbase CDP JWT scoped to method/host/path.
	 *
	 * @param string $method Method.
	 * @param string $endpoint Endpoint.
	 * @return string|WP_Error
	 */
	public function sign_cdp_jwt( string $method, string $endpoint ) {
		$key_id     = AgentToll_Settings::cdp_api_key_id();
		$key_secret = AgentToll_Settings::cdp_api_key_secret();
		if ( '' === $key_id || '' === $key_secret ) {
			return new WP_Error(
				'agenttoll_cdp_no_key',
				'Coinbase CDP credentials missing. Define AGENTTOLL_CDP_API_KEY_ID and AGENTTOLL_CDP_API_KEY_SECRET in wp-config.php.',
				array( 'status' => 500 )
			);
		}

		$parts = wp_parse_url( $endpoint );
		$host  = (string) ( $parts['host'] ?? '' );
		$path  = (string) ( $parts['path'] ?? '/' );
		$now   = time();
		$nonce = bin2hex( random_bytes( 16 ) );

		$claims = array(
			'sub' => $key_id,
			'iss' => 'cdp',
			'nbf' => $now,
			'exp' => $now + 120,
			'uri' => strtoupper( $method ) . ' ' . $host . $path,
		);

		$is_pem = str_contains( $key_secret, 'BEGIN ' );
		if ( ! $is_pem ) {
			if ( ! function_exists( 'sodium_crypto_sign_detached' ) ) {
				return new WP_Error( 'agenttoll_cdp_crypto_missing', 'PHP sodium extension is required for Ed25519 CDP JWTs.', array( 'status' => 500 ) );
			}
			// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Decodes Ed25519 CDP API key secret.
			$raw_key = base64_decode( $key_secret, true );
			if ( false === $raw_key || 64 !== strlen( $raw_key ) ) {
				return new WP_Error( 'agenttoll_cdp_bad_key', 'Invalid Ed25519 CDP key secret.', array( 'status' => 500 ) );
			}
			$header  = array(
				'alg'   => 'EdDSA',
				'kid'   => $key_id,
				'typ'   => 'JWT',
				'nonce' => $nonce,
			);
			$signing = AgentToll_Payment_Verifier::b64url_encode( (string) wp_json_encode( $header ) )
				. '.' . AgentToll_Payment_Verifier::b64url_encode( (string) wp_json_encode( $claims ) );
			$sig     = sodium_crypto_sign_detached( $signing, $raw_key );
			return $signing . '.' . AgentToll_Payment_Verifier::b64url_encode( $sig );
		}

		if ( ! function_exists( 'openssl_sign' ) ) {
			return new WP_Error( 'agenttoll_cdp_crypto_missing', 'PHP openssl extension is required for ES256 CDP JWTs.', array( 'status' => 500 ) );
		}
		$pem  = str_replace( '\n', "\n", $key_secret );
		$pkey = openssl_pkey_get_private( $pem );
		if ( false === $pkey ) {
			return new WP_Error( 'agenttoll_cdp_bad_key', 'Invalid EC PEM CDP key secret.', array( 'status' => 500 ) );
		}
		$header  = array(
			'alg'   => 'ES256',
			'kid'   => $key_id,
			'typ'   => 'JWT',
			'nonce' => $nonce,
		);
		$signing = AgentToll_Payment_Verifier::b64url_encode( (string) wp_json_encode( $header ) )
			. '.' . AgentToll_Payment_Verifier::b64url_encode( (string) wp_json_encode( $claims ) );
		$der_sig = '';
		if ( ! openssl_sign( $signing, $der_sig, $pkey, OPENSSL_ALGO_SHA256 ) ) {
			return new WP_Error( 'agenttoll_cdp_sign_failed', 'Failed to sign ES256 CDP JWT.', array( 'status' => 500 ) );
		}
		$raw_sig = self::der_to_raw_ecdsa( $der_sig, 32 );
		return $signing . '.' . AgentToll_Payment_Verifier::b64url_encode( $raw_sig );
	}

	/**
	 * Sign a short-lived (120s) PayAI Ed25519 JWT when API key constants are configured.
	 * Returns empty string when both constants are unset (free-tier anonymous mode).
	 *
	 * @param string $method   HTTP method.
	 * @param string $endpoint Facilitator endpoint URL.
	 * @return string|WP_Error
	 */
	public function sign_payai_jwt( string $method, string $endpoint ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- Kept symmetrical with sign_cdp_jwt signature.
		$key_id     = AgentToll_Settings::payai_api_key_id();
		$key_secret = AgentToll_Settings::payai_api_key_secret();
		if ( '' === $key_id && '' === $key_secret ) {
			return '';
		}
		if ( '' === $key_id || '' === $key_secret ) {
			return new WP_Error(
				'agenttoll_payai_partial_key',
				'Both AGENTTOLL_PAYAI_API_KEY_ID and AGENTTOLL_PAYAI_API_KEY_SECRET must be defined in wp-config.php.',
				array( 'status' => 500 )
			);
		}
		if ( ! function_exists( 'sodium_crypto_sign_detached' ) || ! function_exists( 'sodium_crypto_sign_seed_keypair' ) ) {
			return new WP_Error( 'agenttoll_payai_crypto_missing', 'PHP sodium extension is required for PayAI Ed25519 JWTs.', array( 'status' => 500 ) );
		}

		$clean_secret = $key_secret;
		if ( str_starts_with( $clean_secret, 'payai_sk_' ) ) {
			$clean_secret = substr( $clean_secret, 9 );
		}
		if ( str_contains( $clean_secret, 'BEGIN ' ) ) {
			$clean_secret = preg_replace( '/-----[^-]+-----/', '', $clean_secret );
			$clean_secret = preg_replace( '/\s+/', '', (string) $clean_secret );
		}
		$clean_secret = strtr( (string) $clean_secret, '-_', '+/' );
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Decodes Ed25519 PayAI API key secret.
		$raw_key = base64_decode( $clean_secret, true );
		if ( false === $raw_key ) {
			return new WP_Error( 'agenttoll_payai_bad_key', 'Invalid PayAI API key secret.', array( 'status' => 500 ) );
		}

		$len = strlen( $raw_key );
		if ( 64 === $len ) {
			$sk = $raw_key;
		} elseif ( 48 === $len ) {
			$kp = sodium_crypto_sign_seed_keypair( substr( $raw_key, 16, 32 ) );
			$sk = sodium_crypto_sign_secretkey( $kp );
		} elseif ( 32 === $len ) {
			$kp = sodium_crypto_sign_seed_keypair( $raw_key );
			$sk = sodium_crypto_sign_secretkey( $kp );
		} else {
			return new WP_Error( 'agenttoll_payai_bad_key', 'Unsupported PayAI Ed25519 key length.', array( 'status' => 500 ) );
		}

		$now    = time();
		$rnd    = random_bytes( 16 );
		$rnd[6] = chr( ( ord( $rnd[6] ) & 0x0f ) | 0x40 );
		$rnd[8] = chr( ( ord( $rnd[8] ) & 0x3f ) | 0x80 );
		$jti    = vsprintf( '%s%s-%s-%s-%s-%s%s%s', str_split( bin2hex( $rnd ), 4 ) );
		$header = array(
			'alg' => 'EdDSA',
			'typ' => 'JWT',
			'kid' => $key_id,
		);
		$claims = array(
			'sub' => $key_id,
			'iss' => 'payai-merchant',
			'iat' => $now,
			'exp' => $now + 120,
			'jti' => $jti,
		);

		$signing = AgentToll_Payment_Verifier::b64url_encode( (string) wp_json_encode( $header ) )
			. '.' . AgentToll_Payment_Verifier::b64url_encode( (string) wp_json_encode( $claims ) );
		$sig     = sodium_crypto_sign_detached( $signing, $sk );
		return $signing . '.' . AgentToll_Payment_Verifier::b64url_encode( $sig );
	}

	/**
	 * Query PayAI /free-credits?payTo=... to detect exhausted free-tier wallets.
	 *
	 * @param string $facilitator_url Base facilitator URL.
	 * @param string $pay_to          Recipient payTo address.
	 * @param bool   $force           Bypass transient cache.
	 * @return array{reachable:bool,exhausted:bool,status:string,top_up_url:string}
	 */
	public function check_payai_free_credits( string $facilitator_url, string $pay_to, bool $force = false ): array {
		$cache_key = 'agenttoll_payai_credits_' . md5( $facilitator_url . '|' . strtolower( $pay_to ) );
		if ( ! $force ) {
			$cached = get_transient( $cache_key );
			if ( is_array( $cached ) ) {
				return $cached;
			}
		}

		$endpoint = rtrim( $facilitator_url, '/' ) . '/free-credits?payTo=' . rawurlencode( $pay_to );
		$getter   = function_exists( 'wp_safe_remote_get' ) ? 'wp_safe_remote_get' : 'wp_remote_get';
		$res      = $getter(
			$endpoint,
			array(
				'timeout'     => 5,
				'redirection' => 0,
			)
		);
		if ( is_wp_error( $res ) || 200 !== (int) wp_remote_retrieve_response_code( $res ) ) {
			return array(
				'reachable'  => false,
				'exhausted'  => false,
				'status'     => 'unknown',
				'top_up_url' => '',
			);
		}
		$body = json_decode( (string) wp_remote_retrieve_body( $res ), true );
		$out  = array(
			'reachable'  => true,
			'exhausted'  => is_array( $body ) && ! empty( $body['exhausted'] ),
			'status'     => is_array( $body ) ? (string) ( $body['status'] ?? 'unknown' ) : 'unknown',
			'top_up_url' => is_array( $body ) ? (string) ( $body['topUpUrl'] ?? '' ) : '',
		);
		set_transient( $cache_key, $out, 60 );
		return $out;
	}

	/**
	 * Fetch live facilitator fee rate from /pricing for exact network, scheme, and transfer method.
	 *
	 * @param string $facilitator_url Base facilitator URL.
	 * @param string $network         CAIP-2 network identifier.
	 * @param string $scheme          Payment scheme (e.g. exact).
	 * @param string $transfer_method Transfer method (eip3009 or permit2).
	 * @return array{usd:string,credits:string,as_of:string,transfer_method:string}|null
	 */
	public function fetch_live_fee( string $facilitator_url, string $network, string $scheme = 'exact', string $transfer_method = 'eip3009' ): ?array {
		if ( '' === $facilitator_url || ! AgentToll_Settings::is_valid_https_url( $facilitator_url ) ) {
			return null;
		}
		$cache_key = 'agenttoll_pricing_' . md5( $facilitator_url );
		$body      = get_transient( $cache_key );
		if ( ! is_array( $body ) ) {
			$endpoint = rtrim( $facilitator_url, '/' ) . '/pricing';
			$getter   = function_exists( 'wp_safe_remote_get' ) ? 'wp_safe_remote_get' : 'wp_remote_get';
			$res      = $getter(
				$endpoint,
				array(
					'timeout'     => 5,
					'redirection' => 0,
				)
			);
			if ( is_wp_error( $res ) || 200 !== (int) wp_remote_retrieve_response_code( $res ) ) {
				return null;
			}
			$body = json_decode( (string) wp_remote_retrieve_body( $res ), true );
			if ( ! is_array( $body ) || empty( $body['rates'] ) || ! is_array( $body['rates'] ) ) {
				return null;
			}
			set_transient( $cache_key, $body, 300 );
		}

		$as_of = (string) ( $body['asOf'] ?? '' );
		foreach ( $body['rates'] as $rate ) {
			if (
				is_array( $rate )
				&& (string) ( $rate['network'] ?? '' ) === $network
				&& (string) ( $rate['scheme'] ?? '' ) === $scheme
				&& (string) ( $rate['transferMethod'] ?? '' ) === $transfer_method
			) {
				return array(
					'usd'             => (string) ( $rate['usd'] ?? '0' ),
					'credits'         => (string) ( $rate['credits'] ?? '0' ),
					'as_of'           => $as_of,
					'transfer_method' => $transfer_method,
				);
			}
		}
		return null;
	}

	/**
	 * Der to raw ecdsa.
	 *
	 * @param string $der Der.
	 * @param int    $part_len Part len.
	 */
	private static function der_to_raw_ecdsa( string $der, int $part_len ): string {
		$offset = 2;
		if ( ord( $der[1] ) & 0x80 ) {
			$offset += ( ord( $der[1] ) & 0x7f );
		}
		$r_len  = ord( $der[ $offset + 1 ] );
		$r      = substr( $der, $offset + 2, $r_len );
		$offset = $offset + 2 + $r_len;
		$s_len  = ord( $der[ $offset + 1 ] );
		$s      = substr( $der, $offset + 2, $s_len );
		$r      = str_pad( ltrim( $r, "\x00" ), $part_len, "\x00", STR_PAD_LEFT );
		$s      = str_pad( ltrim( $s, "\x00" ), $part_len, "\x00", STR_PAD_LEFT );
		return substr( $r, -$part_len ) . substr( $s, -$part_len );
	}

	/**
	 * Post facilitator.
	 *
	 * @param string              $endpoint Endpoint.
	 * @param array<string,mixed> $payload Payload.
	 * @return array<string,mixed>|WP_Error
	 */
	private function post_facilitator( string $endpoint, array $payload ) {
		$s         = AgentToll_Settings::get();
		$auth_mode = (string) ( $s['x402_auth_mode'] ?? 'none' );
		$headers   = $this->build_facilitator_headers( 'POST', $endpoint, $auth_mode, $payload );
		if ( is_wp_error( $headers ) ) {
			return $headers;
		}
		$sender = function_exists( 'wp_safe_remote_post' ) ? 'wp_safe_remote_post' : 'wp_remote_post';
		$res    = $sender(
			$endpoint,
			array(
				'timeout'     => 8,
				'redirection' => 0,
				'headers'     => $headers,
				'body'        => wp_json_encode( $payload ),
			)
		);

		if ( is_wp_error( $res ) ) {
			return new WP_Error( 'agenttoll_facilitator_error', $res->get_error_message(), array( 'status' => 502 ) );
		}

		$code = (int) wp_remote_retrieve_response_code( $res );
		$body = json_decode( (string) wp_remote_retrieve_body( $res ), true );
		if ( 200 !== $code || ! is_array( $body ) ) {
			return new WP_Error( 'agenttoll_facilitator_bad_response', 'Facilitator returned HTTP ' . $code . '.', array( 'status' => 502 ) );
		}

		return $body;
	}
}

/**
 * L402 adapter: creates BOLT11 invoices via a configured Lightning node/provider
 * and verifies HMAC-bound macaroons + payment preimages (sha256(preimage) == payment_hash).
 *
 * Expected `payment_proof` format: "<macaroon_token>:<preimage_hex>"
 */
final class AgentToll_L402_Adapter implements AgentToll_Settlement_Adapter, AgentToll_Spec_Headers_Adapter {

	/**
	 * Id.
	 */
	public function id(): string {
		return 'l402';
	}

	/**
	 * Protocol.
	 */
	public function protocol(): string {
		return 'l402';
	}

	/**
	 * Label.
	 */
	public function label(): string {
		return __( 'L402 (Lightning Network â€” Experimental)', 'agenttoll' );
	}

	/**
	 * Last receipt.
	 */
	public function last_receipt(): ?array {
		return null;
	}

	/**
	 * Challenge headers.
	 *
	 * @param string $resource Resource.
	 * @param string $price Price.
	 * @param string $currency Currency.
	 * @param string $request_url Request url.
	 */
	public function challenge_headers( string $resource, string $price, string $currency, string $request_url ): array {
		if ( ! AgentToll_Settings::is_experimental_allowed() ) {
			return array();
		}
		$data = $this->challenge_data( $resource, $price, $currency );
		if ( empty( $data['macaroon'] ) || empty( $data['invoice'] ) ) {
			return array();
		}
		return array(
			'WWW-Authenticate' => sprintf(
				'L402 macaroon="%s", invoice="%s"',
				str_replace( '"', '', (string) $data['macaroon'] ),
				str_replace( '"', '', (string) $data['invoice'] )
			),
		);
	}

	/**
	 * Challenge data.
	 *
	 * @param string $resource Resource.
	 * @param string $price Price.
	 * @param string $currency Currency.
	 */
	public function challenge_data( string $resource, string $price, string $currency ): array {
		if ( ! AgentToll_Settings::is_experimental_allowed() ) {
			return array();
		}
		$s       = AgentToll_Settings::get();
		$invoice = $this->create_invoice( $resource, $price );
		if ( ! is_array( $invoice ) || empty( $invoice['payment_request'] ) || empty( $invoice['payment_hash'] ) ) {
			return array();
		}

		return array(
			'provider'     => (string) ( $s['l402_provider'] ?? 'lnbits' ),
			'invoice'      => (string) $invoice['payment_request'],
			'payment_hash' => (string) $invoice['payment_hash'],
			'macaroon'     => $this->issue_macaroon( (string) $invoice['payment_hash'], $resource ),
			'body'         => array(
				'resource'      => $resource,
				'payment_proof' => '<macaroon>:<preimage_hex>',
			),
		);
	}

	/**
	 * Verify.
	 *
	 * @param WP_REST_Request $request Request.
	 * @param string          $resource Resource.
	 * @param string          $price Price.
	 * @param string          $currency Currency.
	 */
	public function verify( WP_REST_Request $request, string $resource, string $price, string $currency ) {
		$proof = trim( (string) $request->get_param( 'payment_proof' ) );
		if ( '' === $proof ) {
			$auth = trim( (string) $request->get_header( 'Authorization' ) );
			if ( 0 === stripos( $auth, 'L402 ' ) ) {
				$proof = trim( substr( $auth, 5 ) );
			}
		}

		if ( '' === $proof ) {
			return new WP_Error( 'agenttoll_missing_proof', 'Missing L402 payment_proof.', array( 'status' => 402 ) );
		}

		$custom = apply_filters( 'agenttoll_l402_verify_proof', null, $proof, $request, $resource, $price, $currency );
		if ( null !== $custom ) {
			return (bool) $custom;
		}

		$s       = AgentToll_Settings::get();
		$url     = trim( (string) ( $s['l402_invoice_url'] ?? '' ) );
		$api_key = AgentToll_Settings::l402_api_key();
		if ( '' === $url || '' === $api_key ) {
			return new WP_Error(
				'agenttoll_l402_unconfigured',
				'Lightning invoice endpoint or API key is not configured.',
				array( 'status' => 500 )
			);
		}

		$parts = explode( ':', $proof, 2 );
		if ( 2 !== count( $parts ) ) {
			return new WP_Error( 'agenttoll_l402_malformed', 'Expected L402 proof as <macaroon>:<preimage_hex>.', array( 'status' => 402 ) );
		}

		$macaroon = trim( $parts[0] );
		$preimage = strtolower( trim( $parts[1] ) );

		if ( ! preg_match( '/^[a-f0-9]{64}$/', $preimage ) ) {
			return new WP_Error( 'agenttoll_l402_malformed', 'Invalid hex preimage.', array( 'status' => 402 ) );
		}

		$claims = $this->verify_macaroon( $macaroon, $resource );
		if ( is_wp_error( $claims ) ) {
			return $claims;
		}

		$preimage_bin = hex2bin( $preimage );
		if ( false === $preimage_bin ) {
			return new WP_Error( 'agenttoll_l402_malformed', 'Invalid preimage encoding.', array( 'status' => 402 ) );
		}

		$computed_hash = hash( 'sha256', $preimage_bin );
		if ( ! hash_equals( (string) $claims['ph'], $computed_hash ) ) {
			return new WP_Error( 'agenttoll_l402_invalid_preimage', 'Preimage does not match macaroon payment_hash.', array( 'status' => 402 ) );
		}

		return true;
	}

	/**
	 * Issue macaroon.
	 *
	 * @param string $payment_hash Payment hash.
	 * @param string $resource Resource.
	 * @param int    $ttl Ttl.
	 */
	public function issue_macaroon( string $payment_hash, string $resource, int $ttl = 600 ): string {
		$key     = AgentToll_Settings::secret_key();
		$claims  = array(
			'v'   => 1,
			'ph'  => strtolower( $payment_hash ),
			'res' => $resource,
			'exp' => time() + max( 60, $ttl ),
		);
		$payload = AgentToll_Payment_Verifier::b64url_encode( (string) wp_json_encode( $claims ) );
		$sig     = AgentToll_Payment_Verifier::b64url_encode( hash_hmac( 'sha256', $payload, $key, true ) );
		return $payload . '.' . $sig;
	}

	/**
	 * Verify macaroon.
	 *
	 * @param string $macaroon Macaroon.
	 * @param string $resource Resource.
	 * @return array<string,mixed>|WP_Error
	 */
	private function verify_macaroon( string $macaroon, string $resource ) {
		$key   = AgentToll_Settings::secret_key();
		$parts = explode( '.', $macaroon );
		if ( '' === $key || 2 !== count( $parts ) ) {
			return new WP_Error( 'agenttoll_l402_bad_macaroon', 'Malformed L402 macaroon.', array( 'status' => 402 ) );
		}
		list( $payload, $sig ) = $parts;
		$expected              = AgentToll_Payment_Verifier::b64url_encode( hash_hmac( 'sha256', $payload, $key, true ) );
		if ( ! hash_equals( $expected, $sig ) ) {
			return new WP_Error( 'agenttoll_l402_bad_macaroon', 'Invalid L402 macaroon signature.', array( 'status' => 402 ) );
		}
		$claims = json_decode( (string) AgentToll_Payment_Verifier::b64url_decode( $payload ), true );
		if ( ! is_array( $claims ) || empty( $claims['ph'] ) || empty( $claims['res'] ) || empty( $claims['exp'] ) ) {
			return new WP_Error( 'agenttoll_l402_bad_macaroon', 'Invalid L402 macaroon claims.', array( 'status' => 402 ) );
		}
		if ( (int) $claims['exp'] <= time() ) {
			return new WP_Error( 'agenttoll_l402_expired', 'L402 macaroon expired.', array( 'status' => 402 ) );
		}
		if ( ! hash_equals( (string) $claims['res'], $resource ) ) {
			return new WP_Error( 'agenttoll_l402_resource_mismatch', 'L402 macaroon resource mismatch.', array( 'status' => 402 ) );
		}
		return $claims;
	}

	/**
	 * Create invoice.
	 *
	 * @param string $resource Resource.
	 * @param string $price Price.
	 * @return array{payment_hash:string,payment_request:string}|null
	 */
	private function create_invoice( string $resource, string $price ): ?array {
		$custom = apply_filters( 'agenttoll_l402_create_invoice', null, $resource, $price );
		if ( is_array( $custom ) ) {
			return $custom;
		}

		$s       = AgentToll_Settings::get();
		$url     = trim( (string) ( $s['l402_invoice_url'] ?? '' ) );
		$api_key = AgentToll_Settings::l402_api_key();
		if ( '' === $url || '' === $api_key || ! AgentToll_Settings::is_valid_https_url( $url ) ) {
			return null;
		}

		$provider = (string) ( $s['l402_provider'] ?? 'lnbits' );
		$sats     = max( 1, (int) ceil( AgentToll_Settings::price_micro( $price ) / 1000 ) );
		$headers  = array( 'Content-Type' => 'application/json' );
		if ( 'lnd' === $provider ) {
			$headers['Grpc-Metadata-macaroon'] = $api_key;
			$body                              = array(
				'value' => (string) $sats,
				'memo'  => 'AgentToll ' . $resource,
			);
		} else {
			$headers['X-Api-Key'] = $api_key;
			$body                 = array(
				'out'    => false,
				'amount' => $sats,
				'memo'   => 'AgentToll ' . $resource,
			);
		}

		$sender = function_exists( 'wp_safe_remote_post' ) ? 'wp_safe_remote_post' : 'wp_remote_post';
		$res    = $sender(
			$url,
			array(
				'timeout'     => 8,
				'redirection' => 0,
				'headers'     => $headers,
				'body'        => wp_json_encode( $body ),
			)
		);
		if ( is_wp_error( $res ) || 200 !== (int) wp_remote_retrieve_response_code( $res ) ) {
			return null;
		}
		$json = json_decode( (string) wp_remote_retrieve_body( $res ), true );
		if ( ! is_array( $json ) ) {
			return null;
		}
		$pr = (string) ( $json['payment_request'] ?? $json['bolt11'] ?? '' );
		$ph = (string) ( $json['payment_hash'] ?? '' );
		if ( '' === $pr || '' === $ph ) {
			return null;
		}
		return array(
			'payment_hash'    => $ph,
			'payment_request' => $pr,
		);
	}
}

/**
 * Registry for settlement adapters.
 */
final class AgentToll_Settlement_Registry {

	/**
	 * Get all.
	 *
	 * @return array<string,AgentToll_Settlement_Adapter>
	 */
	public static function get_all(): array {
		$adapters = array(
			'x402' => new AgentToll_X402_Adapter(),
		);

		if ( AgentToll_Settings::is_experimental_allowed() ) {
			$adapters['l402'] = new AgentToll_L402_Adapter();
		}

		if ( AgentToll_Settings::is_mock_allowed() ) {
			$adapters['mock'] = new AgentToll_Mock_Adapter();
		}

		$filtered = apply_filters( 'agenttoll_settlement_adapters', $adapters );
		return is_array( $filtered ) ? $filtered : $adapters;
	}

	/**
	 * Active.
	 */
	public static function active(): ?AgentToll_Settlement_Adapter {
		$all = self::get_all();
		$id  = (string) ( AgentToll_Settings::get()['adapter'] ?? 'x402' );
		if ( 'mock' === $id && ! AgentToll_Settings::is_mock_allowed() ) {
			return null;
		}
		if ( 'l402' === $id && ! AgentToll_Settings::is_experimental_allowed() ) {
			return null;
		}
		if ( isset( $all[ $id ] ) && $all[ $id ] instanceof AgentToll_Settlement_Adapter ) {
			return $all[ $id ];
		}
		return null;
	}
}

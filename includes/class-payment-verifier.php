<?php
/**
 * Stateless HMAC-SHA256 token issuer/verifier + mock settlement endpoint.
 *
 * Token format:  base64url(JSON claims) . "." . base64url(HMAC-SHA256(payload_b64, secret))
 *
 * Claims: v (int), iss, iat, exp, res (resource id), amt (micro-USD paid), cur, jti.
 *
 * Verification needs only the site secret: no DB or network round-trips.
 *
 * To plug in a real rail (L402 / x402 / Interledger), hook the
 * `agenttoll_verify_settlement` filter and return true only after the payment
 * proof has been validated. Everything else (tokens, headers, logging) stays.
 *
 * @package AgentToll
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Payment Verifier.
 */
final class AgentToll_Payment_Verifier {

	public const REST_NAMESPACE      = 'agenttoll/v1';
	public const REST_ROUTE          = '/verify';
	public const COLLECTION_RESOURCE = 'rest:wp/v2/posts';
	private const MAX_TOKEN_LENGTH   = 1024;

	/**
	 * Payments ledger instance.
	 *
	 * @var AgentToll_Payments
	 */
	private AgentToll_Payments $payments;

	/**
	 * Construct.
	 *
	 * @param AgentToll_Payments|null $payments Payments.
	 */
	public function __construct( ?AgentToll_Payments $payments = null ) {
		$this->payments = $payments ?? new AgentToll_Payments();
	}

	/**
	 * Register.
	 */
	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * Register routes.
	 */
	public function register_routes(): void {
		register_rest_route(
			self::REST_NAMESPACE,
			self::REST_ROUTE,
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'handle_verify' ),
				// Public by design: agents have no WP account. See README security notes.
				'permission_callback' => '__return_true',
				'args'                => array(
					'resource'      => array(
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
					),
					'payment_proof' => array(
						'required'          => false,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);
	}

	/**
	 * POST /wp-json/agenttoll/v1/verify  (v0.1: mock settlement).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function handle_verify( WP_REST_Request $request ) {
		$settings = AgentToll_Settings::get();

		if ( empty( $settings['enabled'] ) ) {
			return new WP_Error( 'agenttoll_disabled', 'AgentToll is disabled.', array( 'status' => 503 ) );
		}
		if ( 'enforce' !== ( $settings['mode'] ?? 'monitor' ) ) {
			return new WP_Error( 'agenttoll_monitor_only', 'AgentToll is in monitor-only mode; settlement is disabled.', array( 'status' => 503 ) );
		}
		if ( 'mainnet' === ( $settings['x402_environment'] ?? 'testnet' ) && ! AgentToll_Settings::is_mainnet_allowed() ) {
			return new WP_Error( 'agenttoll_mainnet_locked', 'Mainnet is locked in 0.3.1-beta.', array( 'status' => 503 ) );
		}
		if ( '' === $this->key() ) {
			return new WP_Error( 'agenttoll_no_key', 'Signing key is not configured.', array( 'status' => 500 ) );
		}

		$rate_error = $this->check_rate_limit( $request );
		if ( null !== $rate_error ) {
			return $rate_error;
		}

		$adapter = AgentToll_Settlement_Registry::active();
		if ( null === $adapter ) {
			return new WP_Error( 'agenttoll_no_adapter', 'No valid settlement adapter is configured.', array( 'status' => 503 ) );
		}

		$resource = (string) $request->get_param( 'resource' );
		$post_id  = $this->resolve_resource( $resource );
		if ( null === $post_id ) {
			return new WP_Error( 'agenttoll_bad_resource', 'Unknown or unprotected resource.', array( 'status' => 400 ) );
		}

		$price         = AgentToll_Settings::price_for( $post_id );
		$currency      = AgentToll_Settings::currency();
		$amount_atomic = AgentToll_Settings::price_micro( $price );
		$raw_proof     = $this->extract_proof_string( $request );
		$proof_hash    = ( 'mock' !== $adapter->id() && '' !== $raw_proof )
			? hash( 'sha256', $adapter->id() . '|' . $raw_proof )
			: '';

		$ledger_id = false;
		if ( '' !== $proof_hash ) {
			$acq = $this->payments->acquire(
				$adapter->id(),
				$proof_hash,
				$amount_atomic,
				(string) ( $settings['x402_asset'] ?? '' ),
				(string) ( $settings['x402_network'] ?? '' ),
				$resource,
				(int) ( $settings['token_ttl'] ?? 300 )
			);
			if ( 'conflict' === $acq['action'] ) {
				return new WP_Error( 'agenttoll_proof_reused', 'Payment proof has already been redeemed or is pending.', array( 'status' => 409 ) );
			}
			if ( 'idempotent' === $acq['action'] ) {
				// /verify issues Bearer tokens once per payment proof; idempotent re-delivery is on direct resource requests.
				return new WP_Error( 'agenttoll_proof_reused', 'Payment proof has already been redeemed for a token.', array( 'status' => 409 ) );
			}
			$ledger_id = $acq['id'];
		}

		/**
		 * Settlement hook. Runs the active adapter by default; custom filters can
		 * return true/false or a WP_Error to override settlement verification.
		 *
		 * @param bool|WP_Error   $settled  Whether payment settled.
		 * @param WP_REST_Request $request  The verify request.
		 * @param string          $resource Resource id, e.g. "post:123".
		 * @param string          $price    Price decimal string.
		 * @param string          $currency Currency code.
		 */
		$adapter_result = $adapter->verify( $request, $resource, $price, $currency );
		$settled        = apply_filters( 'agenttoll_verify_settlement', $adapter_result, $request, $resource, $price, $currency );
		if ( is_wp_error( $settled ) ) {
			if ( false !== $ledger_id ) {
				$this->record_error_state( $ledger_id, $settled, $adapter );
			}
			return $settled;
		}
		if ( true !== $settled ) {
			if ( false !== $ledger_id ) {
				$this->payments->mark_failed( $ledger_id );
			}
			return new WP_Error( 'agenttoll_settlement_failed', 'Payment could not be settled.', array( 'status' => 402 ) );
		}

		$receipt      = ( $adapter instanceof AgentToll_Spec_Headers_Adapter ) ? $adapter->last_receipt() : null;
		$tx_hash      = is_array( $receipt ) ? (string) ( $receipt['transaction'] ?? $receipt['txHash'] ?? '' ) : '';
		$receipt_json = is_array( $receipt ) ? (string) wp_json_encode( $receipt, JSON_UNESCAPED_SLASHES ) : '';
		if ( false !== $ledger_id ) {
			$this->payments->mark_settled( $ledger_id, $tx_hash, $receipt_json );
		}

		$issued = $this->issue_token( $resource, $amount_atomic, null, $currency );
		$data   = array(
			'token'      => $issued['token'],
			'token_type' => 'Bearer',
			'expires_in' => (int) $issued['claims']['exp'] - (int) $issued['claims']['iat'],
			'resource'   => $resource,
			'amount'     => $price,
			'currency'   => $currency,
			'protocol'   => $adapter->protocol(),
		);
		if ( '' !== $tx_hash ) {
			$data['transaction'] = $tx_hash;
		}
		$response = new WP_REST_Response( $data, 200 );
		$response->header( 'Cache-Control', 'no-store' );
		if ( '' !== $receipt_json ) {
			// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Required by x402 v2 PAYMENT-RESPONSE header format.
			$response->header( 'PAYMENT-RESPONSE', base64_encode( $receipt_json ) );
		}
		return $response;
	}

	/**
	 * Verify a direct payment header on a resource request (e.g. x402 PAYMENT-SIGNATURE.
	 *
	 * @param string $resource Resource.
	 * @param string $price Price.
	 * @param string $raw_proof Raw proof.
	 * @param string $header_name Header name.
	 * @return array{ok:bool,reason:string,tx_hash:string,payment_response:string}
	 */
	public function verify_direct_payment( string $resource, string $price, string $raw_proof, string $header_name ): array {
		$fail = static fn( string $reason ): array => array(
			'ok'               => false,
			'reason'           => $reason,
			'tx_hash'          => '',
			'payment_response' => '',
		);

		$adapter = AgentToll_Settlement_Registry::active();
		if ( null === $adapter || ! AgentToll_Settings::is_enforcing() ) {
			return $fail( 'settlement_unavailable' );
		}

		$settings      = AgentToll_Settings::get();
		$amount_atomic = AgentToll_Settings::price_micro( $price );
		$proof_hash    = hash( 'sha256', $adapter->id() . '|' . $raw_proof );
		$ledger_id     = false;

		if ( 'mock' !== $adapter->id() ) {
			$acq = $this->payments->acquire(
				$adapter->id(),
				$proof_hash,
				$amount_atomic,
				(string) ( $settings['x402_asset'] ?? '' ),
				(string) ( $settings['x402_network'] ?? '' ),
				$resource,
				(int) ( $settings['token_ttl'] ?? 300 )
			);
			if ( 'conflict' === $acq['action'] ) {
				return $fail( $acq['reason'] );
			}
			if ( 'idempotent' === $acq['action'] ) {
				$row = $acq['row'];
				// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Required by x402 v2 PAYMENT-RESPONSE header format.
				$encoded = ! empty( $row->receipt_json ) ? base64_encode( (string) $row->receipt_json ) : '';
				return array(
					'ok'               => true,
					'reason'           => 'settled',
					'tx_hash'          => (string) ( $row->tx_hash ?? '' ),
					'payment_response' => $encoded,
				);
			}
			$ledger_id = $acq['id'];
		}

		$req = new WP_REST_Request( 'POST', '/agenttoll/v1/verify' );
		$req->set_header( $header_name, $raw_proof );
		$req->set_param( 'resource', $resource );
		$req->set_param( 'payment_proof', $raw_proof );

		$currency       = AgentToll_Settings::currency();
		$adapter_result = $adapter->verify( $req, $resource, $price, $currency );
		$settled        = apply_filters( 'agenttoll_verify_settlement', $adapter_result, $req, $resource, $price, $currency );
		if ( is_wp_error( $settled ) ) {
			if ( false !== $ledger_id ) {
				$this->record_error_state( $ledger_id, $settled, $adapter );
			}
			return $fail( $settled->get_error_code() );
		}
		if ( true !== $settled ) {
			if ( false !== $ledger_id ) {
				$this->payments->mark_failed( $ledger_id );
			}
			return $fail( 'settlement_failed' );
		}

		$receipt      = ( $adapter instanceof AgentToll_Spec_Headers_Adapter ) ? $adapter->last_receipt() : null;
		$tx_hash      = is_array( $receipt ) ? (string) ( $receipt['transaction'] ?? $receipt['txHash'] ?? '' ) : '';
		$receipt_json = is_array( $receipt ) ? (string) wp_json_encode( $receipt, JSON_UNESCAPED_SLASHES ) : '';
		if ( false !== $ledger_id ) {
			$this->payments->mark_settled( $ledger_id, $tx_hash, $receipt_json );
		}
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Required by x402 v2 PAYMENT-RESPONSE header format.
		$encoded = '' !== $receipt_json ? base64_encode( $receipt_json ) : '';

		return array(
			'ok'               => true,
			'reason'           => 'settled',
			'tx_hash'          => $tx_hash,
			'payment_response' => $encoded,
		);
	}

	/**
	 * WP-Cron reconciliation for `pending` ledger rows whose settle status was unknown.
	 */
	public function reconcile_pending(): void {
		$s           = AgentToll_Settings::get();
		$facilitator = trim( (string) ( $s['x402_facilitator_url'] ?? '' ) );
		if ( '' === $facilitator || ! AgentToll_Settings::is_valid_https_url( $facilitator ) ) {
			return;
		}
		$settle_url = rtrim( $facilitator, '/' ) . '/settle';
		$x402       = new AgentToll_X402_Adapter();

		foreach ( $this->payments->pending_rows( 20 ) as $row ) {
			$id      = (int) $row->id;
			$pending = get_transient( 'agenttoll_pending_settle_' . $id );
			if ( ! is_array( $pending ) ) {
				$exp = ! empty( $row->expires_at ) ? (int) strtotime( (string) $row->expires_at . ' UTC' ) : 0;
				if ( $exp <= time() ) {
					$this->payments->mark_failed( $id );
				}
				continue;
			}

			// Circle pending status polling via GET /status/{paymentId}.
			if ( ! empty( $pending['payment_id'] ) ) {
				$not_before = (int) ( $pending['not_before'] ?? 0 );
				if ( $not_before > time() ) {
					continue;
				}
				$status_url = rtrim( $facilitator, '/' ) . '/status/' . rawurlencode( (string) $pending['payment_id'] );
				$st         = $x402->get_facilitator_status( $status_url );
				if ( is_wp_error( $st ) ) {
					continue;
				}
				$state = strtolower( (string) ( $st['status'] ?? '' ) );
				if ( in_array( $state, array( 'settled', 'completed', 'confirmed', 'success' ), true ) ) {
					$tx_hash      = (string) ( $st['transaction'] ?? $st['txHash'] ?? '' );
					$receipt_json = (string) wp_json_encode( $st, JSON_UNESCAPED_SLASHES );
					$this->payments->mark_settled( $id, $tx_hash, $receipt_json );
					delete_transient( 'agenttoll_pending_settle_' . $id );
				} elseif ( in_array( $state, array( 'failed', 'expired', 'reorged' ), true ) ) {
					$this->payments->mark_failed( $id );
					delete_transient( 'agenttoll_pending_settle_' . $id );
				} elseif ( isset( $st['retryAfterMs'] ) ) {
					$pending['not_before'] = time() + max( 1, (int) ceil( (int) $st['retryAfterMs'] / 1000 ) );
					set_transient( 'agenttoll_pending_settle_' . $id, $pending, 3600 );
				}
				continue;
			}

			$payload = isset( $pending['payload'] ) && is_array( $pending['payload'] ) ? $pending['payload'] : $pending;
			$res     = $x402->settle_with_retry( $settle_url, $payload );
			if ( true === $res ) {
				$receipt      = $x402->last_receipt();
				$tx_hash      = is_array( $receipt ) ? (string) ( $receipt['transaction'] ?? $receipt['txHash'] ?? '' ) : '';
				$receipt_json = is_array( $receipt ) ? (string) wp_json_encode( $receipt, JSON_UNESCAPED_SLASHES ) : '';
				$this->payments->mark_settled( $id, $tx_hash, $receipt_json );
				delete_transient( 'agenttoll_pending_settle_' . $id );
			} elseif ( is_wp_error( $res ) ) {
				$data = $res->get_error_data();
				if ( ! is_array( $data ) || empty( $data['pending'] ) ) {
					$this->payments->mark_failed( $id );
					delete_transient( 'agenttoll_pending_settle_' . $id );
				}
			}
		}
	}

	/**
	 * Record error state.
	 *
	 * @param int                          $ledger_id Ledger id.
	 * @param WP_Error                     $err Err.
	 * @param AgentToll_Settlement_Adapter $adapter Adapter.
	 */
	private function record_error_state( int $ledger_id, WP_Error $err, AgentToll_Settlement_Adapter $adapter ): void {
		$data = $err->get_error_data();
		if ( is_array( $data ) && ! empty( $data['pending'] ) ) {
			$this->payments->mark_pending( $ledger_id );
			$state = array(
				'payload'    => ( $adapter instanceof AgentToll_X402_Adapter && is_array( $adapter->last_payload() ) ) ? $adapter->last_payload() : array(),
				'payment_id' => (string) ( $data['payment_id'] ?? '' ),
				'not_before' => ! empty( $data['retry_after'] ) ? time() + max( 1, (int) ceil( (int) $data['retry_after'] / 1000 ) ) : 0,
			);
			set_transient( 'agenttoll_pending_settle_' . $ledger_id, $state, 3600 );
			return;
		}
		$this->payments->mark_failed( $ledger_id );
	}

	/**
	 * Issue token.
	 *
	 * @param string      $resource Resource.
	 * @param int         $amount_micro Amount micro.
	 * @param int|null    $ttl Ttl.
	 * @param string|null $currency Currency.
	 * @return array{token:string,claims:array<string,mixed>}
	 */
	public function issue_token( string $resource, int $amount_micro, ?int $ttl = null, ?string $currency = null ): array {
		$now      = time();
		$ttl      = $ttl ?? (int) AgentToll_Settings::get()['token_ttl'];
		$currency = $currency ?? AgentToll_Settings::currency();
		$claims   = array(
			'v'   => 1,
			'iss' => home_url(),
			'iat' => $now,
			'exp' => $now + max( 30, $ttl ),
			'res' => $resource,
			'amt' => $amount_micro,
			'cur' => $currency,
			'jti' => bin2hex( random_bytes( 8 ) ),
		);

		$payload = self::b64url_encode( (string) wp_json_encode( $claims ) );
		$sig     = self::b64url_encode( hash_hmac( 'sha256', $payload, $this->key(), true ) );

		return array(
			'token'  => $payload . '.' . $sig,
			'claims' => $claims,
		);
	}

	/**
	 * Stateless verification. Constant-time signature compare; pure CPU (~microseconds).
	 *
	 * @param string $token         Raw bearer token.
	 * @param string $resource      Resource the request is for, e.g. "post:123".
	 * @param int    $min_amount_micro Price the token must cover.
	 * @return array{ok:bool,reason:string}
	 */
	public function verify_token( string $token, string $resource, int $min_amount_micro ): array {
		$key = $this->key();
		if ( '' === $key ) {
			return $this->fail( 'no_signing_key' );
		}
		if ( '' === $token || strlen( $token ) > self::MAX_TOKEN_LENGTH ) {
			return $this->fail( 'malformed_token' );
		}

		$parts = explode( '.', $token );
		if ( 2 !== count( $parts ) ) {
			return $this->fail( 'malformed_token' );
		}
		list( $payload, $sig ) = $parts;

		$expected = self::b64url_encode( hash_hmac( 'sha256', $payload, $key, true ) );
		if ( ! hash_equals( $expected, $sig ) ) {
			return $this->fail( 'bad_signature' );
		}

		$json   = self::b64url_decode( $payload );
		$claims = is_string( $json ) ? json_decode( $json, true ) : null;
		if ( ! is_array( $claims ) || 1 !== ( $claims['v'] ?? null ) ) {
			return $this->fail( 'bad_claims' );
		}

		$now = time();
		if ( ! isset( $claims['exp'], $claims['iat'] ) || (int) $claims['exp'] <= $now ) {
			return $this->fail( 'token_expired' );
		}
		if ( (int) $claims['iat'] > $now + 60 ) {
			return $this->fail( 'token_from_future' );
		}
		if ( ! isset( $claims['res'] ) || ! hash_equals( (string) $claims['res'], $resource ) ) {
			return $this->fail( 'resource_mismatch' );
		}
		if ( isset( $claims['iss'] ) && ! hash_equals( (string) $claims['iss'], (string) home_url() ) ) {
			return $this->fail( 'issuer_mismatch' );
		}
		if ( isset( $claims['cur'] ) && ! hash_equals( strtoupper( (string) $claims['cur'] ), AgentToll_Settings::currency() ) ) {
			return $this->fail( 'currency_mismatch' );
		}
		if ( (int) ( $claims['amt'] ?? 0 ) < $min_amount_micro ) {
			return $this->fail( 'insufficient_amount' );
		}

		$settings = AgentToll_Settings::get();
		if ( ! empty( $settings['single_use_tokens'] ) ) {
			$jti = (string) ( $claims['jti'] ?? '' );
			if ( '' === $jti || false !== get_transient( 'agenttoll_jti_' . $jti ) ) {
				return $this->fail( 'token_already_used' );
			}
			set_transient( 'agenttoll_jti_' . $jti, 1, max( 1, (int) $claims['exp'] - $now ) );
		}

		return array(
			'ok'     => true,
			'reason' => 'ok',
		);
	}

	/**
	 * Map a resource id to a protected, published post (0 = collection/feed/search). Null if invalid.
	 *
	 * @param string $resource Resource.
	 */
	private function resolve_resource( string $resource ): ?int {
		if ( self::COLLECTION_RESOURCE === $resource ) {
			return 0;
		}
		if ( in_array( $resource, array( 'feed:default', 'search:query' ), true ) ) {
			return ! empty( AgentToll_Settings::get()['protect_feeds_search'] ) ? 0 : null;
		}
		if ( preg_match( '#^rest:wp/v2/([a-z0-9_-]+)$#i', $resource, $m ) ) {
			$rest_map = AgentToll_Settings::rest_base_map();
			return isset( $rest_map[ $m[1] ] ) ? 0 : null;
		}
		if ( ! preg_match( '/^post:(\d{1,18})$/', $resource, $m ) ) {
			return null;
		}

		$post = get_post( (int) $m[1] );
		if (
			! $post
			|| 'publish' !== $post->post_status
			|| ! in_array( $post->post_type, AgentToll_Settings::protected_post_types(), true )
			|| AgentToll_Settings::is_exempt( $post->ID )
		) {
			return null;
		}
		return (int) $post->ID;
	}

	/**
	 * Simple per-IP transient rate limiter for /verify.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	private function check_rate_limit( WP_REST_Request $request ): ?WP_Error {
		$rpm = (int) apply_filters(
			'agenttoll_rate_limit_rpm',
			(int) ( AgentToll_Settings::get()['rate_limit_rpm'] ?? 60 ),
			$request
		);
		if ( $rpm <= 0 ) {
			return null;
		}

		$ip    = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( (string) $_SERVER['REMOTE_ADDR'] ) ) : 'unknown';
		$key   = 'agenttoll_rl_' . md5( $ip );
		$count = (int) get_transient( $key );
		if ( $count >= $rpm ) {
			return new WP_Error(
				'agenttoll_rate_limited',
				'Too many verification requests. Please retry shortly.',
				array(
					'status'  => 429,
					'headers' => array( 'Retry-After' => '60' ),
				)
			);
		}
		set_transient( $key, $count + 1, 60 );
		return null;
	}

	/**
	 * Extract proof string.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	private function extract_proof_string( WP_REST_Request $request ): string {
		$proof = trim( (string) $request->get_param( 'payment_proof' ) );
		if ( '' !== $proof ) {
			return $proof;
		}
		foreach ( array( 'PAYMENT-SIGNATURE', 'X-PAYMENT' ) as $hdr ) {
			$val = trim( (string) $request->get_header( $hdr ) );
			if ( '' !== $val ) {
				return $val;
			}
		}
		$auth = trim( (string) $request->get_header( 'Authorization' ) );
		if ( 0 === stripos( $auth, 'L402 ' ) ) {
			return trim( substr( $auth, 5 ) );
		}
		return '';
	}

	/**
	 * Key.
	 */
	private function key(): string {
		return AgentToll_Settings::secret_key();
	}

	/**
	 * Fail.
	 *
	 * @param string $reason Reason.
	 * @return array{ok:bool,reason:string}
	 */
	private function fail( string $reason ): array {
		return array(
			'ok'     => false,
			'reason' => $reason,
		);
	}

	/**
	 * B64url encode.
	 *
	 * @param string $data Data.
	 */
	public static function b64url_encode( string $data ): string {
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Base64url encoding for HMAC-SHA256 token payload.
		return rtrim( strtr( base64_encode( $data ), '+/', '-_' ), '=' );
	}

	/**
	 * B64url decode.
	 *
	 * @param string $data Data.
	 */
	public static function b64url_decode( string $data ): string|false {
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Base64url decoding for HMAC-SHA256 token payload.
		return base64_decode( strtr( $data, '-_', '+/' ), true );
	}
}

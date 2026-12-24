<?php
/**
 * Request interceptor: detects AI crawlers and answers HTTP 402 unless paid.
 *
 * Hot path ordering (cheapest checks first, humans exit early):
 *   enabled? -> UA present? -> UA matches whitelist/blocklist? -> post lookup -> token check.
 *
 * Covers:
 *   - Front-end singular posts via `template_redirect`
 *   - REST: GET /wp-json/wp/v2/posts and /wp-json/wp/v2/posts/{id} via `rest_pre_dispatch`
 *   - A virtual /llms.txt describing the policy (served only when no real file/page exists)
 *
 * @package AgentToll
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Interceptor.
 */
final class AgentToll_Interceptor {

	/**
	 * Payment verifier instance.
	 *
	 * @var AgentToll_Payment_Verifier
	 */
	private AgentToll_Payment_Verifier $verifier;
	/**
	 * Logger instance.
	 *
	 * @var AgentToll_Logger
	 */
	private AgentToll_Logger $logger;

	/**
	 * Construct.
	 *
	 * @param AgentToll_Payment_Verifier $verifier Verifier.
	 * @param AgentToll_Logger           $logger Logger.
	 */
	public function __construct( AgentToll_Payment_Verifier $verifier, AgentToll_Logger $logger ) {
		$this->verifier = $verifier;
		$this->logger   = $logger;
	}

	/**
	 * Register.
	 */
	public function register(): void {
		add_action( 'template_redirect', array( $this, 'handle_frontend' ), 1 );
		add_filter( 'rest_pre_dispatch', array( $this, 'handle_rest' ), 1, 3 );
	}

	// Front-end.

	/**
	 * Handle frontend.
	 */
	public function handle_frontend(): void {
		try {
			$this->run_frontend();
		} catch ( \Throwable $e ) {
			// Fail open for visitors if an unexpected error occurs.
			return;
		}
	}

	/**
	 * Run frontend.
	 */
	private function run_frontend(): void {
		$t0       = microtime( true );
		$settings = AgentToll_Settings::get();

		if ( empty( $settings['enabled'] ) ) {
			return;
		}

		if ( $this->is_llms_txt_request() ) {
			$this->serve_llms_txt( $settings );
		}

		if ( $this->is_system_or_authenticated_request() ) {
			return;
		}

		$this->record_cloudflare_hint();

		$ua = $this->user_agent();
		if ( ! $this->should_challenge_ua( $ua, $settings ) ) {
			return; // Humans and verified search indexers: untouched.
		}

		$target = $this->frontend_target( $settings );
		if ( null === $target ) {
			return;
		}

		$post_id  = $target['post_id'];
		$resource = $target['resource'];
		$price    = AgentToll_Settings::price_for( $post_id );

		if ( ! AgentToll_Settings::is_enforcing() || null === AgentToll_Settlement_Registry::active() ) {
			$this->defer_log( $ua, $post_id, AgentToll_Logger::STATUS_MONITORED, $resource, $price, '', 'monitor' );
			return;
		}

		$check = $this->authorize( $resource, $price );

		if ( $check['ok'] ) {
			$status = ! empty( $check['tx_hash'] ) || 'settled' === $check['reason']
				? AgentToll_Logger::STATUS_SETTLED
				: AgentToll_Logger::STATUS_PAID;
			$this->mark_paid_response( $t0, $check['payment_response'] ?? '' );
			$this->defer_log( $ua, $post_id, $status, $resource, $price, $check['tx_hash'] ?? '', 'enforce' );
			return; // WordPress continues and serves the normal post.
		}

		$this->defer_log( $ua, $post_id, AgentToll_Logger::STATUS_BLOCKED, $resource, $price, '', 'enforce' );
		if ( $this->is_in_flight_reason( $check['reason'] ) ) {
			$this->send_in_flight_and_exit( $check['reason'], $t0 );
		}
		$this->send_402_and_exit( $resource, $price, $check['reason'], $t0 );
	}

	// REST API.

	/**
	 * Handle rest.
	 *
	 * @param mixed           $result Short-circuit value (null to continue).
	 * @param WP_REST_Server  $server Server.
	 * @param WP_REST_Request $request Request.
	 * @return mixed
	 */
	public function handle_rest( $result, $server, $request ) {
		if ( null !== $result ) {
			return $result;
		}

		$t0       = microtime( true );
		$settings = AgentToll_Settings::get();
		if ( empty( $settings['enabled'] ) ) {
			return $result;
		}

		if ( $this->is_system_or_authenticated_request() ) {
			return $result;
		}

		$this->record_cloudflare_hint();

		$ua = $this->user_agent();
		if ( ! $this->should_challenge_ua( $ua, $settings ) ) {
			return $result;
		}

		if ( ! in_array( $request->get_method(), array( 'GET', 'HEAD' ), true ) ) {
			return $result;
		}
		if ( ! preg_match( '#^/wp/v2/([a-z0-9_-]+)(?:/(\d+))?/?$#i', $request->get_route(), $m ) ) {
			return $result;
		}

		$rest_base = $m[1];
		$rest_map  = AgentToll_Settings::rest_base_map();
		if ( ! isset( $rest_map[ $rest_base ] ) ) {
			return $result;
		}

		$post_id = isset( $m[2] ) ? (int) $m[2] : 0;
		if ( $post_id > 0 ) {
			$post = get_post( $post_id );
			if ( ! $post || 'publish' !== $post->post_status || $post->post_type !== $rest_map[ $rest_base ] ) {
				return $result; // Let WP handle 404 / 401 normally.
			}
			if ( AgentToll_Settings::is_exempt( $post_id ) ) {
				return $result;
			}
		}

		$resource = $post_id > 0 ? 'post:' . $post_id : 'rest:wp/v2/' . $rest_base;
		$price    = AgentToll_Settings::price_for( $post_id );

		if ( ! AgentToll_Settings::is_enforcing() || null === AgentToll_Settlement_Registry::active() ) {
			$this->defer_log( $ua, $post_id, AgentToll_Logger::STATUS_MONITORED, $resource, $price, '', 'monitor' );
			return $result;
		}

		$check = $this->authorize( $resource, $price );

		if ( $check['ok'] ) {
			$status = ! empty( $check['tx_hash'] ) || 'settled' === $check['reason']
				? AgentToll_Logger::STATUS_SETTLED
				: AgentToll_Logger::STATUS_PAID;
			$this->mark_paid_response( $t0, $check['payment_response'] ?? '' );
			$this->defer_log( $ua, $post_id, $status, $resource, $price, $check['tx_hash'] ?? '', 'enforce' );
			return $result;
		}

		$this->defer_log( $ua, $post_id, AgentToll_Logger::STATUS_BLOCKED, $resource, $price, '', 'enforce' );

		if ( $this->is_in_flight_reason( $check['reason'] ) ) {
			$response = new WP_REST_Response(
				array(
					'error'   => 'payment_in_progress',
					'reason'  => $check['reason'],
					'message' => __( 'A payment with this proof is currently being settled. Retry shortly.', 'agenttoll' ),
				),
				409
			);
			$response->header( 'Retry-After', '2' );
			$response->header( 'Cache-Control', 'private, no-store' );
			$response->header( 'Server-Timing', $this->server_timing( $t0 ) );
			return $response;
		}

		$response = new WP_REST_Response( $this->challenge_body( $resource, $price, $check['reason'] ), 402 );
		foreach ( $this->challenge_headers( $resource, $price, $t0 ) as $name => $value ) {
			$response->header( $name, $value );
		}
		return $response;
	}

	// Detection + authorization.

	/**
	 * Determine whether the incoming request should be challenged for payment.
	 *
	 * @param string              $ua Ua.
	 * @param array<string,mixed> $settings Plugin settings.
	 */
	private function should_challenge_ua( string $ua, array $settings ): bool {
		if ( '' === $ua ) {
			return ! empty( $settings['challenge_empty_ua'] );
		}
		if ( $this->is_whitelisted_ua( $ua, $settings ) ) {
			return false;
		}
		if ( $this->is_ai_crawler( $ua, $settings ) ) {
			return true;
		}
		if ( ! empty( $settings['verify_search_bots'] ) ) {
			$bot_check = $this->check_search_bot( $ua );
			if ( 'unverifiable' === $bot_check ) {
				$mode = AgentToll_Settings::is_enforcing() ? 'enforce' : 'monitor';
				$this->defer_log( $ua, 0, AgentToll_Logger::STATUS_UNVERIFIABLE, '', '', '', $mode );
				return false;
			}
			if ( 'spoofed' === $bot_check ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Record a lightweight hint when Cloudflare proxy headers are seen.
	 */
	private function record_cloudflare_hint(): void {
		if ( empty( $_SERVER['HTTP_CF_RAY'] ) && empty( $_SERVER['HTTP_CF_CONNECTING_IP'] ) ) {
			return;
		}
		$last = (int) get_option( 'agenttoll_cloudflare_detected', 0 );
		if ( $last > 0 && ( time() - $last ) < 3600 ) {
			return;
		}
		update_option( 'agenttoll_cloudflare_detected', time(), false );
	}

	/**
	 * Is whitelisted ua.
	 *
	 * @param string              $ua Ua.
	 * @param array<string,mixed> $settings Plugin settings.
	 */
	private function is_whitelisted_ua( string $ua, array $settings ): bool {
		foreach ( (array) $settings['whitelist_uas'] as $token ) {
			if ( '' !== $token && false !== stripos( $ua, (string) $token ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whitelist wins over blocklist. Case-insensitive substring match.
	 *
	 * @param string              $ua Ua.
	 * @param array<string,mixed> $settings Plugin settings.
	 */
	private function is_ai_crawler( string $ua, array $settings ): bool {
		if ( $this->is_whitelisted_ua( $ua, $settings ) ) {
			return false;
		}
		foreach ( (array) $settings['blocked_uas'] as $token ) {
			$token_str = (string) $token;
			if ( '' === $token_str || false === stripos( $ua, $token_str ) ) {
				continue;
			}
			$cat = AgentToll_Settings::crawler_category_for( $token_str );
			if ( array_key_exists( 'category_' . $cat, $settings ) && empty( $settings[ 'category_' . $cat ] ) ) {
				continue;
			}
			return true;
		}
		return false;
	}

	/**
	 * Forward-confirmed reverse DNS check for claimed Googlebot / Bingbot UAs.
	 *
	 * @param string $ua Ua.
	 * @return string 'not_search_bot'|'verified'|'spoofed'|'unverifiable'
	 */
	private function check_search_bot( string $ua ): string {
		$bot_domains = array(
			'googlebot' => array( '.googlebot.com', '.google.com' ),
			'bingbot'   => array( '.search.msn.com' ),
		);

		$matched_suffixes = null;
		foreach ( $bot_domains as $needle => $suffixes ) {
			if ( false !== stripos( $ua, $needle ) ) {
				$matched_suffixes = $suffixes;
				break;
			}
		}
		if ( null === $matched_suffixes ) {
			return 'not_search_bot';
		}

		$resolved_ip = AgentToll_Settings::resolve_client_ip();
		if ( $resolved_ip['proxy_untrusted'] || '' === $resolved_ip['ip'] ) {
			return 'unverifiable';
		}
		$ip = $resolved_ip['ip'];

		$override = apply_filters( 'agenttoll_verify_bot_ip', null, $ip, $ua, $matched_suffixes );
		if ( null !== $override ) {
			return (bool) $override ? 'verified' : 'spoofed';
		}

		$cache_key = 'agenttoll_rdns_' . md5( $ip . '|' . implode( ',', $matched_suffixes ) );
		$cached    = get_transient( $cache_key );
		if ( false !== $cached ) {
			return 'ok' === $cached ? 'verified' : 'spoofed';
		}

		$host = @gethostbyaddr( $ip ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		$ok   = false;
		if ( is_string( $host ) && $host !== $ip ) {
			$host_lower = strtolower( rtrim( $host, '.' ) );
			foreach ( $matched_suffixes as $suffix ) {
				if ( str_ends_with( $host_lower, $suffix ) ) {
					$resolved = @gethostbynamel( $host ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
					if ( is_array( $resolved ) && in_array( $ip, $resolved, true ) ) {
						$ok = true;
						break;
					}
				}
			}
		}

		set_transient( $cache_key, $ok ? 'ok' : 'fail', 3600 );
		return $ok ? 'verified' : 'spoofed';
	}

	/**
	 * Determine protected front-end target (singular post, feed, or search).
	 *
	 * @param array<string,mixed> $settings Plugin settings.
	 * @return array{post_id:int,resource:string}|null
	 */
	private function frontend_target( array $settings ): ?array {
		if ( is_singular( AgentToll_Settings::protected_post_types() ) ) {
			$post_id = (int) get_queried_object_id();
			if ( $post_id < 1 || AgentToll_Settings::is_exempt( $post_id ) ) {
				return null;
			}
			return array(
				'post_id'  => $post_id,
				'resource' => 'post:' . $post_id,
			);
		}

		if ( ! empty( $settings['protect_feeds_search'] ) ) {
			if ( function_exists( 'is_feed' ) && is_feed() ) {
				return array(
					'post_id'  => 0,
					'resource' => 'feed:default',
				);
			}
			if ( function_exists( 'is_search' ) && is_search() ) {
				return array(
					'post_id'  => 0,
					'resource' => 'search:query',
				);
			}
		}

		return null;
	}

	/**
	 * Never block logged-in users, WP-CLI, cron, AJAX, or CORS preflight requests.
	 */
	private function is_system_or_authenticated_request(): bool {
		$bypass = false;
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_text_field( wp_unslash( (string) $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET';
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			$bypass = true;
		} elseif ( function_exists( 'wp_doing_cron' ) && wp_doing_cron() ) {
			$bypass = true;
		} elseif ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() ) {
			$bypass = true;
		} elseif ( function_exists( 'is_user_logged_in' ) && is_user_logged_in() ) {
			$bypass = true;
		} elseif ( 'OPTIONS' === $method ) {
			$bypass = true;
		}
		return (bool) apply_filters( 'agenttoll_is_system_request', $bypass );
	}

	/**
	 * Authorize.
	 *
	 * @param string $resource Resource.
	 * @param string $price Price.
	 * @return array{ok:bool,reason:string,tx_hash?:string,payment_response?:string}
	 */
	private function authorize( string $resource, string $price ): array {
		$token = $this->bearer_token();
		if ( '' !== $token ) {
			return $this->verifier->verify_token( $token, $resource, AgentToll_Settings::price_micro( $price ) );
		}

		$direct = $this->direct_payment_header();
		if ( null !== $direct ) {
			return $this->verifier->verify_direct_payment( $resource, $price, $direct['value'], $direct['header'] );
		}

		return array(
			'ok'     => false,
			'reason' => 'missing_token',
		);
	}

	/**
	 * Direct payment header.
	 *
	 * @return array{header:string,value:string}|null
	 */
	private function direct_payment_header(): ?array {
		$has_sig = isset( $_SERVER['HTTP_PAYMENT_SIGNATURE'] );
		$raw_sig = $has_sig
			? sanitize_text_field( wp_unslash( (string) $_SERVER['HTTP_PAYMENT_SIGNATURE'] ) )
			: ( isset( $_SERVER['HTTP_X_PAYMENT'] ) ? sanitize_text_field( wp_unslash( (string) $_SERVER['HTTP_X_PAYMENT'] ) ) : '' );
		if ( '' !== trim( $raw_sig ) ) {
			return array(
				'header' => $has_sig ? 'PAYMENT-SIGNATURE' : 'X-PAYMENT',
				'value'  => trim( $raw_sig ),
			);
		}
		$auth = isset( $_SERVER['HTTP_AUTHORIZATION'] )
			? sanitize_text_field( wp_unslash( (string) $_SERVER['HTTP_AUTHORIZATION'] ) )
			: ( isset( $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ) ? sanitize_text_field( wp_unslash( (string) $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ) ) : '' );
		if ( 0 === stripos( trim( $auth ), 'L402 ' ) ) {
			return array(
				'header' => 'Authorization',
				'value'  => trim( $auth ),
			);
		}
		return null;
	}

	/**
	 * Bearer token.
	 */
	private function bearer_token(): string {
		$header = isset( $_SERVER['HTTP_AUTHORIZATION'] )
			? sanitize_text_field( wp_unslash( (string) $_SERVER['HTTP_AUTHORIZATION'] ) )
			: ( isset( $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ) ? sanitize_text_field( wp_unslash( (string) $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ) ) : '' );

		if ( '' === $header && function_exists( 'getallheaders' ) ) {
			foreach ( (array) getallheaders() as $name => $value ) {
				if ( 0 === strcasecmp( (string) $name, 'Authorization' ) ) {
					$header = (string) $value;
					break;
				}
			}
		}

		if ( is_string( $header ) && preg_match( '/^Bearer\s+([A-Za-z0-9_\-\.]+)$/i', trim( $header ), $m ) ) {
			return $m[1];
		}
		return '';
	}

	/**
	 * User agent.
	 */
	private function user_agent(): string {
		$ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( (string) $_SERVER['HTTP_USER_AGENT'] ) ) : '';
		return substr( $ua, 0, 255 );
	}

	// Response building.

	/**
	 * Machine-readable payment challenge headers.
	 *
	 * @param string $resource Resource.
	 * @param string $price Price.
	 * @param float  $t0 T0.
	 * @return array<string,string>
	 */
	private function challenge_headers( string $resource, string $price, float $t0 ): array {
		$adapter  = AgentToll_Settlement_Registry::active();
		$protocol = $adapter ? $adapter->protocol() : 'unconfigured';
		$headers  = array(
			'X-Payment-Required' => 'true',
			'X-Price-Amount'     => $price,
			'X-Price-Currency'   => AgentToll_Settings::currency(),
			'X-Payment-Protocol' => $protocol,
			'X-Payment-Endpoint' => $this->relative_endpoint(),
			'X-Payment-Resource' => $resource, // Extra: tells the agent what to ask the endpoint to unlock.
			'Cache-Control'      => 'no-store, max-age=0',
			'Vary'               => 'User-Agent, Authorization, PAYMENT-SIGNATURE',
			'Server-Timing'      => $this->server_timing( $t0 ),
		);

		if ( $adapter instanceof AgentToll_Spec_Headers_Adapter ) {
			$raw_uri = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( (string) $_SERVER['REQUEST_URI'] ) ) : '/';
			$req_url = home_url( $raw_uri );
			foreach ( $adapter->challenge_headers( $resource, $price, AgentToll_Settings::currency(), $req_url ) as $k => $v ) {
				$headers[ $k ] = $v;
			}
		}
		return $headers;
	}

	/**
	 * Challenge body.
	 *
	 * @param string $resource Resource.
	 * @param string $price Price.
	 * @param string $reason Reason.
	 * @return array<string,mixed>
	 */
	private function challenge_body( string $resource, string $price, string $reason ): array {
		$adapter  = AgentToll_Settlement_Registry::active();
		$currency = AgentToll_Settings::currency();
		$extra    = $adapter ? $adapter->challenge_data( $resource, $price, $currency ) : array();
		$protocol = $adapter ? $adapter->protocol() : 'unconfigured';
		$payment  = array_merge(
			array(
				'protocol'          => $protocol,
				'endpoint'          => rest_url( AgentToll_Payment_Verifier::REST_NAMESPACE . AgentToll_Payment_Verifier::REST_ROUTE ),
				'method'            => 'POST',
				'token_ttl_seconds' => (int) AgentToll_Settings::get()['token_ttl'],
				'then'              => 'Retry the original request with header "Authorization: Bearer <token>".',
			),
			$extra
		);

		return array(
			'error'    => 'payment_required',
			'message'  => 'This content is licensed to AI agents on a pay-per-request basis. Settle the micropayment, then retry with "Authorization: Bearer <token>".',
			'reason'   => $reason,
			'resource' => $resource,
			'license'  => array(
				'publisher' => get_bloginfo( 'name' ),
				'terms'     => 'Automated access by AI crawlers requires a per-request micropayment. Human readers and traditional search indexers are unaffected.',
				'llms_txt'  => home_url( '/llms.txt' ),
			),
			'price'    => array(
				'amount'   => $price,
				'currency' => $currency,
			),
			'payment'  => $payment,
		);
	}

	/**
	 * Path(+query) form of the verify endpoint, e.g. "/wp-json/agenttoll/v1/verify".
	 * Plain-permalink sites get "/?rest_route=/agenttoll/v1/verify".
	 */
	private function relative_endpoint(): string {
		$url   = rest_url( AgentToll_Payment_Verifier::REST_NAMESPACE . AgentToll_Payment_Verifier::REST_ROUTE );
		$path  = (string) wp_parse_url( $url, PHP_URL_PATH );
		$query = (string) wp_parse_url( $url, PHP_URL_QUERY );
		return '' !== $query ? $path . '?' . $query : $path;
	}

	/**
	 * Is in flight reason.
	 *
	 * @param string $reason Reason.
	 */
	private function is_in_flight_reason( string $reason ): bool {
		return in_array( $reason, array( 'payment_in_flight', 'payment_pending' ), true );
	}

	/**
	 * Send in flight and exit.
	 *
	 * @param string $reason Reason.
	 * @param float  $t0 T0.
	 */
	private function send_in_flight_and_exit( string $reason, float $t0 ): void {
		status_header( 409 );
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Retry-After: 2' );
		header( 'Cache-Control: private, no-store' );
		header( 'Server-Timing: ' . $this->server_timing( $t0 ) );
		echo wp_json_encode(
			array(
				'error'   => 'payment_in_progress',
				'reason'  => $reason,
				'message' => __( 'A payment with this proof is currently being settled. Retry shortly.', 'agenttoll' ),
			),
			JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT
		);
		if ( function_exists( 'fastcgi_finish_request' ) ) {
			fastcgi_finish_request();
		}
		exit;
	}

	/**
	 * Send 402 and exit.
	 *
	 * @param string $resource Resource.
	 * @param string $price Price.
	 * @param string $reason Reason.
	 * @param float  $t0 T0.
	 */
	private function send_402_and_exit( string $resource, string $price, string $reason, float $t0 ): void {
		status_header( 402 );
		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		foreach ( $this->challenge_headers( $resource, $price, $t0 ) as $name => $value ) {
			header( $name . ': ' . $value );
		}

		echo wp_json_encode( $this->challenge_body( $resource, $price, $reason ), JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT );

		// Flush to the client first; the deferred DB log then runs off the critical path.
		if ( function_exists( 'fastcgi_finish_request' ) ) {
			fastcgi_finish_request();
		}
		exit;
	}

	/**
	 * Mark paid response.
	 *
	 * @param float  $t0 T0.
	 * @param string $payment_response Payment response.
	 */
	private function mark_paid_response( float $t0, string $payment_response = '' ): void {
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Standard WP page-cache bypass constant.
			define( 'DONOTCACHEPAGE', true );
		}
		if ( ! headers_sent() ) {
			header( 'Cache-Control: private, no-store' );
			header( 'Vary: User-Agent, Authorization, PAYMENT-SIGNATURE' );
			header( 'X-Payment-Status: paid' );
			if ( '' !== $payment_response ) {
				header( 'PAYMENT-RESPONSE: ' . $payment_response );
			}
			header( 'Server-Timing: ' . $this->server_timing( $t0 ) );
		}
	}

	/**
	 * Server timing.
	 *
	 * @param float $t0 T0.
	 */
	private function server_timing( float $t0 ): string {
		return sprintf( 'agenttoll;dur=%.2f', ( microtime( true ) - $t0 ) * 1000 );
	}

	/**
	 * Defer log.
	 *
	 * @param string $ua Ua.
	 * @param int    $post_id Post id.
	 * @param string $status Status.
	 * @param string $resource Resource.
	 * @param string $amount Amount.
	 * @param string $tx_hash Tx hash.
	 * @param string $mode Operating mode.
	 */
	private function defer_log( string $ua, int $post_id, string $status, string $resource = '', string $amount = '', string $tx_hash = '', string $mode = '' ): void {
		add_action(
			'shutdown',
			function () use ( $ua, $post_id, $status, $resource, $amount, $tx_hash, $mode ) {
				$this->logger->log( $ua, $post_id, $status, $resource, $amount, $tx_hash, $mode );
			}
		);
	}

	// Virtual /llms.txt endpoint.

	/**
	 * Is llms txt request.
	 */
	private function is_llms_txt_request(): bool {
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( (string) $_SERVER['REQUEST_URI'] ) ) : '';
		if ( '' === $uri || false === stripos( $uri, 'llms.txt' ) || ! is_404() ) {
			return false;
		}
		$req  = untrailingslashit( (string) wp_parse_url( $uri, PHP_URL_PATH ) );
		$mine = untrailingslashit( (string) wp_parse_url( home_url( '/llms.txt' ), PHP_URL_PATH ) );
		return $req === $mine;
	}

	/**
	 * Build llms txt.
	 *
	 * @param array<string,mixed> $settings Plugin settings.
	 */
	public function build_llms_txt( array $settings ): string {
		$adapter  = AgentToll_Settlement_Registry::active();
		$protocol = $adapter ? $adapter->protocol() : 'monitor-only';
		$lines    = array();
		$lines[]  = '# ' . get_bloginfo( 'name' );
		$lines[]  = '';
		$lines[]  = '> ' . get_bloginfo( 'description' );
		$lines[]  = '';
		$lines[]  = '## AI access policy';
		$lines[]  = '';
		$lines[]  = '- Human readers and traditional search indexers (Googlebot, Bingbot): free.';
		$lines[]  = '- AI crawlers (e.g. ' . implode( ', ', array_slice( (array) $settings['blocked_uas'], 0, 5 ) ) . '): paid per request via HTTP 402.';
		$lines[]  = '- Default price: ' . AgentToll_Settings::format_price( $settings['price'] ) . ' ' . AgentToll_Settings::currency() . ' per post.';
		$lines[]  = '- Protocol: ' . $protocol . ' (pluggable: x402, L402).';
		$lines[]  = '- Payment endpoint: ' . rest_url( AgentToll_Payment_Verifier::REST_NAMESPACE . AgentToll_Payment_Verifier::REST_ROUTE );
		$lines[]  = '- Flow: request a post -> receive 402 + X-Payment-* headers -> settle -> retry with "Authorization: Bearer <token>".';
		$lines[]  = '';

		return implode( "\n", $lines );
	}

	/**
	 * Serve llms txt.
	 *
	 * @param array<string,mixed> $settings Plugin settings.
	 */
	private function serve_llms_txt( array $settings ): void {
		status_header( 200 );
		header( 'Content-Type: text/plain; charset=utf-8' );
		header( 'Cache-Control: public, max-age=3600' );

		echo $this->build_llms_txt( $settings ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- text/plain.
		exit;
	}
}

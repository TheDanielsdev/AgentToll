<?php
/**
 * Comprehensive unit & integration test suite for AgentToll (no WP DB required).
 * Covers all current (v0.1) and new (v0.2) features across Settings, Settlement Adapters,
 * Payment Verifier, Interceptor, Logger, Admin, and WP-CLI.
 *
 * Run: php tests/run.php
 */

declare(strict_types=1);

namespace {

define( 'ABSPATH', __DIR__ . '/../' );
define( 'AGENTTOLL_VERSION', '0.2.0' );
define( 'AGENTTOLL_FILE', __DIR__ . '/../agenttoll.php' );
define( 'WP_CLI', true );

// ---- Minimal WordPress + WP-CLI shims ---------------------------------------

$GLOBALS['_wp_options']         = array();
$GLOBALS['_wp_transients']      = array();
$GLOBALS['_wp_posts']           = array();
$GLOBALS['_wp_post_meta']       = array();
$GLOBALS['_wp_filters']         = array();
$GLOBALS['_wp_actions']         = array();
$GLOBALS['_wp_settings_errors'] = array();
$GLOBALS['_wp_http_mock']       = null;
$GLOBALS['_wp_is_singular']     = false;
$GLOBALS['_wp_is_feed']         = false;
$GLOBALS['_wp_is_search']       = false;
$GLOBALS['_wp_queried_id']      = 0;
$GLOBALS['_wp_can_edit']        = true;
$GLOBALS['_wp_nonce_valid']     = true;
$GLOBALS['_wp_cli_output']      = array();

class WP_Error {
	public string $code;
	public string $message;
	/** @var mixed */
	public $data;

	public function __construct( string $code = '', string $message = '', $data = '' ) {
		$this->code    = $code;
		$this->message = $message;
		$this->data    = $data;
	}
	public function get_error_code(): string { return $this->code; }
	public function get_error_message(): string { return $this->message; }
	public function get_error_data() { return $this->data; }
}

class WP_REST_Server {
	public const CREATABLE = 'POST';
}

class WP_REST_Request {
	private string $method;
	private string $route;
	/** @var array<string,mixed> */
	private array $params;
	/** @var array<string,string> */
	private array $headers;

	public function __construct( string $method = 'GET', string $route = '', array $params = array(), array $headers = array() ) {
		$this->method  = strtoupper( $method );
		$this->route   = $route;
		$this->params  = $params;
		$this->headers = array_change_key_case( $headers, CASE_LOWER );
	}
	public function get_method(): string { return $this->method; }
	public function get_route(): string { return $this->route; }
	public function set_param( string $key, $val ): void { $this->params[ $key ] = $val; }
	public function get_param( string $key ) { return $this->params[ $key ] ?? null; }
	public function get_header( string $key ): ?string { return $this->headers[ strtolower( $key ) ] ?? null; }
	public function set_header( string $key, string $val ): void { $this->headers[ strtolower( $key ) ] = $val; }
}

class WP_REST_Response {
	/** @var mixed */
	public $data;
	public int $status;
	/** @var array<string,string> */
	public array $headers = array();

	public function __construct( $data = null, int $status = 200 ) {
		$this->data   = $data;
		$this->status = $status;
	}
	public function header( string $name, string $value ): void { $this->headers[ $name ] = $value; }
	public function get_status(): int { return $this->status; }
	public function get_data() { return $this->data; }
	public function get_headers(): array { return $this->headers; }
}

class WP_Post {
	public int $ID;
	public string $post_type;
	public string $post_status;
	public function __construct( int $id, string $type = 'post', string $status = 'publish' ) {
		$this->ID          = $id;
		$this->post_type   = $type;
		$this->post_status = $status;
	}
}

class Mock_WPDB {
	public string $prefix = 'wp_';
	public int $insert_id = 0;
	/** @var array<int,object> */
	public array $rows = array();
	/** @var array<int,object> */
	public array $payments = array();
	private int $next_id = 1;
	private int $next_pay_id = 1;

	public function get_charset_collate(): string { return 'DEFAULT CHARSET=utf8mb4'; }
	public function suppress_errors( bool $suppress = true ): bool { return false; }
	public function insert( string $table, array $data, array $format = array() ): bool {
		$row          = (object) array_merge( array( 'id' => $this->next_id++ ), $data );
		$this->rows[] = $row;
		return true;
	}
	public function update( string $table, array $data, array $where, array $f = array(), array $wf = array() ) {
		if ( str_contains( $table, 'agenttoll_payments' ) ) {
			foreach ( $this->payments as $p ) {
				if ( $p->id === (int) $where['id'] ) {
					foreach ( $data as $k => $v ) {
						$p->$k = $v;
					}
					return 1;
				}
			}
		}
		return 0;
	}
	public function prepare( string $query, ...$args ): string {
		foreach ( $args as $arg ) {
			$query = preg_replace( '/%[ds]/', is_int( $arg ) ? (string) $arg : "'" . addslashes( (string) $arg ) . "'", $query, 1 );
		}
		return $query;
	}
	public function get_row( string $query ) {
		if ( str_contains( $query, 'agenttoll_payments' ) && preg_match( "/proof_hash = '([^']+)'/", $query, $m ) ) {
			foreach ( $this->payments as $p ) {
				if ( $p->proof_hash === $m[1] ) {
					return $p;
				}
			}
		}
		return null;
	}
	public function get_var( string $query ) {
		if ( str_contains( $query, 'agenttoll_payments' ) && preg_match( "/status = 'pending'/", $query ) ) {
			foreach ( $this->payments as $p ) {
				if ( 'pending' === $p->status ) {
					return $p->created_at;
				}
			}
			return null;
		}
		return null;
	}
	public function get_results( string $query ): array {
		if ( str_contains( $query, 'agenttoll_payments' ) && preg_match( "/status = 'pending'/", $query ) ) {
			return array_values( array_filter( $this->payments, static fn( $p ) => 'pending' === $p->status ) );
		}
		$src = str_contains( $query, 'agenttoll_payments' ) ? $this->payments : $this->rows;
		if ( false !== stripos( $query, 'GROUP BY status' ) ) {
			$counts = array();
			foreach ( $src as $r ) {
				$counts[ $r->status ] = ( $counts[ $r->status ] ?? 0 ) + 1;
			}
			$out = array();
			foreach ( $counts as $status => $n ) {
				$out[] = (object) array( 'status' => $status, 'n' => $n );
			}
			return $out;
		}
		$rev = array_reverse( $src );
		if ( preg_match( '/LIMIT\s+(\d+)/i', $query, $m ) ) {
			return array_slice( $rev, 0, (int) $m[1] );
		}
		return $rev;
	}
	public function query( string $query ) {
		if ( false !== stripos( $query, 'TRUNCATE TABLE' ) ) {
			$this->rows = array();
			return true;
		}
		if ( preg_match( "/DELETE FROM .*agenttoll_payments WHERE id = (\d+)/", $query, $m ) ) {
			$del_id         = (int) $m[1];
			$this->payments = array_values( array_filter( $this->payments, static fn( $p ) => $p->id !== $del_id ) );
			return 1;
		}
		if ( preg_match( "/INSERT INTO .*agenttoll_payments.*VALUES \('([^']*)', '([^']*)', '([^']*)', '([^']*)', '', (\d+), '([^']*)', '([^']*)', '([^']*)', '', '([^']*)'\)/s", $query, $m ) ) {
			$proof_hash = $m[4];
			foreach ( $this->payments as $existing ) {
				if ( $existing->proof_hash === $proof_hash ) {
					return false;
				}
			}
			$id               = $this->next_pay_id++;
			$this->insert_id  = $id;
			$this->payments[] = (object) array(
				'id'            => $id,
				'created_at'    => $m[1],
				'expires_at'    => $m[2],
				'adapter'       => $m[3],
				'proof_hash'    => $proof_hash,
				'tx_hash'       => '',
				'amount_atomic' => (int) $m[5],
				'asset'         => $m[6],
				'network'       => $m[7],
				'resource'      => $m[8],
				'receipt_json'  => '',
				'status'        => $m[9],
			);
			return 1;
		}
		return true;
	}
}

$GLOBALS['wpdb'] = new Mock_WPDB();

class WP_CLI {
	public static function add_command( string $name, string $class ): void {}
	public static function line( string $msg ): void { $GLOBALS['_wp_cli_output'][] = $msg; }
	public static function success( string $msg ): void { $GLOBALS['_wp_cli_output'][] = 'Success: ' . $msg; }
}

} // end global namespace

namespace WP_CLI\Utils {
	function format_items( string $format, array $items, array $fields ): void {
		$GLOBALS['_wp_cli_output'][] = array( 'format' => $format, 'items' => $items, 'fields' => $fields );
	}
}

namespace {

function __( string $text, string $domain = 'default' ): string { return $text; }
function sanitize_text_field( string $str ): string { return trim( strip_tags( $str ) ); }
function sanitize_key( string $key ): string { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( $key ) ); }
function esc_url_raw( string $url ): string { return filter_var( $url, FILTER_VALIDATE_URL ) ? $url : ''; }
function wp_unslash( string $str ): string { return stripslashes( $str ); }
function wp_json_encode( $data, int $options = 0 ) { return json_encode( $data, $options ); }
function home_url( string $path = '' ): string { return 'https://example.test' . $path; }
function rest_url( string $path = '' ): string { return 'https://example.test/wp-json/' . ltrim( $path, '/' ); }
function get_bloginfo( string $show = '' ): string { return 'name' === $show ? 'Test Blog' : 'Just another site'; }
function wp_parse_url( string $url, int $component = -1 ) { return parse_url( $url, $component ); }
function wp_rand( int $min = 0, int $max = 0 ): int { return random_int( $min, $max ); }
function untrailingslashit( string $str ): string { return rtrim( $str, '/\\' ); }
function is_wp_error( $thing ): bool { return $thing instanceof WP_Error; }
function plugin_basename( string $file ): string { return basename( $file ); }
function is_singular( $types = '' ): bool { return (bool) $GLOBALS['_wp_is_singular']; }
function is_feed( $feeds = '' ): bool { return (bool) $GLOBALS['_wp_is_feed']; }
function is_search(): bool { return (bool) $GLOBALS['_wp_is_search']; }
function is_404(): bool { return false; }
function get_queried_object_id(): int { return (int) $GLOBALS['_wp_queried_id']; }
function current_user_can( string $cap, ...$args ): bool { return (bool) $GLOBALS['_wp_can_edit']; }
function wp_verify_nonce( string $nonce, string $action ): bool { return (bool) $GLOBALS['_wp_nonce_valid']; }
function add_settings_error( string $setting, string $code, string $message, string $type = 'error' ): void {
	$GLOBALS['_wp_settings_errors'][] = compact( 'setting', 'code', 'message', 'type' );
}
function get_option( string $name, $default = false ) {
	return $GLOBALS['_wp_options'][ $name ] ?? $default;
}
function add_option( string $name, $value, string $deprecated = '', $autoload = 'yes' ): bool {
	if ( isset( $GLOBALS['_wp_options'][ $name ] ) ) {
		return false;
	}
	$GLOBALS['_wp_options'][ $name ] = $value;
	return true;
}
function update_option( string $name, $value ): bool {
	$GLOBALS['_wp_options'][ $name ] = $value;
	return true;
}
function get_transient( string $key ) {
	return $GLOBALS['_wp_transients'][ $key ] ?? false;
}
function set_transient( string $key, $value, int $ttl = 0 ): bool {
	$GLOBALS['_wp_transients'][ $key ] = $value;
	return true;
}
function delete_transient( string $key ): bool {
	unset( $GLOBALS['_wp_transients'][ $key ] );
	return true;
}
function get_post( int $id ) {
	return $GLOBALS['_wp_posts'][ $id ] ?? null;
}
function get_post_meta( int $id, string $key, bool $single = false ) {
	return $GLOBALS['_wp_post_meta'][ $id ][ $key ] ?? '';
}
function update_post_meta( int $id, string $key, $val ): bool {
	$GLOBALS['_wp_post_meta'][ $id ][ $key ] = $val;
	return true;
}
function delete_post_meta( int $id, string $key ): bool {
	unset( $GLOBALS['_wp_post_meta'][ $id ][ $key ] );
	return true;
}
function get_post_type_object( string $type ) {
	if ( 'post' === $type ) {
		return (object) array( 'rest_base' => 'posts' );
	}
	if ( 'article' === $type ) {
		return (object) array( 'rest_base' => 'articles' );
	}
	return null;
}
function add_action( string $tag, $cb, int $priority = 10, int $args = 1 ): void {
	$GLOBALS['_wp_actions'][ $tag ][] = $cb;
}
function add_filter( string $tag, $cb, int $priority = 10, int $args = 1 ): void {
	$GLOBALS['_wp_filters'][ $tag ][] = $cb;
}
function apply_filters( string $tag, $value, ...$args ) {
	foreach ( $GLOBALS['_wp_filters'][ $tag ] ?? array() as $cb ) {
		$value = $cb( $value, ...$args );
	}
	return $value;
}
function remove_all_filters_shim( string $tag ): void {
	unset( $GLOBALS['_wp_filters'][ $tag ] );
}
function wp_remote_post( string $url, array $args = array() ) {
	if ( is_callable( $GLOBALS['_wp_http_mock'] ) ) {
		return ( $GLOBALS['_wp_http_mock'] )( $url, $args );
	}
	return new WP_Error( 'http_disabled', 'Network disabled in unit tests.' );
}
function wp_remote_get( string $url, array $args = array() ) {
	return wp_remote_post( $url, $args );
}
function wp_safe_remote_get( string $url, array $args = array() ) {
	return wp_remote_post( $url, $args );
}
function wp_safe_remote_post( string $url, array $args = array() ) {
	return wp_remote_post( $url, $args );
}
function wp_remote_retrieve_response_code( $res ): int { return is_array( $res ) ? (int) ( $res['response']['code'] ?? 0 ) : 0; }
function wp_remote_retrieve_body( $res ): string { return is_array( $res ) ? (string) ( $res['body'] ?? '' ) : ''; }

require_once ABSPATH . 'includes/class-settings.php';
require_once ABSPATH . 'includes/class-settlement-adapter.php';
require_once ABSPATH . 'includes/class-logger.php';
require_once ABSPATH . 'includes/class-payments.php';
require_once ABSPATH . 'includes/class-payment-verifier.php';
require_once ABSPATH . 'includes/class-interceptor.php';
require_once ABSPATH . 'includes/class-admin.php';
require_once ABSPATH . 'includes/class-cli.php';

// ---- Tiny assertion runner --------------------------------------------------

$passed = 0;
$failed = 0;

function assert_true( bool $cond, string $msg ): void {
	global $passed, $failed;
	if ( $cond ) {
		$passed++;
	} else {
		$failed++;
		fwrite( STDERR, "FAIL: {$msg}\n" );
	}
}

function assert_same( $expected, $actual, string $msg ): void {
	assert_true( $expected === $actual, "{$msg} (expected " . var_export( $expected, true ) . ', got ' . var_export( $actual, true ) . ')' );
}

// ---- Seed test state --------------------------------------------------------

$GLOBALS['_wp_posts'][1] = new WP_Post( 1, 'post', 'publish' );
$GLOBALS['_wp_posts'][2] = new WP_Post( 2, 'article', 'publish' );
$GLOBALS['_wp_posts'][3] = new WP_Post( 3, 'post', 'draft' );
$GLOBALS['_wp_posts'][4] = new WP_Post( 4, 'post', 'publish' );

$GLOBALS['_wp_post_meta'][4]['_agenttoll_exempt'] = '1';
$GLOBALS['_wp_post_meta'][1]['_agenttoll_price']  = '0.02';

AgentToll_Settings::install_defaults();
$settings = AgentToll_Settings::get();
assert_true( strlen( $settings['secret_key'] ) === 64, 'install_defaults generates 64-char hex secret' );

// Calling install_defaults again must not overwrite existing secret_key.
$orig_secret = $settings['secret_key'];
AgentToll_Settings::install_defaults();
assert_same( $orig_secret, AgentToll_Settings::get()['secret_key'], 'install_defaults is idempotent' );

// ---- 1. Settings & pricing & P0-1 defaults ----------------------------------

assert_same( 'monitor', $settings['mode'], 'fresh install defaults to monitor mode' );
assert_same( 'x402', $settings['adapter'], 'fresh install defaults to x402 adapter (not mock)' );
assert_true( ! AgentToll_Settings::is_mock_allowed(), 'mock adapter disabled when AGENTTOLL_ALLOW_MOCK/WP_DEBUG not set' );
assert_true( ! isset( AgentToll_Settlement_Registry::get_all()['mock'] ), 'mock adapter absent from registry in production' );
assert_same( '0.005', AgentToll_Settings::format_price( '0.005000' ), 'format_price trims trailing zeros' );
assert_same( '0', AgentToll_Settings::format_price( -1 ), 'format_price clamps negative to 0' );
assert_same( 5000, AgentToll_Settings::price_micro( '0.005' ), 'price_micro converts to millionths' );
assert_same( 2900, AgentToll_Settings::price_micro( '0.0029' ), 'price_micro exact integer math avoids float drift' );
assert_same( 12345678, AgentToll_Settings::price_micro( '12.345678' ), 'price_micro handles 6 decimals exactly' );
assert_same( null, AgentToll_Settings::parse_price_micro( '-0.01' ), 'parse_price_micro rejects negative' );
assert_same( null, AgentToll_Settings::parse_price_micro( '0.1234567' ), 'parse_price_micro rejects >6 decimals' );
assert_same( null, AgentToll_Settings::parse_price_micro( '100.01' ), 'parse_price_micro rejects >100' );
assert_same( null, AgentToll_Settings::parse_price_micro( 'abc' ), 'parse_price_micro rejects non-numeric' );
assert_true( AgentToll_Settings::is_valid_evm_address( '0x049fb6Ed4B0D7Be114Aa49Dd7e5Ee36e06DC4c48' ), 'EIP-55 valid payTo passes' );
assert_true( AgentToll_Settings::is_valid_evm_address( '0x036CbD53842c5426634e7929541eC2318f3dCF7e' ), 'EIP-55 valid USDC passes' );
assert_true( ! AgentToll_Settings::is_valid_evm_address( '0x0000000000000000000000000000000000000000' ), 'zero address rejected' );
assert_true( ! AgentToll_Settings::is_valid_evm_address( '0x049fb6ed4b0d7be114aa49dd7e5ee36e06dc4c48' ), 'all-lowercase non-checksummed address rejected' );
assert_true( ! AgentToll_Settings::is_valid_evm_address( '0x049FB6Ed4B0D7Be114Aa49Dd7e5Ee36e06DC4c48' ), 'bad EIP-55 checksum rejected' );
assert_true( AgentToll_Settings::is_valid_https_url( 'https://x402.org/facilitator' ), 'HTTPS URL passes' );
assert_true( ! AgentToll_Settings::is_valid_https_url( 'http://x402.org/facilitator' ), 'HTTP facilitator URL rejected' );
assert_same( 'USD', AgentToll_Settings::currency(), 'currency defaults to USD' );
assert_same( '0.02', AgentToll_Settings::price_for( 1 ), 'price_for uses per-post override' );
assert_same( '0.005', AgentToll_Settings::price_for( 0 ), 'price_for(0) uses default price' );
assert_true( AgentToll_Settings::is_exempt( 4 ), 'is_exempt detects _agenttoll_exempt=1' );
assert_true( ! AgentToll_Settings::is_exempt( 1 ), 'non-exempt post returns false' );
assert_same( array( 'posts' => 'post' ), AgentToll_Settings::rest_base_map(), 'rest_base_map maps posts->post' );

// ---- 2. Token issue & verification ------------------------------------------

$verifier = new AgentToll_Payment_Verifier();
$issued   = $verifier->issue_token( 'post:1', 20000 );
$ok       = $verifier->verify_token( $issued['token'], 'post:1', 20000 );
assert_true( $ok['ok'], 'valid token passes verify_token' );

assert_same( 'malformed_token', $verifier->verify_token( '', 'post:1', 20000 )['reason'], 'empty token rejected' );
assert_same( 'malformed_token', $verifier->verify_token( str_repeat( 'a', 1025 ), 'post:1', 20000 )['reason'], 'oversized token rejected' );
assert_same( 'malformed_token', $verifier->verify_token( 'nodot', 'post:1', 20000 )['reason'], 'token without dot rejected' );
assert_same( 'resource_mismatch', $verifier->verify_token( $issued['token'], 'post:99', 20000 )['reason'], 'token bound to resource' );
assert_same( 'insufficient_amount', $verifier->verify_token( $issued['token'], 'post:1', 25000 )['reason'], 'token rejected if price increased' );
assert_same( 'bad_signature', $verifier->verify_token( $issued['token'] . 'x', 'post:1', 20000 )['reason'], 'tampered signature rejected' );

$sign = static function ( array $c ) use ( $settings ): string {
	$p = AgentToll_Payment_Verifier::b64url_encode( (string) wp_json_encode( $c ) );
	$s = AgentToll_Payment_Verifier::b64url_encode( hash_hmac( 'sha256', $p, $settings['secret_key'], true ) );
	return $p . '.' . $s;
};

$c_exp        = $issued['claims'];
$c_exp['exp'] = time() - 10;
assert_same( 'token_expired', $verifier->verify_token( $sign( $c_exp ), 'post:1', 20000 )['reason'], 'expired token rejected' );

$c_fut        = $issued['claims'];
$c_fut['iat'] = time() + 120;
$c_fut['exp'] = time() + 300;
assert_same( 'token_from_future', $verifier->verify_token( $sign( $c_fut ), 'post:1', 20000 )['reason'], 'future iat rejected' );

$c_iss        = $issued['claims'];
$c_iss['iss'] = 'https://other-site.test';
assert_same( 'issuer_mismatch', $verifier->verify_token( $sign( $c_iss ), 'post:1', 20000 )['reason'], 'issuer mismatch rejected' );

$c_cur        = $issued['claims'];
$c_cur['cur'] = 'EUR';
assert_same( 'currency_mismatch', $verifier->verify_token( $sign( $c_cur ), 'post:1', 20000 )['reason'], 'currency mismatch rejected' );

$c_bad_v      = $issued['claims'];
$c_bad_v['v'] = 99;
assert_same( 'bad_claims', $verifier->verify_token( $sign( $c_bad_v ), 'post:1', 20000 )['reason'], 'unsupported claim version rejected' );

// ---- 3. Monitor mode, Mock gating, L402, x402 (/verify+/settle) & replay ----

$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$req_ok                 = new WP_REST_Request( 'POST', '/agenttoll/v1/verify', array( 'resource' => 'post:1', 'payment_proof' => 'p' ) );

// Monitor mode blocks /verify and lets REST crawlers pass through.
$res_mon = $verifier->handle_verify( $req_ok );
assert_true( is_wp_error( $res_mon ) && 'agenttoll_monitor_only' === $res_mon->get_error_code(), 'monitor mode blocks /verify with 503' );
$_SERVER['HTTP_USER_AGENT'] = 'GPTBot/1.0';
$logger      = new AgentToll_Logger();
$interceptor = new AgentToll_Interceptor( $verifier, $logger );
// WP_CLI is defined true in this test runner for CLI tests; allow interceptor tests to run.
add_filter( 'agenttoll_is_system_request', static fn() => false );
assert_same( null, $interceptor->handle_rest( null, null, new WP_REST_Request( 'GET', '/wp/v2/posts/1' ) ), 'monitor mode passes AI crawlers without 402' );

// Switch to enforce mode; mock adapter must still be rejected in production.
$GLOBALS['_wp_options'][ AgentToll_Settings::OPTION ]['mode']    = 'enforce';
$GLOBALS['_wp_options'][ AgentToll_Settings::OPTION ]['adapter'] = 'mock';
AgentToll_Settings::flush_cache();
$res_nomock = $verifier->handle_verify( $req_ok );
assert_true( is_wp_error( $res_nomock ) && 'agenttoll_no_adapter' === $res_nomock->get_error_code(), 'mock adapter rejected when AGENTTOLL_ALLOW_MOCK is off' );

// L402 adapter is experimental: excluded unless AGENTTOLL_EXPERIMENTAL is true.
$GLOBALS['_wp_options'][ AgentToll_Settings::OPTION ]['adapter'] = 'l402';
AgentToll_Settings::flush_cache();
$l402_disabled = $verifier->handle_verify( new WP_REST_Request( 'POST', '/agenttoll/v1/verify', array( 'resource' => 'post:1', 'payment_proof' => 'a:b' ) ) );
assert_true( is_wp_error( $l402_disabled ) && 'agenttoll_no_adapter' === $l402_disabled->get_error_code(), 'L402 disabled when AGENTTOLL_EXPERIMENTAL is off' );

define( 'AGENTTOLL_EXPERIMENTAL', true );
$l402_unconf = $verifier->handle_verify( new WP_REST_Request( 'POST', '/agenttoll/v1/verify', array( 'resource' => 'post:1', 'payment_proof' => 'a:b' ) ) );
assert_true( is_wp_error( $l402_unconf ) && 'agenttoll_l402_unconfigured' === $l402_unconf->get_error_code(), 'L402 fails closed when unconfigured' );

$GLOBALS['_wp_options'][ AgentToll_Settings::OPTION ]['l402_invoice_url'] = 'https://ln.test/api/v1/payments';
$GLOBALS['_wp_options'][ AgentToll_Settings::OPTION ]['l402_api_key']     = 'legacy-db-key';
assert_same( '', AgentToll_Settings::l402_api_key(), 'l402_api_key never read from DB options' );
define( 'AGENTTOLL_L402_API_KEY', 'ln-secret-key' );
assert_same( 'ln-secret-key', AgentToll_Settings::l402_api_key(), 'l402_api_key read from wp-config constant' );
AgentToll_Settings::purge_db_secrets();
assert_true( ! array_key_exists( 'l402_api_key', $GLOBALS['_wp_options'][ AgentToll_Settings::OPTION ] ), 'purge_db_secrets deletes legacy l402_api_key from options' );
AgentToll_Settings::flush_cache();

$l402_adapter = new AgentToll_L402_Adapter();
$preimage     = bin2hex( random_bytes( 32 ) );
$payment_hash = hash( 'sha256', hex2bin( $preimage ) );
$macaroon     = $l402_adapter->issue_macaroon( $payment_hash, 'post:1' );
$l402_proof   = $macaroon . ':' . $preimage;
$res_l402_ok  = $verifier->handle_verify( new WP_REST_Request( 'POST', '/agenttoll/v1/verify', array( 'resource' => 'post:1', 'payment_proof' => $l402_proof ) ) );
assert_true( $res_l402_ok instanceof WP_REST_Response && 200 === $res_l402_ok->get_status(), 'L402 accepts valid macaroon + sha256(preimage)' );
assert_same( 'l402', $res_l402_ok->get_data()['protocol'], 'L402 response advertises l402 protocol' );

// Anti-replay: reusing same L402 proof must fail with 409 agenttoll_proof_reused.
$res_l402_replay = $verifier->handle_verify( new WP_REST_Request( 'POST', '/agenttoll/v1/verify', array( 'resource' => 'post:1', 'payment_proof' => $l402_proof ) ) );
assert_true( is_wp_error( $res_l402_replay ) && 'agenttoll_proof_reused' === $res_l402_replay->get_error_code(), 'L402 proof replay rejected (1 payment -> 1 token)' );

$res_l402_bad = $verifier->handle_verify( new WP_REST_Request( 'POST', '/agenttoll/v1/verify', array( 'resource' => 'post:1', 'payment_proof' => $macaroon . ':' . str_repeat( '0', 64 ) ) ) );
assert_true( is_wp_error( $res_l402_bad ) && 'agenttoll_l402_invalid_preimage' === $res_l402_bad->get_error_code(), 'L402 rejects wrong preimage' );

$res_l402_fmt = $verifier->handle_verify( new WP_REST_Request( 'POST', '/agenttoll/v1/verify', array( 'resource' => 'post:1', 'payment_proof' => 'badformat' ) ) );
assert_true( is_wp_error( $res_l402_fmt ) && 'agenttoll_l402_malformed' === $res_l402_fmt->get_error_code(), 'L402 rejects malformed proof' );

// x402 adapter: calls /verify AND /settle, checks replay, fails closed.
$GLOBALS['_wp_options'][ AgentToll_Settings::OPTION ]['adapter'] = 'x402';
AgentToll_Settings::flush_cache();

$res_x402_missing = $verifier->handle_verify( new WP_REST_Request( 'POST', '/agenttoll/v1/verify', array( 'resource' => 'post:1' ) ) );
assert_true( is_wp_error( $res_x402_missing ) && 'agenttoll_missing_proof' === $res_x402_missing->get_error_code(), 'x402 rejects missing proof' );

$res_x402_unconf = $verifier->handle_verify( new WP_REST_Request( 'POST', '/agenttoll/v1/verify', array( 'resource' => 'post:1', 'payment_proof' => 'abc' ) ) );
assert_true( is_wp_error( $res_x402_unconf ) && 'agenttoll_x402_unconfigured' === $res_x402_unconf->get_error_code(), 'x402 requires pay_to and facilitator_url' );

$GLOBALS['_wp_options'][ AgentToll_Settings::OPTION ]['x402_pay_to']          = '0x049fb6Ed4B0D7Be114Aa49Dd7e5Ee36e06DC4c48';
$GLOBALS['_wp_options'][ AgentToll_Settings::OPTION ]['x402_facilitator_url'] = 'https://facilitator.test';
AgentToll_Settings::flush_cache();

$calls                    = array();
$GLOBALS['_wp_http_mock'] = static function ( string $url ) use ( &$calls ) {
	$calls[] = $url;
	if ( str_ends_with( $url, '/verify' ) ) {
		return array( 'response' => array( 'code' => 200 ), 'body' => '{"isValid":true}' );
	}
	return array( 'response' => array( 'code' => 200 ), 'body' => '{"success":true,"transaction":"0xabc"}' );
};
$res_x402_hdr = $verifier->handle_verify( new WP_REST_Request( 'POST', '/agenttoll/v1/verify', array( 'resource' => 'post:1' ), array( 'PAYMENT-SIGNATURE' => 'sig-1' ) ) );
assert_true( $res_x402_hdr instanceof WP_REST_Response && 200 === $res_x402_hdr->get_status(), 'x402 accepts PAYMENT-SIGNATURE after /verify + /settle' );
assert_same( array( 'https://facilitator.test/verify', 'https://facilitator.test/settle' ), $calls, 'x402 calls both /verify and /settle' );

// Replaying same x402 proof rejected.
$res_x402_replay = $verifier->handle_verify( new WP_REST_Request( 'POST', '/agenttoll/v1/verify', array( 'resource' => 'post:1' ), array( 'PAYMENT-SIGNATURE' => 'sig-1' ) ) );
assert_true( is_wp_error( $res_x402_replay ) && 'agenttoll_proof_reused' === $res_x402_replay->get_error_code(), 'x402 proof replay rejected' );

// /settle failure must fail closed.
$GLOBALS['_wp_http_mock'] = static function ( string $url ) {
	if ( str_ends_with( $url, '/verify' ) ) {
		return array( 'response' => array( 'code' => 200 ), 'body' => '{"isValid":true}' );
	}
	return array( 'response' => array( 'code' => 200 ), 'body' => '{"success":false}' );
};
$res_x402_settle_fail = $verifier->handle_verify( new WP_REST_Request( 'POST', '/agenttoll/v1/verify', array( 'resource' => 'post:1', 'payment_proof' => 'sig-2' ) ) );
assert_true( is_wp_error( $res_x402_settle_fail ) && 'agenttoll_x402_settle_failed' === $res_x402_settle_fail->get_error_code(), 'x402 fails closed if /settle fails' );

$GLOBALS['_wp_http_mock'] = null;
$res_x402_err             = $verifier->handle_verify( new WP_REST_Request( 'POST', '/agenttoll/v1/verify', array( 'resource' => 'post:1', 'payment_proof' => 'sig-3' ) ) );
assert_true( is_wp_error( $res_x402_err ) && 'agenttoll_facilitator_error' === $res_x402_err->get_error_code(), 'x402 returns 502 WP_Error when facilitator unreachable' );

// Draft, exempt, disabled, and rate limit checks.
$res_draft = $verifier->handle_verify( new WP_REST_Request( 'POST', '/agenttoll/v1/verify', array( 'resource' => 'post:3' ) ) );
assert_true( is_wp_error( $res_draft ) && 'agenttoll_bad_resource' === $res_draft->get_error_code(), 'draft post rejected on /verify' );
$res_exempt = $verifier->handle_verify( new WP_REST_Request( 'POST', '/agenttoll/v1/verify', array( 'resource' => 'post:4' ) ) );
assert_true( is_wp_error( $res_exempt ) && 'agenttoll_bad_resource' === $res_exempt->get_error_code(), 'exempt post rejected on /verify' );

$GLOBALS['_wp_options'][ AgentToll_Settings::OPTION ]['rate_limit_rpm'] = 2;
$GLOBALS['_wp_transients'] = array();
AgentToll_Settings::flush_cache();
$verifier->handle_verify( new WP_REST_Request( 'POST', '/agenttoll/v1/verify', array( 'resource' => 'post:1', 'payment_proof' => 'rl-1' ) ) );
$verifier->handle_verify( new WP_REST_Request( 'POST', '/agenttoll/v1/verify', array( 'resource' => 'post:1', 'payment_proof' => 'rl-2' ) ) );
$res_rl = $verifier->handle_verify( new WP_REST_Request( 'POST', '/agenttoll/v1/verify', array( 'resource' => 'post:1', 'payment_proof' => 'rl-3' ) ) );
assert_true( is_wp_error( $res_rl ) && 'agenttoll_rate_limited' === $res_rl->get_error_code(), 'rate limiter blocks 3rd request when rpm=2' );

$GLOBALS['_wp_options'][ AgentToll_Settings::OPTION ]['rate_limit_rpm'] = 60;
$GLOBALS['_wp_transients'] = array();
AgentToll_Settings::flush_cache();

// ---- 4. Interceptor REST, Frontend & /llms.txt ------------------------------

$_SERVER['HTTP_USER_AGENT'] = 'Mozilla/5.0';
unset( $_SERVER['HTTP_AUTHORIZATION'], $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] );
assert_same( null, $interceptor->handle_rest( null, null, new WP_REST_Request( 'GET', '/wp/v2/posts/1' ) ), 'human UA passes through REST' );

$_SERVER['HTTP_USER_AGENT'] = 'archive.org_bot';
assert_same( null, $interceptor->handle_rest( null, null, new WP_REST_Request( 'GET', '/wp/v2/posts/1' ) ), 'whitelisted UA passes through REST' );

$_SERVER['HTTP_USER_AGENT'] = 'GPTBot/1.0';
assert_same( null, $interceptor->handle_rest( null, null, new WP_REST_Request( 'POST', '/wp/v2/posts/1' ) ), 'non-GET/HEAD REST request passes through' );
assert_same( null, $interceptor->handle_rest( null, null, new WP_REST_Request( 'GET', '/wp/v2/users' ) ), 'non-protected REST route passes through' );
assert_same( null, $interceptor->handle_rest( null, null, new WP_REST_Request( 'GET', '/wp/v2/posts/4' ) ), 'exempt post passes through REST' );
assert_same( null, $interceptor->handle_rest( null, null, new WP_REST_Request( 'GET', '/wp/v2/posts/999' ) ), 'non-existent REST post falls through to WP 404' );

$rest_402 = $interceptor->handle_rest( null, null, new WP_REST_Request( 'GET', '/wp/v2/posts/1' ) );
assert_true( $rest_402 instanceof WP_REST_Response && 402 === $rest_402->get_status(), 'GPTBot receives 402 on /wp/v2/posts/1' );
assert_same( 'post:1', $rest_402->get_headers()['X-Payment-Resource'], '402 header advertises post:1' );
assert_same( '0.02', $rest_402->get_headers()['X-Price-Amount'], '402 header advertises per-post price 0.02' );
assert_true( isset( $rest_402->get_headers()['PAYMENT-REQUIRED'] ), '402 header includes spec-compliant PAYMENT-REQUIRED' );
$decoded_pr = json_decode( base64_decode( $rest_402->get_headers()['PAYMENT-REQUIRED'] ), true );
assert_same( 2, $decoded_pr['x402Version'] ?? null, 'PAYMENT-REQUIRED decodes to x402Version 2' );
assert_same( 'eip155:84532', $decoded_pr['accepts'][0]['network'] ?? null, 'PAYMENT-REQUIRED advertises eip155:84532' );
assert_true( isset( $rest_402->get_headers()['Server-Timing'] ), '402 header includes Server-Timing' );

// Custom post type via filter.
add_filter( 'agenttoll_protected_post_types', static fn( $types ) => array( 'post', 'article' ) );
$rest_cpt = $interceptor->handle_rest( null, null, new WP_REST_Request( 'GET', '/wp/v2/articles/2' ) );
assert_true( $rest_cpt instanceof WP_REST_Response && 402 === $rest_cpt->get_status(), 'custom post type /wp/v2/articles/2 protected when filtered' );

// Direct x402 v2 PAYMENT-SIGNATURE header: idempotent re-delivery on same resource, rejected on different resource.
$fac_calls                = 0;
$GLOBALS['_wp_http_mock'] = static function ( string $url ) use ( &$fac_calls ) {
	$fac_calls++;
	if ( str_ends_with( $url, '/verify' ) ) {
		return array( 'response' => array( 'code' => 200 ), 'body' => '{"isValid":true}' );
	}
	return array( 'response' => array( 'code' => 200 ), 'body' => '{"success":true,"transaction":"0xdeadbeef"}' );
};
unset( $_SERVER['HTTP_AUTHORIZATION'], $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] );
$_SERVER['HTTP_PAYMENT_SIGNATURE'] = base64_encode( '{"x402Version":2,"payload":{"sig":"0x1"}}' );
assert_same( null, $interceptor->handle_rest( null, null, new WP_REST_Request( 'GET', '/wp/v2/posts/1' ) ), 'direct PAYMENT-SIGNATURE unlocks REST post' );
assert_same( 2, $fac_calls, 'first direct payment calls /verify and /settle' );
// Same resource within TTL -> idempotent re-delivery (no extra facilitator calls).
assert_same( null, $interceptor->handle_rest( null, null, new WP_REST_Request( 'GET', '/wp/v2/posts/1' ) ), 'same-resource PAYMENT-SIGNATURE re-serves content idempotently' );
assert_same( 2, $fac_calls, 'idempotent re-delivery does not re-call facilitator' );
// Different resource with same proof -> rejected.
$diff_res_402 = $interceptor->handle_rest( null, null, new WP_REST_Request( 'GET', '/wp/v2/articles/2' ) );
assert_true( $diff_res_402 instanceof WP_REST_Response && 402 === $diff_res_402->get_status(), 'same PAYMENT-SIGNATURE on different resource rejected' );
unset( $_SERVER['HTTP_PAYMENT_SIGNATURE'] );
$GLOBALS['_wp_http_mock'] = null;
$_SERVER['REDIRECT_HTTP_AUTHORIZATION'] = 'Bearer ' . $issued['token'];
assert_same( null, $interceptor->handle_rest( null, null, new WP_REST_Request( 'GET', '/wp/v2/posts/1' ) ), 'valid Bearer token in REDIRECT_HTTP_AUTHORIZATION unlocks' );
assert_true( defined( 'DONOTCACHEPAGE' ) && DONOTCACHEPAGE === true, 'paid response defines DONOTCACHEPAGE' );

// Frontend pass-through with valid token.
$GLOBALS['_wp_is_singular'] = true;
$GLOBALS['_wp_queried_id']  = 1;
$interceptor->handle_frontend(); // Should return cleanly without exiting.
assert_true( true, 'handle_frontend returns cleanly when valid Bearer token is present' );

// /llms.txt content.
$llms = $interceptor->build_llms_txt( AgentToll_Settings::get() );
assert_true( str_contains( $llms, '# Test Blog' ) && str_contains( $llms, 'HTTP 402' ) && str_contains( $llms, '0.005 USD' ), 'build_llms_txt renders policy' );

// ---- 5. Logger --------------------------------------------------------------

$logger->clear();
$logger->log( 'GPTBot/1.0', 1, AgentToll_Logger::STATUS_BLOCKED, 'post:1', '0.02' );
$logger->log( 'GPTBot/1.0', 1, AgentToll_Logger::STATUS_PAID, 'post:1', '0.02' );
$counts = $logger->counts();
assert_same( 1, $counts['blocked'], 'logger counts 1 blocked' );
assert_same( 1, $counts['paid'], 'logger counts 1 paid' );
$recent = $logger->recent( 10 );
assert_same( 2, count( $recent ), 'logger recent returns 2 rows' );
assert_same( 'post:1', $recent[0]->resource, 'logger stores resource' );
assert_same( '0.02', $recent[0]->amount, 'logger stores amount' );

// ---- 6. Admin (sanitize, meta box, CSV export) ------------------------------

$admin     = new AgentToll_Admin( $logger );
$sanitized = $admin->sanitize(
	array(
		'enabled'        => '1',
		'price'          => '0,015',
		'currency'       => 'eur',
		'token_ttl'      => 10,
		'blocked_uas'    => "GPTBot\nGPTBot\nClaudeBot",
		'whitelist_uas'  => 'archive.org_bot',
		'adapter'        => 'l402',
		'rate_limit_rpm' => 120,
	)
);
assert_same( '0.015', $sanitized['price'], 'admin sanitize normalizes comma decimals' );
assert_same( 'EUR', $sanitized['currency'], 'admin sanitize uppercases currency' );
assert_same( 30, $sanitized['token_ttl'], 'admin sanitize clamps token_ttl >= 30' );
assert_same( array( 'GPTBot', 'ClaudeBot' ), $sanitized['blocked_uas'], 'admin sanitize deduplicates UAs' );
assert_same( 'l402', $sanitized['adapter'], 'admin sanitize accepts valid adapter' );
assert_same( 120, $sanitized['rate_limit_rpm'], 'admin sanitize stores rate_limit_rpm' );

// Meta box save.
$_POST['agenttoll_meta_nonce']  = 'ok';
$_POST['agenttoll_meta_price']  = '0.075';
$_POST['agenttoll_meta_exempt'] = '1';
$admin->save_meta_box( 2 );
assert_same( '0.075', $GLOBALS['_wp_post_meta'][2]['_agenttoll_price'], 'save_meta_box saves _agenttoll_price' );
assert_same( '1', $GLOBALS['_wp_post_meta'][2]['_agenttoll_exempt'], 'save_meta_box saves _agenttoll_exempt' );

// CSV export.
$csv = $admin->build_logs_csv( $recent );
assert_true( str_contains( $csv, 'id,created_at_utc,mode,status,post_id,resource,amount,user_agent' ) && str_contains( $csv, 'post:1,0.02,GPTBot/1.0' ), 'build_logs_csv formats header and rows' );

// Payments ledger & CSV export + mainnet confirmation guard.
$payments = new AgentToll_Payments();
$pay_counts = $payments->counts();
assert_true( $pay_counts['settled'] >= 2, 'payments ledger recorded settled rows' );
$pay_csv = $admin->build_payments_csv( $payments->all_for_export() );
assert_true( str_contains( $pay_csv, 'id,created_at_utc,adapter,status,amount_atomic,asset,network,resource,tx_hash,proof_hash' ), 'build_payments_csv includes ledger columns' );

$san_mainnet_locked = $admin->sanitize( array( 'x402_environment' => 'mainnet', 'confirm_mainnet' => '1' ) );
assert_same( 'testnet', $san_mainnet_locked['x402_environment'], 'mainnet locked when AGENTTOLL_ENABLE_MAINNET is not defined' );

// Price floor warning.
$GLOBALS['_wp_settings_errors'] = array();
$admin->sanitize( array( 'price' => '0.005', 'price_floor' => '0.01' ) );
$floor_warn = array_filter( $GLOBALS['_wp_settings_errors'], static fn( $e ) => 'agenttoll_price_floor' === $e['code'] );
assert_true( count( $floor_warn ) === 1, 'admin warns when price is below floor' );

// Per-network asset config (Base Mainnet vs Base Sepolia).
$sepolia_asset = AgentToll_Settings::x402_asset_for( 'eip155:84532' );
$mainnet_asset = AgentToll_Settings::x402_asset_for( 'eip155:8453' );
assert_same( 'USDC', $sepolia_asset['name'], 'Base Sepolia uses USDC EIP-712 name' );
assert_same( 'USD Coin', $mainnet_asset['name'], 'Base Mainnet uses USD Coin EIP-712 name' );
assert_same( '0x833589fCD6eDb6E08f4c7C32D4f71b54bdA02913', $mainnet_asset['asset'], 'Base Mainnet uses official USDC address' );

// Facilitator auth hook + pending settlement + WP-Cron reconciliation.
$seen_auth_hdr = '';
add_filter(
	'agenttoll_x402_facilitator_headers',
	static function ( array $h ) {
		$h['Authorization'] = 'Bearer test-cdp-jwt';
		return $h;
	}
);
$settle_attempts          = 0;
$GLOBALS['_wp_http_mock'] = static function ( string $url, array $args ) use ( &$settle_attempts, &$seen_auth_hdr ) {
	$seen_auth_hdr = $args['headers']['Authorization'] ?? '';
	if ( str_ends_with( $url, '/verify' ) ) {
		return array( 'response' => array( 'code' => 200 ), 'body' => '{"isValid":true}' );
	}
	$settle_attempts++;
	// First 2 attempts (initial + 1 retry) time out -> pending; 3rd attempt (cron) succeeds.
	if ( $settle_attempts <= 2 ) {
		return new WP_Error( 'http_request_failed', 'Operation timed out' );
	}
	return array( 'response' => array( 'code' => 200 ), 'body' => '{"success":true,"transaction":"0xreconciled"}' );
};
$pending_res = $verifier->verify_direct_payment( 'post:1', '0.02', 'pending-proof-1', 'PAYMENT-SIGNATURE' );
assert_true( ! $pending_res['ok'] && 'agenttoll_settle_pending' === $pending_res['reason'], 'timeout after 1 retry marks pending and never serves content' );
assert_same( 'Bearer test-cdp-jwt', $seen_auth_hdr, 'facilitator auth hook injects Authorization header' );
assert_same( 1, $payments->counts()['pending'], 'payments ledger has 1 pending row' );

$verifier->reconcile_pending();
assert_same( 0, $payments->counts()['pending'], 'WP-Cron reconcile_pending resolves pending row' );
$reconciled_row = $payments->find_by_proof_hash( hash( 'sha256', 'x402|pending-proof-1' ) );
assert_same( 'settled', $reconciled_row->status ?? '', 'reconciled row marked settled' );
assert_same( '0xreconciled', $reconciled_row->tx_hash ?? '', 'reconciled row stores tx_hash' );
$GLOBALS['_wp_http_mock'] = null;
remove_all_filters_shim( 'agenttoll_x402_facilitator_headers' );

// /settle call-count invariant: 10 same-resource + 5 different-resource calls with same proof -> /settle called AT MOST ONCE.
$settle_call_count        = 0;
$GLOBALS['_wp_http_mock'] = static function ( string $url ) use ( &$settle_call_count ) {
	if ( str_ends_with( $url, '/verify' ) ) {
		return array( 'response' => array( 'code' => 200 ), 'body' => '{"isValid":true}' );
	}
	$settle_call_count++;
	return array( 'response' => array( 'code' => 200 ), 'body' => '{"success":true,"transaction":"0xsettleonce"}' );
};
$same_ok_count = 0;
for ( $i = 0; $i < 10; $i++ ) {
	$r = $verifier->verify_direct_payment( 'post:1', '0.02', 'invariant-proof-1', 'PAYMENT-SIGNATURE' );
	if ( $r['ok'] ) {
		$same_ok_count++;
	}
}
$diff_ok_count = 0;
for ( $i = 0; $i < 5; $i++ ) {
	$r = $verifier->verify_direct_payment( 'post:2', '0.005', 'invariant-proof-1', 'PAYMENT-SIGNATURE' );
	if ( $r['ok'] ) {
		$diff_ok_count++;
	}
}
assert_same( 1, $settle_call_count, '/settle called at most once across 10 same + 5 diff calls' );
assert_same( 10, $same_ok_count, 'all 10 same-resource calls served idempotently' );
assert_same( 0, $diff_ok_count, 'all 5 different-resource calls rejected' );
$GLOBALS['_wp_http_mock'] = null;

// In-flight duplicate handling: active reserved/pending same-resource returns payment_in_flight / payment_pending (409 + Retry-After, no PAYMENT-REQUIRED).
$inflight_hash = hash( 'sha256', 'x402|inflight-proof-1' );
$inflight_acq  = $payments->acquire( 'x402', $inflight_hash, 5000, 'USDC', 'eip155:84532', 'post:1' );
assert_same( 'reserved', $inflight_acq['action'], 'initial in-flight proof acquires reservation' );
$inflight_dup  = $payments->acquire( 'x402', $inflight_hash, 5000, 'USDC', 'eip155:84532', 'post:1' );
assert_same( 'conflict', $inflight_dup['action'], 'concurrent same-resource returns conflict' );
assert_same( 'payment_in_flight', $inflight_dup['reason'], 'concurrent same-resource returns payment_in_flight' );
$inflight_diff = $payments->acquire( 'x402', $inflight_hash, 5000, 'USDC', 'eip155:84532', 'post:2' );
assert_same( 'proof_reused', $inflight_diff['reason'], 'different-resource with active reserved proof returns proof_reused (402)' );

unset( $_SERVER['HTTP_AUTHORIZATION'], $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] );
$_SERVER['HTTP_USER_AGENT']        = 'GPTBot/1.0';
$_SERVER['REQUEST_METHOD']         = 'GET';
$_SERVER['HTTP_PAYMENT_SIGNATURE'] = 'inflight-proof-1';
$rest_409 = $interceptor->handle_rest( null, null, new WP_REST_Request( 'GET', '/wp/v2/posts/1' ) );
assert_true( $rest_409 instanceof WP_REST_Response, 'in-flight REST duplicate returns WP_REST_Response' );
assert_same( 409, $rest_409->status, 'in-flight REST duplicate returns HTTP 409' );
assert_same( '2', $rest_409->headers['Retry-After'] ?? '', 'in-flight 409 sets Retry-After: 2' );
assert_same( 'private, no-store', $rest_409->headers['Cache-Control'] ?? '', 'in-flight 409 sets Cache-Control: private, no-store' );
assert_true( ! isset( $rest_409->headers['PAYMENT-REQUIRED'] ), 'in-flight 409 omits PAYMENT-REQUIRED' );
unset( $_SERVER['HTTP_PAYMENT_SIGNATURE'] );

$payments->mark_pending( (int) $inflight_acq['id'] );
$pending_dup = $payments->acquire( 'x402', $inflight_hash, 5000, 'USDC', 'eip155:84532', 'post:1' );
assert_same( 'payment_pending', $pending_dup['reason'], 'pending same-resource returns payment_pending (409)' );
$payments->mark_failed( (int) $inflight_acq['id'] );

// ---- 10. Package 2, 4, 5, 6: Presets, /supported, Circle, CDP JWT, Header/TTL/Fail-open ----

// Presets & /supported capability check.
$presets = AgentToll_Settings::x402_facilitator_presets();
assert_same( 'https://facilitator.payai.network', $presets['payai']['url'], 'PayAI preset URL matches' );
assert_true( $presets['x402_org']['testnet_only'], 'x402.org preset marked testnet_only' );

$san_x402org_mainnet = $admin->sanitize( array( 'x402_environment' => 'mainnet', 'x402_facilitator_preset' => 'x402_org', 'confirm_mainnet' => '1' ) );
assert_same( 'testnet', $san_x402org_mainnet['x402_environment'], 'x402.org refused on mainnet' );

$x402_inst = new AgentToll_X402_Adapter();
$GLOBALS['_wp_http_mock'] = static fn() => array(
	'response' => array( 'code' => 200 ),
	'body'     => '{"kinds":[{"x402Version":2,"scheme":"exact","network":"eip155:84532"}]}',
);
$cap_ok = $x402_inst->check_supported( 'https://facilitator.payai.network', 'eip155:84532' );
assert_true( $cap_ok['ok'] && $cap_ok['reachable'] && $cap_ok['supports_network'], 'check_supported detects supported network' );

$cap_miss = $x402_inst->check_supported( 'https://facilitator.payai.network', 'eip155:8453' );
assert_true( ! $cap_miss['ok'] && $cap_miss['reachable'] && ! $cap_miss['supports_network'], 'check_supported fails closed on missing network' );
$GLOBALS['_wp_http_mock'] = null;

// Circle preset (API-key mode) + pending -> status polling -> settled.
$hdr_missing_circle = $x402_inst->build_facilitator_headers( 'POST', 'https://api.circle.com/v1/facilitator/x402/settle', 'circle_api_key', array() );
assert_true( is_wp_error( $hdr_missing_circle ) && 'agenttoll_circle_no_key' === $hdr_missing_circle->get_error_code(), 'Circle fails closed when AGENTTOLL_CIRCLE_API_KEY missing' );

define( 'AGENTTOLL_CIRCLE_API_KEY', 'test-circle-key-only' );
$hdr_circle = $x402_inst->build_facilitator_headers( 'POST', 'https://api.circle.com/v1/facilitator/x402/settle', 'circle_api_key', array() );
assert_same( 'Bearer test-circle-key-only', $hdr_circle['Authorization'] ?? '', 'Circle injects Bearer API key header' );

$GLOBALS['_wp_options'][ AgentToll_Settings::OPTION ]['x402_auth_mode']       = 'circle_api_key';
$GLOBALS['_wp_options'][ AgentToll_Settings::OPTION ]['x402_facilitator_url'] = 'https://api.circle.com/v1/facilitator/x402';
AgentToll_Settings::flush_cache();
$GLOBALS['_wp_http_mock'] = static function ( string $url ) {
	if ( str_ends_with( $url, '/verify' ) ) {
		return array( 'response' => array( 'code' => 200 ), 'body' => '{"isValid":true}' );
	}
	if ( str_ends_with( $url, '/settle' ) ) {
		return array( 'response' => array( 'code' => 200 ), 'body' => '{"errorReason":"settlement_pending","paymentId":"pay-circle-1","retryAfterMs":1000}' );
	}
	if ( str_ends_with( $url, '/status/pay-circle-1' ) ) {
		return array( 'response' => array( 'code' => 200 ), 'body' => '{"status":"settled","transaction":"0xcircle123"}' );
	}
	return new WP_Error( 'unexpected_url', $url );
};
$circle_pending = $verifier->verify_direct_payment( 'post:1', '0.02', 'circle-proof-1', 'PAYMENT-SIGNATURE' );
assert_true( ! $circle_pending['ok'] && 'agenttoll_settle_pending' === $circle_pending['reason'], 'Circle settlement_pending never serves content' );
// Advance not_before in transient so cron polls /status/pay-circle-1 immediately.
$c_row = $payments->find_by_proof_hash( hash( 'sha256', 'x402|circle-proof-1' ) );
assert_same( 'pending', $c_row->status ?? '', 'Circle pending row saved in ledger' );
$t_state = get_transient( 'agenttoll_pending_settle_' . $c_row->id );
$t_state['not_before'] = time() - 5;
set_transient( 'agenttoll_pending_settle_' . $c_row->id, $t_state, 3600 );
$verifier->reconcile_pending();
$c_row_after = $payments->find_by_proof_hash( hash( 'sha256', 'x402|circle-proof-1' ) );
assert_same( 'settled', $c_row_after->status ?? '', 'Circle status polling settles pending row' );
assert_same( '0xcircle123', $c_row_after->tx_hash ?? '', 'Circle status polling stores tx_hash' );
$GLOBALS['_wp_http_mock'] = null;
$GLOBALS['_wp_options'][ AgentToll_Settings::OPTION ]['x402_auth_mode']       = 'none';
$GLOBALS['_wp_options'][ AgentToll_Settings::OPTION ]['x402_facilitator_url'] = 'https://facilitator.test';
AgentToll_Settings::flush_cache();

// Coinbase CDP JWT signing: fail closed when constants missing.
$cdp_missing = $x402_inst->sign_cdp_jwt( 'POST', 'https://api.cdp.coinbase.com/platform/v2/x402/verify' );
assert_true( is_wp_error( $cdp_missing ) && 'agenttoll_cdp_no_key' === $cdp_missing->get_error_code(), 'CDP JWT fails closed when constants missing' );

// Package 6: Header hygiene, TTL, fail-open & bypasses.
$GLOBALS['_wp_options'][ AgentToll_Settings::OPTION ]['mode'] = 'enforce';
AgentToll_Settings::flush_cache();
// Verify OPTIONS request never blocked.
$_SERVER['REQUEST_METHOD']  = 'OPTIONS';
$_SERVER['HTTP_USER_AGENT'] = 'GPTBot/1.0';
remove_all_filters_shim( 'agenttoll_is_system_request' );
assert_same( null, $interceptor->handle_rest( null, null, new WP_REST_Request( 'GET', '/wp/v2/posts/1' ) ), 'OPTIONS preflight never blocked' );
$_SERVER['REQUEST_METHOD'] = 'GET';
add_filter( 'agenttoll_is_system_request', static fn() => false );

// Verify logger never receives raw PAYMENT-SIGNATURE or API keys.
$raw_sig_sample = 'secret-sig-value-12345';
$_SERVER['HTTP_PAYMENT_SIGNATURE'] = $raw_sig_sample;
$GLOBALS['_wp_http_mock'] = static fn( string $u ) => str_ends_with( $u, '/verify' )
	? array( 'response' => array( 'code' => 200 ), 'body' => '{"isValid":true}' )
	: array( 'response' => array( 'code' => 200 ), 'body' => '{"success":true,"transaction":"0xhygiene"}' );
$interceptor->handle_rest( null, null, new WP_REST_Request( 'GET', '/wp/v2/posts/1' ) );
foreach ( $GLOBALS['wpdb']->rows as $log_row ) {
	$serialized = json_encode( $log_row );
	assert_true( ! str_contains( (string) $serialized, $raw_sig_sample ), 'raw PAYMENT-SIGNATURE never stored in logs' );
}
unset( $_SERVER['HTTP_PAYMENT_SIGNATURE'] );
$GLOBALS['_wp_http_mock'] = null;

// ---- 7. WP-CLI --------------------------------------------------------------

$cli = new AgentToll_CLI();
$GLOBALS['_wp_cli_output'] = array();
$cli->status( array(), array() );
assert_true( count( $GLOBALS['_wp_cli_output'] ) >= 7, 'WP-CLI status prints summary lines' );

$GLOBALS['_wp_cli_output'] = array();
$cli->logs( array(), array( 'limit' => 5 ) );
assert_true( is_array( $GLOBALS['_wp_cli_output'][0] ) && 'table' === $GLOBALS['_wp_cli_output'][0]['format'], 'WP-CLI logs formats table' );

$before_key = AgentToll_Settings::get()['secret_key'];
$cli->rotate_key( array(), array() );
$after_key = AgentToll_Settings::get()['secret_key'];
assert_true( strlen( $after_key ) === 64 && $after_key !== $before_key, 'WP-CLI rotate-key generates new 64-char secret' );

// ---- 8. Hardening features (single-use jti, empty UA, rDNS, feeds/search) ---

// Single-use tokens.
$GLOBALS['_wp_options'][ AgentToll_Settings::OPTION ]['single_use_tokens'] = 1;
$GLOBALS['_wp_transients'] = array();
AgentToll_Settings::flush_cache();
$su_tok = $verifier->issue_token( 'post:1', 20000 );
assert_same( 'resource_mismatch', $verifier->verify_token( $su_tok['token'], 'post:99', 20000 )['reason'], 'wrong resource does not burn jti' );
assert_true( $verifier->verify_token( $su_tok['token'], 'post:1', 20000 )['ok'], 'single-use token succeeds on 1st use' );
assert_same( 'token_already_used', $verifier->verify_token( $su_tok['token'], 'post:1', 20000 )['reason'], 'single-use token rejected on 2nd use' );
$GLOBALS['_wp_options'][ AgentToll_Settings::OPTION ]['single_use_tokens'] = 0;
AgentToll_Settings::flush_cache();

// Empty UA challenge.
$_SERVER['HTTP_USER_AGENT'] = '';
unset( $_SERVER['HTTP_AUTHORIZATION'], $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] );
assert_same( null, $interceptor->handle_rest( null, null, new WP_REST_Request( 'GET', '/wp/v2/posts/1' ) ), 'empty UA passes when challenge_empty_ua=0' );
$GLOBALS['_wp_options'][ AgentToll_Settings::OPTION ]['challenge_empty_ua'] = 1;
AgentToll_Settings::flush_cache();
$empty_402 = $interceptor->handle_rest( null, null, new WP_REST_Request( 'GET', '/wp/v2/posts/1' ) );
assert_true( $empty_402 instanceof WP_REST_Response && 402 === $empty_402->get_status(), 'empty UA challenged with 402 when challenge_empty_ua=1' );
$GLOBALS['_wp_options'][ AgentToll_Settings::OPTION ]['challenge_empty_ua'] = 0;
AgentToll_Settings::flush_cache();

// Search bot rDNS verification.
$GLOBALS['_wp_options'][ AgentToll_Settings::OPTION ]['verify_search_bots'] = 1;
AgentToll_Settings::flush_cache();
$_SERVER['HTTP_USER_AGENT'] = 'Mozilla/5.0 (compatible; Googlebot/2.1)';
$_SERVER['REMOTE_ADDR']     = '198.51.100.1';
add_filter( 'agenttoll_verify_bot_ip', static fn( $v, $ip ) => '66.249.66.1' === $ip );
$spoof_402 = $interceptor->handle_rest( null, null, new WP_REST_Request( 'GET', '/wp/v2/posts/1' ) );
assert_true( $spoof_402 instanceof WP_REST_Response && 402 === $spoof_402->get_status(), 'spoofed Googlebot IP challenged with 402' );
$_SERVER['REMOTE_ADDR'] = '66.249.66.1';
assert_same( null, $interceptor->handle_rest( null, null, new WP_REST_Request( 'GET', '/wp/v2/posts/1' ) ), 'verified Googlebot IP passes through' );
$GLOBALS['_wp_options'][ AgentToll_Settings::OPTION ]['verify_search_bots'] = 0;
AgentToll_Settings::flush_cache();

// Feed & search resources (with mocked x402 facilitator /verify + /settle).
$GLOBALS['_wp_http_mock'] = static function ( string $url ) {
	if ( str_ends_with( $url, '/verify' ) ) {
		return array( 'response' => array( 'code' => 200 ), 'body' => '{"isValid":true}' );
	}
	return array( 'response' => array( 'code' => 200 ), 'body' => '{"success":true,"transaction":"0xfeed"}' );
};
$res_feed = $verifier->handle_verify( new WP_REST_Request( 'POST', '/agenttoll/v1/verify', array( 'resource' => 'feed:default', 'payment_proof' => 'feed-sig' ) ) );
assert_true( $res_feed instanceof WP_REST_Response && 200 === $res_feed->get_status(), 'feed:default settles when protect_feeds_search=1' );
$res_search = $verifier->handle_verify( new WP_REST_Request( 'POST', '/agenttoll/v1/verify', array( 'resource' => 'search:query', 'payment_proof' => 'search-sig' ) ) );
assert_true( $res_search instanceof WP_REST_Response && 200 === $res_search->get_status(), 'search:query settles when protect_feeds_search=1' );
$GLOBALS['_wp_http_mock'] = null;

$GLOBALS['_wp_is_singular']    = false;
$GLOBALS['_wp_is_feed']        = true;
$_SERVER['HTTP_USER_AGENT']    = 'GPTBot/1.0';
$_SERVER['HTTP_AUTHORIZATION'] = 'Bearer ' . $res_feed->get_data()['token'];
$interceptor->handle_frontend();
assert_true( true, 'handle_frontend unlocks feed:default with valid Bearer token' );
$GLOBALS['_wp_is_feed']        = false;
$GLOBALS['_wp_is_search']      = true;
$_SERVER['HTTP_AUTHORIZATION'] = 'Bearer ' . $res_search->get_data()['token'];
$interceptor->handle_frontend();
assert_true( true, 'handle_frontend unlocks search:query with valid Bearer token' );
$GLOBALS['_wp_is_search'] = false;

$GLOBALS['_wp_options'][ AgentToll_Settings::OPTION ]['protect_feeds_search'] = 0;
AgentToll_Settings::flush_cache();
$res_feed_off = $verifier->handle_verify( new WP_REST_Request( 'POST', '/agenttoll/v1/verify', array( 'resource' => 'feed:default' ) ) );
assert_true( is_wp_error( $res_feed_off ) && 'agenttoll_bad_resource' === $res_feed_off->get_error_code(), 'feed:default rejected when protect_feeds_search=0' );

// Admin sanitize persists hardening toggles.
$san_hard = $admin->sanitize(
	array(
		'challenge_empty_ua'   => '1',
		'verify_search_bots'   => '1',
		'protect_feeds_search' => '1',
		'single_use_tokens'    => '1',
	)
);
assert_same( 1, $san_hard['challenge_empty_ua'], 'sanitize saves challenge_empty_ua' );
assert_same( 1, $san_hard['verify_search_bots'], 'sanitize saves verify_search_bots' );
assert_same( 1, $san_hard['protect_feeds_search'], 'sanitize saves protect_feeds_search' );
assert_same( 1, $san_hard['single_use_tokens'], 'sanitize saves single_use_tokens' );

// ---- 11. Package 11 & 10: CSV injection, PayAI auth / credits / live fee ----

$hostile_rows = array(
	(object) array( 'id' => 1, 'created_at' => '2026-12-20 00:00:00', 'status' => 'blocked', 'post_id' => 1, 'resource' => 'post:1', 'amount' => '0.005', 'user_agent' => '=CMD|"/C calc"!A0' ),
	(object) array( 'id' => 2, 'created_at' => '2026-12-20 00:00:00', 'status' => 'blocked', 'post_id' => 1, 'resource' => 'post:1', 'amount' => '0.005', 'user_agent' => '+SUM(1,1)' ),
	(object) array( 'id' => 3, 'created_at' => '2026-12-20 00:00:00', 'status' => 'blocked', 'post_id' => 1, 'resource' => 'post:1', 'amount' => '0.005', 'user_agent' => '-1+1' ),
	(object) array( 'id' => 4, 'created_at' => '2026-12-20 00:00:00', 'status' => 'blocked', 'post_id' => 1, 'resource' => 'post:1', 'amount' => '0.005', 'user_agent' => '@SUM(1,1)' ),
	(object) array( 'id' => 5, 'created_at' => '2026-12-20 00:00:00', 'status' => 'blocked', 'post_id' => 1, 'resource' => 'post:1', 'amount' => '0.005', 'user_agent' => "\t=1+1" ),
	(object) array( 'id' => 6, 'created_at' => '2026-12-20 00:00:00', 'status' => 'blocked', 'post_id' => 1, 'resource' => 'post:1', 'amount' => '0.005', 'user_agent' => "\r=1+1" ),
);
$hostile_csv = $admin->build_logs_csv( $hostile_rows );
assert_true( str_contains( $hostile_csv, "'=CMD" ), 'CSV neutralises leading =' );
assert_true( str_contains( $hostile_csv, "'+SUM(1,1)" ), 'CSV neutralises leading +' );
assert_true( str_contains( $hostile_csv, "'-1+1" ), 'CSV neutralises leading -' );
assert_true( str_contains( $hostile_csv, "'@SUM(1,1)" ), 'CSV neutralises leading @' );
assert_true( str_contains( $hostile_csv, "'\t=1+1" ), 'CSV neutralises leading tab' );
assert_true( str_contains( $hostile_csv, "'\r=1+1" ), 'CSV neutralises leading CR' );

// PayAI anonymous mode (no keys) + exhausted /free-credits fail-closed + live /pricing fee.
$hdr_payai_anon = $x402_inst->build_facilitator_headers( 'POST', 'https://facilitator.payai.network/settle', 'payai_jwt', array() );
assert_true( is_array( $hdr_payai_anon ) && ! isset( $hdr_payai_anon['Authorization'] ), 'PayAI omits Authorization when key constants unset' );

$GLOBALS['_wp_options'][ AgentToll_Settings::OPTION ]['x402_facilitator_preset'] = 'payai';
$GLOBALS['_wp_options'][ AgentToll_Settings::OPTION ]['x402_facilitator_url']    = 'https://facilitator.payai.network';
$GLOBALS['_wp_options'][ AgentToll_Settings::OPTION ]['x402_pay_to']             = '0x049fb6Ed4B0D7Be114Aa49Dd7e5Ee36e06DC4c48';
AgentToll_Settings::flush_cache();

$GLOBALS['_wp_http_mock'] = static function ( string $url ) {
	if ( str_contains( $url, '/free-credits' ) ) {
		return array(
			'response' => array( 'code' => 200 ),
			'body'     => '{"status":"exhausted","exhausted":true,"topUpUrl":"https://merchant.payai.network/top-up?payTo=0x049fb"}',
		);
	}
	if ( str_contains( $url, '/pricing' ) ) {
		return array(
			'response' => array( 'code' => 200 ),
			'body'     => '{"asOf":"2026-12-20T08:00:00Z","rates":[{"network":"eip155:8453","scheme":"exact","transferMethod":"eip3009","credits":"1.37","usd":"0.00137"}]}',
		);
	}
	return array( 'response' => array( 'code' => 200 ), 'body' => '{}' );
};

$payai_exhausted = $x402_inst->verify(
	new WP_REST_Request( 'POST', '/agenttoll/v1/verify', array( 'resource' => 'post:1', 'payment_proof' => 'e30=' ) ),
	'post:1',
	'0.005',
	'USD'
);
assert_true( is_wp_error( $payai_exhausted ) && 'agenttoll_payai_credits_exhausted' === $payai_exhausted->get_error_code(), 'PayAI exhausted free credits fails closed' );
assert_true( ! empty( $GLOBALS['_wp_options']['agenttoll_payai_credits_status']['exhausted'] ), 'PayAI exhausted status saved for admin notice' );

$live_fee_res = $x402_inst->fetch_live_fee( 'https://facilitator.payai.network', 'eip155:8453', 'exact', 'eip3009' );
assert_same( '0.00137', $live_fee_res['usd'] ?? '', 'fetch_live_fee returns exact network/scheme/transferMethod rate' );
$GLOBALS['_wp_http_mock'] = null;

if ( function_exists( 'sodium_crypto_sign_seed_keypair' ) ) {
	$payai_kp = sodium_crypto_sign_seed_keypair( random_bytes( 32 ) );
	$payai_sk = sodium_crypto_sign_secretkey( $payai_kp );
	define( 'AGENTTOLL_PAYAI_API_KEY_ID', 'payai_key_test' );
	define( 'AGENTTOLL_PAYAI_API_KEY_SECRET', base64_encode( $payai_sk ) );
	$hdr_payai_jwt = $x402_inst->build_facilitator_headers( 'POST', 'https://facilitator.payai.network/settle', 'payai_jwt', array() );
	assert_true( is_array( $hdr_payai_jwt ) && str_starts_with( $hdr_payai_jwt['Authorization'] ?? '', 'Bearer ' ), 'PayAI signs Ed25519 JWT when key constants defined' );
}

// ---- 12. Package 13: Upgrade safety (v0.2.0 mock/enforce -> monitor-only) -----

// Test A: v0.2.0 with adapter=mock, mode=enforce -> forced to x402 + monitor (note: WP_DEBUG is false in tests/run.php).
$GLOBALS['_wp_options'][ AgentToll_Settings::OPTION ] = array(
	'enabled' => 1,
	'adapter' => 'mock',
	'mode'    => 'enforce',
);
AgentToll_Settings::flush_cache();
AgentToll_Settings::migrate_on_upgrade();
$upg_a = AgentToll_Settings::get();
assert_same( 'monitor', $upg_a['mode'], 'upgrade from mock+enforce resets mode to monitor' );
assert_same( 'x402', $upg_a['adapter'], 'upgrade from mock resets adapter to x402 when mock not allowed' );
assert_true( ! AgentToll_Settings::is_enforcing(), 'is_enforcing false after mock upgrade' );

// Test B: v0.2.0 with no mode key -> forced to monitor.
$GLOBALS['_wp_options'][ AgentToll_Settings::OPTION ] = array(
	'enabled' => 1,
	'adapter' => 'x402',
);
AgentToll_Settings::flush_cache();
AgentToll_Settings::migrate_on_upgrade();
assert_same( 'monitor', AgentToll_Settings::get()['mode'], 'upgrade with missing mode defaults to monitor' );

// Test C: enforce with missing/invalid payTo never enforces.
$GLOBALS['_wp_options'][ AgentToll_Settings::OPTION ] = array(
	'enabled'     => 1,
	'adapter'     => 'x402',
	'mode'        => 'enforce',
	'x402_pay_to' => '',
);
AgentToll_Settings::flush_cache();
assert_true( ! AgentToll_Settings::is_enforcing(), 'is_enforcing false when x402 payTo is missing' );
AgentToll_Settings::migrate_on_upgrade();
assert_same( 'monitor', AgentToll_Settings::get()['mode'], 'upgrade with enforce and missing payTo resets to monitor' );

// ---- 13. Package 14: Admin polish, mojibake, L402 hide, legacy collapse, reconcile ----

// 13a. No mojibake in plugin PHP files.
$php_files = array_merge( array( __DIR__ . '/../agenttoll.php' ), glob( __DIR__ . '/../includes/*.php' ) ?: array() );
$mojibake_hits = 0;
foreach ( $php_files as $pf ) {
	$raw = (string) file_get_contents( $pf );
	if ( preg_match( '/\xC3\xA2\xE2[\x80-\x84]|\xC3[\x82\x83][\x80-\xBF]|\xEF\xBF\xBD/', $raw ) ) {
		$mojibake_hits++;
	}
}
assert_same( 0, $mojibake_hits, 'zero mojibake sequences in plugin PHP files' );

// 13b. Minimal WP admin shims for render_page() and notices.
if ( ! function_exists( 'settings_fields' ) ) { function settings_fields( string $g ): void {} }
if ( ! function_exists( 'settings_errors' ) ) { function settings_errors( string $s = '' ): void {} }
if ( ! function_exists( 'submit_button' ) ) { function submit_button( string $text = 'Save', string $type = 'primary', string $name = 'submit', bool $wrap = true ): void { echo '<button type="submit">' . htmlspecialchars( $text, ENT_QUOTES ) . '</button>'; } }
if ( ! function_exists( 'wp_nonce_field' ) ) { function wp_nonce_field( string $a = '', string $n = '_wpnonce' ): void {} }
if ( ! function_exists( 'checked' ) ) { function checked( $c, $cur = true, bool $echo = true ): string { $r = ( (string) $c === (string) $cur ) ? 'checked="checked"' : ''; if ( $echo ) { echo $r; } return $r; } }
if ( ! function_exists( 'selected' ) ) { function selected( $s, $cur = true, bool $echo = true ): string { $r = ( (string) $s === (string) $cur ) ? 'selected="selected"' : ''; if ( $echo ) { echo $r; } return $r; } }
if ( ! function_exists( 'esc_textarea' ) ) { function esc_textarea( string $t ): string { return htmlspecialchars( $t, ENT_QUOTES ); } }
if ( ! function_exists( 'wp_html_excerpt' ) ) { function wp_html_excerpt( string $s, int $c, ?string $more = null ): string { return substr( $s, 0, $c ) . ( strlen( $s ) > $c ? (string) $more : '' ); } }
if ( ! function_exists( 'wp_date' ) ) { function wp_date( string $f, ?int $ts = null ): string { return gmdate( $f, $ts ?? time() ); } }
if ( ! function_exists( 'admin_url' ) ) { function admin_url( string $p = '' ): string { return 'https://example.test/wp-admin/' . ltrim( $p, '/' ); } }
if ( ! function_exists( 'esc_html' ) ) { function esc_html( string $t ): string { return htmlspecialchars( $t, ENT_QUOTES ); } }
if ( ! function_exists( 'esc_attr' ) ) { function esc_attr( string $t ): string { return htmlspecialchars( $t, ENT_QUOTES ); } }
if ( ! function_exists( 'esc_url' ) ) { function esc_url( string $u ): string { return htmlspecialchars( $u, ENT_QUOTES ); } }
if ( ! function_exists( 'esc_html__' ) ) { function esc_html__( string $t, string $d = 'default' ): string { return htmlspecialchars( $t, ENT_QUOTES ); } }
if ( ! function_exists( 'esc_html_e' ) ) { function esc_html_e( string $t, string $d = 'default' ): void { echo htmlspecialchars( $t, ENT_QUOTES ); } }
if ( ! function_exists( 'get_permalink' ) ) { function get_permalink( int $id = 0 ): string { return 'https://example.test/?p=' . $id; } }
if ( ! function_exists( 'get_the_title' ) ) { function get_the_title( int $id = 0 ): string { return 'Sample Post #' . $id; } }
if ( ! function_exists( 'wp_strip_all_tags' ) ) { function wp_strip_all_tags( string $text, bool $remove_breaks = false ): string { $text = strip_tags( $text ); return $remove_breaks ? trim( (string) preg_replace( '/[\r\n\t ]+/', ' ', $text ) ) : $text; } }

// 13c. Oldest pending age + >10min warning + render_page checks.
$GLOBALS['wpdb']->payments = array();
$p14_payments              = new AgentToll_Payments();
assert_true( null === $p14_payments->oldest_pending_age_seconds(), 'oldest_pending_age_seconds is null when no pending rows' );

$GLOBALS['wpdb']->payments[] = (object) array(
	'id'            => 901,
	'created_at'    => gmdate( 'Y-m-d H:i:s', time() - 720 ),
	'expires_at'    => gmdate( 'Y-m-d H:i:s', time() + 600 ),
	'adapter'       => 'x402',
	'proof_hash'    => hash( 'sha256', 'p14_pending_old' ),
	'tx_hash'       => '',
	'amount_atomic' => 5000,
	'asset'         => '0x036CbD53842c5426634e7929541eC2318f3dCF7e',
	'network'       => 'eip155:84532',
	'resource'      => 'post:1',
	'receipt_json'  => '',
	'status'        => AgentToll_Payments::STATUS_PENDING,
);
$old_age = $p14_payments->oldest_pending_age_seconds();
assert_true( is_int( $old_age ) && $old_age >= 700, 'oldest_pending_age_seconds reports >=700s for 12-min-old pending row' );

$p14_admin = new AgentToll_Admin( new AgentToll_Logger(), $p14_payments );
ob_start();
$p14_admin->admin_notices();
$notices_html = (string) ob_get_clean();
assert_true( str_contains( $notices_html, 'older than 10 minutes' ), 'admin notice warns when oldest pending row is >10 minutes old' );
assert_true( str_contains( $notices_html, 'WP-Cron' ), 'admin pending warning explains WP-Cron traffic dependency' );

$GLOBALS['_wp_options'][ AgentToll_Settings::OPTION ]['secret_key'] = str_repeat( 'a', 32 );
AgentToll_Settings::flush_cache();

ob_start();
$p14_admin->render_page();
$admin_html = (string) ob_get_clean();
if ( AgentToll_Settings::is_experimental_allowed() ) {
	assert_true( str_contains( $admin_html, 'L402 invoice URL' ), 'L402 invoice field shown when AGENTTOLL_EXPERIMENTAL is true' );
} else {
	assert_true( ! str_contains( $admin_html, 'L402 invoice URL' ), 'L402 invoice field hidden when AGENTTOLL_EXPERIMENTAL is false' );
}
assert_true( str_contains( $admin_html, 'Advanced: legacy token profile' ), 'legacy token profile is inside collapsed details section' );
assert_true( str_contains( $admin_html, '<details' ), 'details element wraps legacy token profile' );
assert_true( str_contains( $admin_html, 'Reconcile pending now' ), 'Reconcile pending now button rendered in admin' );
assert_true( str_contains( $admin_html, 'Oldest pending:' ), 'oldest pending age displayed in admin' );
assert_true( str_contains( $admin_html, '********************' ), 'ASCII mask used for secret signing key' );
assert_true( ! str_contains( $admin_html, 'Choose how /verify validates' ), 'old /verify help text replaced' );

// 13d. wp agenttoll reconcile CLI command.
$GLOBALS['_wp_cli_output'] = array();
$p14_cli                   = new AgentToll_CLI();
$p14_cli->reconcile( array(), array() );
assert_true( str_contains( implode( "\n", $GLOBALS['_wp_cli_output'] ), 'Reconciled pending payments' ), 'wp agenttoll reconcile outputs success summary' );

// ---- 14. Package 15: Log status/mode, safe enforce, crawler categories, UTF-8 truncation ----

// 14a. Log labels and totals match row statuses and modes.
$GLOBALS['wpdb']->rows = array();
$p15_logger            = new AgentToll_Logger();
$p15_logger->log( 'GPTBot/1.0', 1, AgentToll_Logger::STATUS_MONITORED, 'post:1', '0.005', '', 'monitor' );
$p15_logger->log( 'ClaudeBot/1.0', 1, AgentToll_Logger::STATUS_BLOCKED, 'post:1', '0.005', '', 'enforce' );
$p15_logger->log( 'PerplexityBot/1.0', 1, AgentToll_Logger::STATUS_SETTLED, 'post:1', '0.005', '0xabc', 'enforce' );
// Legacy row from older version (no mode recorded).
$GLOBALS['wpdb']->rows[] = (object) array(
	'id'         => 999,
	'created_at' => gmdate( 'Y-m-d H:i:s' ),
	'user_agent' => 'CCBot/2.0',
	'post_id'    => 1,
	'resource'   => 'post:1',
	'amount'     => '0.005',
	'tx_hash'    => '',
	'status'     => AgentToll_Logger::STATUS_MONITORED,
	'mode'       => '',
);

$p15_counts = $p15_logger->counts();
assert_same( 2, $p15_counts['monitored'], 'logger counts 2 monitored rows (including legacy)' );
assert_same( 1, $p15_counts['blocked'], 'logger counts 1 blocked row' );
assert_same( 1, $p15_counts['settled'], 'logger counts 1 settled row' );

ob_start();
$p14_admin->render_page();
$p15_html = (string) ob_get_clean();
assert_true( str_contains( $p15_html, '2 observed (no 402 sent), 1 402 sent, 1 paid (200)' ), 'totals line matches row counts across monitor, blocked, and settled' );
assert_true( str_contains( $p15_html, 'Observed (no 402 sent)' ), 'monitor row labeled Observed (no 402 sent)' );
assert_true( str_contains( $p15_html, 'Observed (older version)' ), 'legacy row with unknown mode labeled Observed (older version)' );
assert_true( str_contains( $p15_html, 'Unknown (older version)' ), 'legacy row mode labeled Unknown (older version)' );
assert_true( str_contains( $p15_html, '402 sent' ), 'enforce blocked row labeled 402 sent' );
assert_true( str_contains( $p15_html, '200 Paid' ), 'settled row labeled 200 Paid' );
assert_true( str_contains( $p15_html, 'Monitor-only' ), 'monitor mode shown on row' );

// 14b. Safe enforce on testnet requires confirmation checkbox and shows persistent warning.
$GLOBALS['_wp_settings_errors'] = array();
$GLOBALS['_wp_options'][ AgentToll_Settings::OPTION ]['x402_environment'] = 'testnet';
$GLOBALS['_wp_options'][ AgentToll_Settings::OPTION ]['mode']             = 'monitor';
AgentToll_Settings::flush_cache();

$san_unconfirmed = $p14_admin->sanitize(
	array(
		'mode'             => 'enforce',
		'x402_environment' => 'testnet',
		'price'            => '0.005',
	)
);
assert_same( 'monitor', $san_unconfirmed['mode'], 'enforce on testnet without confirmation checkbox stays monitor' );

$san_confirmed = $p14_admin->sanitize(
	array(
		'mode'                    => 'enforce',
		'x402_environment'        => 'testnet',
		'confirm_testnet_enforce' => '1',
		'price'                   => '0.005',
	)
);
assert_same( 'enforce', $san_confirmed['mode'], 'enforce on testnet with confirmation checkbox saves enforce' );

$GLOBALS['_wp_options'][ AgentToll_Settings::OPTION ]['mode']             = 'enforce';
$GLOBALS['_wp_options'][ AgentToll_Settings::OPTION ]['x402_environment'] = 'testnet';
$GLOBALS['wpdb']->payments                                                = array();
AgentToll_Settings::flush_cache();
ob_start();
$p14_admin->admin_notices();
$p15_notices = (string) ob_get_clean();
assert_true( str_contains( $p15_notices, 'Real crawlers cannot pay testnet tokens' ), 'persistent warning shown when enforcing on testnet' );

// 14c. Crawler category toggles filter blocklist without affecting Googlebot/Bingbot.
assert_same( 'training', AgentToll_Settings::crawler_category_for( 'GPTBot' ), 'GPTBot categorized as training' );
assert_same( 'search', AgentToll_Settings::crawler_category_for( 'OAI-SearchBot' ), 'OAI-SearchBot categorized as search' );
assert_same( 'fetcher', AgentToll_Settings::crawler_category_for( 'ChatGPT-User' ), 'ChatGPT-User categorized as fetcher' );
assert_same( 'unclassified', AgentToll_Settings::crawler_category_for( 'Bytespider' ), 'Bytespider categorized as unclassified' );

$GLOBALS['_wp_options'][ AgentToll_Settings::OPTION ]['category_training'] = 1;
$GLOBALS['_wp_options'][ AgentToll_Settings::OPTION ]['category_search']   = 0;
AgentToll_Settings::flush_cache();
$p15_interceptor = new AgentToll_Interceptor( new AgentToll_Payment_Verifier( $p14_payments ), $p15_logger );
$cat_ref         = new ReflectionMethod( AgentToll_Interceptor::class, 'is_ai_crawler' );
$cat_ref->setAccessible( true );
$cur_settings = AgentToll_Settings::get();
assert_true( ! $cat_ref->invoke( $p15_interceptor, 'OAI-SearchBot/1.0', $cur_settings ), 'OAI-SearchBot not challenged when search category disabled' );
assert_true( $cat_ref->invoke( $p15_interceptor, 'GPTBot/1.0', $cur_settings ), 'GPTBot still challenged when training category enabled' );
assert_true( ! $cat_ref->invoke( $p15_interceptor, 'Googlebot/2.1', $cur_settings ), 'Googlebot never challenged by categories' );
assert_true( ! $cat_ref->invoke( $p15_interceptor, 'Bingbot/2.0', $cur_settings ), 'Bingbot never challenged by categories' );

// 14d. Multibyte-safe truncation with accents, Yoruba characters, and emoji.
$accent_title = str_repeat( 'Café ', 12 );
$yoruba_title = 'Ọlọ́run ṣeun púpọ̀, ẹ kú ilé àti ìrìnàjò gígùn pẹ̀lú ayọ̀';
$emoji_title  = '🚀🔥✨ WordPress micropayments and x402 verification test title';
foreach ( array( $accent_title, $yoruba_title, $emoji_title ) as $mb_title ) {
	$trunc = $p14_admin->truncate_text( $mb_title, 20 );
	assert_true( str_ends_with( $trunc, "\xe2\x80\xa6" ), 'truncated multibyte title ends with UTF-8 ellipsis' );
	assert_true( ! preg_match( '/\xC3\xA2\xE2[\x80-\x84]|\xEF\xBF\xBD/', $trunc ), 'truncated multibyte title has valid UTF-8 and no mojibake' );
	if ( function_exists( 'mb_check_encoding' ) ) {
		assert_true( mb_check_encoding( $trunc, 'UTF-8' ), 'truncated title is valid UTF-8' );
	}
}

// ---- 15. Package 16: Trusted proxy IP, search-bot fail-open, Cloudflare notice --

// 15a. Untrusted proxy ignores spoofed CF-Connecting-IP / X-Forwarded-For.
$GLOBALS['_wp_options'][ AgentToll_Settings::OPTION ]['trusted_proxy_preset'] = 'none';
AgentToll_Settings::flush_cache();
$_SERVER['REMOTE_ADDR']           = '198.51.100.5';
$_SERVER['HTTP_CF_CONNECTING_IP'] = '203.0.113.99';
$_SERVER['HTTP_X_FORWARDED_FOR']  = '203.0.113.88';
$_SERVER['HTTP_CF_RAY']           = 'abc123-DFW';
$ip_untrusted = AgentToll_Settings::resolve_client_ip();
assert_same( '198.51.100.5', $ip_untrusted['ip'], 'untrusted source ignores spoofed proxy headers' );
assert_true( ! $ip_untrusted['trusted_proxy'] && $ip_untrusted['proxy_untrusted'], 'flags proxy_untrusted when proxy headers come from untrusted REMOTE_ADDR' );

// 15b. Trusted Cloudflare proxy resolves CF-Connecting-IP (IPv4 & IPv6 CIDR).
assert_true( AgentToll_Settings::ip_in_cidr( '104.16.0.1', '104.16.0.0/13' ), 'IPv4 CIDR match works' );
assert_true( AgentToll_Settings::ip_in_cidr( '2400:cb00:2048::1', '2400:cb00::/32' ), 'IPv6 CIDR match works' );
assert_true( ! AgentToll_Settings::ip_in_cidr( '198.51.100.5', '104.16.0.0/13' ), 'non-matching IPv4 rejected by CIDR' );

$GLOBALS['_wp_options'][ AgentToll_Settings::OPTION ]['trusted_proxy_preset'] = 'cloudflare';
$GLOBALS['_wp_transients']['agenttoll_cloudflare_ips']                       = array( '104.16.0.0/13', '2400:cb00::/32' );
AgentToll_Settings::flush_cache();
$_SERVER['REMOTE_ADDR'] = '104.16.0.5';
$ip_trusted             = AgentToll_Settings::resolve_client_ip();
assert_same( '203.0.113.99', $ip_trusted['ip'], 'trusted Cloudflare proxy resolves CF-Connecting-IP' );
assert_true( $ip_trusted['trusted_proxy'] && ! $ip_trusted['proxy_untrusted'], 'trusted proxy clears proxy_untrusted flag' );

// 15c. Fail open for search engines when proxy is untrusted + log unverifiable.
$GLOBALS['_wp_options'][ AgentToll_Settings::OPTION ]['trusted_proxy_preset'] = 'none';
$GLOBALS['_wp_options'][ AgentToll_Settings::OPTION ]['verify_search_bots']   = 1;
AgentToll_Settings::flush_cache();
$_SERVER['REMOTE_ADDR'] = '198.51.100.5';
$GLOBALS['wpdb']->rows  = array();
$p16_logger             = new AgentToll_Logger();
$p16_interceptor        = new AgentToll_Interceptor( new AgentToll_Payment_Verifier( $p14_payments ), $p16_logger );
$should_ref             = new ReflectionMethod( AgentToll_Interceptor::class, 'should_challenge_ua' );
$should_ref->setAccessible( true );
$p16_allowed = $should_ref->invoke( $p16_interceptor, 'Googlebot/2.1', AgentToll_Settings::get() );
assert_true( ! $p16_allowed, 'Googlebot fails open when proxy headers come from untrusted REMOTE_ADDR' );

// Trigger shutdown action logged unverifiable row.
foreach ( $GLOBALS['_wp_actions']['shutdown'] ?? array() as $cb ) {
	$cb();
}
$unv_rows = array_filter( $GLOBALS['wpdb']->rows, static fn( $r ) => AgentToll_Logger::STATUS_UNVERIFIABLE === $r->status );
assert_true( count( $unv_rows ) >= 1, 'unverifiable search-bot request logged as unverifiable' );

// 15d. Cloudflare admin notice & Proxy/CDN diagnostics panel shown when CF headers detected.
ob_start();
$p14_admin->admin_notices();
$cf_notice_html = (string) ob_get_clean();
assert_true( str_contains( $cf_notice_html, 'Cloudflare proxy headers detected.' ), 'Cloudflare admin notice shown when CF headers present' );
assert_true( str_contains( $cf_notice_html, 'cloudflare-cdn.md' ), 'Cloudflare admin notice links to CDN docs' );

ob_start();
$p14_admin->render_page();
$diag_html = (string) ob_get_clean();
assert_true( str_contains( $diag_html, 'Proxy &amp; CDN Diagnostics' ), 'diagnostics panel heading rendered' );
assert_true( str_contains( $diag_html, 'Resolved client IP' ), 'diagnostics panel shows resolved client IP' );
assert_true( str_contains( $diag_html, 'Untrusted proxy headers ignored' ), 'diagnostics panel flags untrusted proxy headers' );

unset( $_SERVER['REMOTE_ADDR'], $_SERVER['HTTP_CF_CONNECTING_IP'], $_SERVER['HTTP_X_FORWARDED_FOR'], $_SERVER['HTTP_CF_RAY'] );

// ---- Summary ----------------------------------------------------------------

echo "Tests passed: {$passed}, failed: {$failed}\n";
exit( $failed > 0 ? 1 : 0 );
}

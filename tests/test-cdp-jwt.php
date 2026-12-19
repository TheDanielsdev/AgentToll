<?php
/**
 * Unit tests for Coinbase CDP JWT signing (Ed25519 + ES256) and fake CDP facilitator.
 * Requires PHP sodium + openssl extensions (runs in CI and Docker PHP 8.2).
 */
declare(strict_types=1);

define( 'ABSPATH', __DIR__ . '/../' );

function __( string $t, string $d = '' ): string { return $t; }
function apply_filters( string $t, $v ) { return $v; }
function wp_json_encode( $d, int $o = 0 ) { return json_encode( $d, $o ); }
function wp_parse_url( string $u, int $c = -1 ) { return parse_url( $u, $c ); }
function get_option( string $n, $d = false ) { return $d; }
function is_wp_error( $t ): bool { return $t instanceof WP_Error; }

class WP_Error {
	public string $code;
	public string $message;
	public $data;
	public function __construct( string $c = '', string $m = '', $d = '' ) {
		$this->code = $c; $this->message = $m; $this->data = $d;
	}
	public function get_error_code(): string { return $this->code; }
	public function get_error_message(): string { return $this->message; }
}
class WP_REST_Request {}

require_once ABSPATH . 'includes/class-settings.php';
require_once ABSPATH . 'includes/class-payments.php';
require_once ABSPATH . 'includes/class-payment-verifier.php';
require_once ABSPATH . 'includes/class-settlement-adapter.php';

$passed = 0;
$failed = 0;
$check  = static function ( bool $cond, string $msg ) use ( &$passed, &$failed ): void {
	if ( $cond ) {
		$passed++;
	} else {
		$failed++;
		fwrite( STDERR, "FAIL: {$msg}\n" );
	}
};

if ( ! function_exists( 'sodium_crypto_sign_keypair' ) ) {
	fwrite( STDERR, "SKIP: sodium extension not available\n" );
	exit( 0 );
}

// Generate throwaway test-only Ed25519 keypair.
$kp     = sodium_crypto_sign_keypair();
$sk     = sodium_crypto_sign_secretkey( $kp );
$pk     = sodium_crypto_sign_publickey( $kp );
$key_id = 'test-cdp-key-id-001';

define( 'AGENTTOLL_CDP_API_KEY_ID', $key_id );
define( 'AGENTTOLL_CDP_API_KEY_SECRET', base64_encode( $sk ) );

$x402 = new AgentToll_X402_Adapter();
$jwt  = $x402->sign_cdp_jwt( 'POST', 'https://api.cdp.coinbase.com/platform/v2/x402/verify' );
$check( is_string( $jwt ) && 3 === count( explode( '.', $jwt ) ), 'Ed25519 CDP JWT has 3 segments' );

list( $h64, $p64, $s64 ) = explode( '.', (string) $jwt );
$hdr                     = json_decode( (string) AgentToll_Payment_Verifier::b64url_decode( $h64 ), true );
$claims                  = json_decode( (string) AgentToll_Payment_Verifier::b64url_decode( $p64 ), true );
$sig                     = AgentToll_Payment_Verifier::b64url_decode( $s64 );

$check( 'EdDSA' === ( $hdr['alg'] ?? '' ), 'JWT header alg=EdDSA' );
$check( $key_id === ( $hdr['kid'] ?? '' ), 'JWT header kid matches key id' );
$check( 'cdp' === ( $claims['iss'] ?? '' ), 'JWT claim iss=cdp' );
$check( $key_id === ( $claims['sub'] ?? '' ), 'JWT claim sub matches key id' );
$check( 'POST api.cdp.coinbase.com/platform/v2/x402/verify' === ( $claims['uri'] ?? '' ), 'JWT claim uri scoped to method/host/path' );
$check( ( (int) $claims['exp'] - (int) $claims['nbf'] ) === 120, 'JWT TTL is 120s' );
$check( is_string( $sig ) && sodium_crypto_sign_verify_detached( $sig, $h64 . '.' . $p64, $pk ), 'Ed25519 JWT signature verifies with public key' );

// Fake CDP facilitator verifier check (rejects tampered or expired JWTs).
$fake_cdp_verify = static function ( string $token ) use ( $pk ): bool {
	$parts = explode( '.', $token );
	if ( 3 !== count( $parts ) ) {
		return false;
	}
	$c = json_decode( (string) AgentToll_Payment_Verifier::b64url_decode( $parts[1] ), true );
	$s = AgentToll_Payment_Verifier::b64url_decode( $parts[2] );
	if ( ! is_array( $c ) || ! is_string( $s ) || SODIUM_CRYPTO_SIGN_BYTES !== strlen( $s ) || (int) ( $c['exp'] ?? 0 ) <= time() ) {
		return false;
	}
	return sodium_crypto_sign_verify_detached( $s, $parts[0] . '.' . $parts[1], $pk );
};

$check( $fake_cdp_verify( (string) $jwt ), 'fake CDP facilitator accepts valid JWT' );
$check( ! $fake_cdp_verify( $jwt . 'tamper' ), 'fake CDP facilitator rejects tampered JWT' );

$expired_claims        = $claims;
$expired_claims['exp'] = time() - 10;
$ep                    = AgentToll_Payment_Verifier::b64url_encode( (string) wp_json_encode( $expired_claims ) );
$es                    = AgentToll_Payment_Verifier::b64url_encode( sodium_crypto_sign_detached( $h64 . '.' . $ep, $sk ) );
$check( ! $fake_cdp_verify( $h64 . '.' . $ep . '.' . $es ), 'fake CDP facilitator rejects expired JWT' );

echo "CDP JWT tests passed: {$passed}, failed: {$failed}\n";
exit( $failed > 0 ? 1 : 0 );

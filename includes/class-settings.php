<?php
/**
 * Settings access + pricing helpers (shared by interceptor, verifier, admin).
 *
 * @package AgentToll
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Settings.
 */
final class AgentToll_Settings {

	public const OPTION = 'agenttoll_settings';

	/**
	 * $cache.
	 *
	 * @var array<string,mixed>|null
	 */
	private static ?array $cache = null;

	/**
	 * Defaults.
	 *
	 * @return array<string,mixed>
	 */
	public static function defaults(): array {
		return array(
			'enabled'                    => 1,
			'mode'                       => 'monitor',
			'price'                      => '0.005',
			'currency'                   => 'USD',
			'blocked_uas'                => array(
				'GPTBot',
				'ChatGPT-User',
				'OAI-SearchBot',
				'ClaudeBot',
				'Claude-SearchBot',
				'Claude-User',
				'Claude-Web',
				'anthropic-ai',
				'CCBot',
				'PerplexityBot',
				'Perplexity-User',
				'Google-Extended',
				'Bytespider',
				'Amazonbot',
				'Applebot-Extended',
				'cohere-ai',
				'Diffbot',
			),
			'category_training'          => 1,
			'category_search'            => 1,
			'category_fetcher'           => 1,
			'category_unclassified'      => 1,
			'whitelist_uas'              => array(
				'archive.org_bot',
			),
			'secret_key'                 => '',
			'token_ttl'                  => 300,
			'price_floor'                => '0.01',
			'adapter'                    => 'x402',
			'rate_limit_rpm'             => 60,
			'x402_environment'           => 'testnet',
			'x402_network'               => 'eip155:84532',
			'x402_asset'                 => '0x036CbD53842c5426634e7929541eC2318f3dCF7e',
			'x402_asset_name'            => 'USDC',
			'x402_asset_version'         => '2',
			'x402_pay_to'                => '',
			'x402_facilitator_preset'    => 'x402_org',
			'x402_auth_mode'             => 'none',
			'x402_facilitator_url'       => 'https://x402.org/facilitator',
			'l402_provider'              => 'lnbits',
			'l402_invoice_url'           => '',
			'challenge_empty_ua'         => 0,
			'verify_search_bots'         => 0,
			'protect_feeds_search'       => 1,
			'single_use_tokens'          => 0,
			'delete_ledger_on_uninstall' => 0,
			'trusted_proxy_preset'       => 'none',
			'trusted_proxy_cidrs'        => array(),
		);
	}

	/**
	 * Is mock allowed.
	 */
	public static function is_mock_allowed(): bool {
		return defined( 'AGENTTOLL_ALLOW_MOCK' ) && AGENTTOLL_ALLOW_MOCK
			&& defined( 'WP_DEBUG' ) && WP_DEBUG;
	}

	/**
	 * Is experimental allowed.
	 */
	public static function is_experimental_allowed(): bool {
		return defined( 'AGENTTOLL_EXPERIMENTAL' ) && AGENTTOLL_EXPERIMENTAL;
	}

	/**
	 * Is mainnet allowed.
	 */
	public static function is_mainnet_allowed(): bool {
		return defined( 'AGENTTOLL_ENABLE_MAINNET' ) && AGENTTOLL_ENABLE_MAINNET;
	}

	/**
	 * Fetch and cache Cloudflare's published IPv4 and IPv6 ranges.
	 *
	 * @param bool $force_refresh Bypass transient cache.
	 * @return string[]
	 */
	public static function cloudflare_ip_ranges( bool $force_refresh = false ): array {
		$cache_key = 'agenttoll_cloudflare_ips';
		if ( ! $force_refresh ) {
			$cached = get_transient( $cache_key );
			if ( is_array( $cached ) ) {
				/**
				 * Filter Cloudflare IP ranges used for trusted proxy matching.
				 *
				 * @param string[] $cached Cached CIDR list.
				 */
				return (array) apply_filters( 'agenttoll_cloudflare_ip_ranges', $cached );
			}
		}

		$ranges = array();
		// phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- Fetches Cloudflare's published proxy CIDR list (not scripts/assets) when Cloudflare trusted-proxy preset is enabled.
		$urls   = array( 'https://www.cloudflare.com/ips-v4', 'https://www.cloudflare.com/ips-v6' );
		foreach ( $urls as $url ) {
			$res = wp_safe_remote_get(
				$url,
				array(
					'timeout'     => 5,
					'redirection' => 0,
				)
			);
			if ( ! is_wp_error( $res ) && 200 === (int) wp_remote_retrieve_response_code( $res ) ) {
				$lines = preg_split( '/\r?\n/', trim( (string) wp_remote_retrieve_body( $res ) ) );
				if ( is_array( $lines ) ) {
					foreach ( $lines as $line ) {
						$cidr = trim( $line );
						if ( '' !== $cidr ) {
							$ranges[] = $cidr;
						}
					}
				}
			}
		}

		if ( ! empty( $ranges ) ) {
			set_transient( $cache_key, $ranges, 43200 );
		}

		/**
		 * Filter Cloudflare IP ranges used for trusted proxy matching.
		 *
		 * @param string[] $ranges CIDR list.
		 */
		return (array) apply_filters( 'agenttoll_cloudflare_ip_ranges', $ranges );
	}

	/**
	 * Configured trusted proxy CIDR ranges.
	 *
	 * @return string[]
	 */
	public static function trusted_proxy_ranges(): array {
		$s      = self::get();
		$preset = (string) ( $s['trusted_proxy_preset'] ?? 'none' );
		$ranges = array();
		if ( 'cloudflare' === $preset ) {
			$ranges = self::cloudflare_ip_ranges();
		} elseif ( 'custom' === $preset ) {
			$ranges = array_values( array_filter( array_map( 'strval', (array) ( $s['trusted_proxy_cidrs'] ?? array() ) ) ) );
		}

		/**
		 * Filter trusted proxy CIDR ranges.
		 *
		 * @param string[]            $ranges CIDR list.
		 * @param array<string,mixed> $s      Plugin settings.
		 */
		return (array) apply_filters( 'agenttoll_trusted_proxy_ranges', $ranges, $s );
	}

	/**
	 * Check whether an IPv4 or IPv6 address falls inside a CIDR range.
	 *
	 * @param string $ip   Client or proxy IP.
	 * @param string $cidr CIDR range (e.g. 104.16.0.0/13 or 2400:cb00::/32).
	 */
	public static function ip_in_cidr( string $ip, string $cidr ): bool {
		if ( ! str_contains( $cidr, '/' ) ) {
			return false !== filter_var( $cidr, FILTER_VALIDATE_IP ) && $ip === $cidr;
		}
		list( $subnet, $bits_str ) = explode( '/', $cidr, 2 );
		$subnet                    = trim( $subnet );
		if ( false === filter_var( $ip, FILTER_VALIDATE_IP ) || false === filter_var( $subnet, FILTER_VALIDATE_IP ) ) {
			return false;
		}
		$ip_bin  = inet_pton( $ip );
		$sub_bin = inet_pton( $subnet );
		if ( false === $ip_bin || false === $sub_bin || strlen( $ip_bin ) !== strlen( $sub_bin ) ) {
			return false;
		}
		$max_bits = strlen( $ip_bin ) * 8;
		if ( ! ctype_digit( trim( $bits_str ) ) ) {
			return false;
		}
		$bits = (int) trim( $bits_str );
		if ( $bits < 0 || $bits > $max_bits ) {
			return false;
		}
		$bytes = intdiv( $bits, 8 );
		$rem   = $bits % 8;
		if ( $bytes > 0 && substr( $ip_bin, 0, $bytes ) !== substr( $sub_bin, 0, $bytes ) ) {
			return false;
		}
		if ( $rem > 0 ) {
			$mask = ( 0xFF << ( 8 - $rem ) ) & 0xFF;
			if ( ( ord( $ip_bin[ $bytes ] ) & $mask ) !== ( ord( $sub_bin[ $bytes ] ) & $mask ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Resolve the real client IP, honouring proxy headers only when REMOTE_ADDR is a trusted proxy.
	 *
	 * @return array{ip:string,trusted_proxy:bool,proxy_untrusted:bool}
	 */
	public static function resolve_client_ip(): array {
		$remote_raw = isset( $_SERVER['REMOTE_ADDR'] ) ? trim( sanitize_text_field( wp_unslash( (string) $_SERVER['REMOTE_ADDR'] ) ) ) : '';
		$remote     = ( '' !== $remote_raw && false !== filter_var( $remote_raw, FILTER_VALIDATE_IP ) ) ? $remote_raw : '';

		$cf_ip   = isset( $_SERVER['HTTP_CF_CONNECTING_IP'] ) ? trim( sanitize_text_field( wp_unslash( (string) $_SERVER['HTTP_CF_CONNECTING_IP'] ) ) ) : '';
		$xff     = isset( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ? trim( sanitize_text_field( wp_unslash( (string) $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) ) : '';
		$cf_ray  = isset( $_SERVER['HTTP_CF_RAY'] ) ? trim( sanitize_text_field( wp_unslash( (string) $_SERVER['HTTP_CF_RAY'] ) ) ) : '';
		$has_hdr = ( '' !== $cf_ip || '' !== $xff || '' !== $cf_ray );

		$is_trusted = false;
		if ( '' !== $remote ) {
			foreach ( self::trusted_proxy_ranges() as $cidr ) {
				if ( self::ip_in_cidr( $remote, (string) $cidr ) ) {
					$is_trusted = true;
					break;
				}
			}
		}

		if ( $is_trusted ) {
			if ( '' !== $cf_ip && false !== filter_var( $cf_ip, FILTER_VALIDATE_IP ) ) {
				return array(
					'ip'              => $cf_ip,
					'trusted_proxy'   => true,
					'proxy_untrusted' => false,
				);
			}
			if ( '' !== $xff ) {
				$first = trim( explode( ',', $xff )[0] );
				if ( '' !== $first && false !== filter_var( $first, FILTER_VALIDATE_IP ) ) {
					return array(
						'ip'              => $first,
						'trusted_proxy'   => true,
						'proxy_untrusted' => false,
					);
				}
			}
		}

		return array(
			'ip'              => $remote,
			'trusted_proxy'   => $is_trusted,
			'proxy_untrusted' => $has_hdr && ! $is_trusted,
		);
	}

	/**
	 * Crawler categories mapped from official vendor documentation.
	 *
	 * @return array<string,array{label:string,help:string,tokens:string[]}>
	 */
	public static function crawler_categories(): array {
		return array(
			'training'     => array(
				'label'  => 'Training crawlers',
				'help'   => 'Automated crawlers and opt-out tokens used for AI model training.',
				'tokens' => array( 'GPTBot', 'ClaudeBot', 'anthropic-ai', 'CCBot', 'Google-Extended', 'Applebot-Extended', 'Amazonbot', 'cohere-ai' ),
			),
			'search'       => array(
				'label'  => 'Search / index crawlers',
				'help'   => 'Challenging search crawlers can reduce visibility in AI search.',
				'tokens' => array( 'OAI-SearchBot', 'Claude-SearchBot', 'PerplexityBot' ),
			),
			'fetcher'      => array(
				'label'  => 'User-triggered fetchers',
				'help'   => 'On-demand fetchers triggered when a user asks an AI assistant to read a URL.',
				'tokens' => array( 'ChatGPT-User', 'Claude-User', 'Perplexity-User' ),
			),
			'unclassified' => array(
				'label'  => 'Unclassified / legacy',
				'help'   => 'Bots without verified official category docs, legacy identifiers, or custom entries.',
				'tokens' => array( 'Bytespider', 'Claude-Web', 'Diffbot' ),
			),
		);
	}

	/**
	 * Return category key for a blocklist token.
	 *
	 * @param string $token User-Agent substring token.
	 */
	public static function crawler_category_for( string $token ): string {
		$needle = strtolower( trim( $token ) );
		foreach ( self::crawler_categories() as $cat => $info ) {
			if ( 'unclassified' === $cat ) {
				continue;
			}
			foreach ( $info['tokens'] as $known ) {
				if ( strtolower( $known ) === $needle ) {
					return $cat;
				}
			}
		}
		return 'unclassified';
	}

	/**
	 * Official per-network USDC defaults sourced from @x402/evm.
	 *
	 * @return array<string,array{env:string,label:string,asset:string,name:string,version:string}>
	 */
	public static function x402_networks(): array {
		return array(
			'eip155:84532' => array(
				'env'     => 'testnet',
				'label'   => 'Base Sepolia (eip155:84532)',
				'asset'   => '0x036CbD53842c5426634e7929541eC2318f3dCF7e',
				'name'    => 'USDC',
				'version' => '2',
			),
			'eip155:8453'  => array(
				'env'     => 'mainnet',
				'label'   => 'Base Mainnet (eip155:8453)',
				'asset'   => '0x833589fCD6eDb6E08f4c7C32D4f71b54bdA02913',
				'name'    => 'USD Coin',
				'version' => '2',
			),
		);
	}

	/**
	 * X402 asset for.
	 *
	 * @param string $network Network.
	 * @return array{asset:string,name:string,version:string}
	 */
	public static function x402_asset_for( string $network ): array {
		$nets = self::x402_networks();
		if ( isset( $nets[ $network ] ) ) {
			return array(
				'asset'   => $nets[ $network ]['asset'],
				'name'    => $nets[ $network ]['name'],
				'version' => $nets[ $network ]['version'],
			);
		}
		$s = self::get();
		return array(
			'asset'   => (string) ( $s['x402_asset'] ?? '' ),
			'name'    => (string) ( $s['x402_asset_name'] ?? 'USDC' ),
			'version' => (string) ( $s['x402_asset_version'] ?? '2' ),
		);
	}

	/**
	 * Is enforcing.
	 */
	public static function is_enforcing(): bool {
		$s = self::get();
		if ( empty( $s['enabled'] ) || 'enforce' !== ( $s['mode'] ?? 'monitor' ) ) {
			return false;
		}
		$adapter = (string) ( $s['adapter'] ?? 'x402' );
		if ( 'mock' === $adapter && ! self::is_mock_allowed() ) {
			return false;
		}
		if ( 'x402' === $adapter && ! self::is_valid_evm_address( (string) ( $s['x402_pay_to'] ?? '' ) ) ) {
			return false;
		}
		if ( 'mainnet' === ( $s['x402_environment'] ?? 'testnet' ) && ! self::is_mainnet_allowed() ) {
			return false;
		}
		return true;
	}

	/**
	 * Secret key.
	 */
	public static function secret_key(): string {
		if ( defined( 'AGENTTOLL_SECRET_KEY' ) && is_string( AGENTTOLL_SECRET_KEY ) && strlen( AGENTTOLL_SECRET_KEY ) >= 32 ) {
			return AGENTTOLL_SECRET_KEY;
		}
		$key = self::get()['secret_key'] ?? '';
		return ( is_string( $key ) && strlen( $key ) >= 32 ) ? $key : '';
	}

	/**
	 * Migrate legacy options safely on upgrade: purge DB secrets and force monitor-only
	 * if mode is unset, adapter is mock in production, or x402 payTo is missing/invalid.
	 */
	public static function migrate_on_upgrade(): void {
		$opts = get_option( self::OPTION, array() );
		if ( ! is_array( $opts ) ) {
			return;
		}

		$changed = false;
		if ( array_key_exists( 'l402_api_key', $opts ) ) {
			unset( $opts['l402_api_key'] );
			$changed = true;
		}

		$adapter = (string) ( $opts['adapter'] ?? 'x402' );
		$mode    = (string) ( $opts['mode'] ?? '' );

		if ( 'mock' === $adapter && ! self::is_mock_allowed() ) {
			$opts['adapter'] = 'x402';
			$opts['mode']    = 'monitor';
			$changed         = true;
		} elseif ( '' === $mode ) {
			$opts['mode'] = 'monitor';
			$changed      = true;
		} elseif ( 'enforce' === $mode && 'x402' === $adapter && ! self::is_valid_evm_address( (string) ( $opts['x402_pay_to'] ?? '' ) ) ) {
			$opts['mode'] = 'monitor';
			$changed      = true;
		}

		if ( $changed ) {
			update_option( self::OPTION, $opts );
			self::flush_cache();
		}
	}

	/**
	 * Remove any legacy secrets (e.g. l402_api_key) from the options table.
	 */
	public static function purge_db_secrets(): void {
		self::migrate_on_upgrade();
	}

	/**
	 * L402 api key.
	 */
	public static function l402_api_key(): string {
		if ( defined( 'AGENTTOLL_L402_API_KEY' ) && is_string( AGENTTOLL_L402_API_KEY ) && '' !== AGENTTOLL_L402_API_KEY ) {
			return trim( AGENTTOLL_L402_API_KEY );
		}
		return '';
	}

	/**
	 * PayAI API key ID.
	 */
	public static function payai_api_key_id(): string {
		return ( defined( 'AGENTTOLL_PAYAI_API_KEY_ID' ) && is_string( AGENTTOLL_PAYAI_API_KEY_ID ) )
			? trim( AGENTTOLL_PAYAI_API_KEY_ID )
			: '';
	}

	/**
	 * PayAI API key secret.
	 */
	public static function payai_api_key_secret(): string {
		return ( defined( 'AGENTTOLL_PAYAI_API_KEY_SECRET' ) && is_string( AGENTTOLL_PAYAI_API_KEY_SECRET ) )
			? trim( AGENTTOLL_PAYAI_API_KEY_SECRET )
			: '';
	}

	/**
	 * Circle api key.
	 */
	public static function circle_api_key(): string {
		return ( defined( 'AGENTTOLL_CIRCLE_API_KEY' ) && is_string( AGENTTOLL_CIRCLE_API_KEY ) )
			? trim( AGENTTOLL_CIRCLE_API_KEY )
			: '';
	}

	/**
	 * Cdp api key id.
	 */
	public static function cdp_api_key_id(): string {
		return ( defined( 'AGENTTOLL_CDP_API_KEY_ID' ) && is_string( AGENTTOLL_CDP_API_KEY_ID ) )
			? trim( AGENTTOLL_CDP_API_KEY_ID )
			: '';
	}

	/**
	 * Cdp api key secret.
	 */
	public static function cdp_api_key_secret(): string {
		return ( defined( 'AGENTTOLL_CDP_API_KEY_SECRET' ) && is_string( AGENTTOLL_CDP_API_KEY_SECRET ) )
			? trim( AGENTTOLL_CDP_API_KEY_SECRET )
			: '';
	}

	/**
	 * Built-in facilitator presets (presets fill URL + auth mode only).
	 *
	 * @return array<string,array{label:string,url:string,auth:string,testnet_only:bool}>
	 */
	public static function x402_facilitator_presets(): array {
		return array(
			'x402_org' => array(
				'label'        => 'x402.org (Testnet only)',
				'url'          => 'https://x402.org/facilitator',
				'auth'         => 'none',
				'testnet_only' => true,
			),
			'payai'    => array(
				'label'        => 'PayAI Network (Free tier or API key)',
				'url'          => 'https://facilitator.payai.network',
				'auth'         => 'payai_jwt',
				'testnet_only' => false,
			),
			'circle'   => array(
				'label'        => 'Circle Facilitator Service (API key)',
				'url'          => 'https://api.circle.com/v1/facilitator/x402',
				'auth'         => 'circle_api_key',
				'testnet_only' => false,
			),
			'cdp'      => array(
				'label'        => 'Coinbase CDP (JWT)',
				'url'          => 'https://api.cdp.coinbase.com/platform/v2/x402',
				'auth'         => 'cdp_jwt',
				'testnet_only' => false,
			),
			'custom'   => array(
				'label'        => 'Custom URL',
				'url'          => '',
				'auth'         => 'none',
				'testnet_only' => false,
			),
		);
	}

	/**
	 * Cached for the request: one (autoloaded) option read, zero extra queries.
	 *
	 * @return array<string,mixed>
	 */
	public static function get(): array {
		if ( null === self::$cache ) {
			$saved       = get_option( self::OPTION, array() );
			self::$cache = array_merge( self::defaults(), is_array( $saved ) ? $saved : array() );
		}
		return self::$cache;
	}

	/**
	 * Flush cache.
	 */
	public static function flush_cache(): void {
		self::$cache = null;
	}

	/**
	 * Generate secret.
	 */
	public static function generate_secret(): string {
		return bin2hex( random_bytes( 32 ) );
	}

	/**
	 * Install defaults.
	 */
	public static function install_defaults(): void {
		if ( false === get_option( self::OPTION, false ) ) {
			$defaults               = self::defaults();
			$defaults['secret_key'] = self::generate_secret();
			add_option( self::OPTION, $defaults, '', true );
		}
	}

	/**
	 * Normalise a price to a trimmed decimal string, e.g. "0.005".
	 *
	 * @param mixed $price Price.
	 */
	public static function format_price( $price ): string {
		$micro = self::parse_price_micro( $price );
		if ( null === $micro ) {
			return '0';
		}
		$whole = intdiv( $micro, 1000000 );
		$frac  = str_pad( (string) ( $micro % 1000000 ), 6, '0', STR_PAD_LEFT );
		$frac  = rtrim( $frac, '0' );
		return '' === $frac ? (string) $whole : $whole . '.' . $frac;
	}

	/**
	 * Parse a decimal price string into 6-decimal atomic micro-units.
	 *
	 * @param mixed $price Price.
	 */
	public static function parse_price_micro( $price ): ?int {
		$raw = str_replace( ',', '.', trim( (string) $price ) );
		if ( '' === $raw || ! preg_match( '/^(\d+)(?:\.(\d+))?$/', $raw, $m ) ) {
			return null;
		}
		$frac_raw = $m[2] ?? '';
		if ( strlen( $frac_raw ) > 6 ) {
			return null;
		}
		$whole = (int) $m[1];
		if ( $whole > 100 ) {
			return null;
		}
		$micro = ( $whole * 1000000 ) + (int) str_pad( $frac_raw, 6, '0' );
		return $micro <= 100000000 ? $micro : null;
	}

	/**
	 * Price in millionths of a currency unit (exact string/integer math, no floats).
	 *
	 * @param mixed $price Price.
	 */
	public static function price_micro( $price ): int {
		return self::parse_price_micro( $price ) ?? 0;
	}

	/**
	 * Validate an EVM address: rejects zero address and verifies EIP-55 mixed-case checksum.
	 *
	 * @param string $address Address.
	 */
	public static function is_valid_evm_address( string $address ): bool {
		if ( ! preg_match( '/^0x([a-fA-F0-9]{40})$/', $address, $m ) ) {
			return false;
		}
		$hex = $m[1];
		if ( '0000000000000000000000000000000000000000' === strtolower( $hex ) ) {
			return false;
		}
		// Reject all-lowercase or all-uppercase in strict EIP-55 mode.
		$lower = strtolower( $hex );
		if ( $lower === $hex || strtoupper( $hex ) === $hex ) {
			return false;
		}
		$hash = self::keccak256_hex( $lower );
		for ( $i = 0; $i < 40; $i++ ) {
			$nibble = hexdec( $hash[ $i ] );
			$char   = $hex[ $i ];
			if ( ctype_alpha( $char ) ) {
				$expected_upper = $nibble >= 8;
				$is_upper       = ctype_upper( $char );
				if ( $expected_upper !== $is_upper ) {
					return false;
				}
			}
		}
		return true;
	}

	/**
	 * Is valid https url.
	 *
	 * @param string $url Url.
	 */
	public static function is_valid_https_url( string $url ): bool {
		$parts = wp_parse_url( $url );
		return is_array( $parts )
			&& isset( $parts['scheme'], $parts['host'] )
			&& 'https' === strtolower( (string) $parts['scheme'] );
	}

	/**
	 * Pure-PHP Keccak-256 (for EIP-55 checksum verification without external extensions).
	 *
	 * @param string $input Input.
	 */
	private static function keccak256_hex( string $input ): string {
		$rc    = array(
			0x0000000000000001,
			0x0000000000008082,
			-0x7fffffffffff7f76,
			-0x7fffffff7fff8000,
			0x000000000000808b,
			0x0000000080000001,
			-0x7fffffff7fff7f7f,
			-0x7fffffffffff7ff7,
			0x000000000000008a,
			0x0000000000000088,
			0x0000000080008009,
			0x000000008000000a,
			0x000000008000808b,
			-0x7fffffffffffff75,
			-0x7fffffffffff7f77,
			-0x7fffffffffff7ffd,
			-0x7fffffffffff7ffe,
			-0x7fffffffffffff80,
			0x000000000000800a,
			-0x7fffffff7ffffff6,
			-0x7fffffff7fff7f7f,
			-0x7fffffffffff7f80,
			0x0000000080000001,
			-0x7fffffff7fff7ff8,
		);
		$rot   = array(
			array( 0, 36, 3, 41, 18 ),
			array( 1, 44, 10, 45, 2 ),
			array( 62, 6, 43, 15, 61 ),
			array( 28, 55, 25, 21, 56 ),
			array( 27, 20, 39, 8, 14 ),
		);
		$rol64 = static function ( int $x, int $n ): int {
			if ( 0 === $n ) {
				return $x;
			}
			return ( $x << $n ) | ( ( $x >> ( 64 - $n ) ) & ( ( 1 << $n ) - 1 ) );
		};

		$rate    = 136;
		$bytes   = array_values( unpack( 'C*', $input ) );
		$bytes[] = 0x01;
		$pad_len = ( $rate - 1 ) - ( count( $bytes ) % $rate );
		if ( $pad_len > 0 ) {
			$bytes = array_merge( $bytes, array_fill( 0, $pad_len, 0x00 ) );
		}
		$bytes[] = 0x80;

		$state  = array_fill( 0, 5, array_fill( 0, 5, 0 ) );
		$chunks = array_chunk( $bytes, $rate );
		foreach ( $chunks as $block ) {
			for ( $i = 0; $i < 17; $i++ ) {
				$off  = $i * 8;
				$lane = 0;
				for ( $b = 0; $b < 8; $b++ ) {
					$lane |= ( $block[ $off + $b ] << ( 8 * $b ) );
				}
				$state[ $i % 5 ][ intdiv( $i, 5 ) ] ^= $lane;
			}

			for ( $r = 0; $r < 24; $r++ ) {
				$c = array();
				for ( $x = 0; $x < 5; $x++ ) {
					$c[ $x ] = $state[ $x ][0] ^ $state[ $x ][1] ^ $state[ $x ][2] ^ $state[ $x ][3] ^ $state[ $x ][4];
				}
				for ( $x = 0; $x < 5; $x++ ) {
					$d = $c[ ( $x + 4 ) % 5 ] ^ $rol64( $c[ ( $x + 1 ) % 5 ], 1 );
					for ( $y = 0; $y < 5; $y++ ) {
						$state[ $x ][ $y ] ^= $d;
					}
				}
				$b = array_fill( 0, 5, array_fill( 0, 5, 0 ) );
				for ( $x = 0; $x < 5; $x++ ) {
					for ( $y = 0; $y < 5; $y++ ) {
						$b[ $y ][ ( 2 * $x + 3 * $y ) % 5 ] = $rol64( $state[ $x ][ $y ], $rot[ $x ][ $y ] );
					}
				}
				for ( $x = 0; $x < 5; $x++ ) {
					for ( $y = 0; $y < 5; $y++ ) {
						$state[ $x ][ $y ] = $b[ $x ][ $y ] ^ ( ( ~$b[ ( $x + 1 ) % 5 ][ $y ] ) & $b[ ( $x + 2 ) % 5 ][ $y ] );
					}
				}
				$state[0][0] ^= $rc[ $r ];
			}
		}

		$out = '';
		for ( $i = 0; $i < 4; $i++ ) {
			$lane = $state[ $i % 5 ][ intdiv( $i, 5 ) ];
			for ( $b = 0; $b < 8; $b++ ) {
				$out .= sprintf( '%02x', ( $lane >> ( 8 * $b ) ) & 0xff );
			}
		}
		return $out;
	}

	/**
	 * Protected post types.
	 *
	 * @return string[]
	 */
	public static function protected_post_types(): array {
		return (array) apply_filters( 'agenttoll_protected_post_types', array( 'post' ) );
	}

	/**
	 * Map REST API base slugs (e.g. "posts") to WP post types (e.g. "post").
	 *
	 * @return array<string,string>
	 */
	public static function rest_base_map(): array {
		$map = array();
		foreach ( self::protected_post_types() as $post_type ) {
			$obj = function_exists( 'get_post_type_object' ) ? get_post_type_object( $post_type ) : null;
			if ( $obj && ! empty( $obj->rest_base ) ) {
				$map[ (string) $obj->rest_base ] = $post_type;
			} elseif ( 'post' === $post_type ) {
				$map['posts'] = 'post';
			} elseif ( 'page' === $post_type ) {
				$map['pages'] = 'page';
			} else {
				$map[ $post_type ] = $post_type;
			}
		}
		return $map;
	}

	/**
	 * Currency.
	 */
	public static function currency(): string {
		$cur = strtoupper( trim( (string) ( self::get()['currency'] ?? 'USD' ) ) );
		return '' !== $cur ? $cur : 'USD';
	}

	/**
	 * Per-post price: `_agenttoll_price` meta overrides the global default.
	 *
	 * @param int $post_id Post id.
	 */
	public static function price_for( int $post_id ): string {
		$price = self::get()['price'];

		if ( $post_id > 0 ) {
			$override = get_post_meta( $post_id, '_agenttoll_price', true );
			if ( '' !== $override && is_numeric( $override ) && (float) $override >= 0 ) {
				$price = $override;
			}
		}

		return self::format_price( apply_filters( 'agenttoll_price', $price, $post_id ) );
	}

	/**
	 * Per-post opt-out: set `_agenttoll_exempt` meta to 1 (or use the filter).
	 *
	 * @param int $post_id Post id.
	 */
	public static function is_exempt( int $post_id ): bool {
		$exempt = $post_id > 0 && (bool) get_post_meta( $post_id, '_agenttoll_exempt', true );
		return (bool) apply_filters( 'agenttoll_is_exempt', $exempt, $post_id );
	}
}

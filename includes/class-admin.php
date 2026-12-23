<?php
/**
 * Admin UI: Settings > AgentToll (settings form + recent AI crawler logs).
 *
 * @package AgentToll
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin.
 */
final class AgentToll_Admin {

	private const PAGE_SLUG = 'agenttoll';
	private const GROUP     = 'agenttoll_group';

	/**
	 * Logger instance.
	 *
	 * @var AgentToll_Logger
	 */
	private AgentToll_Logger $logger;
	/**
	 * Payments ledger instance.
	 *
	 * @var AgentToll_Payments
	 */
	private AgentToll_Payments $payments;

	/**
	 * Construct.
	 *
	 * @param AgentToll_Logger        $logger Logger.
	 * @param AgentToll_Payments|null $payments Payments.
	 */
	public function __construct( AgentToll_Logger $logger, ?AgentToll_Payments $payments = null ) {
		$this->logger   = $logger;
		$this->payments = $payments ?? new AgentToll_Payments();
	}

	/**
	 * Register.
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'add_menu' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_notices', array( $this, 'admin_notices' ) );
		add_action( 'admin_post_agenttoll_clear_logs', array( $this, 'handle_clear_logs' ) );
		add_action( 'admin_post_agenttoll_export_logs', array( $this, 'handle_export_logs' ) );
		add_action( 'admin_post_agenttoll_export_payments', array( $this, 'handle_export_payments' ) );
		add_action( 'admin_post_agenttoll_test_facilitator', array( $this, 'handle_test_facilitator' ) );
		add_action( 'admin_post_agenttoll_reconcile_pending', array( $this, 'handle_reconcile_pending' ) );
		add_action( 'add_meta_boxes', array( $this, 'add_meta_boxes' ) );
		add_action( 'save_post', array( $this, 'save_meta_box' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( AGENTTOLL_FILE ), array( $this, 'action_links' ) );
	}

	/**
	 * Add menu.
	 */
	public function add_menu(): void {
		add_options_page(
			__( 'AgentToll', 'agenttoll' ),
			__( 'AgentToll', 'agenttoll' ),
			'manage_options',
			self::PAGE_SLUG,
			array( $this, 'render_page' )
		);
	}

	/**
	 * Action links.
	 *
	 * @param string[] $links Existing links.
	 * @return string[]
	 */
	public function action_links( array $links ): array {
		$url = admin_url( 'options-general.php?page=' . self::PAGE_SLUG );
		array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'agenttoll' ) . '</a>' );
		return $links;
	}

	/**
	 * Register settings.
	 */
	public function register_settings(): void {
		register_setting(
			self::GROUP,
			AgentToll_Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize' ),
				'default'           => AgentToll_Settings::defaults(),
			)
		);

		if ( function_exists( 'wp_add_privacy_policy_content' ) ) {
			wp_add_privacy_policy_content(
				__( 'AgentToll', 'agenttoll' ),
				wp_kses_post(
					'<p>' . __( 'AgentToll logs automated AI crawler User-Agent strings, requested post IDs/resources, and payment settlement transaction hashes in a local database table (capped at 500 rows for logs; uncapped for settled payments). Raw PAYMENT-SIGNATURE payloads, API keys, and JWTs are never stored or logged.', 'agenttoll' ) . '</p>'
					. '<p>' . __( 'When Enforce mode is enabled, payment proofs are transmitted to your selected external facilitator: x402.org (testnet sandbox, https://x402.org; no separate privacy/terms URL published), PayAI Network (Terms: https://payai.network/terms-of-service, Privacy: https://payai.network/privacy-policy), Circle (Terms: https://www.circle.com/legal/terms, Privacy: https://www.circle.com/legal/privacy-policy), Coinbase CDP (Terms: https://www.coinbase.com/legal/cloud/terms-of-service, Privacy: https://www.coinbase.com/legal/privacy), or your configured Custom URL.', 'agenttoll' ) . '</p>'
				)
			);
		}
	}

	/**
	 * Sanitize.
	 *
	 * @param mixed $input Raw submitted value.
	 * @return array<string,mixed>
	 */
	public function sanitize( $input ): array {
		$input    = is_array( $input ) ? $input : array();
		$existing = AgentToll_Settings::get();

		$price_micro = isset( $input['price'] )
			? AgentToll_Settings::parse_price_micro( (string) $input['price'] )
			: AgentToll_Settings::parse_price_micro( (string) $existing['price'] );
		if ( null === $price_micro ) {
			add_settings_error(
				AgentToll_Settings::OPTION,
				'agenttoll_price',
				__( 'Invalid price: use up to 6 decimals between 0 and 100.', 'agenttoll' ),
				'error'
			);
			$price = (string) $existing['price'];
		} else {
			$price = AgentToll_Settings::format_price( (string) ( $input['price'] ?? $existing['price'] ) );
		}

		$ttl = isset( $input['token_ttl'] ) ? (int) $input['token_ttl'] : (int) $existing['token_ttl'];
		$ttl = max( 30, min( 86400, $ttl ) );

		// Secret key: keep existing unless regeneration requested (or none/invalid).
		$secret = isset( $input['secret_key'] ) ? (string) $input['secret_key'] : (string) $existing['secret_key'];
		if ( ! empty( $input['regenerate_key'] ) || ! preg_match( '/^[a-f0-9]{64}$/', $secret ) ) {
			$secret = AgentToll_Settings::generate_secret();
			add_settings_error(
				AgentToll_Settings::OPTION,
				'agenttoll_key',
				__( 'A new signing key was generated. All previously issued tokens are now invalid.', 'agenttoll' ),
				'info'
			);
		}

		$adapters = AgentToll_Settlement_Registry::get_all();
		$adapter  = isset( $input['adapter'] ) ? sanitize_key( (string) $input['adapter'] ) : (string) ( $existing['adapter'] ?? 'x402' );
		if ( ! isset( $adapters[ $adapter ] ) ) {
			$adapter = 'x402';
		}

		$mode = isset( $input['mode'] ) ? sanitize_key( (string) $input['mode'] ) : (string) ( $existing['mode'] ?? 'monitor' );
		if ( ! in_array( $mode, array( 'monitor', 'enforce' ), true ) ) {
			$mode = 'monitor';
		}

		$x402_env = isset( $input['x402_environment'] ) ? sanitize_key( (string) $input['x402_environment'] ) : (string) ( $existing['x402_environment'] ?? 'testnet' );
		if ( ! in_array( $x402_env, array( 'testnet', 'mainnet' ), true ) ) {
			$x402_env = 'testnet';
		}
		if ( 'mainnet' === $x402_env && ! AgentToll_Settings::is_mainnet_allowed() ) {
			$x402_env = 'testnet';
			add_settings_error(
				AgentToll_Settings::OPTION,
				'agenttoll_mainnet_locked',
				__( 'Mainnet is locked in 0.3.2-beta. Define AGENTTOLL_ENABLE_MAINNET as true in wp-config.php to unlock.', 'agenttoll' ),
				'error'
			);
		} elseif ( 'mainnet' === $x402_env && 'mainnet' !== ( $existing['x402_environment'] ?? 'testnet' ) && empty( $input['confirm_mainnet'] ) ) {
			$x402_env = 'testnet';
			add_settings_error(
				AgentToll_Settings::OPTION,
				'agenttoll_mainnet_confirm',
				__( 'Switching to Mainnet requires checking the explicit confirmation box.', 'agenttoll' ),
				'error'
			);
		}

		if ( 'enforce' === $mode && 'testnet' === $x402_env && empty( $input['confirm_testnet_enforce'] ) ) {
			$mode = 'monitor';
			add_settings_error(
				AgentToll_Settings::OPTION,
				'agenttoll_testnet_enforce_confirm',
				__( 'Saving Enforce mode on a testnet requires checking the confirmation box.', 'agenttoll' ),
				'error'
			);
		}

		$floor_micro = isset( $input['price_floor'] )
			? AgentToll_Settings::parse_price_micro( (string) $input['price_floor'] )
			: AgentToll_Settings::parse_price_micro( (string) ( $existing['price_floor'] ?? '0.01' ) );
		$price_floor = null !== $floor_micro
			? AgentToll_Settings::format_price( (string) ( $input['price_floor'] ?? $existing['price_floor'] ?? '0.01' ) )
			: '0.01';

		if ( null !== $price_micro && $price_micro > 0 && $price_micro < AgentToll_Settings::price_micro( $price_floor ) ) {
			add_settings_error(
				AgentToll_Settings::OPTION,
				'agenttoll_price_floor',
				sprintf(
					/* translators: %s: price floor */
					__( 'Price is below the recommended floor (%s). Facilitator / on-chain settlement fees can exceed very small micropayments.', 'agenttoll' ),
					$price_floor
				),
				'warning'
			);
		}

		$pay_to = sanitize_text_field( trim( (string) ( $input['x402_pay_to'] ?? $existing['x402_pay_to'] ?? '' ) ) );
		if ( '' !== $pay_to && ! AgentToll_Settings::is_valid_evm_address( $pay_to ) ) {
			add_settings_error(
				AgentToll_Settings::OPTION,
				'agenttoll_pay_to',
				__( 'Invalid x402 payTo address: must be a non-zero EIP-55 checksummed EVM address.', 'agenttoll' ),
				'error'
			);
			$pay_to = (string) ( $existing['x402_pay_to'] ?? '' );
		}

		$presets    = AgentToll_Settings::x402_facilitator_presets();
		$preset_key = isset( $input['x402_facilitator_preset'] ) ? sanitize_key( (string) $input['x402_facilitator_preset'] ) : (string) ( $existing['x402_facilitator_preset'] ?? 'x402_org' );
		if ( ! isset( $presets[ $preset_key ] ) ) {
			$preset_key = 'custom';
		}

		$auth_mode   = $presets[ $preset_key ]['auth'];
		$facilitator = 'custom' === $preset_key
			? esc_url_raw( trim( (string) ( $input['x402_facilitator_url'] ?? $existing['x402_facilitator_url'] ?? '' ) ) )
			: $presets[ $preset_key ]['url'];

		if ( 'mainnet' === $x402_env && ! empty( $presets[ $preset_key ]['testnet_only'] ) ) {
			$x402_env = 'testnet';
			add_settings_error(
				AgentToll_Settings::OPTION,
				'agenttoll_x402org_testnet',
				__( 'x402.org facilitator is testnet-only and cannot be used on Mainnet. Select PayAI, Circle, Coinbase CDP, or a Custom URL.', 'agenttoll' ),
				'error'
			);
		}

		if ( '' !== $facilitator && ! AgentToll_Settings::is_valid_https_url( $facilitator ) ) {
			add_settings_error(
				AgentToll_Settings::OPTION,
				'agenttoll_facilitator_url',
				__( 'x402 facilitator URL must use HTTPS.', 'agenttoll' ),
				'error'
			);
			$facilitator = (string) ( $existing['x402_facilitator_url'] ?? '' );
		}

		$network    = sanitize_text_field( (string) ( $input['x402_network'] ?? $existing['x402_network'] ?? 'eip155:84532' ) );
		$net_assets = AgentToll_Settings::x402_asset_for( $network );

		$proxy_preset = isset( $input['trusted_proxy_preset'] ) ? sanitize_key( (string) $input['trusted_proxy_preset'] ) : (string) ( $existing['trusted_proxy_preset'] ?? 'none' );
		if ( ! in_array( $proxy_preset, array( 'none', 'cloudflare', 'custom' ), true ) ) {
			$proxy_preset = 'none';
		}

		if ( '' !== $facilitator && function_exists( 'update_option' ) ) {
			$cap = ( new AgentToll_X402_Adapter() )->check_supported( $facilitator, $network, $auth_mode );
			update_option( 'agenttoll_facilitator_status', $cap );
			if ( ! $cap['ok'] ) {
				add_settings_error(
					AgentToll_Settings::OPTION,
					'agenttoll_facilitator_supported',
					sprintf(
						/* translators: %s: capability check message */
						__( 'Facilitator capability check warning: %s', 'agenttoll' ),
						$cap['message']
					),
					'warning'
				);
			}
		}

		$l402_provider = isset( $input['l402_provider'] ) ? sanitize_key( (string) $input['l402_provider'] ) : (string) ( $existing['l402_provider'] ?? 'lnbits' );
		if ( ! in_array( $l402_provider, array( 'lnbits', 'lnd' ), true ) ) {
			$l402_provider = 'lnbits';
		}

		$l402_url = esc_url_raw( trim( (string) ( $input['l402_invoice_url'] ?? $existing['l402_invoice_url'] ?? '' ) ) );
		if ( '' !== $l402_url && ! AgentToll_Settings::is_valid_https_url( $l402_url ) ) {
			add_settings_error(
				AgentToll_Settings::OPTION,
				'agenttoll_l402_url',
				__( 'L402 invoice URL must use HTTPS.', 'agenttoll' ),
				'error'
			);
			$l402_url = (string) ( $existing['l402_invoice_url'] ?? '' );
		}

		$currency = isset( $input['currency'] ) ? strtoupper( preg_replace( '/[^A-Za-z]/', '', (string) $input['currency'] ) ) : (string) $existing['currency'];
		$currency = ( strlen( $currency ) >= 3 && strlen( $currency ) <= 6 ) ? $currency : 'USD';

		$rate_limit = isset( $input['rate_limit_rpm'] ) ? (int) $input['rate_limit_rpm'] : (int) ( $existing['rate_limit_rpm'] ?? 60 );
		$rate_limit = max( 0, min( 10000, $rate_limit ) );

		$network    = sanitize_text_field( (string) ( $input['x402_network'] ?? $existing['x402_network'] ?? 'eip155:84532' ) );
		$net_assets = AgentToll_Settings::x402_asset_for( $network );

		$proxy_preset = isset( $input['trusted_proxy_preset'] ) ? sanitize_key( (string) $input['trusted_proxy_preset'] ) : (string) ( $existing['trusted_proxy_preset'] ?? 'none' );
		if ( ! in_array( $proxy_preset, array( 'none', 'cloudflare', 'custom' ), true ) ) {
			$proxy_preset = 'none';
		}

		return array(
			'enabled'                    => empty( $input['enabled'] ) ? 0 : 1,
			'mode'                       => $mode,
			'price'                      => $price,
			'price_floor'                => $price_floor,
			'currency'                   => $currency,
			'blocked_uas'                => $this->sanitize_list( $input['blocked_uas'] ?? array() ),
			'category_training'          => empty( $input['category_training'] ) ? 0 : 1,
			'category_search'            => empty( $input['category_search'] ) ? 0 : 1,
			'category_fetcher'           => empty( $input['category_fetcher'] ) ? 0 : 1,
			'category_unclassified'      => empty( $input['category_unclassified'] ) ? 0 : 1,
			'whitelist_uas'              => $this->sanitize_list( $input['whitelist_uas'] ?? array() ),
			'secret_key'                 => $secret,
			'token_ttl'                  => $ttl,
			'adapter'                    => $adapter,
			'rate_limit_rpm'             => $rate_limit,
			'x402_environment'           => $x402_env,
			'x402_network'               => $network,
			'x402_asset'                 => $net_assets['asset'],
			'x402_asset_name'            => $net_assets['name'],
			'x402_asset_version'         => $net_assets['version'],
			'x402_pay_to'                => $pay_to,
			'x402_facilitator_preset'    => $preset_key,
			'x402_auth_mode'             => $auth_mode,
			'x402_facilitator_url'       => $facilitator,
			'l402_provider'              => $l402_provider,
			'l402_invoice_url'           => $l402_url,
			'challenge_empty_ua'         => empty( $input['challenge_empty_ua'] ) ? 0 : 1,
			'verify_search_bots'         => empty( $input['verify_search_bots'] ) ? 0 : 1,
			'protect_feeds_search'       => empty( $input['protect_feeds_search'] ) ? 0 : 1,
			'single_use_tokens'          => empty( $input['single_use_tokens'] ) ? 0 : 1,
			'delete_ledger_on_uninstall' => empty( $input['delete_ledger_on_uninstall'] ) ? 0 : 1,
			'trusted_proxy_preset'       => $proxy_preset,
			'trusted_proxy_cidrs'        => $this->sanitize_list( $input['trusted_proxy_cidrs'] ?? array() ),
		);
	}

	/**
	 * Sanitize list.
	 *
	 * @param mixed $value Textarea string or array.
	 * @return string[]
	 */
	private function sanitize_list( $value ): array {
		if ( is_string( $value ) ) {
			$split = preg_split( '/[\r\n,]+/', $value );
			$value = is_array( $split ) ? $split : array();
		}
		$out = array();
		foreach ( (array) $value as $item ) {
			$item = substr( trim( sanitize_text_field( (string) $item ) ), 0, 100 );
			if ( '' !== $item ) {
				$out[ strtolower( $item ) ] = $item;
			}
		}
		return array_slice( array_values( $out ), 0, 100 );
	}

	/**
	 * Admin notices.
	 */
	public function admin_notices(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$s      = AgentToll_Settings::get();
		$active = AgentToll_Settlement_Registry::active();
		if ( 'mainnet' === ( $s['x402_environment'] ?? 'testnet' ) && ! AgentToll_Settings::is_mainnet_allowed() ) {
			echo '<div class="notice notice-error"><p><strong>'
				. esc_html__( 'AgentToll Mainnet is locked.', 'agenttoll' )
				. '</strong> '
				. esc_html__( 'Define AGENTTOLL_ENABLE_MAINNET as true in wp-config.php before enabling mainnet enforcement.', 'agenttoll' )
				. '</p></div>';
		} elseif ( $active && 'mock' === $active->id() ) {
			echo '<div class="notice notice-warning"><p><strong>'
				. esc_html__( 'AgentToll is running with the dev Mock adapter.', 'agenttoll' )
				. '</strong> '
				. esc_html__( 'Tokens are issued without real payment. Disable AGENTTOLL_ALLOW_MOCK before deploying to production.', 'agenttoll' )
				. '</p></div>';
		} elseif ( 'monitor' === ( $s['mode'] ?? 'monitor' ) ) {
			echo '<div class="notice notice-info"><p><strong>'
				. esc_html__( 'AgentToll is in Monitor-only mode.', 'agenttoll' )
				. '</strong> '
				. esc_html__( 'AI crawlers are logged, but no HTTP 402 challenges are sent until you configure a real adapter and switch to Enforce.', 'agenttoll' )
				. '</p></div>';
		} elseif ( 'enforce' === ( $s['mode'] ?? 'monitor' ) && 'testnet' === ( $s['x402_environment'] ?? 'testnet' ) ) {
			echo '<div class="notice notice-warning"><p><strong>'
				. esc_html__( 'AgentToll is enforcing on a testnet network.', 'agenttoll' )
				. '</strong> '
				. esc_html__( 'Real crawlers cannot pay testnet tokens, so enforcing will simply block them. Use this on a staging site.', 'agenttoll' )
				. '</p></div>';
		}

		$payai_credits = get_option( 'agenttoll_payai_credits_status', null );
		if (
			is_array( $payai_credits )
			&& ! empty( $payai_credits['exhausted'] )
			&& ( 'payai' === ( $s['x402_facilitator_preset'] ?? '' ) || str_contains( (string) ( $s['x402_facilitator_url'] ?? '' ), 'payai.network' ) )
			&& '' === AgentToll_Settings::payai_api_key_id()
		) {
			$top_up = ! empty( $payai_credits['top_up_url'] ) ? (string) $payai_credits['top_up_url'] : 'https://merchant.payai.network';
			echo '<div class="notice notice-error"><p><strong>'
				. esc_html__( 'PayAI free credits exhausted.', 'agenttoll' )
				. '</strong> '
				. esc_html__( 'Settlements fail closed until you top up or configure AGENTTOLL_PAYAI_API_KEY_ID and AGENTTOLL_PAYAI_API_KEY_SECRET in wp-config.php.', 'agenttoll' )
				. ' <a href="' . esc_url( $top_up ) . '" target="_blank" rel="noopener noreferrer">'
				. esc_html__( 'Top up PayAI credits', 'agenttoll' )
				. '</a></p></div>';
		}

		$oldest_pending = $this->payments->oldest_pending_age_seconds();
		if ( null !== $oldest_pending && $oldest_pending > 600 ) {
			$mins = (int) floor( $oldest_pending / 60 );
			echo '<div class="notice notice-warning"><p><strong>'
				. esc_html__( 'AgentToll has pending payments older than 10 minutes.', 'agenttoll' )
				. '</strong> '
				. sprintf(
					/* translators: %d: age in minutes */
					esc_html__( 'Oldest pending payment is %d minutes old. WP-Cron depends on site traffic; configure a real server cron job for wp-cron.php or click "Reconcile pending now".', 'agenttoll' ),
					(int) $mins
				)
				. '</p></div>';
		}

		$cf_detected = ! empty( $_SERVER['HTTP_CF_RAY'] ) || ! empty( $_SERVER['HTTP_CF_CONNECTING_IP'] ) || (int) get_option( 'agenttoll_cloudflare_detected', 0 ) > 0;
		if ( $cf_detected ) {
			echo '<div class="notice notice-info"><p><strong>'
				. esc_html__( 'Cloudflare proxy headers detected.', 'agenttoll' )
				. '</strong> '
				. esc_html__( 'Edge rules (AI Crawl Control, WAF, Bot Fight Mode) run before AgentToll; to charge a crawler through AgentToll it must be allowed at the edge, and its pages must bypass the cache.', 'agenttoll' )
				. ' <a href="https://github.com/TheDanielsdev/AgentToll/blob/master/docs/cloudflare-cdn.md" target="_blank" rel="noopener noreferrer">'
				. esc_html__( 'Read Cloudflare & CDN guide', 'agenttoll' )
				. '</a></p></div>';
		}
	}

	/**
	 * Handle reconcile pending.
	 */
	public function handle_reconcile_pending(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'agenttoll' ), 403 );
		}
		check_admin_referer( 'agenttoll_reconcile_pending' );
		$before   = $this->payments->counts();
		$verifier = new AgentToll_Payment_Verifier( $this->payments );
		$verifier->reconcile_pending();
		$after = $this->payments->counts();
		wp_safe_redirect(
			admin_url(
				'options-general.php?page=' . self::PAGE_SLUG
				. '&reconciled=1'
				. '&pending_before=' . (int) $before['pending']
				. '&pending_after=' . (int) $after['pending']
			)
		);
		exit;
	}

	/**
	 * Handle test facilitator.
	 */
	public function handle_test_facilitator(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'agenttoll' ), 403 );
		}
		check_admin_referer( 'agenttoll_test_facilitator' );
		$s    = AgentToll_Settings::get();
		$x402 = new AgentToll_X402_Adapter();
		$cap  = $x402->check_supported(
			(string) ( $s['x402_facilitator_url'] ?? '' ),
			(string) ( $s['x402_network'] ?? 'eip155:84532' ),
			(string) ( $s['x402_auth_mode'] ?? 'none' )
		);
		update_option( 'agenttoll_facilitator_status', $cap );
		if ( ( 'payai' === ( $s['x402_facilitator_preset'] ?? '' ) || str_contains( (string) ( $s['x402_facilitator_url'] ?? '' ), 'payai.network' ) )
			&& '' !== (string) ( $s['x402_pay_to'] ?? '' )
		) {
			update_option(
				'agenttoll_payai_credits_status',
				$x402->check_payai_free_credits( (string) $s['x402_facilitator_url'], (string) $s['x402_pay_to'], true )
			);
		}
		wp_safe_redirect( admin_url( 'options-general.php?page=' . self::PAGE_SLUG . '&tested=1' ) );
		exit;
	}

	/**
	 * Handle clear logs.
	 */
	public function handle_clear_logs(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'agenttoll' ), 403 );
		}
		check_admin_referer( 'agenttoll_clear_logs' );
		$this->logger->clear();
		wp_safe_redirect( admin_url( 'options-general.php?page=' . self::PAGE_SLUG . '&cleared=1' ) );
		exit;
	}

	/**
	 * Handle export logs.
	 */
	public function handle_export_logs(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'agenttoll' ), 403 );
		}
		check_admin_referer( 'agenttoll_export_logs' );

		$rows = $this->logger->recent( AgentToll_Logger::MAX_ROWS );
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=agenttoll-logs-' . gmdate( 'Y-m-d' ) . '.csv' );

		echo $this->build_logs_csv( $rows ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSV download.
		exit;
	}

	/**
	 * Build logs csv.
	 *
	 * @param object[] $rows Log rows.
	 */
	public function build_logs_csv( array $rows ): string {
		$lines = array(
			$this->csv_row( array( 'id', 'created_at_utc', 'mode', 'status', 'post_id', 'resource', 'amount', 'user_agent' ) ),
		);
		foreach ( $rows as $row ) {
			$row_mode = (string) ( $row->mode ?? '' );
			if ( '' === $row_mode ) {
				$row_mode = AgentToll_Logger::STATUS_MONITORED === $row->status ? 'monitor' : 'enforce';
			}
			$lines[] = $this->csv_row(
				array(
					(int) $row->id,
					(string) $row->created_at,
					$row_mode,
					(string) $row->status,
					(int) $row->post_id,
					(string) ( $row->resource ?? '' ),
					(string) ( $row->amount ?? '' ),
					(string) $row->user_agent,
				)
			);
		}
		return implode( '', $lines );
	}

	/**
	 * Multibyte-safe title truncation with a UTF-8 ellipsis.
	 *
	 * @param string $text      Input text.
	 * @param int    $max_chars Maximum characters before ellipsis.
	 */
	public function truncate_text( string $text, int $max_chars = 40 ): string {
		$clean = trim( (string) preg_replace( '/\s+/u', ' ', wp_strip_all_tags( $text ) ) );
		if ( function_exists( 'mb_strlen' ) && function_exists( 'mb_substr' ) ) {
			if ( mb_strlen( $clean, 'UTF-8' ) <= $max_chars ) {
				return $clean;
			}
			return mb_substr( $clean, 0, $max_chars, 'UTF-8' ) . "\xe2\x80\xa6";
		}
		if ( strlen( $clean ) <= $max_chars ) {
			return $clean;
		}
		return substr( $clean, 0, $max_chars ) . "\xe2\x80\xa6";
	}

	/**
	 * Handle export payments.
	 */
	public function handle_export_payments(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'agenttoll' ), 403 );
		}
		check_admin_referer( 'agenttoll_export_payments' );

		$rows = $this->payments->all_for_export();
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=agenttoll-payments-' . gmdate( 'Y-m-d' ) . '.csv' );

		echo $this->build_payments_csv( $rows ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSV download.
		exit;
	}

	/**
	 * Build payments csv.
	 *
	 * @param object[] $rows Payment ledger rows.
	 */
	public function build_payments_csv( array $rows ): string {
		$lines = array(
			$this->csv_row( array( 'id', 'created_at_utc', 'adapter', 'status', 'amount_atomic', 'asset', 'network', 'resource', 'tx_hash', 'proof_hash' ) ),
		);
		foreach ( $rows as $row ) {
			$lines[] = $this->csv_row(
				array(
					(int) $row->id,
					(string) $row->created_at,
					(string) $row->adapter,
					(string) $row->status,
					(string) $row->amount_atomic,
					(string) $row->asset,
					(string) $row->network,
					(string) $row->resource,
					(string) $row->tx_hash,
					(string) $row->proof_hash,
				)
			);
		}
		return implode( '', $lines );
	}

	/**
	 * Format a single RFC 4180 CSV line without filesystem calls.
	 *
	 * @param array<int,int|string> $fields Row values.
	 */
	private function csv_row( array $fields ): string {
		$escaped = array();
		foreach ( $fields as $field ) {
			$str = (string) $field;
			if ( '' !== $str && in_array( $str[0], array( '=', '+', '-', '@', "\t", "\r" ), true ) ) {
				$str = "'" . $str;
			}
			if ( strpbrk( $str, ",\"\n\r" ) !== false ) {
				$str = '"' . str_replace( '"', '""', $str ) . '"';
			}
			$escaped[] = $str;
		}
		return implode( ',', $escaped ) . "\n";
	}

	/**
	 * Add meta boxes.
	 */
	public function add_meta_boxes(): void {
		foreach ( AgentToll_Settings::protected_post_types() as $post_type ) {
			add_meta_box(
				'agenttoll_post_settings',
				__( 'AgentToll Pricing', 'agenttoll' ),
				array( $this, 'render_meta_box' ),
				$post_type,
				'side',
				'default'
			);
		}
	}

	/**
	 * Render meta box.
	 *
	 * @param WP_Post $post Post.
	 */
	public function render_meta_box( WP_Post $post ): void {
		wp_nonce_field( 'agenttoll_meta_box', 'agenttoll_meta_nonce' );
		$price  = (string) get_post_meta( $post->ID, '_agenttoll_price', true );
		$exempt = (bool) get_post_meta( $post->ID, '_agenttoll_exempt', true );
		$s      = AgentToll_Settings::get();
		?>
		<p>
			<label for="agenttoll_meta_price">
				<?php
				printf(
					/* translators: %s: currency code */
					esc_html__( 'Custom price (%s)', 'agenttoll' ),
					esc_html( AgentToll_Settings::currency() )
				);
				?>
			</label><br />
			<input id="agenttoll_meta_price" type="number" step="0.0001" min="0" max="100" class="widefat"
				name="agenttoll_meta_price" value="<?php echo esc_attr( $price ); ?>"
				placeholder="<?php echo esc_attr( AgentToll_Settings::format_price( $s['price'] ) ); ?>" />
		</p>
		<p>
			<label>
				<input type="checkbox" name="agenttoll_meta_exempt" value="1" <?php checked( $exempt ); ?> />
				<?php esc_html_e( 'Exempt this post (free for AI crawlers)', 'agenttoll' ); ?>
			</label>
		</p>
		<?php
	}

	/**
	 * Save meta box.
	 *
	 * @param int $post_id Post id.
	 */
	public function save_meta_box( int $post_id ): void {
		if ( ! isset( $_POST['agenttoll_meta_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['agenttoll_meta_nonce'] ) ), 'agenttoll_meta_box' ) ) {
			return;
		}
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		$raw_price = isset( $_POST['agenttoll_meta_price'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['agenttoll_meta_price'] ) ) ) : '';
		if ( '' === $raw_price ) {
			delete_post_meta( $post_id, '_agenttoll_price' );
		} elseif ( is_numeric( $raw_price ) && (float) $raw_price >= 0 ) {
			update_post_meta( $post_id, '_agenttoll_price', AgentToll_Settings::format_price( $raw_price ) );
		}

		if ( ! empty( $_POST['agenttoll_meta_exempt'] ) ) {
			update_post_meta( $post_id, '_agenttoll_exempt', '1' );
		} else {
			delete_post_meta( $post_id, '_agenttoll_exempt' );
		}
	}

	/**
	 * Render page.
	 */
	public function render_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$s        = AgentToll_Settings::get();
		$opt      = AgentToll_Settings::OPTION;
		$counts   = $this->logger->counts();
		$logs     = $this->logger->recent( 50 );
		$endpoint = rest_url( AgentToll_Payment_Verifier::REST_NAMESPACE . AgentToll_Payment_Verifier::REST_ROUTE );
		$key      = (string) $s['secret_key'];
		$masked   = strlen( $key ) >= 12 ? substr( $key, 0, 6 ) . str_repeat( '*', 20 ) . substr( $key, -4 ) : __( '(not set)', 'agenttoll' );
		$adapters = AgentToll_Settlement_Registry::get_all();
		$active   = AgentToll_Settlement_Registry::active();
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'AgentToll', 'agenttoll' ); ?></h1>

			<?php if ( $active && 'mock' === $active->id() ) : ?>
			<div class="notice notice-warning inline">
				<p>
					<strong><?php esc_html_e( 'Dev Mock settlement adapter is active.', 'agenttoll' ); ?></strong>
					<?php esc_html_e( 'Anyone can obtain a token without paying. Disable AGENTTOLL_ALLOW_MOCK and switch to x402 before relying on it for revenue.', 'agenttoll' ); ?>
				</p>
			</div>
			<?php endif; ?>

			<?php settings_errors( $opt ); ?>
			<?php if ( isset( $_GET['cleared'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Logs cleared.', 'agenttoll' ); ?></p></div>
			<?php endif; ?>
			<?php if ( isset( $_GET['reconciled'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
				<div class="notice notice-success is-dismissible"><p>
					<?php
					printf(
						/* translators: 1: pending before, 2: pending after */
						esc_html__( 'Pending payments reconciled. Pending before: %1$d, after: %2$d.', 'agenttoll' ),
						isset( $_GET['pending_before'] ) ? absint( $_GET['pending_before'] ) : 0, // phpcs:ignore WordPress.Security.NonceVerification.Recommended
						isset( $_GET['pending_after'] ) ? absint( $_GET['pending_after'] ) : 0 // phpcs:ignore WordPress.Security.NonceVerification.Recommended
					);
					?>
				</p></div>
			<?php endif; ?>

			<form method="post" action="options.php">
				<?php settings_fields( self::GROUP ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Enable AgentToll', 'agenttoll' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="<?php echo esc_attr( $opt ); ?>[enabled]" value="1" <?php checked( 1, (int) $s['enabled'] ); ?> />
								<?php esc_html_e( 'Activate AgentToll middleware', 'agenttoll' ); ?>
							</label>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="agenttoll_mode"><?php esc_html_e( 'Operating mode', 'agenttoll' ); ?></label></th>
						<td>
							<select id="agenttoll_mode" name="<?php echo esc_attr( $opt ); ?>[mode]">
								<option value="monitor" <?php selected( 'monitor', (string) ( $s['mode'] ?? 'monitor' ) ); ?>><?php esc_html_e( 'Monitor-only (log AI crawlers, no 402)', 'agenttoll' ); ?></option>
								<option value="enforce" <?php selected( 'enforce', (string) ( $s['mode'] ?? 'monitor' ) ); ?>><?php esc_html_e( 'Enforce HTTP 402 payment', 'agenttoll' ); ?></option>
							</select>
							<p class="description"><?php esc_html_e( 'Fresh installs default to Monitor-only until a real settlement adapter is configured and tested.', 'agenttoll' ); ?></p>
							<p><label>
								<input type="checkbox" name="<?php echo esc_attr( $opt ); ?>[confirm_testnet_enforce]" value="1" <?php checked( 'enforce' === ( $s['mode'] ?? 'monitor' ) && 'testnet' === ( $s['x402_environment'] ?? 'testnet' ) ); ?> />
								<?php esc_html_e( 'Confirm Enforce on testnet (real crawlers cannot pay testnet tokens, so enforcing will block them; use on a staging site)', 'agenttoll' ); ?>
							</label></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="agenttoll_price"><?php esc_html_e( 'Default price per post', 'agenttoll' ); ?></label></th>
						<td>
							<input id="agenttoll_price" type="number" step="0.0001" min="0" max="100" class="small-text"
								name="<?php echo esc_attr( $opt ); ?>[price]" value="<?php echo esc_attr( AgentToll_Settings::format_price( $s['price'] ) ); ?>" />
							<input id="agenttoll_currency" type="text" maxlength="6" class="small-text" style="width:70px"
								name="<?php echo esc_attr( $opt ); ?>[currency]" value="<?php echo esc_attr( AgentToll_Settings::currency() ); ?>" />
							<label style="margin-left:10px"><?php esc_html_e( 'Floor warning:', 'agenttoll' ); ?>
								<input type="number" step="0.001" min="0" max="100" class="small-text"
									name="<?php echo esc_attr( $opt ); ?>[price_floor]" value="<?php echo esc_attr( (string) ( $s['price_floor'] ?? '0.01' ) ); ?>" />
							</label>
							<p class="description"><?php esc_html_e( 'Per-post override: use the AgentToll Pricing meta box in the post editor. Prices below the floor trigger a fee warning.', 'agenttoll' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="agenttoll_adapter"><?php esc_html_e( 'Settlement adapter', 'agenttoll' ); ?></label></th>
						<td>
							<select id="agenttoll_adapter" name="<?php echo esc_attr( $opt ); ?>[adapter]">
								<?php foreach ( $adapters as $id => $item ) : ?>
									<option value="<?php echo esc_attr( $id ); ?>" <?php selected( $active ? $active->id() : '', $id ); ?>>
										<?php echo esc_html( $item->label() ); ?>
									</option>
								<?php endforeach; ?>
							</select>
							<p class="description"><?php esc_html_e( 'Choose the settlement rail for standard x402 v2 requests (PAYMENT-REQUIRED / PAYMENT-SIGNATURE / PAYMENT-RESPONSE). Custom rails can also filter agenttoll_verify_settlement.', 'agenttoll' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="agenttoll_x402_pay_to"><?php esc_html_e( 'x402 settings (USDC/EVM)', 'agenttoll' ); ?></label></th>
						<td>
							<p>
								<select name="<?php echo esc_attr( $opt ); ?>[x402_facilitator_preset]">
									<?php foreach ( AgentToll_Settings::x402_facilitator_presets() as $pkey => $pdata ) : ?>
										<option value="<?php echo esc_attr( $pkey ); ?>" <?php selected( (string) ( $s['x402_facilitator_preset'] ?? 'x402_org' ), $pkey ); ?>>
											<?php echo esc_html( $pdata['label'] ); ?>
										</option>
									<?php endforeach; ?>
								</select>
							</p>
							<input id="agenttoll_x402_pay_to" type="text" class="regular-text code" placeholder="0xRecipientWallet..."
								name="<?php echo esc_attr( $opt ); ?>[x402_pay_to]" value="<?php echo esc_attr( (string) ( $s['x402_pay_to'] ?? '' ) ); ?>" />
							<input type="url" class="regular-text" placeholder="https://facilitator.example/x402"
								name="<?php echo esc_attr( $opt ); ?>[x402_facilitator_url]" value="<?php echo esc_attr( (string) ( $s['x402_facilitator_url'] ?? '' ) ); ?>" />
							<?php
							$fac_status = get_option( 'agenttoll_facilitator_status', null );
							if ( is_array( $fac_status ) ) :
								?>
								<p class="description" style="color:<?php echo ! empty( $fac_status['ok'] ) ? '#1a7f37' : '#b32d2e'; ?>">
									<strong><?php echo ! empty( $fac_status['reachable'] ) ? esc_html__( 'Reachable', 'agenttoll' ) : esc_html__( 'Unreachable', 'agenttoll' ); ?></strong>
									&middot; <?php echo ! empty( $fac_status['supports_network'] ) ? esc_html__( 'Supports network', 'agenttoll' ) : esc_html__( 'Unsupported network', 'agenttoll' ); ?>
									&mdash; <?php echo esc_html( (string) ( $fac_status['message'] ?? '' ) ); ?>
								</p>
							<?php endif; ?>
							<p class="description">
								<?php esc_html_e( 'EIP-55 checksummed recipient wallet address and HTTPS x402 facilitator URL.', 'agenttoll' ); ?>
								<select name="<?php echo esc_attr( $opt ); ?>[x402_environment]">
									<option value="testnet" <?php selected( 'testnet', (string) ( $s['x402_environment'] ?? 'testnet' ) ); ?>><?php esc_html_e( 'Testnet', 'agenttoll' ); ?></option>
									<option value="mainnet" <?php selected( 'mainnet', (string) ( $s['x402_environment'] ?? 'testnet' ) ); ?>><?php esc_html_e( 'Mainnet', 'agenttoll' ); ?></option>
								</select>
								<label style="margin-left:6px">
									<input type="checkbox" name="<?php echo esc_attr( $opt ); ?>[confirm_mainnet]" value="1" />
									<?php esc_html_e( 'Confirm Mainnet switch', 'agenttoll' ); ?>
								</label>
								<input type="text" class="small-text" name="<?php echo esc_attr( $opt ); ?>[x402_network]" value="<?php echo esc_attr( (string) ( $s['x402_network'] ?? 'eip155:84532' ) ); ?>" title="Network" />
								<input type="text" class="regular-text code" name="<?php echo esc_attr( $opt ); ?>[x402_asset]" value="<?php echo esc_attr( (string) ( $s['x402_asset'] ?? '0x036CbD53842c5426634e7929541eC2318f3dCF7e' ) ); ?>" title="Asset" />
							</p>
							<p class="description">
								<?php
								printf(
									'PayAI key: %s · Circle key: %s · CDP key: %s (defined via wp-config.php constants)',
									'' !== AgentToll_Settings::payai_api_key_id() && '' !== AgentToll_Settings::payai_api_key_secret() ? 'configured (masked)' : 'not set (free tier)',
									'' !== AgentToll_Settings::circle_api_key() ? 'configured (masked)' : 'not set',
									'' !== AgentToll_Settings::cdp_api_key_id() && '' !== AgentToll_Settings::cdp_api_key_secret() ? 'configured (masked)' : 'not set'
								);
								?>
							</p>
							<?php
							$fac_url_now = (string) ( $s['x402_facilitator_url'] ?? '' );
							$net_now     = (string) ( $s['x402_network'] ?? 'eip155:84532' );
							$price_num   = (float) ( $s['price'] ?? '0.005' );
							$live_fee    = ( new AgentToll_X402_Adapter() )->fetch_live_fee( $fac_url_now, $net_now, 'exact', 'eip3009' );
							if ( is_array( $live_fee ) ) :
								$fee_usd = (float) $live_fee['usd'];
								$pct     = $price_num > 0 ? round( ( $fee_usd / $price_num ) * 100, 1 ) : 0.0;
								?>
								<p class="description">
									<?php
									printf(
										/* translators: 1: network, 2: transfer method, 3: fee USD, 4: credits, 5: percentage of price, 6: configured price */
										esc_html__( 'Live facilitator fee (%1$s · exact · %2$s): $%3$s (%4$s credits) = %5$s%% of $%6$s price. Rates change daily.', 'agenttoll' ),
										esc_html( $net_now ),
										esc_html( $live_fee['transfer_method'] ),
										esc_html( $live_fee['usd'] ),
										esc_html( $live_fee['credits'] ),
										esc_html( (string) $pct ),
										esc_html( (string) ( $s['price'] ?? '0.005' ) )
									);
									?>
								</p>
							<?php endif; ?>
						</td>
					</tr>
					<?php if ( AgentToll_Settings::is_experimental_allowed() ) : ?>
					<tr>
						<th scope="row"><label for="agenttoll_l402_url"><?php esc_html_e( 'L402 invoice URL (Lightning)', 'agenttoll' ); ?></label></th>
						<td>
							<input id="agenttoll_l402_url" type="url" class="regular-text" placeholder="https://ln.example/invoice"
								name="<?php echo esc_attr( $opt ); ?>[l402_invoice_url]" value="<?php echo esc_attr( (string) ( $s['l402_invoice_url'] ?? '' ) ); ?>" />
							<p class="description"><?php esc_html_e( 'Optional Lightning invoice endpoint advertised in L402 402 challenges.', 'agenttoll' ); ?></p>
						</td>
					</tr>
					<?php endif; ?>
					<tr>
						<th scope="row"><label for="agenttoll_rl"><?php esc_html_e( 'Verify rate limit (req/min/IP)', 'agenttoll' ); ?></label></th>
						<td>
							<input id="agenttoll_rl" type="number" min="0" max="10000" class="small-text"
								name="<?php echo esc_attr( $opt ); ?>[rate_limit_rpm]" value="<?php echo esc_attr( (string) (int) ( $s['rate_limit_rpm'] ?? 60 ) ); ?>" />
							<p class="description"><?php esc_html_e( '0 disables built-in rate limiting on /verify.', 'agenttoll' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Hardening options', 'agenttoll' ); ?></th>
						<td>
							<p><label>
								<input type="checkbox" name="<?php echo esc_attr( $opt ); ?>[protect_feeds_search]" value="1" <?php checked( 1, (int) ( $s['protect_feeds_search'] ?? 1 ) ); ?> />
								<?php esc_html_e( 'Protect RSS feeds and search pages from AI crawlers', 'agenttoll' ); ?>
							</label></p>
							<p><label>
								<input type="checkbox" name="<?php echo esc_attr( $opt ); ?>[challenge_empty_ua]" value="1" <?php checked( 1, (int) ( $s['challenge_empty_ua'] ?? 0 ) ); ?> />
								<?php esc_html_e( 'Challenge requests with an empty User-Agent header', 'agenttoll' ); ?>
							</label></p>
							<p><label>
								<input type="checkbox" name="<?php echo esc_attr( $opt ); ?>[verify_search_bots]" value="1" <?php checked( 1, (int) ( $s['verify_search_bots'] ?? 0 ) ); ?> />
								<?php esc_html_e( 'Verify claimed Googlebot / Bingbot IPs via reverse DNS (challenges spoofed bots)', 'agenttoll' ); ?>
							</label></p>
							<p><label>
								<input type="checkbox" name="<?php echo esc_attr( $opt ); ?>[delete_ledger_on_uninstall]" value="1" <?php checked( 1, (int) ( $s['delete_ledger_on_uninstall'] ?? 0 ) ); ?> />
								<?php esc_html_e( 'Delete payments ledger table on plugin uninstall (retained by default for audit records)', 'agenttoll' ); ?>
							</label></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Crawler categories', 'agenttoll' ); ?></th>
						<td>
							<?php foreach ( AgentToll_Settings::crawler_categories() as $cat_key => $cat_info ) : ?>
								<p><label>
									<input type="checkbox" name="<?php echo esc_attr( $opt ); ?>[category_<?php echo esc_attr( $cat_key ); ?>]" value="1" <?php checked( 1, (int) ( $s[ 'category_' . $cat_key ] ?? 1 ) ); ?> />
									<strong><?php echo esc_html( $cat_info['label'] ); ?></strong>
									(<code><?php echo esc_html( implode( ', ', $cat_info['tokens'] ) ); ?></code>)
								</label><br />
								<span class="description"><?php echo esc_html( $cat_info['help'] ); ?></span></p>
							<?php endforeach; ?>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="agenttoll_blocked"><?php esc_html_e( 'Blocked AI user-agents', 'agenttoll' ); ?></label></th>
						<td>
							<textarea id="agenttoll_blocked" rows="8" cols="40" class="large-text code"
								name="<?php echo esc_attr( $opt ); ?>[blocked_uas]"><?php echo esc_textarea( implode( "\n", (array) $s['blocked_uas'] ) ); ?></textarea>
							<p class="description"><?php esc_html_e( 'One per line. Case-insensitive substring match against the User-Agent header. Googlebot and Bingbot are never blocked unless you add them.', 'agenttoll' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="agenttoll_whitelist"><?php esc_html_e( 'Whitelisted academic / non-profit user-agents', 'agenttoll' ); ?></label></th>
						<td>
							<textarea id="agenttoll_whitelist" rows="4" cols="40" class="large-text code"
								name="<?php echo esc_attr( $opt ); ?>[whitelist_uas]"><?php echo esc_textarea( implode( "\n", (array) $s['whitelist_uas'] ) ); ?></textarea>
							<p class="description"><?php esc_html_e( 'Always allowed free; checked before the blocklist.', 'agenttoll' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="agenttoll_proxy_preset"><?php esc_html_e( 'Trusted proxy / CDN', 'agenttoll' ); ?></label></th>
						<td>
							<select id="agenttoll_proxy_preset" name="<?php echo esc_attr( $opt ); ?>[trusted_proxy_preset]">
								<option value="none" <?php selected( 'none', (string) ( $s['trusted_proxy_preset'] ?? 'none' ) ); ?>><?php esc_html_e( 'None (use REMOTE_ADDR only)', 'agenttoll' ); ?></option>
								<option value="cloudflare" <?php selected( 'cloudflare', (string) ( $s['trusted_proxy_preset'] ?? 'none' ) ); ?>><?php esc_html_e( 'Cloudflare (auto-sync published IP ranges)', 'agenttoll' ); ?></option>
								<option value="custom" <?php selected( 'custom', (string) ( $s['trusted_proxy_preset'] ?? 'none' ) ); ?>><?php esc_html_e( 'Custom trusted proxy CIDRs', 'agenttoll' ); ?></option>
							</select>
							<p class="description"><?php esc_html_e( 'Only trust CF-Connecting-IP / X-Forwarded-For when REMOTE_ADDR belongs to a configured trusted proxy.', 'agenttoll' ); ?></p>
							<textarea rows="3" cols="40" class="large-text code" placeholder="10.0.0.0/8"
								name="<?php echo esc_attr( $opt ); ?>[trusted_proxy_cidrs]"><?php echo esc_textarea( implode( "\n", (array) ( $s['trusted_proxy_cidrs'] ?? array() ) ) ); ?></textarea>
						</td>
					</tr>
				</table>
				<details style="margin:12px 0">
					<summary style="cursor:pointer;font-weight:600"><?php esc_html_e( 'Advanced: legacy token profile (not needed for standard x402 clients)', 'agenttoll' ); ?></summary>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><?php esc_html_e( 'Legacy token options', 'agenttoll' ); ?></th>
							<td>
								<label>
									<input type="checkbox" name="<?php echo esc_attr( $opt ); ?>[single_use_tokens]" value="1" <?php checked( 1, (int) ( $s['single_use_tokens'] ?? 0 ) ); ?> />
									<?php esc_html_e( 'Single-use tokens (prevent replay within TTL via jti tracking)', 'agenttoll' ); ?>
								</label>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="agenttoll_ttl"><?php esc_html_e( 'Token lifetime (seconds)', 'agenttoll' ); ?></label></th>
							<td><input id="agenttoll_ttl" type="number" min="30" max="86400" class="small-text"
								name="<?php echo esc_attr( $opt ); ?>[token_ttl]" value="<?php echo esc_attr( (string) (int) $s['token_ttl'] ); ?>" /></td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Secret signing key', 'agenttoll' ); ?></th>
							<td>
								<code><?php echo esc_html( $masked ); ?></code>
								<p><label>
									<input type="checkbox" name="<?php echo esc_attr( $opt ); ?>[regenerate_key]" value="1" />
									<?php esc_html_e( 'Regenerate on save (invalidates all issued tokens)', 'agenttoll' ); ?>
								</label></p>
								<p class="description"><?php esc_html_e( 'Auto-generated (256-bit). Used for HMAC-SHA256 token signing; never shown in full.', 'agenttoll' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Payment endpoint', 'agenttoll' ); ?></th>
							<td><code><?php echo esc_html( $endpoint ); ?></code></td>
						</tr>
					</table>
				</details>
				<?php submit_button(); ?>
			</form>

			<hr />

			<h2><?php esc_html_e( 'Recent AI Crawler Logs', 'agenttoll' ); ?></h2>
			<p>
				<?php
				$paid_total = (int) $counts['paid'] + (int) $counts['settled'];
				printf(
					/* translators: 1: observed count, 2: 402 sent count, 3: paid count, 4: max retained rows */
					esc_html__( 'Totals (last %4$d retained): %1$d observed (no 402 sent), %2$d 402 sent, %3$d paid (200).', 'agenttoll' ),
					(int) $counts['monitored'],
					(int) $counts['blocked'],
					(int) $paid_total,
					(int) AgentToll_Logger::MAX_ROWS
				);
				?>
			</p>

			<table class="widefat striped" style="max-width:1180px">
				<thead>
					<tr>
						<th style="width:160px"><?php esc_html_e( 'Timestamp', 'agenttoll' ); ?></th>
						<th><?php esc_html_e( 'User-Agent', 'agenttoll' ); ?></th>
						<th style="width:200px"><?php esc_html_e( 'Post', 'agenttoll' ); ?></th>
						<th style="width:130px"><?php esc_html_e( 'Resource', 'agenttoll' ); ?></th>
						<th style="width:80px"><?php esc_html_e( 'Amount', 'agenttoll' ); ?></th>
						<th style="width:100px"><?php esc_html_e( 'Mode', 'agenttoll' ); ?></th>
						<th style="width:170px"><?php esc_html_e( 'Status', 'agenttoll' ); ?></th>
					</tr>
				</thead>
				<tbody>
				<?php if ( empty( $logs ) ) : ?>
					<tr><td colspan="7"><?php esc_html_e( 'No AI crawler requests logged yet.', 'agenttoll' ); ?></td></tr>
				<?php else : ?>
					<?php foreach ( $logs as $row ) : ?>
						<?php
						$is_monitored    = AgentToll_Logger::STATUS_MONITORED === $row->status;
						$is_unverifiable = AgentToll_Logger::STATUS_UNVERIFIABLE === $row->status;
						$is_paid         = AgentToll_Logger::STATUS_PAID === $row->status || AgentToll_Logger::STATUS_SETTLED === $row->status;
						$raw_mode        = (string) ( $row->mode ?? '' );
						if ( 'monitor' === $raw_mode ) {
							$mode_label = __( 'Monitor-only', 'agenttoll' );
						} elseif ( 'enforce' === $raw_mode ) {
							$mode_label = __( 'Enforce', 'agenttoll' );
						} else {
							$mode_label = __( 'Unknown (older version)', 'agenttoll' );
						}
						$status_color = $is_paid ? '#1a7f37' : ( ( $is_monitored || $is_unverifiable || '' === $raw_mode ) ? '#2271b1' : '#b32d2e' );
						if ( $is_paid ) {
							$status_label = __( '200 Paid', 'agenttoll' );
						} elseif ( $is_unverifiable ) {
							$status_label = __( 'Unverifiable (allowed)', 'agenttoll' );
						} elseif ( '' === $raw_mode ) {
							$status_label = __( 'Observed (older version)', 'agenttoll' );
						} elseif ( $is_monitored ) {
							$status_label = __( 'Observed (no 402 sent)', 'agenttoll' );
						} else {
							$status_label = __( '402 sent', 'agenttoll' );
						}
						$post_id = (int) $row->post_id;
						$when    = wp_date( 'Y-m-d H:i:s', (int) strtotime( $row->created_at . ' UTC' ) );
						?>
						<tr>
							<td><?php echo esc_html( $when ); ?></td>
							<td><code><?php echo esc_html( $row->user_agent ); ?></code></td>
							<td>
								<?php if ( $post_id > 0 && get_post( $post_id ) ) : ?>
									<a href="<?php echo esc_url( (string) get_permalink( $post_id ) ); ?>">#<?php echo (int) $post_id; ?> <?php echo esc_html( $this->truncate_text( (string) get_the_title( $post_id ), 40 ) ); ?></a>
								<?php elseif ( $post_id > 0 ) : ?>
									#<?php echo (int) $post_id; ?>
								<?php else : ?>
									<?php esc_html_e( 'REST collection', 'agenttoll' ); ?>
								<?php endif; ?>
							</td>
							<td><code><?php echo esc_html( (string) ( $row->resource ?? '' ) ); ?></code></td>
							<td><?php echo esc_html( (string) ( $row->amount ?? '' ) ); ?></td>
							<td><?php echo esc_html( $mode_label ); ?></td>
							<td>
								<strong style="color:<?php echo esc_attr( $status_color ); ?>">
									<?php echo esc_html( $status_label ); ?>
								</strong>
							</td>
						</tr>
					<?php endforeach; ?>
				<?php endif; ?>
				</tbody>
			</table>

			<?php
			$payment_counts = $this->payments->counts();
			$oldest_pending = $this->payments->oldest_pending_age_seconds();
			?>
			<p>
				<?php
				printf(
					/* translators: 1: settled count, 2: pending count, 3: reserved count, 4: failed count */
					esc_html__( 'Payments ledger: %1$d settled, %2$d pending, %3$d reserved, %4$d failed.', 'agenttoll' ),
					(int) $payment_counts['settled'],
					(int) $payment_counts['pending'],
					(int) $payment_counts['reserved'],
					(int) $payment_counts['failed']
				);
				if ( null !== $oldest_pending ) {
					echo ' ';
					printf(
						/* translators: %d: age in minutes */
						esc_html__( 'Oldest pending: %d min.', 'agenttoll' ),
						(int) floor( $oldest_pending / 60 )
					);
				}
				?>
			</p>

			<div style="display:flex;gap:8px;margin-top:12px">
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="agenttoll_export_logs" />
					<?php wp_nonce_field( 'agenttoll_export_logs' ); ?>
					<?php submit_button( __( 'Export CSV', 'agenttoll' ), 'secondary', 'submit', false ); ?>
				</form>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="agenttoll_clear_logs" />
					<?php wp_nonce_field( 'agenttoll_clear_logs' ); ?>
					<?php submit_button( __( 'Clear logs', 'agenttoll' ), 'secondary', 'submit', false ); ?>
				</form>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="agenttoll_export_payments" />
					<?php wp_nonce_field( 'agenttoll_export_payments' ); ?>
					<?php submit_button( __( 'Export Payments CSV', 'agenttoll' ), 'secondary', 'submit', false ); ?>
				</form>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="agenttoll_test_facilitator" />
					<?php wp_nonce_field( 'agenttoll_test_facilitator' ); ?>
					<?php submit_button( __( 'Test facilitator', 'agenttoll' ), 'secondary', 'submit', false ); ?>
				</form>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="agenttoll_reconcile_pending" />
					<?php wp_nonce_field( 'agenttoll_reconcile_pending' ); ?>
					<?php submit_button( __( 'Reconcile pending now', 'agenttoll' ), 'secondary', 'submit', false ); ?>
				</form>
			</div>

			<h3><?php esc_html_e( 'Proxy & CDN Diagnostics', 'agenttoll' ); ?></h3>
			<?php
			$diag_ip     = AgentToll_Settings::resolve_client_ip();
			$diag_ranges = AgentToll_Settings::trusted_proxy_ranges();
			$diag_remote = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( (string) $_SERVER['REMOTE_ADDR'] ) ) : '';
			$diag_cf_ip  = isset( $_SERVER['HTTP_CF_CONNECTING_IP'] ) ? sanitize_text_field( wp_unslash( (string) $_SERVER['HTTP_CF_CONNECTING_IP'] ) ) : '';
			$diag_xff    = isset( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ? sanitize_text_field( wp_unslash( (string) $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) : '';
			$diag_cf_ray = isset( $_SERVER['HTTP_CF_RAY'] ) ? sanitize_text_field( wp_unslash( (string) $_SERVER['HTTP_CF_RAY'] ) ) : '';
			$diag_trust  = $diag_ip['trusted_proxy']
				? __( 'Trusted proxy matched', 'agenttoll' )
				: ( $diag_ip['proxy_untrusted'] ? __( 'Untrusted proxy headers ignored (fail-open for search bots)', 'agenttoll' ) : __( 'Direct connection (REMOTE_ADDR)', 'agenttoll' ) );
			?>
			<table class="widefat striped" style="max-width:760px;margin-top:8px">
				<tbody>
					<tr><th style="width:220px"><?php esc_html_e( 'Resolved client IP', 'agenttoll' ); ?></th><td><code><?php echo esc_html( '' !== $diag_ip['ip'] ? $diag_ip['ip'] : '(none)' ); ?></code></td></tr>
					<tr><th><?php esc_html_e( 'Proxy trust status', 'agenttoll' ); ?></th><td><?php echo esc_html( $diag_trust ); ?></td></tr>
					<tr><th><?php esc_html_e( 'Trusted proxy ranges loaded', 'agenttoll' ); ?></th><td><?php echo (int) count( $diag_ranges ); ?></td></tr>
					<tr><th><?php esc_html_e( 'REMOTE_ADDR', 'agenttoll' ); ?></th><td><code><?php echo esc_html( '' !== $diag_remote ? $diag_remote : '(unset)' ); ?></code></td></tr>
					<tr><th><?php esc_html_e( 'CF-Connecting-IP', 'agenttoll' ); ?></th><td><code><?php echo esc_html( '' !== $diag_cf_ip ? $diag_cf_ip : '(unset)' ); ?></code></td></tr>
					<tr><th><?php esc_html_e( 'X-Forwarded-For', 'agenttoll' ); ?></th><td><code><?php echo esc_html( '' !== $diag_xff ? $diag_xff : '(unset)' ); ?></code></td></tr>
					<tr><th><?php esc_html_e( 'CF-RAY', 'agenttoll' ); ?></th><td><code><?php echo esc_html( '' !== $diag_cf_ray ? $diag_cf_ray : '(unset)' ); ?></code></td></tr>
				</tbody>
			</table>
		</div>
		<?php
	}
}

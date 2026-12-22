<?php
/**
 * WP-CLI commands for AgentToll.
 *
 * @package AgentToll
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	return;
}

/**
 * Manage AgentToll settings, keys, and crawler logs.
 */
final class AgentToll_CLI {

	/**
	 * Register WP-CLI commands.
	 */
	public static function register(): void {
		/**
		 * .
		 */
		WP_CLI::add_command( 'agenttoll', self::class );
	}

	/**
	 * Show current AgentToll status, active adapter, and log counts.
	 *
	 * ## EXAMPLES
	 *
	 *     wp agenttoll status
	 *
	 * @param array<int,string>   $args       Positional arguments.
	 * @param array<string,mixed> $assoc_args Associative arguments.
	 */
	public function status( array $args, array $assoc_args ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- Required by WP-CLI command signature.
		$s       = AgentToll_Settings::get();
		$adapter = AgentToll_Settlement_Registry::active();
		$counts  = ( new AgentToll_Logger() )->counts();

		WP_CLI::line( 'Version:        ' . AGENTTOLL_VERSION );
		WP_CLI::line( 'Enabled:        ' . ( ! empty( $s['enabled'] ) ? 'yes' : 'no' ) );
		WP_CLI::line( 'Mode:           ' . (string) ( $s['mode'] ?? 'monitor' ) );
		WP_CLI::line( 'Adapter:        ' . ( $adapter ? $adapter->id() . ' (' . $adapter->protocol() . ')' : 'none' ) );
		WP_CLI::line( 'Default price:  ' . AgentToll_Settings::format_price( $s['price'] ) . ' ' . AgentToll_Settings::currency() );
		WP_CLI::line( 'Token TTL:      ' . (int) $s['token_ttl'] . 's' );
		WP_CLI::line( 'Rate limit:     ' . (int) ( $s['rate_limit_rpm'] ?? 60 ) . ' req/min' );
		WP_CLI::line( 'Observed:       ' . $counts['monitored'] );
		WP_CLI::line( '402 sent:       ' . $counts['blocked'] );
		WP_CLI::line( 'Paid (200):     ' . ( $counts['paid'] + $counts['settled'] ) );
	}

	/**
	 * List recent AI crawler logs.
	 *
	 * ## OPTIONS
	 *
	 * [--limit=<number>]
	 * : Maximum rows to display.
	 * ---
	 * default: 20
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp agenttoll logs --limit=50
	 *
	 * @param array<int,string>   $args       Positional arguments.
	 * @param array<string,mixed> $assoc_args Associative arguments.
	 */
	public function logs( array $args, array $assoc_args ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- Required by WP-CLI command signature.
		$limit = max( 1, min( 500, (int) ( $assoc_args['limit'] ?? 20 ) ) );
		$rows  = ( new AgentToll_Logger() )->recent( $limit );

		if ( empty( $rows ) ) {
			WP_CLI::success( 'No AI crawler requests logged yet.' );
			return;
		}

		$items = array();
		foreach ( $rows as $row ) {
			$row_mode = (string) ( $row->mode ?? '' );
			if ( '' === $row_mode ) {
				$row_mode = AgentToll_Logger::STATUS_MONITORED === $row->status ? 'monitor' : 'enforce';
			}
			$items[] = array(
				'id'         => $row->id,
				'created_at' => $row->created_at,
				'mode'       => $row_mode,
				'status'     => $row->status,
				'resource'   => $row->resource ?? '',
				'amount'     => $row->amount ?? '',
				'user_agent' => $row->user_agent,
			);
		}

		WP_CLI\Utils\format_items( 'table', $items, array( 'id', 'created_at', 'mode', 'status', 'resource', 'amount', 'user_agent' ) );
	}

	/**
	 * Rotate the HMAC signing secret (invalidates all existing tokens).
	 *
	 * ## EXAMPLES
	 *
	 *     wp agenttoll rotate-key
	 *
	 * @subcommand rotate-key
	 *
	 * @param array<int,string>   $args       Positional arguments.
	 * @param array<string,mixed> $assoc_args Associative arguments.
	 */
	public function rotate_key( array $args, array $assoc_args ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- Required by WP-CLI command signature.
		$s               = AgentToll_Settings::get();
		$s['secret_key'] = AgentToll_Settings::generate_secret();
		update_option( AgentToll_Settings::OPTION, $s );
		AgentToll_Settings::flush_cache();

		WP_CLI::success( 'Signing key rotated. All previously issued tokens are now invalid.' );
	}

	/**
	 * Reconcile pending payments with the configured facilitator.
	 *
	 * ## EXAMPLES
	 *
	 *     wp agenttoll reconcile
	 *
	 * @param array<int, string>   $args       Positional args.
	 * @param array<string, mixed> $assoc_args Assoc args.
	 */
	public function reconcile( array $args, array $assoc_args ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- Required by WP-CLI command signature.
		$payments = new AgentToll_Payments();
		$before   = $payments->counts();
		$verifier = new AgentToll_Payment_Verifier( $payments );
		$verifier->reconcile_pending();
		$after = $payments->counts();

		WP_CLI::success(
			sprintf(
				'Reconciled pending payments. Pending before: %d, after: %d (settled: %d, failed: %d).',
				(int) $before['pending'],
				(int) $after['pending'],
				(int) $after['settled'],
				(int) $after['failed']
			)
		);
	}
}

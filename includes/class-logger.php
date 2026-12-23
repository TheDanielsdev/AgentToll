<?php
/**
 * Lightweight access log (custom table, capped row count).
 *
 * @package AgentToll
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Lightweight access log (custom table, capped row count).
 */
final class AgentToll_Logger {

	public const STATUS_BLOCKED      = 'blocked';
	public const STATUS_PAID         = 'paid';
	public const STATUS_SETTLED      = 'settled';
	public const STATUS_MONITORED    = 'monitored';
	public const STATUS_UNVERIFIABLE = 'unverifiable';
	public const MAX_ROWS            = 500;

	/**
	 * Table.
	 */
	public static function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'agenttoll_logs';
	}

	/**
	 * Install.
	 */
	public static function install(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table   = self::table();
		$charset = $wpdb->get_charset_collate();

		dbDelta(
			"CREATE TABLE {$table} (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
				created_at DATETIME NOT NULL,
				user_agent VARCHAR(255) NOT NULL DEFAULT '',
				post_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
				resource VARCHAR(64) NOT NULL DEFAULT '',
				amount VARCHAR(24) NOT NULL DEFAULT '',
				tx_hash VARCHAR(128) NOT NULL DEFAULT '',
				status VARCHAR(16) NOT NULL DEFAULT '',
				mode VARCHAR(16) NOT NULL DEFAULT '',
				PRIMARY KEY  (id)
			) {$charset};"
		);
	}

	/**
	 * Log.
	 *
	 * @param string $user_agent User agent.
	 * @param int    $post_id Post id.
	 * @param string $status Status.
	 * @param string $resource Resource.
	 * @param string $amount Amount.
	 * @param string $tx_hash Tx hash.
	 * @param string $mode Operating mode ('monitor' or 'enforce').
	 */
	public function log( string $user_agent, int $post_id, string $status, string $resource = '', string $amount = '', string $tx_hash = '', string $mode = '' ): void {
		global $wpdb;

		if ( '' === $mode ) {
			$mode = self::STATUS_MONITORED === $status ? 'monitor' : 'enforce';
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom plugin log table.
		$wpdb->insert(
			self::table(),
			array(
				'created_at' => gmdate( 'Y-m-d H:i:s' ),
				'user_agent' => substr( $user_agent, 0, 255 ),
				'post_id'    => max( 0, $post_id ),
				'resource'   => substr( $resource, 0, 64 ),
				'amount'     => substr( $amount, 0, 24 ),
				'tx_hash'    => substr( $tx_hash, 0, 128 ),
				'status'     => $status,
				'mode'       => substr( $mode, 0, 16 ),
			),
			array( '%s', '%s', '%d', '%s', '%s', '%s', '%s', '%s' )
		);

		// Cheap probabilistic pruning keeps the table bounded without cron.
		if ( 1 === wp_rand( 1, 50 ) ) {
			$this->prune();
		}
	}

	/**
	 * Recent.
	 *
	 * @param int $limit Limit.
	 * @return object[]
	 */
	public function recent( int $limit = 50 ): array {
		global $wpdb;
		$table = self::table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom plugin log table; uncached by design.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} ORDER BY id DESC LIMIT %d", $limit ) );
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Counts.
	 *
	 * @return array{blocked:int,paid:int,settled:int,monitored:int,unverifiable:int}
	 */
	public function counts(): array {
		global $wpdb;
		$table = self::table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom plugin log table; uncached by design.
		$rows   = $wpdb->get_results( "SELECT status, COUNT(*) AS n FROM {$table} GROUP BY status" );
		$counts = array(
			'blocked'      => 0,
			'paid'         => 0,
			'settled'      => 0,
			'monitored'    => 0,
			'unverifiable' => 0,
		);
		foreach ( (array) $rows as $row ) {
			if ( isset( $counts[ $row->status ] ) ) {
				$counts[ $row->status ] = (int) $row->n;
			}
		}
		return $counts;
	}

	/**
	 * Clear.
	 */
	public function clear(): void {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom plugin log table clear.
		$wpdb->query( "TRUNCATE TABLE {$table}" );
	}

	/**
	 * Prune.
	 */
	private function prune(): void {
		global $wpdb;
		$table = self::table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom plugin log table pruning.
		$wpdb->query(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is internal.
				"DELETE FROM {$table} WHERE id <= ( SELECT id FROM ( SELECT id FROM {$table} ORDER BY id DESC LIMIT 1 OFFSET %d ) AS t )",
				self::MAX_ROWS
			)
		);
	}
}

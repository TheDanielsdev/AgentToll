<?php
/**
 * Dedicated, uncapped payments ledger with atomic reserve-before-settle,
 * idempotent same-resource re-delivery, and pending reconciliation.
 *
 * @package AgentToll
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Payments.
 */
final class AgentToll_Payments {

	public const STATUS_RESERVED = 'reserved';
	public const STATUS_PENDING  = 'pending';
	public const STATUS_SETTLED  = 'settled';
	public const STATUS_FAILED   = 'failed';

	public const RESERVE_TTL_SECONDS = 60;

	/**
	 * Table.
	 */
	public static function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'agenttoll_payments';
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
				expires_at DATETIME NULL,
				adapter VARCHAR(32) NOT NULL DEFAULT '',
				proof_hash CHAR(64) NOT NULL,
				tx_hash VARCHAR(128) NOT NULL DEFAULT '',
				amount_atomic BIGINT UNSIGNED NOT NULL DEFAULT 0,
				asset VARCHAR(128) NOT NULL DEFAULT '',
				network VARCHAR(64) NOT NULL DEFAULT '',
				resource VARCHAR(128) NOT NULL DEFAULT '',
				receipt_json TEXT NOT NULL,
				status VARCHAR(16) NOT NULL DEFAULT 'reserved',
				PRIMARY KEY  (id),
				UNIQUE KEY proof_hash (proof_hash),
				KEY status_created (status, created_at)
			) {$charset};"
		);
	}

	/**
	 * Find by proof hash.
	 *
	 * @param string $proof_hash Proof hash.
	 */
	public function find_by_proof_hash( string $proof_hash ): ?object {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom payments ledger table; uncached by design.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE proof_hash = %s LIMIT 1", $proof_hash ) );
		return is_object( $row ) ? $row : null;
	}

	/**
	 * Atomically reserve a proof_hash before calling the external facilitator,.
	 *
	 * @param string $adapter Adapter.
	 * @param string $proof_hash Proof hash.
	 * @param int    $amount_atomic Amount atomic.
	 * @param string $asset Asset.
	 * @param string $network Network.
	 * @param string $resource Resource.
	 * @param int    $idempotent_ttl Idempotent ttl.
	 * @return array{action:'reserved',id:int}|array{action:'idempotent',row:object}|array{action:'conflict',reason:string}
	 */
	public function acquire(
		string $adapter,
		string $proof_hash,
		int $amount_atomic,
		string $asset,
		string $network,
		string $resource,
		int $idempotent_ttl = 300
	): array {
		$existing = $this->find_by_proof_hash( $proof_hash );
		if ( null !== $existing ) {
			if ( self::STATUS_SETTLED === $existing->status ) {
				$age = time() - (int) strtotime( (string) $existing->created_at . ' UTC' );
				if ( hash_equals( (string) $existing->resource, $resource ) && $age <= max( 30, $idempotent_ttl ) ) {
					return array(
						'action' => 'idempotent',
						'row'    => $existing,
					);
				}
				return array(
					'action' => 'conflict',
					'reason' => 'proof_reused',
				);
			}

			if ( self::STATUS_PENDING === $existing->status ) {
				return array(
					'action' => 'conflict',
					'reason' => hash_equals( (string) $existing->resource, $resource ) ? 'payment_pending' : 'proof_reused',
				);
			}

			if ( self::STATUS_RESERVED === $existing->status ) {
				$exp = ! empty( $existing->expires_at ) ? (int) strtotime( (string) $existing->expires_at . ' UTC' ) : 0;
				if ( $exp > time() ) {
					return array(
						'action' => 'conflict',
						'reason' => hash_equals( (string) $existing->resource, $resource ) ? 'payment_in_flight' : 'proof_reused',
					);
				}
				// Expired reservation: reclaim it atomically below.
			}

			// Failed or expired reserved row: delete so INSERT race remains atomic.
			$this->delete_non_settled( (int) $existing->id );
		}

		$id = $this->reserve( $adapter, $proof_hash, $amount_atomic, $asset, $network, $resource );
		if ( false === $id ) {
			$raced = $this->find_by_proof_hash( $proof_hash );
			if ( null !== $raced && hash_equals( (string) $raced->resource, $resource ) ) {
				if ( self::STATUS_RESERVED === $raced->status || self::STATUS_PENDING === $raced->status ) {
					return array(
						'action' => 'conflict',
						'reason' => 'payment_in_flight',
					);
				}
				if ( self::STATUS_SETTLED === $raced->status ) {
					$age = time() - (int) strtotime( (string) $raced->created_at . ' UTC' );
					if ( $age <= max( 30, $idempotent_ttl ) ) {
						return array(
							'action' => 'idempotent',
							'row'    => $raced,
						);
					}
				}
			}
			return array(
				'action' => 'conflict',
				'reason' => 'proof_reused',
			);
		}
		return array(
			'action' => 'reserved',
			'id'     => $id,
		);
	}

	/**
	 * Reserve.
	 *
	 * @param string $adapter Adapter.
	 * @param string $proof_hash Proof hash.
	 * @param int    $amount_atomic Amount atomic.
	 * @param string $asset Asset.
	 * @param string $network Network.
	 * @param string $resource Resource.
	 * @return int|false Inserted ledger ID, or false if proof_hash already exists.
	 */
	public function reserve(
		string $adapter,
		string $proof_hash,
		int $amount_atomic,
		string $asset,
		string $network,
		string $resource
	) {
		global $wpdb;
		$table      = self::table();
		$now        = gmdate( 'Y-m-d H:i:s' );
		$expires_at = gmdate( 'Y-m-d H:i:s', time() + self::RESERVE_TTL_SECONDS );

		$prev = $wpdb->suppress_errors( true );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Atomic INSERT reservation on custom ledger table.
		$ok = $wpdb->query(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom ledger table name is internal.
				"INSERT INTO {$table} (created_at, expires_at, adapter, proof_hash, tx_hash, amount_atomic, asset, network, resource, receipt_json, status)
				 VALUES (%s, %s, %s, %s, '', %d, %s, %s, %s, '', %s)",
				$now,
				$expires_at,
				substr( $adapter, 0, 32 ),
				$proof_hash,
				max( 0, $amount_atomic ),
				substr( $asset, 0, 128 ),
				substr( $network, 0, 64 ),
				substr( $resource, 0, 128 ),
				self::STATUS_RESERVED
			)
		);
		$wpdb->suppress_errors( $prev );

		if ( false === $ok || 0 === $ok ) {
			return false;
		}
		return (int) $wpdb->insert_id;
	}

	/**
	 * Mark settled.
	 *
	 * @param int    $id Id.
	 * @param string $tx_hash Tx hash.
	 * @param string $receipt_json Receipt json.
	 */
	public function mark_settled( int $id, string $tx_hash = '', string $receipt_json = '' ): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom payments ledger table update.
		$wpdb->update(
			self::table(),
			array(
				'status'       => self::STATUS_SETTLED,
				'tx_hash'      => substr( $tx_hash, 0, 128 ),
				'receipt_json' => $receipt_json,
				'expires_at'   => null,
			),
			array( 'id' => $id ),
			array( '%s', '%s', '%s', '%s' ),
			array( '%d' )
		);
	}

	/**
	 * Mark pending.
	 *
	 * @param int $id Id.
	 */
	public function mark_pending( int $id ): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom payments ledger table update.
		$wpdb->update(
			self::table(),
			array(
				'status'     => self::STATUS_PENDING,
				'expires_at' => gmdate( 'Y-m-d H:i:s', time() + 3600 ),
			),
			array( 'id' => $id ),
			array( '%s', '%s' ),
			array( '%d' )
		);
	}

	/**
	 * Mark failed.
	 *
	 * @param int $id Id.
	 */
	public function mark_failed( int $id ): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom payments ledger table update.
		$wpdb->update(
			self::table(),
			array(
				'status'     => self::STATUS_FAILED,
				'expires_at' => null,
			),
			array( 'id' => $id ),
			array( '%s', '%s' ),
			array( '%d' )
		);
	}

	/**
	 * Delete non settled.
	 *
	 * @param int $id Id.
	 */
	private function delete_non_settled( int $id ): void {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom payments ledger table cleanup.
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE id = %d AND status IN ('reserved', 'failed')", $id ) );
	}

	/**
	 * Pending rows.
	 *
	 * @param int $limit Limit.
	 * @return object[]
	 */
	public function pending_rows( int $limit = 20 ): array {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom payments ledger table; uncached by design.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE status = %s ORDER BY id ASC LIMIT %d", self::STATUS_PENDING, max( 1, $limit ) ) );
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Oldest pending age in seconds, or null if none pending.
	 */
	public function oldest_pending_age_seconds(): ?int {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom payments ledger table; uncached by design.
		$created_at = $wpdb->get_var( $wpdb->prepare( "SELECT created_at FROM {$table} WHERE status = %s ORDER BY id ASC LIMIT 1", self::STATUS_PENDING ) );
		if ( ! is_string( $created_at ) || '' === $created_at ) {
			return null;
		}
		$ts = strtotime( $created_at . ' UTC' );
		if ( false === $ts ) {
			return null;
		}
		return max( 0, time() - $ts );
	}

	/**
	 * Recent.
	 *
	 * @param int $limit Limit.
	 * @return object[]
	 */
	public function recent( int $limit = 100 ): array {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom payments ledger table; uncached by design.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} ORDER BY id DESC LIMIT %d", max( 1, $limit ) ) );
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * All for export.
	 *
	 * @return object[]
	 */
	public function all_for_export(): array {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom payments ledger table CSV export.
		$rows = $wpdb->get_results( "SELECT * FROM {$table} ORDER BY id DESC" );
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Counts.
	 *
	 * @return array{settled:int,pending:int,reserved:int,failed:int}
	 */
	public function counts(): array {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom payments ledger table status counts.
		$rows   = $wpdb->get_results( "SELECT status, COUNT(*) AS n FROM {$table} GROUP BY status" );
		$counts = array(
			'settled'  => 0,
			'pending'  => 0,
			'reserved' => 0,
			'failed'   => 0,
		);
		foreach ( (array) $rows as $row ) {
			if ( isset( $counts[ $row->status ] ) ) {
				$counts[ $row->status ] = (int) $row->n;
			}
		}
		return $counts;
	}
}

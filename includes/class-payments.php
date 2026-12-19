<?php
/**
 * Dedicated, uncapped payments ledger with atomic reserve-before-settle,
 * idempotent same-resource re-delivery, and pending reconciliation.
 *
 * @package AgentToll_WP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class AgentToll_Payments {

	public const STATUS_RESERVED = 'reserved';
	public const STATUS_PENDING  = 'pending';
	public const STATUS_SETTLED  = 'settled';
	public const STATUS_FAILED   = 'failed';

	public const RESERVE_TTL_SECONDS = 60;

	public static function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'agenttoll_payments';
	}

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

	public function find_by_proof_hash( string $proof_hash ): ?object {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- internal table.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE proof_hash = %s LIMIT 1", $proof_hash ) );
		return is_object( $row ) ? $row : null;
	}

	/**
	 * Atomically reserve a proof_hash before calling the external facilitator,
	 * or return an idempotent hit if already settled for the SAME resource within TTL.
	 *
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

		$sql = $wpdb->prepare(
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
		);

		$prev = $wpdb->suppress_errors( true );
		$ok   = $wpdb->query( $sql );
		$wpdb->suppress_errors( $prev );

		if ( false === $ok || 0 === $ok ) {
			return false;
		}
		return (int) $wpdb->insert_id;
	}

	public function mark_settled( int $id, string $tx_hash = '', string $receipt_json = '' ): void {
		global $wpdb;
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

	public function mark_pending( int $id ): void {
		global $wpdb;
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

	public function mark_failed( int $id ): void {
		global $wpdb;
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

	private function delete_non_settled( int $id ): void {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- internal table.
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE id = %d AND status IN ('reserved', 'failed')", $id ) );
	}

	/**
	 * @return object[]
	 */
	public function pending_rows( int $limit = 20 ): array {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- internal table.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE status = %s ORDER BY id ASC LIMIT %d", self::STATUS_PENDING, max( 1, $limit ) ) );
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * @return object[]
	 */
	public function recent( int $limit = 100 ): array {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- internal table.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} ORDER BY id DESC LIMIT %d", max( 1, $limit ) ) );
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * @return object[]
	 */
	public function all_for_export(): array {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- internal table.
		$rows = $wpdb->get_results( "SELECT * FROM {$table} ORDER BY id DESC" );
		return is_array( $rows ) ? $rows : array();
	}

	/** @return array{settled:int,pending:int,reserved:int,failed:int} */
	public function counts(): array {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- internal table.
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

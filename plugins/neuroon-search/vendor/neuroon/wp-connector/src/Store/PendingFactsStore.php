<?php

namespace Neuroon\Connector\Store;

use Neuroon\Connector\Support\Clock;
use Neuroon\Connector\Support\Digest;
use Neuroon\Connector\Support\Crypto;
use Neuroon\Connector\Support\Text;

defined( 'ABSPATH' ) || exit;

final class PendingFactsStore implements PendingFacts {
	private const STATES        = array( 'encolado', 'enviado', 'fallido', 'retenido' );
	private const HOLD_DAYS     = 30;
	private const REASON_LENGTH = 120;

	private $wpdb;
	private $clock;
	private $table;

	public function __construct( \wpdb $wpdb, Clock $clock ) {
		$this->wpdb  = $wpdb;
		$this->clock = $clock;
		$this->table = $wpdb->prefix . 'nrn_pending_facts';
	}

	public function save( string $shop_id, string $type, string $ref, array $payload, array $snapshot, \DateTimeImmutable $occurred_at ): int {
		$now       = $this->now();
		$encrypted = Crypto::encrypt( (string) wp_json_encode( $payload ) );
		$snap      = Crypto::encrypt( (string) wp_json_encode( $snapshot ) );
		$open      = $this->latest( $type, $ref, $shop_id );
		if ( null !== $open && in_array( $open['state'], array( 'encolado', 'retenido' ), true ) ) {
			$this->wpdb->update(
				$this->table,
				array(
					'payload'     => $encrypted,
					'snapshot'    => $snap,
					'occurred_at' => $this->micro( $occurred_at ),
					'attempts'    => 0,
					'updated_at'  => $now,
				),
				array( 'id' => (int) $open['id'] ),
				array( '%s', '%s', '%s', '%d', '%s' ),
				array( '%d' )
			);
			return (int) $open['id'];
		}
		$this->wpdb->insert(
			$this->table,
			array(
				'shop_id'     => $shop_id,
				'type'        => $type,
				'ref'         => $ref,
				'payload'     => $encrypted,
				'snapshot'    => $snap,
				'occurred_at' => $this->micro( $occurred_at ),
				'state'       => 'encolado',
				'attempts'    => 0,
				'created_at'  => $now,
				'updated_at'  => $now,
			),
			array( '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%s' )
		);
		return (int) $this->wpdb->insert_id;
	}

	public function find( string $type, string $ref, string $shop_id ): ?array {
		$row = $this->latest( $type, $ref, $shop_id );
		if ( null === $row ) {
			return null;
		}
		$failed  = 'fallido' === $row['state'];
		$payload = $failed ? null : json_decode( Crypto::decrypt( (string) $row['payload'] ), true );
		$snap    = $failed ? array() : json_decode( Crypto::decrypt( (string) $row['snapshot'] ), true );
		return array(
			'id'          => (int) $row['id'],
			'payload'     => is_array( $payload ) ? $payload : null,
			'snapshot'    => is_array( $snap ) ? $snap : array(),
			'occurred_at' => ( new \DateTimeImmutable( (string) $row['occurred_at'], new \DateTimeZone( 'UTC' ) ) )->format( 'Y-m-d\TH:i:s.u\Z' ),
			'state'       => (string) $row['state'],
			'attempts'    => (int) $row['attempts'],
			'reason'      => null === $row['reason'] ? null : (string) $row['reason'],
		);
	}

	public function state_of( string $type, string $ref, string $shop_id ): ?string {
		$row = $this->latest( $type, $ref, $shop_id );
		return null === $row ? null : (string) $row['state'];
	}

	public function mark_sent( string $type, string $ref, string $shop_id, ?string $digest = null ): void {
		$row = $this->latest( $type, $ref, $shop_id );
		if ( null === $row || ! $this->is_version( $row, $digest ) ) {
			return;
		}
		$this->wpdb->delete( $this->table, array( 'id' => (int) $row['id'] ), array( '%d' ) );
	}

	public function mark_failed( string $type, string $ref, string $shop_id, string $reason, ?string $digest = null ): void {
		$row = $this->latest( $type, $ref, $shop_id );
		if ( null === $row || ! $this->is_version( $row, $digest ) ) {
			return;
		}
		$this->wpdb->update(
			$this->table,
			array(
				'state'      => 'fallido',
				'payload'    => '',
				'snapshot'   => '',
				'reason'     => Text::clip( $reason, self::REASON_LENGTH ),
				'held_since' => null,
				'expires_at' => null,
				'updated_at' => $this->now(),
			),
			array( 'id' => (int) $row['id'] )
		);
	}

	public function mark_held( string $type, string $ref, string $shop_id, string $kind, string $reason, ?string $digest = null ): void {
		$row = $this->latest( $type, $ref, $shop_id );
		if ( null !== $row && $this->is_version( $row, $digest ) ) {
			$this->hold( (int) $row['id'], $kind, $reason, $row );
		}
	}

	public function requeue( string $type, string $ref, string $shop_id, bool $keep_attempts = false ): void {
		$row = $this->latest( $type, $ref, $shop_id );
		if ( null === $row ) {
			return;
		}
		$changes = array(
			'state'      => 'encolado',
			'reason'     => null,
			'held_since' => null,
			'expires_at' => null,
			'updated_at' => $this->now(),
		);
		if ( ! $keep_attempts ) {
			$changes['attempts'] = 0;
		}
		$this->wpdb->update( $this->table, $changes, array( 'id' => (int) $row['id'] ) );
	}

	public function bump_attempts( string $type, string $ref, string $shop_id, ?string $digest = null ): int {
		$row = $this->latest( $type, $ref, $shop_id );
		if ( null === $row ) {
			return 0;
		}
		if ( ! $this->is_version( $row, $digest ) ) {
			return (int) $row['attempts'];
		}
		$attempts = (int) $row['attempts'] + 1;
		$this->wpdb->update( $this->table, array( 'attempts' => $attempts, 'updated_at' => $this->now() ), array( 'id' => (int) $row['id'] ) );
		return $attempts;
	}

	public function attempts( string $type, string $ref, string $shop_id ): int {
		$row = $this->latest( $type, $ref, $shop_id );
		return null === $row ? 0 : (int) $row['attempts'];
	}

	public function refs_in( string $type, string $shop_id, string $state, ?string $kind, int $limit, int $offset = 0 ): array {
		$where = 'type = %s AND shop_id = %s AND state = %s';
		$args  = array( $type, $shop_id, $state );
		if ( null !== $kind ) {
			$where .= ' AND reason LIKE %s';
			$args[] = $this->wpdb->esc_like( $kind . '|' ) . '%';
		}
		$args[] = $limit;
		$args[] = $offset;
		return array_column( $this->rows( 'SELECT ref FROM ' . $this->table . ' WHERE ' . $where . ' ORDER BY id ASC LIMIT %d OFFSET %d', $args ), 'ref' );
	}

	public function hold_all_queued( string $type, string $shop_id, string $kind, string $reason ): int {
		$now = $this->now();
		$ids = array_column( $this->rows( 'SELECT id FROM ' . $this->table . ' WHERE type = %s AND shop_id = %s AND state = %s', array( $type, $shop_id, 'encolado' ) ), 'id' );
		foreach ( $ids as $id ) {
			$this->hold( (int) $id, $kind, $reason, array( 'held_since' => null, 'expires_at' => null ) );
		}
		return count( $ids );
	}

	public function expire_held( \DateTimeImmutable $now ): int {
		$rows = $this->rows( 'SELECT id, reason FROM ' . $this->table . ' WHERE state = %s AND expires_at IS NOT NULL AND expires_at <= %s', array( 'retenido', $this->plain( $now ) ) );
		foreach ( $rows as $row ) {
			$this->wpdb->update(
				$this->table,
				array(
					'state'      => 'fallido',
					'payload'    => '',
					'snapshot'   => '',
					'reason'     => Text::clip( 'held_expired:' . (string) $row['reason'], self::REASON_LENGTH ),
					'held_since' => null,
					'expires_at' => null,
					'updated_at' => $this->plain( $now ),
				),
				array( 'id' => (int) $row['id'] )
			);
		}
		return count( $rows );
	}

	public function expire_open( string $type, string $shop_id, \DateTimeImmutable $created_before ): int {
		$ids = array_column( $this->rows( 'SELECT id FROM ' . $this->table . ' WHERE type = %s AND shop_id = %s AND state IN (%s, %s) AND created_at < %s', array( $type, $shop_id, 'encolado', 'retenido', $this->plain( $created_before ) ) ), 'id' );
		foreach ( $ids as $id ) {
			$this->wpdb->update(
				$this->table,
				array(
					'state'      => 'fallido',
					'payload'    => '',
					'snapshot'   => '',
					'reason'     => 'expired',
					'held_since' => null,
					'expires_at' => null,
					'updated_at' => $this->now(),
				),
				array( 'id' => (int) $id )
			);
		}
		return count( $ids );
	}

	public function delete_type( string $type ): int {
		$ids = array_column( $this->rows( 'SELECT id FROM ' . $this->table . ' WHERE type = %s', array( $type ) ), 'id' );
		foreach ( $ids as $id ) {
			$this->wpdb->delete( $this->table, array( 'id' => (int) $id ), array( '%d' ) );
		}
		return count( $ids );
	}

	public function purge_failed( \DateTimeImmutable $before ): int {
		$ids = array_column( $this->rows( 'SELECT id FROM ' . $this->table . ' WHERE state = %s AND updated_at < %s', array( 'fallido', $this->plain( $before ) ) ), 'id' );
		foreach ( $ids as $id ) {
			$this->wpdb->delete( $this->table, array( 'id' => (int) $id ), array( '%d' ) );
		}
		return count( $ids );
	}

	public function counts( string $shop_id, ?string $type = null ): array {
		$counts = array_fill_keys( self::STATES, 0 );
		$sql    = 'SELECT state, COUNT(*) AS total FROM ' . $this->table . ' WHERE shop_id = %s';
		$args   = array( $shop_id );
		if ( null !== $type ) {
			$sql   .= ' AND type = %s';
			$args[] = $type;
		}
		foreach ( $this->rows( $sql . ' GROUP BY state', $args ) as $row ) {
			$counts[ $row['state'] ] = (int) $row['total'];
		}
		return $counts;
	}

	public function recent( string $shop_id, ?string $type, array $states, int $limit ): array {
		$marks = implode( ', ', array_fill( 0, count( $states ), '%s' ) );
		$sql   = 'SELECT ref, state, reason, updated_at FROM ' . $this->table . ' WHERE shop_id = %s AND state IN (' . $marks . ')';
		$args  = array_merge( array( $shop_id ), $states );
		if ( null !== $type ) {
			$sql   .= ' AND type = %s';
			$args[] = $type;
		}
		$args[] = $limit;
		$out    = array();
		foreach ( $this->rows( $sql . ' ORDER BY id DESC LIMIT %d', $args ) as $row ) {
			$out[] = array(
				'ref'    => (string) $row['ref'],
				'state'  => (string) $row['state'],
				'reason' => (string) $row['reason'],
				'at'     => ( new \DateTimeImmutable( (string) $row['updated_at'], new \DateTimeZone( 'UTC' ) ) )->format( 'Y-m-d\TH:i:s\Z' ),
			);
		}
		return $out;
	}

	public function truncate(): void {
		$table = $this->table;
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange -- table name from the WordPress prefix
		$this->wpdb->query( "TRUNCATE TABLE {$table}" );
	}

	private function hold( int $id, string $kind, string $reason, array $row ): void {
		$now = $this->clock->now();
		$this->wpdb->update(
			$this->table,
			array(
				'state'      => 'retenido',
				'reason'     => Text::clip( $kind . '|' . $reason, self::REASON_LENGTH ),
				'held_since' => empty( $row['held_since'] ) ? $this->plain( $now ) : $row['held_since'],
				'expires_at' => empty( $row['expires_at'] ) ? $this->plain( $now->modify( '+' . self::HOLD_DAYS . ' days' ) ) : $row['expires_at'],
				'updated_at' => $this->plain( $now ),
			),
			array( 'id' => $id )
		);
	}

	private function stored_payload( array $row ) {
		return json_decode( Crypto::decrypt( (string) $row['payload'] ), true );
	}

	private function is_version( array $row, ?string $digest ): bool {
		return null === $digest || $digest === Digest::of( $this->stored_payload( $row ) );
	}

	private function latest( string $type, string $ref, string $shop_id ): ?array {
		$rows = $this->rows( 'SELECT * FROM ' . $this->table . ' WHERE type = %s AND ref = %s AND shop_id = %s ORDER BY id DESC LIMIT 1', array( $type, $ref, $shop_id ) );
		return $rows[0] ?? null;
	}

	private function rows( string $sql, array $args ): array {
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the table name comes from the WordPress prefix and every value is bound by prepare()
		$rows = $this->wpdb->get_results( $this->wpdb->prepare( $sql, $args ), ARRAY_A );
		return is_array( $rows ) ? $rows : array();
	}

	private function now(): string {
		return $this->plain( $this->clock->now() );
	}

	private function plain( \DateTimeImmutable $moment ): string {
		return $moment->setTimezone( new \DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );
	}

	private function micro( \DateTimeImmutable $moment ): string {
		return $moment->setTimezone( new \DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s.u' );
	}
}

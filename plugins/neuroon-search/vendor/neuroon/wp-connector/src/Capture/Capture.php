<?php

namespace Neuroon\Connector\Capture;

use Neuroon\Connector\Connection\Connection;
use Neuroon\Connector\Consent\NoticeUnavailable;
use Neuroon\Connector\Contracts\SchemaGuard;
use Neuroon\Connector\State\Fact;
use Neuroon\Connector\Store\PendingFacts;
use Neuroon\Connector\Support\Clock;
use Neuroon\Connector\Tracker\Tracker;
use Neuroon\Connector\Version;

defined( 'ABSPATH' ) || exit;

final class Capture {
	public const CONTRACT_FILE = 'plugin-enrollment.v1.json';

	private $tracker;
	private $fact;
	private $pending;
	private $connection;
	private $guard;
	private $after;
	private $id_key;
	private $clock;

	public function __construct( Tracker $tracker, EnrollmentFact $fact, PendingFacts $pending, Connection $connection, SchemaGuard $guard, AfterResponse $after, string $id_key, Clock $clock ) {
		$this->tracker    = $tracker;
		$this->fact       = $fact;
		$this->pending    = $pending;
		$this->connection = $connection;
		$this->guard      = $guard;
		$this->after      = $after;
		$this->id_key     = $id_key;
		$this->clock      = $clock;
	}

	public function enroll( EnrollmentRequest $request ): EnrollResult {
		$id      = $request->enrollment_id;
		$invalid = $request->invalid_field();
		if ( null !== $invalid ) {
			return EnrollResult::refused( $id, 'invalid:' . $invalid );
		}
		$decision = $this->tracker->decide( $this->fact );
		if ( ! $decision->allowed() ) {
			return EnrollResult::refused( $id, $decision->reason() );
		}
		try {
			$payload = EnrollmentPayload::build( $request, Version::CURRENT );
		} catch ( NoticeUnavailable $e ) {
			return EnrollResult::refused( $id, 'notice_unavailable' );
		} catch ( \InvalidArgumentException $e ) {
			return EnrollResult::refused( $id, 'notice_unknown' );
		}
		$schema = $this->guard->validate( self::CONTRACT_FILE, $payload );
		if ( null !== $schema ) {
			return EnrollResult::refused( $id, $schema );
		}
		$shop  = $this->connection->shop_id();
		$state = $this->pending->state_of( EnrollmentFact::TYPE, $id, $shop );
		if ( Fact::QUEUED === $state || Fact::HELD === $state ) {
			return EnrollResult::accepted( $id );
		}
		$this->pending->save( $shop, EnrollmentFact::TYPE, $id, $payload, array(), $request->occurred_at );
		$this->after->defer( EnrollmentFact::TYPE, $id );
		return EnrollResult::accepted( $id );
	}

	public function enrollment_id_for_order( string $order_id ): string {
		return EnrollmentId::for_order( $order_id );
	}

	public function enrollment_id_for_form( string $attempt, string $email ): string {
		return EnrollmentId::for_form( $attempt, $email, $this->id_key );
	}

	public function purge_pending(): int {
		return $this->pending->delete_type( EnrollmentFact::TYPE );
	}

	public function queue_counts(): array {
		$shop   = $this->connection->shop_id();
		$counts = $this->pending->counts( $shop, EnrollmentFact::TYPE );
		$since  = $this->clock->now()->modify( '-24 hours' )->getTimestamp();
		$out    = array(
			'queued'    => $counts[ Fact::QUEUED ] + $counts[ Fact::HELD ],
			'exhausted' => 0,
			'expired'   => 0,
			'rejected'  => 0,
		);
		foreach ( $this->pending->recent( $shop, EnrollmentFact::TYPE, array( Fact::FAILED ), 500 ) as $row ) {
			if ( (int) strtotime( $row['at'] ) < $since ) {
				continue;
			}
			if ( 'expired' === $row['reason'] ) {
				++$out['expired'];
			} elseif ( 0 === strpos( $row['reason'], 'retries_exhausted' ) ) {
				++$out['exhausted'];
			} else {
				++$out['rejected'];
			}
		}
		return $out;
	}
}

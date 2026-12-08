<?php

namespace Neuroon\Connector\Reconciliation;

defined( 'ABSPATH' ) || exit;

final class Window {
	private const SPAN_HOURS = 24;
	private const LAG_HOURS  = 2;

	private $start;
	private $end;

	private function __construct( \DateTimeImmutable $start, \DateTimeImmutable $end ) {
		$this->start = $start;
		$this->end   = $end;
	}

	public static function ending_at( \DateTimeImmutable $end ): self {
		$end = $end->setTimezone( new \DateTimeZone( 'UTC' ) );
		return new self( $end->modify( '-' . self::SPAN_HOURS . ' hours' ), $end );
	}

	public static function for_run( \DateTimeImmutable $run_at ): self {
		return self::ending_at( $run_at->modify( '-' . self::LAG_HOURS . ' hours' ) );
	}

	public static function next_run( \DateTimeImmutable $now, \DateTimeZone $zone ): \DateTimeImmutable {
		$local     = $now->setTimezone( $zone );
		$candidate = $local->setTime( 3, 30, 0 );
		if ( $candidate <= $local ) {
			$candidate = $candidate->modify( '+1 day' )->setTime( 3, 30, 0 );
		}
		return $candidate->setTimezone( new \DateTimeZone( 'UTC' ) );
	}

	public function start(): \DateTimeImmutable {
		return $this->start;
	}

	public function end(): \DateTimeImmutable {
		return $this->end;
	}

	public function iso_start(): string {
		return $this->start->format( 'Y-m-d\TH:i:s\Z' );
	}

	public function iso_end(): string {
		return $this->end->format( 'Y-m-d\TH:i:s\Z' );
	}
}

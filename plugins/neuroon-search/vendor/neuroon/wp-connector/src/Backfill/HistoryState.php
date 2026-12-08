<?php

namespace Neuroon\Connector\Backfill;

use Neuroon\Connector\Support\Clock;

defined( 'ABSPATH' ) || exit;

final class HistoryState {
	private $clock;

	public function __construct( Clock $clock ) {
		$this->clock = $clock;
	}

	public function now(): \DateTimeImmutable {
		return $this->clock->now();
	}

	public function read(): array {
		$state = get_option( OrderHistory::OPTION, null );
		return is_array( $state ) ? array_merge( self::blank(), $state ) : self::blank();
	}

	public function write( array $values ): void {
		update_option(
			OrderHistory::OPTION,
			array_merge( $this->read(), $values, array( 'updated_at' => self::iso( $this->now() ) ) ),
			false
		);
	}

	public static function iso( \DateTimeImmutable $moment ): string {
		return $moment->setTimezone( new \DateTimeZone( 'UTC' ) )->format( 'Y-m-d\TH:i:s\Z' );
	}

	public static function blank(): array {
		return array(
			'status'       => OrderHistory::IDLE,
			'reason'       => '',
			'shop_id'      => '',
			'rate'         => Pace::DEFAULT_RATE,
			'delay'        => Pace::MIN_DELAY,
			'window_from'  => '',
			'window_to'    => '',
			'cursor_from'  => '',
			'cursor_after' => 0,
			'scanned'      => 0,
			'emitted'      => 0,
			'started_at'   => '',
			'updated_at'   => '',
		);
	}
}

<?php

namespace Neuroon\Connector\Capture;

use Neuroon\Connector\Transport\Client;
use Neuroon\Connector\Transport\Scheduler;

defined( 'ABSPATH' ) || exit;

final class AfterResponse {
	public const PRIORITY = 20;
	public const TIMEOUT  = 6;

	private $closer;
	private $scheduler;
	private $deliver;
	private $items  = array();
	private $hooked = false;

	public function __construct( ResponseCloser $closer, Scheduler $scheduler, callable $deliver ) {
		$this->closer    = $closer;
		$this->scheduler = $scheduler;
		$this->deliver   = $deliver;
	}

	public function defer( string $type, string $ref ): void {
		$this->items[] = array(
			'type' => $type,
			'ref'  => $ref,
		);
		if ( ! $this->hooked ) {
			$this->hooked = true;
			add_action( 'shutdown', array( $this, 'run' ), self::PRIORITY );
		}
	}

	public function run(): void {
		if ( array() === $this->items ) {
			return;
		}
		$items       = $this->items;
		$this->items = array();
		if ( $this->closer->close() ) {
			foreach ( $items as $item ) {
				call_user_func( $this->deliver, $item['type'], $item['ref'], self::TIMEOUT );
			}
			return;
		}
		foreach ( $items as $item ) {
			$this->scheduler->enqueue_async( Client::HOOK, $item );
		}
	}
}

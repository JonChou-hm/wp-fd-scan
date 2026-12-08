<?php
/**
 * Singleton trait — shared by classes that need a single instance.
 *
 * Usage:
 *   final class MyService {
 *       use \DevlinGeoPulse\Traits\SingletonTrait;
 *       private function __construct() { ... }
 *   }
 *   MyService::instance();
 *
 * @package DevlinGeoPulse\Traits
 */

declare(strict_types=1);

namespace DevlinGeoPulse\Traits;

trait SingletonTrait {

	private static ?self $instance = null;

	public static function instance(): static {
		if ( null === static::$instance ) {
			static::$instance = new static();
		}

		return static::$instance;
	}

	private function __clone() {
	}

	public function __wakeup(): void {
		throw new \RuntimeException( 'Cannot unserialize singleton.' );
	}
}

<?php

namespace Neuroon\Connector;

use Neuroon\Connector\Connection\Connection;
use Neuroon\Connector\Registry\Registry;

defined( 'ABSPATH' ) || exit;

final class Connector {
	public static function register( array $manifest ): void {
		self::registry()->register( $manifest );
		Bootstrap::schedule();
	}

	public static function version(): string {
		return Version::CURRENT;
	}

	public static function site_url_changed(): bool {
		return self::connection()->site_url_changed();
	}

	public static function registry(): Registry {
		return Container::instance()->get( 'registry' );
	}

	public static function connection(): Connection {
		return Container::instance()->get( 'connection' );
	}

	public static function capabilities(): Capabilities\Capabilities {
		return Container::instance()->get( 'capabilities' );
	}

	public static function consent(): Consent\Consent {
		return Container::instance()->get( 'consent' );
	}

	public static function client(): Transport\Client {
		return Container::instance()->get( 'client' );
	}

	public static function identity(): Identity\Identity {
		return Container::instance()->get( 'identity' );
	}

	public static function tracker(): Tracker\Tracker {
		return Container::instance()->get( 'tracker' );
	}

	public static function admin(): Admin\Admin {
		return Container::instance()->get( 'admin' );
	}

	public static function capture(): Capture\Capture {
		return Container::instance()->get( 'capture' );
	}
}

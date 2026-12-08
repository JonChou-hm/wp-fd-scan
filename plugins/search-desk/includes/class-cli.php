<?php

namespace SearchDesk;

defined( 'ABSPATH' ) || exit;

class Cli {

	public function index( $args, $assoc ) {
		$action = isset( $args[0] ) ? $args[0] : 'status';
		$index  = Plugin::instance()->index();
		$lang   = isset( $assoc['lang'] ) ? Languages::valid( $assoc['lang'] ) : '';
		if ( 'rebuild' === $action ) {
			$index->rebuild( $lang );
			$waited = 0;
			$before = wp_json_encode( $index->state()['build'] );
			while ( $index->run_batch( 20.0 ) ) {
				$build = $index->state()['build'];
				$now   = wp_json_encode( $build );
				if ( $now !== $before && is_array( $build ) ) {
					self::say( sprintf( 'building %s: %d of %d products', $build['lang'], (int) $build['products'], (int) $build['total'] ) );
					$before = $now;
					$waited = 0;
					continue;
				}
				if ( ++$waited > 300 ) {
					self::fail( 'Another process holds the build lock. Try again in five minutes.' );
				}
				sleep( 1 );
			}
			Plugin::instance()->manager()->process();
		} elseif ( 'status' !== $action ) {
			self::fail( 'Use status or rebuild.' );
		}
		foreach ( '' === $lang ? Languages::all() : array( $lang ) as $l ) {
			$st = $index->status( $l );
			self::say( sprintf( '%s: %s, %d products, %s, search %.1f ms', $l, $st['status'], $st['products'], size_format( (int) $st['bytes'], 1 ), (float) $st['scan_ms'] ) );
		}
	}

	private static function say( $text ) {
		\WP_CLI::log( $text ); // @phpstan-ignore class.notFound
	}

	private static function fail( $text ) {
		\WP_CLI::error( $text ); // @phpstan-ignore class.notFound
	}
}

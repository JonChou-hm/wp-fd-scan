<?php

declare(strict_types=1);

namespace Tablewright\DatabaseManager\Cli;

defined( 'ABSPATH' ) || exit;

use Tablewright\DatabaseManager\MetaKeys\Meta;
use WP_CLI;
use WP_CLI\Utils;

/** Lists the biggest meta keys from the last scan. Key names, counts and sizes only, never a value. */
final class MetaCommands {
	/**
	 * Lists the biggest post, comment, term and user meta keys from the last scan.
	 *
	 * ## OPTIONS
	 *
	 * [--type=<type>]
	 * : post, comment, term or user. Default is all.
	 *
	 * [--limit=<n>]
	 * : Rows per type. Default 15, at most 30.
	 *
	 * [--format=<format>]
	 * : table (default), csv, json or count.
	 *
	 * ## EXAMPLES
	 *
	 *     wp tablewright scan && wp tablewright meta
	 *     wp tablewright meta --type=post --limit=30 --format=json
	 *
	 * @param list<string>         $args
	 * @param array<string,string> $assoc
	 */
	public function __invoke( array $args, array $assoc ): void {
		$data = Meta::data();
		if ( ! $data ) {
			WP_CLI::error( 'No scan yet. Run `wp tablewright scan` first.' );
		}
		$type = $assoc['type'] ?? '';
		if ( '' !== $type && ! isset( Meta::labels()[ $type ] ) ) {
			WP_CLI::error( '--type must be post, comment, term or user.' );
		}
		$limit = isset( $assoc['limit'] ) ? max( 1, min( 30, (int) $assoc['limit'] ) ) : Meta::SHOWN;
		$out   = array();
		foreach ( $data as $t => $d ) {
			if ( '' !== $type && $type !== $t ) {
				continue;
			}
			foreach ( array_slice( (array) ( $d['rows'] ?? array() ), 0, $limit ) as $r ) {
				$owner = (array) ( $r['owner'] ?? array() );
				$out[] = array(
					'type'       => $t,
					'key'        => $r['prefix'] . ( $r['grouped'] ? '*' : '' ),
					'keys'       => $r['count'],
					'rows'       => $r['rows'],
					'bytes'      => $r['bytes'],
					'belongs_to' => (string) ( $owner['label'] ?? ( $owner['slug'] ?? ( 'unreferenced' === ( $owner['kind'] ?? '' ) ? 'nothing installed mentions it' : 'unknown' ) ) ),
					'statement'  => 'leave' === $r['statement'] ? 'leave' : 'review',
				);
			}
		}
		Utils\format_items( $assoc['format'] ?? 'table', $out, array( 'type', 'key', 'keys', 'rows', 'bytes', 'belongs_to', 'statement' ) );
	}
}

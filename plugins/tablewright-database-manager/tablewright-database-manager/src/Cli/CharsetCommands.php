<?php

declare(strict_types=1);

namespace Tablewright\DatabaseManager\Cli;

defined( 'ABSPATH' ) || exit;

use Tablewright\DatabaseManager\Charset\Report;
use WP_CLI;
use WP_CLI\Utils;

/** Lists this site's tables whose character set or collation differs from WordPress's. It never changes anything. */
final class CharsetCommands {
	/**
	 * Lists tables with another character set or collation than WordPress uses.
	 *
	 * ## OPTIONS
	 *
	 * [--format=<format>]
	 * : table (default), csv, json or count.
	 *
	 * ## EXAMPLES
	 *
	 *     wp tablewright charset
	 *     wp tablewright charset --format=json
	 *
	 * @param list<string>         $args
	 * @param array<string,string> $assoc
	 */
	public function __invoke( array $args, array $assoc ): void {
		$r = Report::rows();
		if ( '' === $r['wanted']['charset'] ) {
			WP_CLI::error( 'The character set WordPress uses could not be read.' );
		}
		WP_CLI::log( sprintf( 'WordPress uses %s. %d of %d tables differ.', '' !== $r['wanted']['collation'] ? $r['wanted']['collation'] : $r['wanted']['charset'], count( $r['rows'] ), $r['checked'] ) );
		$rows = array_map(
			static fn( array $x ): array => array(
				'table'     => $x['name'],
				'collation' => $x['collation'],
				'issue'     => $x['issue'],
				'engine'    => $x['engine'],
				'bytes'     => $x['bytes'],
				'statement' => $x['statement'],
			),
			$r['rows']
		);
		Utils\format_items( $assoc['format'] ?? 'table', $rows, array( 'table', 'collation', 'issue', 'engine', 'bytes', 'statement' ) );
	}
}

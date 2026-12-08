<?php
/**
 * Oddeven Lead Routing's own mapping interchange format.
 *
 * @package OddevenLeadRouting
 */

declare( strict_types = 1 );

namespace OddevenLeadRouting\Import;

use OddevenLeadRouting\DTO\Feed;

defined( 'ABSPATH' ) || exit;

/**
 * Parses a mapping CSV into feed definitions, and reports what it could not.
 *
 * This is our format, not anyone else's. It exists because rebuilding a migrated
 * site's field mappings by hand is the highest risk step in a cutover: twenty seven
 * rows typed into a browser is twenty seven chances to mistype a Salesforce API name,
 * and the resulting failure appears days later as leads quietly not arriving.
 *
 * One row per mapping, several rows per feed, grouped by `feed`:
 *
 * ```csv
 * feed,form_plugin,form_id,connection,transport,sobject,org_id,salesforce_field,source,value
 * Contact to Lead,cf7,42,Production org,rest,Lead,,LastName,field,your-name
 * Contact to Lead,cf7,42,Production org,rest,Lead,,Company,literal,Website lead
 * ```
 *
 * The feed level columns are repeated on every row of a feed. That is deliberate
 * redundancy: a spreadsheet is the tool people actually have, and a format needing a
 * header block and a detail block cannot be maintained in one. Repeated values must
 * agree, and disagreement is reported rather than resolved by picking the first.
 *
 * **Nothing is guessed.** A row that cannot be understood is returned as a problem
 * naming the line number, never dropped and never silently defaulted. An import that
 * quietly discards four of twenty seven rows is worse than one that refuses, because
 * the four are discovered by their absence in Salesforce weeks later.
 */
final class MappingCsv {

	/**
	 * Columns every file must carry.
	 *
	 * @var array<int, string>
	 */
	public const REQUIRED_COLUMNS = array(
		'feed',
		'form_plugin',
		'form_id',
		'sobject',
		'salesforce_field',
		'source',
		'value',
	);

	/**
	 * Columns that may be present and may be blank.
	 *
	 * @var array<int, string>
	 */
	public const OPTIONAL_COLUMNS = array( 'connection', 'transport', 'org_id', 'conditions_logic' );

	/**
	 * Mapping sources a row may declare, matching the feed editor.
	 *
	 * @var array<int, string>
	 */
	private const SOURCES = array( 'field', 'literal', 'context', 'template' );

	/**
	 * Largest file this will read, in bytes.
	 *
	 * A mapping file is a few kilobytes. Anything approaching a megabyte is not a
	 * mapping file, and refusing early is cheaper than discovering it row by row.
	 *
	 * Public so the upload handler can refuse an oversized file from its declared
	 * size, before opening it. One limit, in one place: an uploader with its own
	 * number and a parser with a different one is two limits and one bug.
	 */
	public const MAX_BYTES = 1048576;

	/**
	 * Largest number of data rows accepted.
	 */
	private const MAX_ROWS = 2000;

	/**
	 * Feed definitions, keyed by feed name.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private $feeds = array();

	/**
	 * Problems found, each naming the line it came from.
	 *
	 * @var array<int, string>
	 */
	private $problems = array();

	/**
	 * Data rows read, including ones that produced problems.
	 *
	 * @var int
	 */
	private $rows = 0;

	/**
	 * Parse a CSV string.
	 *
	 * @param string $csv Raw file contents.
	 * @return self
	 */
	public static function parse( string $csv ): self {
		$parser = new self();
		$parser->read( $csv );

		return $parser;
	}

	/**
	 * Feed definitions ready to be turned into {@see Feed} objects.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public function get_feeds(): array {
		return $this->feeds;
	}

	/**
	 * Everything that could not be understood.
	 *
	 * @return array<int, string>
	 */
	public function get_problems(): array {
		return $this->problems;
	}

	/**
	 * Whether the file is safe to import.
	 *
	 * @return bool
	 */
	public function is_importable(): bool {
		return array() === $this->problems && array() !== $this->feeds;
	}

	/**
	 * Number of data rows read.
	 *
	 * @return int
	 */
	public function get_row_count(): int {
		return $this->rows;
	}

	/**
	 * Number of mapping rows that parsed cleanly.
	 *
	 * @return int
	 */
	public function get_mapping_count(): int {
		$total = 0;

		foreach ( $this->feeds as $feed ) {
			$total += count( isset( $feed['mapping'] ) && is_array( $feed['mapping'] ) ? $feed['mapping'] : array() );
		}

		return $total;
	}

	/**
	 * Read the file.
	 *
	 * @param string $csv Raw file contents.
	 * @return void
	 */
	private function read( string $csv ): void {
		if ( '' === trim( $csv ) ) {
			$this->problems[] = __( 'The file is empty.', 'oddeven-lead-routing-for-salesforce' );

			return;
		}

		if ( strlen( $csv ) > self::MAX_BYTES ) {
			$this->problems[] = __( 'The file is too large to be a mapping file.', 'oddeven-lead-routing-for-salesforce' );

			return;
		}

		// Strip a UTF-8 byte order mark, which Excel writes and which would otherwise
		// make the first column name unrecognisable for reasons nobody can see.
		$csv   = (string) preg_replace( '/^\xEF\xBB\xBF/', '', $csv );
		$lines = preg_split( '/\r\n|\r|\n/', $csv );

		if ( ! is_array( $lines ) || array() === $lines ) {
			$this->problems[] = __( 'The file could not be read as CSV.', 'oddeven-lead-routing-for-salesforce' );

			return;
		}

		$header = $this->read_header( array_shift( $lines ) );

		if ( array() === $header ) {
			return;
		}

		foreach ( $lines as $index => $line ) {
			if ( '' === trim( (string) $line ) ) {
				continue;
			}

			// Line numbers are one based and count the header, so they match what the
			// administrator sees in their spreadsheet.
			$this->read_row( (string) $line, $header, $index + 2 );
		}

		if ( array() === $this->feeds && array() === $this->problems ) {
			$this->problems[] = __( 'The file has a valid header but no mapping rows.', 'oddeven-lead-routing-for-salesforce' );
		}
	}

	/**
	 * Read and validate the header row.
	 *
	 * @param string|null $line Header line.
	 * @return array<string, int> Column name to position, empty when unusable.
	 */
	private function read_header( ?string $line ): array {
		$columns = str_getcsv( (string) $line );
		$header  = array();

		foreach ( $columns as $position => $name ) {
			$name = strtolower( trim( (string) $name ) );

			if ( '' !== $name ) {
				$header[ $name ] = (int) $position;
			}
		}

		$missing = array_diff( self::REQUIRED_COLUMNS, array_keys( $header ) );

		if ( array() !== $missing ) {
			$this->problems[] = sprintf(
				/* translators: 1: comma separated column names, 2: comma separated column names. */
				__( 'The header is missing these columns: %1$s. Expected: %2$s.', 'oddeven-lead-routing-for-salesforce' ),
				implode( ', ', $missing ),
				implode( ', ', array_merge( self::REQUIRED_COLUMNS, self::OPTIONAL_COLUMNS ) )
			);

			return array();
		}

		return $header;
	}

	/**
	 * Read one mapping row.
	 *
	 * @param string             $line   Raw line.
	 * @param array<string, int> $header Column positions.
	 * @param int                $number Line number as the administrator sees it.
	 * @return void
	 */
	private function read_row( string $line, array $header, int $number ): void {
		++$this->rows;

		if ( $this->rows > self::MAX_ROWS ) {
			$this->problems[] = sprintf(
				/* translators: %d: maximum number of rows. */
				__( 'The file has more than %d rows, which is more than a mapping file should contain.', 'oddeven-lead-routing-for-salesforce' ),
				self::MAX_ROWS
			);

			return;
		}

		$cells = str_getcsv( $line );
		$get   = static function ( string $column ) use ( $cells, $header ): string {
			$position = $header[ $column ] ?? null;

			return null !== $position && isset( $cells[ $position ] ) ? trim( (string) $cells[ $position ] ) : '';
		};

		$feed_name = $get( 'feed' );
		$target    = $get( 'salesforce_field' );
		$source    = strtolower( $get( 'source' ) );
		$value     = $get( 'value' );

		if ( '' === $feed_name ) {
			$this->problem( $number, __( 'no feed name, so this row cannot be attached to anything', 'oddeven-lead-routing-for-salesforce' ) );

			return;
		}

		if ( '' === $target ) {
			$this->problem( $number, __( 'no Salesforce field name', 'oddeven-lead-routing-for-salesforce' ) );

			return;
		}

		if ( ! in_array( $source, self::SOURCES, true ) ) {
			$this->problem(
				$number,
				sprintf(
					/* translators: 1: the value found, 2: comma separated list of valid values. */
					__( 'source is "%1$s", which is not one of: %2$s', 'oddeven-lead-routing-for-salesforce' ),
					$source,
					implode( ', ', self::SOURCES )
				)
			);

			return;
		}

		if ( '' === $value ) {
			// A blank value is the one case the feed editor discards silently, and it
			// must not be silent here: a blank in a file somebody typed is far more
			// likely to be an omission than an intention.
			$this->problem(
				$number,
				sprintf(
					/* translators: %s: Salesforce field name. */
					__( 'the value for "%s" is blank, so nothing would be sent for it', 'oddeven-lead-routing-for-salesforce' ),
					$target
				)
			);

			return;
		}

		$this->add_row( $feed_name, $target, $source, $value, $get, $number );
	}

	/**
	 * Attach a parsed row to its feed, checking the feed level columns agree.
	 *
	 * @param string   $feed_name Feed name.
	 * @param string   $target    Salesforce field.
	 * @param string   $source    Mapping source.
	 * @param string   $value     Mapping value.
	 * @param callable $get       Column reader for this row.
	 * @param int      $number    Line number.
	 * @return void
	 */
	private function add_row( string $feed_name, string $target, string $source, string $value, callable $get, int $number ): void {
		$definition = array(
			'name'                   => $feed_name,
			'source'                 => $get( 'form_plugin' ),
			'source_form_id'         => $get( 'form_id' ),
			'connection_external_id' => $get( 'connection' ),
			'transport'              => '' !== $get( 'transport' ) ? $get( 'transport' ) : Feed::TRANSPORT_REST,
			'sobject'                => $get( 'sobject' ),
			'org_id'                 => $get( 'org_id' ),
		);

		if ( ! isset( $this->feeds[ $feed_name ] ) ) {
			$this->feeds[ $feed_name ] = $definition + array(
				'mapping' => array(),
				'lines'   => array(),
			);
		}

		// Repeated feed level columns must agree. Picking the first and ignoring the
		// rest would import a feed nobody described.
		foreach ( $definition as $column => $expected ) {
			$existing = $this->feeds[ $feed_name ][ $column ] ?? '';

			if ( (string) $existing !== (string) $expected ) {
				$this->problem(
					$number,
					sprintf(
						/* translators: 1: column name, 2: feed name, 3: earlier value, 4: value on this row. */
						__( '%1$s for feed "%2$s" is "%3$s" on an earlier row but "%4$s" here. Every row of a feed must repeat the same feed details.', 'oddeven-lead-routing-for-salesforce' ),
						$column,
						$feed_name,
						(string) $existing,
						(string) $expected
					)
				);

				return;
			}
		}

		if ( isset( $this->feeds[ $feed_name ]['mapping'][ $target ] ) ) {
			$this->problem(
				$number,
				sprintf(
					/* translators: 1: Salesforce field name, 2: earlier line number. */
					__( '"%1$s" is already mapped on line %2$d. One Salesforce field cannot take two values.', 'oddeven-lead-routing-for-salesforce' ),
					$target,
					(int) $this->feeds[ $feed_name ]['lines'][ $target ]
				)
			);

			return;
		}

		$this->feeds[ $feed_name ]['mapping'][ $target ] = array(
			'source' => $source,
			'value'  => $value,
		);

		$this->feeds[ $feed_name ]['lines'][ $target ] = $number;
	}

	/**
	 * Record a problem against a line.
	 *
	 * @param int    $number Line number.
	 * @param string $detail What is wrong.
	 * @return void
	 */
	private function problem( int $number, string $detail ): void {
		$this->problems[] = sprintf(
			/* translators: 1: line number, 2: description of the problem. */
			__( 'Line %1$d: %2$s.', 'oddeven-lead-routing-for-salesforce' ),
			$number,
			$detail
		);
	}
}

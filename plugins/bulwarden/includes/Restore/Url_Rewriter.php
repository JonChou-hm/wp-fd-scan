<?php
/**
 * Serialization-safe search-and-replace across the whole database.
 *
 * Used after a restore to rewrite the backup's site URL, admin URL and
 * filesystem path to this install's current ones, without corrupting
 * PHP-serialized data (widgets, options, meta). Each cell is walked recursively:
 * serialized strings are unserialized, replaced, and re-serialized so their
 * length prefixes stay correct.
 *
 * Four properties worth stating, because each replaced something that was wrong:
 *
 * - **Rows cannot be skipped.** Paging with `LIMIT … OFFSET …` and no `ORDER BY`
 *   gives no ordering guarantee, so rows could be missed between batches — and a
 *   missed row is a URL still pointing at the old domain while the restore report
 *   says the rewrite succeeded. Tables with a single integer primary key are now
 *   paged `WHERE pk > last ORDER BY pk`, the same keyset cursor
 *   `Backup\Database_Dumper` uses and for the same reason; everything else at
 *   least gets a deterministic `ORDER BY`.
 *
 * - **Nothing can recurse for ever.** Serialized data can contain circular
 *   references, and a naive walk of one exhausts the stack and takes the restore
 *   down with it. Depth is capped, and a cell that hits the cap is left exactly
 *   as it was and counted.
 *
 * - **A cell that cannot be transformed is left alone, not half-written.** A
 *   value the rewrite cannot read back cleanly is returned untouched and
 *   counted, rather than written back mangled.
 *
 * - **Stored data never becomes a live object.** The cells are whatever the
 *   backup held, comment text and form entries included, so a serialized
 *   object in one is attacker-shaped input: unserializing it with classes
 *   allowed runs `__wakeup()`/`__unserialize()`/`__destruct()` of whatever
 *   class it names. Serialized values are therefore rewritten *as text*
 *   (rewrite_serialized()): only string values change, each `s:N:` length is
 *   recomputed in bytes, and everything else — class names, property names
 *   with their NUL-byte visibility prefixes, references, enums, the opaque
 *   payload of a `C:` object — is copied byte for byte. The result must
 *   unserialize with `allowed_classes => false` or the cell is refused. This
 *   also keeps widgets, transients and plugin settings objects rewritable,
 *   which an unserialize/serialize round trip could not do safely.
 *
 * - **`wp_posts.guid` is never rewritten.** It looks like a URL and is not one:
 *   it is a permanent post identifier that feed readers use to decide whether
 *   they have already seen an item. Rewriting it re-publishes every post on the
 *   site to every subscriber.
 *
 * @package JGMaintenance
 */

namespace JGMaintenance\Restore;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- a whole-database serialization-safe rewrite is inherently a set of direct, uncacheable queries (SHOW TABLES / SHOW COLUMNS / SELECT * / UPDATE); this rule is already excluded project-wide in phpcs.xml.dist.
// phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter -- table identifiers can't be bound via $wpdb->prepare(); $quoted is backtick-escaped (str_replace('`','``', $table)) and $table is sourced from this site's own SHOW TABLES, never from user input.

/**
 * Recursive, serialization-aware search/replace over all tables.
 */
class Url_Rewriter {

	/** Rows per batch. */
	const BATCH = 500;

	/**
	 * How deep the walk may descend before it gives up on a cell.
	 *
	 * A circular reference in serialized data is otherwise unbounded. Ordinary
	 * WordPress data — widget trees, theme mods, WooCommerce settings — is an
	 * order of magnitude shallower than this, so the cap is only ever reached by
	 * data that is pathological.
	 */
	const MAX_DEPTH = 30;

	/**
	 * Most LIKE conditions in the row prefilter before it is abandoned as its own
	 * kind of slow.
	 */
	const MAX_PREFILTER = 24;

	/**
	 * Columns never rewritten, keyed by unprefixed table name.
	 *
	 * Unprefixed because the prefix is whatever this install uses.
	 *
	 * @return array
	 */
	public static function skipped_columns() {
		return array(
			'posts' => array( 'guid' ),
		);
	}

	/**
	 * Replace every occurrence of $from with $to across all tables.
	 *
	 * Kept for the single-pair callers (and the standalone tests); the restore
	 * itself uses replace_pairs().
	 *
	 * @param string $from Search string (e.g. old home URL).
	 * @param string $to   Replacement string (e.g. new home URL).
	 * @return array{tables:int,cells:int} Counts of tables scanned and cells changed.
	 */
	public static function replace( $from, $to ) {
		$report = self::replace_pairs( array( array( $from, $to ) ) );
		return array(
			'tables' => $report['tables'],
			'cells'  => $report['cells'],
		);
	}

	/**
	 * Apply several search/replace pairs in one pass over the database.
	 *
	 * One pass rather than one per pair, because each pass is a full table walk.
	 * Pairs are applied longest-needle-first so that a more specific URL wins
	 * over a less specific one that is its prefix: rewriting `https://old.test`
	 * before `https://old.test/wp` would leave the second unmatched, and the
	 * site's admin URL pointing at a domain it no longer owns.
	 *
	 * @param array $pairs Array of array( $from, $to ).
	 * @param array $opts  {
	 *     Rewrite options.
	 *
	 *     @type array    $cursor       Resumption state from a previous return.
	 *     @type callable $should_pause Returns true when this tick is out of time.
	 *     @type callable $on_progress  Called with ( array $cursor, array $stats ).
	 *     @type callable $log          Called with one line of plain text.
	 * }
	 * @return array The report, including `done` and `cursor`.
	 */
	public static function replace_pairs( array $pairs, array $opts = array() ) {
		global $wpdb;

		$should_pause = isset( $opts['should_pause'] ) && is_callable( $opts['should_pause'] ) ? $opts['should_pause'] : null;
		$on_progress  = isset( $opts['on_progress'] ) && is_callable( $opts['on_progress'] ) ? $opts['on_progress'] : null;
		$log          = isset( $opts['log'] ) && is_callable( $opts['log'] ) ? $opts['log'] : null;

		$pairs = self::prepare_pairs( $pairs );
		$state = self::restore_state( isset( $opts['cursor'] ) && is_array( $opts['cursor'] ) ? $opts['cursor'] : array(), $pairs );

		if ( empty( $pairs ) ) {
			$state['done'] = true;
			return self::report( $state, true );
		}

		// Snapshotted on the first tick so a table created midway through cannot
		// shift the cursor's meaning.
		if ( empty( $state['tables'] ) ) {
			$state['tables'] = array_values( (array) $wpdb->get_col( 'SHOW TABLES' ) );
		}

		$total = count( $state['tables'] );

		for ( ; $state['table_index'] < $total; $state['table_index']++ ) {
			$table = (string) $state['tables'][ $state['table_index'] ];

			$finished = self::replace_in_table( $table, $pairs, $state, $should_pause, $on_progress, $log );
			if ( false === $finished ) {
				return self::report( $state, false );
			}

			// Fresh row cursor for the next table.
			$state['row_cursor'] = null;
			$state['row_offset'] = 0;
			if ( null === $finished ) {
				// A read the database refused. Not "nothing to rewrite": the
				// rows past the failure were never looked at and may still
				// name the old address, so the table is counted as failed
				// (and as one value left as it was, which is what an older hub
				// reads), never as walked.
				++$state['tables_failed'];
				++$state['cells_failed'];
				if ( $log ) {
					call_user_func( $log, sprintf( 'URL rewrite: could not read %s (%s); its remaining rows were left as they were.', $table, (string) $wpdb->last_error ) );
				}
				continue;
			}
			++$state['tables_scanned'];
		}

		if ( $log ) {
			call_user_func(
				$log,
				sprintf(
					'URL rewrite finished: %d tables, %d cells changed, %d cells left untouched, %d tables could not be read.',
					$state['tables_scanned'],
					$state['cells'],
					$state['cells_failed'],
					$state['tables_failed']
				)
			);
		}

		return self::report( $state, true );
	}

	/**
	 * Normalise, filter and order the pairs.
	 *
	 * @param array $pairs Raw pairs.
	 * @return array
	 */
	private static function prepare_pairs( array $pairs ) {
		$out  = array();
		$seen = array();
		foreach ( $pairs as $pair ) {
			if ( ! is_array( $pair ) || count( $pair ) < 2 ) {
				continue;
			}
			$from = (string) $pair[0];
			$to   = (string) $pair[1];
			$key  = isset( $pair[2] ) ? (string) $pair[2] : $from;
			if ( '' === $from || $from === $to ) {
				continue;
			}
			// One pair per search string. The home and WordPress addresses are
			// usually the same, and the same pair twice was applied twice; the
			// first one named wins (the caller lists the home address first).
			if ( isset( $seen[ $from ] ) ) {
				continue;
			}
			$seen[ $from ] = true;
			$out[]         = array(
				'from' => $from,
				'to'   => $to,
				'key'  => $key,
			);
		}

		// Longest needle first: see replace_pairs()'s docblock.
		usort(
			$out,
			static function ( $a, $b ) {
				return strlen( $b['from'] ) - strlen( $a['from'] );
			}
		);

		return $out;
	}

	/**
	 * Replace within a single table, keyed by its primary key.
	 *
	 * @param string        $table        Table name.
	 * @param array         $pairs        Prepared pairs.
	 * @param array         $state        State, by reference.
	 * @param callable|null $should_pause Pause predicate.
	 * @param callable|null $on_progress  Progress callback.
	 * @param callable|null $log          Logger.
	 * @return bool|null True when the table was finished; false when the tick
	 *                   paused; null when a read failed (the rest of the table
	 *                   was not looked at).
	 */
	private static function replace_in_table( $table, array $pairs, array &$state, $should_pause, $on_progress, $log ) {
		global $wpdb;

		$quoted           = self::quote( $table );
		$wpdb->last_error = '';
		$columns          = $wpdb->get_results( "SHOW COLUMNS FROM $quoted", ARRAY_A ); // phpcs:ignore WordPress.DB
		if ( ! $columns ) {
			return '' !== (string) $wpdb->last_error ? null : true;
		}

		$pk      = array();
		$types   = array();
		$textish = array();
		foreach ( $columns as $col ) {
			$field           = (string) $col['Field'];
			$types[ $field ] = strtolower( (string) $col['Type'] );
			if ( 'PRI' === $col['Key'] ) {
				$pk[] = $field;
			}
			if ( preg_match( '/char|text|blob|json|enum|set/', $types[ $field ] ) ) {
				$textish[] = $field;
			}
		}

		// Without a primary key we can't safely target a row for UPDATE.
		if ( empty( $pk ) ) {
			return true;
		}

		$skip = self::skip_list_for( $table );

		// Keyset pagination needs a single integer primary key. Anything else
		// keeps offset paging, but with a deterministic ORDER BY so the pages at
		// least partition the table.
		$keyset_pk = ( 1 === count( $pk ) && preg_match( '/^(tiny|small|medium|big)?int/', $types[ $pk[0] ] ) )
			? $pk[0]
			: null;

		$order = array();
		foreach ( $pk as $key ) {
			$order[] = self::quote( $key );
		}
		$order_by = ' ORDER BY ' . implode( ', ', $order );

		// The prefilter rides the keyset path only. On the offset path it would
		// be a way to skip rows: a row we have just fixed drops out of the
		// filtered set, so the next page's OFFSET lands that much further into
		// what is left. Paging the whole table by primary key instead is slower
		// and cannot miss anything.
		$prefilter = ( null !== $keyset_pk ) ? self::prefilter( $pairs, $textish ) : '';

		while ( true ) {
			if ( null !== $keyset_pk ) {
				$where = $prefilter;
				if ( null !== $state['row_cursor'] ) {
					// Interpolated, not bound: `%s` would compare an integer
					// column against a string literal, and the resulting
					// conversion costs exactly the index scan this cursor exists
					// to get. Validated as a decimal integer instead — the value
					// is a primary key this class read back itself, and is kept
					// as a string because BIGINT UNSIGNED exceeds PHP_INT_MAX.
					$cursor = preg_match( '/^-?\d+$/', (string) $state['row_cursor'] ) ? (string) $state['row_cursor'] : '0';
					$clause = self::quote( $keyset_pk ) . ' > ' . $cursor;
					$where  = '' === $where ? ' WHERE ' . $clause : $where . ' AND ' . $clause;
				}
				$sql = "SELECT * FROM $quoted" . $where . ' ORDER BY ' . self::quote( $keyset_pk ) . ' LIMIT ' . self::BATCH;
			} else {
				$sql = "SELECT * FROM $quoted" . $order_by . ' LIMIT ' . self::BATCH . ' OFFSET ' . (int) $state['row_offset'];
			}

			$wpdb->last_error = '';
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$rows = $wpdb->get_results( $sql, ARRAY_A );
			// get_results() answers null on an error and an empty array for an
			// empty page; only the second means the table is finished.
			if ( '' !== (string) $wpdb->last_error || ! is_array( $rows ) ) {
				return null;
			}
			if ( empty( $rows ) ) {
				return true;
			}

			foreach ( $rows as $row ) {
				if ( null !== $keyset_pk ) {
					$state['row_cursor'] = (string) $row[ $keyset_pk ];
				}

				$updates = array();
				foreach ( $row as $column => $value ) {
					if ( null === $value || in_array( $column, $pk, true ) || in_array( $column, $skip, true ) ) {
						continue;
					}
					$new = self::transform( $value, $pairs, $state );
					if ( $new !== $value ) {
						$updates[ $column ] = $new;
					}
				}

				if ( $updates ) {
					$where_pk = array();
					foreach ( $pk as $key ) {
						$where_pk[ $key ] = $row[ $key ];
					}
					// `false` is a refused write (a column too narrow for the new
					// address, a strict-mode error); those cells still hold the
					// old domain and are counted as such, not as rewritten.
					if ( false === $wpdb->update( $table, $updates, $where_pk ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
						$state['cells_failed'] += count( $updates );
					} else {
						$state['cells'] += count( $updates );
					}
				}
			}

			if ( null === $keyset_pk ) {
				$state['row_offset'] += self::BATCH;
			}

			if ( $on_progress ) {
				call_user_func( $on_progress, $state, self::stats( $state ) );
			}
			if ( $should_pause && call_user_func( $should_pause ) ) {
				if ( $log ) {
					call_user_func( $log, sprintf( 'URL rewrite: pausing inside %s after %d cells; will resume.', $table, $state['cells'] ) );
				}
				return false;
			}

			if ( count( $rows ) < self::BATCH ) {
				return true;
			}
		}
	}

	/**
	 * A `WHERE` clause that skips rows no needle can appear in.
	 *
	 * Purely an optimisation, and a large one: on a 400,000-row postmeta table
	 * the difference is minutes against seconds, which matters because the
	 * rewrite shares its tick budget with everything else. It can only ever
	 * *widen* the candidate set relative to what the walk would match — LIKE on a
	 * non-binary collation is case-insensitive, and every needle form the walk
	 * looks for has a condition here.
	 *
	 * @param array $pairs   Prepared pairs.
	 * @param array $columns Candidate (text-ish) column names.
	 * @return string Empty string when no useful prefilter can be built.
	 */
	private static function prefilter( array $pairs, array $columns ) {
		global $wpdb;

		if ( empty( $columns ) ) {
			return '';
		}

		$needles = array();
		foreach ( $pairs as $pair ) {
			foreach ( self::needle_forms( $pair['from'] ) as $form ) {
				$needles[ $form ] = true;
			}
		}
		$needles = array_keys( $needles );

		if ( count( $needles ) * count( $columns ) > self::MAX_PREFILTER ) {
			return '';
		}

		$conditions = array();
		foreach ( $columns as $column ) {
			foreach ( $needles as $needle ) {
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- the only interpolated part is a column identifier, which prepare() cannot bind; it is backtick-escaped by quote() and sourced from this table's own SHOW COLUMNS. The needle itself is bound.
				$conditions[] = $wpdb->prepare( self::quote( $column ) . ' LIKE %s', '%' . $wpdb->esc_like( $needle ) . '%' );
			}
		}

		return empty( $conditions ) ? '' : ' WHERE (' . implode( ' OR ', $conditions ) . ')';
	}

	/**
	 * Columns not to touch in this table.
	 *
	 * @param string $table Full (prefixed) table name.
	 * @return array
	 */
	private static function skip_list_for( $table ) {
		global $wpdb;

		$prefix     = (string) $wpdb->prefix;
		$unprefixed = ( '' !== $prefix && 0 === strpos( $table, $prefix ) ) ? substr( $table, strlen( $prefix ) ) : $table;

		// Multisite's per-site tables are `wp_2_posts`; the column rule is the
		// same for every one of them.
		$unprefixed = preg_replace( '/^\d+_/', '', $unprefixed );

		$map = self::skipped_columns();
		return isset( $map[ $unprefixed ] ) ? $map[ $unprefixed ] : array();
	}

	/**
	 * Apply every pair to one cell, guarding against the values that cannot
	 * survive the round trip.
	 *
	 * @param mixed $value Cell value.
	 * @param array $pairs Prepared pairs.
	 * @param array $state State, by reference (counters).
	 * @return mixed The new value, or the original when it must be left alone.
	 */
	private static function transform( $value, array $pairs, array &$state ) {
		try {
			$new = self::recursive_replace( $value, $pairs, 0 );
			if ( null === $new ) {
				// The walk refused this cell (see recursive_replace).
				++$state['cells_failed'];
				return $value;
			}
			return $new;
		} catch ( \Throwable $e ) {
			// Nothing in the walk is expected to throw; if anything does,
			// leaving the cell exactly as it was is always safe and writing a
			// partially transformed value is not.
			++$state['cells_failed'];
			return $value;
		}
	}

	/**
	 * Replace inside a value, descending into serialized data and arrays.
	 *
	 * Returns `null` to mean "refuse this cell" — distinguishable from a legitimate
	 * null cell value, which never reaches here (the caller skips nulls).
	 *
	 * @param mixed $data  Value to process.
	 * @param array $pairs Prepared pairs.
	 * @param int   $depth Current depth.
	 * @return mixed
	 */
	public static function recursive_replace( $data, array $pairs, $depth = 0 ) {
		if ( $depth > self::MAX_DEPTH ) {
			// Circular reference, or data pathological enough to be
			// indistinguishable from one.
			return null;
		}

		if ( is_string( $data ) && is_serialized( $data ) ) {
			// False = not serialization after all (text that merely starts
			// like it): it falls through to the plain-string replace, as it
			// always did. Null = refuse the cell.
			$rewritten = self::rewrite_serialized( $data, $pairs, $depth );
			if ( false !== $rewritten ) {
				return $rewritten;
			}
		}

		if ( is_array( $data ) ) {
			$out = array();
			foreach ( $data as $key => $value ) {
				$replaced = self::recursive_replace( $value, $pairs, $depth + 1 );
				if ( null === $replaced && null !== $value ) {
					return null;
				}
				$out[ $key ] = $replaced;
			}
			return $out;
		}

		if ( is_object( $data ) ) {
			// Cells are strings and serialized objects are rewritten as text,
			// so a live object never reaches here from the table walk. Anything
			// else that hands one in gets a refusal, never a clone.
			return null;
		}

		if ( is_string( $data ) ) {
			return self::replace_in_string( $data, $pairs );
		}

		return $data;
	}

	/**
	 * Rewrite a serialized value as text, without unserializing it.
	 *
	 * Only string *values* change (array keys and property names never do, as
	 * before); each is rewritten through recursive_replace(), so a serialized
	 * value or JSON inside a string is handled too, and its `s:N:` prefix is
	 * recomputed in bytes. Every other token is copied byte for byte, so
	 * reference indexes (`r:`/`R:`) keep pointing where they did. `S:` (escaped
	 * strings) is refused rather than guessed at.
	 *
	 * @param string $data  Serialized value.
	 * @param array  $pairs Prepared pairs.
	 * @param int    $depth Current depth.
	 * @return string|null|false The new value; null to refuse the cell; false
	 *                           when $data is not serialization this reads.
	 */
	private static function rewrite_serialized( $data, array $pairs, $depth ) {
		$pos     = 0;
		$changed = false;
		$out     = self::serialized_token( $data, $pos, $pairs, $depth, false, $changed );
		if ( false === $out || null === $out ) {
			return $out;
		}
		// unserialize() ignores what follows the value; only whitespace is
		// accepted here, and kept.
		$tail = (string) substr( $data, $pos );
		if ( '' !== trim( $tail ) ) {
			return false;
		}
		if ( ! $changed ) {
			return $data;
		}

		$out .= $tail;

		// The check that the text rewrite produced valid serialization. No class
		// is instantiated: objects come back as __PHP_Incomplete_Class.
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize
		$check = @unserialize( $out, array( 'allowed_classes' => false ) );
		if ( false === $check && 'b:0;' !== trim( $out ) ) {
			return null;
		}
		return $out;
	}

	/**
	 * Read one serialized token at $pos and return its (rewritten) text.
	 *
	 * @param string $s       Serialized text.
	 * @param int    $pos     Offset, advanced past the token.
	 * @param array  $pairs   Prepared pairs.
	 * @param int    $depth   Current depth.
	 * @param bool   $is_key  Whether this is an array key / property name.
	 * @param bool   $changed Set when a string value changed.
	 * @return string|null|false Text; null = refuse the cell; false = unreadable.
	 */
	private static function serialized_token( $s, &$pos, array $pairs, $depth, $is_key, &$changed ) {
		if ( $depth > self::MAX_DEPTH ) {
			return null;
		}

		$type = isset( $s[ $pos ] ) ? $s[ $pos ] : '';
		if ( $is_key && 'i' !== $type && 's' !== $type ) {
			return false;
		}

		switch ( $type ) {
			case 'N':
				return self::serialized_match( '/\GN;/', $s, $pos );

			case 'b':
				return self::serialized_match( '/\Gb:[01];/', $s, $pos );

			case 'i':
				return self::serialized_match( '/\Gi:[+-]?\d+;/', $s, $pos );

			case 'd':
				return self::serialized_match( '/\Gd:(?:[+-]?(?:\d+\.?\d*|\.\d+)(?:[eE][+-]?\d+)?|-?INF|NAN);/', $s, $pos );

			case 'r':
			case 'R':
				return self::serialized_match( '/\G[rR]:\d+;/', $s, $pos );

			case 'E':
				// An enum case, `E:<len>:"Class:Case";`: copied as it is.
				$head = self::serialized_match( '/\GE:(\d+):"/', $s, $pos, $m );
				if ( false === $head ) {
					return false;
				}
				$name = self::serialized_bytes( $s, $pos, (int) $m[1], '";' );
				return false === $name ? false : $head . $name . '";';

			case 's':
				$head = self::serialized_match( '/\Gs:(\d+):"/', $s, $pos, $m );
				if ( false === $head ) {
					return false;
				}
				$value = self::serialized_bytes( $s, $pos, (int) $m[1], '";' );
				if ( false === $value ) {
					return false;
				}
				if ( $is_key ) {
					// Property names carry NUL-byte visibility prefixes; never
					// rewritten, copied whole.
					return $head . $value . '";';
				}
				$new = self::recursive_replace( $value, $pairs, $depth + 1 );
				if ( null === $new || ! is_string( $new ) ) {
					return null;
				}
				if ( $new !== $value ) {
					$changed = true;
				}
				return 's:' . strlen( $new ) . ':"' . $new . '";';

			case 'C':
				// A custom-serialized object: its payload is the class's own
				// format, so it is copied untouched, whatever it holds.
				$head = self::serialized_match( '/\GC:(\d+):"/', $s, $pos, $m );
				if ( false === $head ) {
					return false;
				}
				$name = self::serialized_bytes( $s, $pos, (int) $m[1], '":' );
				if ( false === $name ) {
					return false;
				}
				$size = self::serialized_match( '/\G(\d+):\{/', $s, $pos, $m );
				if ( false === $size ) {
					return false;
				}
				$body = self::serialized_bytes( $s, $pos, (int) $m[1], '}' );
				return false === $body ? false : $head . $name . '":' . $size . $body . '}';

			case 'a':
			case 'O':
				if ( 'a' === $type ) {
					$head = self::serialized_match( '/\Ga:(\d+):\{/', $s, $pos, $m );
					if ( false === $head ) {
						return false;
					}
				} else {
					$head = self::serialized_match( '/\GO:(\d+):"/', $s, $pos, $m );
					if ( false === $head ) {
						return false;
					}
					$name = self::serialized_bytes( $s, $pos, (int) $m[1], '":' );
					if ( false === $name ) {
						return false;
					}
					$count = self::serialized_match( '/\G(\d+):\{/', $s, $pos, $m );
					if ( false === $count ) {
						return false;
					}
					$head .= $name . '":' . $count;
				}

				$out     = $head;
				$members = (int) $m[1];
				for ( $i = 0; $i < $members; $i++ ) {
					$key = self::serialized_token( $s, $pos, $pairs, $depth + 1, true, $changed );
					if ( ! is_string( $key ) ) {
						return $key;
					}
					// A refusal ends the walk where it stands: the cell is left
					// as it was, whatever follows.
					$value = self::serialized_token( $s, $pos, $pairs, $depth + 1, false, $changed );
					if ( ! is_string( $value ) ) {
						return $value;
					}
					$out .= $key . $value;
				}
				if ( ! isset( $s[ $pos ] ) || '}' !== $s[ $pos ] ) {
					return false;
				}
				++$pos;
				return $out . '}';

			default:
				// `S:` (escaped binary strings) and anything unknown.
				return 'S' === $type ? null : false;
		}
	}

	/**
	 * Match an anchored pattern at $pos and advance past it.
	 *
	 * @param string     $pattern Pattern starting with `\G`.
	 * @param string     $s       Serialized text.
	 * @param int        $pos     Offset, advanced on a match.
	 * @param array|null $m       Captures.
	 * @return string|false The matched text.
	 */
	private static function serialized_match( $pattern, $s, &$pos, &$m = null ) {
		if ( ! preg_match( $pattern, $s, $m, 0, $pos ) ) {
			return false;
		}
		$pos += strlen( $m[0] );
		return $m[0];
	}

	/**
	 * Take exactly $length bytes at $pos, which must be followed by $close.
	 *
	 * @param string $s      Serialized text.
	 * @param int    $pos    Offset, advanced past the bytes and $close.
	 * @param int    $length Byte count from the length prefix.
	 * @param string $close  Text that must follow.
	 * @return string|false The bytes.
	 */
	private static function serialized_bytes( $s, &$pos, $length, $close ) {
		if ( $pos + $length + strlen( $close ) > strlen( $s ) || substr( $s, $pos + $length, strlen( $close ) ) !== $close ) {
			return false;
		}
		$bytes = (string) substr( $s, $pos, $length );
		$pos  += $length + strlen( $close );
		return $bytes;
	}

	/**
	 * Apply every pair's needles to a plain string.
	 *
	 * @param string $data  Subject.
	 * @param array  $pairs Prepared pairs.
	 * @return string
	 */
	private static function replace_in_string( $data, array $pairs ) {
		$map = self::replacement_map( $pairs );
		if ( empty( $map ) || '' === $data ) {
			return $data;
		}
		return strtr( $data, $map );
	}

	/**
	 * Every needle of every pair, with its replacement, for one simultaneous pass.
	 *
	 * **One pass over the subject, never one per pair.** Applying the pairs one
	 * after another lets a later pair match the text an earlier one just wrote:
	 * with the home and WordPress addresses the same (two identical pairs) and a
	 * new address that contains the old one (`https://example.com` →
	 * `https://example.com/staging`), every address in the database came out as
	 * `…/staging/staging`, lengths recomputed, reported as a success. `strtr()`
	 * replaces all needles at once, takes the longest match at each position
	 * (the more specific address wins over its prefix), and never looks at
	 * replaced text again.
	 *
	 * **Idempotent where the replacement contains its own search string.** The
	 * table walk saves its cursor once per batch, so a tick killed mid-batch
	 * walks rows it has already rewritten. For each such replacement the map
	 * also carries the replacement *to itself*: an occurrence of the old address
	 * that is already part of the new one is the longer match at that position,
	 * so it is copied as it stands instead of being rewritten again. A pair
	 * whose replacement does not contain its search string needs no guard — a
	 * second pass finds nothing to match.
	 *
	 * Real needles win a key clash with a guard (a pair's search string is never
	 * shadowed), and the first pair to name a needle keeps it.
	 *
	 * @param array $pairs Prepared pairs.
	 * @return array<string,string> Needle => replacement.
	 */
	private static function replacement_map( array $pairs ) {
		$map    = array();
		$guards = array();
		foreach ( $pairs as $pair ) {
			list( $search, $replace ) = self::needles( $pair['from'], $pair['to'] );
			foreach ( $search as $i => $needle ) {
				if ( '' === $needle || isset( $map[ $needle ] ) ) {
					continue;
				}
				$map[ $needle ] = $replace[ $i ];
				if ( $replace[ $i ] !== $needle && false !== strpos( $replace[ $i ], $needle ) ) {
					$guards[ $replace[ $i ] ] = $replace[ $i ];
				}
			}
		}
		foreach ( $guards as $text => $same ) {
			if ( ! isset( $map[ $text ] ) ) {
				$map[ $text ] = $same;
			}
		}
		return $map;
	}

	/**
	 * The needle/replacement pair for one rewrite: the URL as written, plus its
	 * JSON-escaped form.
	 *
	 * A page builder (Elementor, Divi, anything that keeps a layout as JSON)
	 * stores that layout as a JSON *string* in post meta, and `wp_json_encode()`
	 * escapes every forward slash — so the URL sitting in there reads
	 * `https:\/\/old.example`, and a search for `https://old.example` walks
	 * straight past it. Rewriting one form and not the other is worse than not
	 * rewriting at all: the pages a visitor sees still point at the domain the
	 * site was copied from, while every number in the restore report says the
	 * rewrite succeeded.
	 *
	 * Both forms go into the one simultaneous replacement of
	 * replacement_map(), so neither can match what the other wrote. A URL with
	 * no slash in it has only one form, and no second identical needle is added.
	 *
	 * The two lists are built together and returned together, index for index,
	 * so a needle can never end up without its replacement (and be replaced by
	 * the empty string, silently deleting a site's content).
	 *
	 * This is deliberately narrower than decoding the JSON, replacing inside it
	 * and re-encoding: that rewrites the whole value's byte representation even
	 * where nothing matched, and a restore should change as little as it can.
	 *
	 * @param string $from Search string.
	 * @param string $to   Replacement.
	 * @return array{0:array<int,string>,1:array<int,string>} Needles and their replacements.
	 */
	private static function needles( $from, $to ) {
		$search  = array( $from );
		$replace = array( $to );

		$escaped = str_replace( '/', '\\/', $from );
		if ( $escaped !== $from ) {
			$search[]  = $escaped;
			$replace[] = str_replace( '/', '\\/', $to );
		}

		return array( $search, $replace );
	}

	/**
	 * Just the needle forms for one search string (used by the SQL prefilter).
	 *
	 * @param string $from Search string.
	 * @return array
	 */
	private static function needle_forms( $from ) {
		list( $search ) = self::needles( $from, $from . 'x' );
		return $search;
	}

	/**
	 * Backtick-quote an identifier.
	 *
	 * @param string $name Identifier.
	 * @return string
	 */
	private static function quote( $name ) {
		return '`' . str_replace( '`', '``', (string) $name ) . '`';
	}

	/**
	 * Fresh or resumed internal state.
	 *
	 * @param array $cursor Cursor from a previous return.
	 * @param array $pairs  Prepared pairs.
	 * @return array
	 */
	private static function restore_state( array $cursor, array $pairs ) {
		$state = array(
			'tables'         => array(),
			'table_index'    => 0,
			'tables_scanned' => 0,
			'row_cursor'     => null,
			'row_offset'     => 0,
			'cells'          => 0,
			'cells_failed'   => 0,
			'tables_failed'  => 0,
			'pairs'          => count( $pairs ),
		);

		foreach ( array( 'table_index', 'tables_scanned', 'row_offset', 'cells', 'cells_failed', 'tables_failed' ) as $key ) {
			if ( isset( $cursor[ $key ] ) ) {
				$state[ $key ] = (int) $cursor[ $key ];
			}
		}
		if ( isset( $cursor['tables'] ) && is_array( $cursor['tables'] ) ) {
			$state['tables'] = $cursor['tables'];
		}
		if ( isset( $cursor['row_cursor'] ) && null !== $cursor['row_cursor'] ) {
			$state['row_cursor'] = (string) $cursor['row_cursor'];
		}

		return $state;
	}

	/**
	 * Progress figures for the caller's log/UI.
	 *
	 * @param array $state State.
	 * @return array
	 */
	private static function stats( array $state ) {
		return array(
			'tables' => $state['tables_scanned'],
			'cells'  => $state['cells'],
			'of'     => count( $state['tables'] ),
		);
	}

	/**
	 * The report handed back to Restore_Manager.
	 *
	 * @param array $state State.
	 * @param bool  $done  Whether every table was walked.
	 * @return array
	 */
	private static function report( array $state, $done ) {
		return array(
			'done'          => (bool) $done,
			'cursor'        => $state,
			'tables'        => $state['tables_scanned'],
			'cells'         => $state['cells'],
			'cells_failed'  => $state['cells_failed'],
			// Tables a read failed in (additive; also counted in cells_failed).
			'tables_failed' => $state['tables_failed'],
			'pairs'         => $state['pairs'],
		);
	}
}

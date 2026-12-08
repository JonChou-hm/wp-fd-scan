<?php
/**
 * Coalesced source updates, written to readable and building generations.
 *
 * @package SafeMediaCleaner
 */

namespace SafeMediaCleaner\Scan;

use SafeMediaCleaner\Scan_Runner;
use SafeMediaCleaner\Installer;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/** Incremental service. */
final class Incremental {
	/** Initialized request-owned queues; no extra database reads on page loads.
	 *
	 * @var array
	 */
	private static $instances = array();

	/** Flush known buffered source changes before an explicit retirement fence. */
	public static function flush_pending(): void {
		foreach ( self::$instances as $instance ) {
			$instance->flush(); }
	}

	/**
	 * Coalesced incremental work.
	 *
	 * @var array
	 */
	private $queue = array();
	/**
	 * * Register deferred incremental source hooks.
	 */
	public function init(): void {
		self::$instances[ spl_object_hash( $this ) ] = $this;
		add_action( 'save_post', array( $this, 'post' ), 10, 1 );
		add_action( 'wp_after_insert_post', array( $this, 'post' ), 10, 1 );
		add_action( 'deleted_post', array( $this, 'post' ), 10, 1 );
		add_action( 'before_delete_post', array( $this, 'post' ), 10, 1 );
		add_action(
			'post_updated',
			function ( $id, $after, $before ) {
				if ( in_array( $before->post_type, array( 'acf-field', 'acf-field-group' ), true ) ) {
					$this->acf_definition_changed();
				}
			},
			10,
			3
		);
		foreach ( array( 'added', 'updated', 'deleted' ) as $event ) {
			foreach ( array( 'post', 'term', 'user' ) as $kind ) {
				add_action(
					$event . '_' . $kind . '_meta',
					function ( $meta_id, $id, $key = '' ) use ( $kind ) {
						// Editor locks and bookkeeping change constantly and never hold media.
						if ( ! preg_match( '/^(?:_edit_lock|_edit_last|_wp_old_slug|_wp_old_date|_safe_media_cleaner_|_oembed_|_encloseme|_pingme|session_tokens|_transient_)/', (string) $key ) ) {
							$this->enqueue( $kind . 's', $id );
						}
					},
					10,
					3
				);
			}
			add_action(
				$event . '_option',
				function ( $name ) {
					// Option hooks retain their existing editing-context scope. Visitor
					// deferral covers post, term, user and attachment source changes.
					if ( self::editing_context() && Database_Scanner::option_allowed( $name ) ) {
						$this->enqueue( 'options', $name );
						if ( 0 === strpos( $name, '_' ) && Database_Scanner::option_allowed( substr( $name, 1 ) ) ) {
							$this->enqueue( 'options', substr( $name, 1 ) );
						}
					}
				},
				10,
				1
			);
		}
		foreach ( array( 'add_attachment', 'edit_attachment', 'delete_attachment' ) as $hook ) {
			add_action(
				$hook,
				function ( $id ) {
						$this->enqueue( 'files', $id );
				},
				10,
				1
			);
		}
		add_filter(
			'wp_update_attachment_metadata',
			function ( $data, $id ) {
				$this->enqueue( 'files', $id );
				return $data;
			},
			10,
			2
		);
		add_action(
			'edited_term',
			function ( $id ) {
				$this->enqueue( 'terms', $id );
			}
		);
		add_action(
			'delete_term',
			function ( $id ) {
				$this->enqueue( 'terms', $id );
			}
		);
		add_action(
			'deleted_user',
			function ( $id ) {
				$this->enqueue( 'users', $id );
			}
		);
		add_action( 'shutdown', array( $this, 'flush' ), 20 );
	}
	/**
	 * Contexts retaining immediate indexing; visitor changes use the durable queue.
	 */
	private static function editing_context(): bool {
		return is_admin() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || wp_doing_cron() || ( defined( 'WP_CLI' ) && WP_CLI );
	}
	/**
	 * Return the readable and in-progress target generations.
	 *
	 * @return array Result.
	 */
	private function generations(): array {
		return array_values( array_unique( array_filter( array( Scan_Runner::current_generation(), Scan_Runner::building_generation() ) ) ) );
	}
	/**
	 * Queue a post update while ignoring revisions and autosaves.
	 *
	 * @param mixed $id Id.
	 */
	public function post( $id ): void {
		if ( in_array( get_post_type( $id ), array( 'acf-field', 'acf-field-group' ), true ) ) {
			$this->acf_definition_changed();
		}
		if ( ! wp_is_post_revision( $id ) && ! wp_is_post_autosave( $id ) ) {
			$this->enqueue( 'posts', $id );
		}
	}
	/**
	 * Refresh bounded owners of a saved Elementor document, including transitive edges.
	 *
	 * @param int $id Changed dependency ID.
	 */
	private function dependents( int $id ): void {
		global $wpdb;
		if ( ! $this->generations() ) {
			return;
		}
		$owners = self::read_ids( $wpdb->prepare( "SELECT DISTINCT post_id FROM {$wpdb->postmeta} WHERE meta_key=%s AND meta_value=%s LIMIT 101", '_safe_media_cleaner_elementor_dependency', (string) $id ) ); // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Prepared bounded dependency lookup; postmeta key is indexed.
		foreach ( array_slice( $owners, 0, 100 ) as $owner ) {
			$this->enqueue( 'posts', (int) $owner );
		}
		if ( count( $owners ) > 100 || $wpdb->last_error ) {
			foreach ( $this->generations() as $generation ) {
				Adapter_Coverage::merge(
					$generation,
					array(
						'elementor' => array(
							'sources' => 0,
							'issues'  => array( 'elementor_dependency_refresh_requires_rescan' => 1 ),
						),
					)
				);
			}
		}
	}
	/**
	 * A field definition can affect many owners; require a full rescan of dependencies.
	 */
	private function acf_definition_changed(): void {
		foreach ( $this->generations() as $generation ) {
			Adapter_Coverage::merge(
				$generation,
				array(
					'acf'      => array(
						'sources' => 0,
						'issues'  => array( 'acf_definition_changed' => 1 ),
					),
					'database' => array(
						'sources' => 0,
						'issues'  => array( 'database_acf_definition_changed' => 1 ),
					),
				)
			);
		}
	}

	/**
	 * Coalesce repeated mutations without scanning on each write.
	 *
	 * @param string $phase Phase.
	 * @param mixed  $id Id.
	 */
	private function enqueue( string $phase, $id ): void {
		if ( $this->generations() ) {
			$this->queue[ $phase ][ (string) $id ] = $id;
		}
	}
	/**
	 * Write buffered work, retaining durable protection on a failed immediate edit.
	 *
	 * @throws \Throwable Immediate indexing could not finish.
	 */
	public function flush(): void {
		if ( ! $this->queue ) {
			return;
		}
		if ( ! self::editing_context() ) {
			\SafeMediaCleaner\Deferred_Index::enqueue( $this->queue );
			$this->queue = array();
			return;
		}
		$snapshot = $this->queue;
		try {
			$this->write_queue();
		} catch ( \Throwable $error ) {
			// A failed immediate edit must not expose a partially rewritten index.
			\SafeMediaCleaner\Deferred_Index::enqueue( $snapshot );
			throw $error;
		}
	}

	/** Write the buffered queue inside projection invalidation. */
	private function write_queue(): void {
		if ( ! $this->queue ) {
			return; }
		if ( class_exists( \SafeMediaCleaner\Status_Index::class ) ) {
			\SafeMediaCleaner\Status_Index::write(
				$this->generations(),
				function () {
					$this->flush_index();
				}
			);
		} else {
			$this->flush_index(); }
	}

	/**
	 * Apply an internal durable source snapshot synchronously in the worker.
	 *
	 * @param array $sources Numeric IDs grouped by scanner phase.
	 * @throws \InvalidArgumentException Invalid source kind.
	 */
	public static function refresh_sources( array $sources ): void {
		$worker = new self();
		foreach ( $sources as $phase => $ids ) {
			if ( ! in_array( $phase, array( 'posts', 'terms', 'users', 'files' ), true ) ) {
				throw new \InvalidArgumentException( 'Invalid deferred source kind.' );
			}
			foreach ( $ids as $id ) {
				$worker->enqueue( $phase, absint( $id ) );
			}
		}
		$worker->write_queue();
	}

	/**
	 * Execute a prepared authoritative mutation and never mask a failure.
	 *
	 * @param string $sql Prepared internal SQL.
	 * @throws \RuntimeException Evidence write failed.
	 */
	private static function execute( string $sql ): void {
		global $wpdb;
		if ( false === $wpdb->query( $sql ) ) { // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Callers prepare values against internal table identifiers.
			throw new \RuntimeException( 'Could not update incremental evidence.' );
		}
	}

	/**
	 * Read an authoritative ID set or retain the pending source for retry.
	 *
	 * @param string $sql Prepared internal SQL.
	 * @return array IDs.
	 * @throws \RuntimeException Evidence read failed.
	 */
	private static function read_ids( string $sql ): array {
		global $wpdb;
		$ids = $wpdb->get_col( $sql ); // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Callers prepare values; no cached read can authorize acknowledging a job.
		if ( $wpdb->last_error ) {
			throw new \RuntimeException( 'Could not read incremental evidence.' );
		}
		return $ids;
	}

	/**
	 * Distinguish a missing post from a failed core post lookup.
	 *
	 * @param int $id Source ID.
	 * @return string|false Post type.
	 * @throws \RuntimeException Core source identity could not be read.
	 */
	private static function post_type( int $id ) {
		global $wpdb;
		$type = get_post_type( $id );
		if ( $wpdb->last_error ) {
			throw new \RuntimeException( 'Could not read incremental source identity.' );
		}
		return $type;
	}

	/** Refresh authoritative evidence and shared groups. */
	private function flush_index(): void {
		if ( ! $this->queue ) {
			return;
		}
		global $wpdb;
		$generations = $this->generations();
		// Resolve saved-template owners once per changed post per flush, after all
		// metadata writes have settled. Never rescan dependency ownership per field.
		foreach ( $this->queue['posts'] ?? array() as $id ) {
			$this->dependents( (int) $id );
		}
		$queue       = $this->queue;
		$this->queue = array();
		if ( ! $generations || ! $queue ) {
			return;
		}
		// Refresh inventory first so references added in the same request resolve.
		$files = $queue['files'] ?? array();
		foreach ( $queue['posts'] ?? array() as $id ) {
			if ( 'attachment' === self::post_type( (int) $id ) ) {
				$files[ $id ] = $id;
			}
		}
		foreach ( $files as $id ) {
			File_Map::refresh( array( (int) $id ), $generations );
			if ( 'attachment' !== self::post_type( (int) $id ) ) {
				foreach ( $generations as $g ) {
					foreach ( array( 'files', 'refs' ) as $name ) {
						$table = Installer::table( $name );
						self::execute( $wpdb->prepare( "DELETE FROM {$table} WHERE attachment_id=%d AND generation=%d", $id, $g ) ); // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom index/recovery query requires current database state; identifiers are internal, values are prepared or integer-normalized.
					}
				}
			}
		}
		unset( $queue['files'] );
		$affected = array();
		$types    = array(
			'posts'   => array( 'post_content', 'post_excerpt', 'post_meta', 'featured_image', 'builder', 'acf', 'woocommerce' ),
			'terms'   => array( 'term_meta' ),
			'users'   => array( 'user_meta' ),
			'options' => array( 'option', 'theme_mod', 'widget', 'site_identity' ),
		);
		foreach ( $queue as $phase => $ids ) {
			foreach ( $generations as $generation ) {
				$scanner = new Database_Scanner( $phase, $generation );
				$refs    = new Ref_Collector( $generation );
				$table   = Installer::table( 'refs' );
				foreach ( $ids as $id ) {
					$condition = 'options' === $phase ? 'source_key=%s AND source_id=0' : 'source_id=%d';
					$args      = array_merge( array( $generation, $id ), $types[ $phase ] );
					$in        = implode( ',', array_fill( 0, count( $types[ $phase ] ), '%s' ) );
					foreach ( self::read_ids( $wpdb->prepare( "SELECT DISTINCT attachment_id FROM {$table} WHERE generation=%d AND {$condition} AND source_type IN ({$in})", $args ) ) as $before ) { // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom index/recovery query requires current database state; identifiers are internal, values are prepared or integer-normalized.
						$affected[ (int) $before ] = true;
					}
					self::execute( $wpdb->prepare( "DELETE FROM {$table} WHERE generation=%d AND {$condition} AND source_type IN (" . implode( ',', array_fill( 0, count( $types[ $phase ] ), '%s' ) ) . ')', $args ) ); // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom index/recovery query requires current database state; identifiers are internal, values are prepared or integer-normalized.
					$scanner->one( $id, $refs );
					$refs->flush();
					foreach ( self::read_ids( $wpdb->prepare( "SELECT DISTINCT attachment_id FROM {$table} WHERE generation=%d AND {$condition} AND source_type IN ({$in})", $args ) ) as $after ) { // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom index/recovery query requires current database state; identifiers are internal, values are prepared or integer-normalized.
						$affected[ (int) $after ] = true;
					}
				}
			}
		}
		foreach ( $files as $id ) {
			$affected[ (int) $id ] = true;
		}
		if ( $affected ) {
			$this->link_shared_files( $generations, array_keys( $affected ) );
		}
	}

	/**
	 * Recompute shared-file evidence for the groups of attachments whose usage changed.
	 *
	 * @param array $generations Target generations.
	 * @param array $ids         Attachment IDs whose evidence changed.
	 */
	private function link_shared_files( array $generations, array $ids ): void {
		global $wpdb;
		$files = Installer::table( 'files' );
		$refs  = Installer::table( 'refs' );
		foreach ( $generations as $generation ) {
			// Every attachment sharing an original file with a changed one.
			$group = array_map(
				'intval',
				// phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- Custom index/recovery query requires current database state; identifiers are internal, values are prepared or integer-normalized.
				self::read_ids(
					$wpdb->prepare(
						"SELECT DISTINCT other.attachment_id FROM {$files} changed
						JOIN {$files} other ON other.path=changed.path AND other.generation=%d AND other.kind='original'
						WHERE changed.generation=%d AND changed.kind='original' AND changed.attachment_id IN (" . implode( ',', array_map( 'intval', $ids ) ) . ')',
						$generation,
						$generation
					)
				)
				// phpcs:enable PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
			);
			$group = array_values( array_unique( array_merge( $group, array_map( 'intval', $ids ) ) ) );
			foreach ( array_chunk( $group, 500 ) as $chunk ) {
				$list = implode( ',', $chunk );
				self::execute( $wpdb->prepare( "DELETE FROM {$refs} WHERE generation=%d AND source_type='shared_file' AND attachment_id IN ({$list})", $generation ) ); // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom index/recovery query requires current database state; identifiers are internal, values are prepared or integer-normalized.
				// phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom index/recovery query requires current database state; identifiers are internal, values are prepared or integer-normalized.
				self::execute(
					$wpdb->prepare(
						"INSERT INTO {$refs} (attachment_id,strength,source_type,source_id,source_key,context,match_type,generation)
					SELECT DISTINCT other.attachment_id,'strong','shared_file',used.attachment_id,'',%s,'id',%d
					FROM {$files} used JOIN {$files} other ON other.path=used.path AND other.attachment_id<>used.attachment_id
					AND other.generation=%d AND other.kind='original' AND other.attachment_id IN ({$list})
					WHERE used.generation=%d AND used.kind='original' AND EXISTS (
					SELECT 1 FROM {$refs} r WHERE r.attachment_id=used.attachment_id AND r.generation=%d
					AND r.strength='strong' AND r.source_type<>'shared_file')",
						__( 'Shares its file with another media item', 'rapid-media-reclaim' ),
						$generation,
						$generation,
						$generation,
						$generation
					)
				);
				// phpcs:enable PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			}
		}
	}
}

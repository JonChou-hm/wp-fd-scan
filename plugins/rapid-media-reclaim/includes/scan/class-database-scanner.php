<?php
/**
 * Shared bounded database source scanner, also used by incremental updates.
 *
 * @package SafeMediaCleaner
 */

namespace SafeMediaCleaner\Scan;

use SafeMediaCleaner\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/** Database Scanner service. */
final class Database_Scanner implements Source_Scanner {
	/**
	 * Source phase.
	 *
	 * @var string
	 */
	private $phase;
	/**
	 * Shared attachment resolver.
	 *
	 * @var Url_Resolver
	 */
	private $resolver;
	/**
	 * Unresolved evidence for the current batch.
	 *
	 * @var array
	 */
	private $pending = array();
	/**
	 * Cached ACF field definitions.
	 *
	 * @var array
	 */
	private $acf = array();
	/**
	 * Structured adapter counters for the current bounded source batch.
	 *
	 * @var array
	 */
	private $adapter_reports = array();
	/**
	 * Sources an adapter parsed without issues in the current batch.
	 *
	 * @var array
	 */
	private $adapter_clean = array();
	/**
	 * Target generation for durable coverage.
	 *
	 * @var int
	 */
	private $generation;
	/**
	 * Work units processed by the last batch.
	 *
	 * @var int
	 */
	public $processed = 0;
	/**
	 * Configure the generation and source scope.
	 *
	 * @param string $phase Phase.
	 * @param int    $generation Generation.
	 */
	public function __construct( string $phase, int $generation ) {
		$this->generation = $generation;
		$this->phase      = $phase;
		$this->resolver   = new Url_Resolver( $generation );
	}
	/**
	 * Return the scanner phase identifier.
	 *
	 * @return string Result.
	 */
	public function id(): string {
		return $this->phase;
	}
	/**
	 * Return the translated coverage label.
	 *
	 * @return string Result.
	 */
	public function label(): string {
		$labels = array(
			'posts'   => __( 'Posts, pages and templates', 'rapid-media-reclaim' ),
			'terms'   => __( 'Terms and term metadata', 'rapid-media-reclaim' ),
			'users'   => __( 'User metadata', 'rapid-media-reclaim' ),
			'options' => __( 'Options, widgets and theme settings', 'rapid-media-reclaim' ),
		);
		return $labels[ $this->phase ];
	}
	/**
	 * Report whether this scanner can run.
	 *
	 * @return bool Result.
	 */
	public function is_available(): bool {
		return true;
	}
	/**
	 * Return internal table and primary-key identifiers.
	 *
	 * @return array Result.
	 */
	private function table_info(): array {
		global $wpdb;
		$tables = array(
			'posts'   => array( $wpdb->posts, 'ID' ),
			'terms'   => array( $wpdb->terms, 'term_id' ),
			'users'   => array( $wpdb->users, 'ID' ),
			'options' => array( $wpdb->options, 'option_id' ),
		);
		return $tables[ $this->phase ];
	}
	/**
	 * Limit post scans to eligible source records.
	 *
	 * @return string Result.
	 */
	private function eligible(): string {
		if ( 'options' === $this->phase ) {
			global $wpdb;
			return $wpdb->prepare( 'option_name NOT LIKE %s AND option_name NOT LIKE %s', $wpdb->esc_like( '_transient_' ) . '%', $wpdb->esc_like( '_site_transient_' ) . '%' );
		}
		if ( 'posts' !== $this->phase ) {
			return '1=1';
		}
		$trash = Settings::get()['include_trash'] ? ",'trash'" : '';
		return "post_type NOT IN ('attachment','revision') AND post_type NOT LIKE 'safe\\_media\\_cleaner\\_%' AND post_status IN ('publish','future','private','draft','pending','inherit'{$trash})";
	}
	/**
	 * Count source work units for progress reporting.
	 *
	 * @return int Result.
	 */
	public function total(): int {
		global $wpdb;
		list( $table ) = $this->table_info();
		$where         = $this->eligible();
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE {$where}" ); // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Bounded source inventory requires fresh reads; table/column fragments are internal allowlists and values use placeholders.
	}
	/**
	 * Exclude internal, transient and non-content options.
	 *
	 * @param string $name Name.
	 * @return bool Result.
	 */
	public static function option_allowed( string $name ): bool {
		if ( 'elementor_log' === $name ) {
			return false;
		}
		if ( preg_match( '/^(?:_transient_|_site_transient_|safe_media_cleaner_|_?connectors_)|^(?:cron|rewrite_rules|active_plugins)$|_user_roles$|(?:^|[_-])(?:api[_-]?keys?|access[_-]?tokens?|refresh[_-]?tokens?|tokens?|secrets?|passwords?|credentials?|private[_-]?keys?)(?:$|[_-])/i', $name ) ) {
			return false;
		}
		// Connector credential names may be customized; inspect metadata, never credentials.
		if ( function_exists( 'wp_get_connectors' ) ) {
			foreach ( wp_get_connectors() as $connector ) {
				$setting = $connector['authentication']['setting_name'] ?? '';
				if ( is_string( $setting ) && '' !== $setting && ltrim( $name, '_' ) === ltrim( $setting, '_' ) ) {
					return false;
				}
			}
		}
		return true;
	}
	/**
	 * Process sources after the supplied cursor.
	 *
	 * @param mixed         $cursor Cursor.
	 * @param int           $limit Limit.
	 * @param Ref_Collector $refs Refs.
	 * @throws \RuntimeException When the operation cannot safely complete.
	 */
	public function scan( $cursor, int $limit, Ref_Collector $refs ) {
		global $wpdb;
		if ( 'options' === $this->phase ) {
			$limit = min( 2, $limit );
		}
		list( $table, $pk ) = $this->table_info();
		$where              = $this->eligible();
		$columns            = 'options' === $this->phase ? 'option_id,option_name' : '*';
		$rows               = $wpdb->get_results( $wpdb->prepare( "SELECT {$columns} FROM {$table} WHERE {$where} AND {$pk}>%d ORDER BY {$pk} LIMIT %d", (int) $cursor, $limit ) ); // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Bounded source inventory requires fresh reads; table/column fragments are internal allowlists and values use placeholders.
		if ( $wpdb->last_error ) {
			throw new \RuntimeException( 'Could not read scan sources.' );
		}
		$this->processed = count( $rows );
		$next            = count( $rows ) < $limit ? null : (int) end( $rows )->$pk;
		if ( 'options' === $this->phase ) {
			// Inventory names first so excluded values never enter scanner memory.
			$allowed = array();
			foreach ( $rows as $row ) {
				if ( self::option_allowed( $row->option_name ) ) {
					$allowed[] = $row->option_name;
				}
			}
			$rows = array();
			foreach ( $allowed as $name ) {
				$row = $wpdb->get_row( $wpdb->prepare( "SELECT option_id,option_name,IF(OCTET_LENGTH(option_value)<=2097152,option_value,NULL) AS option_value FROM {$table} WHERE option_name=%s", $name ) ); // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Internal table from table_info allowlist; filtered name is prepared.
				if ( $wpdb->last_error ) {
					throw new \RuntimeException( 'Could not read scan source.' );
				}
				if ( $row ) {
					$rows[] = $row;
				}
			}
		}
		$this->process( $rows, $refs );
		return $next;
	}
	/**
	 * Rescan a single source with the same logic as a full scan.
	 *
	 * @param mixed         $id Id.
	 * @param Ref_Collector $refs Refs.
	 * @throws \RuntimeException When the operation cannot safely complete.
	 */
	public function one( $id, Ref_Collector $refs ): void {
		global $wpdb;
		list( $table, $pk ) = $this->table_info();
		if ( 'options' === $this->phase ) {
			if ( ! self::option_allowed( (string) $id ) ) {
				return;
			}
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT option_id,option_name,IF(OCTET_LENGTH(option_value)<=2097152,option_value,NULL) AS option_value FROM {$table} WHERE option_name=%s", $id ) ); // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Bounded source inventory requires fresh reads; table/column fragments are internal allowlists and values use placeholders.
		} else {
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE {$pk}=%d", $id ) ); // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Bounded source inventory requires fresh reads; table/column fragments are internal allowlists and values use placeholders.
		}
		if ( $wpdb->last_error ) {
			throw new \RuntimeException( 'Could not read scan source.' );
		}
		$this->process( $rows, $refs );
	}
	/**
	 * Queue extracted evidence with its source identity.
	 *
	 * @param mixed  $value Value.
	 * @param string $type Type.
	 * @param int    $id Id.
	 * @param string $key Key.
	 * @param string $context Context.
	 * @param bool   $weak Weak.
	 * @param bool   $force_ids Force ids.
	 * @param array  $budget Optional extraction budget shared by one stored record.
	 * @param bool   $structural Whether this source contains structural selectors, never media IDs.
	 * @throws \RuntimeException The cleanup restriction for a partly read value could not be saved.
	 */
	private function evidence( $value, string $type, int $id, string $key, string $context, bool $weak = false, bool $force_ids = false, ?array &$budget = null, bool $structural = false ): void {
		$result = Extractor::extract_result( $value, $force_ids ? 'attachment_id' : $key, $context, $budget );
		if ( ! $result['complete'] ) {
			// Evidence found before the limit is kept; the unread remainder pauses cleanup.
			$this->source_gap( $id, $key, (string) array_key_first( $result['issues'] ) );
		}
		foreach ( $result['refs'] as $item ) {
			if ( $structural && 'id' === $item['match_type'] ) {
				continue; // A generic image-like name cannot turn a row count into media.
			}
			$item['source_type'] = $type;
			$item['source_id']   = $id;
			$item['source_key']  = $key;
			if ( $weak ) {
				$item['strength'] = 'weak';
			}
			$this->pending[] = $item;
		}
	}
	/**
	 * Load a persisted field definition even when ACF is inactive.
	 *
	 * @param string $key ACF field key.
	 * @return array Minimal trusted field configuration.
	 * @throws \RuntimeException When field definitions cannot be read.
	 */
	private function acf_field( string $key ): array {
		global $wpdb;
		if ( ! array_key_exists( $key, $this->acf ) ) {
			if ( count( $this->acf ) >= 256 ) {
				$this->acf = array();
			}
			$fields = $wpdb->get_results( $wpdb->prepare( "SELECT post_title,IF(OCTET_LENGTH(post_content)<=524288,post_content,NULL) AS post_content FROM {$wpdb->posts} WHERE post_type='acf-field' AND post_name=%s LIMIT 2", $key ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Bounded persisted field lookup with a prepared field key; request-local cache supports inactive ACF.
			if ( $wpdb->last_error ) {
				throw new \RuntimeException( 'Could not read ACF field definitions.' );
			}
			$field = 1 === count( $fields ) ? $fields[0] : null;
			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize -- Bounded stored definition, class hydration disabled.
			$config = $field && is_string( $field->post_content ) ? @unserialize(
				$field->post_content,
				array(
					'allowed_classes' => false,
					'max_depth'       => 24,
				)
			) : array(); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize -- Decode bounded existing field definitions with object hydration disabled.
			// Read only definitions already registered by active ACF. Never include PHP
			// files or ask ACF to load arbitrary paths while scanning.
			if ( function_exists( 'acf_get_local_field' ) ) {
				$local = acf_get_local_field( $key );
				if ( is_array( $local ) && isset( $local['type'] ) && is_string( $local['type'] ) ) {
					$this->acf[ $key ] = array(
						'label' => isset( $local['label'] ) && is_string( $local['label'] ) ? substr( $local['label'], 0, 500 ) : '',
						'type'  => $local['type'],
					);
					return $this->acf[ $key ];
				}
			}
			$this->acf[ $key ] = array(
				'label' => $field ? $field->post_title : '',
				'type'  => is_array( $config ) && isset( $config['type'] ) && is_string( $config['type'] ) ? $config['type'] : '',
			);
		}
		return $this->acf[ $key ];
	}

	/**
	 * Read a saved template without object hydration or unbounded metadata values.
	 *
	 * @param int $id Template ID.
	 * @return array|null Bounded document, null if missing, ambiguous or unreadable.
	 */
	private static function elementor_document( int $id ): ?array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT m.meta_key,IF(OCTET_LENGTH(m.meta_value)<=524288,m.meta_value,NULL) AS meta_value FROM {$wpdb->postmeta} m INNER JOIN {$wpdb->posts} p ON p.ID=m.post_id WHERE p.ID=%d AND p.post_type='elementor_library' AND p.post_status NOT IN ('trash','auto-draft') AND m.meta_key IN ('_elementor_data','_elementor_page_settings') LIMIT 3", $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Prepared, byte-bounded dependency metadata lookup; no object hydration.
		$data = array();
		foreach ( $rows as $row ) {
			if ( null === $row->meta_value || isset( $data[ $row->meta_key ] ) ) {
				return null;
			}
			$data[ $row->meta_key ] = $row->meta_value;
		}
		if ( $wpdb->last_error || ! isset( $data['_elementor_data'] ) ) {
			return null;
		}
		$settings = array();
		if ( ! empty( $data['_elementor_page_settings'] ) ) {
			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize -- Bounded stored settings; object hydration disabled.
			$settings = @unserialize(
				$data['_elementor_page_settings'],
				array(
					'allowed_classes' => false,
					'max_depth'       => 24,
				)
			);
		}
		$content = json_decode( $data['_elementor_data'], true, 25 );
		if ( JSON_ERROR_NONE !== json_last_error() || ! is_array( $content ) ) {
			return null;
		}
		return array(
			'content'       => $content,
			'page_settings' => $settings,
		);
	}

	/**
	 * Queue adapter evidence while preserving source identity for incremental removal.
	 *
	 * @param array  $result Adapter result.
	 * @param string $adapter Adapter identifier.
	 * @param string $type Existing source type.
	 * @param int    $id Source ID.
	 * @param string $key Exact source metadata/option key.
	 * @param bool   $weak Whether source status requires weak evidence.
	 */
	private function adapter_evidence( array $result, string $adapter, string $type, int $id, string $key, bool $weak = false ): void {
		$report = $this->adapter_reports[ $adapter ] ?? array(
			'sources' => 0,
			'issues'  => array(),
		);
		++$report['sources'];
		foreach ( array_unique( $result['issues'] ) as $reason ) {
			$report['issues'][ $reason ] = (int) ( $report['issues'][ $reason ] ?? 0 ) + 1;
		}
		$this->adapter_reports[ $adapter ] = $report;
		if ( ! $result['issues'] ) {
			$this->adapter_clean[ $type . '|' . $id . '|' . $key ] = true;
		}
		foreach ( $result['refs'] as $ref ) {
			$ref['adapter']     = true;
			$ref['source_type'] = $type;
			$ref['source_id']   = $id;
			$ref['source_key']  = $key;
			if ( $weak ) {
				$ref['strength'] = 'weak';
			}
			$this->pending[] = $ref;
		}
	}

	/**
	 * Index Beaver Builder storage, including its stdClass nodes, without class hydration.
	 *
	 * Layout keys get typed photo, background and gallery evidence. Every Beaver value
	 * that cannot be decoded completely (custom or incomplete classes, cycles, malformed
	 * bytes, budgets) is a database source gap, which pauses mutations.
	 *
	 * @param string $value Raw stored value.
	 * @param int    $id Post ID.
	 * @param string $key Exact metadata key.
	 * @param bool   $weak Whether source status requires weak evidence.
	 * @return mixed Value for the generic walk: the plain decoded array when available.
	 */
	private function beaver_evidence( string $value, int $id, string $key, bool $weak ) {
		$layout = in_array( $key, array( '_fl_builder_data', '_fl_builder_draft' ), true );
		if ( ! $layout && ! preg_match( '/^(?:a|O):[0-9]+:/', $value ) ) {
			return $value;
		}
		$decoded = Builder_Adapter::beaver_decode( $value );
		$issues  = $decoded['issues'];
		if ( $layout ) {
			$result = null === $decoded['value'] ? array(
				'refs'   => array(),
				'issues' => $issues,
			) : Builder_Adapter::extract( $decoded['value'], 'Beaver Builder' );
			$this->adapter_evidence( $result, 'builders', 'builder', $id, $key, $weak );
			$issues = $result['issues'];
		}
		// Unknown controls still reach the generic walk; any other issue left values unread.
		if ( array_diff( $issues, array( 'builder_custom_controls_not_resolved' ) ) ) {
			$this->source_gap( $id, $key, 'beaver_source_unreadable' );
		}
		// Never send rejected serialized graphs to the generic decoder a second time.
		// The durable gap above preserves the restriction; only normalized arrays are safe.
		return $decoded['value'] ?? array();
	}

	/**
	 * Keep unread database values visible, even if a later worker is interrupted.
	 *
	 * @param int    $id Source ID.
	 * @param string $key Metadata key or option name; values are never retained.
	 * @param string $reason Machine reason constant, never source text.
	 * @throws \RuntimeException The durable cleanup restriction could not be saved.
	 */
	private function source_gap( int $id = 0, string $key = '', string $reason = 'database_source_budget_exceeded' ): void {
		$report = $this->adapter_reports['database'] ?? array(
			'sources'  => 1,
			'issues'   => array(),
			'examples' => array(),
		);
		$sample = array(
			'phase' => $this->phase,
			'id'    => $id,
			'key'   => substr( $key, 0, 191 ),
		);
		$option = 'safe_media_cleaner_adapter_gap_' . $this->generation . '_database';
		add_option( $option, $sample, '', false );
		if ( ! get_option( $option, false ) ) {
			throw new \RuntimeException( __( 'Could not save the cleanup restriction for unread content. The scan was stopped.', 'rapid-media-reclaim' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Error data is encoded by REST/CLI and escaped at the admin boundary.
		}
		if ( count( $report['examples'] ) < 20 && ! in_array( $sample, $report['examples'], true ) ) {
			$report['examples'][] = $sample; }
		$report['issues'][ $reason ]       = 1;
		$this->adapter_reports['database'] = $report;
	}

	/**
	 * Batch-load metadata, extract evidence and resolve attachments.
	 *
	 * @param array         $rows Rows.
	 * @param Ref_Collector $refs Refs.
	 * @throws \RuntimeException When the operation cannot safely complete.
	 */
	private function process( array $rows, Ref_Collector $refs ): void {
		global $wpdb;
		$this->pending         = array();
		$this->adapter_reports = array();
		$this->adapter_clean   = array();
		if ( 'options' === $this->phase ) {
			$companions = array();
			$names      = array_map(
				static function ( $row ) {
					return '_' . $row->option_name;
				},
				$rows
			);
			$names      = array_values( array_filter( $names, array( self::class, 'option_allowed' ) ) );
			if ( $names ) {
				$raw = $wpdb->get_results( $wpdb->prepare( "SELECT option_name,IF(OCTET_LENGTH(option_value)<=191,option_value,NULL) AS option_value FROM {$wpdb->options} WHERE option_name IN (" . implode( ',', array_fill( 0, count( $names ), '%s' ) ) . ')', $names ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Bounded companion lookup; every option name uses a placeholder.
				if ( $wpdb->last_error ) {
					throw new \RuntimeException( 'Could not read ACF option companions.' );
				}
				foreach ( $raw as $companion ) {
					$companions[ $companion->option_name ] = $companion->option_value;
				}
			}
			foreach ( $rows as $row ) {
				$name = $row->option_name;
				if ( ! self::option_allowed( $name ) ) {
					continue;
				}
				$field_key = $companions[ '_' . $name ] ?? '';
				if ( is_string( $field_key ) && 0 === strpos( $field_key, 'field_' ) ) {
					$result = null === $row->option_value ? array(
						'refs'   => array(),
						'issues' => array( 'acf_budget_exceeded' ),
					) : Acf_Adapter::extract( $row->option_value, $this->acf_field( $field_key ), $name );
					$this->adapter_evidence( $result, 'acf', 'option', 0, $name );
				}
				if ( null === $row->option_value ) {
					$this->source_gap( 0, $name );
					continue;
				}
				$type    = 'option';
				$context = __( 'Site setting', 'rapid-media-reclaim' );
				if ( 0 === strpos( $name, 'widget_' ) ) {
					$type    = 'widget';
					$context = __( 'Widget', 'rapid-media-reclaim' ) . ' · ' . substr( $name, 7 );
				}
				if ( 'site_icon' === $name ) {
					$type    = 'site_identity';
					$context = __( 'Site icon', 'rapid-media-reclaim' );
				}
				if ( 0 === strpos( $name, 'theme_mods_' ) ) {
					// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize -- Read existing WordPress serialized metadata with object creation disabled and bounded depth.
					$data = @unserialize(
						$row->option_value,
						array(
							'allowed_classes' => false,
							'max_depth'       => Extractor::MAX_DEPTH,
						)
					);
					if ( is_array( $data ) ) {
						// One budget for the whole option: aliases can span several theme mods.
						$budget = Extractor::budget( array( 'source_bytes' => strlen( $row->option_value ) ) );
						foreach ( $data as $key => $value ) {
							$this->evidence( $value, 'theme_mod', 0, $name, __( 'Theme', 'rapid-media-reclaim' ) . ' · ' . ucwords( str_replace( '_', ' ', (string) $key ) ), false, 'custom_logo' === $key, $budget );
						}
					} elseif ( preg_match( '/^a:\d+:/', $row->option_value ) ) {
						// Corrupt or too deep: read it as text, but never as fully checked.
						$this->source_gap( 0, $name, 'database_value_unreadable' );
						$this->evidence( $row->option_value, 'theme_mod', 0, $name, __( 'Theme', 'rapid-media-reclaim' ) );
					}
				} else {
					$this->evidence( $row->option_value, $type, 0, $name, $context );
				}
			}
		} else {
			$ids = array();
			foreach ( $rows as $row ) {
				$ids[] = (int) ( 'terms' === $this->phase ? $row->term_id : $row->ID );
			}
			$meta              = array();
			$term_descriptions = array();
			if ( $ids && 'terms' === $this->phase ) {
				$descriptions = $wpdb->get_results( $wpdb->prepare( "SELECT term_id,description FROM {$wpdb->term_taxonomy} WHERE term_id IN (" . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')', $ids ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Bounded source inventory requires fresh reads; table/column fragments are internal allowlists and values use placeholders.
				if ( $wpdb->last_error ) {
					throw new \RuntimeException( 'Could not read term descriptions.' ); }
				foreach ( $descriptions as $description ) {
					$term_descriptions[ $description->term_id ][] = $description->description;
				}
			}
			if ( $ids ) {
				$kind   = array(
					'posts' => 'post',
					'terms' => 'term',
					'users' => 'user',
				)[ $this->phase ];
				$mt     = $wpdb->{$kind . 'meta'};
				$column = $kind . '_id';
				$in     = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
				// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Metadata table/owner column are internal allowlists; IDs are prepared; payload reads are bounded.
				$stats = $wpdb->get_row( $wpdb->prepare( "SELECT COUNT(*) AS n,COALESCE(SUM(OCTET_LENGTH(meta_value)),0) AS bytes FROM {$mt} WHERE {$column} IN ({$in})", $ids ) );
				if ( $wpdb->last_error || ! $stats ) {
					throw new \RuntimeException( 'Could not measure source metadata.' );
				}
				if ( ( (int) $stats->n > 2000 || (int) $stats->bytes > 4194304 ) && count( $rows ) > 1 ) {
					// Split before fetching payloads; never load 25 large owners together.
					foreach ( $rows as $single ) {
						$this->process( array( $single ), $refs );
						$refs->flush(); }
					return;
				}
				$values = array();
				if ( (int) $stats->n > 2000 || (int) $stats->bytes > 4194304 ) {
					$this->source_gap( (int) $ids[0] );
				} else {
					// Recheck the combined budget inside the payload statement. A value
					// growing between measurement and fetch becomes NULL, not an OOM.
					$values = $wpdb->get_results( $wpdb->prepare( "SELECT m.{$column} AS owner_id,m.meta_key,IF(b.n<=2000 AND b.bytes<=4194304 AND OCTET_LENGTH(m.meta_value)<=2097152,m.meta_value,NULL) AS meta_value FROM {$mt} m CROSS JOIN (SELECT COUNT(*) AS n,COALESCE(SUM(OCTET_LENGTH(meta_value)),0) AS bytes FROM {$mt} WHERE {$column} IN ({$in})) b WHERE m.{$column} IN ({$in}) LIMIT 2001", array_merge( $ids, $ids ) ) );
					if ( $wpdb->last_error ) {
						throw new \RuntimeException( 'Could not read source metadata.' ); }
				}
				// phpcs:enable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, PluginCheck.Security.DirectDB.UnescapedDBParameter

				foreach ( $values as $value ) {
					if ( null === $value->meta_value ) {
						$this->source_gap( (int) $value->owner_id, (string) $value->meta_key );
						continue; }
					$meta[ $value->owner_id ][ $value->meta_key ][] = $value->meta_value;
				}
			}
			$acf_catalog = 'posts' === $this->phase ? Acf_Structure::catalog() : array();
			foreach ( $rows as $row ) {
				$id   = (int) ( 'terms' === $this->phase ? $row->term_id : $row->ID );
				$weak = false;
				if ( 'posts' === $this->phase ) {
					$settings = Settings::get();
					if ( in_array( $row->post_type, array( 'attachment', 'revision' ), true ) || 0 === strpos( $row->post_type, 'safe_media_cleaner_' ) || ! in_array( $row->post_status, array( 'publish', 'future', 'private', 'draft', 'pending', 'inherit', 'trash' ), true ) || ( 'trash' === $row->post_status && ! $settings['include_trash'] ) ) {
						continue;
					}
					$weak    = 'trash' === $row->post_status || ( ! $settings['include_drafts'] && in_array( $row->post_status, array( 'draft', 'pending', 'future', 'private' ), true ) );
					$builder = preg_match( '/\[(?:et_pb_|vc_)/', $row->post_content );
					if ( $builder ) {
						$shortcodes = Builder_Adapter::extract( $row->post_content, 'Divi / WPBakery' );
						$this->adapter_evidence( $shortcodes, 'shortcode_builders', 'builder', $id, '', $weak );
						if ( array_diff( $shortcodes['issues'], array( 'builder_custom_controls_not_resolved' ) ) ) {
							$this->source_gap( $id, 'post_content', 'shortcode_source_unreadable' );
						}
					}
					$this->evidence( $row->post_content, $builder ? 'builder' : 'post_content', $id, '', $builder ? __( 'Divi / WPBakery', 'rapid-media-reclaim' ) : __( 'Post content', 'rapid-media-reclaim' ), $weak );
					$this->evidence( $row->post_excerpt, 'post_excerpt', $id, '', __( 'Post excerpt', 'rapid-media-reclaim' ), $weak );
				}
				if ( 'terms' === $this->phase ) {
					foreach ( $term_descriptions[ $id ] ?? array() as $description ) {
						$this->evidence( $description, 'term_meta', $id, 'description', __( 'Term description', 'rapid-media-reclaim' ) );
					}
				}
				$structure  = 'posts' === $this->phase ? Acf_Structure::inspect( $acf_catalog, $meta[ $id ] ?? array() ) : array(
					'fields' => array(),
					'issues' => array(),
				);
				$acf_budget = array(
					'nodes' => $structure['work'] ?? 0,
					'bytes' => 0,
					'refs'  => 0,
				);
				if ( $structure['issues'] ) {
					$this->source_gap( $id, '', 'database_acf_structure_incomplete' );
					$this->adapter_evidence(
						array(
							'refs'   => array(),
							'issues' => $structure['issues'],
						),
						'acf',
						'acf',
						$id,
						'',
						$weak
					);
				}
				foreach ( $meta[ $id ] ?? array() as $key => $values ) {
					if ( preg_match( '/^(?:_edit_lock|_edit_last|_wp_old_slug|_safe_media_cleaner_|_oembed_|session_tokens)|capabilities$|_dashboard_/', $key ) ) {
						continue;
					}
					$type    = array(
						'posts' => 'post_meta',
						'terms' => 'term_meta',
						'users' => 'user_meta',
					)[ $this->phase ];
					$context = $key;
					$force   = false;
					if ( 'posts' === $this->phase ) {
						if ( '_thumbnail_id' === $key ) {
							$type    = 'featured_image';
							$context = __( 'Featured image', 'rapid-media-reclaim' );
							$force   = true;
						}
						if ( '_product_image_gallery' === $key || ( '_thumbnail_id' === $key && 'product_variation' === $row->post_type ) ) {
							$type    = 'woocommerce';
							$context = __( 'WooCommerce · Product images', 'rapid-media-reclaim' );
							$force   = true;
						}
						$builders = array(
							'_elementor_' => 'Elementor',
							'_bricks_'    => 'Bricks',
							'_fl_builder' => 'Beaver Builder',
							'ct_builder'  => 'Oxygen',
							'_ct_builder' => 'Oxygen',
						);
						foreach ( $builders as $prefix => $label ) {
							if ( 0 === strpos( $key, $prefix ) ) {
								$type    = 'builder';
								$context = $label;
							}
						}
					}

					$field_key = $meta[ $id ][ '_' . $key ][0] ?? '';
					$acf       = isset( $structure['fields'][ $key ] ) ? $structure['fields'][ $key ] : ( is_string( $field_key ) && 0 === strpos( $field_key, 'field_' ) ? $this->acf_field( $field_key ) : null );
					if ( isset( $structure['fields'][ $key ] ) ) {
						$structural_field = $structure['fields'][ $key ];
						// Registered local fields keep their existing reader precedence.
						if ( ! function_exists( 'acf_get_local_field' ) || ! acf_get_local_field( $structural_field['key'] ) ) {
							$acf = $structural_field;
						} else {
							$acf = $this->acf_field( $structural_field['key'] );
						}
					}
					if ( $acf && 'posts' === $this->phase ) {
						$type    = 'acf';
						$context = 'ACF · ' . ( '' !== $acf['label'] ? $acf['label'] : $key );
						$force   = in_array( $acf['type'], array( 'image', 'file', 'gallery' ), true );
					}
					foreach ( $values as $value ) {
						// Adapters only add precise evidence. The generic walk below always
						// runs too, so anything an adapter cannot model is still found.
						$generic = $value;
						if ( 'posts' === $this->phase && '_elementor_data' === $key ) {
							$result = Elementor_Dependencies::extract(
								$value,
								static function ( int $template ) {
									return self::elementor_document( $template );
								},
								$id
							);
							delete_post_meta( $id, '_safe_media_cleaner_elementor_dependency' );
							foreach ( $result['dependencies'] as $dependency ) {
								add_post_meta( $id, '_safe_media_cleaner_elementor_dependency', $dependency );
							}
							$this->adapter_evidence( $result, 'elementor', 'builder', $id, $key, $weak );
						} elseif ( in_array( $key, array( '_bricks_page_content_2', '_bricks_page_header_2', '_bricks_page_footer_2' ), true ) ) {
							$this->adapter_evidence( Builder_Adapter::extract( $value, $context ), 'builders', 'builder', $id, $key, $weak );
						} elseif ( 'posts' === $this->phase && 0 === strpos( $key, '_fl_builder' ) && is_string( $value ) ) {
							// The generic walk drops objects; give it Beaver's decoded plain arrays.
							$generic = $this->beaver_evidence( $value, $id, $key, $weak );
						} elseif ( $acf ) {
							$result = Acf_Adapter::extract( $value, $acf, $key, $acf_budget );
							if ( $result['issues'] && ( isset( $structure['fields'][ $key ] ) || in_array( $acf['type'], array( 'group', 'repeater', 'flexible_content' ), true ) ) ) {
								$this->source_gap( $id, $key, 'database_acf_structure_incomplete' );
							}
							$this->adapter_evidence( $result, 'acf', 'posts' === $this->phase ? 'acf' : $type, $id, $key, $weak );
						}
						$generic_budget = null;
						$selector       = $acf && in_array( $acf['type'], array( 'group', 'repeater', 'flexible_content' ), true );
						$this->evidence( $generic, $type, $id, $key, $context, $weak, $force, $generic_budget, $selector );
					}
				}
			}
		}
		$resolved = $this->resolver->resolve_many( $this->pending );
		// One evidence row per attachment and source (adapter and generic walk often
		// find the same use). Strong beats weak; the first, most specific label wins.
		$best = array();
		foreach ( $this->pending as $i => $ref ) {
			// A source the adapter fully understood is authoritative for its IDs: drop
			// generic weak hints there. Generic strong evidence is never dropped.
			if ( 'weak' === $ref['strength'] && empty( $ref['adapter'] ) && isset( $this->adapter_clean[ $ref['source_type'] . '|' . $ref['source_id'] . '|' . $ref['source_key'] ] ) ) {
				continue;
			}
			foreach ( $resolved[ $i ] as $attachment ) {
				$k = $attachment . '|' . $ref['source_type'] . '|' . $ref['source_id'] . '|' . $ref['source_key'];
				if ( ! isset( $best[ $k ] ) || ( 'strong' === $ref['strength'] && 'strong' !== $best[ $k ][1]['strength'] ) ) {
					$best[ $k ] = array( $attachment, $ref );
				}
			}
		}
		foreach ( $best as $entry ) {
			list( $attachment, $ref ) = $entry;
			$refs->add( $attachment, $ref['strength'], $ref['source_type'], $ref['source_id'], $ref['source_key'], $ref['context'], $ref['match_type'] );
		}
		Adapter_Coverage::merge( $this->generation, $this->adapter_reports );
		$this->pending = array();
	}
}

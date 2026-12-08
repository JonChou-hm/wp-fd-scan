<?php
/**
 * Upgrade and identifier migration routines.
 *
 * @package Neutrope_Quiz_Engine
 */

namespace Neutrope\QuizEngine;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Migrates pre-0.4.5 database identifiers to the WordPress.org-safe prefix.
 */
final class Upgrade {

	/** Current database identifier schema. */
	const SCHEMA_VERSION = '2';

	/** Schema version option. */
	const OPTION_SCHEMA_VERSION = 'ntqengine_schema_version';

	/** Immutable pre-migration snapshot option. */
	const OPTION_BACKUP = 'ntqengine_migration_045_backup';

	/** Last successful migration report option. */
	const OPTION_REPORT = 'ntqengine_migration_045_report';

	/** Last migration error option. */
	const OPTION_ERROR = 'ntqengine_migration_045_error';

	/** @var array<string,string> */
	private $post_type_map = array(
		'ql_question' => 'ntqengine_question',
		'ql_quiz_set' => 'ntqengine_quiz_set',
	);

	/** @var array<string,string> */
	private $taxonomy_map = array(
		'ql_certification' => 'ntqengine_cert',
		'ql_field'         => 'ntqengine_field',
		'ql_question_bank' => 'ntqengine_bank',
	);

	/** @var array<int,string> */
	private $legacy_shortcodes = array( 'ql_quiz', 'nqe_quiz', 'wpqe_quiz' );

	/**
	 * Run the migration when the stored schema is older than the current one.
	 *
	 * Plugin updates do not run activation hooks, so this method is called on
	 * every load and exits after one cheap option read once migration completes.
	 *
	 * @return bool True when canonical modules may start.
	 */
	public function maybe_upgrade() {
		if ( version_compare( (string) get_option( self::OPTION_SCHEMA_VERSION, '0' ), self::SCHEMA_VERSION, '>=' ) ) {
			return true;
		}

		global $wpdb;

		$lock_name = 'ntqengine_migrate_' . substr( md5( (string) $wpdb->prefix ), 0, 24 );
		$has_lock  = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, %d)', $lock_name, 30 ) );
		if ( 1 !== $has_lock ) {
			$this->record_error( 'lock_unavailable', __( 'データ移行の排他ロックを取得できませんでした。', 'neutrope-quiz-engine' ) );
			return false;
		}

		try {
			if ( version_compare( (string) get_option( self::OPTION_SCHEMA_VERSION, '0' ), self::SCHEMA_VERSION, '>=' ) ) {
				return true;
			}

			$inventory = $this->inventory();
			if ( ! $inventory['has_legacy_data'] ) {
				update_option( self::OPTION_SCHEMA_VERSION, self::SCHEMA_VERSION, false );
				delete_option( self::OPTION_ERROR );
				return true;
			}

			if ( ! $this->tables_support_transactions() ) {
				$this->record_error( 'non_transactional_tables', __( '対象テーブルがトランザクションに対応していません。', 'neutrope-quiz-engine' ) );
				return false;
			}

			$conflicts = $this->taxonomy_conflicts();
			if ( ! empty( $conflicts ) ) {
				$this->record_error(
					'taxonomy_conflict',
					__( '旧分類と新分類に同じタームIDが存在するため、自動移行を停止しました。', 'neutrope-quiz-engine' ),
					array( 'conflicts' => $conflicts )
				);
				return false;
			}

			$backup = $this->build_backup( $inventory );
			if ( ! $this->store_backup( $backup ) ) {
				$this->record_error( 'backup_failed', __( '移行前スナップショットを保存できませんでした。', 'neutrope-quiz-engine' ) );
				return false;
			}

			$result = $this->migrate( $inventory );
			if ( ! $result['success'] ) {
				$this->record_error( 'migration_failed', (string) $result['message'], array( 'db_error' => (string) $wpdb->last_error ) );
				return false;
			}

			update_option( self::OPTION_SCHEMA_VERSION, self::SCHEMA_VERSION, false );
			update_option( self::OPTION_REPORT, $result['report'], false );
			delete_option( self::OPTION_ERROR );

			wp_cache_flush();
			return true;
		} finally {
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock_name ) );
		}
	}

	/**
	 * Register an actionable administrator notice after a stopped migration.
	 *
	 * @return void
	 */
	public function register_error_notice() {
		add_action( 'admin_notices', array( $this, 'render_error_notice' ) );
	}

	/**
	 * Render the administrator notice.
	 *
	 * @return void
	 */
	public function render_error_notice() {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}

		$error = get_option( self::OPTION_ERROR, array() );
		if ( ! is_array( $error ) || empty( $error['message'] ) ) {
			return;
		}

		printf(
			'<div class="notice notice-error"><p><strong>%1$s</strong> %2$s</p></div>',
			esc_html__( 'Neutrope Quiz Engine の安全なデータ移行を停止しました。', 'neutrope-quiz-engine' ),
			esc_html( (string) $error['message'] )
		);
	}

	/**
	 * Collect exact rows affected by the migration.
	 *
	 * @return array<string,mixed>
	 */
	private function inventory() {
		global $wpdb;

		$post_types = array();
		foreach ( $this->post_type_map as $legacy => $canonical ) {
			$post_types[ $legacy ] = array_map(
				'intval',
				(array) $wpdb->get_col(
					$wpdb->prepare(
						"SELECT ID FROM {$wpdb->posts} WHERE post_type = %s ORDER BY ID ASC",
						$legacy
					)
				)
			);
		}

		$taxonomies = array();
		foreach ( $this->taxonomy_map as $legacy => $canonical ) {
			$taxonomies[ $legacy ] = array_map(
				'intval',
				(array) $wpdb->get_col(
					$wpdb->prepare(
						"SELECT term_taxonomy_id FROM {$wpdb->term_taxonomy} WHERE taxonomy = %s ORDER BY term_taxonomy_id ASC",
						$legacy
					)
				)
			);
		}

		$content_rows = $this->find_legacy_shortcode_content();
		$legacy_total = array_sum( array_map( 'count', $post_types ) )
			+ array_sum( array_map( 'count', $taxonomies ) )
			+ count( $content_rows );

		return array(
			'post_types'      => $post_types,
			'taxonomies'      => $taxonomies,
			'content_rows'    => $content_rows,
			'has_legacy_data' => $legacy_total > 0,
		);
	}

	/**
	 * Find posts whose content contains an executable legacy shortcode.
	 *
	 * @return array<int,array{id:int,content:string,migrated_content:string}>
	 */
	private function find_legacy_shortcode_content() {
		global $wpdb;

		$where = array();
		$args  = array();
		foreach ( $this->legacy_shortcodes as $shortcode ) {
			$where[] = 'post_content LIKE %s';
			$args[]  = '%[' . $wpdb->esc_like( $shortcode ) . '%';
		}

		$sql  = "SELECT ID, post_content FROM {$wpdb->posts} WHERE " . implode( ' OR ', $where ) . ' ORDER BY ID ASC';
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, $args ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Placeholders are generated from a fixed internal list.
		$out  = array();

		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$content  = (string) $row['post_content'];
			$migrated = $this->replace_legacy_shortcodes( $content );
			if ( $migrated === $content ) {
				continue;
			}

			$out[] = array(
				'id'               => (int) $row['ID'],
				'content'          => $content,
				'migrated_content' => $migrated,
			);
		}

		return $out;
	}

	/**
	 * Replace executable legacy shortcode tags while preserving escaped tags.
	 *
	 * @param string $content Post content.
	 * @return string
	 */
	private function replace_legacy_shortcodes( $content ) {
		$pattern = '/' . get_shortcode_regex( $this->legacy_shortcodes ) . '/s';

		return (string) preg_replace_callback(
			$pattern,
			function ( $matches ) {
				if ( '[' === $matches[1] && ']' === $matches[6] ) {
					return $matches[0];
				}

				return (string) preg_replace_callback(
					'/\[\/?' . preg_quote( $matches[2], '/' ) . '(?=[\s\]\/])/u',
					static function ( $tag_match ) {
						return false !== strpos( $tag_match[0], '[/' ) ? '[/ntqengine_quiz' : '[ntqengine_quiz';
					},
					$matches[0]
				);
			},
			$content
		);
	}

	/**
	 * Detect duplicate term IDs that would violate the taxonomy unique key.
	 *
	 * @return array<string,array<int,int>>
	 */
	private function taxonomy_conflicts() {
		global $wpdb;

		$conflicts = array();
		foreach ( $this->taxonomy_map as $legacy => $canonical ) {
			$term_ids = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT legacy.term_id
					FROM {$wpdb->term_taxonomy} legacy
					INNER JOIN {$wpdb->term_taxonomy} canonical ON canonical.term_id = legacy.term_id
					WHERE legacy.taxonomy = %s AND canonical.taxonomy = %s
					ORDER BY legacy.term_id ASC",
					$legacy,
					$canonical
				)
			);
			if ( ! empty( $term_ids ) ) {
				$conflicts[ $legacy ] = array_map( 'intval', $term_ids );
			}
		}

		return $conflicts;
	}

	/**
	 * Verify that every mutated table supports rollback.
	 *
	 * @return bool
	 */
	private function tables_support_transactions() {
		global $wpdb;

		foreach ( array( $wpdb->posts, $wpdb->term_taxonomy ) as $table ) {
			$row = $wpdb->get_row( $wpdb->prepare( 'SHOW TABLE STATUS WHERE Name = %s', $table ), ARRAY_A );
			if ( ! is_array( $row ) || 'INNODB' !== strtoupper( (string) ( $row['Engine'] ?? '' ) ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Build the immutable recovery snapshot.
	 *
	 * @param array<string,mixed> $inventory Migration inventory.
	 * @return array<string,mixed>
	 */
	private function build_backup( $inventory ) {
		$content = array();
		foreach ( $inventory['content_rows'] as $row ) {
			$content[ (int) $row['id'] ] = (string) $row['content'];
		}

		return array(
			'created_gmt' => gmdate( 'c' ),
			'plugin_version' => defined( 'NTQENGINE_VERSION' ) ? NTQENGINE_VERSION : '',
			'post_types'  => $inventory['post_types'],
			'taxonomies'  => $inventory['taxonomies'],
			'post_content' => $content,
		);
	}

	/**
	 * Store the snapshot once and never overwrite it on a retry.
	 *
	 * @param array<string,mixed> $backup Snapshot.
	 * @return bool
	 */
	private function store_backup( $backup ) {
		$existing = get_option( self::OPTION_BACKUP, null );
		if ( is_array( $existing ) && ! empty( $existing['created_gmt'] ) ) {
			return true;
		}

		return add_option( self::OPTION_BACKUP, $backup, '', false );
	}

	/**
	 * Execute the migration in one database transaction.
	 *
	 * @param array<string,mixed> $inventory Migration inventory.
	 * @return array{success:bool,message:string,report:array<string,mixed>}
	 */
	private function migrate( $inventory ) {
		global $wpdb;

		if ( false === $wpdb->query( 'START TRANSACTION' ) ) {
			return array( 'success' => false, 'message' => __( 'データベーストランザクションを開始できませんでした。', 'neutrope-quiz-engine' ), 'report' => array() );
		}

		$report = array(
			'started_gmt'       => gmdate( 'c' ),
			'post_types'        => array(),
			'taxonomies'        => array(),
			'shortcode_posts'   => 0,
			'shortcode_changes' => 0,
		);

		foreach ( $this->post_type_map as $legacy => $canonical ) {
			$updated = $wpdb->query(
				$wpdb->prepare(
					"UPDATE {$wpdb->posts} SET post_type = %s WHERE post_type = %s",
					$canonical,
					$legacy
				)
			);
			if ( false === $updated ) {
				$wpdb->query( 'ROLLBACK' );
				return array( 'success' => false, 'message' => __( '投稿タイプの移行に失敗しました。', 'neutrope-quiz-engine' ), 'report' => $report );
			}
			$report['post_types'][ $legacy ] = (int) $updated;
		}

		foreach ( $this->taxonomy_map as $legacy => $canonical ) {
			$updated = $wpdb->query(
				$wpdb->prepare(
					"UPDATE {$wpdb->term_taxonomy} SET taxonomy = %s WHERE taxonomy = %s",
					$canonical,
					$legacy
				)
			);
			if ( false === $updated ) {
				$wpdb->query( 'ROLLBACK' );
				return array( 'success' => false, 'message' => __( '分類の移行に失敗しました。', 'neutrope-quiz-engine' ), 'report' => $report );
			}
			$report['taxonomies'][ $legacy ] = (int) $updated;
		}

		foreach ( $inventory['content_rows'] as $row ) {
			$updated = $wpdb->update(
				$wpdb->posts,
				array( 'post_content' => (string) $row['migrated_content'] ),
				array( 'ID' => (int) $row['id'], 'post_content' => (string) $row['content'] ),
				array( '%s' ),
				array( '%d', '%s' )
			);
			if ( 1 !== $updated ) {
				$wpdb->query( 'ROLLBACK' );
				return array( 'success' => false, 'message' => __( 'ショートコード本文の移行に失敗しました。', 'neutrope-quiz-engine' ), 'report' => $report );
			}
			++$report['shortcode_posts'];
			$report['shortcode_changes'] += $this->count_legacy_shortcodes( (string) $row['content'] );
		}

		$remaining = $this->inventory();
		if ( $remaining['has_legacy_data'] ) {
			$wpdb->query( 'ROLLBACK' );
			return array( 'success' => false, 'message' => __( '移行後検証で旧識別子が残っているため、変更を取り消しました。', 'neutrope-quiz-engine' ), 'report' => $report );
		}

		if ( false === $wpdb->query( 'COMMIT' ) ) {
			$wpdb->query( 'ROLLBACK' );
			return array( 'success' => false, 'message' => __( 'データベース変更を確定できませんでした。', 'neutrope-quiz-engine' ), 'report' => $report );
		}

		$report['completed_gmt'] = gmdate( 'c' );
		return array( 'success' => true, 'message' => '', 'report' => $report );
	}

	/**
	 * Count executable legacy shortcode occurrences.
	 *
	 * @param string $content Post content.
	 * @return int
	 */
	private function count_legacy_shortcodes( $content ) {
		$pattern = '/' . get_shortcode_regex( $this->legacy_shortcodes ) . '/s';
		$count   = 0;
		if ( preg_match_all( $pattern, $content, $matches, PREG_SET_ORDER ) ) {
			foreach ( $matches as $match ) {
				if ( '[' !== $match[1] || ']' !== $match[6] ) {
					++$count;
				}
			}
		}

		return $count;
	}

	/**
	 * Store a sanitized migration error for administrators and deploy tooling.
	 *
	 * @param string              $code    Stable error code.
	 * @param string              $message Human-readable message.
	 * @param array<string,mixed> $context Non-sensitive diagnostic context.
	 * @return void
	 */
	private function record_error( $code, $message, $context = array() ) {
		update_option(
			self::OPTION_ERROR,
			array(
				'code'        => sanitize_key( $code ),
				'message'     => sanitize_text_field( $message ),
				'context'     => $context,
				'created_gmt' => gmdate( 'c' ),
			),
			false
		);
	}
}

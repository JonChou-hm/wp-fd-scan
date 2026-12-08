<?php
/**
 * Read-only identifier diagnostics.
 *
 * @package Neutrope_Quiz_Engine
 */

namespace Neutrope\QuizEngine;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reports legacy identifier residue without changing site state.
 */
final class Doctor {

	/** @var bool */
	private static $registered = false;

	/** @var array<int,string> */
	private static $legacy_shortcodes = array( 'ql_quiz', 'nqe_quiz', 'wpqe_quiz' );

	/**
	 * Register the WP-CLI command once.
	 *
	 * @return void
	 */
	public static function register() {
		if ( self::$registered || ! defined( 'WP_CLI' ) || ! WP_CLI || ! class_exists( '\\WP_CLI' ) ) {
			return;
		}

		\WP_CLI::add_command( 'ntqengine doctor identifiers', array( __CLASS__, 'run_identifiers' ) );
		\WP_CLI::add_command( 'ntqengine doctor pass-modes', array( __CLASS__, 'run_pass_modes' ) );
		self::$registered = true;
	}

	/**
	 * Classify one saved score threshold.
	 *
	 * The score mode compares the threshold with the number of correct answers,
	 * so a threshold meant as "60 points out of 100" is read as "60 questions
	 * right". That mistake is invisible in the settings screen but decides the
	 * verdict, so each row says which shape it has. These are advisories about
	 * intent, not errors: every one of them is a valid setting for someone.
	 *
	 * @param int $pass_value Saved threshold.
	 * @param int $count      Saved question count target; zero means every
	 *                        question in the bank, which is not known here.
	 * @return string
	 */
	public static function classify_score_threshold( $pass_value, $count ) {
		if ( $pass_value <= 0 ) {
			// 0 以下は誰でも通る。合格判定を外し忘れている可能性がある。
			return 'no_threshold';
		}
		if ( $count <= 0 ) {
			// 出題数が「バンクの全問」なので、ここでは比べられない。
			return 'count_dynamic';
		}
		if ( $pass_value > $count ) {
			return 'unreachable';
		}
		if ( $pass_value === $count ) {
			return 'perfect_required';
		}

		return 'ok';
	}

	/**
	 * List quiz sets that use the legacy score mode (correct-count threshold).
	 *
	 * This command is intentionally read-only. It lets an operator review whether
	 * a saved threshold was intended as a correct-count or as a weighted score.
	 *
	 * @param array<int,string>    $args       Positional arguments.
	 * @param array<string,string> $assoc_args Named arguments.
	 * @return void
	 */
	public static function run_pass_modes( $args, $assoc_args ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed
		$sets = get_posts(
			array(
				'post_type'      => 'ntqengine_quiz_set',
				'post_status'    => 'any',
				'posts_per_page' => -1,
				'orderby'        => 'ID',
				'order'          => 'ASC',
				'meta_key'       => 'ql_set_pass_mode', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value'     => 'score', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			)
		);

		$rows     = array();
		$concerns = array(
			'perfect_required' => 0,
			'unreachable'      => 0,
			'no_threshold'     => 0,
			'count_dynamic'    => 0,
		);
		foreach ( $sets as $set ) {
			$pass_value = max( 0, (int) get_post_meta( $set->ID, 'ql_set_pass_value', true ) );
			$count      = max( 0, (int) get_post_meta( $set->ID, 'ql_set_question_count', true ) );
			$concern    = self::classify_score_threshold( $pass_value, $count );
			if ( isset( $concerns[ $concern ] ) ) {
				++$concerns[ $concern ];
			}

			$rows[] = array(
				'id'                    => (int) $set->ID,
				'status'                => (string) $set->post_status,
				'title'                 => get_the_title( $set ),
				'pass_mode'             => 'score',
				'pass_value'            => $pass_value,
				'question_count_target' => $count,
				'concern'               => $concern,
			);
		}

		// status は clean のまま。どの形も設定としては成り立つので、
		// 誤りとして扱わず、見直す手がかりとして数だけ添える。
		$payload = array(
			'status'       => 'clean',
			'semantics'    => 'correct_count',
			'mutated'      => false,
			'score_sets'   => count( $rows ),
			'concerns'     => $concerns,
			'sets'         => $rows,
		);
		$json = wp_json_encode( $payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		if ( false === $json ) {
			\WP_CLI::line( '{"status":"db_error","message":"Unable to encode doctor result."}' );
			\WP_CLI::halt( 2 );
		}

		\WP_CLI::line( $json );
		\WP_CLI::halt( 0 );
	}

	/**
	 * Inspect identifiers and print one JSON object.
	 *
	 * @param array<int,string>    $args       Positional arguments.
	 * @param array<string,string> $assoc_args Named arguments.
	 * @return void
	 */
	public static function run_identifiers( $args, $assoc_args ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed
		$result = self::inspect();
		$json   = wp_json_encode( $result['payload'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );

		if ( false === $json ) {
			\WP_CLI::line( '{"status":"db_error","message":"Unable to encode doctor result."}' );
			\WP_CLI::halt( 2 );
		}

		\WP_CLI::line( $json );
		\WP_CLI::halt( (int) $result['exit_code'] );
	}

	/**
	 * Perform the read-only database inspection.
	 *
	 * @return array{exit_code:int,payload:array<string,mixed>}
	 */
	private static function inspect() {
		global $wpdb;

		$errors      = array();
		$post_types  = array();
		$taxonomies  = array();
		$post_type_ids = array( 'ql_question', 'ql_quiz_set' );
		$taxonomy_ids  = array( 'ql_certification', 'ql_field', 'ql_question_bank' );

		foreach ( $post_type_ids as $post_type ) {
			$post_types[ $post_type ] = self::count_value( $wpdb->posts, 'post_type', $post_type, $errors );
		}
		foreach ( $taxonomy_ids as $taxonomy ) {
			$taxonomies[ $taxonomy ] = self::count_value( $wpdb->term_taxonomy, 'taxonomy', $taxonomy, $errors );
		}

		$shortcode_posts = self::count_legacy_shortcode_posts( $errors );
		$legacy_total    = array_sum( $post_types ) + array_sum( $taxonomies ) + $shortcode_posts;
		$schema_version  = (string) get_option( 'ntqengine_schema_version', '0' );

		$payload = array(
			'status'         => 'clean',
			'schema_version' => $schema_version,
			'legacy_total'   => (int) $legacy_total,
			'legacy'         => array(
				'post_types'      => $post_types,
				'taxonomies'      => $taxonomies,
				'shortcode_posts' => (int) $shortcode_posts,
			),
		);

		if ( ! empty( $errors ) ) {
			$payload['status']  = 'db_error';
			$payload['message'] = 'Database inspection failed.';
			$payload['errors']  = array_values( array_unique( $errors ) );
			return array( 'exit_code' => 2, 'payload' => $payload );
		}

		if ( $legacy_total > 0 ) {
			$payload['status'] = version_compare( $schema_version, '2', '>=' ) ? 'schema2_legacy_residue' : 'legacy_residue';
			return array( 'exit_code' => 1, 'payload' => $payload );
		}

		return array( 'exit_code' => 0, 'payload' => $payload );
	}

	/**
	 * Count rows matching one fixed identifier value.
	 *
	 * @param string            $table  Database table.
	 * @param string            $column Fixed identifier column.
	 * @param string            $value  Identifier value.
	 * @param array<int,string> $errors Error accumulator.
	 * @return int
	 */
	private static function count_value( $table, $column, $value, &$errors ) {
		global $wpdb;

		$allowed = array(
			$wpdb->posts         => array( 'post_type' ),
			$wpdb->term_taxonomy => array( 'taxonomy' ),
		);
		if ( ! isset( $allowed[ $table ] ) || ! in_array( $column, $allowed[ $table ], true ) ) {
			$errors[] = 'invalid_doctor_query';
			return 0;
		}

		$wpdb->last_error = '';
		$count = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM `{$table}` WHERE `{$column}` = %s",
				$value
			)
		);
		if ( null === $count || '' !== (string) $wpdb->last_error ) {
			$errors[] = 'count_' . sanitize_key( $value );
			return 0;
		}

		return (int) $count;
	}

	/**
	 * Count posts containing at least one executable legacy shortcode.
	 *
	 * @param array<int,string> $errors Error accumulator.
	 * @return int
	 */
	private static function count_legacy_shortcode_posts( &$errors ) {
		global $wpdb;

		$where = array();
		$args  = array();
		foreach ( self::$legacy_shortcodes as $shortcode ) {
			$where[] = 'post_content LIKE %s';
			$args[]  = '%[' . $wpdb->esc_like( $shortcode ) . '%';
		}

		$sql = "SELECT ID, post_content FROM {$wpdb->posts} WHERE " . implode( ' OR ', $where ) . ' ORDER BY ID ASC';
		$wpdb->last_error = '';
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, $args ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Placeholders come from a fixed internal list.
		if ( ! is_array( $rows ) || '' !== (string) $wpdb->last_error ) {
			$errors[] = 'legacy_shortcode_posts';
			return 0;
		}

		$pattern = '/' . get_shortcode_regex( self::$legacy_shortcodes ) . '/s';
		$count   = 0;
		foreach ( $rows as $row ) {
			$matches = array();
			if ( ! preg_match_all( $pattern, (string) $row['post_content'], $matches, PREG_SET_ORDER ) ) {
				continue;
			}
			foreach ( $matches as $match ) {
				if ( '[' !== $match[1] || ']' !== $match[6] ) {
					++$count;
					break;
				}
			}
		}

		return $count;
	}
}

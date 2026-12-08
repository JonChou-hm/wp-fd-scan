<?php
/**
 * Bounded live raw database reads for one standalone-file assessment.
 *
 * @package SafeMediaCleaner
 */

namespace SafeMediaCleaner;

defined( 'ABSPATH' ) || exit;

/** No object hydration, postmeta LIKE searches or persisted clearance results. */
final class File_Reference_Sources {
	const ROWS  = 2000;
	const BYTES = 4194304;
	const VALUE = 65536;

	/**
	 * Return only fixed internal source table/column fragments.
	 *
	 * @throws \RuntimeException Invalid state or failed safety validation.
	 */
	public static function specs(): array {
		global $wpdb;
		return array(
			'posts'       => array( $wpdb->posts, 'ID', 'ID', "'content'", 'post_content', 'post_excerpt', '1=1' ),
			'post_titles' => array( $wpdb->posts, 'ID', 'ID', "'title'", 'post_title', "''", '1=1' ),
			'taxonomy'    => array( $wpdb->term_taxonomy, 'term_taxonomy_id', 'term_id', "'description'", 'description', "''", '1=1' ),
			'comments'    => array( $wpdb->comments, 'comment_ID', 'comment_ID', "'content'", 'comment_content', "''", '1=1' ),
			'commentmeta' => array( $wpdb->commentmeta, 'meta_id', 'comment_id', 'meta_key', 'meta_value', "''", '1=1' ),
			'postmeta'    => array( $wpdb->postmeta, 'meta_id', 'post_id', 'meta_key', 'meta_value', "''", "meta_key NOT LIKE '\\_safe\\_media\\_cleaner\\_%'" ),
			'termmeta'    => array( $wpdb->termmeta, 'meta_id', 'term_id', 'meta_key', 'meta_value', "''", '1=1' ),
			'usermeta'    => array( $wpdb->usermeta, 'umeta_id', 'user_id', 'meta_key', 'meta_value', "''", '1=1' ),
			'options'     => array( $wpdb->options, 'option_id', 'option_id', 'option_name', 'option_value', "''", "option_name NOT LIKE 'safe\\_media\\_cleaner\\_%' AND option_name NOT LIKE '\\_transient\\_%' AND option_name NOT LIKE '\\_site\\_transient\\_%' AND option_name NOT IN ('cron','elementor_log')" ),
		);
	}

	/**
	 * Inspect supported source tables under a shared request work budget.
	 *
	 * @param string $path Candidate path.
	 * @return array Hits, coverage and explicit gaps (never source values).
	 * @throws \RuntimeException Invalid state or failed safety validation.
	 */
	public static function inspect( string $path ): array {
		global $wpdb;
		$specs = self::specs();
		$out   = array(
			'hits'            => array(),
			'rows'            => 0,
			'bytes'           => 0,
			'complete'        => true,
			'gaps'            => array(),
			'hits_limit'      => false,
			'ownership_match' => false,
		);
		$until = microtime( true ) + 2.5;
		foreach ( $specs as $type => $spec ) {
			list( $table, $key, $source, $field, $value, $extra, $where ) = $spec;
			$after = 0;
			do {
				if ( self::ROWS <= $out['rows'] || self::BYTES <= $out['bytes'] || microtime( true ) > $until ) {
					$out['gaps'][] = 'request_budget';
					break 2; }
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- All identifiers/where fragments are fixed above; bounded raw windows and server-owned cursor, never user SQL.
				$rows = $wpdb->get_results( $wpdb->prepare( "SELECT {$key} AS cursor_id,{$source} AS source_id,LEFT({$field},191) AS field,IF(OCTET_LENGTH({$value})<=%d,{$value},NULL) AS value,IF(OCTET_LENGTH({$extra})<=%d,{$extra},NULL) AS extra FROM {$table} WHERE {$where} AND {$key}>%d ORDER BY {$key} LIMIT 25", self::VALUE, self::VALUE, $after ), ARRAY_A );
				if ( $wpdb->last_error || ! is_array( $rows ) ) {
					$out['gaps'][] = 'database_read';
					break 2; }
				foreach ( $rows as $row ) {
					if ( self::ROWS <= $out['rows'] ) {
						$out['gaps'][] = 'request_budget';
						break 3;
					}
					$after = (int) $row['cursor_id'];
					++$out['rows'];
					foreach ( array( 'value', 'extra' ) as $slot ) {
						if ( ! is_string( $row[ $slot ] ) ) {
							$out['gaps'][] = 'oversized_value';
							continue; }
						if ( self::BYTES - $out['bytes'] < strlen( $row[ $slot ] ) || microtime( true ) > $until ) {
							$out['gaps'][] = 'request_budget';
							break 4; }
						$out['bytes'] += strlen( $row[ $slot ] );
						$match         = File_Reference_Match::inspect( $row[ $slot ], $path );
						if ( ! $match['complete'] ) {
							$out['gaps'][] = 'decode_limit'; }
						if ( $match['match'] ) {
							$owned                  = 'postmeta' === $type && in_array( $row['field'], array( '_wp_attached_file', '_wp_attachment_metadata', '_wp_attachment_backup_sizes' ), true );
							$out['ownership_match'] = $out['ownership_match'] || $owned;
							if ( count( $out['hits'] ) < 20 ) {
								$out['hits'][] = array(
									'kind'        => $owned ? 'ownership_match' : 'reference_match',
									'source_type' => $type,
									'source_id'   => (int) $row['source_id'],
									'field'       => 'extra' === $slot ? 'excerpt' : $row['field'],
									'match'       => $match['match'],
								);
							} else {
								$out['hits_limit'] = true;
							}
						}
					}
				}
				$count = count( $rows );
			} while ( 25 === $count );
		}
		if ( is_multisite() ) {
			$out['gaps'][] = 'network_options_not_checked'; }
		$out['gaps']     = array_values( array_unique( $out['gaps'] ) );
		$out['complete'] = ! $out['gaps'];
		return $out;
	}
}

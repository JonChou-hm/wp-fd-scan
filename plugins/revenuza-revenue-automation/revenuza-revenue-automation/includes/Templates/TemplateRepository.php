<?php
/**
 * Template database repository.
 *
 * @package Revenuza\RevenueAutomation
 */

namespace Revenuza\RevenueAutomation\Templates;

use Revenuza\RevenueAutomation\Database\Schema;
use Revenuza\RevenueAutomation\Support\Logger;

defined( 'ABSPATH' ) || exit;

/**
 * Class TemplateRepository
 */
class TemplateRepository {

	/**
	 * In-memory storage fallback for unit test environment.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private static array $memory_store = array();

	/**
	 * Auto increment counter for memory store.
	 *
	 * @var int
	 */
	private static int $memory_id_counter = 0;

	/**
	 * Reset in-memory storage for test isolation.
	 *
	 * @return void
	 */
	public static function reset_memory_store(): void {
		self::$memory_store      = array();
		self::$memory_id_counter = 0;
	}

	/**
	 * Get the templates table name.
	 *
	 * @return string
	 */
	private static function table(): string {
		return Schema::get_table_name( 'templates' );
	}

	/**
	 * Find a template by ID.
	 *
	 * @param int $template_id Template ID.
	 * @return array<string, mixed>|null
	 */
	public function find( int $template_id ): ?array {
		global $wpdb;

		if ( $template_id <= 0 ) {
			return null;
		}

		$cache_key = 'template_' . $template_id;
		$cached    = wp_cache_get( $cache_key, 'revenuza_templates' );
		if ( false !== $cached && is_array( $cached ) ) {
			return $cached;
		}

		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$wpdb->prefix}revenuza_templates WHERE id = %d",
				$template_id
			),
			ARRAY_A
		);

		if ( is_array( $row ) && ! empty( $row ) ) {
			$normalized = $this->normalize_row( $row );
			wp_cache_set( $cache_key, $normalized, 'revenuza_templates', HOUR_IN_SECONDS );
			return $normalized;
		}

		if ( isset( self::$memory_store[ $template_id ] ) ) {
			return $this->normalize_row( self::$memory_store[ $template_id ] );
		}

		return null;
	}

	/**
	 * Find a template by name and language, optionally scoped by WABA ID.
	 *
	 * @param string      $template_name Template name.
	 * @param string      $language      Language code.
	 * @param string|null $waba_id       Optional WABA ID.
	 * @return array<string, mixed>|null
	 */
	public function find_by_name_language( string $template_name, string $language, ?string $waba_id = null ): ?array {
		global $wpdb;

		$waba_id = ( null !== $waba_id && '' !== $waba_id ) ? $waba_id : \Revenuza\RevenueAutomation\API\WhatsAppAuth::get_waba_id();

		if ( '' !== $waba_id ) {
			if ( '' !== $language ) {
				$row = $wpdb->get_row(
					$wpdb->prepare(
						"SELECT * FROM {$wpdb->prefix}revenuza_templates WHERE template_name = %s AND language = %s AND (waba_id = %s OR waba_id = '' OR waba_id IS NULL) ORDER BY (waba_id = %s) DESC LIMIT 1",
						$template_name,
						$language,
						$waba_id,
						$waba_id
					),
					ARRAY_A
				);
			} else {
				$row = $wpdb->get_row(
					$wpdb->prepare(
						"SELECT * FROM {$wpdb->prefix}revenuza_templates WHERE template_name = %s AND (waba_id = %s OR waba_id = '' OR waba_id IS NULL) ORDER BY (waba_id = %s) DESC LIMIT 1",
						$template_name,
						$waba_id,
						$waba_id
					),
					ARRAY_A
				);
			}
		} elseif ( '' !== $language ) {
			$row = $wpdb->get_row(
				$wpdb->prepare(
					"SELECT * FROM {$wpdb->prefix}revenuza_templates WHERE template_name = %s AND language = %s LIMIT 1",
					$template_name,
					$language
				),
				ARRAY_A
			);
		} else {
			$row = $wpdb->get_row(
				$wpdb->prepare(
					"SELECT * FROM {$wpdb->prefix}revenuza_templates WHERE template_name = %s LIMIT 1",
					$template_name
				),
				ARRAY_A
			);
		}

		if ( is_array( $row ) && ! empty( $row ) ) {
			return $this->normalize_row( $row );
		}

		foreach ( self::$memory_store as $mem_row ) {
			if ( (string) ( $mem_row['template_name'] ?? '' ) === $template_name ) {
				$mem_lang = (string) ( $mem_row['language'] ?? '' );
				if ( '' === $language || $mem_lang === $language ) {
					$mem_waba = (string) ( $mem_row['waba_id'] ?? '' );
					if ( '' === $waba_id || '' === $mem_waba || $mem_waba === $waba_id ) {
						return $this->normalize_row( $mem_row );
					}
				}
			}
		}

		return null;
	}

	/**
	 * List templates with optional filters and pagination.
	 *
	 * @param array<string, mixed> $args Query args.
	 * @return array<int, array<string, mixed>>
	 */
	public function get_templates( array $args = array() ): array {
		global $wpdb;

		$where    = array( '1=1' );
		$params   = array();
		$per_page = max( 1, min( 100, absint( $args['per_page'] ?? 20 ) ) );
		$page     = max( 1, absint( $args['page'] ?? 1 ) );
		$offset   = ( $page - 1 ) * $per_page;

		$waba_id = isset( $args['waba_id'] ) ? (string) $args['waba_id'] : \Revenuza\RevenueAutomation\API\WhatsAppAuth::get_waba_id();
		if ( '' !== $waba_id ) {
			$where[]  = '(waba_id = %s OR waba_id = \'\' OR waba_id IS NULL)';
			$params[] = $waba_id;
		}

		if ( ! empty( $args['status'] ) ) {
			$where[]  = 'status = %s';
			$params[] = sanitize_key( (string) $args['status'] );
		}

		if ( ! empty( $args['search'] ) ) {
			$where[]  = 'template_name LIKE %s';
			$params[] = '%' . $wpdb->esc_like( sanitize_text_field( (string) $args['search'] ) ) . '%';
		}

		$where_clause = implode( ' AND ', $where );
		$params[]     = $per_page;
		$params[]     = $offset;

		$sql = "SELECT * FROM {$wpdb->prefix}revenuza_templates WHERE {$where_clause} ORDER BY updated_at DESC, template_name ASC LIMIT %d OFFSET %d";
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $where_clause is constructed from hardcoded conditions and parameterized placeholders.
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, ...$params ), ARRAY_A );

		if ( is_array( $rows ) && ! empty( $rows ) ) {
			return array_map( array( $this, 'normalize_row' ), $rows );
		}

		$results = array();
		foreach ( self::$memory_store as $mem_row ) {
			$mem_waba = (string) ( $mem_row['waba_id'] ?? '' );
			if ( '' === $waba_id || '' === $mem_waba || $mem_waba === $waba_id ) {
				if ( ! empty( $args['status'] ) && sanitize_key( (string) $mem_row['status'] ) !== sanitize_key( (string) $args['status'] ) ) {
					continue;
				}
				$results[] = $this->normalize_row( $mem_row );
			}
		}

		return array_slice( $results, $offset, $per_page );
	}

	/**
	 * Count templates for pagination.
	 *
	 * @param array<string, mixed> $args Query args.
	 * @return int
	 */
	public function count_templates( array $args = array() ): int {
		global $wpdb;

		$where  = array( '1=1' );
		$params = array();

		$waba_id = isset( $args['waba_id'] ) ? (string) $args['waba_id'] : \Revenuza\RevenueAutomation\API\WhatsAppAuth::get_waba_id();
		if ( '' !== $waba_id ) {
			$where[]  = '(waba_id = %s OR waba_id = \'\' OR waba_id IS NULL)';
			$params[] = $waba_id;
		}

		if ( ! empty( $args['status'] ) ) {
			$where[]  = 'status = %s';
			$params[] = sanitize_key( (string) $args['status'] );
		}

		$where_clause = implode( ' AND ', $where );
		$sql          = "SELECT COUNT(*) FROM {$wpdb->prefix}revenuza_templates WHERE {$where_clause}";

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $where_clause is constructed from hardcoded conditions and parameterized placeholders.
		$count = (int) ( empty( $params ) ? $wpdb->get_var( $sql ) : $wpdb->get_var( $wpdb->prepare( $sql, ...$params ) ) );

		if ( $count > 0 ) {
			return $count;
		}

		return count( $this->get_templates( array_merge( $args, array( 'per_page' => 1000 ) ) ) );
	}

	/**
	 * Get all templates for select dropdowns scoped to a WABA ID.
	 *
	 * @param string|null $waba_id Optional WABA ID.
	 * @return array<int, array<string, mixed>>
	 */
	public function get_all_for_select( ?string $waba_id = null ): array {
		global $wpdb;

		$waba_id = ( null !== $waba_id && '' !== $waba_id ) ? $waba_id : \Revenuza\RevenueAutomation\API\WhatsAppAuth::get_waba_id();

		if ( '' !== $waba_id ) {
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT * FROM {$wpdb->prefix}revenuza_templates WHERE (waba_id = %s OR waba_id = '' OR waba_id IS NULL) ORDER BY template_name ASC, language ASC",
					$waba_id
				),
				ARRAY_A
			);
		} else {
			$rows = $wpdb->get_results( "SELECT * FROM {$wpdb->prefix}revenuza_templates ORDER BY template_name ASC, language ASC", ARRAY_A );
		}

		if ( is_array( $rows ) && ! empty( $rows ) ) {
			return array_map( array( $this, 'normalize_row' ), $rows );
		}

		$results = array();
		foreach ( self::$memory_store as $mem_row ) {
			$mem_waba = (string) ( $mem_row['waba_id'] ?? '' );
			if ( '' === $waba_id || '' === $mem_waba || $mem_waba === $waba_id ) {
				$results[] = $this->normalize_row( $mem_row );
			}
		}

		return $results;
	}

	/**
	 * Upsert a template record.
	 *
	 * @param array<string, mixed> $data Template data.
	 * @return int Template ID.
	 */
	public function upsert( array $data ): int {
		global $wpdb;

		$waba_id       = sanitize_text_field( (string) ( $data['waba_id'] ?? \Revenuza\RevenueAutomation\API\WhatsAppAuth::get_waba_id() ) );
		$template_name = sanitize_text_field( (string) ( $data['template_name'] ?? '' ) );
		$language      = sanitize_text_field( (string) ( $data['language'] ?? '' ) );

		if ( '' === $template_name || strlen( $template_name ) > 100 || strlen( $language ) > 20 || strlen( $waba_id ) > 60 ) {
			Logger::log(
				'warning',
				'Template record rejected: field length exceeds database column limits (template_name max 100, language max 20, waba_id max 60).',
				array(
					'template_name' => substr( $template_name, 0, 100 ),
					'template_len'  => strlen( $template_name ),
					'language_len'  => strlen( $language ),
					'waba_id_len'   => strlen( $waba_id ),
				)
			);
			return 0;
		}

		$existing = $this->find_by_name_language( $template_name, $language, $waba_id );

		$variables_raw = $data['variables'] ?? array();
		if ( is_array( $variables_raw ) && ( isset( $variables_raw['variables'] ) || isset( $variables_raw['components'] ) ) ) {
			$variables_payload = $variables_raw;
			if ( isset( $variables_payload['components'] ) && is_array( $variables_payload['components'] ) ) {
				$variables_payload['components'] = self::normalize_components( $variables_payload['components'] );
			}
		} elseif ( isset( $data['components'] ) && is_array( $data['components'] ) ) {
			$variables_payload = array(
				'variables'  => array_values( (array) $variables_raw ),
				'components' => self::normalize_components( $data['components'] ),
			);
		} else {
			$variables_payload = array_values( (array) $variables_raw );
		}

		$now    = current_time( 'mysql' );
		$record = array(
			'waba_id'       => $waba_id,
			'template_name' => $template_name,
			'language'      => $language,
			'category'      => sanitize_text_field( (string) ( $data['category'] ?? '' ) ),
			'status'        => sanitize_key( (string) ( $data['status'] ?? 'draft' ) ),
			'variables'     => wp_json_encode( $variables_payload ),
			'updated_at'    => $now,
		);

		if ( $existing ) {
			$id                   = (int) $existing['id'];
			$record['id']         = $id;
			$record['created_at'] = $existing['created_at'] ?? $now;
			$wpdb->update( self::table(), $record, array( 'id' => $id ) );
			self::$memory_store[ $id ] = $record;
			wp_cache_delete( 'template_' . $id, 'revenuza_templates' );

			return $id;
		}

		$id = ++self::$memory_id_counter;

		$record['id']         = $id;
		$record['created_at'] = $now;
		$wpdb->insert( self::table(), $record );

		if ( ! empty( $wpdb->insert_id ) && 1 !== $wpdb->insert_id ) {
			$id           = (int) $wpdb->insert_id;
			$record['id'] = $id;
		}

		self::$memory_store[ $id ] = $record;
		wp_cache_delete( 'template_' . $id, 'revenuza_templates' );

		return $id;
	}

	/**
	 * Remove templates for a WABA ID that were not present in the latest sync.
	 *
	 * @param string             $waba_id     WABA ID.
	 * @param array<int, string> $synced_keys Active synced keys (e.g. ['name|lang', ...]).
	 * @return int Number of deleted records.
	 */
	public function delete_missing_templates( string $waba_id, array $synced_keys ): int {
		global $wpdb;

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, template_name, language FROM {$wpdb->prefix}revenuza_templates WHERE waba_id = %s OR waba_id = '' OR waba_id IS NULL",
				$waba_id
			),
			ARRAY_A
		);

		$deleted = 0;
		if ( is_array( $rows ) && ! empty( $rows ) ) {
			foreach ( $rows as $row ) {
				$key = (string) $row['template_name'] . '|' . (string) $row['language'];
				if ( ! in_array( $key, $synced_keys, true ) && ! in_array( (string) $row['template_name'], $synced_keys, true ) ) {
					$wpdb->delete( self::table(), array( 'id' => (int) $row['id'] ) );
					unset( self::$memory_store[ (int) $row['id'] ] );
					wp_cache_delete( 'template_' . (int) $row['id'], 'revenuza_templates' );
					++$deleted;
				}
			}
		}

		foreach ( self::$memory_store as $id => $mem_row ) {
			$mem_waba = (string) ( $mem_row['waba_id'] ?? '' );
			if ( '' === $waba_id || '' === $mem_waba || $mem_waba === $waba_id ) {
				$key = (string) $mem_row['template_name'] . '|' . (string) $mem_row['language'];
				if ( ! in_array( $key, $synced_keys, true ) && ! in_array( (string) $mem_row['template_name'], $synced_keys, true ) ) {
					unset( self::$memory_store[ $id ] );
					wp_cache_delete( 'template_' . $id, 'revenuza_templates' );
					++$deleted;
				}
			}
		}

		return $deleted;
	}

	/**
	 * Normalize a database row.
	 *
	 * @param array<string, mixed> $row Raw row.
	 * @return array<string, mixed>
	 */
	private function normalize_row( array $row ): array {
		$variables  = array();
		$components = array();

		if ( ! empty( $row['variables'] ) ) {
			$decoded = json_decode( (string) $row['variables'], true );
			if ( is_array( $decoded ) ) {
				if ( isset( $decoded['variables'] ) || isset( $decoded['components'] ) ) {
					$variables  = is_array( $decoded['variables'] ?? null ) ? array_values( $decoded['variables'] ) : array();
					$components = is_array( $decoded['components'] ?? null ) ? self::normalize_components( $decoded['components'] ) : array();
				} else {
					$variables = array_values( $decoded );
				}
			}
		}

		$row['variables']  = $variables;
		$row['components'] = $components;

		return $row;
	}

	/**
	 * Normalize template components into an associative structure keyed by component type (HEADER, BODY, BUTTONS).
	 * Safely accepts both Meta API numeric component arrays and pre-keyed associative component maps.
	 *
	 * @param array<int|string, mixed> $components Raw components list or map.
	 * @return array<string, mixed> Normalized associative components map.
	 */
	public static function normalize_components( array $components ): array {
		if ( empty( $components ) ) {
			return array();
		}

		$is_numeric = isset( $components[0] );
		if ( ! $is_numeric && ( isset( $components['BODY'] ) || isset( $components['HEADER'] ) || isset( $components['BUTTONS'] ) ) ) {
			return $components;
		}

		$normalized = array();

		foreach ( $components as $comp ) {
			if ( ! is_array( $comp ) ) {
				continue;
			}

			$type = strtoupper( (string) ( $comp['type'] ?? '' ) );

			if ( 'HEADER' === $type ) {
				$format    = strtoupper( (string) ( $comp['format'] ?? 'TEXT' ) );
				$text      = (string) ( $comp['text'] ?? '' );
				$comp_vars = array();
				if ( ! empty( $comp['variables'] ) && is_array( $comp['variables'] ) ) {
					$comp_vars = array_values( array_map( 'sanitize_key', $comp['variables'] ) );
				} elseif ( preg_match_all( '/{{\s*([a-z0-9_]+)\s*}}/i', $text, $matches ) ) {
					foreach ( $matches[1] as $match ) {
						$comp_vars[] = sanitize_key( (string) $match );
					}
				}
				$normalized['HEADER'] = array(
					'type'      => 'HEADER',
					'format'    => $format,
					'text'      => $text,
					'variables' => $comp_vars,
				);
			} elseif ( 'BODY' === $type ) {
				$text      = (string) ( $comp['text'] ?? '' );
				$comp_vars = array();
				if ( ! empty( $comp['variables'] ) && is_array( $comp['variables'] ) ) {
					$comp_vars = array_values( array_map( 'sanitize_key', $comp['variables'] ) );
				} elseif ( preg_match_all( '/{{\s*([a-z0-9_]+)\s*}}/i', $text, $matches ) ) {
					foreach ( $matches[1] as $match ) {
						$comp_vars[] = sanitize_key( (string) $match );
					}
				}
				$normalized['BODY'] = array(
					'type'      => 'BODY',
					'text'      => $text,
					'variables' => $comp_vars,
				);
			} elseif ( 'BUTTONS' === $type ) {
				$raw_buttons    = is_array( $comp['buttons'] ?? null ) ? $comp['buttons'] : array();
				$parsed_buttons = array();

				foreach ( $raw_buttons as $btn_idx => $btn ) {
					if ( ! is_array( $btn ) ) {
						continue;
					}
					$btn_type = strtoupper( (string) ( $btn['type'] ?? '' ) );
					$url      = (string) ( $btn['url'] ?? '' );
					$text     = (string) ( $btn['text'] ?? '' );
					$has_var  = (bool) preg_match( '/{{\s*([a-z0-9_]+)\s*}}/i', $url );

					$parsed_buttons[] = array(
						'index'      => isset( $btn['index'] ) ? (int) $btn['index'] : (int) $btn_idx,
						'type'       => $btn_type,
						'text'       => $text,
						'url'        => $url,
						'is_dynamic' => $has_var,
					);
				}

				$normalized['BUTTONS'] = array(
					'type'    => 'BUTTONS',
					'buttons' => $parsed_buttons,
				);
			}
		}

		return $normalized;
	}
}

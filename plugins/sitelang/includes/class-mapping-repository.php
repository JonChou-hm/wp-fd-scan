<?php
/**
 * Translation relation repository.
 *
 * @package SiteLangWC
 */

namespace SiteLangWC;

defined( 'ABSPATH' ) || exit;

/**
 * CRUD layer for translation mappings.
 */
final class Mapping_Repository {
	/**
	 * Get table name.
	 *
	 * @return string
	 */
	public function table() {
		global $wpdb;
		return $wpdb->prefix . 'sitelang_translations';
	}

	/** Whether translation mappings exist and source-language changes are unsafe. */
	public function has_mappings() {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $this->table() ) ) > 0;
	}

	/** Count distinct original items already represented in a content type. */
	public function count_originals_by_type( $content_type ) {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(DISTINCT original_id) FROM %i WHERE content_type = %s', $this->table(), sanitize_key( $content_type ) ) );
	}

	/** Count distinct source items/groups already mapped into a plan category. */
	public function count_content_units_by_category( $category ) {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT DISTINCT original_id, content_type FROM %i ORDER BY original_id ASC', $this->table() ) );
		$units = array();
		foreach ( (array) $rows as $row ) {
			if ( Plugin::instance()->entitlements->content_category( $row->content_type ) !== $category ) {
				continue;
			}
			$unit = $this->content_unit_key( $row->original_id, $row->content_type );
			if ( '' !== $unit ) {
				$units[ $unit ] = true;
			}
		}
		return count( $units );
	}

	/** A slider's translation quota is one slider group, not one slide post. */
	public function content_unit_key( $original_id, $content_type ) {
		$original_id = absint( $original_id );
		$content_type = sanitize_key( $content_type );
		if ( ! $original_id ) {
			return '';
		}
		if ( 'sliders' === Plugin::instance()->entitlements->content_category( $content_type ) ) {
			$taxonomies = get_object_taxonomies( $content_type, 'names' );
			foreach ( (array) $taxonomies as $taxonomy ) {
				if ( ! preg_match( '/(slider|carousel)/i', (string) $taxonomy ) ) {
					continue;
				}
				$terms = get_the_terms( $original_id, $taxonomy );
				if ( is_array( $terms ) && ! empty( $terms ) && ! is_wp_error( $terms ) ) {
					return sanitize_key( $taxonomy ) . ':' . absint( $terms[0]->term_id );
				}
			}
		}
		return 'post:' . $original_id;
	}

	/**
	 * Get translation post id.
	 *
	 * @param int    $original_id Original post ID.
	 * @param string $language_code Language code.
	 * @return int
	 */
	public function get_translation_id( $original_id, $language_code ) {
		global $wpdb;

		$cache_key = 'translation_' . absint( $original_id ) . '_' . sanitize_key( $language_code );
		$cached    = wp_cache_get( $cache_key, 'slw' );

		if ( false !== $cached ) {
			return (int) $cached;
		}

		$id = (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT translation_id FROM %i WHERE original_id = %d AND language_code = %s LIMIT 1',
				$this->table(),
				absint( $original_id ),
				sanitize_key( $language_code )
			)
		);

		wp_cache_set( $cache_key, $id, 'slw', MINUTE_IN_SECONDS * 10 );

		return $id;
	}

	/**
	 * Get a frontend-ready translation ID.
	 *
	 * A translation must be published and marked complete before language URLs
	 * use it. This prevents copied English drafts from appearing as finished
	 * translated pages/products.
	 *
	 * @param int    $original_id Original post ID.
	 * @param string $language_code Language code.
	 * @return int
	 */
	public function get_ready_translation_id( $original_id, $language_code ) {
		$row = $this->get_by_original_language( $original_id, $language_code );

		if ( ! $row || 'complete' !== $row->status ) {
			return 0;
		}

		$ready = $this->is_post_published( $row->translation_id );

		/**
		 * Filter whether a complete/published translation may be used on frontend.
		 *
		 * @param bool   $ready Translation readiness.
		 * @param int    $translation_id Translation post ID.
		 * @param object $row Mapping row.
		 */
		$ready = (bool) apply_filters( 'sitelang_translation_is_frontend_ready', $ready, (int) $row->translation_id, $row );

		return $ready ? (int) $row->translation_id : 0;
	}

	/**
	 * Is a translation ready for frontend routing?
	 *
	 * @param int $translation_id Translation post ID.
	 * @return bool
	 */
	public function is_frontend_ready_translation( $translation_id ) {
		$row = $this->get_by_translation_id( $translation_id );

		$ready = $row && 'complete' === $row->status && $this->is_post_published( $translation_id );
		if ( ! $ready ) {
			return false;
		}

		return (bool) apply_filters( 'sitelang_translation_is_frontend_ready', true, (int) $translation_id, $row );
	}

	/**
	 * Get original post id for a translation.
	 *
	 * @param int $translation_id Translation post ID.
	 * @return int
	 */
	public function get_original_id( $translation_id ) {
		global $wpdb;

		$translation_id = absint( $translation_id );
		$cached         = wp_cache_get( 'original_' . $translation_id, 'slw' );

		if ( false !== $cached ) {
			return (int) $cached;
		}

		$id = (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT original_id FROM %i WHERE translation_id = %d LIMIT 1',
				$this->table(),
				$translation_id
			)
		);

		wp_cache_set( 'original_' . $translation_id, $id, 'slw', MINUTE_IN_SECONDS * 10 );

		return $id;
	}

	/**
	 * Get mapping row by translation id.
	 *
	 * @param int $translation_id Translation post ID.
	 * @return object|null
	 */
	public function get_by_translation_id( $translation_id ) {
		global $wpdb;
		$translation_id = absint( $translation_id );
		$cache_key      = 'mapping_translation_' . $translation_id;
		$cached         = wp_cache_get( $cache_key, 'slw' );
		if ( false !== $cached ) {
			return '' === $cached ? null : $cached;
		}
		$row = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE translation_id = %d LIMIT 1',
				$this->table(),
				$translation_id
			)
		);
		wp_cache_set( $cache_key, $row ? $row : '', 'slw', MINUTE_IN_SECONDS );
		return $row;
	}

	/**
	 * Get mapping row by original/language.
	 *
	 * @param int    $original_id Original ID.
	 * @param string $language_code Language code.
	 * @return object|null
	 */
	public function get_by_original_language( $original_id, $language_code ) {
		global $wpdb;
		$original_id  = absint( $original_id );
		$language_code = sanitize_key( $language_code );
		$cache_key    = 'mapping_original_' . $original_id . '_' . $language_code;
		$cached       = wp_cache_get( $cache_key, 'slw' );
		if ( false !== $cached ) {
			return '' === $cached ? null : $cached;
		}
		$row = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE original_id = %d AND language_code = %s LIMIT 1',
				$this->table(),
				$original_id,
				$language_code
			)
		);
		wp_cache_set( $cache_key, $row ? $row : '', 'slw', MINUTE_IN_SECONDS );
		return $row;
	}

	/**
	 * Save relation.
	 *
	 * @param int    $original_id Original ID.
	 * @param int    $translation_id Translation ID.
	 * @param string $language_code Language code.
	 * @param string $content_type Post type.
	 * @param string $status Translation status.
	 * @param bool   $inherit_product_data Resync product data from the original on future original saves.
	 * @return int Mapping row id.
	 */
	public function save( $original_id, $translation_id, $language_code, $content_type, $status = 'draft', $inherit_product_data = false ) {
		global $wpdb;

		$original_id          = absint( $original_id );
		$translation_id       = absint( $translation_id );
		$language_code        = sanitize_key( $language_code );
		$content_type         = sanitize_key( $content_type );
		$status               = sanitize_key( $status );
		$inherit_product_data = $inherit_product_data ? 1 : 0;
		$now                  = current_time( 'mysql' );

		$existing = $this->get_by_original_language( $original_id, $language_code );

		if ( $existing ) {
			$wpdb->update(
				$this->table(),
				array(
					'translation_id'        => $translation_id,
					'content_type'          => $content_type,
					'status'                => $status,
					'inherit_product_data'  => $inherit_product_data,
					'updated_at'            => $now,
				),
				array( 'id' => absint( $existing->id ) ),
				array( '%d', '%s', '%s', '%d', '%s' ),
				array( '%d' )
			);

			$id = (int) $existing->id;
		} else {
			$wpdb->insert(
				$this->table(),
				array(
					'original_id'           => $original_id,
					'translation_id'        => $translation_id,
					'language_code'         => $language_code,
					'content_type'          => $content_type,
					'status'                => $status,
					'inherit_product_data'  => $inherit_product_data,
					'created_at'            => $now,
					'updated_at'            => $now,
				),
				array( '%d', '%d', '%s', '%s', '%s', '%d', '%s', '%s' )
			);

			$id = (int) $wpdb->insert_id;
		}

		update_post_meta( $translation_id, '_sitelang_is_translation', 1 );
		update_post_meta( $translation_id, '_sitelang_original_id', $original_id );
		update_post_meta( $translation_id, '_sitelang_language', $language_code );
		update_post_meta( $translation_id, '_sitelang_translation_status', $status );
		update_post_meta( $translation_id, '_sitelang_inherit_product_data', $inherit_product_data );

		$this->clean_cache( $original_id, $translation_id, $language_code );

		return $id;
	}

	/**
	 * Update status.
	 *
	 * @param int    $translation_id Translation ID.
	 * @param string $status Status.
	 * @param bool   $inherit Inherit product data.
	 * @return void
	 */
	public function update_translation_meta( $translation_id, $status, $inherit ) {
		global $wpdb;

		$translation_id = absint( $translation_id );
		$status         = sanitize_key( $status );
		$inherit        = $inherit ? 1 : 0;
		$row            = $this->get_by_translation_id( $translation_id );

		update_post_meta( $translation_id, '_sitelang_translation_status', $status );
		update_post_meta( $translation_id, '_sitelang_inherit_product_data', $inherit );

		if ( $row ) {
			$wpdb->update(
				$this->table(),
				array(
					'status'               => $status,
					'inherit_product_data' => $inherit,
					'updated_at'           => current_time( 'mysql' ),
				),
				array( 'id' => absint( $row->id ) ),
				array( '%s', '%d', '%s' ),
				array( '%d' )
			);

			$this->clean_cache( $row->original_id, $translation_id, $row->language_code );
		}
	}

	/**
	 * Get all translations for original.
	 *
	 * @param int $original_id Original post ID.
	 * @return array<string,object>
	 */
	public function get_translations_for_original( $original_id ) {
		global $wpdb;

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE original_id = %d ORDER BY language_code ASC',
				$this->table(),
				absint( $original_id )
			)
		);

		$indexed = array();
		foreach ( $rows as $row ) {
			$indexed[ $row->language_code ] = $row;
		}

		return $indexed;
	}

	/**
	 * Get all translations for a language.
	 *
	 * @param string $language_code Language code.
	 * @param string $content_type Optional post type.
	 * @return array<int,object>
	 */
	public function get_for_language( $language_code, $content_type = '' ) {
		global $wpdb;

		if ( $content_type ) {
			return $wpdb->get_results(
				$wpdb->prepare(
					'SELECT * FROM %i WHERE language_code = %s AND content_type = %s',
					$this->table(),
					sanitize_key( $language_code ),
					sanitize_key( $content_type )
				)
			);
		}

		return $wpdb->get_results(
			$wpdb->prepare(
			'SELECT * FROM %i WHERE language_code = %s',
			$this->table(),
				sanitize_key( $language_code )
			)
		);
	}

	/**
	 * Whether a post is a translation.
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	public function is_translation( $post_id ) {
		$post_id = absint( $post_id );
		if ( ! $post_id ) {
			return false;
		}

		if ( get_post_meta( $post_id, '_sitelang_is_translation', true ) ) {
			return true;
		}

		// The mapping table is the source of truth. This fallback keeps routes
		// working if persistent object cache returns stale or missing relation meta.
		return (bool) $this->get_by_translation_id( $post_id );
	}

	/**
	 * Invalidate object-cache entries for one translation relation.
	 *
	 * @param int $translation_id Translation post ID.
	 * @return void
	 */
	public function invalidate_translation( $translation_id ) {
		$row = $this->get_by_translation_id( absint( $translation_id ) );
		if ( $row ) {
			$this->clean_cache( $row->original_id, $row->translation_id, $row->language_code );
		}
	}

	/**
	 * Get the root original ID for a post.
	 *
	 * @param int $post_id Post ID.
	 * @return int
	 */
	public function get_root_id( $post_id ) {
		$original = $this->get_original_id( $post_id );
		return $original ? $original : absint( $post_id );
	}

	/**
	 * Clean cache.
	 *
	 * @param int    $original_id Original ID.
	 * @param int    $translation_id Translation ID.
	 * @param string $language_code Language code.
	 * @return void
	 */
	private function clean_cache( $original_id, $translation_id, $language_code ) {
		wp_cache_delete( 'translation_' . absint( $original_id ) . '_' . sanitize_key( $language_code ), 'slw' );
		wp_cache_delete( 'original_' . absint( $translation_id ), 'slw' );
		wp_cache_delete( 'mapping_translation_' . absint( $translation_id ), 'slw' );
		wp_cache_delete( 'mapping_original_' . absint( $original_id ) . '_' . sanitize_key( $language_code ), 'slw' );
	}

	/**
	 * Read publication state from the database instead of trusting a stale object.
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	private function is_post_published( $post_id ) {
		global $wpdb;

		$status = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT post_status FROM {$wpdb->posts} WHERE ID = %d LIMIT 1",
				absint( $post_id )
			)
		);

		return 'publish' === $status;
	}
}

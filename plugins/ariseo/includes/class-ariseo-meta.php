<?php
/**
 * Per post and per term SEO fields.
 *
 * @package AriSEO
 */

defined( 'ABSPATH' ) || exit;

/**
 * Meta field registry and accessors.
 */
class AriSEO_Meta {

	/**
	 * How many related keyphrases a post can have next to its focus keyphrase.
	 */
	const MORE_PHRASES = 2;

	/**
	 * Field definitions: key => sanitize type.
	 *
	 * Stored as `_ariseo_{key}` in post meta and term meta.
	 *
	 * @return array
	 */
	public static function fields() {
		return array(
			'title'        => 'text',
			'desc'         => 'textarea',
			'focus'        => 'text',
			'focus_more'   => 'phrases',
			'canonical'    => 'url',
			'noindex'      => 'robots',
			'nofollow'     => 'bool',
			'og_title'     => 'text',
			'og_desc'      => 'textarea',
			'og_image_id'  => 'int',
			'schema'       => 'schema',
			'bc_title'     => 'text',
			'primary_term' => 'int',
			'score'        => 'int',
		);
	}

	/**
	 * Fields that also apply to terms.
	 *
	 * @return string[]
	 */
	public static function term_fields() {
		return array( 'title', 'desc', 'focus', 'canonical', 'noindex', 'nofollow', 'og_title', 'og_desc', 'og_image_id', 'bc_title' );
	}

	/**
	 * Register post meta so it is visible to the REST API (block editor, headless sites).
	 */
	public static function register() {
		foreach ( self::fields() as $key => $type ) {
			$private = in_array( $key, array( 'focus', 'focus_more', 'score', 'primary_term' ), true );
			$args    = array(
				'type'              => in_array( $type, array( 'int' ), true ) ? 'integer' : ( 'bool' === $type ? 'boolean' : 'string' ),
				'single'            => true,
				// Editorial fields are visible to editors only, not to anonymous REST readers.
				'show_in_rest'      => $private ? array( 'schema' => array( 'context' => array( 'edit' ) ) ) : true,
				'sanitize_callback' => function ( $value ) use ( $type ) {
					return AriSEO_Meta::sanitize( $value, $type );
				},
				'auth_callback'     => function ( $allowed, $meta_key, $object_id ) {
					return AriSEO_Roles::can_edit_seo( (int) $object_id );
				},
			);
			register_post_meta( '', '_ariseo_' . $key, $args );
		}
		foreach ( self::term_fields() as $key ) {
			$type = self::fields()[ $key ];
			register_term_meta(
				'',
				'_ariseo_' . $key,
				array(
					'type'              => 'int' === $type ? 'integer' : ( 'bool' === $type ? 'boolean' : 'string' ),
					'single'            => true,
					'show_in_rest'      => true,
					'sanitize_callback' => function ( $value ) use ( $type ) {
						return AriSEO_Meta::sanitize( $value, $type );
					},
					'auth_callback'     => function ( $allowed, $meta_key, $object_id ) {
						return current_user_can( 'edit_term', $object_id ) && current_user_can( 'ariseo_edit_seo' );
					},
				)
			);
		}
	}

	/**
	 * Sanitize one value.
	 *
	 * @param mixed  $value Raw value.
	 * @param string $type  Field type.
	 * @return mixed
	 */
	public static function sanitize( $value, $type ) {
		switch ( $type ) {
			case 'textarea':
				return self::sanitize_template( $value, true );
			case 'url':
				$value = trim( (string) $value );
				return '' === $value ? '' : esc_url_raw( $value, array( 'http', 'https' ) );
			case 'bool':
				return empty( $value ) ? '' : '1';
			case 'robots':
				// '' = follow the default, '1' = noindex, '2' = force index.
				return in_array( (string) $value, array( '1', '2' ), true ) ? (string) $value : '';
			case 'int':
				return absint( $value );
			case 'phrases':
				return self::sanitize_phrases( $value );
			case 'schema':
				$value = (string) $value;
				return array_key_exists( $value, AriSEO_Options::schema_types() ) ? $value : '';
			default:
				return self::sanitize_template( $value, false );
		}
	}

	/**
	 * Related keyphrases: one per line, at most MORE_PHRASES, no repeats and never the focus keyphrase itself.
	 *
	 * @param mixed  $value   An array of phrases or a string with one phrase per line.
	 * @param string $exclude The focus keyphrase, left out of the list.
	 * @return string Phrases joined by line breaks.
	 */
	public static function sanitize_phrases( $value, $exclude = '' ) {
		$list = is_array( $value ) ? $value : preg_split( '/\r\n|\r|\n/', (string) $value );
		$seen = array();
		$skip = self::phrase_key( $exclude );
		$out  = array();
		foreach ( (array) $list as $phrase ) {
			if ( ! is_scalar( $phrase ) ) {
				continue;
			}
			$phrase = self::sanitize_template( $phrase, false );
			$key    = self::phrase_key( $phrase );
			if ( '' === $key || $key === $skip || isset( $seen[ $key ] ) ) {
				continue;
			}
			$seen[ $key ] = true;
			$out[]        = $phrase;
			if ( count( $out ) >= self::MORE_PHRASES ) {
				break;
			}
		}
		return implode( "\n", $out );
	}

	/**
	 * A phrase in the form used to compare phrases: lower case, single spaces.
	 *
	 * @param string $phrase Phrase.
	 * @return string
	 */
	private static function phrase_key( $phrase ) {
		$phrase = trim( (string) preg_replace( '/\s+/u', ' ', (string) $phrase ) );
		return function_exists( 'mb_strtolower' ) ? mb_strtolower( $phrase ) : strtolower( $phrase );
	}

	/**
	 * A post's related keyphrases.
	 *
	 * @param int $post_id Post ID.
	 * @return string[]
	 */
	public static function more_phrases( $post_id ) {
		$value = self::post( $post_id, 'focus_more' );
		return '' === $value ? array() : explode( "\n", $value );
	}

	/**
	 * Sanitise text that may contain %variables%.
	 *
	 * sanitize_text_field() removes anything that looks like a URL-encoded byte,
	 * which would turn %date% into "te%" and %category% into "tegory%". The
	 * percent signs are protected while the text is cleaned.
	 *
	 * @param mixed $value    Value.
	 * @param bool  $textarea Keep line breaks.
	 * @return string
	 */
	public static function sanitize_template( $value, $textarea = false ) {
		$token = "\xEE\x80\x80"; // U+E000, a private-use character.
		$value = str_replace( '%', $token, (string) $value );
		$value = $textarea ? sanitize_textarea_field( $value ) : sanitize_text_field( $value );
		return str_replace( $token, '%', $value );
	}

	/**
	 * Get a post field.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $key     Field key without prefix.
	 * @return string
	 */
	public static function post( $post_id, $key ) {
		$value = get_post_meta( $post_id, '_ariseo_' . $key, true );
		return is_scalar( $value ) ? (string) $value : '';
	}

	/**
	 * Get a term field.
	 *
	 * @param int    $term_id Term ID.
	 * @param string $key     Field key without prefix.
	 * @return string
	 */
	public static function term( $term_id, $key ) {
		$value = get_term_meta( $term_id, '_ariseo_' . $key, true );
		return is_scalar( $value ) ? (string) $value : '';
	}

	/**
	 * Save a post field; empty values delete the row so the database stays small.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $key     Field key.
	 * @param mixed  $value   Raw value.
	 */
	public static function save_post_field( $post_id, $key, $value ) {
		$fields = self::fields();
		if ( ! isset( $fields[ $key ] ) ) {
			return;
		}
		$clean = self::sanitize( $value, $fields[ $key ] );
		// A canonical that is the page's own address adds nothing and goes stale when the slug changes.
		if ( 'canonical' === $key && '' !== $clean && self::same_url( $clean, (string) get_permalink( $post_id ) ) ) {
			$clean = '';
		}
		if ( '' === $clean || 0 === $clean ) {
			delete_post_meta( $post_id, '_ariseo_' . $key );
		} else {
			update_post_meta( $post_id, '_ariseo_' . $key, wp_slash( $clean ) );
		}
	}

	/**
	 * Whether two URLs point to the same page (scheme, letter case of the host and a trailing slash ignored).
	 *
	 * @param string $a URL.
	 * @param string $b URL.
	 * @return bool
	 */
	public static function same_url( $a, $b ) {
		$norm = function ( $url ) {
			$p = wp_parse_url( trim( (string) $url ) );
			if ( empty( $p['host'] ) ) {
				return '';
			}
			$path  = isset( $p['path'] ) ? untrailingslashit( $p['path'] ) : '';
			$query = isset( $p['query'] ) ? '?' . $p['query'] : '';
			return strtolower( preg_replace( '/^www\./', '', $p['host'] ) ) . ( isset( $p['port'] ) ? ':' . $p['port'] : '' ) . $path . $query;
		};
		$x = $norm( $a );
		return '' !== $x && $x === $norm( $b );
	}

	/**
	 * Remove stored canonicals that are the page's own address (left by imports).
	 * Runs in batches from wp-admin; option ariseo_canon_cleanup holds the last meta_id done, or "done".
	 *
	 * @param int $limit Rows per run.
	 * @return array|null removed, done; null when the lookup failed.
	 */
	public static function cleanup_self_canonicals( $limit = 300 ) {
		global $wpdb;
		$after = get_option( 'ariseo_canon_cleanup', 0 );
		if ( 'done' === $after ) {
			return array(
				'removed' => 0,
				'done'    => true,
			);
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-time admin clean-up.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT meta_id, post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = '_ariseo_canonical' AND meta_id > %d ORDER BY meta_id ASC LIMIT %d", (int) $after, $limit ), ARRAY_A );
		if ( '' !== $wpdb->last_error ) {
			return null;
		}
		$removed = 0;
		$last    = (int) $after;
		$failed  = false;
		foreach ( (array) $rows as $row ) {
			if ( self::same_url( $row['meta_value'], (string) get_permalink( (int) $row['post_id'] ) ) ) {
				if ( ! delete_post_meta( (int) $row['post_id'], '_ariseo_canonical' ) ) {
					$failed = true;
					break; // Try this row again next time.
				}
				++$removed;
			}
			$last = (int) $row['meta_id'];
		}
		$done = ! $failed && count( (array) $rows ) < $limit;
		update_option( 'ariseo_canon_cleanup', $done ? 'done' : $last, false );
		return array(
			'removed' => $removed,
			'done'    => $done,
		);
	}

	/**
	 * Save a term field.
	 *
	 * @param int    $term_id Term ID.
	 * @param string $key     Field key.
	 * @param mixed  $value   Raw value.
	 */
	public static function save_term_field( $term_id, $key, $value ) {
		$fields = self::fields();
		if ( ! isset( $fields[ $key ] ) ) {
			return;
		}
		$clean = self::sanitize( $value, $fields[ $key ] );
		if ( '' === $clean || 0 === $clean ) {
			delete_term_meta( $term_id, '_ariseo_' . $key );
		} else {
			update_term_meta( $term_id, '_ariseo_' . $key, wp_slash( $clean ) );
		}
	}

	/**
	 * Primary term for a post in a taxonomy (falls back to the first assigned term).
	 *
	 * @param int    $post_id  Post ID.
	 * @param string $taxonomy Taxonomy.
	 * @return WP_Term|null
	 */
	public static function primary_term( $post_id, $taxonomy = 'category' ) {
		$terms = get_the_terms( $post_id, $taxonomy );
		if ( empty( $terms ) || is_wp_error( $terms ) ) {
			return null;
		}
		$primary = (int) self::post( $post_id, 'primary_term' );
		if ( $primary ) {
			foreach ( $terms as $term ) {
				if ( (int) $term->term_id === $primary ) {
					return $term;
				}
			}
		}
		// Same rule WordPress uses for %category% in permalinks: lowest term ID.
		usort(
			$terms,
			function ( $a, $b ) {
				return $a->term_id - $b->term_id;
			}
		);
		return $terms[0];
	}
}

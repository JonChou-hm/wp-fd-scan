<?php
/**
 * Media usage finder: works out where an attachment is used on the site.
 *
 * @package FD3MediaSizeManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Finds where attachments are referenced: post content, featured images,
 * page builder layouts, custom fields, widgets, site identity and term images.
 *
 * Lookups run in batches so the whole library can be scanned in small AJAX
 * steps without timing out. Matches found by a broad SQL LIKE are always
 * confirmed in PHP with a precise pattern, so "photo-1" never matches "photo-10".
 */
class FD3MSM_Usage {

	/**
	 * Post meta key holding the cached usage count and scan time.
	 */
	const META_KEY = '_fd3msm_usage';

	/**
	 * Post types whose content is never a real use of an image.
	 *
	 * @var string[]
	 */
	private static $skip_post_types = array( 'revision', 'attachment', 'customize_changeset', 'oembed_cache', 'user_request' );

	/**
	 * Find every use of a single attachment.
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return array List of usage records.
	 */
	public static function find( $attachment_id ) {
		$attachment_id = absint( $attachment_id );
		$results       = self::find_batch( array( $attachment_id ) );
		return isset( $results[ $attachment_id ] ) ? $results[ $attachment_id ] : array();
	}

	/**
	 * Find uses for a batch of attachments.
	 *
	 * @param int[] $attachment_ids Attachment IDs.
	 * @return array Map of attachment ID => list of usage records.
	 */
	public static function find_batch( array $attachment_ids ) {
		$attachment_ids = array_values( array_filter( array_map( 'absint', $attachment_ids ) ) );
		$results        = array();
		$targets        = array();

		foreach ( $attachment_ids as $id ) {
			if ( 'attachment' !== get_post_type( $id ) ) {
				continue;
			}
			$results[ $id ] = array();
			$targets[ $id ] = self::get_target( $id );
		}

		if ( empty( $targets ) ) {
			return $results;
		}

		self::check_post_content( $targets, $results );
		self::check_post_meta( $targets, $results );
		self::check_term_meta( $targets, $results );
		self::check_site_identity( $targets, $results );
		self::check_options( $targets, $results );

		foreach ( $results as $id => $uses ) {
			$results[ $id ] = self::dedupe( $uses );
		}

		return $results;
	}

	/**
	 * Scan a batch and store the usage count on each attachment.
	 *
	 * @param int[] $attachment_ids Attachment IDs.
	 * @return array Map of attachment ID => usage count.
	 */
	public static function scan_and_store( array $attachment_ids ) {
		$found  = self::find_batch( $attachment_ids );
		$counts = array();
		foreach ( $found as $id => $uses ) {
			$counts[ $id ] = count( $uses );
			self::store( $id, $counts[ $id ] );
		}
		return $counts;
	}

	/**
	 * Save a usage count for an attachment.
	 *
	 * @param int $attachment_id Attachment ID.
	 * @param int $count Number of places it is used.
	 */
	public static function store( $attachment_id, $count ) {
		update_post_meta(
			$attachment_id,
			self::META_KEY,
			array(
				'count' => (int) $count,
				'time'  => time(),
			)
		);
	}

	/**
	 * Read the cached usage count for an attachment.
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return array|null Array with count and time, or null when never scanned.
	 */
	public static function get_cached( $attachment_id ) {
		$data = get_post_meta( $attachment_id, self::META_KEY, true );
		if ( ! is_array( $data ) || ! isset( $data['count'], $data['time'] ) ) {
			return null;
		}
		return array(
			'count' => (int) $data['count'],
			'time'  => (int) $data['time'],
		);
	}

	/**
	 * Build the search data for one attachment.
	 *
	 * @param int $id Attachment ID.
	 * @return array
	 */
	private static function get_target( $id ) {
		$relative = (string) get_post_meta( $id, '_wp_attached_file', true );
		$relative = ltrim( str_replace( '\\', '/', $relative ), '/' );

		// Strip the extension and WordPress's own suffixes to get the base name every size shares.
		$stem = preg_replace( '/\.[a-z0-9]{2,5}$/i', '', $relative );
		$stem = preg_replace( '/-(scaled|rotated)$/i', '', $stem );
		$stem = preg_replace( '/-e\d{13}$/', '', $stem );

		$tokens = array();
		$regex  = '';
		if ( '' !== $stem ) {
			// Plain paths, plus the escaped form JSON page builders store ("2026\/10\/photo").
			$tokens[] = '/' . $stem;
			if ( false !== strpos( $stem, '/' ) ) {
				$tokens[] = str_replace( '/', '\\/', $stem );
			} else {
				$tokens[] = '\\/' . $stem;
			}

			$parts = array_map(
				static function ( $part ) {
					return preg_quote( $part, '#' );
				},
				explode( '/', $stem )
			);

			// Any slash form, then only the suffixes WordPress adds to sizes and edits, then the extension.
			$regex = '#(?:^|[/"\'\s=(])' . implode( '\\\\?/', $parts ) . '(?:-scaled|-rotated|-e\d{13}|-\d+x\d+)*\.[a-z0-9]{2,5}#i';
			if ( false === strpos( $stem, '/' ) ) {
				$regex = '#(?:^|/|\\\\/)' . $parts[0] . '(?:-scaled|-rotated|-e\d{13}|-\d+x\d+)*\.[a-z0-9]{2,5}#i';
			}
		}

		return array(
			'id'     => $id,
			'tokens' => $tokens,
			'regex'  => $regex,
		);
	}

	/**
	 * Does a string reference the attachment's file (any size)?
	 *
	 * @param string $haystack Text to test.
	 * @param array  $target Target from get_target().
	 * @return bool
	 */
	private static function matches_path( $haystack, array $target ) {
		return '' !== $target['regex'] && (bool) preg_match( $target['regex'], $haystack );
	}

	/**
	 * Does post content reference the attachment by ID (blocks, classes, galleries)?
	 *
	 * @param string $content Post content.
	 * @param int    $id Attachment ID.
	 * @return bool
	 */
	private static function content_matches_id( $content, $id ) {
		$id       = (int) $id;
		$patterns = array(
			'/\bwp-image-' . $id . '\b/',
			// Block attributes: "id":6 / "mediaId":6 / "ids":[6,7] inside a block comment.
			'/<!--\s+wp:[^>]*"(?:id|mediaId|imageId|attachmentId)":' . $id . '\b/',
			'/<!--\s+wp:[^>]*"ids":\[[^\]]*\b' . $id . '\b/',
			// [gallery ids="6,7"] and similar shortcodes.
			'/\[[a-z_-]+[^\]]*\bids=["\']?[^"\'\]]*\b' . $id . '\b/i',
		);
		foreach ( $patterns as $pattern ) {
			if ( preg_match( $pattern, $content ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Search post content (posts, pages, products, templates, synced patterns...).
	 *
	 * @param array $targets Targets keyed by ID.
	 * @param array $results Results, by reference.
	 */
	private static function check_post_content( array $targets, array &$results ) {
		global $wpdb;

		$likes = array();
		$args  = array();
		foreach ( $targets as $target ) {
			foreach ( $target['tokens'] as $token ) {
				$likes[] = 'post_content LIKE %s';
				$args[]  = '%' . $wpdb->esc_like( $token ) . '%';
			}
			$likes[] = 'post_content LIKE %s';
			$args[]  = '%' . $wpdb->esc_like( 'wp-image-' . $target['id'] ) . '%';
			$likes[] = 'post_content LIKE %s';
			$args[]  = '%' . $wpdb->esc_like( 'd":' . $target['id'] ) . '%';
		}
		// Gallery shortcodes and gallery blocks list IDs, which can't be matched precisely in SQL.
		$likes[] = 'post_content LIKE %s';
		$args[]  = '%' . $wpdb->esc_like( 'ids=' ) . '%';
		$likes[] = 'post_content LIKE %s';
		$args[]  = '%' . $wpdb->esc_like( '"ids":[' ) . '%';

		$skip = implode( ',', array_fill( 0, count( self::$skip_post_types ), '%s' ) );
		$args = array_merge( self::$skip_post_types, $args );

		$sql = "SELECT ID, post_title, post_type, post_status, post_content FROM {$wpdb->posts}
			WHERE post_type NOT IN ($skip) AND post_status NOT IN ('auto-draft', 'inherit')
			AND (" . implode( ' OR ', $likes ) . ')';

		// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- The query only contains fixed SQL and %s/%d placeholders built in this method; every value goes through prepare(). Usage must be checked live, so it is not cached.
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, $args ) );
		// phpcs:enable

		foreach ( (array) $rows as $row ) {
			foreach ( $targets as $id => $target ) {
				if ( self::matches_path( $row->post_content, $target ) || self::content_matches_id( $row->post_content, $id ) ) {
					$results[ $id ][] = self::post_record( $row, __( 'Content', 'fd3-media-size-manager' ) );
				}
			}
		}
	}

	/**
	 * Search custom fields: featured images, product galleries, page builders and ACF.
	 *
	 * @param array $targets Targets keyed by ID.
	 * @param array $results Results, by reference.
	 */
	private static function check_post_meta( array $targets, array &$results ) {
		global $wpdb;

		$ids        = array_keys( $targets );
		$id_strings = array_map( 'strval', $ids );
		$in_ids     = implode( ',', array_fill( 0, count( $ids ), '%s' ) );
		$conditions = array();
		$args       = self::$skip_post_types;

		// Featured images store the bare ID.
		$conditions[] = "(pm.meta_key = '_thumbnail_id' AND pm.meta_value IN ($in_ids))";
		$args         = array_merge( $args, $id_strings );

		// ACF image/file fields store the bare ID and ACF galleries a serialized list of IDs.
		// Both have a matching "_name" => "field_..." reference, which keeps unrelated numbers out.
		$acf_likes = array();
		$acf_args  = array();
		foreach ( $ids as $id ) {
			$acf_likes[] = 'pm.meta_value LIKE %s';
			$acf_args[]  = '%' . $wpdb->esc_like( '"' . $id . '"' ) . '%';
		}
		$conditions[] = "((pm.meta_value IN ($in_ids) OR " . implode( ' OR ', $acf_likes ) . ') AND pm.meta_key NOT LIKE %s'
			. " AND EXISTS (SELECT 1 FROM {$wpdb->postmeta} f WHERE f.post_id = pm.post_id AND f.meta_key = CONCAT('_', pm.meta_key) AND f.meta_value LIKE %s))";
		$args         = array_merge( $args, $id_strings, $acf_args, array( $wpdb->esc_like( '_' ) . '%', $wpdb->esc_like( 'field_' ) . '%' ) );

		// Product galleries (comma separated IDs) and builder layouts that store only an ID.
		$id_likes = array();
		$id_args  = array();
		foreach ( $ids as $id ) {
			$id_likes[] = 'pm.meta_value LIKE %s';
			$id_args[]  = '%' . $wpdb->esc_like( (string) $id ) . '%';
		}
		$conditions[] = "(pm.meta_key IN ('_product_image_gallery', '_fl_builder_data', '_fl_builder_draft', '_elementor_data') AND (" . implode( ' OR ', $id_likes ) . '))';
		$args         = array_merge( $args, $id_args );

		// Any custom field containing the file path (page builders, theme options, ACF URL fields...).
		$path_likes = array();
		foreach ( $targets as $target ) {
			foreach ( $target['tokens'] as $token ) {
				$path_likes[] = 'pm.meta_value LIKE %s';
				$args[]       = '%' . $wpdb->esc_like( $token ) . '%';
			}
		}
		if ( $path_likes ) {
			$conditions[] = '(' . implode( ' OR ', $path_likes ) . ')';
		}

		$skip = implode( ',', array_fill( 0, count( self::$skip_post_types ), '%s' ) );

		$sql = "SELECT pm.post_id, pm.meta_key, pm.meta_value, p.post_title, p.post_type, p.post_status
			FROM {$wpdb->postmeta} pm
			INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
			WHERE p.post_type NOT IN ($skip) AND p.post_status NOT IN ('auto-draft', 'inherit')
			AND pm.meta_key NOT LIKE %s AND pm.meta_key NOT LIKE %s
			AND pm.meta_key NOT IN ('_edit_lock', '_edit_last', '_wp_old_slug', '_wp_old_date', '_wp_trash_meta_status')
			AND (" . implode( ' OR ', $conditions ) . ')';

		// Order of values: skipped post types, the two excluded key prefixes, then the condition values.
		$args = array_merge(
			self::$skip_post_types,
			array( $wpdb->esc_like( '_wp_attachment' ) . '%', $wpdb->esc_like( '_fd3msm_' ) . '%' ),
			array_slice( $args, count( self::$skip_post_types ) )
		);

		// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- The query only contains fixed SQL and %s/%d placeholders built in this method; every value goes through prepare(). Usage must be checked live, so it is not cached.
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, $args ) );
		// phpcs:enable

		foreach ( (array) $rows as $row ) {
			$key   = (string) $row->meta_key;
			$value = (string) $row->meta_value;

			foreach ( $targets as $id => $target ) {
				$matched = false;

				if ( '_thumbnail_id' === $key ) {
					$matched = ( (string) $id === trim( $value ) );
				} elseif ( '_product_image_gallery' === $key ) {
					$matched = in_array( (string) $id, array_map( 'trim', explode( ',', $value ) ), true );
				} elseif ( self::matches_path( $value, $target ) ) {
					$matched = true;
				} elseif ( in_array( $key, array( '_fl_builder_data', '_fl_builder_draft', '_elementor_data' ), true ) ) {
					$matched = self::builder_matches_id( $value, $id );
				} elseif ( '_' !== substr( $key, 0, 1 ) ) {
					$matched = self::acf_matches_id( (int) $row->post_id, $key, $value, $id );
				}

				if ( $matched ) {
					$results[ $id ][] = self::post_record( $row, self::label_meta_key( $key ) );
				}
			}
		}
	}

	/**
	 * Builder layouts sometimes store only an attachment ID.
	 *
	 * @param string $value Stored layout data.
	 * @param int    $id Attachment ID.
	 * @return bool
	 */
	private static function builder_matches_id( $value, $id ) {
		$id = (int) $id;
		// Elementor JSON: "id":12 / "id":"12". Beaver Builder serialized: s:5:"photo";i:9; or s:5:"photo";s:1:"9";.
		return (bool) preg_match( '/"id":"?' . $id . '"?[,}]/', $value )
			|| (bool) preg_match( '/s:\d+:"(?:photo|image|bg_image|bg_photo|photo_id|image_id)";(?:i:' . $id . ';|s:\d+:"' . $id . '";)/', $value );
	}

	/**
	 * Is this ACF field an image, file or gallery field holding the attachment?
	 *
	 * @param int    $post_id Post ID.
	 * @param string $key Field name.
	 * @param string $value Stored value.
	 * @param int    $id Attachment ID.
	 * @return bool
	 */
	private static function acf_matches_id( $post_id, $key, $value, $id ) {
		$value = maybe_unserialize( $value );
		$list  = is_array( $value ) ? $value : array( $value );
		if ( ! in_array( (string) $id, array_map( 'strval', $list ), true ) ) {
			return false;
		}
		// When ACF is active, confirm the field type. Otherwise the field reference found in SQL is enough.
		if ( function_exists( 'acf_get_field' ) ) {
			$field = acf_get_field( (string) get_post_meta( $post_id, '_' . $key, true ) );
			return $field && in_array( $field['type'], array( 'image', 'file', 'gallery' ), true );
		}
		return true;
	}

	/**
	 * Category and term images (WooCommerce product categories and similar).
	 *
	 * @param array $targets Targets keyed by ID.
	 * @param array $results Results, by reference.
	 */
	private static function check_term_meta( array $targets, array &$results ) {
		global $wpdb;

		$ids     = array_keys( $targets );
		$holders = implode( ',', array_fill( 0, count( $ids ), '%s' ) );

		$sql = "SELECT term_id, meta_value FROM {$wpdb->termmeta} WHERE meta_key = 'thumbnail_id' AND meta_value IN ($holders)";

		// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- The query only contains fixed SQL and %s/%d placeholders built in this method; every value goes through prepare(). Usage must be checked live, so it is not cached.
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, array_map( 'strval', $ids ) ) );
		// phpcs:enable

		foreach ( (array) $rows as $row ) {
			$term = get_term( (int) $row->term_id );
			if ( ! $term || is_wp_error( $term ) ) {
				continue;
			}
			$taxonomy                            = get_taxonomy( $term->taxonomy );
			$results[ (int) $row->meta_value ][] = array(
				'type'     => 'term',
				'where'    => __( 'Category image', 'fd3-media-size-manager' ),
				'title'    => $term->name,
				'kind'     => $taxonomy ? $taxonomy->labels->singular_name : $term->taxonomy,
				'status'   => '',
				'edit_url' => (string) get_edit_term_link( $term ),
				'view_url' => is_wp_error( get_term_link( $term ) ) ? '' : (string) get_term_link( $term ),
				'key'      => 'term:' . $term->term_id,
			);
		}
	}

	/**
	 * Site icon, custom logo, header image and image widgets.
	 *
	 * @param array $targets Targets keyed by ID.
	 * @param array $results Results, by reference.
	 */
	private static function check_site_identity( array $targets, array &$results ) {
		$customizer = admin_url( 'customize.php' );
		$checks     = array(
			array( (int) get_option( 'site_icon' ), __( 'Site icon', 'fd3-media-size-manager' ), 'site_icon' ),
			array( (int) get_theme_mod( 'custom_logo' ), __( 'Site logo', 'fd3-media-size-manager' ), 'custom_logo' ),
		);

		$header = get_theme_mod( 'header_image_data' );
		if ( is_object( $header ) && isset( $header->attachment_id ) ) {
			$checks[] = array( (int) $header->attachment_id, __( 'Header image', 'fd3-media-size-manager' ), 'header_image' );
		}

		foreach ( $checks as $check ) {
			list( $id, $label, $key ) = $check;
			if ( $id && isset( $targets[ $id ] ) ) {
				$results[ $id ][] = self::site_record( $label, $key, $customizer );
			}
		}

		// Classic image and gallery widgets store IDs, not URLs.
		foreach ( array( 'widget_media_image', 'widget_media_gallery' ) as $option ) {
			$widgets = get_option( $option );
			if ( ! is_array( $widgets ) ) {
				continue;
			}
			foreach ( $widgets as $widget ) {
				if ( ! is_array( $widget ) ) {
					continue;
				}
				$used = array();
				if ( ! empty( $widget['attachment_id'] ) ) {
					$used[] = (int) $widget['attachment_id'];
				}
				if ( ! empty( $widget['ids'] ) && is_array( $widget['ids'] ) ) {
					$used = array_merge( $used, array_map( 'intval', $widget['ids'] ) );
				}
				foreach ( $used as $id ) {
					if ( isset( $targets[ $id ] ) ) {
						$results[ $id ][] = self::site_record( __( 'Widget', 'fd3-media-size-manager' ), 'option:' . $option, admin_url( 'widgets.php' ) );
					}
				}
			}
		}
	}

	/**
	 * Other site settings: block widgets, theme settings, plugin options.
	 *
	 * @param array $targets Targets keyed by ID.
	 * @param array $results Results, by reference.
	 */
	private static function check_options( array $targets, array &$results ) {
		global $wpdb;

		$likes = array();
		$args  = array();
		foreach ( $targets as $target ) {
			foreach ( $target['tokens'] as $token ) {
				$likes[] = 'option_value LIKE %s';
				$args[]  = '%' . $wpdb->esc_like( $token ) . '%';
			}
		}
		if ( ! $likes ) {
			return;
		}

		$sql = "SELECT option_name, option_value FROM {$wpdb->options}
			WHERE option_name NOT LIKE %s AND option_name NOT LIKE %s AND option_name NOT LIKE %s
			AND option_name NOT IN ('rewrite_rules', 'recently_edited', 'cron')
			AND (" . implode( ' OR ', $likes ) . ')';

		$args = array_merge(
			array(
				$wpdb->esc_like( '_transient_' ) . '%',
				$wpdb->esc_like( '_site_transient_' ) . '%',
				$wpdb->esc_like( 'fd3msm_' ) . '%',
			),
			$args
		);

		// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- The query only contains fixed SQL and %s/%d placeholders built in this method; every value goes through prepare(). Usage must be checked live, so it is not cached.
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, $args ) );
		// phpcs:enable

		foreach ( (array) $rows as $row ) {
			foreach ( $targets as $id => $target ) {
				if ( ! self::matches_path( (string) $row->option_value, $target ) ) {
					continue;
				}
				$name = (string) $row->option_name;
				if ( 0 === strpos( $name, 'widget_' ) ) {
					$results[ $id ][] = self::site_record( __( 'Widget', 'fd3-media-size-manager' ), 'option:' . $name, admin_url( 'widgets.php' ) );
				} elseif ( 0 === strpos( $name, 'theme_mods_' ) ) {
					$results[ $id ][] = self::site_record( __( 'Theme settings (Customizer)', 'fd3-media-size-manager' ), 'option:' . $name, admin_url( 'customize.php' ) );
				} else {
					/* translators: %s: option name. */
					$results[ $id ][] = self::site_record( sprintf( __( 'Site setting: %s', 'fd3-media-size-manager' ), $name ), 'option:' . $name, '' );
				}
			}
		}
	}

	/**
	 * Build a usage record for a post.
	 *
	 * @param object $row Row with ID or post_id, post_title, post_type and post_status.
	 * @param string $where Where in the post it was found.
	 * @return array
	 */
	private static function post_record( $row, $where ) {
		$post_id  = isset( $row->ID ) ? (int) $row->ID : (int) $row->post_id;
		$type_obj = get_post_type_object( $row->post_type );
		$status   = '';
		if ( 'trash' === $row->post_status ) {
			$status = __( 'In Trash', 'fd3-media-size-manager' );
		} elseif ( 'publish' !== $row->post_status ) {
			$status_obj = get_post_status_object( $row->post_status );
			$status     = $status_obj ? $status_obj->label : (string) $row->post_status;
		}

		// Count the use, but don't reveal drafts or private posts the current user can't read.
		if ( ! current_user_can( 'read_post', $post_id ) ) {
			return array(
				'type'     => 'post',
				'where'    => $where,
				'title'    => __( 'An item you don\'t have access to', 'fd3-media-size-manager' ),
				'kind'     => $type_obj ? $type_obj->labels->singular_name : (string) $row->post_type,
				'status'   => '',
				'edit_url' => '',
				'view_url' => '',
				'key'      => 'post:' . $post_id,
			);
		}

		return array(
			'type'     => 'post',
			'where'    => $where,
			'title'    => '' !== (string) $row->post_title ? (string) $row->post_title : __( '(no title)', 'fd3-media-size-manager' ),
			'kind'     => $type_obj ? $type_obj->labels->singular_name : (string) $row->post_type,
			'status'   => $status,
			'edit_url' => current_user_can( 'edit_post', $post_id ) ? (string) get_edit_post_link( $post_id, 'raw' ) : '',
			'view_url' => ( $type_obj && $type_obj->public && 'publish' === $row->post_status ) ? (string) get_permalink( $post_id ) : '',
			'key'      => 'post:' . $post_id,
		);
	}

	/**
	 * Build a usage record for a site-wide setting.
	 *
	 * @param string $label What it is.
	 * @param string $key Unique key.
	 * @param string $edit_url Where to change it.
	 * @return array
	 */
	private static function site_record( $label, $key, $edit_url ) {
		return array(
			'type'     => 'site',
			'where'    => $label,
			'title'    => $label,
			'kind'     => __( 'Site-wide', 'fd3-media-size-manager' ),
			'status'   => '',
			'edit_url' => current_user_can( 'edit_theme_options' ) ? $edit_url : '',
			'view_url' => '',
			'key'      => $key,
		);
	}

	/**
	 * Friendly name for where in a post's custom fields the image was found.
	 *
	 * @param string $key Meta key.
	 * @return string
	 */
	private static function label_meta_key( $key ) {
		$labels = array(
			'_thumbnail_id'                   => __( 'Featured image', 'fd3-media-size-manager' ),
			'_product_image_gallery'          => __( 'Product gallery', 'fd3-media-size-manager' ),
			'_wc_additional_variation_images' => __( 'Product variation images', 'fd3-media-size-manager' ),
			'_fl_builder_data'                => __( 'Beaver Builder layout', 'fd3-media-size-manager' ),
			'_fl_builder_draft'               => __( 'Beaver Builder draft (unpublished changes)', 'fd3-media-size-manager' ),
			'_elementor_data'                 => __( 'Elementor layout', 'fd3-media-size-manager' ),
			'_et_pb_old_content'              => __( 'Divi layout', 'fd3-media-size-manager' ),
		);
		if ( isset( $labels[ $key ] ) ) {
			return $labels[ $key ];
		}
		/* translators: %s: custom field name. */
		return sprintf( __( 'Custom field: %s', 'fd3-media-size-manager' ), $key );
	}

	/**
	 * Merge records for the same post or setting, so each place is counted once.
	 *
	 * @param array $uses Records.
	 * @return array
	 */
	private static function dedupe( array $uses ) {
		$merged = array();
		foreach ( $uses as $use ) {
			$key = $use['key'];
			unset( $use['key'] );
			if ( ! isset( $merged[ $key ] ) ) {
				$merged[ $key ] = $use;
			} elseif ( false === strpos( $merged[ $key ]['where'], $use['where'] ) ) {
				$merged[ $key ]['where'] .= ', ' . $use['where'];
			}
		}
		return array_values( $merged );
	}
}

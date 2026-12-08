<?php
/**
 * Templates: what a report is made of (sections of blocks), stored as recapkit_template posts.
 *
 * The post title is the template's name; the definition (description, cover title and sections) is the post meta
 * _recapkit_template. A published template can be used for new reports; a draft one is turned off. A report copies
 * the definition when it's created, so editing a template never changes reports already written.
 *
 * @package RecapKit
 */

defined( 'ABSPATH' ) || exit;

/**
 * Templates.
 */
final class RecapKit_Templates {

	const META = '_recapkit_template';

	const LIMITS = array(
		'sections' => 20,
		'blocks'   => 30, // per section
		'total'    => 200,
	);

	/** Starter templates bundled in starters/: key => file. */
	const STARTERS = array( 'blank', 'care', 'handover', 'audit' );

	/**
	 * A template definition, cleaned. Ids stay unique across the whole template.
	 *
	 * @param mixed $raw Posted or imported definition.
	 * @return array [ description, cover, sections ]
	 */
	public static function sanitize( $raw ) {
		$raw      = is_array( $raw ) ? $raw : array();
		$used     = array();
		$total    = 0;
		$sections = array();
		$unique   = static function ( $id, $prefix ) use ( &$used ) {
			$id = RecapKit_Blocks::id( $id );
			if ( '' === $id || isset( $used[ $id ] ) || 'details' === $id ) {
				do {
					$id = RecapKit_Blocks::new_id( $prefix );
				} while ( isset( $used[ $id ] ) );
			}
			$used[ $id ] = true;
			return $id;
		};
		foreach ( array_slice( is_array( $raw['sections'] ?? null ) ? array_values( $raw['sections'] ) : array(), 0, self::LIMITS['sections'] ) as $section ) {
			if ( ! is_array( $section ) ) {
				continue;
			}
			$blocks = array();
			foreach ( array_slice( is_array( $section['blocks'] ?? null ) ? array_values( $section['blocks'] ) : array(), 0, self::LIMITS['blocks'] ) as $block ) {
				if ( ! is_array( $block ) || ! RecapKit_Blocks::exists( $block['type'] ?? '' ) || $total >= self::LIMITS['total'] ) {
					continue;
				}
				$blocks[] = array(
					'id'     => $unique( $block['id'] ?? '', 'b' ),
					'type'   => $block['type'],
					'label'  => RecapKit_Blocks::line( $block['label'] ?? '', 120 ),
					'help'   => RecapKit_Blocks::line( $block['help'] ?? '', 300 ),
					'config' => RecapKit_Blocks::sanitize_config( $block['type'], $block['config'] ?? array() ),
				);
				++$total;
			}
			$title = RecapKit_Blocks::line( $section['title'] ?? '', 120 );
			if ( '' === $title && ! $blocks ) {
				continue;
			}
			$sections[] = array(
				'id'     => $unique( $section['id'] ?? '', 's' ),
				'title'  => '' !== $title ? $title : __( 'Untitled section', 'recapkit' ),
				'intro'  => RecapKit_Blocks::para( $section['intro'] ?? '', 1000 ),
				'blocks' => $blocks,
			);
		}
		return array(
			'description' => RecapKit_Blocks::line( $raw['description'] ?? '', 300 ),
			'cover'       => RecapKit_Blocks::line( $raw['cover'] ?? '', 80 ),
			'sections'    => $sections,
		);
	}

	/**
	 * A template's definition, or null.
	 *
	 * @param int $id Template post ID.
	 * @return array|null [ id, name, active, description, cover, sections ]
	 */
	public static function get( $id ) {
		$post = get_post( (int) $id );
		if ( ! $post || RecapKit_Post_Types::TEMPLATE !== $post->post_type || 'trash' === $post->post_status ) {
			return null;
		}
		$def = get_post_meta( $post->ID, self::META, true );
		$def = is_array( $def ) ? $def : array();
		return array(
			'id'          => $post->ID,
			'name'        => $post->post_title,
			'active'      => 'publish' === $post->post_status,
			'description' => (string) ( $def['description'] ?? '' ),
			'cover'       => (string) ( $def['cover'] ?? '' ),
			'sections'    => (array) ( $def['sections'] ?? array() ),
		);
	}

	/**
	 * All templates, newest first.
	 *
	 * @param bool $active_only Only those that can be used for new reports.
	 * @return array[]
	 */
	public static function all( $active_only = false ) {
		$ids = get_posts(
			array(
				'post_type'              => RecapKit_Post_Types::TEMPLATE,
				'post_status'            => $active_only ? array( 'publish' ) : array( 'publish', 'draft' ),
				'posts_per_page'         => 100,
				'orderby'                => 'title',
				'order'                  => 'ASC',
				'fields'                 => 'ids',
				'no_found_rows'          => true,
				'update_post_term_cache' => false,
			)
		);
		update_meta_cache( 'post', $ids );
		return array_values( array_filter( array_map( array( __CLASS__, 'get' ), $ids ) ) );
	}

	/**
	 * Creates or updates a template. The caller checks the capability and nonce.
	 *
	 * @param int    $id     Template ID, 0 for a new one.
	 * @param string $name   Name.
	 * @param mixed  $def    Definition (cleaned here).
	 * @param bool   $active Can it be used for new reports?
	 * @return int|WP_Error Template ID.
	 */
	public static function save( $id, $name, $def, $active = true ) {
		$name = RecapKit_Blocks::line( $name, 120 );
		$data = array(
			'post_type'   => RecapKit_Post_Types::TEMPLATE,
			'post_title'  => '' !== $name ? $name : __( 'Untitled template', 'recapkit' ),
			'post_status' => $active ? 'publish' : 'draft',
		);
		if ( $id ) {
			$data['ID'] = (int) $id;
			$result     = wp_update_post( wp_slash( $data ), true );
		} else {
			$result = wp_insert_post( wp_slash( $data ), true );
		}
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		update_post_meta( $result, self::META, wp_slash( self::sanitize( $def ) ) );
		return (int) $result;
	}

	/**
	 * A starter template's name and definition, or null.
	 *
	 * @param string $key One of STARTERS.
	 * @return array|null [ name, description, cover, sections ]
	 */
	public static function starter( $key ) {
		if ( ! in_array( $key, self::STARTERS, true ) ) {
			return null;
		}
		$starter = include RECAPKIT_PATH . 'starters/' . $key . '.php';
		return is_array( $starter ) ? $starter : null;
	}

	/** Every starter: key => [ name, description ]. */
	public static function starters() {
		$out = array();
		foreach ( self::STARTERS as $key ) {
			$starter = self::starter( $key );
			if ( $starter ) {
				$out[ $key ] = $starter;
			}
		}
		return $out;
	}

	/**
	 * Reports per template, in one grouped query (Trash not counted).
	 *
	 * @return int[] template ID => count
	 */
	public static function report_counts() {
		global $wpdb;
		static $counts = null;
		if ( null === $counts ) {
			$rows   = $wpdb->get_results( $wpdb->prepare( "SELECT m.meta_value AS tpl, COUNT(*) AS n FROM {$wpdb->postmeta} m INNER JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE m.meta_key = %s AND p.post_type = %s AND p.post_status NOT IN ( 'trash', 'auto-draft' ) GROUP BY m.meta_value", RecapKit_Reports::META_TEMPLATE, RecapKit_Post_Types::REPORT ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- one grouped count for the templates list, fresh on each load
			$counts = array();
			foreach ( (array) $rows as $row ) {
				$counts[ (int) $row->tpl ] = (int) $row->n;
			}
		}
		return $counts;
	}

	/** Number of blocks in a definition. */
	public static function block_count( array $def ) {
		$n = 0;
		foreach ( (array) ( $def['sections'] ?? array() ) as $section ) {
			$n += count( (array) $section['blocks'] );
		}
		return $n;
	}
}

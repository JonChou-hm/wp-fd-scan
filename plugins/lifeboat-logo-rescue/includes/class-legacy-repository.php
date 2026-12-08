<?php
/**
 * Read-only access to legacy logo records.
 *
 * @package Logo_Rescue
 */

defined( 'ABSPATH' ) || exit;

class Logo_Rescue_Legacy_Repository {
	const POST_TYPE = 'logoshowcase';
	const TAXONOMY  = 'wplss_logo_showcase_cat';
	const LINK_META = 'wplss_slide_link';
	const MAX_LIMIT = 100;
	const MAX_ALL_LIMIT = 500;

	/**
	 * Normalize query-related shortcode values without touching global input.
	 *
	 * @param array<string,mixed> $attributes Raw attributes.
	 * @return array<string,mixed>
	 */
	public static function normalize_query_attributes( array $attributes ) {
		$raw_limit = isset( $attributes['limit'] ) ? trim( (string) $attributes['limit'] ) : '15';
		if ( '-1' === $raw_limit ) {
			$limit = self::MAX_ALL_LIMIT;
		} elseif ( is_numeric( $raw_limit ) && (float) $raw_limit < 0 ) {
			$limit = 15;
		} else {
			$limit = max( 1, min( self::MAX_LIMIT, absint( $raw_limit ) ) );
		}

		$allowed_orderby = array( 'none', 'ID', 'author', 'title', 'name', 'rand', 'date' );
		$orderby         = isset( $attributes['orderby'] ) ? sanitize_key( $attributes['orderby'] ) : 'date';
		if ( 'id' === $orderby ) {
			$orderby = 'ID';
		}
		if ( 'post_date' === $orderby ) {
			$orderby = 'date';
		}
		if ( ! in_array( $orderby, $allowed_orderby, true ) ) {
			$orderby = 'date';
		}

		$order = isset( $attributes['order'] ) ? strtoupper( sanitize_text_field( $attributes['order'] ) ) : 'ASC';
		if ( ! in_array( $order, array( 'ASC', 'DESC' ), true ) ) {
			$order = 'ASC';
		}

		return array(
			'limit'    => $limit,
			'orderby'  => $orderby,
			'order'    => $order,
			'cat_id'   => isset( $attributes['cat_id'] ) ? self::normalize_ids( $attributes['cat_id'] ) : array(),
		);
	}

	/** @param mixed $value Value. @return int[] */
	private static function normalize_ids( $value ) {
		$ids = array_map( 'absint', preg_split( '/[\s,]+/', (string) $value, -1, PREG_SPLIT_NO_EMPTY ) );
		return array_values( array_unique( array_filter( $ids ) ) );
	}

	/**
	 * Fetch published logo records. No legacy data is modified.
	 *
	 * @param array<string,mixed> $attributes Normalized or raw shortcode attributes.
	 * @return array<int,array<string,mixed>>
	 */
	public function find( array $attributes ) {
		$normalized = self::normalize_query_attributes( $attributes );
		$args       = array(
			'post_type'              => self::POST_TYPE,
			'post_status'            => 'publish',
			'posts_per_page'         => $normalized['limit'],
			'orderby'                => $normalized['orderby'],
			'order'                  => $normalized['order'],
			'no_found_rows'          => true,
			'ignore_sticky_posts'    => true,
			'update_post_term_cache' => false,
		);

		if ( $normalized['cat_id'] ) {
			$args['tax_query'] = array(
				array( 'taxonomy' => self::TAXONOMY, 'field' => 'term_id', 'terms' => $normalized['cat_id'] ),
			);
		}

		$records = array();
		foreach ( ( new WP_Query( $args ) )->posts as $post ) {
			$attachment_id = get_post_thumbnail_id( $post );
			$records[]     = array(
				'id'            => (int) $post->ID,
				'title'         => get_the_title( $post ),
				'attachment_id' => (int) $attachment_id,
				'alt'           => $attachment_id ? (string) get_post_meta( $attachment_id, '_wp_attachment_image_alt', true ) : '',
				'url'           => self::safe_destination_url( get_post_meta( $post->ID, self::LINK_META, true ) ),
			);
		}
		return $records;
	}

	/** @param mixed $url Stored URL. @return string */
	public static function safe_destination_url( $url ) {
		$url    = esc_url_raw( trim( (string) $url ), array( 'http', 'https' ) );
		$scheme = wp_parse_url( $url, PHP_URL_SCHEME );
		return in_array( $scheme, array( 'http', 'https' ), true ) ? $url : '';
	}
}

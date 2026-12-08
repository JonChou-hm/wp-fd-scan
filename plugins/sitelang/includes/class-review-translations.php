<?php
/**
 * WooCommerce product review translation service.
 *
 * @package SiteLangWC
 */

namespace SiteLangWC;

defined( 'ABSPATH' ) || exit;

/**
 * Collects source reviews and creates linked translated review comments.
 */
final class Review_Translations {
	/**
	 * Languages service.
	 *
	 * @var Languages
	 */
	private $languages;

	/**
	 * Mapping repository.
	 *
	 * @var Mapping_Repository
	 */
	private $mapping;

	/**
	 * Constructor.
	 *
	 * @param Languages          $languages Languages service.
	 * @param Mapping_Repository $mapping Mapping repository.
	 */
	public function __construct( Languages $languages, Mapping_Repository $mapping ) {
		$this->languages = $languages;
		$this->mapping   = $mapping;
	}

	/**
	 * Register review-media safeguards.
	 *
	 * Translated reviews reference the original review attachments. Remove those
	 * references before media plugins process deletion so the shared attachment
	 * remains available to the original review.
	 *
	 * @return void
	 */
	public function init() {
		add_action( 'delete_comment', array( $this, 'protect_shared_review_media' ), 1 );
	}

	/**
	 * Add approved source reviews to an AI field map.
	 *
	 * @param array<string,string> $fields Translation fields.
	 * @param int                  $product_id Original product ID.
	 * @return array<string,int> Field key to source review ID map.
	 */
	public function collect_fields( array &$fields, $product_id ) {
		$map = array();

		foreach ( $this->get_source_reviews( $product_id ) as $review ) {
			$content = trim( (string) $review->comment_content );
			if ( '' === $content ) {
				continue;
			}

			$key            = 'review:' . absint( $review->comment_ID );
			$fields[ $key ] = $content;
			$map[ $key ]    = absint( $review->comment_ID );
		}

		return $map;
	}

	/**
	 * Apply translated review fields to a linked translated product.
	 *
	 * @param int                 $translation_id Translated product ID.
	 * @param string              $language_code Target language code.
	 * @param array<string,mixed> $translated Translated fields.
	 * @param array<string,int>   $review_fields Field key to source review ID map.
	 * @return int Number of translated reviews created or updated.
	 */
	public function apply( $translation_id, $language_code, array $translated, array $review_fields ) {
		$translation_id = absint( $translation_id );
		$language_code  = $this->languages->sanitize_code( $language_code );
		$row            = $this->mapping->get_by_translation_id( $translation_id );

		if ( ! $translation_id || '' === $language_code || ! $row || 'product' !== get_post_type( $translation_id ) ) {
			return 0;
		}

		$source_ids = array();
		$translated_by_source = array();
		$count = 0;

		foreach ( $review_fields as $field_key => $source_review_id ) {
			$source_review_id = absint( $source_review_id );
			if ( ! $source_review_id || ! isset( $translated[ $field_key ] ) || ! is_string( $translated[ $field_key ] ) ) {
				continue;
			}

			$source = get_comment( $source_review_id );
			$content = trim( wp_kses_post( $translated[ $field_key ] ) );
			if ( ! $source instanceof \WP_Comment || (int) $source->comment_post_ID !== (int) $row->original_id || '1' !== (string) $source->comment_approved || '' === $content ) {
				continue;
			}

			$source_ids[] = $source_review_id;
			$existing_id = $this->get_translated_review_id( $source_review_id, $translation_id, $language_code );
			$parent_id   = 0;
			if ( $source->comment_parent ) {
				$parent_id = isset( $translated_by_source[ (int) $source->comment_parent ] )
					? absint( $translated_by_source[ (int) $source->comment_parent ] )
					: $this->get_translated_review_id( (int) $source->comment_parent, $translation_id, $language_code );
			}

			$data = array(
				'comment_ID'           => $existing_id,
				'comment_post_ID'      => $translation_id,
				'comment_author'       => $source->comment_author,
				'comment_author_email' => $source->comment_author_email,
				'comment_author_url'   => $source->comment_author_url,
				'comment_author_IP'    => $source->comment_author_IP,
				'comment_date'         => $source->comment_date,
				'comment_date_gmt'     => $source->comment_date_gmt,
				'comment_content'      => $content,
				'comment_karma'        => (int) $source->comment_karma,
				'comment_approved'     => 1,
				'comment_agent'        => $source->comment_agent,
				'comment_type'         => 'review',
				'comment_parent'       => $parent_id,
				'user_id'              => (int) $source->user_id,
			);

			if ( $existing_id ) {
				$result = wp_update_comment( $data, true );
				$translated_review_id = is_wp_error( $result ) ? 0 : $existing_id;
			} else {
				unset( $data['comment_ID'] );
				$translated_review_id = wp_insert_comment( $data );
			}

			if ( ! $translated_review_id ) {
				continue;
			}

			$translated_review_id = absint( $translated_review_id );
			update_comment_meta( $translated_review_id, '_sitelang_generated_review', 1 );
			update_comment_meta( $translated_review_id, '_sitelang_original_review_id', $source_review_id );
			update_comment_meta( $translated_review_id, '_sitelang_review_language', $language_code );
			$this->copy_review_meta( $source_review_id, $translated_review_id );
			$translated_by_source[ $source_review_id ] = $translated_review_id;
			++$count;
		}

		$this->remove_stale_generated_reviews( $translation_id, $language_code, $source_ids );
		$this->refresh_product_rating_cache( $translation_id );

		return $count;
	}

	/**
	 * Return original products with approved reviews for the admin table.
	 *
	 * @param int $limit Maximum products.
	 * @return array<int,object>
	 */
	public function get_products_with_reviews( $limit = 200 ) {
		global $wpdb;
		$mapping_table = $this->mapping->table();

		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT p.ID, p.post_title, COUNT(c.comment_ID) AS review_count
				FROM {$wpdb->posts} p
				INNER JOIN {$wpdb->comments} c ON c.comment_post_ID = p.ID
				LEFT JOIN %i m ON m.translation_id = p.ID
				WHERE p.post_type = %s
				AND p.post_status = %s
				AND c.comment_approved = '1'
				AND c.comment_type = %s
				AND m.id IS NULL
				GROUP BY p.ID, p.post_title
				ORDER BY p.post_title ASC
				LIMIT %d",
				$mapping_table,
				'product',
				'publish',
				'review',
				max( 1, min( 1000, absint( $limit ) ) )
			)
		);
	}

	/**
	 * Count generated translated reviews on a product.
	 *
	 * @param int    $translation_id Translated product ID.
	 * @param string $language_code Language code.
	 * @return int
	 */
	public function count_translated_reviews( $translation_id, $language_code ) {
		$query = new \WP_Comment_Query();
		return absint(
			$query->query(
				array(
					'post_id'    => absint( $translation_id ),
					'status'     => 'approve',
					'type'       => 'review',
					'count'      => true,
					'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
						array(
							'key'   => '_sitelang_generated_review',
							'value' => 1,
						),
						array(
							'key'   => '_sitelang_review_language',
							'value' => $this->languages->sanitize_code( $language_code ),
						),
					),
				)
			)
		);
	}

	/**
	 * Approved source product reviews in parent-safe order.
	 *
	 * @param int $product_id Product ID.
	 * @return array<int,\WP_Comment>
	 */
	private function get_source_reviews( $product_id ) {
		$reviews = get_comments(
			array(
				'post_id' => absint( $product_id ),
				'status'  => 'approve',
				'type'    => 'review',
				'orderby' => array(
					'comment_parent'   => 'ASC',
					'comment_date_gmt' => 'ASC',
				),
				'order'   => 'ASC',
				'number'  => 0,
			)
		);

		return is_array( $reviews ) ? $reviews : array();
	}

	/**
	 * Find an existing generated review translation.
	 *
	 * @param int    $source_review_id Original review ID.
	 * @param int    $translation_id Translated product ID.
	 * @param string $language_code Language code.
	 * @return int
	 */
	private function get_translated_review_id( $source_review_id, $translation_id, $language_code ) {
		$comments = get_comments(
			array(
				'post_id'    => absint( $translation_id ),
				'status'     => 'all',
				'type'       => 'review',
				'number'     => 1,
				'fields'     => 'ids',
				'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					array(
						'key'   => '_sitelang_original_review_id',
						'value' => absint( $source_review_id ),
					),
					array(
						'key'   => '_sitelang_review_language',
						'value' => $this->languages->sanitize_code( $language_code ),
					),
				),
			)
		);

		return ! empty( $comments[0] ) ? absint( $comments[0] ) : 0;
	}

	/**
	 * Copy WooCommerce review metadata without copying unrelated plugin data.
	 *
	 * @param int $source_review_id Source review ID.
	 * @param int $translated_review_id Translated review ID.
	 * @return void
	 */
	private function copy_review_meta( $source_review_id, $translated_review_id ) {
		foreach ( array( 'rating', 'verified', '_customer_user' ) as $key ) {
			$value = get_comment_meta( absint( $source_review_id ), $key, true );
			if ( '' === $value ) {
				delete_comment_meta( absint( $translated_review_id ), $key );
			} else {
				update_comment_meta( absint( $translated_review_id ), $key, $value );
			}
		}

		$this->copy_review_media_meta( $source_review_id, $translated_review_id );
	}

	/**
	 * Mirror supported review-image references without duplicating attachments.
	 *
	 * @param int $source_review_id Source review ID.
	 * @param int $translated_review_id Translated review ID.
	 * @return void
	 */
	private function copy_review_media_meta( $source_review_id, $translated_review_id ) {
		$keys = array(
			'_woodmart_image_id',
			'ivole_review_image',
			'ivole_review_image2',
		);

		/**
		 * Filter comment-meta keys that contain review image references.
		 *
		 * @param array<int,string> $keys Review image meta keys.
		 */
		$keys = apply_filters( 'sitelang_review_image_meta_keys', $keys );
		$keys = array_values( array_unique( array_filter( array_map( 'sanitize_key', (array) $keys ) ) ) );

		foreach ( $keys as $key ) {
			delete_comment_meta( absint( $translated_review_id ), $key );
			foreach ( get_comment_meta( absint( $source_review_id ), $key, false ) as $value ) {
				add_comment_meta( absint( $translated_review_id ), $key, $value );
			}
		}
	}

	/**
	 * Stop review plugins from deleting media shared with the original review.
	 *
	 * @param int $comment_id Comment being deleted.
	 * @return void
	 */
	public function protect_shared_review_media( $comment_id ) {
		if ( ! get_comment_meta( absint( $comment_id ), '_sitelang_generated_review', true ) ) {
			return;
		}

		$keys = apply_filters(
			'sitelang_review_image_meta_keys',
			array( '_woodmart_image_id', 'ivole_review_image', 'ivole_review_image2' )
		);
		foreach ( array_unique( array_filter( array_map( 'sanitize_key', (array) $keys ) ) ) as $key ) {
			delete_comment_meta( absint( $comment_id ), $key );
		}
	}

	/**
	 * Remove only SiteLang-generated reviews whose source is no longer approved.
	 *
	 * @param int              $translation_id Translated product ID.
	 * @param string           $language_code Language code.
	 * @param array<int,int>   $active_source_ids Active source review IDs.
	 * @return void
	 */
	private function remove_stale_generated_reviews( $translation_id, $language_code, array $active_source_ids ) {
		$generated = get_comments(
			array(
				'post_id'    => absint( $translation_id ),
				'status'     => 'all',
				'type'       => 'review',
				'number'     => 0,
				'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					array(
						'key'   => '_sitelang_generated_review',
						'value' => 1,
					),
					array(
						'key'   => '_sitelang_review_language',
						'value' => $this->languages->sanitize_code( $language_code ),
					),
				),
			)
		);

		$active_source_ids = array_map( 'absint', $active_source_ids );
		foreach ( $generated as $comment ) {
			$source_id = absint( get_comment_meta( $comment->comment_ID, '_sitelang_original_review_id', true ) );
			if ( ! in_array( $source_id, $active_source_ids, true ) ) {
				wp_delete_comment( $comment->comment_ID, true );
			}
		}
	}

	/**
	 * Refresh WooCommerce review counts and ratings after synchronization.
	 *
	 * @param int $product_id Product ID.
	 * @return void
	 */
	private function refresh_product_rating_cache( $product_id ) {
		clean_post_cache( absint( $product_id ) );
		if ( function_exists( 'wc_delete_product_transients' ) ) {
			wc_delete_product_transients( absint( $product_id ) );
		}
		if ( class_exists( '\WC_Comments' ) ) {
			\WC_Comments::clear_transients( absint( $product_id ) );
		}
	}
}

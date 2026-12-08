<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Tag_Steward_Discovery {
	const STATUSES = array( 'publish', 'draft', 'private', 'pending', 'future' );

	/**
	 * @return array<string,mixed>|WP_Error
	 */
	public function get_terms( $taxonomy, $search = '', $orderby = 'name', $order = 'ASC' ) {
		$config = Tag_Steward_Taxonomies::get( $taxonomy );
		if ( is_wp_error( $config ) ) {
			return $config;
		}

		$allowed_orderby = array( 'name', 'slug', 'count', 'term_id' );
		if ( ! in_array( $orderby, $allowed_orderby, true ) ) {
			$orderby = 'name';
		}
		$order = 'DESC' === strtoupper( $order ) ? 'DESC' : 'ASC';

		$args = array(
			'taxonomy'       => $taxonomy,
			'hide_empty'     => false,
			'orderby'        => $orderby,
			'order'          => $order,
			// Match the administrative taxonomy screen. In REST requests,
			// WooCommerce otherwise replaces Product Tag counts with
			// catalogue-visibility-aware front-end counts.
			'suppress_filter' => true,
		);
		if ( '' !== $search ) {
			$args['search'] = $search;
		}

		$terms = get_terms( $args );
		if ( is_wp_error( $terms ) ) {
			return $terms;
		}

		return array(
			'taxonomy' => $taxonomy,
			'label'    => $config['label'],
			'terms'    => array_map(
				static function ( WP_Term $term ) {
					return array(
						'id'              => (int) $term->term_id,
						'name'            => $term->name,
						'slug'            => $term->slug,
						'description'     => $term->description,
						'published_count' => (int) $term->count,
					);
				},
				$terms
			),
			'count_note' => __( 'Published count is the stored administrative assignment count shown by WordPress or WooCommerce. Draft, private, pending and scheduled assignments are calculated in the affected-content preview.', 'tag-steward' ),
		);
	}

	/**
	 * Read-only unique union preview for one or more terms.
	 *
	 * @return array<string,mixed>|WP_Error
	 */
	public function get_affected_content( $taxonomy, array $term_ids, $page = 1, $per_page = 50 ) {
		$config = Tag_Steward_Taxonomies::get( $taxonomy );
		if ( is_wp_error( $config ) ) {
			return $config;
		}

		$term_ids = array_values( array_unique( array_filter( array_map( 'absint', $term_ids ) ) ) );
		if ( empty( $term_ids ) ) {
			return new WP_Error( 'tag_steward_no_terms', __( 'Select at least one tag.', 'tag-steward' ), array( 'status' => 400 ) );
		}
		if ( count( $term_ids ) > 25 ) {
			return new WP_Error( 'tag_steward_too_many_terms', __( 'Select no more than 25 source tags in one preview.', 'tag-steward' ), array( 'status' => 400 ) );
		}

		foreach ( $term_ids as $term_id ) {
			$term = get_term( $term_id, $taxonomy );
			if ( ! $term instanceof WP_Term ) {
				return new WP_Error( 'tag_steward_invalid_term', __( 'A selected tag does not belong to the selected taxonomy.', 'tag-steward' ), array( 'status' => 400 ) );
			}
		}

		$page     = max( 1, absint( $page ) );
		$per_page = min( 100, max( 1, absint( $per_page ) ) );
		$query     = new WP_Query(
			array(
				'post_type'              => $config['post_type'],
				'post_status'            => self::STATUSES,
				'posts_per_page'         => $per_page,
				'paged'                  => $page,
				'orderby'                => 'ID',
				'order'                  => 'ASC',
				'fields'                 => 'ids',
				'ignore_sticky_posts'    => true,
				'no_found_rows'          => false,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Taxonomy relationship filtering is the requested operation scope and results are paginated and ID-only.
				'tax_query'              => array(
					array(
						'taxonomy' => $taxonomy,
						'field'    => 'term_id',
						'terms'    => $term_ids,
						'operator' => 'IN',
					),
				),
			)
		);

		$items   = array();
		$skipped = array();
		$protected_entries = Tag_Steward_Protected::get_enriched_entries( $taxonomy );
		$grouped_parents   = 'product' === $config['post_type'] ? $this->get_grouped_parent_map() : array();
		foreach ( $query->posts as $content_id ) {
			if ( ! current_user_can( 'edit_post', $content_id ) ) {
				$skipped[] = array(
					'id'     => (int) $content_id,
					'reason' => __( 'The current user cannot edit this item.', 'tag-steward' ),
				);
				continue;
			}
			$items[] = $this->build_item_snapshot( (int) $content_id, $taxonomy, $config['post_type'], $protected_entries, $grouped_parents );
		}

		$status_counts = $this->get_status_counts( $config['post_type'], $taxonomy, $term_ids );

		return array(
			'taxonomy'          => $taxonomy,
			'label'             => $config['label'],
			'selected_term_ids' => $term_ids,
			'unique_total'      => (int) $query->found_posts,
			'status_counts'     => $status_counts,
			'page'              => $page,
			'per_page'          => $per_page,
			'total_pages'       => (int) $query->max_num_pages,
			'items'             => $items,
			'skipped'           => $skipped,
			'trash_excluded'    => true,
			'read_only'         => true,
			'protected_classifications' => $protected_entries,
		);
	}

	/**
	 * Build a fresh snapshot for one known content item.
	 *
	 * @return array<string,mixed>|WP_Error
	 */
	public function get_content_snapshot( $taxonomy, $content_id ) {
		$config = Tag_Steward_Taxonomies::get( $taxonomy );
		if ( is_wp_error( $config ) ) {
			return $config;
		}
		$content_id = absint( $content_id );
		$post       = get_post( $content_id );
		if ( ! $post || $config['post_type'] !== $post->post_type || 'trash' === $post->post_status ) {
			return new WP_Error( 'tag_steward_invalid_content', __( 'The content item is unavailable, trashed or belongs to another content type.', 'tag-steward' ), array( 'status' => 409 ) );
		}
		if ( ! in_array( $post->post_status, self::STATUSES, true ) || ! current_user_can( 'edit_post', $content_id ) ) {
			return new WP_Error( 'tag_steward_content_not_editable', __( 'The content item is no longer in an editable supported state.', 'tag-steward' ), array( 'status' => 403 ) );
		}
		$protected = Tag_Steward_Protected::get_enriched_entries( $taxonomy );
		$parents   = 'product' === $config['post_type'] ? $this->get_grouped_parent_map() : array();
		return $this->build_item_snapshot( $content_id, $taxonomy, $config['post_type'], $protected, $parents );
	}

	/**
	 * Resolve the complete unique affected ID set in one read-only query.
	 *
	 * @return array<int,int>|WP_Error
	 */
	public function get_affected_ids( $taxonomy, array $term_ids ) {
		$config = Tag_Steward_Taxonomies::get( $taxonomy );
		if ( is_wp_error( $config ) ) {
			return $config;
		}
		$term_ids = array_values( array_unique( array_filter( array_map( 'absint', $term_ids ) ) ) );
		if ( empty( $term_ids ) ) {
			return new WP_Error( 'tag_steward_no_terms', __( 'Select at least one tag.', 'tag-steward' ), array( 'status' => 400 ) );
		}
		$query = new WP_Query(
			array(
				'post_type'              => $config['post_type'],
				'post_status'            => self::STATUSES,
				'posts_per_page'         => -1,
				'orderby'                => 'ID',
				'order'                  => 'ASC',
				'fields'                 => 'ids',
				'ignore_sticky_posts'    => true,
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- A complete unique ID set is required before guarded preparation; the query returns IDs only with caches disabled.
				'tax_query'              => array(
					array( 'taxonomy' => $taxonomy, 'field' => 'term_id', 'terms' => $term_ids, 'operator' => 'IN' ),
				),
			)
		);
		return array_values( array_map( 'intval', $query->posts ) );
	}

	private function get_status_counts( $post_type, $taxonomy, array $term_ids ) {
		$counts = array();
		foreach ( self::STATUSES as $status ) {
			$query = new WP_Query(
				array(
					'post_type'              => $post_type,
					'post_status'            => $status,
					'posts_per_page'         => 1,
					'fields'                 => 'ids',
					'no_found_rows'          => false,
					'ignore_sticky_posts'    => true,
					'update_post_meta_cache' => false,
					'update_post_term_cache' => false,
					// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Per-status taxonomy counts are required for the read-only affected-content preview and return one ID per status.
					'tax_query'              => array(
						array(
							'taxonomy' => $taxonomy,
							'field'    => 'term_id',
							'terms'    => $term_ids,
							'operator' => 'IN',
						),
					),
				)
			);
			$label            = 'future' === $status ? 'scheduled' : $status;
			$counts[ $label ] = (int) $query->found_posts;
		}
		return $counts;
	}

	private function build_item_snapshot( $content_id, $selected_taxonomy, $post_type, array $protected_entries, array $grouped_parents ) {
		$post       = get_post( $content_id );
		$taxonomies = get_object_taxonomies( $post_type, 'names' );
		$term_map   = array();
		$term_details = array();

		foreach ( $taxonomies as $taxonomy ) {
			$terms = wp_get_object_terms( $content_id, $taxonomy, array( 'orderby' => 'term_id', 'order' => 'ASC' ) );
			if ( is_wp_error( $terms ) ) {
				$term_map[ $taxonomy ]     = array();
				$term_details[ $taxonomy ] = array();
				continue;
			}
			$term_map[ $taxonomy ] = array_map( static function ( WP_Term $term ) { return (int) $term->term_id; }, $terms );
			$term_details[ $taxonomy ] = array_map(
				static function ( WP_Term $term ) {
					return array( 'id' => (int) $term->term_id, 'name' => $term->name, 'slug' => $term->slug );
				},
				$terms
			);
		}

		$protected_memberships = array_map(
			static function ( $entry ) use ( $term_map ) {
				$entry['present'] = isset( $term_map[ $entry['taxonomy'] ] ) && in_array( $entry['term_id'], $term_map[ $entry['taxonomy'] ], true );
				return $entry;
			},
			$protected_entries
		);

		$core_post_fields = array(
			'post_date'             => $post->post_date,
			'post_date_gmt'         => $post->post_date_gmt,
			'post_content'          => $post->post_content,
			'post_title'            => $post->post_title,
			'post_excerpt'          => $post->post_excerpt,
			'post_status'           => $post->post_status,
			'comment_status'        => $post->comment_status,
			'ping_status'           => $post->ping_status,
			'post_password'         => $post->post_password,
			'post_name'             => $post->post_name,
			'to_ping'               => $post->to_ping,
			'pinged'                => $post->pinged,
			'post_modified'         => $post->post_modified,
			'post_modified_gmt'     => $post->post_modified_gmt,
			'post_content_filtered' => $post->post_content_filtered,
			'post_parent'           => (int) $post->post_parent,
			'guid'                  => $post->guid,
			'menu_order'            => (int) $post->menu_order,
			'post_type'             => $post->post_type,
			'post_mime_type'        => $post->post_mime_type,
		);
		$stable_core_post_fields = $core_post_fields;
		unset( $stable_core_post_fields['post_modified'], $stable_core_post_fields['post_modified_gmt'] );

		$item = array(
			'id'                    => $content_id,
			'content_type'          => $post_type,
			'selected_taxonomy'     => $selected_taxonomy,
			'title'                 => html_entity_decode( wp_strip_all_tags( get_the_title( $content_id ) ), ENT_QUOTES | ENT_HTML5, get_bloginfo( 'charset' ) ),
			'status'                => $post->post_status,
			'status_label'          => 'future' === $post->post_status ? 'scheduled' : $post->post_status,
			'parent_id'             => (int) $post->post_parent,
			'selected_tag_ids'      => isset( $term_map[ $selected_taxonomy ] ) ? $term_map[ $selected_taxonomy ] : array(),
			'category_ids'          => $this->category_ids( $post_type, $term_map ),
			'all_taxonomy_term_ids' => $term_map,
			'all_taxonomy_terms'    => $term_details,
			'current_tags'          => isset( $term_details[ $selected_taxonomy ] ) ? $term_details[ $selected_taxonomy ] : array(),
			'current_categories'    => $this->category_terms( $post_type, $term_details ),
			'protected_memberships' => $protected_memberships,
			'content_properties'    => array(
				'author_id'         => (int) $post->post_author,
				'published_at_gmt'  => $post->post_date_gmt,
				'featured_image_id' => (int) get_post_thumbnail_id( $content_id ),
				'core_post_fields_fingerprint' => Tag_Steward_Snapshot::fingerprint( $core_post_fields ),
				'stable_core_post_fields_fingerprint' => Tag_Steward_Snapshot::fingerprint( $stable_core_post_fields ),
				'modified_at'       => $post->post_modified,
				'modified_at_gmt'   => $post->post_modified_gmt,
			),
		);

		if ( 'product' === $post_type && function_exists( 'wc_get_product' ) ) {
			$product = wc_get_product( $content_id );
			if ( $product ) {
				$item['product_type']      = $product->get_type();
				$item['catalog_visibility'] = $product->get_catalog_visibility();
				$item['grouped_children']   = is_a( $product, 'WC_Product_Grouped' ) ? array_map( 'intval', $product->get_children() ) : array();
				$item['grouped_parent_ids'] = isset( $grouped_parents[ $content_id ] ) ? $grouped_parents[ $content_id ] : array();
				$item['product_safety_state'] = $this->product_safety_state( $product );
			}
		}

		return $item;
	}

	private function product_safety_state( WC_Product $product ) {
		$attributes = array();
		foreach ( $product->get_attributes() as $attribute ) {
			if ( ! is_a( $attribute, 'WC_Product_Attribute' ) ) {
				continue;
			}
			$options = $attribute->get_options();
			sort( $options );
			$attributes[] = array(
				'id'        => (int) $attribute->get_id(),
				'name'      => $attribute->get_name(),
				'options'   => $options,
				'position'  => (int) $attribute->get_position(),
				'visible'   => (bool) $attribute->get_visible(),
				'variation' => (bool) $attribute->get_variation(),
			);
		}
		usort( $attributes, static function ( $a, $b ) { return strcmp( $a['name'], $b['name'] ); } );

		$downloads = array();
		foreach ( $product->get_downloads() as $download ) {
			$downloads[] = array( 'id' => $download->get_id(), 'name' => $download->get_name(), 'file' => $download->get_file() );
		}
		usort( $downloads, static function ( $a, $b ) { return strcmp( $a['id'], $b['id'] ); } );

		$variation_ids = is_a( $product, 'WC_Product_Variable' ) ? array_map( 'intval', $product->get_children() ) : array();
		sort( $variation_ids, SORT_NUMERIC );

		return array(
			'sku'               => $product->get_sku(),
			'price'             => $product->get_price(),
			'regular_price'     => $product->get_regular_price(),
			'sale_price'        => $product->get_sale_price(),
			'stock_status'      => $product->get_stock_status(),
			'manage_stock'      => $product->get_manage_stock(),
			'stock_quantity'    => $product->get_stock_quantity(),
			'virtual'           => $product->get_virtual(),
			'downloadable'      => $product->get_downloadable(),
			'download_limit'    => $product->get_download_limit(),
			'download_expiry'   => $product->get_download_expiry(),
			'downloads'         => $downloads,
			'attributes'        => $attributes,
			'variation_ids'     => $variation_ids,
		);
	}

	private function category_ids( $post_type, array $term_map ) {
		$taxonomy = 'product' === $post_type ? 'product_cat' : 'category';
		return isset( $term_map[ $taxonomy ] ) ? $term_map[ $taxonomy ] : array();
	}

	private function category_terms( $post_type, array $term_details ) {
		$taxonomy = 'product' === $post_type ? 'product_cat' : 'category';
		return isset( $term_details[ $taxonomy ] ) ? $term_details[ $taxonomy ] : array();
	}

	private function get_grouped_parent_map() {
		$map = array();
		if ( ! function_exists( 'wc_get_products' ) ) {
			return $map;
		}
		$grouped_ids = wc_get_products(
			array(
				'type'   => 'grouped',
				'status' => self::STATUSES,
				'limit'  => -1,
				'return' => 'ids',
			)
		);
		foreach ( is_array( $grouped_ids ) ? $grouped_ids : array() as $parent_id ) {
			$product = wc_get_product( $parent_id );
			if ( ! $product ) {
				continue;
			}
			foreach ( $product->get_children() as $child_id ) {
				$map[ (int) $child_id ][] = (int) $parent_id;
			}
		}
		return $map;
	}
}

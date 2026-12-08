<?php

namespace SearchDesk;

defined( 'ABSPATH' ) || exit;

class Native_Fallback implements Index_Backend {

	public function id() {
		return 'native';
	}

	public function is_ready( $lang ) {
		return true;
	}

	public function search( Query $query, $limit ) {
		$started = microtime( true );
		$limit   = $limit > 0 ? $limit : Searcher::max_ids();
		$ids     = $this->sku_matches( $query );
		if ( count( $ids ) < $limit && '' !== $query->text ) {
			$native = new \WP_Query(
				array(
					'post_type'              => 'product',
					'post_status'            => 'publish',
					's'                      => $query->text,
					'fields'                 => 'ids',
					'posts_per_page'         => $limit,
					'no_found_rows'          => true,
					'ignore_sticky_posts'    => true,
					'suppress_filters'       => false,
					'update_post_meta_cache' => false,
					'update_post_term_cache' => false,
					'search_desk_internal'   => 1,
				)
			);
			$ids    = array_merge( $ids, array_map( 'intval', (array) $native->posts ) );
		}
		$result          = Result::of( array_slice( $ids, 0, $limit ), $this->id() );
		$result->time_ms = round( ( microtime( true ) - $started ) * 1000, 1 );
		return $result;
	}

	private function sku_matches( Query $query ) {
		if ( ! Settings::source( 'sku' ) || '' === $query->text ) {
			return array();
		}
		$codes = array_slice( array_unique( array_merge( array( $query->text ), (array) preg_split( '/\s+/', $query->text ) ) ), 0, Text::MAX_TOKENS + 1 );
		$ids   = array();
		foreach ( $codes as $code ) {
			$id = '' === $code ? 0 : self::product_by_sku( (string) $code );
			if ( $id > 0 && ! in_array( $id, $ids, true ) ) {
				$ids[] = $id;
			}
		}
		return $ids;
	}

	public static function product_by_sku( $code ) {
		global $wpdb;
		$code = trim( (string) $code );
		if ( '' === $code || strlen( $code ) > 100 ) {
			return 0;
		}
		$key   = 'sku:' . Option_Index::last_changed() . ':' . md5( $code );
		$found = wp_cache_get( $key, Searcher::CACHE_GROUP );
		if ( false === $found ) {
			$found = (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
				$wpdb->prepare(
					"SELECT CASE WHEN p.post_type = 'product_variation' THEN p.post_parent ELSE p.ID END FROM %i l INNER JOIN %i p ON p.ID = l.product_id LEFT JOIN %i pp ON pp.ID = p.post_parent WHERE l.sku = %s AND p.post_status = 'publish' AND ( p.post_type = 'product' OR pp.post_status = 'publish' ) LIMIT 1",
					$wpdb->prefix . 'wc_product_meta_lookup',
					$wpdb->posts,
					$wpdb->posts,
					$code
				)
			);
			wp_cache_set( $key, $found, Searcher::CACHE_GROUP, Searcher::CACHE_TTL );
		}
		return (int) $found;
	}

	public function status( $lang ) {
		return array( 'status' => 'ready' );
	}

	public function handle_changes( array $ids, $reason ) {
	}

	public function rebuild( $lang ) {
	}
}

<?php

namespace SearchDesk;

defined( 'ABSPATH' ) || exit;

class Searcher {

	const CACHE_GROUP = 'search_desk';
	const CACHE_TTL   = 600;
	const MAX_IDS     = 1000;

	private $memo = array();

	private $index;

	private $native;

	public function __construct( Option_Index $index ) {
		$this->index  = $index;
		$this->native = new Native_Fallback();
	}

	public static function max_ids() {
		return max( 1, (int) apply_filters( 'search_desk_max_result_ids', self::MAX_IDS ) );
	}

	public function backend( $lang ) {
		$free = $this->index->is_ready( $lang ) ? $this->index : $this->native;
		$backend = apply_filters( 'search_desk_backend', $free, $lang );
		if ( $backend instanceof Index_Backend && $backend !== $free && $backend->is_ready( $lang ) ) {
			return $backend;
		}
		return $free;
	}

	public function search( Query $query, $limit = 0 ) {
		$key = $query->key();
		if ( ! isset( $this->memo[ $key ] ) ) {
			$this->memo[ $key ] = $this->run( $query );
		}
		$result = clone $this->memo[ $key ];
		if ( $limit > 0 && count( $result->ids ) > $limit ) {
			$result->ids = array_slice( $result->ids, 0, $limit );
		}
		return $result;
	}

	public function reset() {
		$this->memo = array();
	}

	private function exact_code( Query $query ) {
		if ( ! Settings::source( 'sku' ) || preg_match( '/\s/', $query->text ) || ! apply_filters( 'search_desk_exact_code_only', true, $query ) ) {
			return 0;
		}
		return Native_Fallback::product_by_sku( $query->text );
	}

	public function cache_key( Query $query, $backend = null ) {
		$backend = $backend instanceof Index_Backend ? $backend : $this->backend( $query->lang );
		return 'ids:' . $query->lang . ':' . Option_Index::last_changed() . ':' . $backend->id() . ':' . hash( 'sha256', $query->key() . '|' . wp_json_encode( Fields::weights( $query ) ) );
	}

	private function run( Query $query ) {
		$short = apply_filters( 'search_desk_pre_search', null, $query );
		if ( $short instanceof Result ) {
			return $short;
		}
		if ( $query->is_empty() ) {
			return Result::of( array(), 'none' );
		}

		$backend = $this->backend( $query->lang );
		$cache   = $this->cache_key( $query, $backend );
		$result  = Result::from_array( wp_cache_get( $cache, self::CACHE_GROUP ) );
		if ( null === $result ) {
			try {
				$result = $backend->search( $query, 2 * self::max_ids() );
			} catch ( \Throwable $e ) {
				$result = $this->native->search( $query, 0 );
			}
			$result->ids = array_slice( $result->ids, 0, 2 * self::max_ids() );
			$exact       = $this->exact_code( $query );
			if ( $exact > 0 ) {
				$result->ids   = array( $exact );
				$result->total = 1;
			}
			wp_cache_set( $cache, $result->to_array(), self::CACHE_GROUP, self::CACHE_TTL );
		}

		$ids = apply_filters( 'search_desk_ranked_ids', $result->ids, $query, $result );
		$ids = is_array( $ids ) ? $ids : $result->ids;

		Languages::switch_to( $query->lang );
		try {
			$ids = Visibility::filter_ids( $ids, $query->context );
		} finally {
			Languages::restore();
		}
		$result->ids   = array_slice( $ids, 0, self::max_ids() );
		$result->total = count( $result->ids );

		$filtered = apply_filters( 'search_desk_result', $result, $query );
		return $filtered instanceof Result ? $filtered : $result;
	}
}

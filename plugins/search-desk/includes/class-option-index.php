<?php

namespace SearchDesk;

defined( 'ABSPATH' ) || exit;

class Option_Index implements Index_Backend {

	const STATE        = 'search_desk_index_state';
	const LOCK         = 'search_desk_index_lock';
	const LAST_CHANGED = 'search_desk_last_changed';
	const REQUEST      = 'search_desk_index_requests';
	const PREFIX       = 'search_desk_index_';
	const SCHEMA       = '1';
	const CHUNK_DOCS   = 256;
	const CHUNK_BYTES  = 900000;
	const MAX_BYTES    = 6291456;
	const MAX_SCAN_MS  = 250;
	const LOCK_SECONDS = 300;

	private $loaded = array();

	public function id() {
		return 'option';
	}

	public static function schema() {
		return self::SCHEMA . '.' . Text::NORMALIZER_VERSION . '.' . Text::mode();
	}

	public static function max_bytes() {
		return max( 65536, (int) apply_filters( 'search_desk_index_max_bytes', self::MAX_BYTES ) );
	}

	public function state() {
		$state = get_option( self::STATE, array() );
		$state = is_array( $state ) ? $state : array();
		return array_merge(
			array(
				'schema'   => '',
				'sig'      => '',
				'langs'    => array(),
				'build'    => null,
				'queue'    => array(),
				'next_gen' => 1,
			),
			$state
		);
	}

	private function save_state( array $state ) {
		update_option( self::STATE, $state, false );
	}

	public function is_ready( $lang ) {
		$state = $this->state();
		if ( self::schema() !== $state['schema'] ) {
			return false;
		}
		$info = isset( $state['langs'][ $lang ] ) ? $state['langs'][ $lang ] : null;
		return is_array( $info ) && ! empty( $info['gen'] ) && in_array( $info['status'], array( 'ready', 'stale' ), true );
	}

	public function status( $lang ) {
		$state               = $this->state();
		$info                = isset( $state['langs'][ $lang ] ) && is_array( $state['langs'][ $lang ] ) ? $state['langs'][ $lang ] : array();
		$out                 = array_merge(
			array(
				'status'   => 'missing',
				'gen'      => 0,
				'products' => 0,
				'bytes'    => 0,
				'chunks'   => 0,
				'built_at' => 0,
				'scan_ms'  => 0,
				'peak_mb'  => 0,
				'mem'      => 0,
				'reason'   => '',
			),
			$info
		);
		$out['memory_limit'] = self::front_memory_limit();
		$build               = $state['build'];
		if ( is_array( $build ) && $build['lang'] === $lang ) {
			$out['status']   = 'building';
			$out['building'] = array(
				'done'  => (int) $build['products'],
				'total' => (int) $build['total'],
			);
		} elseif ( in_array( $lang, (array) $state['queue'], true ) && 'too_large' !== $out['status'] ) {
			$out['status'] = empty( $out['gen'] ) ? 'missing' : 'stale';
			$out['queued'] = true;
		}
		if ( self::schema() !== $state['schema'] && ! empty( $out['gen'] ) ) {
			$out['status'] = 'outdated';
		}
		$out['max_bytes'] = self::max_bytes();
		return $out;
	}

	public function search( Query $query, $limit ) {
		$result = Option_Engine::search( $this->load( $query->lang ), $query, Fields::weights( $query ) );
		if ( $limit > 0 && count( $result->ids ) > $limit ) {
			$result->ids = array_slice( $result->ids, 0, $limit );
		}
		return $result;
	}

	public function load( $lang ) {
		$state = $this->state();
		$info  = isset( $state['langs'][ $lang ] ) ? $state['langs'][ $lang ] : array();
		$gen   = isset( $info['gen'] ) ? (int) $info['gen'] : 0;
		$key   = $lang . ':' . $gen;
		if ( ! isset( $this->loaded[ $key ] ) ) {
			$this->loaded = array( $key => $gen ? $this->read_generation( $lang, $gen, (int) $info['chunks'] ) : self::empty_data() );
		}
		return $this->loaded[ $key ];
	}

	public function reset() {
		$this->loaded = array();
	}

	public function rebuild( $lang = '' ) {
		wp_cache_delete( self::REQUEST, 'options' );
		$req   = get_option( self::REQUEST, array() );
		$langs = isset( $req['langs'] ) && is_array( $req['langs'] ) ? $req['langs'] : array();
		update_option(
			self::REQUEST,
			array(
				'seq'   => ( isset( $req['seq'] ) ? (int) $req['seq'] : 0 ) + 1,
				'langs' => array_values( array_unique( array_merge( $langs, array( '' === $lang ? '' : Languages::valid( $lang ) ) ) ) ),
			),
			false
		);
		if ( $this->lock() ) {
			try {
				$this->take_requests();
			} finally {
				$this->unlock();
			}
		}
		Index_Manager::schedule_build();
	}

	private function take_requests() {
		wp_cache_delete( self::REQUEST, 'options' );
		$req = get_option( self::REQUEST, array() );
		if ( ! is_array( $req ) || empty( $req['langs'] ) ) {
			return;
		}
		$state = $this->state();
		foreach ( (array) $req['langs'] as $lang ) {
			$state = $this->queue_rebuild( $state, (string) $lang );
		}
		$this->save_state( $state );
		wp_cache_delete( self::REQUEST, 'options' );
		$now = get_option( self::REQUEST, array() );
		if ( ! is_array( $now ) || ! isset( $now['seq'] ) || (int) $now['seq'] === (int) $req['seq'] ) {
			delete_option( self::REQUEST );
		}
	}

	private function queue_rebuild( array $state, $lang ) {
		$langs = '' === $lang ? Languages::all() : array( Languages::valid( $lang ) );
		if ( '' === $lang ) {
			$state['queue'] = array_values( array_intersect( (array) $state['queue'], $langs ) );
			foreach ( array_diff( array_keys( $state['langs'] ), $langs ) as $gone ) {
				$this->delete_generation( (string) $gone, (int) $state['langs'][ $gone ]['gen'] );
				unset( $state['langs'][ $gone ] );
			}
		}
		$state['queue'] = array_values( array_unique( array_merge( (array) $state['queue'], $langs ) ) );
		if ( is_array( $state['build'] ) && in_array( $state['build']['lang'], $langs, true ) ) {
			$state['build']['restart'] = 1;
		}
		return $state;
	}

	public function has_work() {
		$state = $this->state();
		return is_array( $state['build'] ) || ! empty( $state['queue'] ) || false !== get_option( self::REQUEST, false );
	}

	public function run_batch( $seconds = 20.0 ) {
		if ( ! $this->lock() ) {
			return true;
		}
		$started = microtime( true );
		try {
			do {
				$more = $this->step();
			} while ( $more && microtime( true ) - $started < $seconds * 0.5 );
		} finally {
			$this->unlock();
		}
		return $this->has_work();
	}

	private function step() {
		$this->take_requests();
		$state = $this->state();
		if ( ! is_array( $state['build'] ) || ! empty( $state['build']['restart'] ) ) {
			if ( is_array( $state['build'] ) ) {
				$this->delete_generation( $state['build']['lang'], (int) $state['build']['gen'] );
			}
			$lang = array_shift( $state['queue'] );
			if ( null === $lang ) {
				$state['build'] = null;
				$this->save_state( $state );
				return false;
			}
			$state['build']    = array(
				'lang'       => (string) $lang,
				'gen'        => (int) $state['next_gen'],
				'cursor'     => 0,
				'chunks'     => 0,
				'products'   => 0,
				'bytes'      => 0,
				'total'      => $this->count_products(),
				'started_at' => time(),
				'touched_at' => time(),
				'sig'        => Settings::document_signature(),
				'schema'     => self::schema(),
			);
			$state['next_gen'] = (int) $state['next_gen'] + 1;
			$this->save_state( $state );
		}

		$build = $state['build'];
		Languages::switch_to( $build['lang'] );
		try {
			$ids  = Languages::products( $build['lang'], (int) $build['cursor'], self::CHUNK_DOCS );
			$next = max( (int) $build['cursor'], Languages::scanned_to() );
			$docs = array();
			foreach ( $ids as $id ) {
				$doc = $this->document( $id, $build['lang'] );
				if ( null !== $doc ) {
					$docs[ $id ] = $doc;
				}
			}
		} finally {
			Languages::restore();
		}
		foreach ( $this->split( $docs ) as $chunk ) {
			$size = self::size( $chunk );
			update_option( self::name( $build['lang'], $build['gen'], (string) $build['chunks'] ), $chunk, false );
			++$build['chunks'];
			$build['bytes']    += $size;
			$build['products'] += count( $chunk );
		}
		$build['cursor']     = $next;
		$build['touched_at'] = time();

		if ( $build['bytes'] > self::max_bytes() ) {
			return $this->stop_too_large( $state, $build, 'size' );
		}
		if ( empty( $ids ) && $next <= (int) $state['build']['cursor'] ) {
			return $this->finish( $state, $build );
		}
		$state['build'] = $build;
		$this->save_state( $state );
		return true;
	}

	private function document( $id, $lang ) {
		try {
			$product = wc_get_product( $id );
			$fields  = $product ? Document_Builder::build( $product, $lang ) : null;
		} catch ( \Throwable $e ) {
			if ( function_exists( 'wc_get_logger' ) ) {
				wc_get_logger()->warning( sprintf( 'Product %d skipped: %s', (int) $id, $e->getMessage() ), array( 'source' => 'search-desk' ) );
			}
			return null;
		}
		return null === $fields ? null : self::pack( $fields );
	}

	public static function pack( array $fields ) {
		$doc = array();
		foreach ( Option_Engine::KEYS as $key => $short ) {
			if ( isset( $fields[ $key ] ) && is_string( $fields[ $key ] ) && '' !== $fields[ $key ] ) {
				$doc[ $short ] = ' ' . $fields[ $key ] . ' ';
			}
		}
		if ( ! isset( $doc['t'] ) ) {
			$doc['t'] = ' ';
		}
		foreach ( array(
			'codes'          => 'x',
			'variation_skus' => 'v',
			'cat'            => 'c',
			'tag'            => 'g',
		) as $key => $short ) {
			if ( ! empty( $fields[ $key ] ) && is_array( $fields[ $key ] ) ) {
				$doc[ $short ] = 'v' === $short ? array_map( 'intval', $fields[ $key ] ) : array_values( $fields[ $key ] );
			}
		}
		foreach ( array_diff_key( $fields, Option_Engine::KEYS, array_flip( array( 'codes', 'variation_skus', 'cat', 'tag' ) ) ) as $key => $value ) {
			if ( is_string( $key ) && preg_match( '/^[a-z][a-z0-9_]{0,31}$/', $key ) && is_string( $value ) && '' !== $value ) {
				$doc['f'][ $key ] = ' ' . Document_Builder::words( $value ) . ' ';
			} elseif ( is_string( $key ) && is_array( $value ) && ! empty( $value ) && is_string( reset( $value ) ) ) {
				$doc['f'][ $key ] = ' ' . Document_Builder::words( implode( ' ', array_filter( $value, 'is_scalar' ) ) ) . ' ';
			}
		}
		return $doc;
	}

	private function split( array $docs ) {
		$chunks = array();
		$chunk  = array();
		$bytes  = 0;
		foreach ( $docs as $id => $doc ) {
			$size = self::size( $doc ) + 16;
			if ( ! empty( $chunk ) && ( count( $chunk ) >= self::CHUNK_DOCS || $bytes + $size > self::CHUNK_BYTES ) ) {
				$chunks[] = $chunk;
				$chunk    = array();
				$bytes    = 0;
			}
			$chunk[ $id ] = $doc;
			$bytes       += $size;
		}
		if ( ! empty( $chunk ) ) {
			$chunks[] = $chunk;
		}
		return $chunks;
	}

	private function finish( array $state, array $build ) {
		$lang = $build['lang'];
		$gen  = (int) $build['gen'];
		$mem  = memory_get_usage();
		$data = $this->read_generation( $lang, $gen, (int) $build['chunks'], false );
		$mem  = max( 0, memory_get_usage() - $mem );

		Languages::switch_to( $lang );
		try {
			$data['terms'] = $this->collect_terms( $data['docs'] );
		} finally {
			Languages::restore();
		}
		$data['vocab'] = self::vocabulary( $data['docs'], $data['terms'] );
		$map           = array();
		foreach ( $data['chunk_of'] as $id => $n ) {
			$map[ $id ] = $n;
		}
		update_option( self::name( $lang, $gen, 'map' ), $map, false );
		update_option( self::name( $lang, $gen, 'terms' ), $data['terms'], false );
		update_option( self::name( $lang, $gen, 'vocab' ), $data['vocab'], false );
		$bytes          = (int) $build['bytes'] + self::size( $map ) + self::size( $data['terms'] ) + self::size( $data['vocab'] );
		$build['bytes'] = $bytes;
		if ( $bytes > self::max_bytes() ) {
			return $this->stop_too_large( $state, $build, 'size' );
		}

		$bench = self::benchmark( $data, $lang );
		if ( $bench['p95'] > self::max_scan_ms() ) {
			$build['scan_ms'] = $bench['p95'];
			return $this->stop_too_large( $state, $build, 'time' );
		}

		$old                     = isset( $state['langs'][ $lang ]['gen'] ) ? (int) $state['langs'][ $lang ]['gen'] : 0;
		$state['langs'][ $lang ] = array(
			'gen'      => $gen,
			'chunks'   => (int) $build['chunks'],
			'products' => count( $data['docs'] ),
			'bytes'    => $bytes,
			'built_at' => time(),
			'scan_ms'  => $bench['p95'],
			'peak_mb'  => $bench['peak_mb'],
			'mem'      => $mem,
			'status'   => 'ready',
			'reason'   => '',
		);
		$state['build']          = null;
		$state['schema']         = isset( $build['schema'] ) ? (string) $build['schema'] : self::schema();
		$state['sig']            = isset( $build['sig'] ) ? (string) $build['sig'] : Settings::document_signature();
		$this->save_state( $state );
		if ( $old && $old !== $gen ) {
			$this->delete_generation( $lang, $old );
		}
		$this->purge_orphans();
		$this->reset();
		self::touch();
		do_action( 'search_desk_index_built', $lang, $state['langs'][ $lang ] );
		return ! empty( $state['queue'] );
	}

	private function stop_too_large( array $state, array $build, $reason ) {
		$lang = $build['lang'];
		$this->delete_generation( $lang, (int) $build['gen'] );
		if ( ! empty( $state['langs'][ $lang ]['gen'] ) ) {
			$this->delete_generation( $lang, (int) $state['langs'][ $lang ]['gen'] );
		}
		$state['langs'][ $lang ] = array(
			'gen'      => 0,
			'chunks'   => 0,
			'products' => (int) $build['total'],
			'bytes'    => (int) $build['bytes'],
			'built_at' => time(),
			'scan_ms'  => isset( $build['scan_ms'] ) ? (float) $build['scan_ms'] : 0,
			'peak_mb'  => 0,
			'status'   => 'too_large',
			'reason'   => $reason,
		);
		$state['build']          = null;
		$state['schema']         = isset( $build['schema'] ) ? (string) $build['schema'] : self::schema();
		$state['sig']            = isset( $build['sig'] ) ? (string) $build['sig'] : Settings::document_signature();
		$this->save_state( $state );
		$this->reset();
		self::touch();
		do_action( 'search_desk_index_too_large', $lang, $state['langs'][ $lang ] );
		return ! empty( $state['queue'] );
	}

	public function handle_changes( array $ids, $reason ) {
		$state = $this->state();
		if ( self::schema() !== $state['schema'] ) {
			return;
		}
		$ids = array_values( array_unique( array_filter( array_map( 'intval', $ids ) ) ) );
		if ( empty( $ids ) && 'terms' !== $reason ) {
			return;
		}
		$changed = false;
		foreach ( $state['langs'] as $lang => $info ) {
			if ( empty( $info['gen'] ) ) {
				continue;
			}
			$lang = (string) $lang;
			Languages::switch_to( $lang );
			try {
				$delta = 'terms' === $reason ? $this->refresh_terms( $lang, (int) $info['gen'] ) : $this->apply( $lang, $info, $ids, 'delete' === $reason );
			} finally {
				Languages::restore();
			}
			if ( null !== $delta ) {
				$state['langs'][ $lang ]['bytes']    = max( 0, (int) $info['bytes'] + $delta['bytes'] );
				$state['langs'][ $lang ]['products'] = max( 0, (int) $info['products'] + $delta['products'] );
				$state['langs'][ $lang ]['chunks']   = max( (int) $info['chunks'], $delta['chunks'] );
				$changed                             = true;
				if ( $state['langs'][ $lang ]['bytes'] > self::max_bytes() * 1.1 ) {
					$state['queue'][] = $lang;
				}
			}
		}
		if ( $changed ) {
			$state['queue'] = array_values( array_unique( (array) $state['queue'] ) );
			$this->save_state( $state );
			$this->reset();
			self::touch();
			if ( ! empty( $state['queue'] ) ) {
				Index_Manager::schedule_build();
			}
		}
	}

	private function apply( $lang, array $info, array $ids, $delete ) {
		$gen    = (int) $info['gen'];
		$chunks = (int) $info['chunks'];
		$map    = get_option( self::name( $lang, $gen, 'map' ), array() );
		$map    = is_array( $map ) ? $map : array();
		$docs   = array();
		if ( ! $delete ) {
			foreach ( $ids as $id ) {
				if ( in_array( $lang, Languages::of_product( $id ), true ) ) {
					$doc = $this->document( $id, $lang );
					if ( null !== $doc ) {
						$docs[ $id ] = $doc;
					}
				}
			}
		}
		$touched = array();
		foreach ( $ids as $id ) {
			if ( isset( $map[ $id ] ) ) {
				$touched[ (int) $map[ $id ] ] = true;
			}
		}
		$last = max( 0, $chunks - 1 );
		if ( ! empty( $docs ) ) {
			$touched[ $last ] = true;
		}
		$data  = array();
		$delta = array(
			'bytes'    => 0,
			'products' => 0,
			'chunks'   => $chunks,
		);
		foreach ( array_keys( $touched ) as $n ) {
			$chunk              = get_option( self::name( $lang, $gen, (string) $n ), array() );
			$data[ $n ]         = is_array( $chunk ) ? $chunk : array();
			$delta['bytes']    -= self::size( $data[ $n ] );
			$delta['products'] -= count( $data[ $n ] );
		}
		foreach ( $ids as $id ) {
			if ( isset( $map[ $id ] ) ) {
				unset( $data[ (int) $map[ $id ] ][ $id ], $map[ $id ] );
			}
		}
		$fresh = max( $chunks, 1 );
		$bytes = isset( $data[ $last ] ) ? self::size( $data[ $last ] ) : 0;
		foreach ( $docs as $id => $doc ) {
			$size = self::size( $doc ) + 16;
			if ( ! empty( $data[ $last ] ) && ( count( $data[ $last ] ) >= self::CHUNK_DOCS || $bytes + $size > self::CHUNK_BYTES ) ) {
				$last          = $fresh++;
				$data[ $last ] = array();
				$bytes         = 0;
			}
			$data[ $last ][ $id ] = $doc;
			$map[ $id ]           = $last;
			$bytes               += $size;
		}
		if ( ! empty( $data ) ) {
			$delta['chunks'] = max( $chunks, max( array_keys( $data ) ) + 1 );
		}
		foreach ( $data as $n => $chunk ) {
			update_option( self::name( $lang, $gen, (string) $n ), $chunk, false );
			$delta['bytes']    += self::size( $chunk );
			$delta['products'] += count( $chunk );
		}
		update_option( self::name( $lang, $gen, 'map' ), $map, false );
		if ( ! empty( $docs ) ) {
			$this->extend( $lang, $gen, $docs );
		}
		return $delta;
	}

	private function extend( $lang, $gen, array $docs ) {
		$terms = get_option( self::name( $lang, $gen, 'terms' ), array() );
		$terms = is_array( $terms ) ? $terms : array();
		$new   = array();
		foreach ( $docs as $doc ) {
			foreach ( array(
				'c' => 'product_cat',
				'g' => 'product_tag',
			) as $key => $taxonomy ) {
				foreach ( isset( $doc[ $key ] ) ? (array) $doc[ $key ] : array() as $term_id ) {
					if ( ! isset( $terms[ $term_id ] ) ) {
						$new[ (int) $term_id ] = $key;
					}
				}
			}
		}
		if ( ! empty( $new ) ) {
			$terms += $this->term_rows( $new );
			update_option( self::name( $lang, $gen, 'terms' ), $terms, false );
		}
		$vocab = (string) get_option( self::name( $lang, $gen, 'vocab' ), ' ' );
		$add   = array();
		foreach ( explode( ' ', trim( self::vocabulary( $docs, $this->term_rows( $new ) ) ) ) as $word ) {
			if ( '' !== $word && false === strpos( $vocab, ' ' . $word . ' ' ) ) {
				$add[] = $word;
			}
		}
		if ( ! empty( $add ) ) {
			$was   = strlen( $vocab );
			$vocab = rtrim( $vocab ) . ' ' . implode( ' ', $add ) . ' ';
			update_option( self::name( $lang, $gen, 'vocab' ), $vocab, false );
			if ( $was <= self::CHUNK_BYTES && strlen( $vocab ) > self::CHUNK_BYTES ) {
				$this->rebuild( $lang );
			}
		}
	}

	private function refresh_terms( $lang, $gen ) {
		$terms = get_option( self::name( $lang, $gen, 'terms' ), array() );
		$keys  = array();
		foreach ( is_array( $terms ) ? $terms : array() as $id => $row ) {
			$keys[ (int) $id ] = isset( $row['t'] ) ? $row['t'] : 'c';
		}
		$fresh = $this->term_rows( $keys );
		foreach ( $fresh as $id => $row ) {
			$fresh[ $id ]['k'] = isset( $terms[ $id ]['k'] ) ? (int) $terms[ $id ]['k'] : 0;
		}
		update_option( self::name( $lang, $gen, 'terms' ), $fresh, false );
		$vocab = (string) get_option( self::name( $lang, $gen, 'vocab' ), ' ' );
		$add   = array();
		foreach ( $fresh as $row ) {
			foreach ( explode( ' ', trim( $row['n'] ) ) as $word ) {
				if ( '' !== $word && false === strpos( $vocab, ' ' . $word . ' ' ) ) {
					$add[] = $word;
				}
			}
		}
		if ( ! empty( $add ) ) {
			update_option( self::name( $lang, $gen, 'vocab' ), rtrim( $vocab ) . ' ' . implode( ' ', array_unique( $add ) ) . ' ', false );
		}
		return array(
			'bytes'    => 0,
			'products' => 0,
			'chunks'   => 0,
		);
	}

	private function collect_terms( array $docs ) {
		$keys   = array();
		$counts = array();
		foreach ( $docs as $doc ) {
			foreach ( array( 'c', 'g' ) as $key ) {
				foreach ( isset( $doc[ $key ] ) ? (array) $doc[ $key ] : array() as $term_id ) {
					$keys[ (int) $term_id ]   = $key;
					$counts[ (int) $term_id ] = ( isset( $counts[ $term_id ] ) ? $counts[ $term_id ] : 0 ) + 1;
				}
			}
		}
		$rows = $this->term_rows( $keys );
		foreach ( $rows as $id => $row ) {
			$rows[ $id ]['k'] = isset( $counts[ $id ] ) ? $counts[ $id ] : 0;
		}
		return $rows;
	}

	private function term_rows( array $keys ) {
		if ( empty( $keys ) ) {
			return array();
		}
		_prime_term_caches( array_keys( $keys ), false );
		$rows = array();
		foreach ( $keys as $id => $key ) {
			$term = get_term( (int) $id );
			if ( $term instanceof \WP_Term ) {
				$name        = Document_Builder::words( $term->name . ' ' . str_replace( '-', ' ', $term->slug ) );
				$rows[ $id ] = array(
					'n' => ' ' . $name . ' ',
					't' => $key,
					'k' => 0,
				);
			}
		}
		return $rows;
	}

	public static function vocabulary( array $docs, array $terms ) {
		$words = array();
		foreach ( $docs as $doc ) {
			foreach ( Option_Engine::KEYS as $short ) {
				if ( isset( $doc[ $short ] ) ) {
					foreach ( explode( ' ', trim( $doc[ $short ] ) ) as $word ) {
						$words[ $word ] = true;
					}
				}
			}
			foreach ( isset( $doc['f'] ) ? (array) $doc['f'] : array() as $text ) {
				foreach ( explode( ' ', trim( (string) $text ) ) as $word ) {
					$words[ $word ] = true;
				}
			}
		}
		foreach ( $terms as $row ) {
			foreach ( explode( ' ', trim( (string) $row['n'] ) ) as $word ) {
				$words[ $word ] = true;
			}
		}
		unset( $words[''] );
		$words = array_keys( $words );
		sort( $words, SORT_STRING );
		return ' ' . implode( ' ', $words ) . ' ';
	}

	private static function benchmark( array $data, $lang ) {
		$freq = array();
		foreach ( $data['docs'] as $doc ) {
			foreach ( array_unique( explode( ' ', trim( isset( $doc['t'] ) ? $doc['t'] : '' ) ) ) as $word ) {
				if ( Text::length( $word ) >= 4 && ! preg_match( '/\p{N}/u', $word ) ) {
					$freq[ $word ] = ( isset( $freq[ $word ] ) ? $freq[ $word ] : 0 ) + 1;
				}
			}
		}
		arsort( $freq );
		$top     = array_slice( array_keys( $freq ), 0, 4 );
		$queries = array();
		if ( isset( $top[0] ) ) {
			$queries[] = $top[0];
			$queries[] = substr( $top[0], 0, 3 );
			$queries[] = $top[0] . ' ' . ( isset( $top[1] ) ? $top[1] : 'x' );
			$queries[] = strrev( $top[0] );
			$queries[] = ( isset( $top[2] ) ? $top[2] : $top[0] ) . ' ' . ( isset( $top[3] ) ? $top[3] : 'y' ) . ' zzqx';
		}
		$times = array( 0.0 );
		$base  = memory_get_usage();
		foreach ( $queries as $text ) {
			$q = Query::from_input( $text, 'results', $lang );
			$t = microtime( true );
			Option_Engine::search( $data, $q, Fields::weights( $q ), 10000 );
			$times[] = ( microtime( true ) - $t ) * 1000;
		}
		return array(
			'p95'     => round( max( $times ), 1 ),
			'peak_mb' => round( max( 0, memory_get_peak_usage() - $base ) / 1048576, 1 ),
		);
	}

	public static function front_memory_limit() {
		$ini = wp_convert_hr_to_bytes( (string) ini_get( 'memory_limit' ) );
		if ( $ini < 0 ) {
			return 0;
		}
		$wp = defined( 'WP_MEMORY_LIMIT' ) ? wp_convert_hr_to_bytes( WP_MEMORY_LIMIT ) : 0;
		return max( $ini, $wp );
	}

	private static function size( $value ) {
		return strlen( serialize( $value ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize
	}

	public static function max_scan_ms() {
		return (float) apply_filters( 'search_desk_index_max_scan_ms', self::MAX_SCAN_MS );
	}

	private function read_generation( $lang, $gen, $chunks, $with_extra = true ) {
		$names = array();
		for ( $n = 0; $n < $chunks; $n++ ) {
			$names[] = self::name( $lang, $gen, (string) $n );
		}
		if ( $with_extra ) {
			$names[] = self::name( $lang, $gen, 'terms' );
			$names[] = self::name( $lang, $gen, 'vocab' );
		}
		if ( function_exists( 'wp_prime_option_caches' ) ) {
			wp_prime_option_caches( $names );
		}
		$data = self::empty_data();
		for ( $n = 0; $n < $chunks; $n++ ) {
			$chunk = get_option( self::name( $lang, $gen, (string) $n ), array() );
			foreach ( is_array( $chunk ) ? $chunk : array() as $id => $doc ) {
				$data['docs'][ (int) $id ]     = $doc;
				$data['chunk_of'][ (int) $id ] = $n;
			}
		}
		if ( $with_extra ) {
			$terms         = get_option( self::name( $lang, $gen, 'terms' ), array() );
			$data['terms'] = is_array( $terms ) ? $terms : array();
			$data['vocab'] = (string) get_option( self::name( $lang, $gen, 'vocab' ), ' ' );
		}
		return $data;
	}

	private static function empty_data() {
		return array(
			'docs'     => array(),
			'chunk_of' => array(),
			'terms'    => array(),
			'vocab'    => ' ',
		);
	}

	public function delete_generation( $lang, $gen ) {
		if ( $gen <= 0 ) {
			return;
		}
		foreach ( self::stored_names() as $name ) {
			$parsed = self::parse_name( $name );
			if ( $parsed && $parsed['lang'] === $lang && $parsed['gen'] === (int) $gen ) {
				delete_option( $name );
			}
		}
	}

	public function purge_orphans() {
		$state = $this->state();
		$keep  = array();
		foreach ( $state['langs'] as $lang => $info ) {
			$keep[ $lang . ':' . (int) $info['gen'] ] = true;
		}
		if ( is_array( $state['build'] ) ) {
			$keep[ $state['build']['lang'] . ':' . (int) $state['build']['gen'] ] = true;
		}
		$deleted = 0;
		foreach ( self::stored_names() as $name ) {
			$parsed = self::parse_name( $name );
			if ( $parsed && ! isset( $keep[ $parsed['lang'] . ':' . $parsed['gen'] ] ) ) {
				delete_option( $name );
				++$deleted;
			}
		}
		return $deleted;
	}

	public static function stored_names() {
		global $wpdb;
		$names = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->prepare(
				'SELECT option_name FROM %i WHERE option_name LIKE %s',
				$wpdb->options,
				$wpdb->esc_like( self::PREFIX ) . '%'
			)
		);
		$out   = array();
		foreach ( (array) $names as $name ) {
			if ( null !== self::parse_name( (string) $name ) ) {
				$out[] = (string) $name;
			}
		}
		return $out;
	}

	public static function parse_name( $name ) {
		if ( ! preg_match( '/^search_desk_index_([a-z0-9_]{1,20})_(\d+)_(\d+|map|terms|vocab)$/', (string) $name, $m ) ) {
			return null;
		}
		return array(
			'lang' => $m[1],
			'gen'  => (int) $m[2],
			'part' => $m[3],
		);
	}

	public static function name( $lang, $gen, $part ) {
		return self::PREFIX . $lang . '_' . (int) $gen . '_' . $part;
	}

	public function check_signature() {
		$state = $this->state();
		if ( empty( $state['langs'] ) && ! is_array( $state['build'] ) && empty( $state['queue'] ) ) {
			$this->rebuild( '' );
			return true;
		}
		$missing = array_diff( Languages::all(), array_keys( $state['langs'] ), (array) $state['queue'], is_array( $state['build'] ) ? array( $state['build']['lang'] ) : array() );
		if ( ! empty( $missing ) ) {
			foreach ( $missing as $lang ) {
				$this->rebuild( $lang );
			}
			return true;
		}
		if ( ( self::schema() !== $state['schema'] || Settings::document_signature() !== $state['sig'] ) && ! is_array( $state['build'] ) && empty( $state['queue'] ) ) {
			$this->rebuild( '' );
			return true;
		}
		return false;
	}

	private function count_products() {
		$counts = wp_count_posts( 'product' );
		return is_object( $counts ) && isset( $counts->publish ) ? (int) $counts->publish : 0;
	}

	public function lock() {
		if ( add_option( self::LOCK, time(), '', false ) ) {
			return true;
		}
		$at = (int) get_option( self::LOCK, 0 );
		if ( $at > 0 && time() - $at < self::LOCK_SECONDS ) {
			return false;
		}
		delete_option( self::LOCK );
		return add_option( self::LOCK, time(), '', false );
	}

	public function unlock() {
		delete_option( self::LOCK );
	}

	public static function touch() {
		update_option( self::LAST_CHANGED, (string) microtime( true ), true );
	}

	public static function last_changed() {
		return (string) get_option( self::LAST_CHANGED, '0' );
	}
}

<?php
/**
 * Live lists: comparisons filled from an Amazon search (Creators API searchItems).
 *
 * Results are cached per search, not per layout, so the studio, saved comparisons and old
 * [amazon bestseller=""] shortcodes share them. Only the hourly sync or "Load now" fetches,
 * never a page view. Per Amazon's terms results show for at most 22 h, are deleted after 24 h,
 * never become library products, and images are hotlinked only.
 *
 * @package Showroom
 */

defined( 'ABSPATH' ) || exit;

class Devenzi_Showroom_Live {

	/** Lists in use: hash => { q, layouts[], posts[], seen }. */
	const INDEX = 'devenzi_showroom_live_lists';
	/** One option per search: devenzi_showroom_list_{hash} => { q, at, market, items[], tried, error, purged }. */
	const PREFIX = 'devenzi_showroom_list_';

	/** Results older than this are deleted, not just hidden (Amazon's 24 h limit). */
	const KEEP = 86400;
	/** A shortcode use counts while its page was rendered within this time. */
	const UNUSED = 1209600; // 14 days.
	/** A search only tried in the studio (no page, no saved comparison) is kept this long. */
	const TRIED = 86400;
	/** Pages remembered per search, for clearing page caches. */
	const MAX_POSTS = 50;

	/**
	 * Search indexes offered in the studio: value => English label, translated in indexes().
	 */
	const INDEXES = array(
		'All'                     => 'All categories',
		'Electronics'             => 'Electronics',
		'Computers'               => 'Computers',
		'HomeAndKitchen'          => 'Home & kitchen',
		'ToysAndGames'            => 'Toys & games',
		'VideoGames'              => 'Video games',
		'Books'                   => 'Books',
		'Beauty'                  => 'Beauty',
		'HealthPersonalCare'      => 'Health & personal care',
		'SportsAndOutdoors'       => 'Sports & outdoors',
		'GardenAndOutdoor'        => 'Garden',
		'ToolsAndHomeImprovement' => 'DIY & tools',
		'Automotive'              => 'Car & motorbike',
		'PetSupplies'             => 'Pet supplies',
		'Baby'                    => 'Baby',
		'Fashion'                 => 'Fashion',
		'Music'                   => 'Music',
		'MoviesAndTV'             => 'Movies & TV',
		'OfficeProducts'          => 'Office products',
		'GroceryAndGourmetFood'   => 'Groceries',
	);

	/** Sort orders for searchItems; none of them is a sales rank. */
	const SORTS = array( 'Featured', 'NewestArrivals', 'AvgCustomerReviews', 'Price:LowToHigh', 'Price:HighToLow', 'Relevance' );

	const COUNTS = array( 5, 10, 15, 20 );

	/** @var array|null Lists in use, once per request (see used()). */
	private static $used = null;

	/** @var bool Unused lists were already removed in this request. */
	private static $cleaned = false;

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_rest' ) );
	}

	/** The indexes for the studio: [ { value, label } ], in the order of INDEXES. */
	public static function indexes() {
		// Spelled out so the translation tools find every label.
		$labels = array(
			'All'                     => __( 'All categories', 'devenzi-product-boxes' ),
			'Electronics'             => __( 'Electronics', 'devenzi-product-boxes' ),
			'Computers'               => __( 'Computers', 'devenzi-product-boxes' ),
			'HomeAndKitchen'          => __( 'Home & kitchen', 'devenzi-product-boxes' ),
			'ToysAndGames'            => __( 'Toys & games', 'devenzi-product-boxes' ),
			'VideoGames'              => __( 'Video games', 'devenzi-product-boxes' ),
			'Books'                   => __( 'Books', 'devenzi-product-boxes' ),
			'Beauty'                  => __( 'Beauty', 'devenzi-product-boxes' ),
			'HealthPersonalCare'      => __( 'Health & personal care', 'devenzi-product-boxes' ),
			'SportsAndOutdoors'       => __( 'Sports & outdoors', 'devenzi-product-boxes' ),
			'GardenAndOutdoor'        => __( 'Garden', 'devenzi-product-boxes' ),
			'ToolsAndHomeImprovement' => __( 'DIY & tools', 'devenzi-product-boxes' ),
			'Automotive'              => __( 'Car & motorbike', 'devenzi-product-boxes' ),
			'PetSupplies'             => __( 'Pet supplies', 'devenzi-product-boxes' ),
			'Baby'                    => __( 'Baby', 'devenzi-product-boxes' ),
			'Fashion'                 => __( 'Fashion', 'devenzi-product-boxes' ),
			'Music'                   => __( 'Music', 'devenzi-product-boxes' ),
			'MoviesAndTV'             => __( 'Movies & TV', 'devenzi-product-boxes' ),
			'OfficeProducts'          => __( 'Office products', 'devenzi-product-boxes' ),
			'GroceryAndGourmetFood'   => __( 'Groceries', 'devenzi-product-boxes' ),
		);
		$out = array();
		foreach ( self::INDEXES as $value => $label ) {
			$out[] = array(
				'value' => $value,
				'label' => isset( $labels[ $value ] ) ? $labels[ $value ] : $label,
			);
		}
		return $out;
	}

	/** A search as the layout stores it: { keywords, index, node, sort, count }, every value checked. */
	public static function query( $in ) {
		$in    = is_array( $in ) ? $in : array();
		$v     = static function ( $k ) use ( $in ) {
			return isset( $in[ $k ] ) && is_scalar( $in[ $k ] ) ? (string) $in[ $k ] : '';
		};
		$words = sanitize_text_field( $v( 'keywords' ) );
		return array(
			'keywords' => function_exists( 'mb_substr' ) ? mb_substr( $words, 0, 100 ) : substr( $words, 0, 100 ),
			'index'    => isset( self::INDEXES[ $v( 'index' ) ] ) ? $v( 'index' ) : 'All',
			'node'     => substr( preg_replace( '/\D/', '', $v( 'node' ) ), 0, 20 ),
			'sort'     => in_array( $v( 'sort' ), self::SORTS, true ) ? $v( 'sort' ) : 'Featured',
			'count'    => in_array( (int) $v( 'count' ), self::COUNTS, true ) ? (int) $v( 'count' ) : 10,
		);
	}

	/** Something to search for: words or a category ID. */
	private static function searchable( $q ) {
		return '' !== trim( $q['keywords'] . $q['node'] );
	}

	/** Cache key: marketplace plus the normalized search. */
	public static function hash( $q ) {
		$q = self::query( $q );
		return md5( Devenzi_Showroom_Settings::get( 'amazonMarket' ) . '|' . wp_json_encode( array( Devenzi_Showroom_Store::fold( $q['keywords'] ), $q['index'], $q['node'], $q['sort'], $q['count'] ) ) );
	}

	/** A short name of a search, for messages: its words, else the category ID. */
	private static function label( $q ) {
		return '' !== $q['keywords'] ? $q['keywords'] : '#' . $q['node'];
	}

	/* Cache */

	private static function data( $hash ) {
		$d = get_option( self::PREFIX . $hash, array() );
		return wp_parse_args(
			is_array( $d ) ? $d : array(),
			array(
				'q'      => array(),
				'at'     => 0,  // Last successful fetch.
				'market' => '',
				'items'  => array(),
				'tried'  => 0,  // Last attempt, successful or not.
				'error'  => '', // Amazon's last error, '' after a success.
				'purged' => 0,  // Last page cache purge.
				'none'   => 0,  // Amazon found nothing once; the shown results wait for the next try.
			)
		);
	}

	private static function save( $hash, $d ) {
		update_option( self::PREFIX . $hash, $d, false );
	}

	/** Whether results may be shown: same marketplace, at most MAXAGE old. */
	private static function shown( $d ) {
		return $d['at'] && time() - (int) $d['at'] <= Devenzi_Showroom_Sync::MAXAGE && Devenzi_Showroom_Settings::get( 'amazonMarket' ) === $d['market'];
	}

	/** Deletes results older than 24 h, keeping the timestamps for the status. */
	private static function expire( $hash ) {
		$d = self::data( $hash );
		if ( $d['items'] && time() - (int) $d['at'] > self::KEEP ) {
			$d['items'] = array();
			self::save( $hash, $d );
		}
		return $d;
	}

	/**
	 * Live list results as products for Devenzi_Showroom_Render, or [] if nothing is fresh.
	 * Negative ids never clash with library products; $layout['_limit'] trims old shortcodes.
	 */
	public static function products( $layout ) {
		if ( ! Devenzi_Showroom_Store::is_live_list( $layout ) ) {
			return array();
		}
		$d = self::data( self::hash( $layout['options']['amazon'] ) );
		if ( ! self::shown( $d ) ) {
			return array();
		}
		$items = array_values( (array) $d['items'] );
		if ( ! empty( $layout['_limit'] ) ) {
			$items = array_slice( $items, 0, (int) $layout['_limit'] );
		}
		$at  = (int) $d['at'];
		$out = array();
		foreach ( $items as $i => $it ) {
			$it  = self::item( $it );
			$url = '' !== $it['url'] ? $it['url'] : Devenzi_Showroom_Settings::product_url(
				array(
					'asin' => $it['asin'],
					'url'  => '',
				)
			);
			$out[] = array_merge(
				Devenzi_Showroom_Store::product_defaults(),
				array(
					'id'            => -( $i + 1 ),
					'title'         => $it['title'],
					'features'      => array_slice( $it['features'], 0, 5 ),
					// Hotlinked only, never stored.
					'images'        => '' !== $it['image'] ? array( $it['image'] ) : array(),
					'image'         => $it['image'],
					'price'         => $it['price'],
					'old_price'     => '' !== $it['old_price'] && (float) $it['old_price'] > (float) $it['price'] ? $it['old_price'] : '',
					'currency'      => '' !== $it['currency'] ? $it['currency'] : 'EUR',
					'url'           => $url,
					'asin'          => $it['asin'],
					'price_checked' => $at,
					'source'        => 'amazon',
					'created'       => 0,
					'_live'         => $at,
					'_unavailable'  => false === $it['available'],
					'_amazon_url'   => $url,
					'_amazon_img'   => '' !== $it['image'],
					// Read-only; title, price and image link to Amazon.
					'_list'         => true,
				)
			);
		}
		return $out;
	}

	private static function item( $it ) {
		$it = wp_parse_args(
			is_array( $it ) ? $it : array(),
			array(
				'asin'      => '',
				'title'     => '',
				'features'  => array(),
				'image'     => '',
				'url'       => '',
				'price'     => '',
				'old_price' => '',
				'currency'  => '',
				'available' => null,
			)
		);
		$it['features'] = array_values( array_filter( array_map( 'strval', (array) $it['features'] ), 'strlen' ) );
		return $it;
	}

	/**
	 * Status of a search for the studio, tiles and settings. state: '' (never loaded), ok, error
	 * or stale; next: expected refresh time, 0 without the API.
	 */
	public static function status( $q ) {
		$q     = self::query( $q );
		$d     = self::data( self::hash( $q ) );
		$shown = self::shown( $d );
		$state = '';
		if ( '' !== (string) $d['error'] ) {
			$state = 'error';
		} elseif ( $shown ) {
			$state = 'ok';
		} elseif ( $d['at'] ) {
			$state = 'stale';
		}
		$next = 0;
		if ( Devenzi_Showroom_Sync::ready() && self::searchable( $q ) ) {
			$due  = max( (int) $d['at'], (int) $d['tried'] ) + Devenzi_Showroom_Sync::FRESH;
			$cron = (int) wp_next_scheduled( Devenzi_Showroom_Sync::CRON );
			$next = $due;
			if ( $cron ) {
				// First hourly run after it becomes due.
				$next = $cron < $due ? $cron + (int) ceil( ( $due - $cron ) / HOUR_IN_SECONDS ) * HOUR_IN_SECONDS : $cron;
			}
		}
		return array(
			'state' => $state,
			'at'    => (int) $d['at'],
			'count' => $shown ? count( (array) $d['items'] ) : 0,
			'error' => (string) $d['error'],
			'next'  => $next,
		);
	}

	/** Settings summary: lists in use, fresh ones, and errors. */
	public static function summary() {
		$fresh  = 0;
		$errors = array();
		$used   = self::used();
		foreach ( $used as $hash => $e ) {
			$d = self::data( $hash );
			if ( self::shown( $d ) ) {
				++$fresh;
			}
			if ( '' !== (string) $d['error'] ) {
				$errors[ self::label( $e['q'] ) ] = (string) $d['error'];
			}
		}
		return array(
			'total'  => count( $used ),
			'fresh'  => $fresh,
			'errors' => (object) $errors,
		);
	}

	/* Lists in use */

	private static function index() {
		$raw = get_option( self::INDEX, array() );
		$out = array();
		foreach ( is_array( $raw ) ? $raw : array() as $hash => $e ) {
			if ( ! is_array( $e ) || ! preg_match( '/^[a-f0-9]{32}$/', (string) $hash ) ) {
				continue;
			}
			$out[ $hash ] = array(
				'q'       => self::query( isset( $e['q'] ) ? $e['q'] : array() ),
				'layouts' => array_values( array_filter( array_map( 'intval', isset( $e['layouts'] ) ? (array) $e['layouts'] : array() ) ) ),
				'posts'   => array_values( array_filter( array_map( 'intval', isset( $e['posts'] ) ? (array) $e['posts'] : array() ) ) ),
				'seen'    => isset( $e['seen'] ) ? (int) $e['seen'] : 0,
			);
		}
		return $out;
	}

	/**
	 * Records where a search is used: 'layout' (comparison id) or 'shortcode' (post id, 0 if
	 * unknown, also "Load now"). Writes only on change, and "seen" at most hourly.
	 */
	public static function register( $q, $type = 'shortcode', $id = 0 ) {
		$q = self::query( $q );
		if ( ! self::searchable( $q ) ) {
			return '';
		}
		$hash  = self::hash( $q );
		$index = self::index();
		$e     = isset( $index[ $hash ] ) ? $index[ $hash ] : array(
			'q'       => $q,
			'layouts' => array(),
			'posts'   => array(),
			'seen'    => 0,
		);
		$dirty = ! isset( $index[ $hash ] );
		$id    = (int) $id;
		if ( 'layout' === $type && $id > 0 && ! in_array( $id, $e['layouts'], true ) ) {
			$e['layouts'][] = $id;
			$dirty          = true;
		}
		if ( 'shortcode' === $type && $id > 0 && ! in_array( $id, $e['posts'], true ) ) {
			if ( count( $e['posts'] ) < self::MAX_POSTS ) {
				$e['posts'][] = $id;
				$dirty        = true;
			} elseif ( empty( $e['more'] ) ) {
				// Too many pages to track; purge_due() finds them by shortcode.
				$e['more'] = true;
				$dirty     = true;
			}
		}
		if ( time() - $e['seen'] > HOUR_IN_SECONDS ) {
			$e['seen'] = time();
			$dirty     = true;
		}
		if ( $dirty ) {
			$index[ $hash ] = $e;
			update_option( self::INDEX, $index, false );
			self::$used = null;
		}
		return $hash;
	}

	/**
	 * Lists in use: saved comparisons with a search, old shortcodes rendered within 14 days,
	 * and studio searches from the last day.
	 */
	private static function used() {
		if ( null !== self::$used ) {
			return self::$used;
		}
		$index = self::index();
		$out   = array();
		foreach ( Devenzi_Showroom_Store::list_layouts( -1 ) as $l ) {
			if ( ! Devenzi_Showroom_Store::is_live_list( $l ) ) {
				continue;
			}
			$q    = self::query( $l['options']['amazon'] );
			$hash = self::hash( $q );
			if ( ! isset( $out[ $hash ] ) ) {
				$out[ $hash ] = array(
					'q'       => $q,
					'layouts' => array(),
					'posts'   => isset( $index[ $hash ] ) ? $index[ $hash ]['posts'] : array(),
					'seen'    => isset( $index[ $hash ] ) ? $index[ $hash ]['seen'] : 0,
				);
			}
			$out[ $hash ]['layouts'][] = (int) $l['id'];
		}
		foreach ( $index as $hash => $e ) {
			// Hash from a previous marketplace; pages now ask under a new one.
			if ( isset( $out[ $hash ] ) || self::hash( $e['q'] ) !== $hash ) {
				continue;
			}
			if ( time() - $e['seen'] <= ( $e['posts'] ? self::UNUSED : self::TRIED ) ) {
				$e['layouts'] = array();
				$out[ $hash ] = $e;
			}
		}
		self::$used = $out;
		return $out;
	}

	/** Drops unused lists and their cache; once per request, from the sync only. */
	private static function clean() {
		global $wpdb;
		$used = self::used();
		if ( self::$cleaned ) {
			return $used;
		}
		self::$cleaned = true;
		if ( self::index() !== $used ) {
			update_option( self::INDEX, $used, false );
		}
		// Also catches caches orphaned by a lost index.
		$names = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( self::PREFIX ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- a handful of rows, once per sync run.
		foreach ( $names as $name ) {
			if ( ! isset( $used[ substr( $name, strlen( self::PREFIX ) ) ] ) ) {
				delete_option( $name );
			}
		}
		return $used;
	}

	/**
	 * Searches due for refresh (FRESH since the last attempt), stalest first; expires old results on the way.
	 */
	public static function due() {
		$due = array();
		foreach ( self::clean() as $hash => $e ) {
			$d    = self::expire( $hash );
			$last = max( Devenzi_Showroom_Settings::get( 'amazonMarket' ) === $d['market'] ? (int) $d['at'] : 0, (int) $d['tried'] );
			if ( time() - $last >= Devenzi_Showroom_Sync::FRESH ) {
				$due[] = array( $last, $hash );
			}
		}
		usort(
			$due,
			static function ( $a, $b ) {
				return $a[0] - $b[0];
			}
		);
		return wp_list_pluck( $due, 1 );
	}

	/**
	 * Purges page caches of live list pages like Devenzi_Showroom_Sync::purge_due(): on change,
	 * on expiry and every 12 h while shown. Then deletes results older than 24 h.
	 */
	public static function purge_due() {
		$now   = time();
		$posts = array();
		$pages = null;
		foreach ( self::clean() as $hash => $e ) {
			$d = self::data( $hash );
			if ( $d['at'] ) {
				$until  = (int) $d['at'] + Devenzi_Showroom_Sync::MAXAGE;
				$purged = (int) $d['purged'];
				if ( $purged < $until && ( $now >= $until || $now - $purged >= Devenzi_Showroom_Sync::RENEW - 5 * MINUTE_IN_SECONDS ) ) {
					$d['purged'] = $now;
					self::save( $hash, $d );
					if ( null === $pages ) {
						$pages = Devenzi_Showroom_Store::layout_pages( true );
					}
					foreach ( $e['layouts'] as $lid ) {
						$posts = array_merge( $posts, isset( $pages[ $lid ] ) ? $pages[ $lid ] : array() );
					}
					$posts = array_merge( $posts, $e['posts'], ! empty( $e['more'] ) ? self::posts_with( $e['q'] ) : array() );
				}
			}
			self::expire( $hash );
		}
		Devenzi_Showroom_Sync::purge_posts( $posts );
	}

	/** Published posts with an old list shortcode for this search (when too many to remember). */
	private static function posts_with( $q ) {
		global $wpdb;
		$what = '' !== $q['keywords'] ? $q['keywords'] : $q['node'];
		return array_map(
			'intval',
			$wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_content LIKE %s AND post_content LIKE %s LIMIT 500", '%' . $wpdb->esc_like( '[amazon' ) . '%', '%' . $wpdb->esc_like( $what ) . '%' ) ) // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- at most every 12 h per list.
		);
	}

	/**
	 * Deletes all cached Amazon data, as no sync enforces the 24 h limit once the plugin is off.
	 */
	public static function drop_amazon_data() {
		global $wpdb;
		foreach ( $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( self::PREFIX ) . '%' ) ) as $name ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			delete_option( $name );
		}
		delete_post_meta_by_key( Devenzi_Showroom_Sync::META );
	}

	/** The search behind a hash: from the index, else from its cache. */
	private static function q_of( $hash ) {
		$index = self::index();
		if ( isset( $index[ $hash ] ) ) {
			return $index[ $hash ]['q'];
		}
		$d = self::data( $hash );
		return $d['q'] ? self::query( $d['q'] ) : null;
	}

	/**
	 * Runs one search, 10 results per request, a second page only if needed. On error older
	 * results stay until they expire. Returns [ status, message ] like Devenzi_Showroom_Sync::fetch().
	 */
	public static function fetch( $token, $hash ) {
		$q = self::q_of( $hash );
		if ( ! $q || ! self::searchable( $q ) ) {
			return array( 'ok', '' );
		}
		$market = Devenzi_Showroom_Settings::get( 'amazonMarket' );
		$host   = 'www.' . Devenzi_Showroom_Settings::MARKETS[ $market ];
		$items  = array();
		$seen   = array();
		$fail   = null;
		$none   = false;
		for ( $page = 1; $page <= 2; $page++ ) {
			if ( $page > 1 ) {
				usleep( 1100000 ); // Amazon allows one request per second.
			}
			$body = array(
				'searchIndex' => $q['index'],
				'sortBy'      => $q['sort'],
				'itemCount'   => min( 10, $q['count'] ),
				'itemPage'    => $page,
				'marketplace' => $host,
				'partnerTag'  => Devenzi_Showroom_Settings::get( 'amazonTag' ),
				'resources'   => array( 'images.primary.large', 'itemInfo.title', 'itemInfo.features', 'offersV2.listings.price', 'offersV2.listings.availability' ),
			);
			if ( '' !== $q['keywords'] ) {
				$body['keywords'] = $q['keywords'];
			}
			if ( '' !== $q['node'] ) {
				$body['browseNodeId'] = $q['node'];
			}
			$r = Devenzi_Showroom_Sync::request( $token, 'searchItems', $body );
			// Nothing found is an answer, not an error.
			if ( 'error' === $r[0] && preg_match( '/NoResults/i', (string) wp_json_encode( $r[2] ) ) ) {
				$r    = array( 'ok', '', array() );
				$none = 1 === $page;
			}
			if ( 'ok' !== $r[0] ) {
				$fail = $r;
				break;
			}
			$raw = isset( $r[2]['searchResult']['items'] ) ? $r[2]['searchResult']['items'] : ( isset( $r[2]['SearchResult']['Items'] ) ? $r[2]['SearchResult']['Items'] : array() );
			foreach ( (array) $raw as $it ) {
				$d = Devenzi_Showroom_Sync::read_item( $it, true );
				// Keep only results with a title and a price.
				if ( $d && '' !== $d['title'] && '' !== $d['price'] && ! isset( $seen[ $d['asin'] ] ) ) {
					$seen[ $d['asin'] ] = true;
					$items[]            = $d;
				}
			}
			if ( $q['count'] <= 10 || count( (array) $raw ) < 10 ) {
				break;
			}
		}
		$old = self::data( $hash );
		if ( $fail && ! $items ) {
			// Keep older results; "tried" makes the sync back off for an hour.
			if ( 'error' === $fail[0] ) {
				$old['q']     = $q;
				$old['tried'] = time();
				$old['error'] = '' !== $fail[1] ? $fail[1] : '–';
				self::save( $hash, $old );
			}
			return array( $fail[0], $fail[1] );
		}
		// Nothing found once may be a hiccup at Amazon: shown results stay until the next try finds
		// nothing too ("tried" makes that an hour later).
		if ( $none && ! $items && $old['items'] && self::shown( $old ) && ! $old['none'] ) {
			$old['q']     = $q;
			$old['tried'] = time();
			$old['none']  = time();
			self::save( $hash, $old );
			return array( 'ok', '' );
		}
		$items = array_slice( $items, 0, $q['count'] );
		// Purge page caches right away if the list changed or was not shown before.
		$sig     = static function ( $list ) {
			$out = array();
			foreach ( (array) $list as $it ) {
				$it    = self::item( $it );
				$out[] = array( $it['asin'], $it['title'], $it['price'], $it['old_price'], $it['currency'], $it['available'] );
			}
			return $out;
		};
		$changed = ! self::shown( $old ) || $sig( $old['items'] ) !== $sig( $items );
		self::save(
			$hash,
			array(
				'q'      => $q,
				'at'     => time(),
				'market' => $market,
				'items'  => $items,
				'tried'  => time(),
				'error'  => '',
				'purged' => $changed ? 0 : (int) $old['purged'],
			)
		);
		// A partial result still reports a pause or rate limit from the second page.
		return $fail && 'error' !== $fail[0] ? array( $fail[0], $fail[1] ) : array( 'ok', '' );
	}

	/* REST: "Load now" in the studio */

	public static function register_rest() {
		register_rest_route(
			Devenzi_Showroom_Rest::NS,
			'/live-lists/load',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'rest_load' ),
				'permission_callback' => array( 'Devenzi_Showroom_Rest', 'can_edit' ),
			)
		);
	}

	/**
	 * { query, fetch }: cached results and status of a search. With fetch, refreshes now within
	 * Amazon's limits: not during a sync, at most every 30 s per user and 60 s per search.
	 */
	public static function rest_load( WP_REST_Request $req ) {
		$q     = self::query( $req->get_param( 'query' ) );
		$hash  = self::hash( $q );
		$error = '';
		if ( $req->get_param( 'fetch' ) && self::searchable( $q ) ) {
			$error = self::load_now( $q, $hash );
		}
		$d     = self::data( $hash );
		$items = array();
		if ( self::shown( $d ) ) {
			foreach ( (array) $d['items'] as $it ) {
				$it      = self::item( $it );
				$items[] = array(
					'asin'      => $it['asin'],
					'title'     => $it['title'],
					'image'     => $it['image'],
					'price'     => $it['price'],
					'currency'  => '' !== $it['currency'] ? $it['currency'] : 'EUR',
					'available' => $it['available'],
				);
			}
		}
		return array(
			'items'  => $items,
			'status' => self::status( $q ),
			'error'  => $error,
		);
	}

	/** Fetches a search for the studio now, if allowed; returns why not ('' when fine). */
	private static function load_now( $q, $hash ) {
		self::register( $q, 'shortcode', 0 ); // Keeps the search alive while it is being edited.
		$d = self::data( $hash );
		if ( self::shown( $d ) && time() - (int) $d['at'] < Devenzi_Showroom_Sync::FRESH ) {
			return ''; // Fresh enough.
		}
		if ( ! Devenzi_Showroom_Sync::ready() ) {
			return __( 'Needs the Amazon interface – set it up in the settings.', 'devenzi-product-boxes' );
		}
		// Honor the sync's back-off after a pause or rate limit.
		$s    = Devenzi_Showroom_Sync::state( false );
		$wait = 'limit' === $s['state'] ? HOUR_IN_SECONDS : 6 * HOUR_IN_SECONDS;
		if ( in_array( $s['state'], array( 'paused', 'limit' ), true ) && time() - $s['at'] < $wait ) {
			return $s['message'];
		}
		if ( get_transient( 'devenzi_showroom_sync_lock' ) ) {
			return __( 'The Amazon sync is running right now – try again in a minute.', 'devenzi-product-boxes' );
		}
		$user = 'devenzi_showroom_live_u_' . get_current_user_id();
		$once = 'devenzi_showroom_live_h_' . $hash;
		if ( get_transient( $user ) || get_transient( $once ) ) {
			return __( 'Loaded a moment ago – wait a minute before loading again.', 'devenzi-product-boxes' );
		}
		set_transient( $user, 1, 30 );
		set_transient( $once, 1, MINUTE_IN_SECONDS );
		// Take the sync lock so a cron run cannot double the request rate.
		set_transient( 'devenzi_showroom_sync_lock', 1, 2 * MINUTE_IN_SECONDS );
		try {
			$token = Devenzi_Showroom_Amazon::access_token();
			$r     = is_string( $token ) ? self::fetch( $token, $hash ) : array( 'token', '' );
			if ( 'token' === $r[0] && is_string( $token ) ) {
				// Token expired early; retry once with a new one.
				$token = Devenzi_Showroom_Amazon::access_token( true );
				$r     = is_string( $token ) ? self::fetch( $token, $hash ) : array( 'token', '' );
			}
		} finally {
			delete_transient( 'devenzi_showroom_sync_lock' );
		}
		switch ( $r[0] ) {
			case 'ok':
				return '';
			case 'token':
				return Devenzi_Showroom_Sync::message( 'token' );
			case 'paused':
				return Devenzi_Showroom_Sync::message( 'paused' );
			case 'limit':
				return __( 'Amazon says: too many requests. Try again in a few minutes.', 'devenzi-product-boxes' );
			default:
				/* translators: %s: Amazon's error message */
				return sprintf( __( 'Amazon answered with an error: %s – the next run tries again.', 'devenzi-product-boxes' ), '' !== $r[1] ? $r[1] : '–' );
		}
	}
}

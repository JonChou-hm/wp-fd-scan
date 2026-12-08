<?php
/**
 * Background sync of Amazon prices and availability via the Creators API.
 * Amazon's terms treat this data as a cache: at most 24 hours old, images only
 * hotlinked, never copied into the product's own fields.
 *
 * @package Showroom
 */

defined( 'ABSPATH' ) || exit;

class Devenzi_Showroom_Sync {

	const CRON   = 'devenzi_showroom_amazon_sync';
	const RETRY  = 'devenzi_showroom_amazon_sync_retry';
	const RETRY_MIN = array( 5, 15, 30 ); // Minutes; afterwards the hourly schedule takes over.
	const META   = '_devenzi_showroom_live';
	const STATE  = 'devenzi_showroom_amazon_sync';
	const FRESH  = 3000;  // Amazon recommends offers no older than an hour.
	// 22 h leaves room for the hourly run and page caches so visitors never see data older than 24 h.
	const MAXAGE = 79200;
	const RENEW  = 43200; // Max. page cache lifetime for pages with Amazon data.

	/** @var int[] Products whose shown data changed in this run. */
	private static $changed = array();

	public static function init() {
		add_action( self::CRON, array( __CLASS__, 'run' ) );
		add_action(
			self::RETRY,
			static function () {
				self::run();
			}
		);
		add_action( 'init', array( __CLASS__, 'schedule' ) );
		add_action( 'rest_api_init', array( __CLASS__, 'register_rest' ) );
		// Lets the price mode show prices backed by fresh Amazon data.
		add_filter(
			'devenzi_showroom_amazon_live',
			static function ( $live, $p ) {
				return $live || ! empty( $p['_live'] ) || null !== self::live( $p );
			},
			10,
			2
		);
	}

	public static function schedule() {
		if ( ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_event( time() + 5 * MINUTE_IN_SECONDS, 'hourly', self::CRON );
		}
	}

	public static function unschedule() {
		wp_clear_scheduled_hook( self::CRON );
		wp_clear_scheduled_hook( self::RETRY );
	}

	/** Whether credentials and a partner tag are set. */
	public static function ready() {
		$a = Devenzi_Showroom_Amazon::public_state();
		return '' !== $a['id'] && $a['hasSecret'] && '' !== (string) Devenzi_Showroom_Settings::get( 'amazonTag' );
	}

	/** Sync state, optionally including the live lists. */
	public static function state( $lists = true ) {
		$s = self::stored_state();
		return $lists ? $s + array( 'lists' => Devenzi_Showroom_Live::summary() ) : $s;
	}

	private static function stored_state() {
		$s = get_option( self::STATE, array() );
		return wp_parse_args(
			is_array( $s ) ? $s : array(),
			array(
				'state'   => '',   // '' (never ran), ok, paused, limit or error.
				'since'   => 0,
				'at'      => 0,
				'message' => '',
				'count'   => 0,    // Products with fresh data.
				'retries' => 0,    // Since the last successful run.
				'retryAt' => 0,
			)
		);
	}

	private static function set_state( $state, $message = '', $count = null ) {
		$s = self::stored_state();
		if ( $s['state'] !== $state ) {
			$s['since'] = time();
		}
		$s['state']   = $state;
		$s['message'] = $message;
		$s['at']      = time();
		if ( 'ok' === $state ) {
			$s['retries'] = 0;
			$s['retryAt'] = 0;
		}
		if ( null !== $count ) {
			$s['count'] = $count;
		}
		update_option( self::STATE, $s, false );
		return self::state();
	}

	/** Human-readable explanation of a sync stop. */
	public static function message( $code ) {
		$msg = array(
			'token'  => __( 'Amazon did not accept the credentials. Run the connection test in the settings.', 'devenzi-product-boxes' ),
			'paused' => __( 'Amazon has paused product data for this account – usually because there were no qualifying sales in the last 30 days. It comes back about two days after the next sales; until then Amazon products show “See price on Amazon”.', 'devenzi-product-boxes' ),
			'limit'  => __( 'Amazon says: too many requests. The next run waits an hour.', 'devenzi-product-boxes' ),
		);
		return isset( $msg[ $code ] ) ? $msg[ $code ] : '';
	}

	/**
	 * The product's own link, if any, must point to the same ASIN in the selected marketplace,
	 * otherwise price and button would not match. Short links (amzn.to) cannot be checked.
	 */
	private static function showable( $p ) {
		if ( ! preg_match( '/^[A-Z0-9]{10}$/i', (string) $p['asin'] ) || ! Devenzi_Showroom_Store::is_amazon( $p ) ) {
			return false;
		}
		if ( empty( $p['url'] ) ) {
			return true;
		}
		$host = strtolower( (string) wp_parse_url( $p['url'], PHP_URL_HOST ) );
		$dom  = Devenzi_Showroom_Settings::MARKETS[ Devenzi_Showroom_Settings::get( 'amazonMarket' ) ];
		return strtoupper( (string) $p['asin'] ) === self::asin_in( $p['url'] ) && ( $host === $dom || substr( $host, -strlen( '.' . $dom ) ) === '.' . $dom );
	}

	public static function live( $p ) {
		// Live-list items have negative ids; reading meta for them would hit another post.
		if ( empty( $p['id'] ) || (int) $p['id'] < 1 || ! self::showable( $p ) ) {
			return null;
		}
		$d = get_post_meta( (int) $p['id'], self::META, true );
		if ( ! is_array( $d ) || empty( $d['at'] ) || time() - (int) $d['at'] > self::MAXAGE || ( isset( $d['asin'] ) && $d['asin'] !== strtoupper( $p['asin'] ) ) ) {
			return null;
		}
		// Data from a previously selected marketplace has other prices and currency.
		if ( ( isset( $d['market'] ) ? $d['market'] : '' ) !== Devenzi_Showroom_Settings::get( 'amazonMarket' ) ) {
			return null;
		}
		// Unavailable items legitimately come without a price.
		if ( '' === (string) $d['price'] && false !== $d['available'] ) {
			return null;
		}
		return $d;
	}

	private static function asin_in( $url ) {
		return preg_match( '#/(?:dp|gp/product|gp/aw/d)/([A-Z0-9]{10})#i', (string) $url, $m ) ? strtoupper( $m[1] ) : '';
	}

	/** Primes the meta cache in one query. */
	private static function prime( $products ) {
		update_meta_cache( 'post', array_map( 'intval', wp_list_pluck( $products, 'id' ) ) );
	}

	/** Product id => fresh data. */
	public static function live_map() {
		$out = array();
		$all = Devenzi_Showroom_Store::get_products();
		self::prime( $all );
		foreach ( $all as $p ) {
			$d = self::live( $p );
			if ( $d ) {
				$out[ $p['id'] ] = array(
					'price'     => $d['price'],
					'old'       => $d['old_price'],
					'currency'  => $d['currency'],
					'at'        => (int) $d['at'],
					'available' => $d['available'],
				);
			}
		}
		return $out;
	}

	/** Overlays fresh Amazon data for display; the stored product is never changed. */
	public static function overlay( $p ) {
		$d = self::live( $p );
		if ( ! $d ) {
			return $p;
		}
		$p['price']         = (string) $d['price'];
		$p['old_price']     = '' !== (string) $d['old_price'] && (float) $d['old_price'] > (float) $d['price'] ? $d['old_price'] : '';
		$p['_own_currency'] = $p['currency']; // Used by a fallback shop when Amazon has no offer.
		$p['currency']      = $d['currency'] ? $d['currency'] : $p['currency'];
		$p['price_checked'] = (int) $d['at'];
		$p['_live']         = (int) $d['at'];
		$p['_unavailable']  = false === $d['available'];
		// Amazon's product page carries the partner tag; fall back to the product link.
		$p['_amazon_url'] = ! empty( $d['url'] ) ? $d['url'] : Devenzi_Showroom_Settings::product_url( $p );
		// Amazon images may only be hotlinked, and only when the product has none of its own.
		if ( empty( $p['images'] ) && ! empty( $d['image'] ) ) {
			$p['images']     = array( $d['image'] );
			$p['image']      = $d['image'];
			$p['_amazon_img'] = true;
		}
		return $p;
	}

	/** Products with an ASIN, stalest first. */
	private static function due() {
		$due = array();
		$all = Devenzi_Showroom_Store::get_products();
		self::prime( $all );
		foreach ( $all as $p ) {
			// A single malformed ASIN makes Amazon reject the whole batch, and requests are metered.
			if ( ! self::showable( $p ) ) {
				continue;
			}
			$d  = get_post_meta( (int) $p['id'], self::META, true );
			$at = is_array( $d ) && ! empty( $d['at'] ) && ( ! isset( $d['asin'] ) || $d['asin'] === strtoupper( $p['asin'] ) ) ? (int) $d['at'] : 0;
			$tried = is_array( $d ) && ! empty( $d['tried'] ) ? (int) $d['tried'] : 0;
			if ( time() - max( $at, $tried ) >= self::FRESH ) {
				$due[] = array( max( $at, $tried ), $p );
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

	/** One run: ten ASINs per request at about one request per second, Amazon's initial limit. */
	public static function run( $seconds = 50 ) {
		self::$changed = array();
		try {
			return self::run_checked( $seconds );
		} finally {
			// Purge even when paused or unconfigured, so expired data leaves page caches.
			self::purge_due();
			Devenzi_Showroom_Live::purge_due();
		}
	}

	private static function run_checked( $seconds ) {
		if ( ! self::ready() ) {
			return self::state();
		}
		$s = self::state( false );
		// Back off when locked or throttled; the 5-minute margin keeps the due hourly run from being skipped.
		$wait = 'limit' === $s['state'] ? HOUR_IN_SECONDS : 6 * HOUR_IN_SECONDS;
		if ( in_array( $s['state'], array( 'paused', 'limit' ), true ) && time() - $s['at'] < $wait - 5 * MINUTE_IN_SECONDS && ! defined( 'DEVENZI_SHOWROOM_SYNC_NOW' ) ) {
			return self::state();
		}
		// Parallel runs from cron and manual triggers would exceed the request rate.
		if ( get_transient( 'devenzi_showroom_sync_lock' ) ) {
			return self::state();
		}
		set_transient( 'devenzi_showroom_sync_lock', 1, 2 * MINUTE_IN_SECONDS );
		try {
			return self::run_locked( $seconds );
		} finally {
			delete_transient( 'devenzi_showroom_sync_lock' );
		}
	}

	private static function run_locked( $seconds ) {
		$token = Devenzi_Showroom_Amazon::access_token();
		if ( ! is_string( $token ) ) {
			return self::set_state( 'error', self::message( 'token' ) );
		}
		$start   = microtime( true );
		$changed = &self::$changed;
		$sent    = false; // The rate limit covers lists and products together.
		$tried   = 0;
		$failed  = 0;
		$lists   = 0;
		$lfailed = 0;
		$last    = '';
		$due     = self::due();
		// Live lists get at most half the time budget while products are due.
		foreach ( Devenzi_Showroom_Live::due() as $hash ) {
			if ( microtime( true ) - $start > ( $due ? $seconds / 2 : $seconds ) ) {
				break;
			}
			if ( $sent ) {
				usleep( 1100000 );
			}
			$sent = true;
			++$lists;
			$r = Devenzi_Showroom_Live::fetch( $token, $hash );
			if ( 'token' === $r[0] ) {
				$token = Devenzi_Showroom_Amazon::access_token( true );
				$r     = is_string( $token ) ? Devenzi_Showroom_Live::fetch( $token, $hash ) : array( 'token', '' );
				if ( 'token' === $r[0] ) {
					return self::set_state( 'error', self::message( 'token' ) );
				}
			}
			if ( in_array( $r[0], array( 'paused', 'limit' ), true ) ) {
				return self::set_state( $r[0], self::message( $r[0] ), count( self::live_map() ) );
			}
			if ( 'error' === $r[0] ) {
				++$lfailed;
				$last = $r[1];
			}
		}
		foreach ( array_chunk( $due, 10 ) as $chunk ) {
			if ( microtime( true ) - $start > $seconds ) {
				break;
			}
			if ( $sent ) {
				usleep( 1100000 );
			}
			$sent   = true;
			$tried += count( $chunk );
			$r      = self::fetch( $token, $chunk, $changed );
			if ( 'token' === $r[0] ) {
				// Retry once with a new token; a second refusal means bad credentials.
				$token = Devenzi_Showroom_Amazon::access_token( true );
				$r     = is_string( $token ) ? self::fetch( $token, $chunk, $changed ) : array( 'token', '' );
				if ( 'token' === $r[0] ) {
					return self::set_state( 'error', self::message( 'token' ) );
				}
			}
			if ( in_array( $r[0], array( 'paused', 'limit' ), true ) ) {
				return self::set_state( $r[0], self::message( $r[0] ), count( self::live_map() ) );
			}
			if ( 'error' === $r[0] ) {
				self::mark_tried( $chunk );
				$failed += count( $chunk );
				$last    = $r[1];
			}
		}
		$live = count( self::live_map() );
		// Only a run where every request failed counts as an error.
		if ( $failed + $lfailed && $failed + $lfailed >= $tried + $lists ) {
			/* translators: %s: Amazon's error message */
			self::set_state( 'error', sprintf( __( 'Amazon answered with an error: %s – the next run tries again.', 'devenzi-product-boxes' ), $last ? $last : '–' ), $live );
			return self::retry_soon();
		}
		/* translators: %d: number of products */
		return self::set_state( 'ok', $failed ? sprintf( _n( '%d product could not be refreshed this time.', '%d products could not be refreshed this time.', $failed, 'devenzi-product-boxes' ), $failed ) : '', $live );
	}

	/**
	 * After a failed run, retries after 5, 15 and 30 minutes, then falls back to the hourly
	 * schedule so a persistent error does not multiply requests.
	 */
	private static function retry_soon() {
		$s = self::stored_state();
		if ( $s['retries'] < count( self::RETRY_MIN ) ) {
			$s['retryAt'] = time() + self::RETRY_MIN[ $s['retries'] ] * MINUTE_IN_SECONDS;
			++$s['retries'];
			update_option( self::STATE, $s, false );
			wp_clear_scheduled_hook( self::RETRY );
			wp_schedule_single_event( $s['retryAt'], self::RETRY );
		}
		return self::state();
	}

	private static function mark_tried( $products ) {
		foreach ( $products as $p ) {
			$old          = get_post_meta( (int) $p['id'], self::META, true );
			$old          = is_array( $old ) ? $old : array();
			$old['tried'] = time();
			update_post_meta( (int) $p['id'], self::META, $old );
		}
	}

	/**
	 * Purges pages whose Amazon data changed or expired, and at least every 12 hours,
	 * so cached pages never outlive Amazon's 24-hour limit. Expired data is deleted.
	 */
	private static function purge_due() {
		$now = time();
		$due = array_fill_keys( array_map( 'intval', self::$changed ), true );
		$all = Devenzi_Showroom_Store::get_products();
		self::prime( $all );
		foreach ( $all as $p ) {
			$d = get_post_meta( (int) $p['id'], self::META, true );
			if ( ! is_array( $d ) || empty( $d['at'] ) ) {
				continue;
			}
			$until  = (int) $d['at'] + self::MAXAGE;
			$purged = isset( $d['purged'] ) ? (int) $d['purged'] : 0;
			if ( isset( $due[ (int) $p['id'] ] ) || ( $purged < $until && ( $now >= $until || $now - $purged >= self::RENEW - 5 * MINUTE_IN_SECONDS ) ) ) {
				$due[ (int) $p['id'] ] = true;
				$d['purged']           = $now;
				update_post_meta( (int) $p['id'], self::META, $d );
			}
			if ( $now - (int) $d['at'] > DAY_IN_SECONDS ) {
				delete_post_meta( (int) $p['id'], self::META );
			}
		}
		self::$changed = array();
		if ( ! $due ) {
			return;
		}
		// Raw post ids, since cron has no user to check read access for.
		$posts  = array();
		$usage  = Devenzi_Showroom_Store::product_usage();
		$pages  = Devenzi_Showroom_Store::layout_pages( true );
		$direct = Devenzi_Showroom_Store::product_pages( true );
		foreach ( array_keys( $due ) as $pid ) {
			foreach ( isset( $usage[ $pid ] ) ? $usage[ $pid ] : array() as $l ) {
				$posts = array_merge( $posts, isset( $pages[ $l['id'] ] ) ? $pages[ $l['id'] ] : array() );
			}
			$posts = array_merge( $posts, isset( $direct[ $pid ] ) ? $direct[ $pid ] : array() );
		}
		self::purge_posts( $posts );
	}

	/** Purges the given posts from known page caches. */
	public static function purge_posts( $posts ) {
		$posts = array_values( array_unique( array_filter( array_map( 'intval', (array) $posts ) ) ) );
		if ( ! $posts ) {
			return;
		}
		foreach ( $posts as $id ) {
			clean_post_cache( $id );
			if ( function_exists( 'rocket_clean_post' ) ) {
				rocket_clean_post( $id );
			}
			if ( function_exists( 'wp_cache_post_change' ) ) {
				wp_cache_post_change( $id );
			}
			if ( function_exists( 'w3tc_flush_post' ) ) {
				w3tc_flush_post( $id );
			}
			do_action( 'litespeed_purge_post', $id ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- LiteSpeed Cache's own action.
		}
		/**
		 * Fires after Amazon prices changed, so other page caches can purge these posts.
		 *
		 * @param int[] $posts Post IDs.
		 */
		do_action( 'devenzi_showroom_amazon_synced', $posts );
	}

	/** One Creators API request. Returns [ ok | token | paused | limit | error, message, body ]. */
	public static function request( $token, $op, $body ) {
		$host = 'www.' . Devenzi_Showroom_Settings::MARKETS[ Devenzi_Showroom_Settings::get( 'amazonMarket' ) ];
		$res  = wp_remote_post(
			Devenzi_Showroom_Amazon::API . $op,
			array(
				'timeout' => 15,
				'headers' => array(
					'Authorization' => Devenzi_Showroom_Amazon::auth( $token ),
					'Content-Type'  => 'application/json',
					'x-marketplace' => $host,
				),
				'body'    => wp_json_encode( $body ),
			)
		);
		if ( is_wp_error( $res ) ) {
			return array( 'error', $res->get_error_message(), array() );
		}
		$status = (int) wp_remote_retrieve_response_code( $res );
		$body   = json_decode( wp_remote_retrieve_body( $res ), true );
		$body   = is_array( $body ) ? $body : array();
		$text   = wp_json_encode( isset( $body['errors'] ) ? $body['errors'] : ( isset( $body['Errors'] ) ? $body['Errors'] : $body ) );
		$why = '';
		foreach ( array( 'errors', 'Errors' ) as $k ) {
			if ( ! empty( $body[ $k ][0]['message'] ) ) {
				$why = sanitize_text_field( (string) $body[ $k ][0]['message'] );
			} elseif ( ! empty( $body[ $k ][0]['Message'] ) ) {
				$why = sanitize_text_field( (string) $body[ $k ][0]['Message'] );
			}
		}
		// Some refusals come as a top-level { type, message, reason } object.
		if ( '' === $why && ! empty( $body['message'] ) && is_string( $body['message'] ) ) {
			$why = sanitize_text_field( $body['message'] ) . ( ! empty( $body['reason'] ) && is_string( $body['reason'] ) && 'Other' !== $body['reason'] ? ' (' . sanitize_text_field( $body['reason'] ) . ')' : '' );
		}
		if ( 401 === $status ) {
			return array( 'token', $why, $body );
		}
		if ( 429 === $status || ( $status >= 400 && preg_match( '/TooManyRequests|Throttl/i', (string) $text ) ) ) {
			return array( 'limit', $why, $body );
		}
		// NotEligible is the only known account pause; other refusals are reported verbatim.
		if ( preg_match( '/NotEligible/i', (string) $text ) ) {
			return array( 'paused', $why, $body );
		}
		if ( $status >= 400 ) {
			return array( 'error', $why ? $why : 'HTTP ' . $status, $body );
		}
		return array( 'ok', '', $body );
	}

	/** One getItems request that stores the results. Returns [ status, message ]. */
	private static function fetch( $token, $products, &$changed ) {
		$market = Devenzi_Showroom_Settings::get( 'amazonMarket' );
		$host   = 'www.' . Devenzi_Showroom_Settings::MARKETS[ $market ];
		$asins  = array_values( array_unique( wp_list_pluck( $products, 'asin' ) ) );
		$r      = self::request(
			$token,
			'getItems',
			array(
				'itemIds'     => $asins,
				'itemIdType'  => 'ASIN',
				'marketplace' => $host,
				'partnerTag'  => Devenzi_Showroom_Settings::get( 'amazonTag' ),
				'resources'   => array( 'images.primary.large', 'offersV2.listings.price', 'offersV2.listings.availability' ),
			)
		);
		if ( 'ok' !== $r[0] ) {
			return array( $r[0], $r[1] );
		}
		$body  = $r[2];
		$items = isset( $body['itemsResult']['items'] ) ? $body['itemsResult']['items'] : ( isset( $body['ItemsResult']['Items'] ) ? $body['ItemsResult']['Items'] : array() );
		$by    = array();
		foreach ( (array) $items as $it ) {
			$d = self::read_item( $it );
			if ( $d ) {
				$by[ $d['asin'] ] = $d;
			}
		}
		foreach ( $products as $p ) {
			$d = isset( $by[ strtoupper( $p['asin'] ) ] ) ? $by[ strtoupper( $p['asin'] ) ] : null;
			if ( $d ) {
				$old         = get_post_meta( (int) $p['id'], self::META, true );
				$old         = is_array( $old ) ? $old : array();
				$d['at']     = time();
				$d['market'] = $market;
				$d['purged'] = isset( $old['purged'] ) ? (int) $old['purged'] : 0;
				foreach ( array( 'price', 'old_price', 'currency', 'available', 'market' ) as $k ) {
					if ( ( isset( $old[ $k ] ) ? $old[ $k ] : null ) !== $d[ $k ] ) {
						$changed[] = (int) $p['id'];
						break;
					}
				}
				update_post_meta( (int) $p['id'], self::META, $d );
			} else {
				// No offer in this marketplace: keep old data until it expires.
				$old          = get_post_meta( (int) $p['id'], self::META, true );
				$old          = is_array( $old ) ? $old : array();
				$old['tried'] = time();
				$old['asin']  = isset( $old['asin'] ) ? $old['asin'] : strtoupper( $p['asin'] );
				update_post_meta( (int) $p['id'], self::META, $old );
			}
		}
		return array( 'ok', '' );
	}

	/**
	 * Normalizes one item; $full adds title and features. Reads the Creators API's
	 * lowerCamelCase and falls back to PA-API's PascalCase.
	 */
	public static function read_item( $it, $full = false ) {
		if ( ! is_array( $it ) ) {
			return null;
		}
		$g    = static function ( $a, $paths ) {
			foreach ( $paths as $path ) {
				$v = $a;
				foreach ( explode( '.', $path ) as $k ) {
					if ( is_array( $v ) && ( isset( $v[ $k ] ) || isset( $v[ ucfirst( $k ) ] ) ) ) {
						$v = isset( $v[ $k ] ) ? $v[ $k ] : $v[ ucfirst( $k ) ];
					} else {
						$v = null;
						break;
					}
				}
				if ( null !== $v && '' !== $v ) {
					return $v;
				}
			}
			return null;
		};
		$asin = strtoupper( (string) $g( $it, array( 'asin' ) ) );
		if ( ! preg_match( '/^[A-Z0-9]{10}$/', $asin ) ) {
			return null;
		}
		$listings = $g( $it, array( 'offersV2.listings', 'offers.listings' ) );
		$l        = is_array( $listings ) && isset( $listings[0] ) && is_array( $listings[0] ) ? $listings[0] : array();
		$price    = $g( $l, array( 'price.money.amount', 'price.amount' ) );
		$old      = $g( $l, array( 'price.savingBasis.money.amount', 'savingBasis.money.amount', 'price.savingBasis.amount' ) );
		$cur      = $g( $l, array( 'price.money.currency', 'price.currency' ) );
		$avail    = $g( $l, array( 'availability.type' ) );
		$image    = $g( $it, array( 'images.primary.large.url', 'images.primary.medium.url' ) );
		$url      = $g( $it, array( 'detailPageURL', 'detailPageUrl' ) );
		$out      = array(
			'asin'      => $asin,
			'price'     => is_numeric( $price ) ? number_format( (float) $price, 2, '.', '' ) : '',
			'old_price' => is_numeric( $old ) ? number_format( (float) $old, 2, '.', '' ) : '',
			'currency'  => is_string( $cur ) && preg_match( '/^[A-Z]{3}$/', $cur ) ? $cur : '',
			// Null when Amazon does not say.
			'available' => is_string( $avail ) ? ! preg_match( '/OUT_OF_STOCK|UNAVAILABLE|NOT_AVAILABLE/i', $avail ) : null,
			'image'     => is_string( $image ) ? esc_url_raw( $image ) : '',
			'url'       => is_string( $url ) ? esc_url_raw( $url ) : '',
		);
		if ( $full ) {
			$title           = $g( $it, array( 'itemInfo.title.displayValue' ) );
			$features        = $g( $it, array( 'itemInfo.features.displayValues' ) );
			$out['title']    = is_string( $title ) ? sanitize_text_field( $title ) : '';
			$out['features'] = array_slice( array_values( array_filter( array_map( 'sanitize_text_field', array_filter( is_array( $features ) ? $features : array(), 'is_string' ) ), 'strlen' ) ), 0, 5 );
		}
		return $out;
	}

	/* REST API */

	public static function register_rest() {
		register_rest_route(
			Devenzi_Showroom_Rest::NS,
			'/amazon-api/sync',
			array(
				'methods'             => 'POST',
				'callback'            => static function () {
					if ( ! defined( 'DEVENZI_SHOWROOM_SYNC_NOW' ) ) {
						define( 'DEVENZI_SHOWROOM_SYNC_NOW', true ); // Manual runs ignore the back-off.
					}
					return self::run( 20 ) + array( 'ready' => self::ready() );
				},
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
			)
		);
	}
}

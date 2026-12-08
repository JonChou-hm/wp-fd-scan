<?php
/**
 * Background link checker for product and offer links. A link counts as broken
 * after two failed checks in a row; Amazon pages are never fetched.
 *
 * @package Showroom
 */

defined( 'ABSPATH' ) || exit;

class Devenzi_Showroom_Links {

	const CRON   = 'devenzi_showroom_link_check';
	const META   = '_devenzi_showroom_link';
	const OFFERS = '_devenzi_showroom_link_offers'; // Offer id => state, same shape as META.
	const EVERY  = 604800;
	const BATCH  = 8;      // Minimum links per hourly run.

	/** States where visitors land nowhere useful. */
	const BROKEN = array( 'dead', 'home', 'gone' );

	public static function init() {
		add_action( self::CRON, array( __CLASS__, 'run_due' ) );
		add_action( 'init', array( __CLASS__, 'schedule' ) );
		add_action( 'rest_api_init', array( __CLASS__, 'register_rest' ) );
	}

	public static function schedule() {
		if ( ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_event( time() + 10 * MINUTE_IN_SECONDS, 'hourly', self::CRON );
		}
	}

	public static function unschedule() {
		wp_clear_scheduled_hook( self::CRON );
	}

	/** Only non-Amazon links are fetched. */
	public static function checkable( $p ) {
		return '' !== (string) $p['url'] && ! Devenzi_Showroom_Store::is_amazon( $p );
	}

	/** Checkable links of a product: '' => own link, offer id => offer link. */
	public static function targets( $p ) {
		$out = self::checkable( $p ) ? array( '' => (string) $p['url'] ) : array();
		foreach ( isset( $p['offers'] ) && is_array( $p['offers'] ) ? $p['offers'] : array() as $o ) {
			if ( ! is_array( $o ) || empty( $o['id'] ) || empty( $o['url'] ) ) {
				continue;
			}
			$amazon = Devenzi_Showroom_Store::is_amazon(
				array(
					'url'  => (string) $o['url'],
					'asin' => '',
				)
			);
			if ( ! $amazon ) {
				$out[ (string) $o['id'] ] = (string) $o['url'];
			}
		}
		return $out;
	}

	public static function status( $id ) {
		$s = get_post_meta( (int) $id, self::META, true );
		return is_array( $s ) ? $s : array();
	}

	/** Last check per offer: offer id => status. */
	public static function offer_status( $id ) {
		$s = get_post_meta( (int) $id, self::OFFERS, true );
		return is_array( $s ) ? $s : array();
	}

	/** Last check of every product in one query: product id => status. */
	public static function all_status() {
		return self::all_meta( self::META );
	}

	/** Last check of every offer in one query: product id => offer id => status. */
	public static function all_offer_status() {
		return self::all_meta( self::OFFERS );
	}

	private static function all_meta( $key ) {
		global $wpdb;
		$out = array();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- one read for the Products tab.
		foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT post_id, meta_value FROM $wpdb->postmeta WHERE meta_key = %s", $key ) ) as $row ) {
			$s = maybe_unserialize( $row->meta_value );
			if ( is_array( $s ) ) {
				$out[ (int) $row->post_id ] = $s;
			}
		}
		return $out;
	}

	/** Due links (new, changed or older than a week), oldest first, as [ product, key, url ]. */
	public static function due() {
		$all    = self::all_status();
		$offers = self::all_offer_status();
		$due    = array();
		foreach ( Devenzi_Showroom_Store::get_products() as $p ) {
			foreach ( self::targets( $p ) as $key => $url ) {
				$key = (string) $key;
				if ( '' === $key ) {
					$s = isset( $all[ $p['id'] ] ) ? $all[ $p['id'] ] : array();
				} else {
					$s = isset( $offers[ $p['id'] ][ $key ] ) && is_array( $offers[ $p['id'] ][ $key ] ) ? $offers[ $p['id'] ][ $key ] : array();
				}
				$new = empty( $s['checked'] ) || ! isset( $s['url'] ) || $s['url'] !== $url;
				if ( $new || time() >= (int) $s['next'] ) {
					$due[] = array( $new ? 0 : (int) $s['checked'], array( $p, $key, $url ) );
				}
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

	/** Checks up to $max due links within $seconds. Returns [ own results, remaining, offer results ]. */
	public static function run( $max, $seconds, $now = false ) {
		$due    = self::due();
		$start  = microtime( true );
		$done   = array();
		$offers = array();
		$n      = 0;
		foreach ( $due as $t ) {
			if ( $n >= $max || microtime( true ) - $start > $seconds ) {
				break;
			}
			list( $p, $key, $url ) = $t;
			$s                     = self::check_url( $p, $key, $url, $now );
			if ( '' === $key ) {
				$done[ $p['id'] ] = $s;
			} else {
				$offers[ $p['id'] ][ $key ] = $s;
			}
			$n++;
		}
		return array( $done, count( $due ) - $n, $offers );
	}

	/** Hourly batch sized so every link is checked about once a week. */
	public static function run_due() {
		if ( ! Devenzi_Showroom_Settings::get( 'linkCheck' ) ) {
			return;
		}
		$n = 0;
		foreach ( Devenzi_Showroom_Store::get_products() as $p ) {
			$n += count( self::targets( $p ) );
		}
		self::run( max( self::BATCH, (int) ceil( $n / 150 ) ), 60 );
	}

	/**
	 * Follows redirects manually so every hop goes through wp_safe_* and Amazon is never
	 * fetched, even behind short links. Returns [ code (0 none, -1 Amazon), final URL, redirected ].
	 */
	private static function fetch( $url ) {
		$args = array(
			'timeout'     => 5,
			'redirection' => 0,
			'user-agent'  => 'Mozilla/5.0 (compatible; Devenzi Product Boxes link check; +' . home_url( '/' ) . ')',
		);
		$at   = $url;
		for ( $hop = 0; $hop <= 5; $hop++ ) {
			$res  = wp_safe_remote_head( $at, $args );
			$code = is_wp_error( $res ) ? 0 : (int) wp_remote_retrieve_response_code( $res );
			// Many shops mishandle HEAD, so retry with a partial GET unless the request timed out.
			if ( $code && in_array( $code, array( 400, 403, 404, 405, 406, 429, 500, 501, 503 ), true ) ) {
				$res  = wp_safe_remote_get( $at, $args + array( 'limit_response_size' => 65536 ) );
				$code = is_wp_error( $res ) ? 0 : (int) wp_remote_retrieve_response_code( $res );
			}
			if ( $code < 300 || $code >= 400 ) {
				return array( $code, $at, $hop > 0 );
			}
			$loc = wp_remote_retrieve_header( $res, 'location' );
			$loc = is_array( $loc ) ? end( $loc ) : (string) $loc;
			if ( '' === $loc ) {
				return array( $code, $at, $hop > 0 );
			}
			$next = WP_Http::make_absolute_url( $loc, $at );
			if ( Devenzi_Showroom_Store::is_amazon( array( 'url' => $next ) ) ) {
				return array( -1, $next, true );
			}
			$at = $next;
		}
		return array( 0, $at, true ); // Too many redirects.
	}

	/** Path of a link; for network links, the path of the deep link target. */
	private static function target_path( $url ) {
		if ( self::is_network( $url ) ) {
			parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $q );
			foreach ( array( 'ued', 'url', 'murl', 'u', 'destination', 'r', 'deeplink' ) as $k ) {
				if ( ! empty( $q[ $k ] ) && is_string( $q[ $k ] ) && preg_match( '#^https?://#i', $q[ $k ] ) ) {
					return self::path_of( $q[ $k ] );
				}
			}
			return ''; // No deep link means the shop's home page.
		}
		return self::path_of( $url );
	}

	/** Path without slashes and without a lone language part ("de", "en-us"). */
	private static function path_of( $url ) {
		$path = trim( (string) wp_parse_url( $url, PHP_URL_PATH ), '/' );
		return preg_match( '#^[a-z]{2}([-_][a-z]{2})?$#i', $path ) ? '' : $path;
	}

	/** Checks a product's own link; with $now a single failure counts right away. */
	public static function check( $p, $now = false ) {
		return self::check_url( $p, '', (string) $p['url'], $now );
	}

	/** Checks all offer links of a product: offer id => status. */
	public static function check_offers( $p, $now = false ) {
		$out = array();
		foreach ( self::targets( $p ) as $key => $url ) {
			if ( '' !== (string) $key ) {
				$out[ (string) $key ] = self::check_url( $p, (string) $key, $url, $now );
			}
		}
		return $out;
	}

	/** Checks one link: the product's own ($key '') or an offer's. */
	private static function check_url( $p, $key, $url, $now ) {
		$url    = (string) $url;
		$states = self::offer_status( $p['id'] );
		$main   = '' === $key;
		$old    = $main ? self::status( $p['id'] ) : ( isset( $states[ $key ] ) && is_array( $states[ $key ] ) ? $states[ $key ] : array() );
		if ( ! isset( $old['url'] ) || $old['url'] !== $url ) {
			$old = array(); // A changed URL starts a fresh history.
		}
		list( $code, $final, $moved ) = self::fetch( $url );

		$why = 'http';
		if ( -1 === $code ) {
			$state = 'amazon';
		} elseif ( ! $code ) {
			$state = 'gone';
		} elseif ( 404 === $code || 410 === $code ) {
			$state = 'dead';
		} elseif ( $code >= 200 && $code < 300 ) {
			$state = 'ok';
			if ( $moved && self::is_network( $final ) ) {
				// Redirected but still on the network (e.g. Awin's closedMerchant page).
				$state = 'dead';
				$why   = 'network';
			} elseif ( self::is_network( $final ) && preg_match( '#(^|/)(closed|expired|inactive|deactivated|notfound|not-found)[^/]*(/|$)#i', (string) wp_parse_url( $final, PHP_URL_PATH ) ) ) {
				$state = 'dead';
				$why   = 'network';
			} elseif ( $moved && '' === self::path_of( $final ) && '' !== self::target_path( $url ) ) {
				// A deep link redirected to the home page usually means the product is gone.
				$state = 'home';
				$why   = 'home';
			}
		} else {
			$state = 'unsure'; // 401/403/429/5xx: blocked or busy.
		}

		$bad   = in_array( $state, self::BROKEN, true );
		$fails = $bad ? ( isset( $old['raw'] ) && in_array( $old['raw'], self::BROKEN, true ) ? (int) $old['fails'] + 1 : 1 ) : 0;
		// Background checks report a broken link only on the second failure in a row.
		$shown = $bad && ! $now && $fails < 2 ? 'pending' : $state;
		$was   = isset( $old['state'] ) ? $old['state'] : '';
		$s     = array(
			'url'     => $url,
			'state'   => $shown,
			'raw'     => $state,
			'why'     => $why,
			'code'    => max( 0, $code ),
			'final'   => esc_url_raw( $final ),
			'checked' => time(),
			'next'    => time() + ( $bad && 'pending' === $shown ? DAY_IN_SECONDS : self::EVERY ),
			'since'   => $shown === $was && ! empty( $old['since'] ) ? (int) $old['since'] : time(),
			'fails'   => $fails,
		);
		if ( $main ) {
			update_post_meta( (int) $p['id'], self::META, $s );
		} else {
			$states[ $key ] = $s;
		}
		// Drop states of offers the product no longer has.
		$ids = array();
		foreach ( isset( $p['offers'] ) && is_array( $p['offers'] ) ? $p['offers'] : array() as $o ) {
			if ( is_array( $o ) && ! empty( $o['id'] ) ) {
				$ids[ (string) $o['id'] ] = true;
			}
		}
		$keep = array_intersect_key( $states, $ids );
		if ( $keep ) {
			update_post_meta( (int) $p['id'], self::OFFERS, $keep );
		} elseif ( $states ) {
			delete_post_meta( (int) $p['id'], self::OFFERS );
		}
		return $s;
	}

	/** Affiliate network hosts; their links should redirect to a shop. */
	public static function is_network( $url ) {
		$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		return (bool) preg_match( '/(^|\.)(awin1\.com|awin\.com|tradedoubler\.com|webmasterplan\.com|adcell\.de|financeads\.net|belboon\.de|tradetracker\.net|anrdoezrs\.net|dpbolvw\.net|jdoqocy\.com|kqzyfj\.com|tkqlhce\.com|shareasale\.com|sjv\.io|pxf\.io|prf\.hn|linksynergy\.com)$/', $host );
	}

	/**
	 * Replaces $from with $with in every comparison the user may edit and returns an undo token.
	 * Auto-filled shops and direct placements on pages are left alone. The undo copy grows with each
	 * comparison, so a request cut short can still be undone for what it changed.
	 */
	public static function replace( $from, $with ) {
		$from = (int) $from;
		$with = (int) $with;
		// One replace at a time: two at once would save over each other's comparisons.
		$lock = 'devenzi_showroom_replace_lock';
		if ( ! add_option( $lock, time(), '', false ) ) {
			if ( time() - (int) get_option( $lock ) < 2 * MINUTE_IN_SECONDS ) {
				return new WP_Error( 'devenzi_showroom_busy', __( 'Another replacement is running. Try again in a moment.', 'devenzi-product-boxes' ), array( 'status' => 409 ) );
			}
			update_option( $lock, time(), false );
		}
		try {
			return self::replace_all( $from, $with );
		} finally {
			delete_option( $lock );
		}
	}

	private static function replace_all( $from, $with ) {
		$swap = static function ( $ids ) use ( $from, $with ) {
			$out = array();
			foreach ( $ids as $pid ) {
				$pid = (int) $pid === $from ? $with : (int) $pid;
				if ( ! in_array( $pid, $out, true ) ) {
					$out[] = $pid;
				}
			}
			return $out;
		};
		$snap    = array();
		$skipped = 0;
		$token   = wp_generate_password( 16, false );
		$key     = 'devenzi_showroom_undo_' . get_current_user_id() . '_' . $token;
		foreach ( Devenzi_Showroom_Store::list_layouts( -1 ) as $l ) {
			if ( Devenzi_Showroom_Store::fills_itself( $l ) || ! in_array( $from, $l['products'], true ) ) {
				continue;
			}
			// Comparisons of other people stay as they are for authors who may not edit them.
			if ( ! current_user_can( 'edit_post', $l['id'] ) ) {
				++$skipped;
				continue;
			}
			$before        = $l;
			$l['products'] = $swap( $l['products'] );
			if ( $l['highlight'] === $from ) {
				$l['highlight'] = $with;
			}
			if ( isset( $l['buttons'][ $from ] ) ) {
				if ( ! isset( $l['buttons'][ $with ] ) ) {
					$l['buttons'][ $with ] = $l['buttons'][ $from ];
				}
				unset( $l['buttons'][ $from ] );
			}
			foreach ( $l['finder']['questions'] as $qi => $q ) {
				foreach ( $q['answers'] as $ai => $ans ) {
					foreach ( array( 'fit', 'out' ) as $k ) {
						if ( isset( $ans[ $k ] ) && is_array( $ans[ $k ] ) ) {
							$l['finder']['questions'][ $qi ]['answers'][ $ai ][ $k ] = $swap( $ans[ $k ] );
						}
					}
				}
			}
			$saved = Devenzi_Showroom_Store::save_layout( $l, $l['id'] );
			if ( is_array( $saved ) ) {
				unset( $before['modified'] );
				$snap[ $l['id'] ] = array(
					'layout'   => $before,
					'modified' => $saved['modified'],
				);
				set_transient( $key, $snap, 30 * MINUTE_IN_SECONDS );
			}
		}
		return array(
			'token'   => $token,
			'layouts' => count( $snap ),
			'skipped' => $skipped,
		);
	}

	/** Restores the comparisons, skipping any edited since. */
	public static function undo( $token ) {
		$key  = 'devenzi_showroom_undo_' . get_current_user_id() . '_' . preg_replace( '/[^A-Za-z0-9]/', '', (string) $token );
		$snap = get_transient( $key );
		if ( ! is_array( $snap ) ) {
			return false;
		}
		$kept = 0;
		foreach ( $snap as $id => $was ) {
			$now = Devenzi_Showroom_Store::get_layout( $id );
			if ( ! $now ) {
				continue;
			}
			if ( (float) $now['modified'] !== (float) $was['modified'] || ! current_user_can( 'edit_post', $id ) ) {
				++$kept;
				continue;
			}
			Devenzi_Showroom_Store::save_layout( $was['layout'], $id );
		}
		delete_transient( $key );
		return array( 'kept' => $kept );
	}

	/* REST API */

	public static function register_rest() {
		$can = array( 'Devenzi_Showroom_Rest', 'can_edit' );
		register_rest_route(
			Devenzi_Showroom_Rest::NS,
			'/products/(?P<id>\d+)/check',
			array(
				'methods'             => 'POST',
				'callback'            => static function ( WP_REST_Request $req ) {
					$p = Devenzi_Showroom_Store::get_product( (int) $req['id'] );
					if ( ! $p ) {
						return new WP_Error( 'devenzi_showroom_not_found', __( 'Product not found.', 'devenzi-product-boxes' ), array( 'status' => 404 ) );
					}
					if ( ! self::targets( $p ) ) {
						return new WP_Error( 'devenzi_showroom_link', __( 'This link is not checked.', 'devenzi-product-boxes' ), array( 'status' => 400 ) );
					}
					// Amazon links are not fetched, so their stored state is returned.
					$main = self::checkable( $p ) ? self::check( $p, true ) : self::status( $p['id'] );
					return $main + array( 'offers' => (object) self::check_offers( $p, true ) );
				},
				'permission_callback' => array( 'Devenzi_Showroom_Rest', 'can_edit_item' ),
			)
		);
		// "Check all now" works in small batches; the client repeats until none are left.
		register_rest_route(
			Devenzi_Showroom_Rest::NS,
			'/links/check',
			array(
				'methods'             => 'POST',
				'callback'            => static function () {
					// Short calls so proxies do not time out.
					list( $done, $left, $offers ) = self::run( 6, 15, true );
					return array(
						'checked' => (object) $done,
						'offers'  => (object) array_map(
							static function ( $s ) {
								return (object) $s;
							},
							$offers
						),
						'left'    => $left,
					);
				},
				'permission_callback' => array( 'Devenzi_Showroom_Rest', 'can_manage_library' ),
			)
		);
		register_rest_route(
			Devenzi_Showroom_Rest::NS,
			'/products/(?P<id>\d+)/replace',
			array(
				'methods'             => 'POST',
				'callback'            => static function ( WP_REST_Request $req ) {
					$from = (int) $req['id'];
					$with = (int) $req['with'];
					if ( ! Devenzi_Showroom_Store::get_product( $with ) || $from === $with ) {
						return new WP_Error( 'devenzi_showroom_replace', __( 'Choose another product.', 'devenzi-product-boxes' ), array( 'status' => 400 ) );
					}
					$r = self::replace( $from, $with );
					return is_wp_error( $r ) ? $r : $r + array( 'usage' => (object) Devenzi_Showroom_Store::product_usage() );
				},
				'permission_callback' => array( 'Devenzi_Showroom_Rest', 'can_edit_item' ),
			)
		);
		register_rest_route(
			Devenzi_Showroom_Rest::NS,
			'/products/replace-undo',
			array(
				'methods'             => 'POST',
				'callback'            => static function ( WP_REST_Request $req ) {
					$r = self::undo( $req['token'] );
					return $r ? $r + array( 'usage' => (object) Devenzi_Showroom_Store::product_usage() ) : new WP_Error( 'devenzi_showroom_undo', __( 'This can no longer be undone.', 'devenzi-product-boxes' ), array( 'status' => 410 ) );
				},
				// The token belongs to the user who replaced; undo checks each comparison again.
				'permission_callback' => array( 'Devenzi_Showroom_Rest', 'can_edit' ),
			)
		);
	}
}

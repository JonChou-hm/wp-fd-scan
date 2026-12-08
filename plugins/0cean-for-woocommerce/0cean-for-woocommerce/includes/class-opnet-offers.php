<?php
/**
 * The store's own answering address: an agent's request comes in, the store's offers go out.
 *
 *   POST /wp-json/open-network/v1/offers
 *   {"request": "dark roast whole bean coffee", "store": "your-store.com", "country": "US", "currency": "USD", "limit": 10}
 *   → {"offers": [{"title", "price", "currency", "in_stock", "url", "image", "description", "checkout_url",
 *                  "issued", "expires", "signature"}]}
 *
 * The answer is live: today's price and stock. When the store signs, each offer carries the store's own signature of
 * the offer's document (docs/DEALS.md of the network): the store's firm word on the price until "expires".
 *
 * @package Open_Network_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

final class Opnet_Offers {

	/** How long a signed offer holds. */
	const VALID_MINUTES = 30;

	/** The most offers in one answer. */
	const MAX_OFFERS = 10;

	/** Requests one caller may send in one minute (Opnet_Limit). */
	const PER_MINUTE = 60;

	/** The object cache's group for answers. */
	const CACHE = 'opnet_answers';

	/** The longest signing may take in one answer, seconds. Offers past it leave unsigned. */
	const SIGN_SECONDS = 1.5;

	/** Words that say nothing about the product. */
	const STOP = array( 'the', 'and', 'for', 'with', 'without', 'under', 'over', 'below', 'above', 'less', 'more', 'than', 'from', 'best', 'good', 'cheap', 'buy', 'new', 'usd', 'eur', 'gbp', 'that', 'this', 'are', 'you', 'can', 'want', 'need', 'looking', 'some', 'any' );

	public static function routes() {
		register_rest_route(
			OPNET_REST,
			'/offers',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'answer' ),
				// Public on purpose: any agent may ask, as any shopper may search, and the answer holds only the public products' public data.
				'permission_callback' => '__return_true',
				// WordPress checks these before the callback. The request is not sanitized: it is signed exactly as it came.
				'args'                => array(
					'request'  => array(
						'type'      => 'string',
						'required'  => true,
						'minLength' => 1,
						'maxLength' => 500,
					),
					'store'    => array(
						'type'      => 'string',
						'maxLength' => 253,
					),
					'country'  => array(
						'type' => 'string',
					),
					'currency' => array(
						'type' => 'string',
					),
					'limit'    => array(
						'type'    => 'integer',
						'minimum' => 1,
						'maximum' => self::MAX_OFFERS,
					),
					'trial'    => array(
						'type' => 'boolean',
					),
				),
			)
		);
	}

	/**
	 * @param WP_REST_Request $req The agent's request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function answer( WP_REST_Request $req ) {
		$s = Opnet_Settings::get();
		if ( ! $s['listed'] || ! $s['categories'] ) {
			return new WP_Error( 'opnet_not_listed', 'This store is not in the network.', array( 'status' => 404 ) );
		}
		// Before any work and before anything is written: a caller that has used up its minute waits for the next one.
		if ( Opnet_Limit::reached( 'offers', self::PER_MINUTE ) ) {
			return new WP_Error( 'opnet_slow', 'Too many requests in this minute. Ask again in a minute.', array( 'status' => 429 ) );
		}
		$body    = $req->get_json_params();
		$request = is_array( $body ) && isset( $body['request'] ) && is_string( $body['request'] ) ? $body['request'] : '';
		if ( '' === trim( $request ) || strlen( $request ) > 500 ) {
			return new WP_Error( 'opnet_request', 'Send {"request": "what the buyer is looking for"}, at most 500 characters.', array( 'status' => 400 ) );
		}
		$limit = isset( $body['limit'] ) && is_numeric( $body['limit'] ) ? (int) $body['limit'] : self::MAX_OFFERS;
		$limit = min( self::MAX_OFFERS, max( 1, $limit ) );

		// The store signs for its own domain only: the name the network knows it by must be this store's.
		$store = Opnet_Settings::domain();
		$named = isset( $body['store'] ) && is_string( $body['store'] ) ? strtolower( $body['store'] ) : $store;
		$sign  = $s['sign'] && $named === $store;

		// The network's own trial request, sent each time it reads the join file, is answered and not counted.
		$trial = ! empty( $body['trial'] );

		// A store that is not open to buyers yet answers, and has nothing to offer.
		if ( ! Opnet_Settings::open() ) {
			return new WP_REST_Response( array( 'offers' => array() ), 200 );
		}

		// A buyer in a country the store does not sell to gets no offers: what the store shows there is nothing.
		$country = isset( $body['country'] ) && is_string( $body['country'] ) ? strtoupper( $body['country'] ) : '';
		if ( preg_match( '/^[A-Z]{2}$/', $country ) && ! isset( WC()->countries->get_allowed_countries()[ $country ] ) ) {
			if ( ! $trial ) {
				Opnet_Settings::count( 'asked' );
			}
			return new WP_REST_Response( array( 'offers' => array() ), 200 );
		}

		$key    = md5( $request . '|' . $limit . '|' . ( $sign ? 1 : 0 ) . '|' . $country );
		$offers = self::remembered( $key );
		if ( null === $offers ) {
			$offers = self::find( $request, $limit );
			if ( $sign ) {
				$offers = self::signed( $offers, $store, $request );
			}
			self::remember( $key, $offers );
		}
		if ( ! $trial ) {
			Opnet_Settings::count( 'asked' );
		}

		$res = new WP_REST_Response( array( 'offers' => $offers ), 200 );
		$res->header( 'Cache-Control', 'no-store' );
		return $res;
	}

	/**
	 * The answer to the same request, when it was given within the last minute and the site has a persistent object
	 * cache. Such a cache holds answers in memory and lets them go by itself. A site without one keeps no answers:
	 * nothing is written to the database for a search, so searches cannot fill it.
	 *
	 * @param string $key The request's name in the cache.
	 * @return array[]|null
	 */
	private static function remembered( $key ) {
		if ( ! wp_using_ext_object_cache() ) {
			return null;
		}
		$offers = wp_cache_get( $key, self::CACHE );
		return is_array( $offers ) ? $offers : null;
	}

	/**
	 * @param string  $key    The request's name in the cache.
	 * @param array[] $offers The answer.
	 */
	private static function remember( $key, array $offers ) {
		if ( wp_using_ext_object_cache() ) {
			wp_cache_set( $key, $offers, self::CACHE, MINUTE_IN_SECONDS );
		}
	}

	/**
	 * @param string $text Any text.
	 */
	private static function lower( $text ) {
		return function_exists( 'mb_strtolower' ) ? mb_strtolower( $text, 'UTF-8' ) : strtolower( $text );
	}

	/**
	 * The words of a request that name the product: no prices, no filler, at most six.
	 *
	 * @param string $request The buyer's words.
	 * @return string[]
	 */
	public static function words( $request ) {
		$text  = self::lower( $request );
		$text  = preg_replace( '/[$€£¥]\s?\d[\d.,]*|\b\d[\d.,]*\s?(?:usd|eur|gbp|dollars?|euros?|pounds?)\b/u', ' ', $text );
		$parts = preg_split( '/[^\p{L}\p{N}]+/u', (string) $text, -1, PREG_SPLIT_NO_EMPTY );
		$words = array();
		foreach ( (array) $parts as $word ) {
			if ( strlen( $word ) < 3 || ctype_digit( $word ) || in_array( $word, self::STOP, true ) ) {
				continue;
			}
			$words[ $word ] = true;
		}
		return array_slice( array_map( 'strval', array_keys( $words ) ), 0, 6 );
	}

	/**
	 * A product's name as plain text.
	 *
	 * @param string $name The name as stored.
	 */
	private static function plain( $name ) {
		$text = wp_strip_all_tags( html_entity_decode( (string) $name, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
		return trim( (string) preg_replace( '/[\x00-\x1F\x7F\s]+/u', ' ', wp_check_invalid_utf8( $text, true ) ) );
	}

	/**
	 * The store's products that fit a request, best first.
	 *
	 * Each word of the request is searched by itself, so a long request still finds the product. A word in the
	 * product's name counts twice, a word found elsewhere once. Then in stock, then the lower price. The network
	 * places the offers again by its own open formula; this order only decides which ones are sent.
	 *
	 * @param string $request The buyer's words.
	 * @param int    $limit   The most offers to return.
	 * @return array[]
	 */
	public static function find( $request, $limit ) {
		$score = array();
		foreach ( self::words( $request ) as $word ) {
			// "candles" also finds "candle".
			$stem = strlen( $word ) > 3 && 's' === substr( $word, -1 ) && 'ss' !== substr( $word, -2 ) ? substr( $word, 0, -1 ) : $word;
			$ids  = get_posts(
				array(
					'post_type'      => 'product',
					'post_status'    => 'publish',
					'has_password'   => false,
					's'              => $stem,
					'fields'         => 'ids',
					'posts_per_page' => 60,
					'no_found_rows'  => true,
				)
			);
			foreach ( $ids as $id ) {
				$in_name      = false !== strpos( self::lower( self::plain( get_the_title( $id ) ) ), $stem );
				$score[ $id ] = ( $score[ $id ] ?? 0 ) + ( $in_name ? 2 : 1 );
			}
		}
		arsort( $score );

		$offers = array();
		foreach ( array_slice( array_keys( $score ), 0, 40 ) as $id ) {
			$offer = self::offer( wc_get_product( $id ) );
			if ( $offer ) {
				$offer['_score'] = $score[ $id ];
				$offers[]        = $offer;
			}
		}
		usort(
			$offers,
			static function ( $a, $b ) {
				if ( $a['_score'] !== $b['_score'] ) {
					return $b['_score'] <=> $a['_score'];
				}
				if ( $a['in_stock'] !== $b['in_stock'] ) {
					return $a['in_stock'] ? -1 : 1;
				}
				return $a['price'] <=> $b['price'];
			}
		);
		$offers = array_slice( $offers, 0, $limit );
		foreach ( $offers as &$offer ) {
			unset( $offer['_score'] );
		}
		unset( $offer );
		return $offers;
	}

	/**
	 * One product as an offer, or null when it is not for sale to everyone.
	 *
	 * @param WC_Product|false|null $product The product.
	 * @return array|null
	 */
	public static function offer( $product ) {
		if ( ! $product instanceof WC_Product || ! $product->is_visible() || '' === (string) $product->get_price() ) {
			return null;
		}
		// The price the buyer sees in the store, with or without tax as the store shows it.
		$price = round( (float) wc_get_price_to_display( $product ), min( 6, max( 0, (int) wc_get_price_decimals() ) ) );
		$title = self::plain( $product->get_name() );
		$url   = get_permalink( $product->get_id() );
		if ( $price <= 0 || '' === $title || ! $url ) {
			return null;
		}
		$offer = array(
			'title'    => $title,
			'price'    => $price,
			'currency' => strtoupper( get_woocommerce_currency() ),
			'in_stock' => (bool) $product->is_in_stock(),
			'url'      => $url,
		);
		$image = $product->get_image_id() ? wp_get_attachment_image_url( $product->get_image_id(), 'woocommerce_single' ) : '';
		if ( $image ) {
			$offer['image'] = $image;
		}
		$about = self::plain( $product->get_short_description() ? $product->get_short_description() : $product->get_description() );
		if ( '' !== $about ) {
			$offer['description'] = function_exists( 'mb_substr' ) ? mb_substr( $about, 0, 300 ) : substr( $about, 0, 300 );
		}
		// A product with nothing to choose goes straight to the store's checkout.
		if ( $product->is_type( 'simple' ) && $product->is_purchasable() && $product->is_in_stock() ) {
			$offer['checkout_url'] = add_query_arg( 'add-to-cart', $product->get_id(), wc_get_checkout_url() );
		}
		return $offer;
	}

	/**
	 * The offer's document: the fields that are signed, as the network rebuilds them from the answer.
	 *
	 * @param array  $offer   An offer as it is sent.
	 * @param string $store   The store's domain.
	 * @param string $request The request, exactly as it came.
	 * @param string $issued  ISO time.
	 * @param string $expires ISO time.
	 * @return array
	 */
	public static function document( array $offer, $store, $request, $issued, $expires ) {
		return array(
			'v'        => 1,
			'type'     => 'offer',
			'store'    => $store,
			'title'    => $offer['title'],
			'price'    => $offer['price'],
			'currency' => $offer['currency'],
			'in_stock' => $offer['in_stock'],
			'url'      => $offer['url'],
			'request'  => $request,
			'issued'   => $issued,
			'expires'  => $expires,
		);
	}

	/**
	 * @param array[] $offers  The offers.
	 * @param string  $store   The store's domain.
	 * @param string  $request The request, exactly as it came.
	 * @return array[]
	 */
	private static function signed( array $offers, $store, $request ) {
		if ( ! Opnet_Sign::keys( true ) ) {
			return $offers;
		}
		$started = microtime( true );
		$issued  = gmdate( 'Y-m-d\TH:i:s\Z' );
		$expires = gmdate( 'Y-m-d\TH:i:s\Z', time() + self::VALID_MINUTES * MINUTE_IN_SECONDS );
		foreach ( $offers as &$offer ) {
			if ( microtime( true ) - $started > self::SIGN_SECONDS ) {
				break;
			}
			$signature = Opnet_Sign::sign( self::document( $offer, $store, $request, $issued, $expires ) );
			if ( '' === $signature ) {
				break;
			}
			$offer['issued']    = $issued;
			$offer['expires']   = $expires;
			$offer['signature'] = $signature;
		}
		unset( $offer );
		return $offers;
	}
}

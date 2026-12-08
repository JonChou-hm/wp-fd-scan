<?php
/**
 * Products and layouts: reading, writing, defaults and sanitizing.
 *
 * Both are stored as JSON in post_content of their own post type, so they
 * survive exports and need no custom tables.
 *
 * @package Showroom
 */

defined( 'ABSPATH' ) || exit;

class Devenzi_Showroom_Store {

	const PRODUCT = 'devenzi_sr_product';

	/**
	 * Users without unfiltered_html get post_content run through kses, which would break
	 * the JSON. These flags leave no <, >, &, ' or " for it.
	 */
	const JSON_SAFE = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
	const LAYOUT  = 'devenzi_sr_layout';

	const FORMATS = array( 'table', 'cards', 'carousel', 'podium', 'box', 'shop' );
	/** Filters visitors of a shop can use. */
	const SHOP_FILTERS = array( 'search', 'sort', 'category', 'shop', 'price', 'rating', 'badge' );
	const PRESETS = array( 'clean', 'bold', 'soft' );
	const COLUMNS = array( 'rank', 'image', 'product', 'rating', 'features', 'proscons', 'price', 'button' );
	/** The index of what each post shows (see page_index()). */
	const PAGE_INDEX = 'devenzi_showroom_page_index';
	/** Post states whose content counts as placed; keep in sync with the SQL in scan(). */
	const PAGE_STATES = array( 'publish', 'draft', 'pending', 'future', 'private' );

	/* Products */

	public static function product_defaults() {
		return array(
			'title'     => '',
			'subtitle'  => '',
			'image'     => '',
			'images'    => array(),
			'price'     => '',
			'old_price' => '',
			'currency'  => Devenzi_Showroom_Settings::get( 'currency' ),
			'rating'    => 0,
			'reviews'   => 0,
			'badge'     => '',
			'features'  => array(),
			'pros'      => array(),
			'cons'      => array(),
			'url'       => '',
			'asin'      => '',
			'updated'   => 0,
			// When the price was last set or confirmed; other edits must not make it look fresh.
			'price_checked' => 0,
			'source'    => 'manual',
			// Shop category, and the shop name for links through an affiliate network's own domain.
			'category'  => '',
			'shop'      => '',
			// Further shops with their own link and price ("Also at"), see offer_list().
			'offers'    => array(),
			// Feed fields (Devenzi_Showroom_Feed, the feeds are Pro): EAN for matching, the linked item { f, k }, its stock
			// ('', in, out, gone) and whether the price came from the feed.
			'ean'       => '',
			'feed'      => null,
			'stock'     => '',
			'feed_price' => false,
		);
	}

	public static function sanitize_product( $data ) {
		// Checked before merging the defaults, which always add a list.
		$has_list = is_array( $data ) && isset( $data['images'] ) && is_array( $data['images'] );
		$d        = wp_parse_args( is_array( $data ) ? $data : array(), self::product_defaults() );
		$out = array(
			'title'     => sanitize_text_field( $d['title'] ),
			'subtitle'  => self::rich_text( $d['subtitle'] ),
			'image'     => '', // set below: always the first of the images
			'images'    => self::image_list( $d, $has_list ),
			'price'     => self::money( $d['price'] ),
			'old_price' => self::money( $d['old_price'] ),
			'currency'  => preg_match( '/^[A-Z]{3}$/', (string) $d['currency'] ) ? $d['currency'] : Devenzi_Showroom_Settings::get( 'currency' ),
			'rating'    => max( 0, min( 5, round( (float) $d['rating'] * 2 ) / 2 ) ),
			'reviews'   => max( 0, (int) $d['reviews'] ),
			'badge'     => sanitize_text_field( $d['badge'] ),
			'features'  => self::text_list( $d['features'] ),
			'pros'      => self::text_list( $d['pros'] ),
			'cons'      => self::text_list( $d['cons'] ),
			'url'       => esc_url_raw( $d['url'] ),
			'asin'      => strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', (string) $d['asin'] ) ),
			'updated'   => time(),
			'price_checked' => max( 0, (int) $d['price_checked'] ), // settled in save_product()
			'source'    => in_array( $d['source'], array( 'manual', 'amazon' ), true ) ? $d['source'] : 'manual',
			'category'  => self::short_text( $d['category'], 60 ),
			'shop'      => self::short_text( $d['shop'], 40 ),
			'offers'    => array(), // set below: needs the main link
			'ean'       => Devenzi_Showroom_Feed::ean( is_scalar( $d['ean'] ) ? $d['ean'] : '' ),
			'feed'      => Devenzi_Showroom_Feed::ref( $d['feed'] ),
			'stock'     => '',
		);
		$out['image']  = $out['images'] ? $out['images'][0] : '';
		$out['offers'] = self::offer_list( $d['offers'], $out['url'] );
		// Amazon prices may only come from its API, never from a feed.
		if ( $out['feed'] && self::is_amazon( $out ) ) {
			$out['feed'] = null;
		}
		$out['stock']      = $out['feed'] ? self::stock_of( $d['stock'] ) : '';
		$out['feed_price'] = $out['feed'] && ! empty( $d['feed_price'] ) && '' !== $out['price'];
		return $out;
	}

	/** Availability of a linked entry: '' unknown, 'in', 'out', 'gone' (no longer in the feed). */
	private static function stock_of( $v ) {
		return is_string( $v ) && in_array( $v, array( 'in', 'out', 'gone' ), true ) ? $v : '';
	}

	private static function short_text( $v, $max ) {
		$v = trim( sanitize_text_field( (string) $v ) );
		return function_exists( 'mb_substr' ) ? mb_substr( $v, 0, $max ) : substr( $v, 0, $max );
	}

	const MAX_IMAGES = 12;

	/** Unique, valid image URLs (at most MAX_IMAGES): the list if sent, else the single image of older clients. */
	private static function image_list( $d, $has_list ) {
		$list = $has_list ? $d['images'] : array( $d['image'] );
		$list = array_values( array_unique( array_filter( array_map( 'esc_url_raw', array_map( 'strval', $list ) ) ) ) );
		return array_slice( $list, 0, self::MAX_IMAGES );
	}

	const MAX_OFFERS = 5;

	/**
	 * Further shops: { id, shop, url, price, checked, feed, stock, feed_price } each. Entries
	 * without a link or repeating one are dropped, and Amazon links never keep a price.
	 * Invalid or repeated ids are replaced deterministically (see finder_id()).
	 */
	private static function offer_list( $list, $main ) {
		$out  = array();
		$urls = array();
		$ids  = array();
		foreach ( is_array( $list ) ? array_values( $list ) : array() as $o ) {
			if ( count( $out ) >= self::MAX_OFFERS ) {
				break;
			}
			if ( ! is_array( $o ) ) {
				continue;
			}
			$url = esc_url_raw( isset( $o['url'] ) && is_scalar( $o['url'] ) ? trim( (string) $o['url'] ) : '', array( 'http', 'https' ) );
			if ( '' === $url || $url === $main || isset( $urls[ $url ] ) ) {
				continue;
			}
			$urls[ $url ] = true;
			$id           = isset( $o['id'] ) && is_scalar( $o['id'] ) ? strtolower( (string) $o['id'] ) : '';
			if ( ! preg_match( '/^[a-z0-9]{4,12}$/', $id ) || isset( $ids[ $id ] ) ) {
				$base = substr( md5( $url ), 0, 8 );
				$id   = $base;
				for ( $n = 2; isset( $ids[ $id ] ); $n++ ) {
					$id = $base . $n;
				}
			}
			$ids[ $id ] = true;
			$amazon     = self::is_amazon(
				array(
					'url'  => $url,
					'asin' => '',
				)
			);
			// Feed links only in valid form, never for Amazon.
			$feed       = $amazon ? null : Devenzi_Showroom_Feed::ref( isset( $o['feed'] ) ? $o['feed'] : null );
			$price      = $amazon ? '' : self::money( isset( $o['price'] ) && is_scalar( $o['price'] ) ? $o['price'] : '' );
			$out[]      = array(
				'id'         => $id,
				'shop'       => self::short_text( isset( $o['shop'] ) && is_scalar( $o['shop'] ) ? $o['shop'] : '', 40 ),
				'url'        => $url,
				'price'      => $price,
				'checked'    => 0,
				'feed'       => $feed,
				'stock'      => $feed ? self::stock_of( isset( $o['stock'] ) ? $o['stock'] : '' ) : '',
				'feed_price' => $feed && ! empty( $o['feed_price'] ) && '' !== $price,
			);
		}
		return $out;
	}

	public static function get_product( $id ) {
		$post = get_post( (int) $id );
		if ( ! $post || self::PRODUCT !== $post->post_type || 'trash' === $post->post_status ) {
			return null;
		}
		$data       = json_decode( $post->post_content, true );
		$data       = wp_parse_args( is_array( $data ) ? $data : array(), self::product_defaults() );
		// Products saved before the gallery only know one image.
		if ( ! $data['images'] && $data['image'] ) {
			$data['images'] = array( $data['image'] );
		}
		// Older products without a price date: the last change is the best guess.
		if ( ! $data['price_checked'] ) {
			$data['price_checked'] = (int) $data['updated'];
		}
		$data['id']      = $post->ID;
		$data['created'] = (int) get_post_time( 'U', true, $post );
		return $data;
	}

	/** Products in the given order; unknown ids are skipped. */
	public static function get_products( $ids = null ) {
		if ( null === $ids ) {
			// Whole posts in one query (fills the post cache), not one query per product.
			$ids = wp_list_pluck(
				get_posts(
					array(
						'post_type'              => self::PRODUCT,
						'post_status'            => 'publish',
						'posts_per_page'         => -1,
						'orderby'                => 'title',
						'order'                  => 'ASC',
						'no_found_rows'          => true,
						'update_post_meta_cache' => false,
						'update_post_term_cache' => false,
					)
				),
				'ID'
			);
		} else {
			_prime_post_caches( array_map( 'intval', (array) $ids ), false, false );
		}
		$out = array();
		foreach ( (array) $ids as $id ) {
			$p = self::get_product( $id );
			if ( $p ) {
				$out[] = $p;
			}
		}
		return $out;
	}

	/** Whether the product links to Amazon: its own link decides, the ASIN counts only without one. */
	public static function is_amazon( $p ) {
		$url = isset( $p['url'] ) ? (string) $p['url'] : '';
		if ( '' === $url ) {
			return ! empty( $p['asin'] );
		}
		$host = (string) wp_parse_url( $url, PHP_URL_HOST );
		return (bool) preg_match( '/(^|\.)(amazon\.(?:com?\.)?[a-z]{2,3}|amzn\.[a-z]+)$|^a\.co$/i', $host );
	}

	/** The ASIN of an Amazon product link; '' otherwise, including short links, which are never followed. */
	public static function asin_from_url( $url ) {
		$url = (string) $url;
		if ( '' === $url || ! self::is_amazon(
			array(
				'url'  => $url,
				'asin' => '',
			)
		) ) {
			return '';
		}
		$path = (string) wp_parse_url( $url, PHP_URL_PATH );
		return preg_match( '#/(?:dp|gp/product|gp/aw/d|exec/obidos/asin)/([A-Z0-9]{10})(?![A-Z0-9])#i', $path, $m ) ? strtoupper( $m[1] ) : '';
	}

	/**
	 * A link without tracking, scheme, "www." and trailing slash, so links to the same page get
	 * the same key. Mirrors sameLink() in src/studio/PasteImport.js.
	 */
	/** Link shorteners, whose codes are case-sensitive; keep in sync with SHORT in src/studio/PasteImport.js. */
	const SHORT = '/^(amzn\.[a-z]+|a\.co|bit\.ly|tinyurl\.com|t\.co|ow\.ly|buff\.ly|rebrand\.ly|is\.gd|cutt\.ly|shorturl\.at|rb\.gy|tiny\.cc|s\.id|lnkd\.in|goo\.gl|t\.ly)$/';

	public static function link_key( $url ) {
		// Links from post content still carry their entities ("&amp;").
		$url   = trim( html_entity_decode( (string) $url, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || empty( $parts['host'] ) ) {
			return self::fold( $url );
		}
		$host = preg_replace( '/^www\./', '', strtolower( $parts['host'] ) );
		$path = isset( $parts['path'] ) ? rtrim( $parts['path'], '/' ) : '';
		// Short links tell products apart by case (amzn.to/3AbC is not amzn.to/3abc).
		$path = preg_match( self::SHORT, $host ) ? $path : strtolower( $path );
		$keep = array();
		foreach ( isset( $parts['query'] ) ? explode( '&', $parts['query'] ) : array() as $pair ) {
			$name = urldecode( (string) strstr( $pair . '=', '=', true ) );
			if ( '' === $pair || preg_match( '/^(utm_|ref$|ref_|fbclid|gclid|tag$|campaign|aff|source$|srsltid)/i', $name ) ) {
				continue;
			}
			$keep[] = $pair;
		}
		return $host . $path . ( $keep ? '?' . implode( '&', $keep ) : '' );
	}

	/** Library products by ASIN and by link key (main link and further shops); the first product wins. */
	public static function known_map( $products = null ) {
		$asin = array();
		$link = array();
		foreach ( null === $products ? self::get_products() : $products as $p ) {
			$id   = (int) $p['id'];
			$urls = array( (string) $p['url'] );
			foreach ( isset( $p['offers'] ) && is_array( $p['offers'] ) ? $p['offers'] : array() as $o ) {
				if ( is_array( $o ) && ! empty( $o['url'] ) ) {
					$urls[] = (string) $o['url'];
				}
			}
			$own = '' !== (string) $p['asin'] ? strtoupper( $p['asin'] ) : self::asin_from_url( $p['url'] );
			if ( '' !== $own && ! isset( $asin[ $own ] ) ) {
				$asin[ $own ] = $id;
			}
			foreach ( array_filter( $urls ) as $url ) {
				$key = self::link_key( $url );
				if ( ! isset( $link[ $key ] ) ) {
					$link[ $key ] = $id;
				}
				$a = self::asin_from_url( $url );
				if ( '' !== $a && ! isset( $asin[ $a ] ) ) {
					$asin[ $a ] = $id; // a further shop at Amazon
				}
			}
		}
		return array(
			'asin' => $asin,
			'link' => $link,
		);
	}

	/**
	 * A product name from a listing title or link text: the part before the first separator,
	 * at most 60 characters. Amazon's listing text itself is not copied.
	 */
	public static function product_name( $title ) {
		$t = trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( html_entity_decode( (string) $title, ENT_QUOTES, 'UTF-8' ) ) ) );
		$p = preg_split( '/\s[-–—|:]\s|,\s|\s\(|\s\[/u', $t, 2 );
		if ( isset( $p[0] ) && mb_strlen( trim( $p[0] ) ) >= 3 ) {
			$t = trim( $p[0] );
		}
		if ( mb_strlen( $t ) > 60 ) {
			$t   = mb_substr( $t, 0, 60 );
			$cut = strrpos( $t, ' ' ); // a space is one byte: cutting there keeps the UTF-8 whole
			$t   = false !== $cut ? substr( $t, 0, $cut ) : $t;
		}
		return $t;
	}

	/**
	 * Amazon only allows its prices on other sites when they come from its API (Creators API),
	 * so a hand-typed Amazon price stays hidden until synced data arrives.
	 */
	public static function price_hidden( $p ) {
		/**
		 * Filters whether a product has fresh price data from Amazon's interface.
		 *
		 * @param bool  $live Whether fresh data is there (none before the sync exists).
		 * @param array $p    The product.
		 */
		return self::is_amazon( $p ) && ! apply_filters( 'devenzi_showroom_amazon_live', false, $p );
	}

	/** A shop that finds its products by itself (all, or by category) instead of a chosen list. */
	public static function fills_itself( $layout ) {
		return 'shop' === $layout['format'] && in_array( $layout['options']['shopSource'], array( 'all', 'cat' ), true );
	}

	/** Product id => category, for every product (once per request). */
	private static $categories = null;

	private static function category_map() {
		if ( null === self::$categories ) {
			self::$categories = array();
			foreach ( self::get_products() as $p ) {
				self::$categories[ (int) $p['id'] ] = $p['category'];
			}
		}
		return self::$categories;
	}

	public static function category_name( $v ) {
		return self::short_text( $v, 60 );
	}

	/** The products a self-filling shop shows (sorted by name); null for chosen lists. */
	public static function auto_ids( $layout ) {
		if ( ! self::fills_itself( $layout ) ) {
			return null;
		}
		if ( 'all' === $layout['options']['shopSource'] ) {
			// Ids only, sorted like get_products().
			return array_map(
				'intval',
				get_posts(
					array(
						'post_type'      => self::PRODUCT,
						'post_status'    => 'publish',
						'posts_per_page' => -1,
						'orderby'        => 'title',
						'order'          => 'ASC',
						'fields'         => 'ids',
						'no_found_rows'  => true,
					)
				)
			);
		}
		$want = array_map( array( __CLASS__, 'fold' ), $layout['options']['shopCats'] );
		return array_keys(
			array_filter(
				self::category_map(),
				static function ( $c ) use ( $want ) {
					return '' !== $c && in_array( self::fold( $c ), $want, true );
				}
			)
		);
	}

	/** Multibyte-safe lower case for comparing names, like toLowerCase() in the studio. */
	public static function fold( $s ) {
		return function_exists( 'mb_strtolower' ) ? mb_strtolower( (string) $s, 'UTF-8' ) : strtolower( (string) $s );
	}

	/** All categories in use, sorted. */
	public static function categories() {
		$all = array_unique( array_filter( array_values( self::category_map() ) ) );
		natcasesort( $all );
		return array_values( $all );
	}

	/** A comparison whose products come from an Amazon search (Devenzi_Showroom_Live), not from the library. */
	public static function is_live_list( $layout ) {
		$o = isset( $layout['options'] ) ? $layout['options'] : array();
		return isset( $o['source'], $o['amazon']['keywords'], $o['amazon']['node'] ) && 'amazon' === $o['source'] && '' !== trim( $o['amazon']['keywords'] . $o['amazon']['node'] );
	}

	/** How many products a comparison shows. */
	public static function shown_count( $layout ) {
		if ( self::is_live_list( $layout ) ) {
			$status = Devenzi_Showroom_Live::status( $layout['options']['amazon'] );
			return $status['count'];
		}
		$auto = self::auto_ids( $layout );
		return null === $auto ? self::live_count( $layout['products'] ) : count( $auto );
	}

	/** The shop a product's link leads to, as visitors know it: "Amazon" or the domain. */
	public static function shop_of( $p ) {
		if ( self::is_amazon( $p ) ) {
			return 'Amazon';
		}
		$url = isset( $p['url'] ) ? (string) $p['url'] : '';
		if ( '' === $url ) {
			return '';
		}
		return self::shop_name( $url, empty( $p['shop'] ) ? '' : (string) $p['shop'] );
	}

	/** A shop other than Amazon: the name typed in, else the domain without "www.". */
	private static function shop_name( $url, $typed ) {
		if ( '' !== $typed ) {
			return $typed;
		}
		$host = (string) wp_parse_url( $url, PHP_URL_HOST );
		return preg_replace( '/^www\./i', '', strtolower( $host ) );
	}

	/**
	 * Further shops to show ("Also at") with 'name' and 'amazon' added. Skips the main link's shop
	 * and feed-linked shops out of stock; prices of stale feeds are hidden. Cheapest first.
	 */
	public static function offers_of( $p ) {
		$main = self::fold( self::shop_of( $p ) );
		$list = array();
		foreach ( isset( $p['offers'] ) && is_array( $p['offers'] ) ? $p['offers'] : array() as $o ) {
			if ( ! is_array( $o ) || empty( $o['url'] ) ) {
				continue;
			}
			$o           = wp_parse_args(
				$o,
				array(
					'id'         => '',
					'shop'       => '',
					'url'        => '',
					'price'      => '',
					'checked'    => 0,
					'feed'       => null,
					'stock'      => '',
					'feed_price' => false,
				)
			);
			$ref = Devenzi_Showroom_Feed::live_ref( $o['feed'] ); // a removed feed: no link, the last price stays
			if ( $ref && in_array( $o['stock'], array( 'out', 'gone' ), true ) ) {
				continue;
			}
			if ( $ref && ! empty( $o['feed_price'] ) && '' !== (string) $o['price'] ) {
				if ( Devenzi_Showroom_Feed::stale( $ref['f'] ) ) {
					$o['price']   = '';
					$o['checked'] = 0;
				} else {
					$o['checked'] = max( (int) $o['checked'], Devenzi_Showroom_Feed::confirmed( $ref['f'] ) );
				}
			}
			$o['amazon'] = self::is_amazon(
				array(
					'url'  => (string) $o['url'],
					'asin' => '',
				)
			);
			$o['name']   = $o['amazon'] ? 'Amazon' : self::shop_name( (string) $o['url'], (string) $o['shop'] );
			if ( $o['amazon'] ) {
				$o['price'] = ''; // Never an Amazon price without the API.
			}
			if ( '' !== $main && self::fold( $o['name'] ) === $main ) {
				continue;
			}
			$list[] = array( '' === (string) $o['price'] ? 1 : 0, (float) $o['price'], count( $list ), $o );
		}
		// The position decides ties: usort is not stable before PHP 8.
		usort(
			$list,
			static function ( $a, $b ) {
				if ( $a[0] !== $b[0] ) {
					return $a[0] - $b[0];
				}
				return $a[1] !== $b[1] ? ( $a[1] < $b[1] ? -1 : 1 ) : $a[2] - $b[2];
			}
		);
		return wp_list_pluck( $list, 3 );
	}

	/** Every shop a product is sold at, each once: the main link's first, then the further ones. */
	public static function shops_of( $p ) {
		$out  = array();
		$seen = array();
		foreach ( array_merge( array( self::shop_of( $p ) ), wp_list_pluck( self::offers_of( $p ), 'name' ) ) as $name ) {
			$key = self::fold( $name );
			if ( '' === $name || isset( $seen[ $key ] ) ) {
				continue;
			}
			$seen[ $key ] = true;
			$out[]        = $name;
		}
		return $out;
	}

	/** Whether any link of the product, its own or a further shop's, leads to Amazon. */
	public static function any_amazon( $p ) {
		if ( self::is_amazon( $p ) ) {
			return true;
		}
		foreach ( isset( $p['offers'] ) && is_array( $p['offers'] ) ? $p['offers'] : array() as $o ) {
			$url = is_array( $o ) && ! empty( $o['url'] ) ? (string) $o['url'] : '';
			if ( '' !== $url && self::is_amazon(
				array(
					'url'  => $url,
					'asin' => '',
				)
			) ) {
				return true;
			}
		}
		return false;
	}

	/** Comparison ids placed in a piece of post content (block or shortcode). */
	private static function layouts_in( $content ) {
		$ids = array();
		if ( preg_match_all( '/<!-- wp:showroom\/layout\s+(\{.*?\})\s*\/?-->/s', $content, $m ) ) {
			foreach ( $m[1] as $json ) {
				$attrs = json_decode( $json, true );
				if ( ! empty( $attrs['layout'] ) ) {
					$ids[] = (int) $attrs['layout'];
				}
			}
		}
		if ( preg_match_all( '/\[devenzi_(?:showroom|product_boxes)[^\]]*\bid=["\']?(\d+)/', $content, $m ) ) {
			$ids = array_merge( $ids, array_map( 'intval', $m[1] ) );
		}
		return array_values( array_unique( $ids ) );
	}

	/** Posts containing one of the markers, read in batches. */
	private static function scan( $likes, $each ) {
		global $wpdb;
		$where = implode( ' OR ', array_fill( 0, count( $likes ), 'post_content LIKE %s' ) );
		$args  = array_map(
			static function ( $l ) use ( $wpdb ) {
				return '%' . $wpdb->esc_like( $l ) . '%';
			},
			$likes
		);
		$last  = 0;
		do {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- $where only placeholders; cached by the caller.
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_type, post_content FROM $wpdb->posts WHERE ID > %d AND post_status IN ('publish','draft','pending','future','private') AND post_type NOT IN ('revision','nav_menu_item','customize_changeset','oembed_cache',%s,%s) AND ( $where ) ORDER BY ID LIMIT 200", array_merge( array( $last, self::LAYOUT, self::PRODUCT ), $args ) ) );
			foreach ( $rows as $row ) {
				$last = (int) $row->ID;
				$each( $row );
			}
		} while ( count( $rows ) === 200 );
	}

	/**
	 * What each post shows: post id => [ 'l' => comparisons, 'p' => products, 'r' => synced patterns ]
	 * ([ 'b' => comparisons ] for a pattern). Kept by index_post(), rebuilt weekly for direct DB writes.
	 */
	private static function page_index() {
		$idx = get_option( self::PAGE_INDEX );
		if ( is_array( $idx ) && isset( $idx['posts'], $idx['built'] ) && time() - (int) $idx['built'] < WEEK_IN_SECONDS ) {
			return $idx['posts'];
		}
		$posts = array();
		self::scan(
			array( '<!-- wp:showroom/', '[devenzi_showroom', '[devenzi_product_boxes', '[devenzi_product_link', 'data-afs-p="', '<!-- wp:block {"ref":' ),
			static function ( $row ) use ( &$posts ) {
				$e = self::page_entry( $row->post_type, $row->post_content );
				if ( $e ) {
					$posts[ (int) $row->ID ] = $e;
				}
			}
		);
		update_option(
			self::PAGE_INDEX,
			array(
				'built' => time(),
				'posts' => $posts,
			),
			false
		);
		return $posts;
	}

	/** What one piece of post content shows, for the index; null when nothing. */
	private static function page_entry( $type, $content ) {
		if ( 'wp_block' === $type ) {
			$ids = self::layouts_in( $content );
			return $ids ? array( 'b' => $ids ) : null;
		}
		$refs = array();
		if ( preg_match_all( '/<!-- wp:block\s+\{[^}]*"ref":(\d+)/', $content, $m ) ) {
			$refs = array_values( array_unique( array_map( 'intval', $m[1] ) ) );
		}
		$e = array_filter(
			array(
				'l' => self::layouts_in( $content ),
				'p' => self::products_in( $content ),
				'r' => $refs,
			)
		);
		return $e ? $e : null;
	}

	/** Products placed directly in a piece of post content: block "Affiliate product", product links in the text, [devenzi_product_boxes product=""], [devenzi_product_link]. */
	private static function products_in( $content ) {
		$ids = array();
		if ( preg_match_all( '/<!-- wp:showroom\/product\s+(\{.*?\})\s*\/?-->/s', $content, $m ) ) {
			foreach ( $m[1] as $json ) {
				$attrs = json_decode( $json, true );
				if ( ! empty( $attrs['product'] ) ) {
					$ids[] = (int) $attrs['product'];
				}
			}
		}
		if ( preg_match_all( '/\bdata-afs-p="(\d+)"/', $content, $m ) ) {
			$ids = array_merge( $ids, array_map( 'intval', $m[1] ) );
		}
		if ( preg_match_all( '/\[devenzi_(?:showroom|product_boxes|product_link)[^\]]*\bproduct=["\']?(\d+)/', $content, $m ) ) {
			$ids = array_merge( $ids, array_map( 'intval', $m[1] ) );
		}
		return array_values( array_unique( $ids ) );
	}

	/** Comparison id => pages showing it ([ { id, title, status, url, edit } ]), synced patterns included. */
	public static function layout_pages( $raw = false ) {
		$posts = self::page_index();
		$hit   = array();
		foreach ( $posts as $pid => $e ) {
			$lids = isset( $e['l'] ) ? $e['l'] : array();
			// A comparison inside a synced pattern shows on the pages that use the pattern.
			foreach ( isset( $e['r'] ) ? $e['r'] : array() as $ref ) {
				if ( isset( $posts[ $ref ]['b'] ) ) {
					$lids = array_merge( $lids, $posts[ $ref ]['b'] );
				}
			}
			foreach ( array_unique( $lids ) as $lid ) {
				$hit[ $lid ][] = (int) $pid;
			}
		}
		return $raw ? $hit : self::page_infos( $hit );
	}

	/** Products placed directly on pages: product id => pages (as in layout_pages()). */
	public static function product_pages( $raw = false ) {
		$hit = array();
		foreach ( self::page_index() as $pid => $e ) {
			foreach ( isset( $e['p'] ) ? $e['p'] : array() as $id ) {
				$hit[ $id ][] = (int) $pid;
			}
		}
		return $raw ? $hit : self::page_infos( $hit );
	}

	/** Names and links of pages (key => post ids), for the person asking. */
	private static function page_infos( $hit ) {
		$all = array();
		foreach ( $hit as $posts ) {
			$all = array_merge( $all, $posts );
		}
		_prime_post_caches( array_unique( $all ), false, false );
		$out = array();
		foreach ( $hit as $lid => $posts ) {
			foreach ( $posts as $pid ) {
				$post = get_post( $pid );
				if ( ! $post || ! current_user_can( 'read_post', $pid ) ) {
					continue;
				}
				$out[ $lid ][] = array(
					'id'     => $pid,
					// Plain text for the app (get_the_title() hands out HTML entities).
					'title'  => html_entity_decode( get_the_title( $post ), ENT_QUOTES, get_bloginfo( 'charset' ) ),
					'status' => $post->post_status,
					'url'    => 'publish' === $post->post_status && is_post_type_viewable( $post->post_type ) ? get_permalink( $post ) : '',
					'edit'   => current_user_can( 'edit_post', $pid ) ? (string) get_edit_post_link( $pid, 'raw' ) : '',
				);
			}
		}
		return $out;
	}

	/** Brings one post up to date in the index after it was saved, trashed, restored or deleted. */
	public static function index_post( $post_id ) {
		$post_id = (int) $post_id;
		$idx     = get_option( self::PAGE_INDEX );
		if ( ! $post_id || ! is_array( $idx ) || ! isset( $idx['posts'] ) || wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return; // not built yet: the first read scans everything anyway
		}
		// On deleted_post the post is gone from the table but still in the cache.
		$post = doing_action( 'deleted_post' ) ? null : get_post( $post_id );
		$skip = array( 'revision', 'nav_menu_item', 'customize_changeset', 'oembed_cache', self::LAYOUT, self::PRODUCT );
		if ( $post && in_array( $post->post_type, $skip, true ) ) {
			return;
		}
		$e   = $post && in_array( $post->post_status, self::PAGE_STATES, true ) ? self::page_entry( $post->post_type, $post->post_content ) : null;
		$was = isset( $idx['posts'][ $post_id ] ) ? $idx['posts'][ $post_id ] : null;
		if ( $e === $was ) {
			return; // the usual save: nothing of ours in it, before and after
		}
		if ( $e ) {
			$idx['posts'][ $post_id ] = $e;
		} else {
			unset( $idx['posts'][ $post_id ] );
		}
		update_option( self::PAGE_INDEX, $idx, false );
	}

	/** Bulk actions on products (category, trash, restore, add to or remove from a comparison); returns the usage map. */
	public static function bulk( $action, $ids, $layout_id = 0, $value = '' ) {
		$ids = array_values( array_filter( array_map( 'intval', (array) $ids ) ) );
		if ( 'category' === $action ) {
			_prime_post_caches( $ids, false, false );
			foreach ( $ids as $id ) {
				$p = self::get_product( $id );
				if ( $p ) {
					$p['category'] = $value;
					self::save_product( $p, $id );
				}
			}
		} elseif ( 'trash' === $action ) {
			foreach ( $ids as $id ) {
				self::trash_product( $id );
			}
		} elseif ( 'restore' === $action ) {
			foreach ( $ids as $id ) {
				self::restore_product( $id );
			}
		} elseif ( in_array( $action, array( 'add', 'remove' ), true ) ) {
			$l = self::get_layout( $layout_id );
			if ( ! $l ) {
				return new WP_Error( 'devenzi_showroom_not_found', __( 'Comparison not found.', 'devenzi-product-boxes' ), array( 'status' => 404 ) );
			}
			_prime_post_caches( $ids, false, false );
			$live = array_values( array_filter( $ids, array( __CLASS__, 'get_product' ) ) );
			$l['products'] = 'add' === $action
				? array_values( array_unique( array_merge( $l['products'], $live ) ) )
				: array_values( array_diff( $l['products'], $ids ) );
			self::save_layout( $l, $l['id'] );
		}
		return (object) self::product_usage();
	}

	/** How many of these products still exist (trashed ones are not shown). */
	public static function live_count( $ids ) {
		if ( ! $ids ) {
			return 0;
		}
		return count(
			get_posts(
				array(
					'post_type'      => self::PRODUCT,
					'post_status'    => 'publish',
					'post__in'       => array_map( 'intval', $ids ),
					'posts_per_page' => -1,
					'fields'         => 'ids',
				)
			)
		);
	}

	/** Product id => every comparison using it, as [ [id, name], … ]. */
	public static function product_usage() {
		$usage = array();
		$ids   = get_posts(
			array(
				'post_type'      => self::LAYOUT,
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'orderby'        => 'modified',
				'order'          => 'DESC',
				'fields'         => 'ids',
			)
		);
		foreach ( array_filter( array_map( array( __CLASS__, 'get_layout' ), $ids ) ) as $l ) {
			// A live list shows Amazon's hits; its stored products only wait for switching back.
			if ( self::is_live_list( $l ) ) {
				continue;
			}
			// Self-filling shops include products added later.
			$auto = self::auto_ids( $l );
			foreach ( null === $auto ? $l['products'] : $auto as $pid ) {
				$usage[ $pid ][] = array(
					'id'   => $l['id'],
					'name' => $l['name'],
				);
			}
		}
		return $usage;
	}

	/** Into the trash: restorable, and gone from every comparison until then. */
	public static function trash_product( $id ) {
		$id               = (int) $id;
		self::$categories = null;
		if ( ! self::get_product( $id ) ) {
			return false;
		}
		if ( ! EMPTY_TRASH_DAYS ) {
			// Without a trash WordPress would delete it for good and "Undo" would fail, so trash it here.
			add_post_meta( $id, '_wp_trash_meta_status', get_post_status( $id ) );
			add_post_meta( $id, '_wp_trash_meta_time', time() );
			$done = (bool) wp_update_post(
				array(
					'ID'          => $id,
					'post_status' => 'trash',
				)
			);
			if ( $done ) {
				do_action( 'devenzi_showroom_product_trashed', $id ); // this way fires no "trashed_post"
			}
			return $done;
		}
		return (bool) wp_trash_post( $id );
	}

	/**
	 * Products in the trash, newest first, so they can come back after the short "Undo".
	 *
	 * @return array[] id, title and when it was deleted.
	 */
	public static function trashed_products() {
		$out = array();
		foreach ( get_posts(
			array(
				'post_type'      => self::PRODUCT,
				'post_status'    => 'trash',
				'posts_per_page' => 200,
				'orderby'        => 'modified',
				'order'          => 'DESC',
				'no_found_rows'  => true,
			)
		) as $post ) {
			$out[] = array(
				'id'    => $post->ID,
				'title' => $post->post_title,
				'at'    => (int) get_post_meta( $post->ID, '_wp_trash_meta_time', true ),
			);
		}
		return $out;
	}

	public static function restore_product( $id ) {
		self::$categories = null;
		$post             = get_post( (int) $id );
		if ( ! $post || self::PRODUCT !== $post->post_type || 'trash' !== $post->post_status ) {
			return null;
		}
		wp_untrash_post( $post->ID );
		// WordPress restores to "draft"; products are always published.
		wp_update_post(
			array(
				'ID'          => $post->ID,
				'post_status' => 'publish',
			)
		);
		return self::get_product( $post->ID );
	}

	public static function save_product( $data, $id = 0 ) {
		$old   = $id ? self::get_product( $id ) : null;
		// Saves without the further shops or the feed fields (inline edits, older clients) keep them.
		if ( $old && is_array( $data ) ) {
			foreach ( array( 'offers', 'ean', 'feed', 'stock', 'feed_price' ) as $key ) {
				if ( ! array_key_exists( $key, $data ) ) {
					$data[ $key ] = $old[ $key ];
				}
			}
		}
		/**
		 * Filters a product before it is saved. Pro: linked entries take price, link, shop and stock from the
		 * feed table, whatever came in.
		 *
		 * @param array      $data The product as sent.
		 * @param array|null $old  The stored product, null for a new one.
		 */
		$data  = apply_filters( 'devenzi_showroom_product_before_save', $data, $old );
		$clean = self::sanitize_product( $data );
		self::$categories = null; // a shop by category may show other products now
		// The price date moves with the price or an explicit confirmation, never with other edits.
		$moved = ! $old || (string) $old['price'] !== (string) $clean['price'] || (string) $old['old_price'] !== (string) $clean['old_price'];
		$said  = $clean['price_checked'];
		// "Still correct" confirms every price of the product, the further shops' too.
		$confirmed = $old && ! $moved && $said > $old['price_checked'] && $said <= time() + 300;
		if ( $moved ) {
			$clean['price_checked'] = time();
		} elseif ( $said > $old['price_checked'] && $said <= time() + 300 ) {
			$clean['price_checked'] = min( $said, time() );
		} else {
			$clean['price_checked'] = $old['price_checked'];
		}
		// Each further shop's date follows its own price, never the client.
		$before = array();
		foreach ( $old && is_array( $old['offers'] ) ? $old['offers'] : array() as $o ) {
			if ( is_array( $o ) && isset( $o['id'] ) ) {
				$before[ (string) $o['id'] ] = $o;
			}
		}
		foreach ( $clean['offers'] as $k => $o ) {
			$was = isset( $before[ $o['id'] ] ) ? $before[ $o['id'] ] : null;
			if ( '' === $o['price'] ) {
				$clean['offers'][ $k ]['checked'] = 0;
			} elseif ( $was && isset( $was['price'] ) && (string) $was['price'] === $o['price'] && ! empty( $was['checked'] ) ) {
				$clean['offers'][ $k ]['checked'] = $confirmed ? min( $said, time() ) : (int) $was['checked'];
			} else {
				$clean['offers'][ $k ]['checked'] = time();
			}
		}
		$post  = array(
			'post_type'    => self::PRODUCT,
			'post_status'  => 'publish',
			'post_title'   => '' !== $clean['title'] ? $clean['title'] : __( 'Untitled product', 'devenzi-product-boxes' ),
			'post_content' => wp_slash( wp_json_encode( $clean, self::JSON_SAFE ) ),
		);
		if ( $id ) {
			$post['ID'] = (int) $id;
			$result     = wp_update_post( $post, true );
		} else {
			$result = wp_insert_post( $post, true );
		}
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$saved = self::get_product( $result );
		do_action( 'devenzi_showroom_product_saved', $saved ); // Pro: which products a feed import has to touch
		return $saved;
	}

	/** Did any of these fields change? Compared as text: "349.00" stays "349.00". */
	public static function differs( $was, $now ) {
		foreach ( $was as $k => $v ) {
			$a = is_array( $v ) ? wp_json_encode( $v ) : (string) $v;
			$b = isset( $now[ $k ] ) ? ( is_array( $now[ $k ] ) ? wp_json_encode( $now[ $k ] ) : (string) $now[ $k ] ) : '';
			if ( $a !== $b ) {
				return true;
			}
		}
		return false;
	}

	/* Layouts */

	public static function layout_defaults() {
		$columns = array();
		foreach ( self::COLUMNS as $key ) {
			$columns[] = array(
				'key'     => $key,
				'visible' => 'proscons' !== $key,
				'label'   => '',
			);
		}
		return array(
			'name'      => '',
			'format'    => 'table',
			'products'  => array(),
			'highlight' => 0,
			'columns'   => $columns,
			'style'     => array(
				'preset' => 'clean',
				'accent' => '#0e9f6e',
				'radius' => 14,
				'button' => self::button_defaults(),
				'el'     => self::el_defaults(),
			),
			// Buttons with a style of their own: product id => full button style.
			'buttons'   => array(),
			'options'   => array(
				'priceStamp' => true,
				'disclosure' => true,
				'offers'     => true, // "Also at": the further shops of a product
				'mobile'     => 'cards',
				// Carousel.
				'carPerView' => 3,
				'carArrows'  => 'round',
				'carDots'    => false,
				'carAuto'    => false,
				'carLoop'    => false,
				// Shop.
				'shopSource'  => 'all', // all | cat (the categories in shopCats) | pick
				'shopCats'    => array(),
				'shopFilters' => self::SHOP_FILTERS,
				'shopPer'     => 24,
				// Product source: the library or an Amazon search (Devenzi_Showroom_Live), in any format.
				'source'      => 'library',
				'amazon'      => array(
					'keywords' => '',
					'index'    => 'All',
					'node'     => '',
					'sort'     => 'Featured',
					'count'    => 10,
				),
			),
			// Product finder: questions above the comparison.
			'finder'    => self::finder_defaults(),
		);
	}

	public static function sanitize_layout( $data ) {
		$def = self::layout_defaults();
		$d   = is_array( $data ) ? $data : array();

		$out           = $def;
		$out['name']   = isset( $d['name'] ) ? self::name_text( $d['name'] ) : '';
		$out['format'] = isset( $d['format'] ) && in_array( $d['format'], self::FORMATS, true ) ? $d['format'] : 'table';

		$out['products']  = isset( $d['products'] ) ? array_values( array_unique( array_filter( array_map( 'intval', (array) $d['products'] ) ) ) ) : array();
		$out['highlight'] = isset( $d['highlight'] ) && in_array( (int) $d['highlight'], $out['products'], true ) ? (int) $d['highlight'] : 0;

		// Keep the user's order, drop unknown keys, insert missing ones hidden before the next known column.
		if ( isset( $d['columns'] ) && is_array( $d['columns'] ) ) {
			$cols = array();
			$seen = array();
			foreach ( $d['columns'] as $c ) {
				$key = isset( $c['key'] ) ? (string) $c['key'] : '';
				if ( ! in_array( $key, self::COLUMNS, true ) || isset( $seen[ $key ] ) ) {
					continue;
				}
				$seen[ $key ] = true;
				$cols[]       = array(
					'key'     => $key,
					'visible' => ! empty( $c['visible'] ),
					'label'   => isset( $c['label'] ) ? sanitize_text_field( $c['label'] ) : '',
				);
			}
			foreach ( self::COLUMNS as $i => $key ) {
				if ( isset( $seen[ $key ] ) ) {
					continue;
				}
				$at = count( $cols );
				foreach ( array_slice( self::COLUMNS, $i + 1 ) as $next ) {
					$pos = array_search( $next, array_column( $cols, 'key' ), true );
					if ( false !== $pos ) {
						$at = $pos;
						break;
					}
				}
				array_splice(
					$cols,
					$at,
					0,
					array(
						array(
							'key'     => $key,
							'visible' => false,
							'label'   => '',
						),
					)
				);
				$seen[ $key ] = true;
			}
			$out['columns'] = $cols;
		}

		$s = isset( $d['style'] ) && is_array( $d['style'] ) ? $d['style'] : array();
		$b = isset( $s['button'] ) && is_array( $s['button'] ) ? $s['button'] : array();

		$out['style'] = array(
			'preset' => isset( $s['preset'] ) && in_array( $s['preset'], self::PRESETS, true ) ? $s['preset'] : 'clean',
			'accent' => isset( $s['accent'] ) && sanitize_hex_color( $s['accent'] ) ? sanitize_hex_color( $s['accent'] ) : $def['style']['accent'],
			'radius' => isset( $s['radius'] ) ? max( 0, min( 28, (int) $s['radius'] ) ) : $def['style']['radius'],
			'button' => self::sanitize_button( $b ),
			'el'     => self::sanitize_el( isset( $s['el'] ) ? $s['el'] : array() ),
		);

		$out['buttons'] = array();
		if ( isset( $d['buttons'] ) && is_array( $d['buttons'] ) ) {
			foreach ( $d['buttons'] as $pid => $own ) {
				if ( in_array( (int) $pid, $out['products'], true ) && is_array( $own ) ) {
					$out['buttons'][ (int) $pid ] = self::sanitize_button( $own );
				}
			}
		}

		$o              = isset( $d['options'] ) && is_array( $d['options'] ) ? $d['options'] : array();
		$out['options'] = array(
			'priceStamp' => isset( $o['priceStamp'] ) ? (bool) $o['priceStamp'] : true,
			'disclosure' => isset( $o['disclosure'] ) ? (bool) $o['disclosure'] : true,
			'offers'     => isset( $o['offers'] ) ? (bool) $o['offers'] : true,
			'mobile'     => isset( $o['mobile'] ) && in_array( $o['mobile'], array( 'cards', 'scroll' ), true ) ? $o['mobile'] : 'cards',
			'carPerView' => isset( $o['carPerView'] ) && in_array( (int) $o['carPerView'], array( 2, 3, 4 ), true ) ? (int) $o['carPerView'] : 3,
			'carArrows'  => isset( $o['carArrows'] ) && in_array( $o['carArrows'], array( 'round', 'square', 'minimal', 'none' ), true ) ? $o['carArrows'] : 'round',
			'carDots'    => ! empty( $o['carDots'] ),
			'carAuto'    => ! empty( $o['carAuto'] ),
			'carLoop'    => ! empty( $o['carLoop'] ),
			'shopSource'  => isset( $o['shopSource'] ) && in_array( $o['shopSource'], array( 'all', 'cat', 'pick' ), true ) ? $o['shopSource'] : 'all',
			'shopCats'    => isset( $o['shopCats'] ) && is_array( $o['shopCats'] ) ? array_slice( array_values( array_unique( array_filter( array_map( array( __CLASS__, 'category_name' ), $o['shopCats'] ) ) ) ), 0, 30 ) : array(),
			'shopFilters' => isset( $o['shopFilters'] ) && is_array( $o['shopFilters'] ) ? array_values( array_intersect( self::SHOP_FILTERS, $o['shopFilters'] ) ) : self::SHOP_FILTERS,
			'shopPer'     => isset( $o['shopPer'] ) && in_array( (int) $o['shopPer'], array( 12, 24, 48 ), true ) ? (int) $o['shopPer'] : 24,
			'source'      => isset( $o['source'] ) && in_array( $o['source'], array( 'library', 'amazon' ), true ) ? $o['source'] : 'library',
			'amazon'      => Devenzi_Showroom_Live::query( isset( $o['amazon'] ) ? $o['amazon'] : array() ),
		);
		// A shop with every product: the winner and own buttons may belong to any product.
		if ( self::fills_itself( $out ) ) {
			if ( ! empty( $d['highlight'] ) && self::get_product( (int) $d['highlight'] ) ) {
				$out['highlight'] = (int) $d['highlight'];
			}
			foreach ( isset( $d['buttons'] ) && is_array( $d['buttons'] ) ? $d['buttons'] : array() as $pid => $own ) {
				if ( ! isset( $out['buttons'][ (int) $pid ] ) && is_array( $own ) && self::get_product( (int) $pid ) ) {
					$out['buttons'][ (int) $pid ] = self::sanitize_button( $own );
				}
			}
		}

		$out['finder'] = self::sanitize_finder( isset( $d['finder'] ) ? $d['finder'] : array(), $out['products'] );

		return $out;
	}

	/* Product finder */

	const FINDER_MAX_Q = 6;
	const FINDER_MAX_A = 8;

	/** @var array|null */
	private static $finder_icons = null;

	/** Answer icons: name => SVG inner markup, shared with src/studio/FinderBar.js. */
	public static function finder_icons() {
		if ( null === self::$finder_icons ) {
			$json               = file_get_contents( DEVENZI_SHOWROOM_DIR . 'assets/finder-icons.json' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			$icons              = json_decode( (string) $json, true );
			self::$finder_icons = is_array( $icons ) ? $icons : array();
		}
		return self::$finder_icons;
	}

	public static function finder_defaults() {
		return array(
			'on'        => false,
			'title'     => '', // '' = "Which one fits you?"
			'intro'     => '',
			'result'    => '', // '' = "Your best match"
			'show'      => 3,
			'questions' => array(),
		);
	}

	/**
	 * Questions with answers listing fitting ("fit") and excluded ("out") products, or a budget ("max").
	 * Lists, not maps: a JSON map with numeric keys may come back as object or list.
	 */
	public static function sanitize_finder( $f, $product_ids ) {
		$f   = is_array( $f ) ? $f : array();
		$out = self::finder_defaults();

		$out['on']     = ! empty( $f['on'] );
		$out['title']  = self::cut( isset( $f['title'] ) ? $f['title'] : '', 80 );
		$out['intro']  = self::cut( isset( $f['intro'] ) ? $f['intro'] : '', 160 );
		$out['result'] = self::cut( isset( $f['result'] ) ? $f['result'] : '', 40 );
		$out['show']   = isset( $f['show'] ) && in_array( (int) $f['show'], array( 1, 2, 3 ), true ) ? (int) $f['show'] : 3;

		$seen = array();
		$qs   = isset( $f['questions'] ) && is_array( $f['questions'] ) ? array_values( $f['questions'] ) : array();
		foreach ( array_slice( $qs, 0, self::FINDER_MAX_Q ) as $qi => $q ) {
			if ( ! is_array( $q ) ) {
				continue;
			}
			$text = self::cut( isset( $q['text'] ) ? $q['text'] : '', 120 );
			$qo   = array(
				'id'      => self::finder_id( isset( $q['id'] ) ? $q['id'] : '', 'q', $qi . '|' . $text, $seen ),
				'text'    => $text,
				'hint'    => self::cut( isset( $q['hint'] ) ? $q['hint'] : '', 160 ),
				'multi'   => ! empty( $q['multi'] ),
				'answers' => array(),
			);
			$as   = isset( $q['answers'] ) && is_array( $q['answers'] ) ? array_values( $q['answers'] ) : array();
			foreach ( array_slice( $as, 0, self::FINDER_MAX_A ) as $ai => $a ) {
				if ( ! is_array( $a ) ) {
					continue;
				}
				$atext = self::cut( isset( $a['text'] ) ? $a['text'] : '', 60 );
				$max   = isset( $a['max'] ) && is_numeric( $a['max'] ) ? round( (float) $a['max'], 2 ) : 0;
				$max   = $max > 0 ? $max : null;
				$fit   = $max ? array() : self::id_list( isset( $a['fit'] ) ? $a['fit'] : array(), $product_ids );
				// In both lists: it fits.
				$no               = $max ? array() : array_values( array_diff( self::id_list( isset( $a['out'] ) ? $a['out'] : array(), $product_ids ), $fit ) );
				$qo['answers'][] = array(
					'id'     => self::finder_id( isset( $a['id'] ) ? $a['id'] : '', 'a', $qi . '|' . $ai . '|' . $atext, $seen ),
					'text'   => $atext,
					'reason' => self::cut( isset( $a['reason'] ) ? $a['reason'] : '', 80 ),
					'icon'   => isset( $a['icon'] ) && is_string( $a['icon'] ) && isset( self::finder_icons()[ $a['icon'] ] ) ? $a['icon'] : '',
					'fit'    => $fit,
					'out'    => $no,
					'max'    => $max,
				);
			}
			$out['questions'][] = $qo;
		}
		return $out;
	}

	/** Does the website show this comparison's finder? The same rules as Devenzi_Showroom_Render::finder(). */
	public static function finder_live( $layout ) {
		$f = isset( $layout['finder'] ) ? $layout['finder'] : array();
		// Not for live lists: answers point at products, and Amazon's hits change.
		if ( empty( $f['on'] ) || in_array( $layout['format'], array( 'box', 'shop' ), true ) || self::is_live_list( $layout ) || self::live_count( $layout['products'] ) < 2 ) {
			return false;
		}
		foreach ( $f['questions'] as $q ) {
			$filled = array_filter(
				$q['answers'],
				static function ( $a ) {
					return '' !== $a['text'];
				}
			);
			if ( '' !== $q['text'] && count( $filled ) >= 2 ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Replaces invalid or repeated ids deterministically: the preview sanitizes on every change,
	 * and random ids would lose the selection and the text being typed.
	 */
	private static function finder_id( $id, $prefix, $seed, &$seen ) {
		$id = strtolower( (string) $id );
		if ( ! preg_match( '/^[a-z0-9]{4,12}$/', $id ) || isset( $seen[ $id ] ) ) {
			$base = $prefix . substr( md5( $seed ), 0, 7 );
			$id   = $base;
			for ( $n = 2; isset( $seen[ $id ] ); $n++ ) {
				$id = $base . $n;
			}
		}
		$seen[ $id ] = true;
		return $id;
	}

	/** Product ids that are part of the comparison, each once. */
	private static function id_list( $ids, $product_ids ) {
		return array_values( array_unique( array_intersect( array_map( 'intval', (array) $ids ), $product_ids ) ) );
	}

	private static function cut( $value, $max ) {
		$value = sanitize_text_field( is_scalar( $value ) ? (string) $value : '' );
		return function_exists( 'mb_substr' ) ? mb_substr( $value, 0, $max ) : substr( $value, 0, $max );
	}

	const EL_CHOICES = array(
		'badgeShape' => array( 'pill', 'round', 'square' ),
		'saveStyle'  => array( 'text', 'pill' ),
		'priceSize'  => array( 's', 'm', 'l' ),
		'featMarker' => array( 'check', 'dot', 'plus', 'arrow' ),
		'imgEffect'  => array( 'none', 'fade', 'slide', 'zoom', 'kenburns' ),
		'imgSpeed'   => array( 'slow', 'normal', 'fast' ),
	);

	public static function el_defaults() {
		return array(
			'badgeBg'     => '',
			'badgeFg'     => '#ffffff',
			'badgeShape'  => 'pill',
			'badgeUpper'  => true,
			'saveShow'    => true,
			'saveStyle'   => 'text',
			'saveColor'   => '#16a34a',
			'oldShow'     => true,
			'priceColor'  => '#0f172a',
			'priceSize'   => 'm',
			'starColor'   => '#f59e0b',
			'starNum'     => true,
			'starReviews' => true,
			'featMarker'  => 'check',
			'featColor'   => '',
			'topColor'    => 'soft',
			'headColor'   => '#94a3b8',
			'textColor'   => '#0f172a',
			'surface'     => '#ffffff',
			// Products with several images: a slideshow.
			'imgEffect'   => 'fade',
			'imgSpeed'    => 'normal',
			'imgAuto'     => true,
			'imgDots'     => true,
			// Pros & cons markers.
			'proColor'    => '#16a34a',
			'conColor'    => '#dc2626',
			// Product finder background.
			'finderBg'    => 'soft',
		);
	}

	/** Booleans stay booleans, choices from EL_CHOICES, everything else is a colour. */
	public static function sanitize_el( $e ) {
		$e   = is_array( $e ) ? $e : array();
		$out = array();
		foreach ( self::el_defaults() as $k => $def ) {
			$v = array_key_exists( $k, $e ) ? $e[ $k ] : $def;
			if ( is_bool( $def ) ) {
				$out[ $k ] = (bool) $v;
			} elseif ( isset( self::EL_CHOICES[ $k ] ) ) {
				$out[ $k ] = in_array( $v, self::EL_CHOICES[ $k ], true ) ? $v : $def;
			} else {
				$out[ $k ] = self::style_color( $v, $def );
			}
		}
		return $out;
	}

	const BUTTON_ICONS = array( 'none', 'arrow', 'cart', 'bag', 'tag', 'external' );

	public static function button_defaults() {
		return array(
			'preset'      => 'accent',
			'label'       => '',
			'presetLabel' => false,
			'bg'          => '',
			'fg'          => '#ffffff',
			'radius'      => 12,
			'border'      => false,
			'gradient'    => true,
			'shadow'      => true,
			'icon'        => 'arrow',
			'iconPos'     => 'right',
			'size'        => 'm',
			'hover'       => 'lift', // lift, glow, slide (the icon moves on) or none
			'width'       => '',     // empty: as the format has it; full or fit
			'weight'      => 'b',    // n 600, b 700, x 800
			'upper'       => false,
		);
	}

	/** A style colour: hex, or a brand keyword ('' = accent, soft, accent-dark, transparent). */
	public static function style_color( $value, $fallback ) {
		if ( in_array( $value, array( '', 'soft', 'accent', 'accent-dark', 'transparent' ), true ) ) {
			return $value;
		}
		$hex = sanitize_hex_color( (string) $value );
		return $hex ? $hex : $fallback;
	}

	public static function sanitize_button( $b ) {
		$def = self::button_defaults();
		$b   = is_array( $b ) ? $b : array();

		// Older layouts store shape + variant; no preset matches exactly.
		if ( ! isset( $b['radius'] ) && isset( $b['shape'] ) ) {
			$b['preset'] = '';
			$b['radius'] = array(
				'square'  => 4,
				'rounded' => 10,
				'pill'    => 99,
			)[ $b['shape'] ] ?? 10;
		}
		if ( ! isset( $b['bg'] ) && isset( $b['variant'] ) ) {
			if ( 'soft' === $b['variant'] ) {
				$b += array(
					'bg'     => 'soft',
					'fg'     => 'accent-dark',
					'shadow' => false,
				);
			} elseif ( 'dark' === $b['variant'] ) {
				$b['bg'] = '#0f172a';
			}
		}

		// Preset buttons saved before the hover options take the preset's current look.
		if ( ! isset( $b['hover'] ) && ! empty( $b['preset'] ) && isset( self::BUTTON_PRESETS[ $b['preset'] ] ) ) {
			$b = array_merge( $b, self::BUTTON_PRESETS[ $b['preset'] ] );
		}

		$radius = isset( $b['radius'] ) ? (int) $b['radius'] : $def['radius'];
		return array(
			'preset'      => isset( $b['preset'] ) ? sanitize_key( (string) $b['preset'] ) : $def['preset'],
			'label'       => isset( $b['label'] ) ? sanitize_text_field( $b['label'] ) : '',
			'presetLabel' => ! empty( $b['presetLabel'] ),
			'bg'          => self::style_color( isset( $b['bg'] ) ? $b['bg'] : $def['bg'], $def['bg'] ),
			'fg'          => self::style_color( isset( $b['fg'] ) ? $b['fg'] : $def['fg'], $def['fg'] ),
			'radius'      => $radius >= 99 ? 99 : max( 0, min( 28, $radius ) ),
			'border'      => ! empty( $b['border'] ),
			'gradient'    => ! empty( $b['gradient'] ),
			'shadow'      => isset( $b['shadow'] ) ? (bool) $b['shadow'] : $def['shadow'],
			'icon'        => isset( $b['icon'] ) && in_array( $b['icon'], self::BUTTON_ICONS, true ) ? $b['icon'] : $def['icon'],
			'iconPos'     => isset( $b['iconPos'] ) && 'left' === $b['iconPos'] ? 'left' : 'right',
			'size'        => isset( $b['size'] ) && in_array( $b['size'], array( 's', 'm', 'l' ), true ) ? $b['size'] : 'm',
			'hover'       => isset( $b['hover'] ) && in_array( $b['hover'], array( 'lift', 'glow', 'slide', 'none' ), true ) ? $b['hover'] : 'lift',
			'width'       => isset( $b['width'] ) && in_array( $b['width'], array( 'full', 'fit' ), true ) ? $b['width'] : '',
			'weight'      => isset( $b['weight'] ) && in_array( $b['weight'], array( 'n', 'b', 'x' ), true ) ? $b['weight'] : 'b',
			'upper'       => ! empty( $b['upper'] ),
		);
	}

	public static function get_layout( $id ) {
		$post = get_post( (int) $id );
		if ( ! $post || self::LAYOUT !== $post->post_type || 'trash' === $post->post_status ) {
			return null;
		}
		$raw  = json_decode( $post->post_content, true );
		$data = self::sanitize_layout( $raw );
		// The name as typed lives in the JSON; the title went through kses ("&" became "&amp;").
		if ( '' === $data['name'] ) {
			$data['name'] = html_entity_decode( $post->post_title, ENT_QUOTES, 'UTF-8' );
		}
		$data['id'] = $post->ID;
		// To the microsecond, so two saves within one second still count as a conflict.
		$saved            = (float) get_post_meta( $post->ID, self::SAVED, true );
		$data['modified'] = (int) floor( $saved ) === (int) get_post_modified_time( 'U', true, $post ) ? $saved : (int) get_post_modified_time( 'U', true, $post );
		// Unreadable content: the studio warns, and the first save keeps a copy (see save_layout()).
		$data['damaged'] = '' !== trim( $post->post_content ) && ! is_array( $raw );
		return $data;
	}

	/** Time of a comparison's last save, with microseconds. */
	const SAVED = '_devenzi_showroom_saved';

	/** Keeps the save time for every write, also by other code than save_layout(). */
	public static function mark_saved( $post_id ) {
		update_post_meta( (int) $post_id, self::SAVED, sprintf( '%.6F', microtime( true ) ) );
	}

	/** A name as typed: one line, no control characters; "&", "%" and "<" stay (escaped on output). */
	public static function name_text( $v ) {
		$v = trim( preg_replace( '/[\x00-\x1F\x7F]+/', ' ', wp_check_invalid_utf8( (string) $v, true ) ) );
		return function_exists( 'mb_substr' ) ? mb_substr( $v, 0, 200 ) : substr( $v, 0, 200 );
	}

	public static function list_layouts( $limit = 200 ) {
		$ids = get_posts(
			array(
				'post_type'      => self::LAYOUT,
				'post_status'    => 'publish',
				'posts_per_page' => $limit,
				'orderby'        => 'modified',
				'order'          => 'DESC',
				'fields'         => 'ids',
			)
		);
		return array_values( array_filter( array_map( array( __CLASS__, 'get_layout' ), $ids ) ) );
	}

	/** Button presets; keep in sync with BUTTON_PRESETS in src/studio/buttons.js. */
	const BUTTON_PRESETS = array(
		'accent'   => array( 'bg' => '', 'fg' => '#ffffff', 'radius' => 12, 'border' => false, 'gradient' => true, 'shadow' => true, 'icon' => 'arrow', 'iconPos' => 'right', 'hover' => 'lift', 'weight' => 'b', 'upper' => false ),
		'dark'     => array( 'bg' => '#0f172a', 'fg' => '#ffffff', 'radius' => 12, 'border' => false, 'gradient' => true, 'shadow' => true, 'icon' => 'arrow', 'iconPos' => 'right', 'hover' => 'lift', 'weight' => 'b', 'upper' => false ),
		'gradient' => array( 'bg' => '', 'fg' => '#ffffff', 'radius' => 14, 'border' => false, 'gradient' => true, 'shadow' => true, 'icon' => 'bag', 'iconPos' => 'left', 'hover' => 'glow', 'weight' => 'b', 'upper' => false ),
		'pill'     => array( 'bg' => '', 'fg' => '#ffffff', 'radius' => 99, 'border' => false, 'gradient' => true, 'shadow' => true, 'icon' => 'tag', 'iconPos' => 'left', 'hover' => 'lift', 'weight' => 'b', 'upper' => false ),
		'soft'     => array( 'bg' => 'soft', 'fg' => 'accent-dark', 'radius' => 12, 'border' => false, 'gradient' => false, 'shadow' => false, 'icon' => 'arrow', 'iconPos' => 'right', 'hover' => 'slide', 'weight' => 'b', 'upper' => false ),
		'outline'  => array( 'bg' => 'transparent', 'fg' => 'accent', 'radius' => 12, 'border' => true, 'gradient' => false, 'shadow' => false, 'icon' => 'external', 'iconPos' => 'right', 'hover' => 'glow', 'weight' => 'b', 'upper' => false ),
		'link'     => array( 'bg' => 'transparent', 'fg' => 'accent', 'radius' => 8, 'border' => false, 'gradient' => false, 'shadow' => false, 'icon' => 'arrow', 'iconPos' => 'right', 'hover' => 'slide', 'weight' => 'b', 'upper' => false ),
		'amazon'   => array( 'bg' => '#ffd814', 'fg' => '#0f1111', 'radius' => 99, 'border' => true, 'gradient' => false, 'shadow' => false, 'icon' => 'cart', 'iconPos' => 'left', 'hover' => 'lift', 'weight' => 'n', 'upper' => false ),
	);

	/** A copy of a comparison ("… (copy)"), saved as a new one. */
	public static function duplicate_layout( $id ) {
		$l = self::get_layout( $id );
		if ( ! $l ) {
			return null;
		}
		unset( $l['id'], $l['modified'] );
		/* translators: %s: name of the comparison */
		$l['name'] = sprintf( __( '%s (copy)', 'devenzi-product-boxes' ), '' !== $l['name'] ? $l['name'] : __( 'Untitled comparison', 'devenzi-product-boxes' ) );
		return self::save_layout( $l );
	}

	/** Moves a comparison to the trash; pages show nothing for it until it is restored. */
	public static function trash_layout( $id ) {
		$id = (int) $id;
		if ( ! self::get_layout( $id ) ) {
			return false;
		}
		if ( ! EMPTY_TRASH_DAYS ) {
			// As with products: without a trash WordPress would delete it for good.
			add_post_meta( $id, '_wp_trash_meta_status', get_post_status( $id ) );
			add_post_meta( $id, '_wp_trash_meta_time', time() );
			return (bool) wp_update_post(
				array(
					'ID'          => $id,
					'post_status' => 'trash',
				)
			);
		}
		return (bool) wp_trash_post( $id );
	}

	/** Comparisons in the trash, newest first: [ id, name, at (when deleted) ]. */
	public static function trashed_layouts() {
		$out = array();
		foreach ( get_posts(
			array(
				'post_type'      => self::LAYOUT,
				'post_status'    => 'trash',
				'posts_per_page' => 100,
				'orderby'        => 'modified',
				'order'          => 'DESC',
				'no_found_rows'  => true,
			)
		) as $post ) {
			$out[] = array(
				'id'   => $post->ID,
				'name' => $post->post_title,
				'at'   => (int) get_post_meta( $post->ID, '_wp_trash_meta_time', true ),
			);
		}
		return $out;
	}

	public static function restore_layout( $id ) {
		$post = get_post( (int) $id );
		if ( ! $post || self::LAYOUT !== $post->post_type || 'trash' !== $post->post_status ) {
			return null;
		}
		wp_untrash_post( $post->ID );
		// WordPress restores to "draft"; comparisons are always published.
		wp_update_post(
			array(
				'ID'          => $post->ID,
				'post_status' => 'publish',
			)
		);
		return self::get_layout( $post->ID );
	}

	/** A new, empty comparison in the look from the settings. */
	public static function create_layout( $name ) {
		return self::save_layout(
			array(
				'name'   => $name,
				'format' => Devenzi_Showroom_Settings::get( 'newFormat' ),
				'style'  => self::new_style(),
			)
		);
	}

	/** The look from the settings ("new comparisons"): preset, colour, button. */
	public static function new_style() {
		$s      = Devenzi_Showroom_Settings::get();
		$preset = isset( self::BUTTON_PRESETS[ $s['newButton'] ] ) ? $s['newButton'] : 'accent';
		$label  = 'amazon' === $preset ? __( 'View on Amazon', 'devenzi-product-boxes' ) : '';
		return array(
			'preset' => $s['newPreset'],
			'accent' => $s['newAccent'],
			'button' => array_merge(
				self::button_defaults(),
				self::BUTTON_PRESETS[ $preset ],
				array(
					'preset'      => $preset,
					'label'       => $label,
					'presetLabel' => '' !== $label,
				)
			),
		);
	}

	/** One product on its own (block or shortcode product=""): an unsaved comparison shown as box, row or button. */
	public static function single_layout( $product_id, $display = 'box' ) {
		$l           = self::sanitize_layout(
			array(
				'format'   => 'box',
				'products' => array( (int) $product_id ),
				'style'    => self::new_style(),
			)
		);
		$l['format'] = in_array( $display, array( 'box', 'row', 'button' ), true ) ? $display : 'box';
		$l['id']     = 0; // counted in the statistics as "single products and text links"
		return $l;
	}

	public static function save_layout( $data, $id = 0 ) {
		$clean = self::sanitize_layout( $data );
		$name  = '' !== $clean['name'] ? $clean['name'] : __( 'Untitled comparison', 'devenzi-product-boxes' );
		$clean['name'] = $name;
		// Content that could not be read is kept once before it is replaced.
		$old = $id ? get_post( (int) $id ) : null;
		if ( $old && '' !== trim( $old->post_content ) && ! is_array( json_decode( $old->post_content, true ) ) && ! get_post_meta( $old->ID, '_devenzi_showroom_damaged', true ) ) {
			update_post_meta( $old->ID, '_devenzi_showroom_damaged', wp_slash( $old->post_content ) );
		}
		$post = array(
			'post_type'    => self::LAYOUT,
			'post_status'  => 'publish',
			'post_title'   => $name,
			'post_content' => wp_slash( wp_json_encode( $clean, self::JSON_SAFE ) ),
		);
		if ( $id ) {
			$post['ID'] = (int) $id;
			$result     = wp_update_post( $post, true );
		} else {
			$result = wp_insert_post( $post, true );
		}
		return is_wp_error( $result ) ? $result : self::get_layout( $result );
	}

	/** Number of products per currency, e.g. [ 'EUR' => 12, 'USD' => 1 ]. */
	public static function currency_counts() {
		$out = array();
		foreach ( self::get_products() as $p ) {
			$out[ $p['currency'] ] = isset( $out[ $p['currency'] ] ) ? $out[ $p['currency'] ] + 1 : 1;
		}
		return $out;
	}

	/**
	 * Sets every product to $to – the amounts stay as typed, only their currency changes
	 * (for products made before the site currency was set). Returns how many changed.
	 */
	public static function relabel_currency( $to ) {
		if ( ! in_array( $to, Devenzi_Showroom_Feed::CURRENCIES, true ) ) {
			return 0;
		}
		// Pro: first the feed items, so linked products keep their feed price when they are saved below.
		do_action( 'devenzi_showroom_currency_relabel', $to );
		$n = 0;
		foreach ( self::get_products() as $p ) {
			if ( $p['currency'] !== $to ) {
				$p['currency'] = $to;
				$n            += is_array( self::save_product( $p, $p['id'] ) ) ? 1 : 0;
			}
		}
		return $n;
	}

	/** Creates example products and a comparison on first activation, so the studio never opens empty. */
	public static function seed_demo() {
		if ( get_option( 'devenzi_showroom_seeded' ) ) {
			return;
		}
		$demo = array(
			array(
				'title'     => 'Aurora V12 Cordless',
				'subtitle'  => 'Cordless vacuum · 60 min',
				'price'     => '349.00',
				'old_price' => '429.00',
				'rating'    => 4.5,
				'reviews'   => 2140,
				'badge'     => 'Best overall',
				'features'  => array( '60 min runtime', 'Laser dust detection', 'HEPA filter' ),
				'url'       => 'https://example.com/aurora-v12',
			),
			array(
				'title'    => 'Nimbus Lite 2',
				'subtitle' => 'Cordless vacuum · 40 min',
				'price'    => '179.99',
				'rating'   => 4,
				'reviews'  => 860,
				'badge'    => 'Best value',
				'features' => array( '40 min runtime', '1.2 kg light', 'Wall mount' ),
				'url'      => 'https://example.com/nimbus-lite-2',
			),
			array(
				'title'    => 'Kestrel Pro Pet',
				'subtitle' => 'Cordless vacuum · 55 min',
				'price'    => '279.00',
				'rating'   => 4.5,
				'reviews'  => 1320,
				'features' => array( 'Anti-tangle brush', '55 min runtime', 'Pet tool kit' ),
				'url'      => 'https://example.com/kestrel-pro-pet',
			),
			array(
				'title'    => 'Orbit S3',
				'subtitle' => 'Cordless vacuum · 30 min',
				'price'    => '119.00',
				'rating'   => 3.5,
				'reviews'  => 410,
				'features' => array( '30 min runtime', 'Compact', 'Washable filter' ),
				'url'      => 'https://example.com/orbit-s3',
			),
		);
		$ids  = array();
		foreach ( $demo as $p ) {
			$saved = self::save_product( $p );
			if ( is_array( $saved ) ) {
				$ids[] = $saved['id'];
			}
		}
		if ( $ids ) {
			self::save_layout(
				array(
					'name'      => __( 'Best cordless vacuums', 'devenzi-product-boxes' ),
					'products'  => $ids,
					'highlight' => $ids[0],
				)
			);
		}
		update_option( 'devenzi_showroom_seeded', 1, false );
	}

	/** Tags allowed in the short description: bold, italic and links. */
	const RICH_TAGS = array(
		'strong' => array(),
		'b'      => array(),
		'em'     => array(),
		'i'      => array(),
		'a'      => array( 'href' => true ),
	);

	public static function rich_text( $value ) {
		$html = wp_kses( str_replace( array( "\r", "\n" ), ' ', (string) $value ), self::RICH_TAGS );
		$html = preg_replace( '/<br\s*\/?>/i', ' ', $html );
		return trim( preg_replace( '/\s+/', ' ', $html ) );
	}

	/**
	 * A price as people type it: "1.299,00", "1,299.00", "29,99 €", "$29.99", "12,-". The last separator is the
	 * decimal one; a single one followed by exactly three digits ("1.299") groups thousands, as no price has
	 * three decimals.
	 *
	 * @param mixed $value Typed price.
	 * @return string Price with two decimals, or '' when it is no number.
	 */
	public static function money( $value ) {
		$v = preg_replace( '/[.,]-+\s*$/', '', trim( (string) $value ) );
		$v = preg_replace( '/[^0-9.,]/', '', $v );
		if ( '' === $v ) {
			return '';
		}
		$dot   = strrpos( $v, '.' );
		$comma = strrpos( $v, ',' );
		if ( false !== $dot || false !== $comma ) {
			$pos  = false === $dot ? $comma : ( false === $comma ? $dot : max( $dot, $comma ) );
			$one  = false === $dot || false === $comma; // only one kind of separator
			$many = $one && substr_count( $v, $v[ $pos ] ) > 1;
			$dec  = substr( $v, $pos + 1 );
			if ( $many || ( $one && 3 === strlen( $dec ) ) ) {
				$v = str_replace( array( '.', ',' ), '', $v );
			} else {
				$v = str_replace( array( '.', ',' ), '', substr( $v, 0, $pos ) ) . '.' . $dec;
			}
		}
		return is_numeric( $v ) ? number_format( (float) $v, 2, '.', '' ) : '';
	}

	private static function text_list( $value ) {
		if ( is_string( $value ) ) {
			$value = preg_split( '/\r\n|\n/', $value );
		}
		return array_values( array_filter( array_map( 'sanitize_text_field', (array) $value ), 'strlen' ) );
	}
}

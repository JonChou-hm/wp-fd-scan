<?php
/**
 * Renders all comparison formats for the site and the studio preview.
 *
 * @package Showroom
 */

defined( 'ABSPATH' ) || exit;

class Devenzi_Showroom_Render {

	/** Formats Pro renders. Without Pro, comparisons in them show as cards with the same products. */
	const PRO_FORMATS = array( 'carousel', 'podium', 'shop' );

	/** @var bool */
	protected static $preview = false;

	/** True when the output needs frontend.js. */
	public static $needs_js = false;

	/** True when the output needs clicks.js. */
	public static $counting = false;

	/** True when geo.js may redirect a link to the visitor's Amazon store. */

	/** Click source: 'l' list, 'f' finder result, 't' standalone. */
	protected static $src = 'l';

	/** Comparisons already emitted as structured data on this page. */
	protected static $described = array();

	/** Star kinds in this layout: 'own' (site rating on Amazon products) or 'shop'. */
	protected static $stars = array();

	/** Check dates of the "Also at" prices shown, for the footer. */
	protected static $offer_dates = array();

	/** List products with priced "Also at" offers, for structured data. */
	protected static $also_ids = array();

	/** Rendering a live Amazon search; its products are read-only. */
	protected static $live_list = false;

	/** Product texts editable in the studio, except in live lists. */
	const PRODUCT_FIELDS = array( 'title', 'subtitle', 'badge', 'price', 'old_price', 'features', 'pros', 'cons', 'rating' );

	/** Max further shops per product, cheapest first. */
	const MAX_ALSO = 3;

	/** Id of the finder being rendered; rows and cards get anchors for it. */
	protected static $fin_uid = '';

	/** Slideshow timing per speed: [interval, transition] in ms. */
	const GALLERY_SPEED = array(
		'slow'   => array( 5200, 900 ),
		'normal' => array( 3600, 650 ),
		'fast'   => array( 2400, 450 ),
	);

	public static function column_label( $key ) {
		$labels = array(
			'rank'     => '#',
			'image'    => '',
			'product'  => __( 'Product', 'devenzi-product-boxes' ),
			'rating'   => __( 'Rating', 'devenzi-product-boxes' ),
			'features' => __( 'Highlights', 'devenzi-product-boxes' ),
			'proscons' => __( 'Pros & cons', 'devenzi-product-boxes' ),
			'price'    => __( 'Price', 'devenzi-product-boxes' ),
			'button'   => '',
		);
		return isset( $labels[ $key ] ) ? $labels[ $key ] : '';
	}

	public static function layout( $layout, $preview = false ) {
		if ( ! is_array( $layout ) ) {
			return '';
		}
		self::$preview   = (bool) $preview;
		self::$live_list = Devenzi_Showroom_Store::is_live_list( $layout );

		if ( self::$live_list ) {
			$products = Devenzi_Showroom_Live::products( $layout );
			if ( ! $products && ! self::$preview ) {
				// No fresh results: visitors see nothing, editors get a note.
				self::$live_list = false;
				return self::live_note();
			}
		} else {
			$auto     = Devenzi_Showroom_Store::auto_ids( $layout );
			// Fresh Amazon data is overlaid for display only; stored products stay untouched.
			$products = Devenzi_Showroom_Store::get_products( null === $auto ? $layout['products'] : $auto );
			update_meta_cache( 'post', array_map( 'intval', wp_list_pluck( $products, 'id' ) ) ); // One query for the overlay's meta.
			$products = array_map( array( 'Devenzi_Showroom_Sync', 'overlay' ), $products );
			$products = array_map( array( __CLASS__, 'feed_overlay' ), $products );
			if ( self::offers_on( $layout ) ) {
				$products = array_map( array( __CLASS__, 'stand_in' ), $products );
			}
			// Migrated shortcodes may override title, subtitle or badge for this placement.
			if ( ! empty( $layout['_override'] ) && is_array( $layout['_override'] ) ) {
				foreach ( $products as $k => $p ) {
					if ( isset( $layout['_override'][ $p['id'] ] ) ) {
						$products[ $k ] = array_merge( $p, array_intersect_key( (array) $layout['_override'][ $p['id'] ], array_flip( array( 'title', 'subtitle', 'badge' ) ) ) );
					}
				}
			}
		}
		/**
		 * Whether a format Pro renders is available here.
		 *
		 * @param bool   $on     False.
		 * @param string $format carousel, podium or shop.
		 */
		if ( in_array( $layout['format'], self::PRO_FORMATS, true ) && ! apply_filters( 'devenzi_showroom_format_available', false, $layout['format'] ) ) {
			$layout['format'] = 'cards';
		}
		$style    = $layout['style'];
		$columns  = array_values(
			array_filter(
				$layout['columns'],
				static function ( $c ) {
					// Live lists have no ratings or pros/cons; the API provides none.
					return ! empty( $c['visible'] ) && ! ( self::$live_list && in_array( $c['key'], array( 'rating', 'proscons' ), true ) );
				}
			)
		);

		$classes = array(
			'afs',
			'afs--' . $layout['format'],
			'afs--preset-' . $style['preset'],
			'afs--m-' . $layout['options']['mobile'],
			'afs--mark-' . $style['el']['featMarker'],
			'afs--save-' . $style['el']['saveStyle'],
			'afs--gal-' . $style['el']['imgEffect'],
		);
		if ( ! $style['el']['imgDots'] ) {
			$classes[] = 'afs--gal-nodots';
		}
		foreach ( array(
			'saveShow'    => 'afs--no-save',
			'oldShow'     => 'afs--no-old',
			'starNum'     => 'afs--no-num',
			'starReviews' => 'afs--no-reviews',
		) as $key => $off ) {
			if ( ! $style['el'][ $key ] ) {
				$classes[] = $off;
			}
		}
		$vars = '';
		foreach ( self::vars( $style ) as $k => $v ) {
			$vars .= $k . ':' . $v . ';';
		}

		$speed = self::GALLERY_SPEED[ $style['el']['imgSpeed'] ];
		$vars .= '--afs-gal-iv:' . $speed[0] . 'ms;--afs-gal-t:' . $speed[1] . 'ms;';
		$gal   = ' data-afs-gal-auto="' . ( $style['el']['imgAuto'] ? '1' : '0' ) . '" data-afs-gal-interval="' . (int) $speed[0] . '"';

		// Count clicks on the site only; single products (id 0) share one bucket.
		$count = ! self::$preview && isset( $layout['id'] ) && Devenzi_Showroom_Clicks::active();
		self::$src = empty( $layout['id'] ) ? 't' : 'l';
		if ( $count ) {
			self::$counting = true;
		}
		self::$stars       = array();
		self::$offer_dates = array();
		self::$also_ids    = array();
		$html  = '<div class="' . esc_attr( implode( ' ', $classes ) ) . '" style="' . esc_attr( $vars ) . '"' . $gal . ( $count ? Devenzi_Showroom_Clicks::begin( $layout['id'] ) : '' ) . self::attr( 'root' ) . '>';
		// The "Ad" label opens the comparison.
		$html .= $products && 'top' === Devenzi_Showroom_Settings::get( 'adAt' ) && self::any_paid( $products ) ? '<p class="afs-ad afs-ad--top">' . esc_html( Devenzi_Showroom_Settings::ad_label() ) . '</p>' : '';
		/**
		 * The product finder above a comparison (Pro), or ''.
		 *
		 * @param string $html     ''.
		 * @param array  $products The products shown.
		 * @param array  $layout   The comparison.
		 */
		$html .= (string) apply_filters( 'devenzi_showroom_render_finder', '', $products, $layout );

		if ( ! $products ) {
			if ( self::$live_list ) {
				$html .= self::live_empty( $layout );
			} elseif ( self::$preview && Devenzi_Showroom_Store::fills_itself( $layout ) ) {
				// Self-filling shop: an add button would have no effect.
				$html .= '<p class="afs-shop-empty">' . esc_html( 'cat' === $layout['options']['shopSource'] ? __( 'Tick at least one category on the right.', 'devenzi-product-boxes' ) : __( 'No products yet.', 'devenzi-product-boxes' ) ) . '</p>';
			} else {
				$html .= self::$preview ? self::add_button( 'afs-add--empty' ) : '';
			}
		} elseif ( 'cards' === $layout['format'] ) {
			$html .= self::cards( $products, $columns, $layout );
		} elseif ( in_array( $layout['format'], self::PRO_FORMATS, true ) ) {
			/**
			 * A comparison in a format Pro renders (carousel, podium, shop).
			 *
			 * @param string $html     ''.
			 * @param array  $products The products.
			 * @param array  $columns  The visible columns.
			 * @param array  $layout   The comparison.
			 */
			$html .= (string) apply_filters( 'devenzi_showroom_render_format', '', $products, $columns, $layout );
		} elseif ( 'box' === $layout['format'] ) {
			$html .= self::box( $products[0], $layout );
		} elseif ( 'row' === $layout['format'] ) {
			$html .= self::one_row( $products[0], $layout );
		} elseif ( 'button' === $layout['format'] ) {
			$html .= self::one_button( $products[0], $layout );
		} else {
			$html .= self::table( $products, $columns, $layout );
		}

		// Single-product formats: footer and schema cover only the product shown.
		$one   = in_array( $layout['format'], array( 'box', 'row', 'button' ), true );
		$seen  = $one ? array_slice( $products, 0, 1 ) : $products;
		$html .= $products ? self::footer( $seen, $layout ) : '';
		if ( $products && $layout['options']['disclosure'] && 'above' === Devenzi_Showroom_Settings::get( 'disclosureAt' ) && self::any_paid( $seen ) ) {
			$open  = strpos( $html, '>' ) + 1;
			$html  = substr( $html, 0, $open ) . '<p class="afs-foot afs-foot--top"' . self::attr( 'foot' ) . '>' . esc_html( Devenzi_Showroom_Settings::disclosure( self::has_amazon( $seen ) ) ) . '</p>' . substr( $html, $open );
		}
		$html .= '</div>';
		$html .= self::schema( $seen, $layout );

		self::$preview   = false;
		self::$live_list = false;
		self::$fin_uid   = '';
		Devenzi_Showroom_Clicks::end();
		return $html;
	}

	/**
	 * Applies a linked shop feed: stock state, and price dates from the last full import.
	 * A stale feed (48 h without a good run) hides its prices from visitors.
	 */
	protected static function feed_overlay( $p ) {
		$ref = Devenzi_Showroom_Feed::live_ref( isset( $p['feed'] ) ? $p['feed'] : null );
		if ( ! $ref || Devenzi_Showroom_Store::is_amazon( $p ) ) {
			return $p;
		}
		if ( isset( $p['stock'] ) && in_array( $p['stock'], array( 'out', 'gone' ), true ) ) {
			$p['_unavailable'] = true;
		} elseif ( '' !== (string) $p['price'] && ! empty( $p['feed_price'] ) ) {
			if ( ! Devenzi_Showroom_Feed::stale( $ref['f'] ) ) {
				$p['price_checked'] = max( (int) $p['price_checked'], Devenzi_Showroom_Feed::confirmed( $ref['f'] ) );
			} elseif ( ! self::$preview ) {
				$p['price']     = '';
				$p['old_price'] = '';
			}
		}
		return $p;
	}

	/**
	 * Sold out at the main shop: the cheapest further shop in stock takes over link and price.
	 * Visitors only; the studio shows the product unchanged.
	 */
	public static function stand_in( $p ) {
		$out = ! empty( $p['_unavailable'] ) || ( ! empty( $p['_live'] ) && '' === (string) $p['price'] );
		if ( ! $out || self::$preview ) {
			return $p;
		}
		$offers = Devenzi_Showroom_Store::offers_of( $p ); // In stock only, cheapest first.
		if ( ! $offers ) {
			return $p;
		}
		$o          = $offers[0];
		$from       = Devenzi_Showroom_Store::shop_of( $p );
		$was_amazon = Devenzi_Showroom_Store::is_amazon( $p );
		if ( $was_amazon ) {
			// Amazon images may only link to Amazon, so the placeholder takes over.
			if ( ! empty( $p['_amazon_img'] ) ) {
				$p['images'] = array();
				$p['image']  = '';
			}
			// Stars stay the site's own rating; the review count is likely Amazon's.
			$p['reviews']    = 0;
			$p['_own_stars'] = true;
			// Undo the currency the Amazon overlay set.
			if ( isset( $p['_own_currency'] ) ) {
				$p['currency'] = $p['_own_currency'];
			}
		}
		unset( $p['_unavailable'], $p['_live'], $p['_amazon_url'], $p['_amazon_img'] );
		$p['url']           = (string) $o['url'];
		$p['asin']          = $o['amazon'] ? Devenzi_Showroom_Store::asin_from_url( $o['url'] ) : '';
		$p['shop']          = $o['amazon'] ? '' : (string) $o['name'];
		$p['price']         = $o['amazon'] ? '' : (string) $o['price'];
		$p['old_price']     = '';
		$p['price_checked'] = (int) $o['checked'];
		$p['feed']          = $o['feed'];
		$p['stock']         = $o['stock'];
		$p['feed_price']    = ! empty( $o['feed_price'] );
		// Drop the stand-in from "Also at", and Amazon too if it had no offer.
		$p['offers']        = array_values(
			array_filter(
				(array) $p['offers'],
				static function ( $x ) use ( $o, $was_amazon ) {
					if ( ! is_array( $x ) || ! isset( $x['url'] ) ) {
						return true;
					}
					return (string) $x['url'] !== (string) $o['url'] && ! ( $was_amazon && Devenzi_Showroom_Store::is_amazon( array( 'url' => (string) $x['url'], 'asin' => '' ) ) );
				}
			)
		);
		$p['_stand_in']     = $from;
		return $p;
	}

	/** Pro: the attribute that lets a link go to the visitor's own Amazon store, else ''. */
	protected static function geo_attr( $p, $url ) {
		/**
		 * Extra attributes of a partner link (Pro: Amazon store by country).
		 *
		 * @param string $attr    ''.
		 * @param array  $p       The product or offer.
		 * @param string $url     The link.
		 * @param bool   $preview Studio preview.
		 */
		return (string) apply_filters( 'devenzi_showroom_link_geo', '', $p, $url, self::$preview );
	}

	/** Whether the stars are the site's own rating (Amazon products, also with a stand-in). */
	protected static function own_stars( $p ) {
		return Devenzi_Showroom_Store::is_amazon( $p ) || ! empty( $p['_own_stars'] );
	}

	/**
	 * A product as visitors see it in text links: Amazon overlay, feed and stand-in shop.
	 */
	public static function for_visitors( $p ) {
		return self::stand_in( self::feed_overlay( Devenzi_Showroom_Sync::overlay( $p ) ) );
	}

	/**
	 * schema.org availability, known only from feeds. Out-of-stock shops show no price and get no Offer.
	 */
	protected static function availability( $e ) {
		if ( ! Devenzi_Showroom_Feed::live_ref( isset( $e['feed'] ) ? $e['feed'] : null ) ) {
			return '';
		}
		return isset( $e['stock'] ) && 'in' === $e['stock'] ? 'https://schema.org/InStock' : '';
	}

	/**
	 * Studio only: why a live list is empty, plus a load button handled by Preview.js.
	 */
	protected static function live_empty( $layout ) {
		$status = Devenzi_Showroom_Live::status( Devenzi_Showroom_Live::query( $layout['options']['amazon'] ) );
		$h      = '<div class="afs-shop-empty afs-live-empty"><p>' . esc_html__( 'No products from Amazon yet.', 'devenzi-product-boxes' ) . '</p>';
		if ( 'error' === $status['state'] && '' !== $status['error'] ) {
			$h .= '<p class="afs-live-error">' . esc_html( $status['error'] ) . '</p>';
		}
		if ( ! Devenzi_Showroom_Sync::ready() ) {
			return $h . '<p class="afs-muted">' . esc_html__( 'Needs the Amazon interface – set it up in the settings.', 'devenzi-product-boxes' ) . '</p></div>';
		}
		return $h . '<button type="button" class="afs-live-load" data-afs-live-load>' . esc_html__( 'Load from Amazon now', 'devenzi-product-boxes' ) . '</button></div>';
	}

	/**
	 * Site: an empty live list renders nothing, but editors see a note so the gap gets noticed.
	 */
	protected static function live_note() {
		if ( ! current_user_can( 'edit_posts' ) ) {
			return '';
		}
		return '<p class="afs-live-note">' . esc_html( 'Devenzi Product Boxes: ' . __( 'This Amazon list has no fresh products yet – they come with the next sync. Only editors see this note.', 'devenzi-product-boxes' ) ) . '</p>';
	}

	/* Formats */

	protected static function table( $products, $columns, $layout ) {
		$h = '<div class="afs-scroll"><table class="afs-table"><thead><tr>';
		foreach ( $columns as $c ) {
			$label = '' !== $c['label'] ? $c['label'] : self::column_label( $c['key'] );
			$h    .= '<th scope="col" class="afs-c-' . esc_attr( $c['key'] ) . '"' . self::attr( 'col', array( 'key' => $c['key'] ) ) . '>' . ( '' !== $label ? '<span' . self::field( 'label' ) . '>' . esc_html( $label ) . '</span>' : '' ) . '</th>';
		}
		$h .= '</tr></thead><tbody>';
		// "Also at" goes under the price, or under the button without a price column.
		$keys = wp_list_pluck( $columns, 'key' );
		$at   = in_array( 'price', $keys, true ) ? 'price' : ( in_array( 'button', $keys, true ) ? 'button' : '' );
		foreach ( $products as $i => $p ) {
			$top = (int) $layout['highlight'] === (int) $p['id'];
			$h  .= '<tr class="afs-row' . ( $top ? ' is-top' : '' ) . '"' . self::anchor( $p ) . self::attr( 'row', array( 'product' => $p['id'] ) ) . '>';
			foreach ( $columns as $c ) {
				$label = '' !== $c['label'] ? $c['label'] : self::column_label( $c['key'] );
				$h    .= '<td class="afs-c-' . esc_attr( $c['key'] ) . '" data-label="' . esc_attr( $label ) . '"' . self::attr( 'cell', array( 'key' => $c['key'] ) ) . '>';
				$h    .= self::cell( $c['key'], $p, $i, $layout );
				$h    .= $at === $c['key'] ? self::also( $p, $layout, 'stack' ) : '';
				$h    .= '</td>';
			}
			$h .= '</tr>';
		}
		if ( self::$preview && ! self::$live_list ) {
			$h .= '<tr class="afs-add-row"><td colspan="' . count( $columns ) . '">' . self::add_button() . '</td></tr>';
		}
		return $h . '</tbody></table></div>';
	}

	protected static function card( $p, $i, $columns, $layout, $extra = '', $data = '' ) {
		$top = (int) $layout['highlight'] === (int) $p['id'];
		$h   = '<article class="afs-card' . ( $top ? ' is-top' : '' ) . $extra . '"' . $data . self::anchor( $p ) . self::attr( 'row', array( 'product' => $p['id'] ) ) . '>';
		// Price and button share one buy bar at the bottom, as in the box.
		$keys = wp_list_pluck( $columns, 'key' );
		$buy  = in_array( 'price', $keys, true ) && in_array( 'button', $keys, true );
		$bar  = '';
		// "Also at" fills a line of the buy bar, otherwise it follows the price or button.
		$at = $buy ? '' : ( in_array( 'price', $keys, true ) ? 'price' : ( in_array( 'button', $keys, true ) ? 'button' : '' ) );
		foreach ( $columns as $c ) {
			$cell = '<div class="afs-c-' . esc_attr( $c['key'] ) . '"' . self::attr( 'cell', array( 'key' => $c['key'] ) ) . '>' . self::cell( $c['key'], $p, $i, $layout ) . '</div>';
			if ( $buy && in_array( $c['key'], array( 'price', 'button' ), true ) ) {
				$bar .= $cell;
			} else {
				$h .= $cell . ( $at === $c['key'] ? self::also( $p, $layout, 'line' ) : '' );
			}
		}
		return $h . ( '' !== $bar ? '<div class="afs-card-buy">' . $bar . self::also( $p, $layout, 'line' ) . '</div>' : '' ) . '</article>';
	}

	protected static function cards( $products, $columns, $layout ) {
		$h = '<div class="afs-cards">';
		foreach ( $products as $i => $p ) {
			$h .= self::card( $p, $i, $columns, $layout );
		}
		return $h . self::add_button( 'afs-card afs-add-card' ) . '</div>';
	}

	protected static function box( $p, $layout ) {
		$h  = '<article class="afs-box is-top"' . self::attr( 'row', array( 'product' => $p['id'] ) ) . '>';
		$h .= '<div class="afs-box-media afs-c-image"' . self::attr( 'cell', array( 'key' => 'image' ) ) . '>' . self::cell( 'image', $p, 0, $layout ) . '</div>';
		$h .= '<div class="afs-box-body">';
		// Live lists have no ratings or pros/cons.
		$keys = self::$live_list ? array( 'product', 'features' ) : array( 'product', 'rating', 'features' );
		foreach ( $layout['columns'] as $c ) {
			if ( 'proscons' === $c['key'] && $c['visible'] && ! self::$live_list ) {
				$keys[] = 'proscons';
			}
		}
		foreach ( $keys as $key ) {
			$h .= '<div class="afs-c-' . $key . '"' . self::attr( 'cell', array( 'key' => $key ) ) . '>' . self::cell( $key, $p, 0, $layout ) . '</div>';
		}
		$h .= '<div class="afs-box-buy">';
		foreach ( array( 'price', 'button' ) as $key ) {
			$h .= '<div class="afs-c-' . $key . '"' . self::attr( 'cell', array( 'key' => $key ) ) . '>' . self::cell( $key, $p, 0, $layout ) . '</div>';
		}
		return $h . self::also( $p, $layout, 'line' ) . '</div></div></article>';
	}

	/** One product in one line: image, name and stars, price and button. */
	protected static function one_row( $p, $layout ) {
		$h  = '<article class="afs-one"' . self::attr( 'row', array( 'product' => $p['id'] ) ) . '>';
		$h .= '<div class="afs-one-media afs-c-image">' . self::cell( 'image', $p, 0, $layout ) . '</div>';
		$h .= '<div class="afs-one-body"><div class="afs-c-product">' . self::cell( 'product', $p, 0, $layout ) . '</div>';
		$h .= $p['rating'] ? '<div class="afs-c-rating">' . self::cell( 'rating', $p, 0, $layout ) . '</div>' : '';
		// "Also at" sits under the name to keep the buy column narrow.
		$h .= self::also( $p, $layout, 'line' );
		$h .= '</div><div class="afs-one-buy"><div class="afs-c-price">' . self::cell( 'price', $p, 0, $layout ) . '</div>';
		return $h . '<div class="afs-c-button">' . self::cell( 'button', $p, 0, $layout ) . '</div></div></article>';
	}

	/** Price and button only, e.g. at the end of a paragraph. */
	protected static function one_button( $p, $layout ) {
		return '<div class="afs-one-btn"' . self::attr( 'row', array( 'product' => $p['id'] ) ) . '><div class="afs-c-price">' . self::cell( 'price', $p, 0, $layout ) . '</div><div class="afs-c-button">' . self::cell( 'button', $p, 0, $layout ) . '</div>' . self::also( $p, $layout, 'line' ) . '</div>';
	}

	/**
	 * Product link in post text: URL and optional price come from the library.
	 * $inner is the text's own, already filtered HTML.
	 */
	public static function inline_link( $p, $inner, $price ) {
		$url = Devenzi_Showroom_Settings::product_url( $p );
		if ( '' === $url ) {
			return $inner;
		}
		$count = '';
		if ( Devenzi_Showroom_Clicks::active() ) {
			// No surrounding comparison, so the link carries its own click context.
			$count = Devenzi_Showroom_Clicks::begin( 0 ) . Devenzi_Showroom_Clicks::attr( $p['id'], 't' );
			Devenzi_Showroom_Clicks::end();
			self::$counting = true;
		}
		$h = '<a class="afs-pl" href="' . esc_url( $url ) . '"' . Devenzi_Showroom_Settings::link_attrs( $url ) . $count . self::geo_attr( $p, $url ) . '>' . $inner . '</a>';
		$mark = Devenzi_Showroom_Settings::own_url( $url ) ? '' : Devenzi_Showroom_Settings::get( 'textMark' );
		if ( 'star' === $mark ) {
			$h .= '<sup class="afs-ad-star" title="' . esc_attr( Devenzi_Showroom_Settings::ad_label() ) . '">*</sup>';
		}
		// No chip for Amazon (no room for the required date and notice) or for sold-out/stale feed items.
		if ( $price && '' !== $p['price'] && ! Devenzi_Showroom_Store::price_hidden( $p ) && ! Devenzi_Showroom_Store::is_amazon( $p ) && ! ( Devenzi_Showroom_Feed::live_ref( isset( $p['feed'] ) ? $p['feed'] : null ) && in_array( $p['stock'], array( 'out', 'gone' ), true ) ) && ! Devenzi_Showroom_Feed::price_off( $p ) ) {
			$h .= ' <span class="afs-pchip">' . esc_html( self::money( $p['price'], $p['currency'] ) ) . '</span>';
		}
		if ( 'label' === $mark ) {
			$h .= ' <span class="afs-ad-inline">(' . esc_html( Devenzi_Showroom_Settings::ad_label() ) . ')</span>';
		}
		return $h;
	}

	/**
	 * Product name; in live lists it is Amazon's text and must link to its Amazon page.
	 */
	protected static function title( $p ) {
		if ( ! empty( $p['_list'] ) && ! empty( $p['_amazon_url'] ) && ! self::$preview ) {
			return '<a class="afs-title afs-title--live" href="' . esc_url( Devenzi_Showroom_Settings::tag_url( $p['_amazon_url'] ) ) . '"' . Devenzi_Showroom_Settings::link_attrs() . Devenzi_Showroom_Clicks::attr( $p['id'], self::$src ) . '>' . esc_html( $p['title'] ) . '</a>';
		}
		return '<span class="afs-title"' . self::attr( 'title' ) . self::field( 'title' ) . '>' . esc_html( $p['title'] ) . '</span>';
	}

	/** id="…" on a row or card when a finder links to it. */
	protected static function anchor( $p ) {
		return self::$fin_uid ? ' id="' . esc_attr( self::$fin_uid . '-p' . (int) $p['id'] ) . '"' : '';
	}

	/* Cells */

	protected static function cell( $key, $p, $index, $layout ) {
		switch ( $key ) {
			case 'rank':
				return '<span class="afs-rank">' . (int) ( $index + 1 ) . '</span>';

			case 'image':
				// Amazon requires its images to link to the product page.
				if ( ! empty( $p['_amazon_img'] ) && ! self::$preview ) {
					return '<a class="afs-img-link" href="' . esc_url( Devenzi_Showroom_Settings::tag_url( $p['_amazon_url'] ) ) . '"' . Devenzi_Showroom_Settings::link_attrs() . Devenzi_Showroom_Clicks::attr( $p['id'], self::$src ) . ' tabindex="-1" aria-hidden="true">' . self::images( $p, $layout ) . '</a>';
				}
				return self::images( $p, $layout );

			case 'product':
				$top   = (int) $layout['highlight'] === (int) $p['id'];
				$badge = $p['badge'] ? $p['badge'] : ( $top ? __( 'Our pick', 'devenzi-product-boxes' ) : '' );
				$h     = $badge ? '<span class="afs-badge"' . self::attr( 'badge' ) . self::field( 'badge' ) . '>' . esc_html( $badge ) . '</span>' : self::ghost( 'span', 'afs-badge', 'badge', __( 'Badge', 'devenzi-product-boxes' ) );
				$h    .= self::title( $p );
				if ( $p['subtitle'] ) {
					// Links in the description are affiliate links too.
					$sub = str_replace( '<a ', '<a' . Devenzi_Showroom_Settings::link_attrs() . Devenzi_Showroom_Clicks::attr( $p['id'], self::$src ) . ' ', wp_kses( $p['subtitle'], Devenzi_Showroom_Store::RICH_TAGS ) );
					$h  .= '<span class="afs-sub"' . self::field( 'subtitle' ) . '>' . $sub . '</span>';
				} else {
					$h .= self::ghost( 'span', 'afs-sub', 'subtitle', __( 'Short description', 'devenzi-product-boxes' ) );
				}
				return $h;

			case 'rating':
				if ( ! $p['rating'] ) {
					return self::$preview ? '<span class="afs-rating afs-ghost-stars"><span class="afs-stars" style="--afs-fill:0%"' . self::field( 'rating' ) . '></span></span>' : '<span class="afs-muted afs-none">–</span>';
				}
				$pct = (float) $p['rating'] / 5 * 100;
				// On Amazon products the stars are our own rating; Amazon's reviews may not be shown.
				$amz = self::own_stars( $p );
				self::$stars[ $amz ? 'own' : 'shop' ] = true;
				/* translators: %s: rating */
				$say = $amz ? __( 'Our rating: %s out of 5', 'devenzi-product-boxes' ) : __( '%s out of 5 stars', 'devenzi-product-boxes' );
				$h   = '<span class="afs-rating" aria-label="' . esc_attr( sprintf( $say, number_format_i18n( $p['rating'], 1 ) ) ) . '">';
				$h  .= '<span class="afs-stars" style="--afs-fill:' . esc_attr( $pct ) . '%"' . self::field( 'rating' ) . '></span>';
				$h  .= '<span class="afs-rating-num">' . esc_html( number_format_i18n( $p['rating'], 1 ) ) . '</span>';
				if ( $p['reviews'] && ( ! $amz || self::$preview ) ) {
					$h .= '<span class="afs-muted' . ( $amz ? ' afs-amz-only' : '' ) . '"' . ( $amz ? self::amz_hint( __( 'Amazon does not allow review counts on other sites – not shown on the website.', 'devenzi-product-boxes' ) ) : '' ) . '>(' . esc_html( number_format_i18n( $p['reviews'] ) ) . ')</span>';
				}
				return $h . '</span>';

			case 'proscons':
				$pc = self::point_list( $p, 'pros', 'afs-pros', __( 'Pros', 'devenzi-product-boxes' ) ) . self::point_list( $p, 'cons', 'afs-cons', __( 'Cons', 'devenzi-product-boxes' ) );
				return '' !== $pc ? '<div class="afs-pc">' . $pc . '</div>' : '';

			case 'features':
				if ( ! $p['features'] ) {
					return self::ghost( 'ul', 'afs-features', 'features', '<li>' . esc_html__( 'Highlights', 'devenzi-product-boxes' ) . '</li>', true );
				}
				$h = '<ul class="afs-features"' . self::field( 'features' ) . self::shown( $p['features'], 5 ) . '>';
				foreach ( array_slice( $p['features'], 0, 5 ) as $f ) {
					$h .= '<li>' . esc_html( $f ) . '</li>';
				}
				return $h . '</ul>';

			case 'price':
				$hidden = Devenzi_Showroom_Store::price_hidden( $p );
				if ( $hidden && ! self::$preview ) {
					$url = Devenzi_Showroom_Settings::product_url( $p );
					if ( '' === $url ) {
						return '<span class="afs-muted">' . esc_html__( 'Check price', 'devenzi-product-boxes' ) . '</span>';
					}
					return '<a class="afs-price-shop" href="' . esc_url( $url ) . '"' . Devenzi_Showroom_Settings::link_attrs() . Devenzi_Showroom_Clicks::attr( $p['id'], self::$src ) . self::geo_attr( $p, $url ) . self::attr( 'shopprice' ) . '>' . esc_html__( 'See price on Amazon', 'devenzi-product-boxes' ) . '</a>';
				}
				if ( ! empty( $p['_unavailable'] ) && ! self::$preview ) {
					return '<span class="afs-muted afs-unavail">' . esc_html__( 'Currently unavailable', 'devenzi-product-boxes' ) . '</span>';
				}
				// Live Amazon price: shown with its timestamp, never editable.
				if ( ! empty( $p['_live'] ) ) {
					if ( '' === $p['price'] ) {
						return '<span class="afs-muted afs-unavail">' . esc_html__( 'Currently unavailable', 'devenzi-product-boxes' ) . '</span>';
					}
					// Amazon content must link to Amazon; the studio shows plain text.
					$h = self::$preview
						? '<span class="afs-price afs-price--live" title="' . esc_attr( sprintf( /* translators: %s: time */ __( 'From Amazon, as of %s – refreshed every hour', 'devenzi-product-boxes' ), wp_date( get_option( 'time_format' ), $p['_live'] ) ) ) . '">' . esc_html( self::money( $p['price'], $p['currency'] ) ) . '</span>'
						: '<a class="afs-price afs-price--live" href="' . esc_url( Devenzi_Showroom_Settings::tag_url( $p['_amazon_url'] ) ) . '"' . Devenzi_Showroom_Settings::link_attrs() . Devenzi_Showroom_Clicks::attr( $p['id'], self::$src ) . '>' . esc_html( self::money( $p['price'], $p['currency'] ) ) . '</a>';
					if ( '' !== $p['old_price'] && (float) $p['old_price'] > 0 ) {
						$save = round( ( 1 - (float) $p['price'] / (float) $p['old_price'] ) * 100 );
						$h   .= '<span class="afs-old"><s>' . esc_html( self::money( $p['old_price'], $p['currency'] ) ) . '</s> <span class="afs-save"' . self::attr( 'save' ) . '>−' . (int) $save . '%</span></span>';
					}
					return $h;
				}
				// Hidden prices stay editable in the studio because the finder's budget uses them.
				$amz = $hidden ? ' afs-amz-only' : '';
				$tip = $hidden ? self::amz_hint( __( 'Amazon allows its prices on other sites only through its interface. Visitors see “See price on Amazon” instead.', 'devenzi-product-boxes' ) ) : '';
				if ( '' === $p['price'] ) {
					return self::$preview ? self::ghost( 'span', 'afs-price', 'price', __( 'Price', 'devenzi-product-boxes' ) ) : '<span class="afs-muted">' . esc_html__( 'Check price', 'devenzi-product-boxes' ) . '</span>';
				}
				$h = '<span class="afs-price' . $amz . '"' . $tip . self::field( 'price', $p['price'] ) . '>' . esc_html( self::money( $p['price'], $p['currency'] ) ) . '</span>';
				if ( ! empty( $p['_stand_in'] ) ) {
					/* translators: %s: shop name */
					$h .= '<span class="afs-muted afs-via">' . esc_html( sprintf( __( 'at %s', 'devenzi-product-boxes' ), Devenzi_Showroom_Store::shop_of( $p ) ) ) . '</span>';
				}
				if ( '' !== $p['old_price'] && (float) $p['old_price'] > (float) $p['price'] ) {
					$save = round( ( 1 - (float) $p['price'] / (float) $p['old_price'] ) * 100 );
					$h   .= '<span class="afs-old' . $amz . '"' . $tip . '><s' . self::field( 'old_price', $p['old_price'] ) . '>' . esc_html( self::money( $p['old_price'], $p['currency'] ) ) . '</s> <span class="afs-save"' . self::attr( 'save' ) . '>−' . (int) $save . '%</span></span>';
				} else {
					$h .= '<span class="afs-old">' . self::ghost( 'span', '', 'old_price', __( 'Was price', 'devenzi-product-boxes' ) ) . '</span>';
				}
				return $h;

			case 'button':
				$own   = isset( $layout['buttons'][ (int) $p['id'] ] ) ? $layout['buttons'][ (int) $p['id'] ] : null;
				$b     = $own ? $own : $layout['style']['button'];
				$css   = '';
				if ( $own ) {
					foreach ( self::button_vars( $own ) as $k => $v ) {
						$css .= $k . ':' . $v . ';';
					}
				}
				$label = '' !== $b['label'] ? $b['label'] : __( 'View deal', 'devenzi-product-boxes' );
				$url   = Devenzi_Showroom_Settings::product_url( $p );
				$url   = '' !== $url ? $url : '#';
				// The Amazon preset label only fits links that actually go to Amazon.
				if ( ! empty( $b['presetLabel'] ) && '#' !== $url && ! Devenzi_Showroom_Store::is_amazon( array( 'url' => $url ) ) ) {
					$label = __( 'View deal', 'devenzi-product-boxes' );
				}
				$text  = '<span' . self::field( 'btnlabel' ) . '>' . esc_html( $label ) . '</span>';
				$icon  = self::icon( $b['icon'] );
				$inner = 'left' === $b['iconPos'] ? $icon . $text : $text . $icon;
				$count = '#' !== $url ? Devenzi_Showroom_Clicks::attr( $p['id'], self::$src ) : '';
				// Ad label right at the button, if configured.
				$ad = 'button' === Devenzi_Showroom_Settings::get( 'adAt' ) && ! Devenzi_Showroom_Settings::own_url( $url ) ? '<span class="afs-ad">' . esc_html( Devenzi_Showroom_Settings::ad_label() ) . '</span>' : '';
				return $ad . '<a class="afs-btn afs-btn--' . esc_attr( $b['size'] ) . ( $own ? ' is-own' : '' ) . '" href="' . esc_url( $url ) . '"' . Devenzi_Showroom_Settings::link_attrs( $url ) . $count . ( '#' !== $url ? self::geo_attr( $p, $url ) : '' ) . ( $css ? ' style="' . esc_attr( $css ) . '"' : '' ) . self::attr( 'button' ) . '>' . $inner . '</a>';
		}
		return '';
	}

	protected static function footer( $products, $layout ) {
		$parts = array();
		// Show the oldest visible price date, not the newest.
		$dates = array();
		$live  = array();
		foreach ( $products as $p ) {
			if ( Devenzi_Showroom_Store::price_hidden( $p ) ) {
				continue;
			}
			if ( ! empty( $p['_live'] ) ) {
				$live[] = (int) $p['_live']; // Amazon's timestamp, with or without a price.
			} elseif ( '' !== $p['price'] && empty( $p['_unavailable'] ) ) {
				$dates[] = (int) $p['price_checked'];
			}
		}
		$dates = array_merge( $dates, self::$offer_dates );
		$fmt = get_option( 'date_format' ) . ', ' . get_option( 'time_format' );
		if ( $layout['options']['priceStamp'] && $dates ) {
			$oldest  = min( $dates );
			$parts[] = sprintf(
				/* translators: %s: date and time */
				__( 'Prices as of %s', 'devenzi-product-boxes' ),
				wp_date( $fmt, $oldest ? $oldest : time() )
			);
		}
		// Amazon requires the timestamp and this disclaimer with its prices.
		if ( $live ) {
			$parts[] = sprintf(
				/* translators: %s: date and time */
				__( 'Amazon prices as of %s', 'devenzi-product-boxes' ),
				wp_date( $fmt, min( $live ) )
			);
			$parts[] = __( 'Product prices and availability are accurate as of the date/time indicated and are subject to change.', 'devenzi-product-boxes' );
		}
		if ( ! empty( self::$stars['own'] ) ) {
			$parts[] = empty( self::$stars['shop'] ) ? __( 'Stars: our own rating', 'devenzi-product-boxes' ) : __( 'Stars on Amazon products: our own rating', 'devenzi-product-boxes' );
		}
		if ( $layout['options']['disclosure'] && 'above' !== Devenzi_Showroom_Settings::get( 'disclosureAt' ) && self::any_paid( $products ) ) {
			$parts[] = Devenzi_Showroom_Settings::disclosure( self::has_amazon( $products ) );
		}
		if ( ! $parts ) {
			return '';
		}
		return '<p class="afs-foot"' . self::attr( 'foot' ) . '>' . esc_html( implode( ' · ', $parts ) ) . '</p>';
	}

	/** Whether any link (own or further shop) leads to Amazon. */
	/** Whether any product links elsewhere – links to this site's own pages are no ads. */
	protected static function any_paid( $products ) {
		foreach ( $products as $p ) {
			if ( ! Devenzi_Showroom_Settings::own_url( Devenzi_Showroom_Settings::product_url( $p ) ) ) {
				return true;
			}
			foreach ( isset( $p['offers'] ) && is_array( $p['offers'] ) ? $p['offers'] : array() as $o ) {
				if ( is_array( $o ) && ! Devenzi_Showroom_Settings::own_url( Devenzi_Showroom_Settings::offer_url( $o ) ) ) {
					return true;
				}
			}
		}
		return false;
	}

	protected static function has_amazon( $products ) {
		foreach ( $products as $p ) {
			if ( Devenzi_Showroom_Store::any_amazon( $p ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Structured data: an ItemList, or one Product for single formats. Only visible data:
	 * offers need a shown price, stars only count as the site's own review.
	 */
	protected static function schema( $products, $layout ) {
		if ( self::$preview || ! $products || ! Devenzi_Showroom_Settings::get( 'schema' ) ) {
			return '';
		}
		// Emit each comparison once per page, even if block and shortcode both render it.
		// Live list items all have ids -1, -2 …, so key those by ASIN.
		if ( self::$live_list ) {
			$key = md5( wp_json_encode( wp_list_pluck( $products, 'asin' ) ) );
		} else {
			$key = ! empty( $layout['id'] ) ? (int) $layout['id'] : md5( wp_json_encode( wp_list_pluck( $products, 'id' ) ) );
		}
		if ( isset( self::$described[ $key ] ) ) {
			return '';
		}
		self::$described[ $key ] = true;
		$items = array();
		// The button format shows no stars, text or image, so the data leaves them out too.
		$lean = 'button' === $layout['format'];
		foreach ( array_slice( $products, 0, 100 ) as $p ) {
			// "Also at" offers only where rendered (not in the podium's mini rows).
			$items[] = self::schema_product( $p, $lean, isset( self::$also_ids[ (int) $p['id'] ] ) );
		}
		if ( in_array( $layout['format'], array( 'box', 'row', 'button' ), true ) ) {
			$data = array( '@context' => 'https://schema.org' ) + $items[0];
		} else {
			$list = array();
			foreach ( $items as $i => $item ) {
				$list[] = array(
					'@type'    => 'ListItem',
					'position' => $i + 1,
					'item'     => $item,
				);
			}
			$data = array(
				'@context'        => 'https://schema.org',
				'@type'           => 'ItemList',
				'numberOfItems'   => count( $list ),
				'itemListElement' => $list,
			);
			if ( '' !== $layout['name'] ) {
				$data = array_slice( $data, 0, 2 ) + array( 'name' => $layout['name'] ) + $data;
			}
			if ( in_array( $layout['format'], array( 'table', 'podium' ), true ) ) {
				$data['itemListOrder'] = 'https://schema.org/ItemListOrderAscending';
			}
		}
		return '<script type="application/ld+json">' . wp_json_encode( $data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP ) . '</script>';
	}

	protected static function schema_product( $p, $lean = false, $also = false ) {
		$item   = array(
			'@type' => 'Product',
			'name'  => $p['title'],
		);
		$offers = self::schema_offers( $p, $lean, $also );
		if ( $lean ) {
			if ( $offers ) {
				$item['offers'] = $offers;
			}
			return $item;
		}
		$desc = trim( wp_strip_all_tags( (string) $p['subtitle'] ) );
		if ( '' !== $desc ) {
			$item['description'] = $desc;
		}
		// Amazon images are display-only and may not go into structured data.
		$imgs = ! empty( $p['_amazon_img'] ) ? array() : ( isset( $p['images'] ) && $p['images'] ? $p['images'] : ( $p['image'] ? array( $p['image'] ) : array() ) );
		if ( $imgs ) {
			$item['image'] = $imgs[0];
		}
		if ( '' !== $p['category'] ) {
			$item['category'] = $p['category'];
		}
		if ( $offers ) {
			$item['offers'] = $offers;
		}
		// Stars become the site's own review only when unambiguous, never third-party ratings.
		if ( $p['rating'] && ( self::own_stars( $p ) || ! $p['reviews'] ) ) {
			$item['review'] = array(
				'@type'        => 'Review',
				'reviewRating' => array(
					'@type'       => 'Rating',
					'ratingValue' => (float) $p['rating'],
					'bestRating'  => 5,
					'worstRating' => 1,
				),
				'author'       => array(
					'@type' => 'Organization',
					'name'  => html_entity_decode( get_bloginfo( 'name' ), ENT_QUOTES, get_bloginfo( 'charset' ) ),
				),
			);
		}
		return $item;
	}

	/**
	 * Offers for schema.org: the visible own price plus, with $also, the shown further shops.
	 * One price is an Offer, several an AggregateOffer; null without any price.
	 */
	protected static function schema_offers( $p, $lean, $also ) {
		$list = array();
		$main = self::main_price( $p );
		if ( '' !== $main ) {
			$offer = array(
				'@type'         => 'Offer',
				'price'         => $main,
				'priceCurrency' => $p['currency'],
			);
			$avail = self::availability( $p );
			if ( '' !== $avail ) {
				$offer['availability'] = $avail;
			}
			$url   = $lean ? '' : Devenzi_Showroom_Settings::product_url( $p );
			if ( '' !== $url ) {
				$offer['url'] = $url;
			}
			$shop = Devenzi_Showroom_Store::shop_of( $p );
			if ( '' !== $shop ) {
				$offer['seller'] = array(
					'@type' => 'Organization',
					'name'  => $shop,
				);
			}
			$list[] = $offer;
		}
		$offers = $also ? array_slice( Devenzi_Showroom_Store::offers_of( $p ), 0, self::MAX_ALSO ) : array();
		foreach ( $offers as $o ) {
			$price = self::offer_price( $o );
			if ( '' === $price ) {
				continue;
			}
			$offer = array(
				'@type'         => 'Offer',
				'price'         => $price,
				'priceCurrency' => $p['currency'],
			);
			$avail = self::availability( $o );
			if ( '' !== $avail ) {
				$offer['availability'] = $avail;
			}
			if ( ! $lean ) {
				$offer['url'] = Devenzi_Showroom_Settings::offer_url( $o );
			}
			$offer['seller'] = array(
				'@type' => 'Organization',
				'name'  => $o['name'],
			);
			$list[]          = $offer;
		}
		if ( ! $list ) {
			return null;
		}
		if ( 1 === count( $list ) ) {
			if ( $lean && '' !== $main ) {
				unset( $list[0]['seller'] ); // Lean output: price and currency only.
			}
			return $list[0];
		}
		$prices = array_map( 'floatval', wp_list_pluck( $list, 'price' ) );
		return array(
			'@type'         => 'AggregateOffer',
			'lowPrice'      => $list[ array_search( min( $prices ), $prices, true ) ]['price'],
			'highPrice'     => $list[ array_search( max( $prices ), $prices, true ) ]['price'],
			'offerCount'    => count( $list ),
			'priceCurrency' => $p['currency'],
			'offers'        => $list,
		);
	}

	/** Studio only: why a value is not shown on the website. */
	protected static function amz_hint( $text ) {
		return self::$preview ? ' title="' . esc_attr( $text ) . '"' : '';
	}

	/** Pros or cons as a list (editable in the studio, placeholder when empty). */
	protected static function point_list( $p, $field, $class, $label ) {
		$items = isset( $p[ $field ] ) ? $p[ $field ] : array();
		if ( ! $items ) {
			return self::ghost( 'ul', $class, $field, '<li>' . esc_html( $label ) . '</li>', true );
		}
		$h = '<ul class="' . esc_attr( $class ) . '" aria-label="' . esc_attr( $label ) . '"' . self::field( $field ) . self::shown( $items, 6 ) . '>';
		foreach ( array_slice( $items, 0, 6 ) as $t ) {
			$h .= '<li>' . esc_html( $t ) . '</li>';
		}
		return $h . '</ul>';
	}

	/**
	 * One image, or a slideshow if there are several and an effect is set.
	 */
	protected static function images( $p, $layout ) {
		$imgs = isset( $p['images'] ) && $p['images'] ? $p['images'] : ( $p['image'] ? array( $p['image'] ) : array() );
		if ( ! $imgs ) {
			return self::placeholder( $p );
		}
		if ( count( $imgs ) < 2 || 'none' === $layout['style']['el']['imgEffect'] ) {
			// No loading="lazy": wp_filter_content_tags sets it by position, and lazy
			// images above the fold hurt LCP.
			// In a frame like the slideshow: the frame has the size, the image fills it (".afs.afs img").
			return '<span class="afs-img afs-img--one"><img src="' . esc_url( $imgs[0] ) . '" alt="' . esc_attr( $p['title'] ) . '" decoding="async"></span>';
		}

		self::$needs_js = true;
		$h    = '<span class="afs-img afs-gal" data-afs-gal role="group" aria-roledescription="' . esc_attr__( 'slideshow', 'devenzi-product-boxes' ) . '" aria-label="' . esc_attr( $p['title'] ) . '">';
		$dots = '';
		foreach ( $imgs as $i => $src ) {
			$h    .= '<img class="afs-gal-i' . ( 0 === $i ? ' is-on' : '' ) . '" src="' . esc_url( $src ) . '" alt="' . esc_attr( 0 === $i ? $p['title'] : '' ) . '"' . ( $i ? ' aria-hidden="true" loading="lazy"' : '' ) . ' decoding="async">';
			$dots .= '<button type="button" class="afs-gal-dot' . ( 0 === $i ? ' is-on" aria-current="true' : '' ) . '" aria-label="' . esc_attr( sprintf( /* translators: 1: image number, 2: count */ __( 'Image %1$d of %2$d', 'devenzi-product-boxes' ), $i + 1, count( $imgs ) ) ) . '"></button>';
		}
		return $h . '<span class="afs-gal-dots">' . $dots . '</span></span>';
	}

	/* Helpers */

	/** Whether "Also at" is shown; on by default for layouts without the option. */
	protected static function offers_on( $layout ) {
		return ! isset( $layout['options']['offers'] ) || ! empty( $layout['options']['offers'] );
	}

	/** The product's own price as visitors see it, or ''. */
	protected static function main_price( $p ) {
		return '' !== $p['price'] && ! Devenzi_Showroom_Store::price_hidden( $p ) && empty( $p['_unavailable'] ) ? (string) $p['price'] : '';
	}

	/** A further shop's visible price; never Amazon's, which needs the API. */
	protected static function offer_price( $o ) {
		return '' !== (string) $o['price'] && empty( $o['amazon'] ) ? (string) $o['price'] : '';
	}

	/**
	 * Lowest price across the own link and further shops, or ''. With $typed the own price
	 * counts even when hidden, as the finder's budget needs it.
	 */
	protected static function low_price( $p, $layout, $typed = false ) {
		if ( $typed ) {
			$low = '' !== $p['price'] && empty( $p['_unavailable'] ) ? (string) $p['price'] : '';
		} else {
			$low = self::main_price( $p );
		}
		if ( self::offers_on( $layout ) ) {
			foreach ( array_slice( Devenzi_Showroom_Store::offers_of( $p ), 0, self::MAX_ALSO ) as $o ) {
				$price = self::offer_price( $o );
				if ( '' !== $price && ( '' === $low || (float) $price < (float) $low ) ) {
					$low = $price;
				}
			}
		}
		return $low;
	}

	/**
	 * "Also at" row, cheapest first; $mode 'stack' or 'line'. Clicks count for the product,
	 * the shop clicked is not recorded.
	 */
	protected static function also( $p, $layout, $mode ) {
		if ( ! self::offers_on( $layout ) ) {
			return '';
		}
		$offers = array_slice( Devenzi_Showroom_Store::offers_of( $p ), 0, self::MAX_ALSO );
		if ( ! $offers ) {
			return '';
		}
		// Highlight the cheapest shop if it beats the own price, or none is shown.
		$main = self::main_price( $p );
		$low  = -1;
		$min  = '';
		foreach ( $offers as $k => $o ) {
			$price = self::offer_price( $o );
			if ( '' !== $price && ( '' === $min || (float) $price < (float) $min ) ) {
				$low = $k;
				$min = $price;
			}
		}
		if ( '' !== $min && '' !== $main && (float) $min >= (float) $main ) {
			$low = -1;
		}
		$h = '<div class="afs-also afs-also--' . esc_attr( $mode ) . '"' . self::attr( 'also' ) . '><span class="afs-also-l">' . esc_html__( 'Also at', 'devenzi-product-boxes' ) . '</span> ';
		foreach ( $offers as $k => $o ) {
			$price = self::offer_price( $o );
			if ( '' !== $price ) {
				// Shown prices feed the footer date and, outside the finder, the structured data.
				self::$offer_dates[] = (int) $o['checked'];
				if ( 'f' !== self::$src ) {
					self::$also_ids[ (int) $p['id'] ] = true;
				}
			}
			$h .= '<a class="afs-also-o' . ( $k === $low ? ' is-low' : '' ) . '" href="' . esc_url( Devenzi_Showroom_Settings::offer_url( $o ) ) . '"' . Devenzi_Showroom_Settings::link_attrs( Devenzi_Showroom_Settings::offer_url( $o ) ) . Devenzi_Showroom_Clicks::attr( $p['id'], self::$src ) . self::geo_attr( $p, Devenzi_Showroom_Settings::offer_url( $o ) ) . '>' . esc_html( $o['name'] )
				. ( '' !== $price ? ' <b class="afs-also-p">' . esc_html( self::money( $price, $p['currency'] ) ) . '</b>' : '' ) . '</a>';
		}
		return $h . '</div>';
	}

	protected static function placeholder( $p ) {
		$hue      = hexdec( substr( md5( $p['title'] ), 0, 2 ) ) / 255 * 360;
		$initials = '';
		foreach ( array_slice( preg_split( '/\s+/', trim( $p['title'] ) ), 0, 2 ) as $w ) {
			$initials .= function_exists( 'mb_substr' ) ? mb_substr( $w, 0, 1 ) : substr( $w, 0, 1 );
		}
		return '<span class="afs-img afs-img--ph" style="--afs-hue:' . (int) $hue . '" aria-hidden="true">' . esc_html( $initials ) . '</span>';
	}

	public static function money( $amount, $currency ) {
		$symbols = array(
			'EUR' => '€',
			'USD' => '$',
			'GBP' => '£',
			'JPY' => '¥',
		);
		$sym     = isset( $symbols[ $currency ] ) ? $symbols[ $currency ] : $currency;
		$num     = number_format_i18n( (float) $amount, 'JPY' === $currency ? 0 : 2 );
		// German-speaking locales put the symbol after the number; codes like CHF or CAD stand apart.
		if ( 0 === strpos( determine_locale(), 'de' ) ) {
			return $num . ' ' . $sym;
		}
		return isset( $symbols[ $currency ] ) ? $sym . $num : $sym . ' ' . $num;
	}

	/**
	 * CSS variables of a style. Mirrored in src/studio/buttons.js (styleVars); keep both identical.
	 */
	/** Variables of one button style (at the root, or on a single button). */
	public static function button_vars( $b ) {
		$bg     = self::color_var( $b['bg'] );
		$clear  = in_array( $b['bg'], array( 'transparent', 'soft' ), true );
		// Effects use the fill colour, or the text colour on transparent buttons.
		$tone   = 'transparent' === $b['bg'] ? 'currentColor' : $bg;
		$hover  = isset( $b['hover'] ) ? $b['hover'] : 'lift';
		$width  = isset( $b['width'] ) ? $b['width'] : '';
		$weight = array(
			'n' => '600',
			'b' => '700',
			'x' => '800',
		);
		return array(
			'--afs-btn-bg'     => $bg,
			'--afs-btn-fg'     => self::color_var( $b['fg'] ),
			'--afs-btn-radius' => $b['radius'] >= 99 ? '999px' : (int) $b['radius'] . 'px',
			'--afs-btn-ring'   => $b['border'] ? 'inset 0 0 0 1.5px ' . ( $clear ? 'currentColor' : 'color-mix(in srgb,' . $bg . ' 82%,#000)' ) : 'inset 0 0 0 0 transparent',
			// Light gloss only; a dark veil turns yellow into olive.
			'--afs-btn-grad'   => $b['gradient'] ? 'linear-gradient(180deg,rgba(255,255,255,.24),rgba(255,255,255,0) 55%,rgba(0,0,0,.05))' : 'none',
			'--afs-btn-shine'  => $b['gradient'] ? 'inset 0 1px 0 rgba(255,255,255,.3)' : 'inset 0 0 0 0 transparent',
			'--afs-btn-shadow' => $b['shadow'] ? '0 1px 2px rgba(15,23,42,.12),0 8px 20px -8px color-mix(in srgb,' . $tone . ' 60%,transparent)' : '0 0 0 transparent',
			'--afs-btn-hy'     => 'lift' === $hover ? '-2px' : '0px',
			'--afs-btn-hx'     => 'slide' === $hover ? '4px' : ( 'none' === $hover ? '0px' : '2px' ),
			'--afs-btn-hfx'    => 'glow' === $hover ? '0 0 0 4px color-mix(in srgb,' . $tone . ' 22%,transparent)' : '0 0 0 transparent',
			'--afs-btn-hb'     => 'none' === $hover ? '1' : '1.05',
			// "initial" lets the format decide (cards: full width, tables: fit).
			'--afs-btn-w'      => 'full' === $width ? '100%' : ( 'fit' === $width ? 'fit-content' : 'initial' ),
			'--afs-btn-weight' => isset( $b['weight'], $weight[ $b['weight'] ] ) ? $weight[ $b['weight'] ] : '700',
			'--afs-btn-tt'     => ! empty( $b['upper'] ) ? 'uppercase' : 'none',
			'--afs-btn-ls'     => ! empty( $b['upper'] ) ? '.05em' : '0',
		);
	}

	public static function vars( $style ) {
		$e = $style['el'];
		return array(
			'--afs-accent'     => $style['accent'],
			'--afs-radius'     => (int) $style['radius'] . 'px',
		) + self::button_vars( $style['button'] ) + array(
			'--afs-badge-bg'     => self::color_var( $e['badgeBg'] ),
			'--afs-badge-fg'     => self::color_var( $e['badgeFg'] ),
			'--afs-badge-radius' => array(
				'pill'   => '999px',
				'round'  => '6px',
				'square' => '2px',
			)[ $e['badgeShape'] ],
			'--afs-badge-tt'     => $e['badgeUpper'] ? 'uppercase' : 'none',
			'--afs-save'         => self::color_var( $e['saveColor'] ),
			// Default ink follows the surrounding text so prices stay readable on dark cards.
			'--afs-price'        => '#0f172a' === strtolower( $e['priceColor'] ) ? 'currentColor' : self::color_var( $e['priceColor'] ),
			'--afs-price-size'   => array(
				's' => '.98em',
				'm' => '1.15em',
				'l' => '1.4em',
			)[ $e['priceSize'] ],
			'--afs-star'         => self::color_var( $e['starColor'] ),
			'--afs-feat'         => self::color_var( $e['featColor'] ),
			'--afs-top'          => self::color_var( $e['topColor'] ),
			'--afs-head'         => self::color_var( $e['headColor'] ),
			'--afs-text'         => self::color_var( $e['textColor'] ),
			'--afs-surface'      => self::color_var( $e['surface'] ),
			'--afs-pro'          => self::color_var( $e['proColor'] ),
			'--afs-con'          => self::color_var( $e['conColor'] ),
			'--afs-fin-bg'       => self::color_var( $e['finderBg'] ),
		);
	}

	protected static function color_var( $value ) {
		$keywords = array(
			''            => 'var(--afs-accent)',
			'accent'      => 'var(--afs-accent)',
			'soft'        => 'var(--afs-soft)',
			'accent-dark' => 'color-mix(in srgb,var(--afs-accent) 70%,#000)',
			'transparent' => 'transparent',
		);
		return isset( $keywords[ $value ] ) ? $keywords[ $value ] : $value;
	}

	/**
	 * Button icons, 24px line icons. Same paths as src/studio/buttons.js.
	 */
	public static function icon( $name ) {
		$paths = array(
			'arrow'    => '<path d="M5 12h14M13 6l6 6-6 6"/>',
			'cart'     => '<path d="M3 4h2l2.3 10.6a1.6 1.6 0 0 0 1.6 1.3h8.4a1.6 1.6 0 0 0 1.5-1.2L20.5 8H6.1"/><circle cx="9.5" cy="19.5" r="1.3"/><circle cx="17" cy="19.5" r="1.3"/>',
			'bag'      => '<path d="M5.5 8h13l-1 12.5h-11L5.5 8Z"/><path d="M9 10V6.5a3 3 0 0 1 6 0V10"/>',
			'tag'      => '<path d="M3.5 12.2V4.5a1 1 0 0 1 1-1h7.7l8.3 8.3-8.7 8.7-8.3-8.3Z"/><circle cx="8" cy="8" r="1.4"/>',
			'external' => '<path d="M14 4h6v6M20 4l-9 9M18 14v5a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V7a1 1 0 0 1 1-1h5"/>',
		);
		if ( ! isset( $paths[ $name ] ) ) {
			return '';
		}
		return '<svg class="afs-i afs-i-' . esc_attr( $name ) . '" viewBox="0 0 24 24" aria-hidden="true">' . $paths[ $name ] . '</svg>';
	}

	/**
	 * Studio only: "+ Add product" at the end of the list, to grow it in place.
	 */
	protected static function add_button( $class = '' ) {
		if ( ! self::$preview || self::$live_list ) {
			return '';
		}
		return '<button type="button" class="afs-add ' . esc_attr( $class ) . '" data-afs-add><span>' . esc_html__( 'Add product', 'devenzi-product-boxes' ) . '</span></button>';
	}

	/**
	 * Studio only: a dashed placeholder for a missing text, editable in place.
	 */
	protected static function ghost( $tag, $class, $field, $label, $label_is_html = false ) {
		if ( ! self::$preview || ( self::$live_list && in_array( $field, self::PRODUCT_FIELDS, true ) ) ) {
			return '';
		}
		return '<' . $tag . ' class="' . esc_attr( trim( $class . ' afs-ghost' ) ) . '"' . self::field( $field, in_array( $field, array( 'price', 'old_price' ), true ) ? '' : null ) . '>' . ( $label_is_html ? $label : esc_html( $label ) ) . '</' . $tag . '>';
	}

	/**
	 * Marks studio-editable text; $raw is the edit value for formatted text (prices).
	 * Product texts in live lists are Amazon's and stay read-only.
	 */
	protected static function field( $name, $raw = null ) {
		if ( ! self::$preview || ( self::$live_list && in_array( $name, self::PRODUCT_FIELDS, true ) ) ) {
			return '';
		}
		return ' data-afs-field="' . esc_attr( $name ) . '"' . ( null !== $raw ? ' data-afs-raw="' . esc_attr( $raw ) . '"' : '' );
	}

	/**
	 * Hands the studio the entries cut off by $max, so editing keeps them.
	 */
	protected static function shown( $items, $max ) {
		return self::$preview && count( $items ) > $max ? " data-afs-rest='" . esc_attr( wp_json_encode( array_values( array_slice( $items, $max ) ), JSON_HEX_QUOT | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_TAG ) ) . "'" : '';
	}

	/**
	 * data-afs-* attributes, only in the studio preview.
	 */
	protected static function attr( $el, $extra = array() ) {
		if ( ! self::$preview ) {
			return '';
		}
		$out = ' data-afs-el="' . esc_attr( $el ) . '"';
		foreach ( $extra as $k => $v ) {
			$out .= ' data-afs-' . esc_attr( $k ) . '="' . esc_attr( $v ) . '"';
		}
		return $out;
	}
}

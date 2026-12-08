<?php
/**
 * Site-wide settings in a single option. Always read through get() so missing
 * keys fall back to defaults.
 *
 * @package Showroom
 */

defined( 'ABSPATH' ) || exit;

class Devenzi_Showroom_Settings {

	const OPTION = 'devenzi_showroom_settings';

	/** Amazon marketplaces: key => domain. */
	const MARKETS = array(
		'de'    => 'amazon.de',
		'com'   => 'amazon.com',
		'co.uk' => 'amazon.co.uk',
		'fr'    => 'amazon.fr',
		'it'    => 'amazon.it',
		'es'    => 'amazon.es',
		'nl'    => 'amazon.nl',
		'at'    => 'amazon.de', // Austria buys on amazon.de.
		'ca'    => 'amazon.ca',
	);

	/** @var array|null */
	private static $cache = null;

	public static function defaults() {
		return array(
			'amazonTag'        => '',
			'amazonMarket'     => 'de',
			'linkNewTab'       => true,
			'linkNofollow'     => true,
			'disclosureText'   => '',
			'disclosureAt'     => 'below',
			'newFormat'        => 'table',
			'newPreset'        => 'clean',
			'newAccent'        => '#0e9f6e',
			'newButton'        => 'accent',
			'removeOnUninstall' => false,
			'countClicks'       => true,
			'clicksConsent'     => false,
			'schema'            => true,
			// German courts require the ad label on the teaser itself.
			'adLabel'           => '',
			'adAt'              => 'none', // none | button | top
			'textMark'          => 'label', // Inline links: none, label or star.
			'setupDone'         => false,
			'linkCheck'         => true,
			// Renders AAWP's [amazon] and Lasso's [lasso] shortcodes with library products.
			'compatShortcodes'  => true,
			// Geo-targeting: marketplace => partner tag.
			'geoTags'           => array(),
			// Currency of new products and of feeds that do not name one.
			'currency'          => self::guess_currency(),
		);
	}

	public static function get( $key = null ) {
		if ( null === self::$cache ) {
			$raw = get_option( self::OPTION, array() );
			$raw = is_array( $raw ) ? $raw : array();
			// The currency is decided once and then kept, so a later change of the site language does not
			// switch feeds to another currency. Sites from before this setting priced everything in EUR.
			if ( ! isset( $raw['currency'] ) ) {
				$raw['currency'] = self::had_products() ? 'EUR' : self::guess_currency();
				update_option( self::OPTION, $raw );
			}
			self::$cache = self::sanitize( $raw );
		}
		return null === $key ? self::$cache : ( isset( self::$cache[ $key ] ) ? self::$cache[ $key ] : null );
	}

	public static function sanitize( $in ) {
		$in  = is_array( $in ) ? $in : array();
		$def = self::defaults();
		$v   = static function ( $k ) use ( $in, $def ) {
			return array_key_exists( $k, $in ) ? $in[ $k ] : $def[ $k ];
		};

		$tag    = preg_replace( '/[^A-Za-z0-9\-_]/', '', (string) $v( 'amazonTag' ) );
		$accent = sanitize_hex_color( (string) $v( 'newAccent' ) );

		return array(
			// Partner tags look like "name-21"; other characters would break the link.
			'amazonTag'         => substr( $tag, 0, 64 ),
			'amazonMarket'      => isset( self::MARKETS[ $v( 'amazonMarket' ) ] ) ? $v( 'amazonMarket' ) : 'de',
			'linkNewTab'        => (bool) $v( 'linkNewTab' ),
			'linkNofollow'      => (bool) $v( 'linkNofollow' ),
			'disclosureText'    => sanitize_text_field( (string) $v( 'disclosureText' ) ),
			'disclosureAt'      => in_array( $v( 'disclosureAt' ), array( 'below', 'above' ), true ) ? $v( 'disclosureAt' ) : 'below',
			'newFormat'         => in_array( $v( 'newFormat' ), Devenzi_Showroom_Store::FORMATS, true ) ? $v( 'newFormat' ) : 'table',
			'newPreset'         => in_array( $v( 'newPreset' ), Devenzi_Showroom_Store::PRESETS, true ) ? $v( 'newPreset' ) : 'clean',
			'newAccent'         => $accent ? $accent : $def['newAccent'],
			'newButton'         => sanitize_key( (string) $v( 'newButton' ) ),
			'removeOnUninstall' => (bool) $v( 'removeOnUninstall' ),
			'countClicks'       => (bool) $v( 'countClicks' ),
			'clicksConsent'     => (bool) $v( 'clicksConsent' ),
			'schema'            => (bool) $v( 'schema' ),
			'adLabel'           => substr( sanitize_text_field( (string) $v( 'adLabel' ) ), 0, 40 ),
			'adAt'              => in_array( $v( 'adAt' ), array( 'none', 'button', 'top' ), true ) ? $v( 'adAt' ) : 'none',
			'textMark'          => in_array( $v( 'textMark' ), array( 'none', 'label', 'star' ), true ) ? $v( 'textMark' ) : 'label',
			'setupDone'         => (bool) $v( 'setupDone' ),
			'linkCheck'         => (bool) $v( 'linkCheck' ),
			'compatShortcodes'  => (bool) $v( 'compatShortcodes' ),
			'geoTags'           => self::geo_tags( $v( 'geoTags' ) ),
			'currency'          => in_array( $v( 'currency' ), Devenzi_Showroom_Feed::CURRENCIES, true ) ? $v( 'currency' ) : $def['currency'],
		);
	}

	/** Whether the site has products or comparisons already – made by a version that knew only EUR. */
	private static function had_products() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- One look, once per site.
		return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type IN (%s, %s) LIMIT 1", Devenzi_Showroom_Store::PRODUCT, Devenzi_Showroom_Store::LAYOUT ) );
	}

	/** The site's likely currency, from its language: en_US → USD, en_GB → GBP, de_CH → CHF … EUR otherwise. */
	public static function guess_currency() {
		$locale = function_exists( 'get_locale' ) ? (string) get_locale() : '';
		$exact  = array(
			'en_US' => 'USD',
			'en_GB' => 'GBP',
			'en_CA' => 'CAD',
			'fr_CA' => 'CAD',
			'en_AU' => 'AUD',
			'de_CH' => 'CHF',
			'de_CH_informal' => 'CHF',
			'fr_CH' => 'CHF',
			'it_CH' => 'CHF',
		);
		if ( isset( $exact[ $locale ] ) ) {
			return $exact[ $locale ];
		}
		$lang = array(
			'pl' => 'PLN',
			'cs' => 'CZK',
			'sv' => 'SEK',
			'nb' => 'NOK',
			'nn' => 'NOK',
			'da' => 'DKK',
			'hu' => 'HUF',
			'ja' => 'JPY',
		);
		$two  = substr( $locale, 0, 2 );
		return isset( $lang[ $two ] ) ? $lang[ $two ] : 'EUR';
	}

	/**
	 * Tags for other Amazon stores (Pro: Amazon store by country). The site's own store keeps its tag so
	 * switching marketplaces does not lose it.
	 */
	private static function geo_tags( $in ) {
		$out = array();
		foreach ( is_array( $in ) ? $in : array() as $market => $tag ) {
			$tag = substr( preg_replace( '/[^A-Za-z0-9\-_]/', '', (string) $tag ), 0, 64 );
			if ( '' === $tag || 'at' === $market || ! isset( self::MARKETS[ $market ] ) ) {
				continue;
			}
			$out[ (string) $market ] = $tag;
		}
		return $out;
	}

	public static function save( $in ) {
		// Merge into the stored value, not the copy from request start, or quick successive saves get lost.
		self::forget();
		$was   = self::get( 'amazonMarket' );
		$clean = self::sanitize( array_merge( self::get(), is_array( $in ) ? $in : array() ) );
		if ( $was !== $clean['amazonMarket'] ) {
			delete_transient( 'devenzi_showroom_amazon_token' ); // The new marketplace may be in another region.
		}
		update_option( self::OPTION, $clean, false );
		self::$cache = $clean;
		if ( $clean['countClicks'] && ! get_option( 'devenzi_showroom_clicks_since' ) ) {
			update_option( 'devenzi_showroom_clicks_since', current_time( 'Y-m-d' ), false );
		}
		return $clean;
	}

	/** Clears all cached copies so the next get() reads the database. */
	private static function forget() {
		self::$cache = null;
		wp_cache_delete( self::OPTION, 'options' );
		$all = wp_cache_get( 'alloptions', 'options' );
		if ( is_array( $all ) && isset( $all[ self::OPTION ] ) ) {
			wp_cache_delete( 'alloptions', 'options' ); // Older installs may still autoload it.
		}
		$not = wp_cache_get( 'notoptions', 'options' );
		if ( is_array( $not ) && isset( $not[ self::OPTION ] ) ) {
			unset( $not[ self::OPTION ] );
			wp_cache_set( 'notoptions', $not, 'options' );
		}
	}

	/* REST API */

	public static function register_rest() {
		register_rest_route(
			Devenzi_Showroom_Rest::NS,
			'/settings',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => static function () {
						return self::get();
					},
					'permission_callback' => array( __CLASS__, 'can_manage' ),
				),
				array(
					'methods'             => 'POST',
					'callback'            => static function ( WP_REST_Request $req ) {
						return self::save( $req->get_json_params() );
					},
					'permission_callback' => array( __CLASS__, 'can_manage' ),
				),
			)
		);
		// Products made before the site currency was set keep their amounts and take the new currency.
		register_rest_route(
			Devenzi_Showroom_Rest::NS,
			'/settings/currency-products',
			array(
				'methods'             => 'POST',
				'callback'            => static function () {
					return array(
						'changed' => Devenzi_Showroom_Store::relabel_currency( self::get( 'currency' ) ),
						'counts'  => (object) Devenzi_Showroom_Store::currency_counts(),
					);
				},
				'permission_callback' => array( __CLASS__, 'can_manage' ),
			)
		);
	}

	/** Site-wide settings are for admins only. */
	public static function can_manage() {
		return current_user_can( 'manage_options' );
	}

	/** The ad notice; with Amazon products the default is the sentence Amazon's Operating Agreement requires. */
	public static function disclosure( $amazon = false ) {
		$text = self::get( 'disclosureText' );
		if ( '' !== $text ) {
			return $text;
		}
		return $amazon ? __( 'As an Amazon Associate I earn from qualifying purchases.', 'devenzi-product-boxes' ) : __( 'Affiliate links: we may earn a commission at no extra cost to you.', 'devenzi-product-boxes' );
	}

	/** Short ad label for buttons and inline links. */
	public static function ad_label() {
		$text = self::get( 'adLabel' );
		return '' !== $text ? $text : __( 'Ad', 'devenzi-product-boxes' );
	}

	/**
	 * Whether a link leads to this site, e.g. to a product of its own shop: no paid link, so it
	 * needs no rel="sponsored", no "Ad" label and no disclosure, and stays in the same tab.
	 */
	public static function own_url( $url ) {
		$host = static function ( $u ) {
			return strtolower( preg_replace( '/^www\./i', '', (string) wp_parse_url( (string) $u, PHP_URL_HOST ) ) );
		};
		$h = $host( $url );
		return '' !== $h && $h === $host( home_url() );
	}

	/** rel and target for product links; $url: links to this site get neither. */
	public static function link_attrs( $url = '' ) {
		if ( '' !== $url && self::own_url( $url ) ) {
			return '';
		}
		$rel = array( 'sponsored', 'noopener' );
		if ( self::get( 'linkNofollow' ) ) {
			$rel[] = 'nofollow';
		}
		return ' rel="' . esc_attr( implode( ' ', $rel ) ) . '"' . ( self::get( 'linkNewTab' ) ? ' target="_blank"' : '' );
	}

	/** Product URL with partner tag; builds an Amazon link when only an ASIN is set. */
	public static function product_url( $p ) {
		$url = isset( $p['url'] ) ? (string) $p['url'] : '';

		if ( '' === $url && ! empty( $p['asin'] ) ) {
			$url = 'https://www.' . self::MARKETS[ self::get( 'amazonMarket' ) ] . '/dp/' . rawurlencode( $p['asin'] );
		}
		return self::tag_url( $url );
	}

	/** Offer URL, tagged like the product link. */
	public static function offer_url( $o ) {
		return self::tag_url( isset( $o['url'] ) ? (string) $o['url'] : '' );
	}

	/**
	 * Adds the partner tag to untagged Amazon links. With Pro, a per-page tracking ID replaces the default
	 * tag but never a custom one, and AWIN links get the page as clickref.
	 */
	/** The Amazon tracking ID of the page being shown (Pro: earnings per page), else ''. */
	public static function page_tag() {
		/**
		 * Tracking ID of the current page.
		 *
		 * @param string $tag ''.
		 */
		return (string) apply_filters( 'devenzi_showroom_page_tag', '' );
	}

	public static function tag_url( $url ) {
		$tag = self::get( 'amazonTag' );
		$url = (string) $url;
		if ( '' === $url ) {
			return $url;
		}
		$host = (string) wp_parse_url( $url, PHP_URL_HOST );
		if ( ! preg_match( '/(^|\.)amazon\.[a-z.]+$/i', $host ) ) {
			/**
			 * A partner link of another network, e.g. with the page as AWIN clickref (Pro).
			 *
			 * @param string $url The link.
			 */
			return (string) apply_filters( 'devenzi_showroom_partner_url', $url );
		}
		parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $args );
		$own = self::page_tag();
		if ( empty( $args['tag'] ) ) {
			$use = '' !== $own ? $own : $tag;
			return '' !== $use ? add_query_arg( 'tag', $use, $url ) : $url;
		}
		if ( '' !== $own && '' !== $tag && $args['tag'] === $tag ) {
			return add_query_arg( 'tag', $own, $url );
		}
		return $url;
	}
}

<?php
/**
 * Turns WooCommerce objects into allowlisted arrays. The ONLY place that
 * builds a request body. Functions are pure over the objects they are given;
 * they read no order, customer, user or stock quantity, and no filters or
 * actions run here. Every key emitted is in integrations/woocommerce/allowlist.json.
 *
 * Every rule fails toward "not judged": unknown becomes null or no offer.
 *
 * @package Alalvera_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

final class Alalvera_WC_Serializer {

	const MAX_OFFERS      = 200;
	const MAX_NAME        = 300;
	const MAX_SKU         = 100;
	const MAX_SHORT       = 5000;
	const MAX_DESCRIPTION = 20000;
	const MAX_PAGES       = 20;
	const MAX_OPTION_TEXT = 100;
	const MAX_ITEM_BYTES  = 60000;

	/**
	 * Plain text, cut to a length (characters), never longer.
	 *
	 * @param mixed $value Any value.
	 * @param int   $max   Length.
	 * @return string
	 */
	public static function plain( $value, $max ) {
		if ( ! is_scalar( $value ) ) {
			return '';
		}
		$text = (string) $value;
		$text = wp_strip_all_tags( $text );
		$squeezed = preg_replace( '/\s+/u', ' ', $text );
		if ( null === $squeezed ) {
			return '';
		}
		return self::cut( trim( $squeezed ), $max );
	}

	/**
	 * Cut to a number of code points (the server counts code points, so an
	 * emoji is one). Without mbstring the cut is by bytes, which is never more
	 * code points, and it always ends on a UTF-8 boundary.
	 *
	 * @param string $text Text.
	 * @param int    $max  Code points.
	 * @return string
	 */
	public static function cut( $text, $max ) {
		if ( function_exists( 'mb_substr' ) ) {
			return mb_substr( $text, 0, $max, 'UTF-8' );
		}
		return self::cut_bytes( $text, $max );
	}

	/**
	 * Cut to at most this many bytes, on a UTF-8 boundary (the way cut() works
	 * without mbstring).
	 *
	 * @param string $text  Text.
	 * @param int    $max   Bytes.
	 * @return string
	 */
	public static function cut_bytes( $text, $max ) {
		if ( strlen( $text ) <= $max ) {
			return $text;
		}
		$cut = substr( $text, 0, $max );
		// The next byte continues a character that the cut split: step back to where that character began.
		if ( ( ord( $text[ $max ] ) & 0xC0 ) === 0x80 ) {
			$end = strlen( $cut );
			while ( $end > 0 && ( ord( $cut[ $end - 1 ] ) & 0xC0 ) === 0x80 ) {
				--$end;
			}
			$cut = substr( $cut, 0, max( 0, $end - 1 ) );
		}
		return $cut;
	}

	/**
	 * Remove shortcodes (registered ones, as WordPress does) before a text is
	 * cut, so the text a guest reads is what is sent, not the shortcode's tag.
	 *
	 * @param mixed $value Any value.
	 * @return mixed
	 */
	public static function without_shortcodes( $value ) {
		return ( is_string( $value ) && function_exists( 'strip_shortcodes' ) ) ? strip_shortcodes( $value ) : $value;
	}

	/**
	 * A decimal string for a price a guest sees.
	 *
	 * @param mixed $value  Number or numeric text.
	 * @param int   $places Decimal places.
	 * @return string|null Null when it is not a number.
	 */
	public static function money( $value, $places ) {
		if ( '' === $value || null === $value || is_bool( $value ) || ! is_numeric( $value ) ) {
			return null;
		}
		return number_format( (float) $value, max( 0, min( 4, (int) $places ) ), '.', '' );
	}

	/**
	 * The stored price as plain digits, unrounded, or null.
	 *
	 * @param mixed $value Stored price.
	 * @return string|null
	 */
	public static function stored_money( $value ) {
		if ( is_int( $value ) ) {
			$value = (string) $value;
		} elseif ( is_float( $value ) && is_finite( $value ) && $value >= 0 && $value < 1.0E+12 ) {
			// Never "1.0E-5": plain digits, then the trailing zeros off.
			$value = rtrim( rtrim( number_format( $value, 8, '.', '' ), '0' ), '.' );
		}
		if ( ! is_string( $value ) || ! preg_match( '/^\d{1,12}(\.\d+)?$/', $value ) ) {
			return null;
		}
		// At most 8 decimals (the server's limit): a longer tail is cut, not rounded.
		$dot = strpos( $value, '.' );
		return false === $dot ? $value : substr( $value, 0, $dot + 9 );
	}

	/**
	 * Why a product is not listed, or null when it is. One function that
	 * everything calls (rule R1).
	 *
	 * @param object $product A WooCommerce product (or a stub).
	 * @return string|null 'not_published', 'password', 'hidden' or null.
	 */
	public static function exclusion( $product ) {
		if ( ! is_object( $product ) ) {
			return 'not_published';
		}
		if ( 'publish' !== $product->get_status() ) {
			return 'not_published';
		}
		if ( self::has_password( $product ) ) {
			return 'password';
		}
		if ( 'hidden' === $product->get_catalog_visibility() ) {
			return 'hidden';
		}
		return null;
	}

	/**
	 * Does the product have a post password? Unknown counts as yes (safe).
	 *
	 * @param object $product Product.
	 * @return bool
	 */
	private static function has_password( $product ) {
		if ( method_exists( $product, 'get_post_password' ) ) {
			return '' !== (string) $product->get_post_password();
		}
		if ( function_exists( 'get_post_field' ) ) {
			return '' !== (string) get_post_field( 'post_password', $product->get_id() );
		}
		return true;
	}

	/**
	 * The product type as we report it (rule R3).
	 *
	 * @param object $product Product.
	 * @return string 'simple', 'variable' or 'other'.
	 */
	public static function type_of( $product ) {
		$type = (string) $product->get_type();
		if ( 'simple' === $type || 'variable' === $type ) {
			return $type;
		}
		return 'other';
	}

	/**
	 * Stock status as WooCommerce states it (never a quantity), or null for
	 * anything unexpected.
	 *
	 * @param object $offer Product or variation.
	 * @return string|null
	 */
	public static function stock_status( $offer ) {
		$status = (string) $offer->get_stock_status();
		return in_array( $status, array( 'instock', 'outofstock', 'onbackorder' ), true ) ? $status : null;
	}

	/**
	 * Does the price a guest sees depend on who or where the guest is?
	 * Only "taxes off" and "taxes on with default address none or base" count
	 * as one price; anything else fails toward varies (rules R11, R12).
	 *
	 * @param array $in calc_taxes (bool), default_customer_address (string),
	 *                  currency, currency_in_force (strings), tick (bool).
	 * @return bool True when the price varies by visitor.
	 */
	public static function visitor_dependent( array $in ) {
		if ( ! empty( $in['tick'] ) ) {
			return true;
		}
		if ( isset( $in['currency'], $in['currency_in_force'] ) && $in['currency'] !== $in['currency_in_force'] ) {
			return true;
		}
		if ( empty( $in['calc_taxes'] ) ) {
			return false;
		}
		$address = isset( $in['default_customer_address'] ) ? $in['default_customer_address'] : '';
		return ! in_array( $address, array( 'none', 'base' ), true );
	}

	/**
	 * The run settings (4.2 "Run settings").
	 *
	 * @param array $admin The plugin's own settings (the tick).
	 * @return array
	 */
	public static function run_settings( array $admin ) {
		$currency = strtoupper( substr( (string) get_option( 'woocommerce_currency', 'USD' ), 0, 3 ) );
		$in_force = function_exists( 'get_woocommerce_currency' ) ? strtoupper( substr( (string) get_woocommerce_currency(), 0, 3 ) ) : $currency;
		$calc     = 'yes' === get_option( 'woocommerce_calc_taxes', 'no' );
		$address  = (string) get_option( 'woocommerce_default_customer_address', 'base' );
		if ( '' === $address ) {
			$address = 'none';
		}
		if ( ! in_array( $address, array( 'none', 'base', 'geolocation', 'geolocation_ajax' ), true ) ) {
			$address = 'geolocation'; // Unknown: treated as varying, the safe side.
		}
		$display = 'incl' === get_option( 'woocommerce_tax_display_shop', 'excl' ) ? 'incl' : 'excl';
		$country = strtoupper( substr( (string) get_option( 'woocommerce_default_country', '' ), 0, 2 ) );
		if ( ! preg_match( '/^[A-Z]{2}$/', $country ) ) {
			$country = 'ZZ';
		}
		$places = function_exists( 'wc_get_price_decimals' ) ? (int) wc_get_price_decimals() : 2;
		$wc     = defined( 'WC_VERSION' ) ? (string) WC_VERSION : '';
		$wp     = function_exists( 'get_bloginfo' ) ? (string) get_bloginfo( 'version' ) : '';
		$varies = self::visitor_dependent(
			array(
				'tick'                     => ! empty( $admin['prices_differ'] ),
				'currency'                 => $currency,
				'currency_in_force'        => $in_force,
				'calc_taxes'               => $calc,
				'default_customer_address' => $address,
			)
		);
		return array(
			'site_url'                 => self::cut( (string) home_url(), 300 ),
			'currency'                 => $currency,
			'price_decimals'           => max( 0, min( 4, $places ) ),
			'calc_taxes'               => $calc,
			'prices_include_tax'       => 'yes' === get_option( 'woocommerce_prices_include_tax', 'no' ),
			'tax_display_shop'         => $display,
			'default_customer_address' => $address,
			'base_country'             => $country,
			'hide_out_of_stock'        => 'yes' === get_option( 'woocommerce_hide_out_of_stock_items', 'no' ),
			'prices_differ_by_visitor' => $varies,
			'plugin_version'           => self::cut( defined( 'ALALVERA_WC_VERSION' ) ? ALALVERA_WC_VERSION : '', 20 ),
			'woocommerce_version'      => self::cut( $wc, 20 ),
			'wordpress_version'        => self::cut( $wp, 20 ),
		);
	}

	/**
	 * Run a function as a guest (user 0) and restore the user afterwards, so
	 * the price is the one a visitor sees (rule R9).
	 *
	 * @param callable $fn Function to run.
	 * @return mixed What it returns.
	 */
	public static function as_guest( $fn ) {
		if ( ! function_exists( 'wp_set_current_user' ) || ! function_exists( 'get_current_user_id' ) ) {
			return call_user_func( $fn );
		}
		$previous = get_current_user_id();
		wp_set_current_user( 0 );
		try {
			return call_user_func( $fn );
		} finally {
			wp_set_current_user( $previous );
		}
	}

	/**
	 * One offer (the product itself, or one variation).
	 *
	 * @param object $offer    Product or variation.
	 * @param array  $settings Run settings (price_decimals is read).
	 * @param array  $options  Variation options: list of array(name, value).
	 * @return array|null Null when there is nothing to judge (no price, odd stock).
	 */
	public static function offer( $offer, array $settings, array $options ) {
		$places = isset( $settings['price_decimals'] ) ? (int) $settings['price_decimals'] : 2;
		$stock  = self::stock_status( $offer );
		if ( null === $stock ) {
			return null;
		}
		$shown = null;
		if ( function_exists( 'wc_get_price_to_display' ) ) {
			$shown = self::money( wc_get_price_to_display( $offer ), $places );
		}
		if ( null === $shown ) {
			return null;
		}
		$regular = null;
		if ( $offer->is_on_sale() && function_exists( 'wc_get_price_to_display' ) ) {
			$regular = self::money( wc_get_price_to_display( $offer, array( 'price' => $offer->get_regular_price() ) ), $places );
		}
		$sku = (string) $offer->get_sku();
		return array(
			'id'            => (int) $offer->get_id(),
			'options'       => $options,
			'sku'           => '' === $sku ? null : self::plain( $sku, self::MAX_SKU ),
			'price'         => $shown,
			'price_stored'  => self::stored_money( $offer->get_price() ),
			'regular_price' => $regular,
			'stock_status'  => $stock,
		);
	}

	/**
	 * The options of a variation: which attribute values it stands for.
	 *
	 * @param object $variation Variation.
	 * @return array List of array(name, value|null).
	 */
	public static function variation_options( $variation ) {
		$out   = array();
		$attrs = method_exists( $variation, 'get_variation_attributes' ) ? $variation->get_variation_attributes() : array();
		if ( ! is_array( $attrs ) ) {
			return $out;
		}
		foreach ( $attrs as $key => $value ) {
			$name = (string) $key;
			if ( 0 === strpos( $name, 'attribute_' ) ) {
				$name = substr( $name, 10 );
			}
			$value = (string) $value;
			$out[] = array(
				'name'  => self::plain( $name, self::MAX_OPTION_TEXT ),
				'value' => '' === $value ? null : self::plain( $value, self::MAX_OPTION_TEXT ),
			);
			if ( count( $out ) >= 50 ) {
				break;
			}
		}
		return $out;
	}

	/**
	 * Is a variation an offer? Enabled and priced (rule R4).
	 *
	 * @param object $variation Variation.
	 * @return bool
	 */
	private static function variation_usable( $variation ) {
		if ( method_exists( $variation, 'variation_is_visible' ) ) {
			return (bool) $variation->variation_is_visible();
		}
		return 'publish' === $variation->get_status() && '' !== (string) $variation->get_price();
	}

	/**
	 * One product item (4.2 "Product"). The caller has checked exclusion().
	 *
	 * @param object        $product  Product.
	 * @param array         $settings Run settings.
	 * @param callable|null $loader   id => product/variation object or null.
	 * @return array
	 */
	public static function product_item( $product, array $settings, $loader = null ) {
		if ( null === $loader ) {
			$loader = 'wc_get_product';
		}
		$type    = self::type_of( $product );
		$varies  = ! empty( $settings['prices_differ_by_visitor'] );
		$sku     = (string) $product->get_sku();
		$desc    = self::plain( self::without_shortcodes( $product->get_description() ), 100000 );
		$short   = self::plain( self::without_shortcodes( $product->get_short_description() ), self::MAX_SHORT );
		$offers  = array();
		$trunc   = false;
		$item    = array(
			'id'                    => (int) $product->get_id(),
			'type'                  => $type,
			'name'                  => self::plain( $product->get_name(), self::MAX_NAME ),
			'permalink'             => self::cut( (string) $product->get_permalink(), 300 ),
			'sku'                   => '' === $sku ? null : self::plain( $sku, self::MAX_SKU ),
			'short_description'     => $short,
			'description'           => self::cut( $desc, self::MAX_DESCRIPTION ),
			'description_truncated' => self::text_length( $desc ) > self::MAX_DESCRIPTION,
			'price_basis'           => $varies ? 'varies_by_visitor' : 'one_price',
		);
		if ( ! $varies ) {
			$offers = self::as_guest(
				function () use ( $product, $type, $settings, $loader, &$trunc ) {
					return self::offers_of( $product, $type, $settings, $loader, $trunc );
				}
			);
		}
		$item['offers']           = $offers;
		$item['offers_truncated'] = $trunc;
		return $item;
	}

	/**
	 * Offers of a product: itself (simple) or its enabled, priced variations.
	 * Other types get none (R3); the variable product's own price is never an
	 * offer (R15).
	 *
	 * @param object   $product  Product.
	 * @param string   $type     simple, variable or other.
	 * @param array    $settings Run settings.
	 * @param callable $loader   Loader.
	 * @param bool     $trunc    Set true when there are more than 200 variations.
	 * @return array
	 */
	private static function offers_of( $product, $type, array $settings, $loader, &$trunc ) {
		$offers = array();
		if ( 'simple' === $type ) {
			$one = self::offer( $product, $settings, array() );
			if ( null !== $one ) {
				$offers[] = $one;
			}
			return $offers;
		}
		if ( 'variable' !== $type ) {
			return $offers;
		}
		$children = $product->get_children();
		if ( ! is_array( $children ) ) {
			return $offers;
		}
		if ( count( $children ) > self::MAX_OFFERS ) {
			$trunc    = true;
			$children = array_slice( $children, 0, self::MAX_OFFERS );
		}
		foreach ( $children as $child_id ) {
			$variation = call_user_func( $loader, (int) $child_id );
			if ( ! is_object( $variation ) || ! self::variation_usable( $variation ) ) {
				continue;
			}
			$one = self::offer( $variation, $settings, self::variation_options( $variation ) );
			if ( null !== $one ) {
				$offers[] = $one;
			}
		}
		return $offers;
	}

	/**
	 * Characters in a text.
	 *
	 * @param string $text Text.
	 * @return int
	 */
	private static function text_length( $text ) {
		if ( function_exists( 'mb_strlen' ) ) {
			return mb_strlen( $text, 'UTF-8' );
		}
		$count = preg_match_all( '/./us', $text );
		return false === $count ? strlen( $text ) : $count;
	}

	/**
	 * Keep one item under the size the server accepts (64 KB): shrink the text
	 * first. Returns null when it still does not fit (counted as unreadable).
	 *
	 * @param array $item A product item.
	 * @return array|null
	 */
	public static function fit( array $item ) {
		if ( self::json_size( $item ) <= self::MAX_ITEM_BYTES ) {
			return $item;
		}
		$item['description']           = '';
		$item['description_truncated'] = true;
		if ( self::json_size( $item ) <= self::MAX_ITEM_BYTES ) {
			return $item;
		}
		$item['short_description'] = self::cut( $item['short_description'], 500 );
		return self::json_size( $item ) <= self::MAX_ITEM_BYTES ? $item : null;
	}

	/**
	 * Bytes of an item as JSON.
	 *
	 * @param array $item Item.
	 * @return int
	 */
	public static function json_size( array $item ) {
		$json = function_exists( 'wp_json_encode' ) ? wp_json_encode( $item ) : json_encode( $item ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode
		return is_string( $json ) ? strlen( $json ) : PHP_INT_MAX;
	}

	/**
	 * A product that no longer passes the visibility rules.
	 *
	 * @param int $id Product id.
	 * @return array
	 */
	public static function gone_item( $id ) {
		return array(
			'id'   => (int) $id,
			'gone' => true,
		);
	}

	/**
	 * A policy page hint (4.2 "Policy page"), or null when the page may not be
	 * named: it must be a published page, no password, and not a cart,
	 * checkout or account page (rule R16).
	 *
	 * @param object $post      Post-like: ID, post_type, post_status, post_password, post_modified_gmt.
	 * @param string $role      refund_returns, shipping, terms, privacy or other.
	 * @param string $permalink Its address.
	 * @param int[]  $blocked   Page ids that are never offered.
	 * @return array|null
	 */
	public static function page_hint( $post, $role, $permalink, array $blocked ) {
		if ( ! is_object( $post ) || 'page' !== $post->post_type || 'publish' !== $post->post_status || '' !== (string) $post->post_password ) {
			return null;
		}
		if ( in_array( (int) $post->ID, $blocked, true ) || ! in_array( $role, array( 'refund_returns', 'shipping', 'terms', 'privacy', 'other' ), true ) ) {
			return null;
		}
		if ( 0 !== strpos( (string) $permalink, 'https://' ) ) {
			return null;
		}
		$when = strtotime( (string) $post->post_modified_gmt . ' UTC' );
		return array(
			'id'           => (int) $post->ID,
			'permalink'    => self::cut( (string) $permalink, 300 ),
			'role'         => $role,
			'modified_gmt' => false === $when ? '' : gmdate( 'Y-m-d\TH:i:s\Z', $when ),
		);
	}

	/**
	 * Body of a run's begin call.
	 *
	 * @param string $kind     check, delta or full.
	 * @param array  $settings Run settings.
	 * @return array
	 */
	public static function begin_body( $kind, array $settings ) {
		return array(
			'kind'     => $kind,
			'settings' => $settings,
		);
	}

	/**
	 * Body of one batch. Only the parts that are given are included.
	 *
	 * @param int        $seq      Batch number.
	 * @param array|null $listing  array(ids, last) or null.
	 * @param array|null $products Product items or null.
	 * @param array|null $pages    Page hints or null.
	 * @return array
	 */
	public static function batch_body( $seq, $listing, $products, $pages ) {
		$body = array( 'seq' => (int) $seq );
		if ( null !== $listing ) {
			$body['listing'] = array(
				'ids'  => array_map( 'intval', array_values( $listing['ids'] ) ),
				'last' => (bool) $listing['last'],
			);
		}
		if ( null !== $products ) {
			$body['products'] = array_values( $products );
		}
		if ( null !== $pages ) {
			$body['pages'] = array_slice( array_values( $pages ), 0, self::MAX_PAGES );
		}
		return $body;
	}

	/**
	 * Body of the finish call.
	 *
	 * @param array $counts   listed, sent, unreadable, published_total, excluded[].
	 * @param array $settings Run settings read again.
	 * @return array
	 */
	public static function finish_body( array $counts, array $settings ) {
		$excluded = isset( $counts['excluded'] ) && is_array( $counts['excluded'] ) ? $counts['excluded'] : array();
		return array(
			'counts'   => array(
				'listed'          => (int) ( isset( $counts['listed'] ) ? $counts['listed'] : 0 ),
				'sent'            => (int) ( isset( $counts['sent'] ) ? $counts['sent'] : 0 ),
				'unreadable'      => (int) ( isset( $counts['unreadable'] ) ? $counts['unreadable'] : 0 ),
				'published_total' => (int) ( isset( $counts['published_total'] ) ? $counts['published_total'] : 0 ),
				'excluded'        => array(
					'hidden'        => (int) ( isset( $excluded['hidden'] ) ? $excluded['hidden'] : 0 ),
					'password'      => (int) ( isset( $excluded['password'] ) ? $excluded['password'] : 0 ),
					'not_published' => (int) ( isset( $excluded['not_published'] ) ? $excluded['not_published'] : 0 ),
				),
			),
			'settings' => $settings,
		);
	}

	/**
	 * Body of the connect exchange.
	 *
	 * @param string $code       One-time code.
	 * @param string $site_url   Site address.
	 * @param string $public_key Public key, base64url.
	 * @return array
	 */
	public static function exchange_body( $code, $site_url, $public_key ) {
		$wc = defined( 'WC_VERSION' ) ? (string) WC_VERSION : '';
		$wp = function_exists( 'get_bloginfo' ) ? (string) get_bloginfo( 'version' ) : '';
		return array(
			'code'                => self::cut( (string) $code, 64 ),
			'site_url'            => self::cut( (string) $site_url, 300 ),
			'public_key'          => (string) $public_key,
			'plugin_version'      => self::cut( defined( 'ALALVERA_WC_VERSION' ) ? ALALVERA_WC_VERSION : '', 20 ),
			'woocommerce_version' => self::cut( $wc, 20 ),
			'wordpress_version'   => self::cut( $wp, 20 ),
		);
	}

	/**
	 * Body of a key rotation.
	 *
	 * @param string $new_public New public key, base64url.
	 * @param string $proof      The new key's signature, base64url.
	 * @return array
	 */
	public static function rotate_body( $new_public, $proof ) {
		return array(
			'new_public_key' => (string) $new_public,
			'proof'          => (string) $proof,
		);
	}

	/**
	 * An empty JSON object, for pause, disconnect and abandon.
	 *
	 * @return object
	 */
	public static function empty_body() {
		return (object) array();
	}
}

<?php
/**
 * The plugin's own blocks: offer, benefits, FAQ, shipping and returns,
 * reviews and product. Rendered on the server, with no script, no cookie and
 * styles kept to the aeff- classes.
 *
 * @package AdEfficiency
 */

defined( 'ABSPATH' ) || exit;

/**
 * Block types, how their attributes are checked, and how they are rendered.
 *
 * Every attribute is checked twice: when Ad-Efficiency writes a page
 * (clean(), anything not allowed refuses the whole page) and again when the
 * block is rendered (the page may have been edited by hand in the meantime),
 * where a value that is not allowed is left out. Text is plain: no HTML, and
 * square brackets are printed as entities so no shortcode in a text ever
 * runs. Reviews and products are read live from WooCommerce when the page is
 * shown: no review text and no price is ever stored in a page.
 */
class AEFF_Blocks {

	/**
	 * Block namespace.
	 */
	const NS = 'ad-efficiency';

	/**
	 * Block types (without the namespace).
	 */
	const TYPES = array( 'offer', 'benefits', 'faq', 'shipping-returns', 'reviews', 'product' );

	/**
	 * Longest values, in characters.
	 */
	const MAX = array(
		'title'       => 120,
		'text'        => 600,
		'button_text' => 40,
		'url'         => 500,
		'benefit'     => 160,
		'question'    => 200,
		'answer'      => 1000,
		'policy'      => 1000,
	);

	/**
	 * Items per list: benefits 3 to 6, questions 1 to 12, reviews 1 to 6.
	 */
	const BENEFITS_MIN  = 3;
	const BENEFITS_MAX  = 6;
	const QUESTIONS_MAX = 12;
	const REVIEWS_MAX   = 6;

	/**
	 * Style handle.
	 */
	const STYLE = 'aeff-blocks';

	/**
	 * Editor script handle.
	 */
	const EDITOR_SCRIPT = 'aeff-blocks-editor';

	/**
	 * Register the style, the editor script and the blocks (on init).
	 */
	public static function register() {
		wp_register_style( self::STYLE, plugins_url( 'assets/css/aeff-blocks.css', AEFF_FILE ), array(), AEFF_VERSION );
		wp_register_script(
			self::EDITOR_SCRIPT,
			plugins_url( 'assets/js/aeff-blocks-editor.js', AEFF_FILE ),
			array( 'wp-blocks', 'wp-block-editor', 'wp-element', 'wp-server-side-render' ),
			AEFF_VERSION,
			true
		);
		$titles = self::titles();
		foreach ( self::TYPES as $type ) {
			register_block_type(
				self::NS . '/' . $type,
				array(
					'api_version'     => 3,
					'title'           => $titles[ $type ],
					'category'        => 'widgets',
					'attributes'      => self::attribute_schema( $type ),
					'supports'        => array(
						'html'     => false,
						'inserter' => false,
						'reusable' => false,
					),
					'style'           => self::STYLE,
					'editor_script'   => self::EDITOR_SCRIPT,
					'render_callback' => static function ( $attributes ) use ( $type ) {
						return (string) AEFF_Guard::attempt( array( __CLASS__, 'render' ), 'block_render', '', array( $type, $attributes ) );
					},
				)
			);
		}
	}

	/**
	 * Names of the block types, as the editor shows them.
	 *
	 * @return string[]
	 */
	public static function titles() {
		return array(
			'offer'            => __( 'Ad-Efficiency offer', 'ad-efficiency' ),
			'benefits'         => __( 'Ad-Efficiency benefits', 'ad-efficiency' ),
			'faq'              => __( 'Ad-Efficiency questions', 'ad-efficiency' ),
			'shipping-returns' => __( 'Ad-Efficiency shipping and returns', 'ad-efficiency' ),
			'reviews'          => __( 'Ad-Efficiency reviews', 'ad-efficiency' ),
			'product'          => __( 'Ad-Efficiency product', 'ad-efficiency' ),
		);
	}

	/**
	 * The attributes of a block type, as WordPress registers them.
	 *
	 * @param string $type Block type.
	 * @return array
	 */
	private static function attribute_schema( $type ) {
		$string = array( 'type' => 'string' );
		switch ( $type ) {
			case 'offer':
				return array(
					'title'       => $string,
					'text'        => $string,
					'button_text' => $string,
					'button_url'  => $string,
					'until'       => $string,
				);
			case 'benefits':
				return array(
					'title' => $string,
					'items' => array( 'type' => 'array' ),
				);
			case 'faq':
				return array(
					'title'  => $string,
					'items'  => array( 'type' => 'array' ),
					'schema' => array( 'type' => 'boolean' ),
				);
			case 'shipping-returns':
				return array(
					'title'    => $string,
					'shipping' => $string,
					'returns'  => $string,
					'payment'  => $string,
				);
			case 'reviews':
				return array(
					'product_id' => array( 'type' => 'integer' ),
					'count'      => array( 'type' => 'integer' ),
				);
			case 'product':
				return array(
					'product_id' => array( 'type' => 'integer' ),
				);
		}
		return array();
	}

	/**
	 * Character length of a string.
	 *
	 * @param string $text Text.
	 * @return int
	 */
	private static function length( $text ) {
		return function_exists( 'mb_strlen' ) ? mb_strlen( $text, 'UTF-8' ) : strlen( $text );
	}

	/**
	 * Plain text as kept, or null when it is not allowed: a string of valid
	 * UTF-8 with no control characters, at most $max characters, tags
	 * removed. One line: all whitespace becomes single spaces. Several lines:
	 * spaces and tabs become single spaces within a line, at most one empty
	 * line between paragraphs.
	 *
	 * @param mixed $text      Text.
	 * @param int   $max       Most characters.
	 * @param bool  $multiline Whether line breaks are kept.
	 * @return string|null
	 */
	public static function plain( $text, $max, $multiline = false ) {
		if ( ! is_string( $text ) || self::length( $text ) > $max || wp_check_invalid_utf8( $text ) !== $text ) {
			return null;
		}
		$text = str_replace( array( "\r\n", "\r" ), "\n", $text );
		if ( preg_match( $multiline ? '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/' : '/[\x00-\x08\x0A-\x1F\x7F]/', $text ) ) {
			return null;
		}
		$text = wp_strip_all_tags( $text );
		if ( ! $multiline ) {
			return trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
		}
		$text = (string) preg_replace( '/[^\S\n]+/u', ' ', $text );
		$text = (string) preg_replace( '/ ?\n ?/', "\n", $text );
		$text = (string) preg_replace( '/\n{3,}/', "\n\n", $text );
		return trim( $text );
	}

	/**
	 * A link on this site, as kept, or null: a path starting with one slash,
	 * or an http(s) address whose host (and port) is the site's own. No user
	 * name or password, no backslash, no whitespace.
	 *
	 * @param mixed $url Link.
	 * @return string|null
	 */
	public static function same_site_url( $url ) {
		if ( ! is_string( $url ) || '' === $url || self::length( $url ) > self::MAX['url'] || preg_match( '/[\x00-\x20\x7F\\\\<>"\']/', $url ) ) {
			return null;
		}
		if ( '/' === $url[0] ) {
			if ( 0 === strpos( $url, '//' ) ) {
				return null;
			}
			$parts = wp_parse_url( 'https://example.invalid' . $url );
			return is_array( $parts ) && isset( $parts['path'] ) && 'example.invalid' === $parts['host'] ? $url : null;
		}
		$parts = wp_parse_url( $url );
		$home  = wp_parse_url( home_url() );
		if ( ! is_array( $parts ) || ! is_array( $home ) || ! isset( $parts['scheme'], $parts['host'], $home['host'] ) || isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
			return null;
		}
		if ( ! in_array( strtolower( $parts['scheme'] ), array( 'http', 'https' ), true ) || strtolower( $parts['host'] ) !== strtolower( $home['host'] ) ) {
			return null;
		}
		$port      = isset( $parts['port'] ) ? (int) $parts['port'] : 0;
		$home_port = isset( $home['port'] ) ? (int) $home['port'] : 0;
		if ( $port !== $home_port && ! ( 0 === $home_port && in_array( $port, array( 80, 443 ), true ) ) ) {
			return null;
		}
		return $url;
	}

	/**
	 * A date (YYYY-MM-DD) that exists, or null.
	 *
	 * @param mixed $date Date.
	 * @return string|null
	 */
	private static function date( $date ) {
		if ( ! is_string( $date ) || ! preg_match( '/^([0-9]{4})-([0-9]{2})-([0-9]{2})$/', $date, $m ) || ! checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) {
			return null;
		}
		return $date;
	}

	/**
	 * Today in the site's time zone (YYYY-MM-DD).
	 *
	 * @return string
	 */
	private static function today() {
		return wp_date( 'Y-m-d' );
	}

	/**
	 * A whole number from $min to $max, given as a number or digits, or null.
	 *
	 * @param mixed $value Value.
	 * @param int   $min   Lowest.
	 * @param int   $max   Highest.
	 * @return int|null
	 */
	private static function whole( $value, $min, $max ) {
		if ( ! is_int( $value ) && ! ( is_string( $value ) && preg_match( '/^[0-9]{1,20}$/', $value ) ) ) {
			return null;
		}
		$value = (int) $value;
		return $value >= $min && $value <= $max ? $value : null;
	}

	/**
	 * A WooCommerce product a page may show: published, visible in the
	 * catalogue, not a variation and not an external product. Null
	 * otherwise, or without WooCommerce.
	 *
	 * @param mixed $id Product id.
	 * @return WC_Product|null
	 */
	public static function shop_product( $id ) {
		$id = self::whole( $id, 1, PHP_INT_MAX );
		if ( ! $id || ! function_exists( 'wc_get_product' ) || 'product' !== get_post_type( $id ) || 'publish' !== get_post_status( $id ) || post_password_required( $id ) ) {
			return null;
		}
		$product = wc_get_product( $id );
		// Not an external product: its button leads to another site.
		return $product instanceof WC_Product && $product->is_visible() && ! $product->is_type( 'external' ) ? $product : null;
	}

	/**
	 * Whether the shop shows reviews at all.
	 *
	 * @return bool
	 */
	private static function reviews_on() {
		return function_exists( 'wc_reviews_enabled' ) ? wc_reviews_enabled() : 'yes' === get_option( 'woocommerce_enable_reviews', 'yes' );
	}

	/**
	 * The product's approved reviews, newest first: what the reviews block
	 * shows. Only reviews the shop approved, never anything else.
	 *
	 * @param WC_Product $product Product.
	 * @param int        $count   Most reviews.
	 * @return WP_Comment[]
	 */
	public static function reviews( $product, $count ) {
		if ( ! self::reviews_on() ) {
			return array();
		}
		$reviews = get_comments(
			array(
				'post_id' => $product->get_id(),
				'status'  => 'approve',
				'type'    => 'review',
				'parent'  => 0,
				'number'  => $count,
				'orderby' => 'comment_date_gmt',
				'order'   => 'DESC',
			)
		);
		return is_array( $reviews ) ? array_values( $reviews ) : array();
	}

	/**
	 * A block's attributes checked, in their clean form, or null when
	 * anything in them is not allowed.
	 *
	 * @param mixed $type  Block type (without the namespace).
	 * @param mixed $attrs Attributes.
	 * @return array|null
	 */
	public static function clean( $type, $attrs ) {
		if ( ! is_string( $type ) || ! in_array( $type, self::TYPES, true ) || ! is_array( $attrs ) || ( array() !== $attrs && array_keys( $attrs ) === range( 0, count( $attrs ) - 1 ) ) ) {
			return null;
		}
		// The block's extra CSS classes, which the editor lets the owner set
		// (Advanced, Additional CSS class): kept when they are plain classes.
		$classes = null;
		if ( array_key_exists( 'className', $attrs ) ) {
			$classes = self::classes( $attrs['className'] );
			if ( null === $classes ) {
				return null;
			}
			unset( $attrs['className'] );
		}
		if ( array_diff( array_keys( $attrs ), array_keys( self::attribute_schema( $type ) ) ) ) {
			return null;
		}
		$method = 'clean_' . str_replace( '-', '_', $type );
		$clean  = self::$method( $attrs );
		if ( null !== $clean && null !== $classes && '' !== $classes ) {
			$clean['className'] = $classes;
		}
		return $clean;
	}

	/**
	 * Extra CSS classes as kept, or null: up to 10 class names of letters,
	 * digits, hyphens and underscores, separated by spaces.
	 *
	 * @param mixed $classes Classes.
	 * @return string|null
	 */
	private static function classes( $classes ) {
		if ( ! is_string( $classes ) || strlen( $classes ) > 200 ) {
			return null;
		}
		$names = preg_split( '/ +/', trim( $classes ), -1, PREG_SPLIT_NO_EMPTY );
		if ( ! is_array( $names ) || count( $names ) > 10 ) {
			return null;
		}
		foreach ( $names as $name ) {
			if ( ! preg_match( '/^-?[A-Za-z_][A-Za-z0-9_-]*$/', $name ) ) {
				return null;
			}
		}
		return implode( ' ', $names );
	}

	/**
	 * Keys the block editor adds to any block by itself (its lock and its
	 * name in the list view): never part of what a block shows.
	 */
	const EDITOR_KEYS = array( 'lock', 'metadata' );

	/**
	 * Extra classes of the block being rendered.
	 *
	 * @var string
	 */
	private static $extra_class = '';

	/**
	 * An optional one-line title: absent, or plain text (empty allowed).
	 *
	 * @param array $attrs Attributes.
	 * @param array $clean Clean attributes so far (the title is added).
	 * @return bool Whether it is allowed.
	 */
	private static function optional_title( array $attrs, array &$clean ) {
		if ( ! array_key_exists( 'title', $attrs ) ) {
			return true;
		}
		$title = self::plain( $attrs['title'], self::MAX['title'] );
		if ( null === $title ) {
			return false;
		}
		if ( '' !== $title ) {
			$clean['title'] = $title;
		}
		return true;
	}

	/**
	 * Offer: a title, text, a button to a page of this site with its label,
	 * and an end date (today or later).
	 *
	 * @param array $attrs Attributes.
	 * @return array|null
	 */
	private static function clean_offer( array $attrs ) {
		$title = isset( $attrs['title'] ) ? self::plain( $attrs['title'], self::MAX['title'] ) : null;
		if ( null === $title || '' === $title ) {
			return null;
		}
		$clean = array( 'title' => $title );
		if ( array_key_exists( 'text', $attrs ) ) {
			$text = self::plain( $attrs['text'], self::MAX['text'], true );
			if ( null === $text ) {
				return null;
			}
			if ( '' !== $text ) {
				$clean['text'] = $text;
			}
		}
		$has_text = array_key_exists( 'button_text', $attrs );
		$has_url  = array_key_exists( 'button_url', $attrs );
		if ( $has_text !== $has_url ) {
			return null;
		}
		if ( $has_url ) {
			$label = self::plain( $attrs['button_text'], self::MAX['button_text'] );
			$url   = self::same_site_url( $attrs['button_url'] );
			if ( null === $label || '' === $label || null === $url ) {
				return null;
			}
			$clean['button_text'] = $label;
			$clean['button_url']  = $url;
		}
		if ( array_key_exists( 'until', $attrs ) ) {
			$until = self::date( $attrs['until'] );
			if ( null === $until || $until < self::today() ) {
				return null;
			}
			$clean['until'] = $until;
		}
		return $clean;
	}

	/**
	 * Benefits: 3 to 6 short points, and an optional title.
	 *
	 * @param array $attrs Attributes.
	 * @return array|null
	 */
	private static function clean_benefits( array $attrs ) {
		$clean = array();
		if ( ! self::optional_title( $attrs, $clean ) || ! isset( $attrs['items'] ) || ! is_array( $attrs['items'] ) ) {
			return null;
		}
		$items = $attrs['items'];
		if ( count( $items ) < self::BENEFITS_MIN || count( $items ) > self::BENEFITS_MAX || array_keys( $items ) !== range( 0, count( $items ) - 1 ) ) {
			return null;
		}
		$clean['items'] = array();
		foreach ( $items as $item ) {
			$item = self::plain( $item, self::MAX['benefit'] );
			if ( null === $item || '' === $item ) {
				return null;
			}
			$clean['items'][] = $item;
		}
		return $clean;
	}

	/**
	 * Questions: 1 to 12 questions with their answers, an optional title,
	 * and FAQPage structured data only when asked for (off by default).
	 *
	 * @param array $attrs Attributes.
	 * @return array|null
	 */
	private static function clean_faq( array $attrs ) {
		$clean = array();
		if ( ! self::optional_title( $attrs, $clean ) || ! isset( $attrs['items'] ) || ! is_array( $attrs['items'] ) ) {
			return null;
		}
		$items = $attrs['items'];
		if ( count( $items ) < 1 || count( $items ) > self::QUESTIONS_MAX || array_keys( $items ) !== range( 0, count( $items ) - 1 ) ) {
			return null;
		}
		$clean['items'] = array();
		foreach ( $items as $item ) {
			if ( ! is_array( $item ) || array( 'a', 'q' ) !== self::sorted_keys( $item ) ) {
				return null;
			}
			$question = self::plain( $item['q'], self::MAX['question'] );
			$answer   = self::plain( $item['a'], self::MAX['answer'], true );
			if ( null === $question || null === $answer || '' === $question || '' === $answer ) {
				return null;
			}
			$clean['items'][] = array(
				'q' => $question,
				'a' => $answer,
			);
		}
		if ( array_key_exists( 'schema', $attrs ) ) {
			if ( ! is_bool( $attrs['schema'] ) ) {
				return null;
			}
			if ( $attrs['schema'] ) {
				$clean['schema'] = true;
			}
		}
		return $clean;
	}

	/**
	 * Shipping, returns and payment: the shop's own texts, at least one, and
	 * an optional title.
	 *
	 * @param array $attrs Attributes.
	 * @return array|null
	 */
	private static function clean_shipping_returns( array $attrs ) {
		$clean = array();
		if ( ! self::optional_title( $attrs, $clean ) ) {
			return null;
		}
		foreach ( array( 'shipping', 'returns', 'payment' ) as $key ) {
			if ( array_key_exists( $key, $attrs ) ) {
				$text = self::plain( $attrs[ $key ], self::MAX['policy'], true );
				if ( null === $text ) {
					return null;
				}
				if ( '' !== $text ) {
					$clean[ $key ] = $text;
				}
			}
		}
		return array_intersect_key( $clean, array_flip( array( 'shipping', 'returns', 'payment' ) ) ) ? $clean : null;
	}

	/**
	 * Reviews: a product of the shop that has approved reviews, and how many
	 * to show (1 to 6, 3 by default). The text comes from the reviews when
	 * the page is shown.
	 *
	 * @param array $attrs Attributes.
	 * @return array|null
	 */
	private static function clean_reviews( array $attrs ) {
		$product = isset( $attrs['product_id'] ) ? self::shop_product( $attrs['product_id'] ) : null;
		if ( ! $product ) {
			return null;
		}
		$clean = array( 'product_id' => $product->get_id() );
		if ( array_key_exists( 'count', $attrs ) ) {
			$count = self::whole( $attrs['count'], 1, self::REVIEWS_MAX );
			if ( null === $count ) {
				return null;
			}
			$clean['count'] = $count;
		}
		return $clean;
	}

	/**
	 * Product: a product of the shop, shown as it is when the page is shown.
	 *
	 * @param array $attrs Attributes.
	 * @return array|null
	 */
	private static function clean_product( array $attrs ) {
		$product = isset( $attrs['product_id'] ) ? self::shop_product( $attrs['product_id'] ) : null;
		return $product ? array( 'product_id' => $product->get_id() ) : null;
	}

	/**
	 * The keys of an array, sorted.
	 *
	 * @param array $values Array.
	 * @return array
	 */
	private static function sorted_keys( array $values ) {
		$keys = array_map( 'strval', array_keys( $values ) );
		sort( $keys );
		return $keys;
	}

	/**
	 * Whether a reviews block would show anything now: the product has
	 * approved reviews and the shop shows reviews.
	 *
	 * @param array $clean Clean attributes of a reviews block.
	 * @return bool
	 */
	public static function has_reviews( array $clean ) {
		$product = self::shop_product( $clean['product_id'] );
		return $product && array() !== self::reviews( $product, 1 );
	}

	/**
	 * Plain text for the page: escaped, and square brackets as entities so
	 * WordPress never runs a shortcode found in it.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function out( $text ) {
		return str_replace( array( '[', ']' ), array( '&#91;', '&#93;' ), esc_html( $text ) );
	}

	/**
	 * A text written by someone else (a review), as plain text of at most
	 * $max characters: tags and control characters removed, cut at a word
	 * with an ellipsis.
	 *
	 * @param string $text Text.
	 * @param int    $max  Most characters.
	 * @return string
	 */
	private static function shorten( $text, $max ) {
		$text = wp_check_invalid_utf8( wp_strip_all_tags( $text ), true );
		$text = (string) preg_replace( '/[\x00-\x09\x0B-\x1F\x7F]/', ' ', str_replace( array( "\r\n", "\r" ), "\n", $text ) );
		$text = trim( (string) preg_replace( '/\n{3,}/', "\n\n", (string) preg_replace( '/[^\S\n]+/u', ' ', $text ) ) );
		if ( self::length( $text ) <= $max ) {
			return $text;
		}
		$cut = function_exists( 'mb_substr' ) ? mb_substr( $text, 0, $max, 'UTF-8' ) : substr( $text, 0, $max );
		$cut = (string) preg_replace( '/\s+\S*$/u', '', $cut );
		return rtrim( $cut, " \n.,;:" ) . '...';
	}

	/**
	 * Text of several lines for the page: paragraphs, with line breaks.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function paragraphs( $text ) {
		$html = '';
		foreach ( explode( "\n\n", $text ) as $paragraph ) {
			$html .= '<p>' . str_replace( "\n", '<br />', self::out( $paragraph ) ) . '</p>';
		}
		return $html;
	}

	/**
	 * Render a block. Attributes are checked again, as for a write; a block
	 * whose attributes are not allowed any more (edited by hand) shows
	 * nothing, and so does a reviews or product block whose product is gone.
	 *
	 * @param string $type  Block type.
	 * @param mixed  $attrs Attributes, as WordPress parsed them.
	 * @return string
	 */
	public static function render( $type, $attrs ) {
		$attrs = is_array( $attrs ) ? $attrs : array();
		// Defaults WordPress adds for attributes the block does not hold, and
		// what the editor adds to any block.
		foreach ( $attrs as $key => $value ) {
			if ( null === $value || in_array( $key, self::EDITOR_KEYS, true ) ) {
				unset( $attrs[ $key ] );
			}
		}
		// A class name added in the editor that is not a plain class (such as
		// md:flex) is left out; the block still shows.
		if ( isset( $attrs['className'] ) && is_string( $attrs['className'] ) ) {
			$names = array();
			foreach ( (array) preg_split( '/\s+/', $attrs['className'], -1, PREG_SPLIT_NO_EMPTY ) as $name ) {
				if ( null !== self::classes( $name ) && count( $names ) < 10 && strlen( implode( ' ', array_merge( $names, array( $name ) ) ) ) <= 200 ) {
					$names[] = $name;
				}
			}
			$attrs['className'] = implode( ' ', $names );
		}
		// An end date already past is not a reason to hide the offer: only
		// the date line goes.
		if ( 'offer' === $type && isset( $attrs['until'] ) && is_string( $attrs['until'] ) && null !== self::date( $attrs['until'] ) && $attrs['until'] < self::today() ) {
			unset( $attrs['until'] );
		}
		$clean = self::clean( $type, $attrs );
		if ( null === $clean ) {
			return '';
		}
		$method = 'render_' . str_replace( '-', '_', $type );
		// Square brackets anywhere in the markup (also in what WooCommerce
		// gives, such as an image's alternative text) become entities, so no
		// shortcode runs from a block. The structured data of the questions
		// block is added after, built so it holds none in its strings.
		self::$extra_class = isset( $clean['className'] ) ? $clean['className'] : '';
		try {
			$html = str_replace( array( '[', ']' ), array( '&#91;', '&#93;' ), (string) self::$method( $clean ) );
		} finally {
			self::$extra_class = '';
		}
		return 'faq' === $type ? $html . self::faq_data( $clean ) : $html;
	}

	/**
	 * The opening of a block's box, with its classes.
	 *
	 * @param string $type Block type.
	 * @return string
	 */
	private static function open( $type ) {
		return '<section class="' . esc_attr( trim( 'aeff-block aeff-' . $type . ' ' . self::$extra_class ) ) . '">';
	}

	/**
	 * A block's heading, when it has one.
	 *
	 * @param array $clean Clean attributes.
	 * @return string
	 */
	private static function heading( array $clean ) {
		return isset( $clean['title'] ) ? '<h2 class="aeff-title">' . self::out( $clean['title'] ) . '</h2>' : '';
	}

	/**
	 * Offer.
	 *
	 * @param array $clean Clean attributes.
	 * @return string
	 */
	private static function render_offer( array $clean ) {
		$html = self::open( 'offer' ) . self::heading( $clean );
		if ( isset( $clean['text'] ) ) {
			$html .= '<div class="aeff-text">' . self::paragraphs( $clean['text'] ) . '</div>';
		}
		if ( isset( $clean['until'] ) ) {
			$time = strtotime( $clean['until'] . ' 12:00:00 UTC' );
			/* translators: %s: the date the offer ends. */
			$html .= '<p class="aeff-until">' . self::out( sprintf( __( 'Offer ends %s', 'ad-efficiency' ), wp_date( (string) get_option( 'date_format', 'j F Y' ), $time, new DateTimeZone( 'UTC' ) ) ) ) . '</p>';
		}
		if ( isset( $clean['button_url'] ) ) {
			$html .= '<p class="aeff-actions"><a class="aeff-button" href="' . esc_url( $clean['button_url'] ) . '">' . self::out( $clean['button_text'] ) . '</a></p>';
		}
		return $html . '</section>';
	}

	/**
	 * Benefits.
	 *
	 * @param array $clean Clean attributes.
	 * @return string
	 */
	private static function render_benefits( array $clean ) {
		$html = self::open( 'benefits' ) . self::heading( $clean ) . '<ul class="aeff-list">';
		foreach ( $clean['items'] as $item ) {
			$html .= '<li>' . self::out( $item ) . '</li>';
		}
		return $html . '</ul></section>';
	}

	/**
	 * Questions, each one opened by a click with no script (details), and
	 * the FAQPage structured data when it was asked for.
	 *
	 * @param array $clean Clean attributes.
	 * @return string
	 */
	private static function render_faq( array $clean ) {
		$html = self::open( 'faq' ) . self::heading( $clean );
		foreach ( $clean['items'] as $item ) {
			$html .= '<details class="aeff-question"><summary>' . self::out( $item['q'] ) . '</summary><div class="aeff-answer">' . self::paragraphs( $item['a'] ) . '</div></details>';
		}
		return $html . '</section>';
	}

	/**
	 * The FAQPage structured data of a questions block, only when it was
	 * asked for. Data, not a script: built by hand around JSON strings so
	 * that within the strings every character that could end the element,
	 * start markup or open a shortcode is a JSON escape.
	 *
	 * @param array $clean Clean attributes.
	 * @return string
	 */
	private static function faq_data( array $clean ) {
		if ( empty( $clean['schema'] ) ) {
			return '';
		}
		$data = array();
		foreach ( $clean['items'] as $item ) {
			$data[] = '{"@type":"Question","name":' . self::json_text( $item['q'] ) . ',"acceptedAnswer":{"@type":"Answer","text":' . self::json_text( $item['a'] ) . '}}';
		}
		return '<script type="application/ld+json">{"@context":"https://schema.org","@type":"FAQPage","mainEntity":[' . implode( ',', $data ) . ']}</script>';
	}

	/**
	 * A JSON string for structured data: no character in it can end a script
	 * element, start markup or open a shortcode.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function json_text( $text ) {
		$json = wp_json_encode( (string) $text, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE );
		$json = is_string( $json ) ? $json : '""';
		return str_replace( array( '[', ']' ), array( '\\u005B', '\\u005D' ), $json );
	}

	/**
	 * Shipping, returns and payment.
	 *
	 * @param array $clean Clean attributes.
	 * @return string
	 */
	private static function render_shipping_returns( array $clean ) {
		$labels = array(
			'shipping' => __( 'Delivery', 'ad-efficiency' ),
			'returns'  => __( 'Returns', 'ad-efficiency' ),
			'payment'  => __( 'Payment', 'ad-efficiency' ),
		);
		$html   = self::open( 'shipping-returns' ) . self::heading( $clean ) . '<dl class="aeff-policies">';
		foreach ( $labels as $key => $label ) {
			if ( isset( $clean[ $key ] ) ) {
				$html .= '<dt>' . self::out( $label ) . '</dt><dd>' . self::paragraphs( $clean[ $key ] ) . '</dd>';
			}
		}
		return $html . '</dl></section>';
	}

	/**
	 * Stars as text, with the rating for screen readers.
	 *
	 * @param float $rating Rating, 0 to 5.
	 * @return string
	 */
	private static function stars( $rating ) {
		$full = (int) round( max( 0, min( 5, (float) $rating ) ) );
		/* translators: %s: rating out of 5. */
		$label = sprintf( __( 'Rated %s out of 5', 'ad-efficiency' ), number_format_i18n( (float) $rating, 1 ) );
		return '<span class="aeff-stars" role="img" aria-label="' . esc_attr( $label ) . '">' . str_repeat( '&#9733;', $full ) . str_repeat( '&#9734;', 5 - $full ) . '</span>';
	}

	/**
	 * Reviews: the product's newest approved reviews, as the shop shows them,
	 * with its average rating and number of reviews. Nothing without them.
	 *
	 * @param array $clean Clean attributes.
	 * @return string
	 */
	private static function render_reviews( array $clean ) {
		$product = self::shop_product( $clean['product_id'] );
		if ( ! $product ) {
			return '';
		}
		$reviews = self::reviews( $product, isset( $clean['count'] ) ? $clean['count'] : 3 );
		if ( ! $reviews ) {
			return '';
		}
		$count = (int) $product->get_review_count();
		$html  = self::open( 'reviews' ) . '<p class="aeff-summary">' . self::stars( $product->get_average_rating() ) . ' ';
		/* translators: 1: average rating, 2: number of reviews, 3: product name. */
		$html .= self::out( sprintf( _n( '%1$s out of 5 from %2$s review of %3$s', '%1$s out of 5 from %2$s reviews of %3$s', $count, 'ad-efficiency' ), number_format_i18n( (float) $product->get_average_rating(), 1 ), number_format_i18n( $count ), wp_strip_all_tags( $product->get_name() ) ) ) . '</p><ul class="aeff-review-list">';
		foreach ( $reviews as $review ) {
			$rating = (int) get_comment_meta( $review->comment_ID, 'rating', true );
			$text   = self::shorten( (string) $review->comment_content, 600 );
			$author = self::shorten( (string) $review->comment_author, 60 );
			$html  .= '<li class="aeff-review">';
			if ( $rating > 0 ) {
				$html .= self::stars( $rating );
			}
			$html .= '<blockquote class="aeff-review-text">' . self::paragraphs( $text ) . '</blockquote>';
			$html .= '<p class="aeff-review-by">' . self::out( '' === $author ? __( 'A customer', 'ad-efficiency' ) : $author );
			if ( function_exists( 'wc_review_is_from_verified_owner' ) && wc_review_is_from_verified_owner( $review->comment_ID ) ) {
				$html .= ' <span class="aeff-verified">' . self::out( __( 'verified owner', 'ad-efficiency' ) ) . '</span>';
			}
			$html .= '</p></li>';
		}
		return $html . '</ul></section>';
	}

	/**
	 * Product: picture, name, price and the shop's own add to cart link, all
	 * read now.
	 *
	 * @param array $clean Clean attributes.
	 * @return string
	 */
	private static function render_product( array $clean ) {
		$product = self::shop_product( $clean['product_id'] );
		if ( ! $product ) {
			return '';
		}
		$link  = (string) get_permalink( $product->get_id() );
		$html  = self::open( 'product' );
		$html .= '<a class="aeff-product-image" href="' . esc_url( $link ) . '">' . wp_kses_post( $product->get_image( 'woocommerce_thumbnail' ) ) . '</a>';
		$html .= '<div class="aeff-product-info"><h2 class="aeff-title"><a href="' . esc_url( $link ) . '">' . self::out( wp_strip_all_tags( $product->get_name() ) ) . '</a></h2>';
		$html .= '<p class="aeff-price">' . wp_kses_post( $product->get_price_html() ) . '</p>';
		$html .= '<p class="aeff-actions"><a class="aeff-button" rel="nofollow" href="' . esc_url( $product->add_to_cart_url() ) . '">' . self::out( wp_strip_all_tags( $product->add_to_cart_text() ) ) . '</a></p></div>';
		return $html . '</section>';
	}
}

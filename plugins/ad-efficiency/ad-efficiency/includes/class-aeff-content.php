<?php
/**
 * Product content: what Ad-Efficiency may read and change on a WooCommerce
 * product, after the site owner turned it on, with a history for undo.
 *
 * @package AdEfficiency
 */

defined( 'ABSPATH' ) || exit;

/**
 * The fields of a product's page content Ad-Efficiency may change: title,
 * description, short description, the pictures' alternative text, the order
 * of the gallery and the main picture (among the product's own pictures),
 * and the search title and description of Yoast SEO or Rank Math when one of
 * them is active.
 *
 * Never the price, the stock, the status, the SKU, categories, variations,
 * orders, customers or settings: nothing outside FIELDS is accepted.
 *
 * Every change is checked against the content it was proposed on (its
 * revision): a product changed meanwhile is not written (409). What a change
 * replaced is kept in a private option per product (the last HISTORY_MAX changes), so it can
 * be undone, and only while the product still holds what the change wrote.
 */
class AEFF_Content {

	/**
	 * Fields a change may hold.
	 */
	const FIELDS = array( 'title', 'description', 'short_description', 'image_alts', 'gallery', 'image', 'seo_title', 'seo_description' );

	/**
	 * Longest values, in characters.
	 */
	const MAX = array(
		'title'             => 200,
		'description'       => 60000,
		'short_description' => 10000,
		'alt'               => 300,
		'seo_title'         => 300,
		'seo_description'   => 1000,
	);

	/**
	 * Pictures of one product handled at most.
	 */
	const MAX_IMAGES = 60;

	/**
	 * Option (one per product, never autoloaded) with the history of
	 * changes: an option, not product meta, so WooCommerce neither shows it
	 * in its REST API nor copies it with a duplicated product.
	 */
	const HISTORY_OPTION = 'aeff_content_history_';

	/**
	 * Largest history of one product, serialised, in bytes: past it the
	 * oldest changes are dropped.
	 */
	const HISTORY_BYTES = 524288;

	/**
	 * Changes kept per product.
	 */
	const HISTORY_MAX = 20;

	/**
	 * Seconds one product stays locked while a change is written.
	 */
	const LOCK_SECONDS = 30;

	/**
	 * Whether the site owner turned product content on.
	 *
	 * @return bool
	 */
	public static function enabled() {
		return (bool) AEFF_Settings::get( 'product_content' ) && class_exists( 'WooCommerce' ) && function_exists( 'wc_get_product' );
	}

	/**
	 * The SEO plugin whose title and description are read and changed:
	 * "yoast", "rankmath" or "".
	 *
	 * @return string
	 */
	public static function seo_plugin() {
		if ( defined( 'WPSEO_VERSION' ) ) {
			return 'yoast';
		}
		if ( class_exists( 'RankMath' ) || defined( 'RANK_MATH_VERSION' ) ) {
			return 'rankmath';
		}
		return '';
	}

	/**
	 * Meta keys of the SEO title and description.
	 *
	 * @return array|null array( title key, description key ), or null.
	 */
	private static function seo_keys() {
		$plugin = self::seo_plugin();
		if ( 'yoast' === $plugin ) {
			return array( '_yoast_wpseo_title', '_yoast_wpseo_metadesc' );
		}
		if ( 'rankmath' === $plugin ) {
			return array( 'rank_math_title', 'rank_math_description' );
		}
		return null;
	}

	/**
	 * A product this request may change: a simple, variable, grouped or
	 * external WooCommerce product (never a variation) the user can edit.
	 *
	 * @param mixed $id Product id.
	 * @return WC_Product|null
	 */
	public static function product( $id ) {
		$id = absint( $id );
		if ( ! $id || 'product' !== get_post_type( $id ) || ! current_user_can( 'edit_post', $id ) ) {
			return null;
		}
		$product = wc_get_product( $id );
		return $product instanceof WC_Product ? $product : null;
	}

	/**
	 * The product's content now, in the shape a change uses.
	 *
	 * @param WC_Product $product Product.
	 * @return array
	 */
	public static function snapshot( $product ) {
		$id      = $product->get_id();
		$post    = get_post( $id );
		$main    = (int) $product->get_image_id();
		$all     = array_map( 'intval', (array) $product->get_gallery_image_ids() );
		$gallery = array_slice( $all, 0, self::MAX_IMAGES );
		$alts    = array();
		foreach ( array_merge( $main ? array( $main ) : array(), $gallery ) as $image ) {
			$alts[ (string) $image ] = (string) get_post_meta( $image, '_wp_attachment_image_alt', true );
		}
		$out = array(
			'title'             => $post ? (string) $post->post_title : '',
			'description'       => $post ? (string) $post->post_content : '',
			'short_description' => $post ? (string) $post->post_excerpt : '',
			'image'             => $main,
			'gallery'           => $gallery,
			'image_alts'        => $alts,
		);
		if ( count( $all ) > self::MAX_IMAGES ) {
			$out['gallery_cut'] = true;
		}
		$keys = self::seo_keys();
		if ( $keys ) {
			$out['seo_title']       = (string) get_post_meta( $id, $keys[0], true );
			$out['seo_description'] = (string) get_post_meta( $id, $keys[1], true );
		}
		return $out;
	}

	/**
	 * The revision of a snapshot: changes whenever any field changes.
	 *
	 * @param array $snapshot Snapshot.
	 * @return string
	 */
	public static function revision( array $snapshot ) {
		return substr( hash( 'sha256', (string) wp_json_encode( $snapshot ) ), 0, 32 );
	}

	/**
	 * The reply about a product: its id, fields, pictures and revision.
	 *
	 * @param WC_Product $product Product.
	 * @return array
	 */
	public static function describe( $product ) {
		$snap   = self::snapshot( $product );
		$images = array();
		foreach ( array_keys( $snap['image_alts'] ) as $image ) {
			$src      = wp_get_attachment_image_src( (int) $image, 'medium' );
			$images[] = array(
				'id'  => (int) $image,
				'url' => is_array( $src ) ? (string) $src[0] : '',
				'alt' => $snap['image_alts'][ $image ],
			);
		}
		return array(
			'product_id' => $product->get_id(),
			'url'        => (string) get_permalink( $product->get_id() ),
			'seo_plugin' => self::seo_plugin(),
			'fields'     => $snap,
			'images'     => $images,
			'revision'   => self::revision( $snap ),
		);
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
	 * Whether a string is plain text of at most $max characters (valid UTF-8,
	 * no control characters).
	 *
	 * @param mixed $text Text.
	 * @param int   $max  Most characters.
	 * @return bool
	 */
	private static function plain( $text, $max ) {
		return is_string( $text ) && self::length( $text ) <= $max && wp_check_invalid_utf8( $text ) === $text && ! preg_match( '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $text );
	}

	/**
	 * Plain text as kept: no tags, whitespace made single, trimmed (unlike
	 * sanitize_text_field, percent signs and SEO variables such as
	 * %%category%% are kept).
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function text( $text ) {
		return trim( (string) preg_replace( '/\s+/u', ' ', wp_strip_all_tags( $text ) ) );
	}

	/**
	 * Shortcode tags and block comments in a text.
	 *
	 * @param string $html Text.
	 * @return string[]
	 */
	private static function active_parts( $html ) {
		$parts = array();
		if ( preg_match_all( '/' . get_shortcode_regex() . '/s', $html, $m ) ) {
			foreach ( $m[2] as $tag ) {
				$parts[] = 'shortcode:' . $tag;
			}
		}
		if ( preg_match_all( '/<!--\s*\/?wp:([a-z0-9_\/-]+)/i', $html, $m ) ) {
			foreach ( $m[1] as $block ) {
				$parts[] = 'block:' . strtolower( $block );
			}
		}
		return array_values( array_unique( $parts ) );
	}

	/**
	 * A change checked against the product's snapshot, in its clean form, or
	 * null when anything in it is not allowed.
	 *
	 * @param mixed $changes Changes (field => value).
	 * @param array $snap    The product's snapshot.
	 * @return array|null
	 */
	public static function clean( $changes, array $snap ) {
		if ( ! is_array( $changes ) || array() === $changes || array_diff( array_keys( $changes ), self::FIELDS ) ) {
			return null;
		}
		// A gallery larger than what is handled is never written back shortened.
		if ( ( isset( $changes['gallery'] ) || isset( $changes['image'] ) ) && ! empty( $snap['gallery_cut'] ) ) {
			return null;
		}
		$own   = array_map( 'intval', array_keys( $snap['image_alts'] ) );
		$clean = array();
		foreach ( $changes as $field => $value ) {
			switch ( $field ) {
				case 'title':
					if ( ! self::plain( $value, self::MAX['title'] ) || '' === self::text( $value ) ) {
						return null;
					}
					$clean['title'] = self::text( $value );
					break;
				case 'description':
				case 'short_description':
					if ( ! is_string( $value ) || self::length( $value ) > self::MAX[ $field ] || wp_check_invalid_utf8( $value ) !== $value ) {
						return null;
					}
					$html = wp_kses_post( $value );
					// No shortcode or block the page does not already have: they
					// run on the shop's front end, beyond what a text change is.
					if ( array_diff( self::active_parts( $html ), self::active_parts( (string) $snap[ $field ] ) ) ) {
						return null;
					}
					$clean[ $field ] = $html;
					break;
				case 'seo_title':
				case 'seo_description':
					if ( ! array_key_exists( $field, $snap ) || ! self::plain( $value, self::MAX[ $field ] ) ) {
						return null;
					}
					$clean[ $field ] = self::text( $value );
					break;
				case 'image_alts':
					if ( ! is_array( $value ) || array() === $value || count( $value ) > self::MAX_IMAGES + 1 ) {
						return null;
					}
					$alts = array();
					foreach ( $value as $image => $alt ) {
						if ( ! preg_match( '/^[1-9][0-9]{0,19}$/', (string) $image ) || ! in_array( (int) $image, $own, true ) || ! self::plain( $alt, self::MAX['alt'] ) ) {
							return null;
						}
						// One of the product's own pictures (checked above): whoever may
						// edit the products may change its alternative text.
						// phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce's own product capabilities.
						if ( 'attachment' !== get_post_type( (int) $image ) || ! ( current_user_can( 'edit_post', (int) $image ) || ( current_user_can( 'edit_others_products' ) && current_user_can( 'edit_published_products' ) ) ) ) {
							return null;
						}
						$alts[ (string) (int) $image ] = self::text( $alt );
					}
					$clean['image_alts'] = $alts;
					break;
				case 'gallery':
					// A new order of the product's own pictures: the same set.
					if ( ! is_array( $value ) || count( $value ) > self::MAX_IMAGES ) {
						return null;
					}
					$order = array();
					foreach ( $value as $image ) {
						if ( ! is_int( $image ) && ! ( is_string( $image ) && preg_match( '/^[1-9][0-9]{0,19}$/', $image ) ) ) {
							return null;
						}
						$order[] = (int) $image;
					}
					$want = $order;
					$have = $snap['gallery'];
					sort( $want );
					sort( $have );
					if ( count( array_unique( $order ) ) !== count( $order ) || $want !== $have ) {
						return null;
					}
					$clean['gallery'] = $order;
					break;
				case 'image':
					// The main picture: one of the product's own pictures.
					if ( ! ( is_int( $value ) || ( is_string( $value ) && preg_match( '/^[1-9][0-9]{0,19}$/', $value ) ) ) || ! in_array( (int) $value, $own, true ) ) {
						return null;
					}
					$clean['image'] = (int) $value;
					break;
			}
		}
		// The main picture and the gallery stay one set of pictures: a main
		// picture taken from the gallery leaves it, the previous one joins it.
		if ( isset( $clean['image'] ) && $clean['image'] !== (int) $snap['image'] ) {
			$gallery = isset( $clean['gallery'] ) ? $clean['gallery'] : $snap['gallery'];
			$gallery = array_values( array_diff( $gallery, array( $clean['image'] ) ) );
			if ( $snap['image'] ) {
				array_unshift( $gallery, (int) $snap['image'] );
			}
			$clean['gallery'] = $gallery;
		}
		return $clean;
	}

	/**
	 * Write a clean change (no check here: callers check first).
	 *
	 * @param WC_Product $product Product.
	 * @param array      $values  Field => value, as clean() gives them.
	 * @return bool
	 */
	private static function write( $product, array $values ) {
		$id   = $product->get_id();
		$post = array( 'ID' => $id );
		$map  = array(
			'title'             => 'post_title',
			'description'       => 'post_content',
			'short_description' => 'post_excerpt',
		);
		foreach ( $map as $field => $column ) {
			if ( array_key_exists( $field, $values ) ) {
				$post[ $column ] = $values[ $field ];
			}
		}
		if ( count( $post ) > 1 ) {
			// The values are already clean (clean(), or what the product held
			// before for an undo): WordPress's own filter on save would also
			// strip what the fields not in this change hold (an iframe in the
			// description when only the title changes) for a user without
			// unfiltered_html, and an undo would not give it back.
			$kses = false !== has_filter( 'content_save_pre', 'wp_filter_post_kses' );
			if ( $kses ) {
				kses_remove_filters();
			}
			try {
				$done = wp_update_post( wp_slash( $post ), true );
			} finally {
				if ( $kses ) {
					kses_init_filters();
				}
			}
			if ( is_wp_error( $done ) || ! $done ) {
				return false;
			}
		}
		if ( isset( $values['image_alts'] ) ) {
			foreach ( $values['image_alts'] as $image => $alt ) {
				update_post_meta( (int) $image, '_wp_attachment_image_alt', wp_slash( $alt ) );
			}
		}
		if ( array_key_exists( 'image', $values ) || array_key_exists( 'gallery', $values ) ) {
			$product = wc_get_product( $id );
			if ( array_key_exists( 'image', $values ) ) {
				$product->set_image_id( (int) $values['image'] );
			}
			if ( array_key_exists( 'gallery', $values ) ) {
				$product->set_gallery_image_ids( array_map( 'intval', $values['gallery'] ) );
			}
			$product->save();
		}
		$keys = self::seo_keys();
		if ( $keys ) {
			if ( array_key_exists( 'seo_title', $values ) ) {
				update_post_meta( $id, $keys[0], wp_slash( $values['seo_title'] ) );
			}
			if ( array_key_exists( 'seo_description', $values ) ) {
				update_post_meta( $id, $keys[1], wp_slash( $values['seo_description'] ) );
			}
		}
		clean_post_cache( $id );
		return true;
	}

	/**
	 * The values of these fields in a snapshot (image_alts: only the
	 * pictures named).
	 *
	 * @param array $snap   Snapshot.
	 * @param array $fields Field => value (only the keys are used).
	 * @return array
	 */
	private static function pick( array $snap, array $fields ) {
		$out = array();
		foreach ( $fields as $field => $value ) {
			if ( 'image_alts' === $field ) {
				$out['image_alts'] = array();
				foreach ( array_keys( $value ) as $image ) {
					$out['image_alts'][ (string) $image ] = isset( $snap['image_alts'][ (string) $image ] ) ? $snap['image_alts'][ (string) $image ] : '';
				}
			} elseif ( array_key_exists( $field, $snap ) ) {
				$out[ $field ] = $snap[ $field ];
			}
		}
		return $out;
	}

	/**
	 * The token of the lock this request holds, per product.
	 *
	 * @var string[]
	 */
	private static $locks = array();

	/**
	 * Take the product's lock (one change at a time); false when another
	 * request holds it. One atomic row in the options table: INSERT IGNORE,
	 * and a lock older than LOCK_SECONDS taken over only if it is still the
	 * same one.
	 *
	 * @param int $id Product id.
	 * @return bool
	 */
	private static function lock( $id ) {
		global $wpdb;
		$name  = 'aeff_content_lock_' . (int) $id;
		$token = time() . ':' . wp_generate_password( 20, false );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One atomic lock row.
		$taken = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'off')", $name, $token ) );
		if ( 1 !== $taken ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- As above.
			$old   = (string) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $name ) );
			$since = (int) strtok( $old, ':' );
			if ( '' === $old || ( $since && time() - $since <= self::LOCK_SECONDS ) ) {
				return false;
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- As above.
			$taken = $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s", $token, $name, $old ) );
			if ( 1 !== $taken ) {
				return false;
			}
		}
		self::$locks[ (int) $id ] = $token;
		return true;
	}

	/**
	 * Release the product's lock, if it is still this request's.
	 *
	 * @param int $id Product id.
	 */
	private static function unlock( $id ) {
		global $wpdb;
		if ( ! isset( self::$locks[ (int) $id ] ) ) {
			return;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- As in lock().
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s", 'aeff_content_lock_' . (int) $id, self::$locks[ (int) $id ] ) );
		unset( self::$locks[ (int) $id ] );
	}

	/**
	 * The product's history (newest last).
	 *
	 * @param int $id Product id.
	 * @return array
	 */
	public static function history( $id ) {
		$history = get_option( self::HISTORY_OPTION . (int) $id, array() );
		return is_array( $history ) ? array_values( $history ) : array();
	}

	/**
	 * Keep a product's history: the last HISTORY_MAX changes, the oldest
	 * dropped while it is larger than HISTORY_BYTES.
	 *
	 * @param int   $id      Product id.
	 * @param array $history History, newest last.
	 */
	private static function keep_history( $id, array $history ) {
		$history = array_slice( array_values( $history ), -self::HISTORY_MAX );
		$left    = count( $history );
		$size    = strlen( maybe_serialize( $history ) );
		while ( $left > 1 && $size > self::HISTORY_BYTES ) {
			array_shift( $history );
			$left = count( $history );
			$size = strlen( maybe_serialize( $history ) );
		}
		update_option( self::HISTORY_OPTION . (int) $id, $history, false );
	}

	/**
	 * A deleted product takes its history with it.
	 *
	 * @param int $id Post id.
	 */
	public static function forget( $id ) {
		delete_option( self::HISTORY_OPTION . (int) $id );
	}

	/**
	 * Apply a change proposed on a revision.
	 *
	 * @param WC_Product $product   Product.
	 * @param mixed      $changes   Changes.
	 * @param string     $revision  The revision the change was proposed on.
	 * @param string     $change_id Ad-Efficiency's id of the change (a UUID).
	 * @return array array( status, code or reply ).
	 */
	public static function apply( $product, $changes, $revision, $change_id ) {
		$id = $product->get_id();
		if ( ! self::lock( $id ) ) {
			return array( 409, 'busy' );
		}
		try {
			clean_post_cache( $id );   // (as it is now, under the lock, not as this request read it)
			$product = wc_get_product( $id );
			foreach ( self::history( $id ) as $entry ) {
				if ( isset( $entry['change_id'] ) && $entry['change_id'] === $change_id ) {
					return array( 409, 'already_applied' );
				}
			}
			$snap = self::snapshot( $product );
			if ( ! hash_equals( self::revision( $snap ), (string) $revision ) ) {
				return array( 409, 'changed' );
			}
			$clean = self::clean( $changes, $snap );
			if ( null === $clean ) {
				return array( 400, 'invalid_request' );
			}
			$before = self::pick( $snap, $clean );
			if ( ! self::write( $product, $clean ) ) {
				return array( 500, 'internal_error' );
			}
			$product   = wc_get_product( $id );
			$after     = self::pick( self::snapshot( $product ), $clean );
			$history   = self::history( $id );
			$history[] = array(
				'change_id' => $change_id,
				'at'        => gmdate( 'c' ),
				'user'      => get_current_user_id(),
				'before'    => $before,
				'after'     => $after,
				'undone'    => false,
			);
			self::keep_history( $id, $history );
			return array(
				200,
				array_merge(
					self::describe( $product ),
					array(
						'change_id' => $change_id,
						'before'    => $before,
						'after'     => $after,
					)
				),
			);
		} finally {
			self::unlock( $id );
		}
	}

	/**
	 * Undo a change: only while the product holds what it wrote.
	 *
	 * @param WC_Product $product   Product.
	 * @param string     $change_id Ad-Efficiency's id of the change.
	 * @return array array( status, code or reply ).
	 */
	public static function undo( $product, $change_id ) {
		$id = $product->get_id();
		if ( ! self::lock( $id ) ) {
			return array( 409, 'busy' );
		}
		try {
			clean_post_cache( $id );   // (as it is now, under the lock, not as this request read it)
			$product = wc_get_product( $id );
			$history = self::history( $id );
			$found   = null;
			foreach ( $history as $i => $entry ) {
				if ( isset( $entry['change_id'] ) && $entry['change_id'] === $change_id ) {
					$found = $i;
				}
			}
			if ( null === $found ) {
				return array( 404, 'not_found' );
			}
			$entry = $history[ $found ];
			if ( ! empty( $entry['undone'] ) ) {
				return array( 409, 'already_undone' );
			}
			$now = self::pick( self::snapshot( $product ), $entry['after'] );
			if ( wp_json_encode( $now ) !== wp_json_encode( $entry['after'] ) ) {
				return array( 409, 'changed_since' );
			}
			$snap   = self::snapshot( $product );
			$before = $entry['before'];
			// The pictures named must still be the product's own.
			$own = array_map( 'strval', array_keys( $snap['image_alts'] ) );
			if ( isset( $before['image_alts'] ) && array_diff( array_keys( $before['image_alts'] ), $own ) ) {
				return array( 409, 'changed_since' );
			}
			if ( ! self::write( $product, $before ) ) {
				return array( 500, 'internal_error' );
			}
			$history[ $found ]['undone']    = true;
			$history[ $found ]['undone_at'] = gmdate( 'c' );
			self::keep_history( $id, $history );
			return array(
				200,
				array_merge(
					self::describe( wc_get_product( $id ) ),
					array(
						'change_id' => $change_id,
						'undone'    => true,
					)
				),
			);
		} finally {
			self::unlock( $id );
		}
	}
}

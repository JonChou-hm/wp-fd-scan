<?php
/**
 * Migration from AAWP and Lasso: imports their products and keeps their shortcodes working.
 *
 * Reads the other plugin's data directly and leaves it untouched. Stored Amazon data is not
 * copied, since Amazon only allows it fresh from its API.
 *
 * @package Showroom
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- one-off reads of AAWP/Lasso tables, also when inactive; no API, nothing to cache.
class Devenzi_Showroom_Migrate {

	/** Where a product came from: "aawp:ASIN", "lasso:ID" (Lasso Pro) or "surl:ID" (Lasso Lite). */
	const FROM = '_devenzi_showroom_from';

	/** Shortcode tags AAWP may use ("amazon" by default, changeable in AAWP). */
	const AAWP_TAGS = array( 'amazon', 'aawp' );

	/** Scan result, cached briefly because reading other plugins' data is costly. */
	const SCAN = 'devenzi_showroom_migrate_scan';

	/** @var array|null Library products of this request, for old shortcodes. */
	private static $library = null;

	public static function init() {
		// Late, so only tags no other plugin registered are taken.
		add_action( 'wp_loaded', array( __CLASS__, 'shortcodes' ) );
		add_action( 'rest_api_init', array( __CLASS__, 'register_rest' ) );
	}

	public static function shortcodes() {
		if ( ! Devenzi_Showroom_Settings::get( 'compatShortcodes' ) ) {
			return;
		}
		/**
		 * Shortcode tags read as AAWP shortcodes when AAWP is not active.
		 *
		 * @param string[] $tags Tags.
		 */
		foreach ( (array) apply_filters( 'devenzi_showroom_aawp_shortcode_tags', self::AAWP_TAGS ) as $tag ) {
			if ( is_string( $tag ) && '' !== $tag && ! shortcode_exists( $tag ) ) {
				add_shortcode( $tag, array( __CLASS__, 'aawp' ) );
			}
		}
		if ( ! shortcode_exists( 'lasso' ) ) {
			add_shortcode( 'lasso', array( __CLASS__, 'lasso' ) );
		}
	}

	/* Sources */

	private static function table( $name ) {
		global $wpdb;
		$t = $wpdb->prefix . $name;
		return $t === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $t ) ) ) ? $t : '';
	}

	/** Published posts of another plugin's type, read directly as it may be inactive. */
	private static function posts_of( $type ) {
		global $wpdb;
		return $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_title, post_name FROM {$wpdb->posts} WHERE post_type = %s AND post_status = 'publish' ORDER BY ID", $type ) );
	}

	/** ASINs in AAWP shortcodes and blocks of published content, also where AAWP never stored them. */
	private static function used_asins() {
		global $wpdb;
		$tags = implode( '|', array_map( 'preg_quote', (array) apply_filters( 'devenzi_showroom_aawp_shortcode_tags', self::AAWP_TAGS ) ) );
		$out  = array();
		$like = array();
		foreach ( (array) apply_filters( 'devenzi_showroom_aawp_shortcode_tags', self::AAWP_TAGS ) as $t ) {
			$like[] = '%[' . $wpdb->esc_like( $t ) . ' %';
		}
		$where = implode( ' OR ', array_fill( 0, count( $like ), 'post_content LIKE %s' ) );
		if ( ! $like ) {
			return array();
		}
		// Batches of 100 keep memory flat on sites with thousands of posts.
		$last = 0;
		do {
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_content FROM {$wpdb->posts} WHERE ID > %d AND post_status IN ('publish','future','draft','private') AND post_type NOT IN ('revision','attachment') AND ( $where ) ORDER BY ID LIMIT 100", array_merge( array( $last ), $like ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $where is only placeholders
			foreach ( $rows as $row ) {
				$last = (int) $row->ID;
				if ( preg_match_all( '/\[(?:' . $tags . ')\b[^\]]*\b(?:box|link|fields)\s*=\s*["\']([^"\'\]]+)/i', $row->post_content, $m ) ) {
					foreach ( $m[1] as $list ) {
						foreach ( preg_split( '/[\s,]+/', $list ) as $a ) {
							if ( preg_match( '/^[A-Z0-9]{10}$/i', $a ) ) {
								$out[ strtoupper( $a ) ] = true;
							}
						}
					}
				}
			}
		} while ( 100 === count( $rows ) );
		return array_keys( $out );
	}

	/** Serialized data from another plugin, without ever creating objects. */
	private static function unpack( $v ) {
		if ( ! is_string( $v ) || ! is_serialized( $v ) ) {
			return $v;
		}
		$r = @unserialize( trim( $v ), array( 'allowed_classes' => false ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors,WordPress.PHP.DiscouragedPHPFunctions
		return false === $r ? '' : $r;
	}

	/** Terms of many posts in one query; works with an unregistered taxonomy. */
	private static function terms_of( $ids, $taxonomy ) {
		global $wpdb;
		if ( ! $ids ) {
			return array();
		}
		$in  = implode( ',', array_map( 'intval', $ids ) );
		$out = array();
		foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT tr.object_id, t.name FROM {$wpdb->term_relationships} tr JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id JOIN {$wpdb->terms} t ON t.term_id = tt.term_id WHERE tt.taxonomy = %s AND tr.object_id IN ($in) ORDER BY tr.term_order, t.name", $taxonomy ) ) as $r ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- ids are integers
			if ( ! isset( $out[ (int) $r->object_id ] ) ) {
				$out[ (int) $r->object_id ] = html_entity_decode( $r->name, ENT_QUOTES, 'UTF-8' ); // WordPress stores "&" as "&amp;".
			}
		}
		return $out;
	}

	/** Does an Amazon link go to the site's own Amazon store? */
	private static function home_store( $url ) {
		$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		$home = Devenzi_Showroom_Settings::MARKETS[ Devenzi_Showroom_Settings::get( 'amazonMarket' ) ];
		return preg_replace( '/^(www|smile)\./', '', $host ) === $home;
	}

	/** Currency of a price Lasso stored as typed ("$19.99", "19,99 €"), else the site's currency. */
	private static function currency_of( $price ) {
		$code = '';
		Devenzi_Showroom_Feed::money( $price, $code );
		if ( '' !== $code ) {
			return $code;
		}
		return Devenzi_Showroom_Settings::get( 'currency' );
	}

	private static function asin_of( $url ) {
		return preg_match( '#amazon\.[a-z.]+/(?:.*/)?(?:dp|gp/product|gp/aw/d|exec/obidos/asin)/([A-Z0-9]{10})#i', (string) $url, $m ) ? strtoupper( $m[1] ) : '';
	}

	/**
	 * Collects everything importable as unsaved products.
	 *
	 * @return array{ sources: array, items: array }
	 */
	public static function collect( $fresh = false ) {
		global $wpdb;
		$cached = $fresh ? false : get_transient( self::SCAN );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		$items   = array();
		$sources = array();

		// AAWP: product table, lists (bestsellers, new releases) and ASINs used in content.
		$t = self::table( 'aawp_products' );
		$cats = array();
		$l    = self::table( 'aawp_lists' );
		if ( $l ) {
			foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT id, type, keywords, product_asins FROM %i', $l ) ) as $row ) {
				foreach ( preg_split( '/[\s,]+/', (string) $row->product_asins ) as $a ) {
					$a = strtoupper( $a );
					if ( preg_match( '/^[A-Z0-9]{10}$/', $a ) && ! isset( $cats[ $a ] ) && '' !== trim( (string) $row->keywords ) ) {
						$cats[ $a ] = sanitize_text_field( $row->keywords );
					}
				}
			}
		}
		$aawp = array();
		if ( $t ) {
			foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i', $t ), ARRAY_A ) as $row ) {
				$a = strtoupper( (string) $row['asin'] );
				if ( preg_match( '/^[A-Z0-9]{10}$/', $a ) ) {
					$aawp[ $a ] = isset( $row['title'] ) ? (string) $row['title'] : '';
				}
			}
		}
		foreach ( array_keys( $cats ) as $a ) {
			$aawp += array( $a => '' );
		}
		foreach ( self::used_asins() as $a ) {
			$aawp += array( $a => '' );
		}
		if ( $aawp ) {
			$sources['aawp'] = array(
				'name'  => 'AAWP',
				'count' => count( $aawp ),
				'lists' => $l ? count( array_unique( $cats ) ) : 0,
			);
		}
		foreach ( $aawp as $a => $title ) {
			$items[] = array(
				'from'    => 'aawp:' . $a,
				'product' => array(
					// Only the product name from Amazon's title, no other Amazon data.
					'title'    => '' !== Devenzi_Showroom_Store::product_name( $title ) ? Devenzi_Showroom_Store::product_name( $title ) : sprintf( /* translators: %s: ASIN */ __( 'Amazon product %s', 'devenzi-product-boxes' ), $a ),
					'asin'     => $a,
					'category' => isset( $cats[ $a ] ) ? $cats[ $a ] : '',
					'source'   => 'aawp',
				),
			);
		}

		// Lasso Pro (post type lasso-urls, target in lasso_url_details) and Lasso Lite (surl, meta).
		$details = self::table( 'lasso_url_details' );
		foreach ( array( 'lasso-urls' => 'lasso', 'surl' => 'surl' ) as $type => $key ) {
			$posts = self::posts_of( $type );
			if ( ! $posts ) {
				continue;
			}
			$sources[ $key ] = array(
				'name'  => 'surl' === $key ? 'Lasso Lite' : 'Lasso',
				'count' => count( $posts ),
			);
			$pre  = 'surl' === $key ? '_' : '';
			$ids  = array_map( 'intval', wp_list_pluck( $posts, 'ID' ) );
			$cats = self::terms_of( $ids, 'surl' === $key ? 'lasso-lite-cat' : 'lasso-cat' );
			update_meta_cache( 'post', $ids );
			$targets = array();
			if ( 'lasso' === $key && $details ) {
				foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT lasso_id, redirect_url FROM %i', $details ) ) as $r ) {
					$targets[ (int) $r->lasso_id ] = (string) $r->redirect_url;
				}
			}
			foreach ( $posts as $post ) {
				$id   = (int) $post->ID;
				$url  = 'surl' === $key ? get_post_meta( $id, '_surl_redirect', true ) : ( isset( $targets[ $id ] ) ? $targets[ $id ] : '' );
				$url  = esc_url_raw( (string) $url );
				$asin = self::asin_of( $url );
				// Short links (amzn.to, a.co) count as Amazon too, so no Amazon data is copied.
				$amazon = '' !== $asin || Devenzi_Showroom_Store::is_amazon( array( 'url' => $url, 'asin' => '' ) );
				// Keep only the ASIN so links get the current partner tag, unless none is set yet or the
				// link goes to another Amazon store than the site's (amazon.com on a German site).
				if ( $asin && '' !== (string) Devenzi_Showroom_Settings::get( 'amazonTag' ) && self::home_store( $url ) ) {
					$url = '';
				}
				$p = array(
					// Lasso copied Amazon's title; keep only the product name.
					'title'    => $amazon && '' !== Devenzi_Showroom_Store::product_name( $post->post_title ) ? Devenzi_Showroom_Store::product_name( $post->post_title ) : html_entity_decode( (string) $post->post_title, ENT_QUOTES | ENT_HTML5, 'UTF-8' ),
					'url'      => $url,
					'asin'     => $asin,
					'subtitle' => (string) get_post_meta( $id, 'surl' === $key ? '_description' : 'affiliate_desc', true ),
					'badge'    => (string) get_post_meta( $id, $pre . 'badge_text', true ),
					'category' => isset( $cats[ $id ] ) ? $cats[ $id ] : '',
					'source'   => 'lasso',
				);
				// Lasso prices and images are the site's own, except for Amazon products.
				if ( ! $amazon ) {
					$p['price']    = (string) get_post_meta( $id, $pre . 'price', true );
					$p['currency'] = self::currency_of( $p['price'] );
					$thumb      = (int) get_post_meta( $id, 'surl' === $key ? '_thumbnail_id' : 'lasso_thumbnail_id', true );
					$img        = $thumb ? wp_get_attachment_url( $thumb ) : (string) get_post_meta( $id, 'surl' === $key ? '_lasso_lite_custom_thumbnail' : 'lasso_custom_thumbnail', true );
					if ( $img && ! preg_match( '#(media-amazon|images-amazon|ssl-images-amazon)\.#i', $img ) ) {
						$p['images'] = array( esc_url_raw( $img ) );
					}
				}
				$items[] = array(
					'from'    => $key . ':' . $id,
					'ref'     => (string) $post->post_name,
					'product' => $p,
				);
			}
		}
		$out = array(
			'sources' => $sources,
			'items'   => $items,
		);
		set_transient( self::SCAN, $out, 10 * MINUTE_IN_SECONDS );
		return $out;
	}

	/** Library products by where they came from, by ASIN and by link. */
	private static function known() {
		global $wpdb;
		$from = array();
		// Products the user put in the trash count too: a second takeover must not bring them back.
		foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT m.post_id, m.meta_value, p.post_status FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE m.meta_key = %s AND p.post_type = %s AND p.post_status IN ( 'publish', 'trash' )", self::FROM, Devenzi_Showroom_Store::PRODUCT ) ) as $r ) {
			if ( 'publish' === $r->post_status || ! isset( $from[ $r->meta_value ] ) ) {
				$from[ $r->meta_value ] = 'trash' === $r->post_status ? -1 : (int) $r->post_id;
			}
		}
		$asin = array();
		$url  = array();
		foreach ( Devenzi_Showroom_Store::get_products() as $p ) {
			if ( '' !== $p['asin'] ) {
				$asin[ strtoupper( $p['asin'] ) ] = (int) $p['id'];
			}
			if ( '' !== $p['url'] ) {
				$url[ untrailingslashit( $p['url'] ) ] = (int) $p['id'];
			}
		}
		return array( $from, $asin, $url );
	}

	/** The library product for an item, -1 for one the user deleted, 0 for none. */
	private static function match( $item, $known ) {
		list( $from, $asin, $url ) = $known;
		if ( isset( $from[ $item['from'] ] ) && ( -1 === $from[ $item['from'] ] || Devenzi_Showroom_Store::get_product( $from[ $item['from'] ] ) ) ) {
			return $from[ $item['from'] ];
		}
		$p   = $item['product'];
		$hit = 0;
		if ( ! empty( $p['asin'] ) && isset( $asin[ $p['asin'] ] ) ) {
			$hit = $asin[ $p['asin'] ];
		} elseif ( ! empty( $p['url'] ) && isset( $url[ untrailingslashit( $p['url'] ) ] ) ) {
			$hit = $url[ untrailingslashit( $p['url'] ) ];
		}
		return $hit && ! self::other_lasso_entry( $item, $hit ) ? $hit : 0;
	}

	/**
	 * Two Lasso links to the same product with their own name or badge ("Best value") stay two
	 * products, so the second link keeps what it showed. Products the user made are always reused.
	 */
	private static function other_lasso_entry( $item, $id ) {
		if ( 0 !== strpos( $item['from'], 'lasso:' ) && 0 !== strpos( $item['from'], 'surl:' ) ) {
			return false;
		}
		$came = (array) get_post_meta( $id, self::FROM, false );
		if ( ! preg_grep( '/^(lasso|surl):/', $came ) ) {
			return false;
		}
		$have = Devenzi_Showroom_Store::get_product( $id );
		$want = Devenzi_Showroom_Store::sanitize_product( $item['product'] );
		return $have && ( $have['title'] !== $want['title'] || $have['badge'] !== $want['badge'] );
	}

	/** What a takeover would do: sources and how many products are new. */
	public static function status( $fresh = false ) {
		$c     = self::collect( $fresh );
		$known = self::known();
		$new   = 0;
		foreach ( $c['items'] as $it ) {
			$new += self::match( $it, $known ) ? 0 : 1;
		}
		return array(
			'sources'    => $c['sources'],
			'total'      => count( $c['items'] ),
			'new'        => $new,
			'shortcodes' => (bool) Devenzi_Showroom_Settings::get( 'compatShortcodes' ),
			// Tags still held by another plugin.
			'active'     => self::taken(),
		);
	}

	/** Old shortcode tags that belong to another plugin right now, as "[tag]". */
	private static function taken() {
		global $shortcode_tags;
		$out = array();
		foreach ( array_merge( (array) apply_filters( 'devenzi_showroom_aawp_shortcode_tags', self::AAWP_TAGS ), array( 'lasso' ) ) as $tag ) {
			if ( isset( $shortcode_tags[ $tag ] ) && ! ( is_array( $shortcode_tags[ $tag ] ) && __CLASS__ === $shortcode_tags[ $tag ][0] ) ) {
				$out[] = '[' . $tag . ']';
			}
		}
		return $out;
	}

	/**
	 * What a takeover would do, item by item, without saving anything: the same matching as run(),
	 * products the run would create in between included. Returns counts and the first $limit items:
	 * [ action new|link|skip, source, title, asin, shop, price, currency, category, badge, target, notes ].
	 */
	public static function preview( $limit = 200 ) {
		$c       = self::collect();
		$known   = self::known();
		$bad     = get_transient( 'devenzi_showroom_migrate_failed' );
		$bad     = is_array( $bad ) ? $bad : array();
		$planned = array(); // ASIN or link => item the run would create first
		$counts  = array(
			'new'  => 0,
			'link' => 0,
			'skip' => 0,
		);
		$items   = array();
		foreach ( $c['items'] as $it ) {
			$p      = Devenzi_Showroom_Store::sanitize_product( $it['product'] );
			$notes  = array();
			$target = '';
			$id     = isset( $bad[ $it['from'] ] ) ? -2 : self::match( $it, $known );
			$key    = '' !== $p['asin'] ? 'a:' . strtoupper( $p['asin'] ) : ( '' !== $p['url'] ? 'u:' . untrailingslashit( $p['url'] ) : '' );
			if ( -2 === $id ) {
				$action  = 'skip';
				$notes[] = 'failed';
			} elseif ( -1 === $id ) {
				$action  = 'skip';
				$notes[] = 'deleted';
			} elseif ( $id ) {
				$action = 'link';
				$have   = Devenzi_Showroom_Store::get_product( $id );
				$target = $have ? $have['title'] : '';
			} elseif ( '' !== $key && isset( $planned[ $key ] ) && ! self::differs_in_lasso( $it, $planned[ $key ] ) ) {
				$action  = 'link';
				$target  = $planned[ $key ]['title'];
				$notes[] = 'same';
			} else {
				$action = 'new';
				if ( '' !== $key ) {
					$planned += array(
						$key => array(
							'from'  => $it['from'],
							'title' => $p['title'],
							'badge' => $p['badge'],
						),
					);
				}
				if ( '' !== $key && ( isset( $known[1][ strtoupper( $p['asin'] ) ] ) || isset( $planned[ $key ] ) && $planned[ $key ]['from'] !== $it['from'] ) ) {
					$notes[] = 'own';
				}
			}
			if ( '' !== $p['asin'] && '' !== $p['url'] && ! self::home_store( $p['url'] ) ) {
				$notes[] = 'store'; // a link to another Amazon store stays as it is
			}
			if ( 'new' === $action && '' === $p['asin'] && '' === $p['price'] && ! Devenzi_Showroom_Store::is_amazon( $p ) ) {
				$notes[] = 'noprice';
			}
			++$counts[ $action ];
			if ( count( $items ) < $limit ) {
				$items[] = array(
					'action'   => $action,
					'source'   => 0 === strpos( $it['from'], 'aawp:' ) ? 'AAWP' : ( 0 === strpos( $it['from'], 'surl:' ) ? 'Lasso Lite' : 'Lasso' ),
					'title'    => $p['title'],
					'asin'     => $p['asin'],
					'shop'     => Devenzi_Showroom_Store::shop_of( $p ),
					'price'    => $p['price'],
					'currency' => $p['currency'],
					'category' => $p['category'],
					'badge'    => $p['badge'],
					'target'   => $target,
					'notes'    => $notes,
				);
			}
		}
		return array(
			'counts' => $counts,
			'total'  => count( $c['items'] ),
			'items'  => $items,
		);
	}

	/** Two Lasso links of one run with their own name or badge stay two products (see other_lasso_entry()). */
	private static function differs_in_lasso( $item, $first ) {
		$lasso = '/^(lasso|surl):/';
		if ( ! preg_match( $lasso, $item['from'] ) || ! preg_match( $lasso, $first['from'] ) ) {
			return false;
		}
		$p = Devenzi_Showroom_Store::sanitize_product( $item['product'] );
		return $p['title'] !== $first['title'] || $p['badge'] !== $first['badge'];
	}

	/**
	 * Imports the products; existing ones (same origin, ASIN or link) are linked, never overwritten.
	 */
	public static function run( $seconds = 15 ) {
		// One run at a time: a second tab or a double click would create every product twice.
		$lock = 'devenzi_showroom_migrate_lock';
		if ( ! add_option( $lock, time(), '', false ) ) {
			if ( (int) get_option( $lock ) > time() - 2 * MINUTE_IN_SECONDS ) {
				return new WP_Error( 'devenzi_showroom_busy', __( 'The takeover is already running in another window.', 'devenzi-product-boxes' ), array( 'status' => 409 ) );
			}
			update_option( $lock, time(), false );
		}
		// Also freed after a fatal error, so the next try can skip the product that caused it.
		register_shutdown_function( 'delete_option', $lock );
		try {
			return self::run_batch( $seconds );
		} finally {
			delete_option( $lock );
		}
	}

	private static function run_batch( $seconds ) {
		$c     = self::collect();
		$known = self::known();
		$made  = 0;
		$kept  = 0;
		$fail  = 0;
		$start = microtime( true );
		$more  = false;
		$bad   = get_transient( 'devenzi_showroom_migrate_failed' );
		$bad   = is_array( $bad ) ? $bad : array();
		// A product that broke off the last batch (a fatal error in another plugin's save hook) is
		// skipped from now on instead of stopping every further try at the same place.
		$broke = get_option( 'devenzi_showroom_migrate_trying' );
		if ( $broke ) {
			$bad[ $broke ] = true;
			++$fail;
			delete_option( 'devenzi_showroom_migrate_trying' );
		}
		foreach ( $c['items'] as $it ) {
			if ( isset( $bad[ $it['from'] ] ) ) {
				continue; // Failed in an earlier batch.
			}
			$id = self::match( $it, $known );
			if ( -1 === $id ) {
				++$kept; // deleted by the user after an earlier takeover
				continue;
			}
			// Stop at the time limit once a product was handled; the client requests the next batch.
			if ( ! $id && $made + $fail > 0 && microtime( true ) - $start > $seconds ) {
				$more = true;
				break;
			}
			if ( ! $id ) {
				update_option( 'devenzi_showroom_migrate_trying', $it['from'], false );
				$saved = Devenzi_Showroom_Store::save_product( $it['product'] );
				delete_option( 'devenzi_showroom_migrate_trying' );
				if ( is_wp_error( $saved ) || ! $saved ) {
					++$fail;
					$bad[ $it['from'] ] = true;
					continue;
				}
				$id = (int) $saved['id'];
				++$made;
				if ( ! empty( $it['product']['asin'] ) ) {
					$known[1][ $it['product']['asin'] ] = $id;
				}
				if ( ! empty( $it['product']['url'] ) ) {
					$known[2][ untrailingslashit( $it['product']['url'] ) ] = $id;
				}
			} else {
				++$kept;
			}
			if ( ! get_post_meta( $id, self::FROM ) || ! in_array( $it['from'], get_post_meta( $id, self::FROM ), true ) ) {
				add_post_meta( $id, self::FROM, $it['from'] );
			}
			if ( ! empty( $it['ref'] ) ) {
				// Several Lasso links may map to one product; keep every slug findable.
				$k   = '_devenzi_showroom_from_ref_' . strtok( $it['from'], ':' );
				$ref = sanitize_title( $it['ref'] );
				if ( ! in_array( $ref, get_post_meta( $id, $k ), true ) ) {
					add_post_meta( $id, $k, $ref );
				}
			}
			$known[0][ $it['from'] ] = $id;
		}
		if ( $more ) {
			set_transient( 'devenzi_showroom_migrate_failed', $bad, HOUR_IN_SECONDS );
		} else {
			delete_transient( 'devenzi_showroom_migrate_failed' );
			update_option( 'devenzi_showroom_migrated', time(), false );
			// With the API set up, AAWP bestseller and new-release lists become live lists.
			if ( Devenzi_Showroom_Sync::ready() && Devenzi_Showroom_Settings::get( 'compatShortcodes' ) ) {
				self::register_lists();
			}
		}
		return array(
			'made' => $made,
			'kept' => $kept,
			'fail' => $fail,
			'more' => $more,
		);
	}

	/* Old shortcodes */

	/** The library product an old shortcode means, or null. */
	private static function product_for( $key, $value ) {
		global $wpdb;
		$value = trim( (string) $value );
		if ( '' === $value ) {
			return null;
		}
		$id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT m.post_id FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE m.meta_key = %s AND m.meta_value = %s AND p.post_type = %s AND p.post_status = 'publish' ORDER BY m.post_id DESC LIMIT 1", self::FROM, $key . ':' . ( 'aawp' === $key ? strtoupper( $value ) : $value ), Devenzi_Showroom_Store::PRODUCT ) );
		if ( ! $id && 'aawp' === $key ) {
			foreach ( self::library() as $p ) {
				if ( strtoupper( $p['asin'] ) === strtoupper( $value ) ) {
					return $p;
				}
			}
		}
		return $id ? Devenzi_Showroom_Store::get_product( $id ) : null;
	}

	/** The library once per page view, not once per old shortcode. */
	private static function library() {
		if ( null === self::$library ) {
			self::$library = Devenzi_Showroom_Store::get_products();
		}
		return self::$library;
	}

	private static function lasso_product( $atts ) {
		global $wpdb;
		$id = isset( $atts['id'] ) ? (int) $atts['id'] : 0;
		foreach ( array( 'lasso', 'surl' ) as $key ) {
			if ( $id && ( $p = self::product_for( $key, $id ) ) ) { // phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition
				return $p;
			}
		}
		if ( ! empty( $atts['ref'] ) ) {
			$ref = sanitize_title( $atts['ref'] );
			$pid = (int) $wpdb->get_var( $wpdb->prepare( "SELECT m.post_id FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE m.meta_key IN ('_devenzi_showroom_from_ref_lasso','_devenzi_showroom_from_ref_surl') AND m.meta_value = %s AND p.post_type = %s AND p.post_status = 'publish' ORDER BY m.post_id DESC LIMIT 1", $ref, Devenzi_Showroom_Store::PRODUCT ) );
			if ( $pid ) {
				return Devenzi_Showroom_Store::get_product( $pid );
			}
		}
		return null;
	}

	/** Lasso category name for a shortcode slug, falling back to the slug. */
	private static function lasso_category( $slug ) {
		global $wpdb;
		$name = $wpdb->get_var( $wpdb->prepare( "SELECT t.name FROM {$wpdb->terms} t JOIN {$wpdb->term_taxonomy} tt ON tt.term_id = t.term_id WHERE tt.taxonomy IN ('lasso-cat','lasso-lite-cat') AND t.slug = %s LIMIT 1", sanitize_title( $slug ) ) );
		return null !== $name ? html_entity_decode( $name, ENT_QUOTES, 'UTF-8' ) : str_replace( '-', ' ', $slug );
	}

	/**
	 * An unsaved comparison for an old shortcode; $over maps product id => per-placement fields.
	 */
	private static function layout_for( $products, $format, $over = array() ) {
		$ids = array_values( array_unique( array_map( 'intval', wp_list_pluck( $products, 'id' ) ) ) );
		if ( 1 === count( $ids ) && in_array( $format, array( 'box', 'row', 'button' ), true ) ) {
			$l = Devenzi_Showroom_Store::single_layout( $ids[0], $format );
		} else {
			$l = Devenzi_Showroom_Store::sanitize_layout(
				array(
					'format'   => $format,
					'products' => $ids,
					'style'    => Devenzi_Showroom_Store::new_style(),
				)
			);
			$l['id'] = 0; // Counted with single products.
		}
		$l['_override'] = $over;
		return $l;
	}

	/**
	 * An unsaved live list for [amazon bestseller=""] and [amazon new=""].
	 * $limit: AAWP's "items" if below the next search count (5, 10, 15, 20).
	 */
	private static function layout_live( $q, $format, $limit = 0 ) {
		$l = Devenzi_Showroom_Store::sanitize_layout(
			array(
				'format'  => $format,
				'style'   => Devenzi_Showroom_Store::new_style(),
				'options' => array(
					'source' => 'amazon',
					'amazon' => $q,
				),
			)
		);
		$l['id'] = 0; // Counted with single products.
		if ( $limit && $limit < $l['options']['amazon']['count'] ) {
			$l['_limit'] = $limit;
		}
		return $l;
	}

	/**
	 * Amazon search for an AAWP list shortcode, as [ query, items ].
	 * Bestsellers sort by "Featured" because the API has no sales rank.
	 */
	private static function aawp_query( $a, $k ) {
		$items = isset( $a['items'] ) ? max( 1, min( 20, (int) $a['items'] ) ) : 10;
		$count = 20;
		foreach ( Devenzi_Showroom_Live::COUNTS as $c ) {
			if ( $items <= $c ) {
				$count = $c;
				break;
			}
		}
		$q = Devenzi_Showroom_Live::query(
			array(
				'keywords' => is_scalar( $a[ $k ] ) ? (string) $a[ $k ] : '',
				'sort'     => 'new' === $k ? 'NewestArrivals' : 'Featured',
				'count'    => $count,
			)
		);
		return array( $q, $items );
	}

	/**
	 * Registers AAWP lists in published content as live lists, so the sync has them before the first visit.
	 */
	private static function register_lists() {
		global $wpdb;
		$tags = (array) apply_filters( 'devenzi_showroom_aawp_shortcode_tags', self::AAWP_TAGS );
		$like = array();
		foreach ( $tags as $t ) {
			$like[] = '%[' . $wpdb->esc_like( $t ) . ' %';
		}
		$where = implode( ' OR ', array_fill( 0, count( $like ), 'post_content LIKE %s' ) );
		if ( ! $like ) {
			return;
		}
		$re   = '/\[(?:' . implode( '|', array_map( 'preg_quote', $tags ) ) . ')\s([^\]]*\b(?:bestseller|new)\s*=[^\]]*)\]/i';
		$last = 0;
		do {
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_content FROM {$wpdb->posts} WHERE ID > %d AND post_status = 'publish' AND post_type NOT IN ('revision','attachment') AND ( $where ) ORDER BY ID LIMIT 100", array_merge( array( $last ), $like ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $where is only placeholders
			foreach ( $rows as $row ) {
				$last = (int) $row->ID;
				if ( ! preg_match_all( $re, $row->post_content, $m ) ) {
					continue;
				}
				foreach ( $m[1] as $attrs ) {
					$a = shortcode_parse_atts( $attrs );
					$a = is_array( $a ) ? array_change_key_case( $a, CASE_LOWER ) : array();
					foreach ( array( 'bestseller', 'new' ) as $k ) {
						if ( isset( $a[ $k ] ) ) {
							list( $q ) = self::aawp_query( $a, $k );
							Devenzi_Showroom_Live::register( $q, 'shortcode', Devenzi_Showroom_Clicks::countable_post( (int) $row->ID ) ? (int) $row->ID : 0 );
							break;
						}
					}
				}
			}
		} while ( 100 === count( $rows ) );
	}

	/** For editors only: why an old shortcode shows nothing. */
	private static function note( $text ) {
		if ( ! current_user_can( 'edit_posts' ) ) {
			return '';
		}
		return '<p class="afs-compat-note" style="font:13px/1.4 sans-serif;padding:8px 12px;border:1px dashed #c3c4c7;color:#50575e">' . esc_html( 'Devenzi Product Boxes: ' . $text ) . '</p>';
	}

	/** Library products in a category; imported AAWP lists became categories. */
	private static function by_category( $name, $limit ) {
		$name = Devenzi_Showroom_Store::fold( (string) $name );
		$out  = array();
		foreach ( self::library() as $p ) {
			if ( '' !== $name && Devenzi_Showroom_Store::fold( $p['category'] ) === $name ) {
				$out[] = $p;
			}
		}
		return $limit ? array_slice( $out, 0, $limit ) : $out;
	}

	/**
	 * [amazon box="ASIN,ASIN"], [amazon link="ASIN"]text[/amazon],
	 * [amazon fields="ASIN" value="price|button|title|link|url|thumb|image"],
	 * [amazon bestseller="keywords" items="5"], [amazon new="…"]. Tables (table="ID") are not taken over.
	 */
	public static function aawp( $atts, $content = '', $tag = '' ) {
		$a    = is_array( $atts ) ? array_change_key_case( $atts, CASE_LOWER ) : array();
		$tpl  = isset( $a['template'] ) ? strtolower( (string) $a['template'] ) : '';
		$plug = Devenzi_Showroom_Plugin::instance();

		if ( isset( $a['link'] ) ) {
			$p = self::product_for( 'aawp', $a['link'] );
			if ( ! $p ) {
				return '' !== trim( (string) $content ) ? wp_kses_post( $content ) : '';
			}
			return $plug->link_output( $p, $content, false );
		}
		if ( isset( $a['fields'] ) ) {
			$p = self::product_for( 'aawp', $a['fields'] );
			if ( ! $p ) {
				return '';
			}
			$v = isset( $a['value'] ) ? strtolower( (string) $a['value'] ) : 'title';
			switch ( $v ) {
				case 'title':
					return esc_html( $p['title'] );
				case 'url':
					return esc_url( Devenzi_Showroom_Settings::product_url( $p ) );
				case 'link':
					return $plug->link_output( $p, $content, false );
				case 'button':
				case 'button_detail':
				case 'price':
					return $plug->layout_output( self::layout_for( array( $p ), 'button' ) );
				case 'thumb':
				case 'image':
					return $plug->layout_output( self::layout_for( array( $p ), 'box' ) );
				default:
					return ''; // Amazon figures (stars, reviews, savings) only render in the box.
			}
		}
		if ( isset( $a['box'] ) ) {
			$products = array();
			$missing  = array();
			foreach ( preg_split( '/[\s,]+/', (string) $a['box'] ) as $asin ) {
				if ( '' === $asin ) {
					continue;
				}
				$p = self::product_for( 'aawp', $asin );
				if ( $p ) {
					$products[] = $p;
				} else {
					$missing[] = strtoupper( $asin );
				}
			}
			if ( ! $products ) {
				/* translators: %s: ASINs */
				return self::note( sprintf( __( 'Products %s are not in the library yet – take them over under Settings → Moving from another plugin.', 'devenzi-product-boxes' ), implode( ', ', $missing ) ) );
			}
			$format = 'table' === $tpl ? 'table' : ( in_array( $tpl, array( 'list', 'widget-small' ), true ) ? 'row' : ( count( $products ) > 1 ? 'cards' : 'box' ) );
			if ( 'row' === $format && count( $products ) > 1 ) {
				$format = 'table';
			}
			return $plug->layout_output( self::layout_for( $products, $format ) );
		}
		foreach ( array( 'bestseller', 'new' ) as $k ) {
			if ( isset( $a[ $k ] ) ) {
				$format = 'table' === $tpl ? 'table' : 'cards';
				// With the API, a live list as in AAWP; until the sync fills it, the imported list.
				$live = null;
				if ( Devenzi_Showroom_Sync::ready() ) {
					list( $q, $limit ) = self::aawp_query( $a, $k );
					if ( Devenzi_Showroom_Live::register( $q, 'shortcode', Devenzi_Showroom_Clicks::post_id() ) ) {
						$live = self::layout_live( $q, $format, $limit );
						if ( Devenzi_Showroom_Live::products( $live ) ) {
							return $plug->layout_output( $live );
						}
					}
				}
				$products = self::by_category( $a[ $k ], isset( $a['items'] ) ? max( 1, min( 25, (int) $a['items'] ) ) : 10 );
				if ( ! $products && $live ) {
					// No fallback: the empty live list shows editors a note.
					return $plug->layout_output( $live );
				}
				if ( ! $products ) {
					/* translators: %s: list keywords */
					return self::note( sprintf( __( 'The AAWP list “%s” has no products in the library – take them over under Settings → Moving from another plugin.', 'devenzi-product-boxes' ), $a[ $k ] ) );
				}
				return $plug->layout_output( self::layout_for( $products, $format ) );
			}
		}
		if ( isset( $a['table'] ) ) {
			return self::note( __( 'AAWP comparison tables are not taken over – build the table again in the studio and replace this shortcode.', 'devenzi-product-boxes' ) );
		}
		return '';
	}

	/**
	 * [lasso id="12" ref="slug"] and its types: button, image, grid/list/gallery (category=…), table.
	 */
	public static function lasso( $atts ) {
		$a    = is_array( $atts ) ? array_change_key_case( $atts, CASE_LOWER ) : array();
		$type = isset( $a['type'] ) ? strtolower( (string) $a['type'] ) : 'single';
		$plug = Devenzi_Showroom_Plugin::instance();
		if ( in_array( $type, array( 'grid', 'list', 'gallery' ), true ) ) {
			$limit    = isset( $a['limit'] ) ? max( 1, (int) $a['limit'] ) : 0;
			$cat      = isset( $a['category'] ) ? (string) $a['category'] : '';
			$products = '' !== $cat ? self::by_category( self::lasso_category( $cat ), $limit ) : array();
			if ( ! $products && '' !== $cat ) {
				$products = self::by_category( $cat, $limit );
			}
			if ( ! $products ) {
				return self::note( __( 'This Lasso list has no products in the library yet.', 'devenzi-product-boxes' ) );
			}
			return $plug->layout_output( self::layout_for( $products, 'list' === $type ? 'table' : 'cards' ) );
		}
		if ( 'table' === $type ) {
			return self::note( __( 'Lasso comparison tables are not taken over – build the table again in the studio and replace this shortcode.', 'devenzi-product-boxes' ) );
		}
		$p = self::lasso_product( $a );
		if ( ! $p ) {
			return self::note( __( 'This Lasso link is not in the library yet – take it over under Settings → Moving from another plugin.', 'devenzi-product-boxes' ) );
		}
		// Shortcode overrides apply to this placement only.
		$over = array();
		if ( ! empty( $a['title'] ) && 'hide' !== $a['title'] ) {
			$over['title'] = sanitize_text_field( $a['title'] );
		}
		if ( ! empty( $a['description'] ) ) {
			$over['subtitle'] = sanitize_text_field( $a['description'] );
		}
		if ( ! empty( $a['badge'] ) ) {
			$over['badge'] = sanitize_text_field( $a['badge'] );
		}
		return $plug->layout_output( self::layout_for( array( $p ), 'button' === $type ? 'button' : 'box', $over ? array( (int) $p['id'] => $over ) : array() ) );
	}

	/* REST */

	public static function register_rest() {
		register_rest_route(
			Devenzi_Showroom_Rest::NS,
			'/migrate/preview',
			array(
				'methods'             => 'GET',
				'callback'            => static function () {
					return rest_ensure_response( self::preview() );
				},
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
			)
		);
		register_rest_route(
			Devenzi_Showroom_Rest::NS,
			'/migrate',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => static function ( $req ) {
						return rest_ensure_response( self::status( (bool) $req->get_param( 'fresh' ) ) );
					},
					'permission_callback' => static function () {
						return current_user_can( 'manage_options' );
					},
				),
				array(
					'methods'             => 'POST',
					'callback'            => static function () {
						$r = self::run();
						if ( is_wp_error( $r ) ) {
							return $r;
						}
						if ( ! $r['more'] ) {
							delete_transient( self::SCAN );
						}
						return rest_ensure_response( $r + array( 'status' => self::status() ) );
					},
					'permission_callback' => static function () {
						return current_user_can( 'manage_options' );
					},
				),
			)
		);
	}
}
// phpcs:enable WordPress.DB.DirectDatabaseQuery

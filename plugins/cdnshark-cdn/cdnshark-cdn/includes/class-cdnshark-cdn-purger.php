<?php
/**
 * Decides what to purge when content changes, and sends it once per request.
 *
 * @package CDNShark_CDN
 */

defined( 'ABSPATH' ) || exit;

/**
 * Collects URLs during the request and purges them at shutdown.
 */
class CDNShark_CDN_Purger {

	/**
	 * More URLs than this in one request (a bulk edit, an import): purge
	 * everything instead of sending several batches.
	 */
	const EVERYTHING_ABOVE = 300;

	/**
	 * URLs to purge, as keys (de-duplicated).
	 *
	 * @var array<string, true>
	 */
	private static $urls = array();

	/**
	 * Why "purge everything" was asked for, or '' for none.
	 *
	 * @var string
	 */
	private static $everything = '';

	/**
	 * Whether the shutdown flush is registered.
	 *
	 * @var bool
	 */
	private static $registered = false;

	/** Register the hooks the settings ask for. */
	public static function init() {
		if ( CDNShark_CDN_Settings::get( 'purge_content' ) ) {
			add_action( 'transition_post_status', array( __CLASS__, 'post_status_changed' ), 10, 3 );
			add_action( 'post_updated', array( __CLASS__, 'post_updated' ), 10, 3 );
			add_action( 'comment_post', array( __CLASS__, 'comment_posted' ), 10, 2 );
			add_action( 'transition_comment_status', array( __CLASS__, 'comment_status_changed' ), 10, 3 );
			add_action( 'edit_comment', array( __CLASS__, 'comment_changed' ) );
			add_action( 'deleted_comment', array( __CLASS__, 'comment_changed' ) );
			// WooCommerce: stock changes after an order never touch the post.
			add_action( 'woocommerce_product_set_stock', array( __CLASS__, 'product_stock_changed' ) );
			add_action( 'woocommerce_variation_set_stock', array( __CLASS__, 'product_stock_changed' ) );
		}

		if ( CDNShark_CDN_Settings::get( 'purge_site' ) ) {
			add_action( 'switch_theme', array( __CLASS__, 'site_changed' ) );
			add_action( 'customize_save_after', array( __CLASS__, 'site_changed' ) );
			add_action( 'wp_update_nav_menu', array( __CLASS__, 'site_changed' ) );
			add_action( 'update_option_sidebars_widgets', array( __CLASS__, 'site_changed' ) );
			add_action( 'permalink_structure_changed', array( __CLASS__, 'site_changed' ) );
		}

		if ( CDNShark_CDN_Settings::get( 'purge_updates' ) ) {
			add_action( 'upgrader_process_complete', array( __CLASS__, 'updated' ) );
		}
	}

	// ── Hooks ────────────────────────────────────────────────────────────────

	/**
	 * A post went live, changed while live, or left (unpublished, trashed).
	 *
	 * @param string  $new_status New status.
	 * @param string  $old_status Old status.
	 * @param WP_Post $post       The post.
	 */
	public static function post_status_changed( $new_status, $old_status, $post ) {
		if ( 'publish' !== $new_status && 'publish' !== $old_status ) {
			return; // Drafts and private posts were never cached.
		}
		self::add_post( $post );
	}

	/**
	 * A live post's slug changed: its old address is cached too.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $after   Post after the update.
	 * @param WP_Post $before  Post before the update.
	 */
	public static function post_updated( $post_id, $after, $before ) {
		if ( 'publish' === $before->post_status && $before->post_name !== $after->post_name && self::is_public( $before ) ) {
			self::add_url( get_permalink( $before ) );
		}
	}

	/**
	 * A new comment, if it is shown straight away.
	 *
	 * @param int        $comment_id Comment ID.
	 * @param int|string $approved   1 when approved.
	 */
	public static function comment_posted( $comment_id, $approved ) {
		if ( 1 === (int) $approved ) {
			self::comment_changed( $comment_id );
		}
	}

	/**
	 * A comment was approved, unapproved, spammed or trashed.
	 *
	 * @param string     $new_status New status.
	 * @param string     $old_status Old status.
	 * @param WP_Comment $comment    The comment.
	 */
	public static function comment_status_changed( $new_status, $old_status, $comment ) {
		if ( 'approved' === $new_status || 'approved' === $old_status ) {
			self::comment_changed( $comment->comment_ID );
		}
	}

	/**
	 * A comment's post page and its comments feed.
	 *
	 * @param int $comment_id Comment ID.
	 */
	public static function comment_changed( $comment_id ) {
		$comment = get_comment( $comment_id );
		$post    = $comment ? get_post( $comment->comment_post_ID ) : null;
		if ( $post && 'publish' === $post->post_status && self::is_public( $post ) ) {
			self::add_url( get_permalink( $post ) );
			self::add_url( get_post_comments_feed_link( $post->ID ) );
		}
	}

	/**
	 * A WooCommerce product's stock changed (an order, a refund, an import).
	 *
	 * @param WC_Product $product The product or variation.
	 */
	public static function product_stock_changed( $product ) {
		if ( ! is_object( $product ) || ! method_exists( $product, 'get_id' ) ) {
			return;
		}
		$id   = method_exists( $product, 'get_parent_id' ) && $product->get_parent_id() ? $product->get_parent_id() : $product->get_id();
		$post = get_post( $id );
		if ( $post && 'publish' === $post->post_status ) {
			self::add_post( $post );
		}
	}

	/** Theme, menus, widgets, Customizer or permalinks: shown on every page. */
	public static function site_changed() {
		self::everything( __( 'Site design or settings changed', 'cdnshark-cdn' ) );
	}

	/** Plugins, themes or WordPress were updated. */
	public static function updated() {
		self::everything( __( 'Plugins, themes or WordPress updated', 'cdnshark-cdn' ) );
	}

	// ── What a post touches ─────────────────────────────────────────────────

	/**
	 * Every page a post shows up on (page 1 of each listing).
	 *
	 * @param WP_Post $post The post.
	 */
	public static function add_post( $post ) {
		if ( ! $post instanceof WP_Post || ! self::is_public( $post ) || wp_is_post_revision( $post ) || wp_is_post_autosave( $post ) ) {
			return;
		}

		self::add_url( get_permalink( $post ) );
		self::add_url( home_url( '/' ) );
		self::add_url( get_feed_link() );
		self::add_url( get_post_comments_feed_link( $post->ID ) );

		$posts_page = (int) get_option( 'page_for_posts' );
		if ( $posts_page && 'post' === $post->post_type ) {
			self::add_url( get_permalink( $posts_page ) );
		}

		self::add_url( get_post_type_archive_link( $post->post_type ) );
		self::add_url( get_author_posts_url( (int) $post->post_author ) );

		foreach ( get_object_taxonomies( $post->post_type, 'objects' ) as $taxonomy ) {
			if ( empty( $taxonomy->public ) ) {
				continue;
			}
			$terms = get_the_terms( $post, $taxonomy->name );
			if ( ! is_array( $terms ) ) {
				continue;
			}
			foreach ( $terms as $term ) {
				$link = get_term_link( $term );
				if ( ! is_wp_error( $link ) ) {
					self::add_url( $link );
				}
				self::add_url( get_term_feed_link( $term->term_id, $taxonomy->name ) );
			}
		}

		/**
		 * Filters nothing; lets other code add URLs for a post (for example a
		 * page builder's landing page that lists it).
		 *
		 * @param WP_Post $post The post being purged.
		 */
		do_action( 'cdnshark_cdn_purge_post', $post );
	}

	/**
	 * Queue one URL (ignored when empty or not on this site's CDNShark domain).
	 *
	 * @param string|false $url Absolute URL.
	 */
	public static function add_url( $url ) {
		if ( ! is_string( $url ) || '' === $url ) {
			return;
		}
		$host   = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		$domain = CDNShark_CDN_Settings::domain();
		if ( '' === $domain || ( $host !== $domain && substr( $host, -strlen( '.' . $domain ) ) !== '.' . $domain ) ) {
			return;
		}
		self::$urls[ strtok( $url, '#' ) ] = true;
		self::schedule();
	}

	/**
	 * Purge everything under the domain at the end of this request.
	 *
	 * @param string $why For the log.
	 */
	public static function everything( $why ) {
		self::$everything = (string) $why;
		self::schedule();
	}

	/**
	 * Whether a post is of a type visitors can see.
	 *
	 * @param WP_Post $post The post.
	 * @return bool
	 */
	private static function is_public( $post ) {
		$type = get_post_type_object( $post->post_type );

		return $type && ! empty( $type->public );
	}

	// ── Sending ─────────────────────────────────────────────────────────────

	/** Flush once, at the very end of the request. */
	private static function schedule() {
		if ( ! self::$registered ) {
			self::$registered = true;
			add_action( 'shutdown', array( __CLASS__, 'flush' ), PHP_INT_MAX );
		}
	}

	/**
	 * Send what was collected. The response has already gone to the browser
	 * where the server allows it, so saving a post never waits on CDNShark.
	 */
	public static function flush() {
		$urls             = array_keys( self::$urls );
		$everything       = self::$everything;
		self::$urls       = array();
		self::$everything = '';

		if ( array() === $urls && '' === $everything ) {
			return;
		}
		if ( function_exists( 'fastcgi_finish_request' ) ) {
			fastcgi_finish_request();
		}

		if ( '' === $everything && count( $urls ) > self::EVERYTHING_ABOVE ) {
			/* translators: %d: number of URLs */
			$everything = sprintf( __( '%d pages changed at once', 'cdnshark-cdn' ), count( $urls ) );
		}

		if ( '' !== $everything ) {
			self::send_everything( $everything );
			return;
		}

		foreach ( array_chunk( $urls, CDNShark_CDN_API::MAX_URLS ) as $chunk ) {
			$res = CDNShark_CDN_API::purge( CDNShark_CDN_Settings::token(), CDNShark_CDN_Settings::domain(), array( 'urls' => $chunk ) );
			CDNShark_CDN_Log::add(
				1 === count( $chunk )
					/* translators: %s: URL */
					? sprintf( __( 'Page: %s', 'cdnshark-cdn' ), $chunk[0] )
					/* translators: 1: number of pages, 2: first URL */
					: sprintf( __( '%1$d pages, from %2$s', 'cdnshark-cdn' ), count( $chunk ), $chunk[0] ),
				$res['ok'],
				$res['message'],
				$res['status']
			);
			if ( ! $res['ok'] ) {
				break; // The rest would fail the same way.
			}
		}
	}

	/**
	 * Purge everything under the domain now.
	 *
	 * @param string $why For the log.
	 * @return array{ok: bool, status: int, message: string}
	 */
	public static function send_everything( $why ) {
		$res = CDNShark_CDN_API::purge( CDNShark_CDN_Settings::token(), CDNShark_CDN_Settings::domain(), array() );
		/* translators: %s: reason, e.g. "Plugins updated" */
		CDNShark_CDN_Log::add( sprintf( __( 'Everything (%s)', 'cdnshark-cdn' ), $why ), $res['ok'], $res['message'], $res['status'] );

		return $res;
	}

	/**
	 * Purge some URLs now (the "purge this page" button).
	 *
	 * @param string[] $urls Absolute URLs.
	 * @return array{ok: bool, status: int, message: string}
	 */
	public static function send_urls( array $urls ) {
		$res = CDNShark_CDN_API::purge( CDNShark_CDN_Settings::token(), CDNShark_CDN_Settings::domain(), array( 'urls' => array_values( $urls ) ) );
		/* translators: %s: URL */
		CDNShark_CDN_Log::add( sprintf( __( 'Page: %s', 'cdnshark-cdn' ), implode( ', ', $urls ) ), $res['ok'], $res['message'], $res['status'] );

		return $res;
	}
}

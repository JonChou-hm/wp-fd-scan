<?php
/**
 * Frontend product display and bidding logic.
 *
 * @package    AuctionVibe
 * @subpackage AuctionVibe/public
 */

namespace Auctvibe\Public_Area;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AUCTVIBE_Public_Product {


	/**
	 * Register shop loop filters.
	 * Called via the Loader for consistent hook management.
	 */
	public function register_shop_loop_filters() {
		add_filter( 'woocommerce_loop_add_to_cart_link', array( $this, 'loop_add_to_cart_link' ), 10, 3 );
		add_filter( 'woocommerce_get_price_html', array( $this, 'loop_price_html' ), 100, 2 );
		add_action( 'woocommerce_before_shop_loop_item_title', array( $this, 'render_auctvibe_auction_badge' ), 10 );
		add_action( 'woocommerce_before_single_product_summary', array( $this, 'render_auctvibe_auction_badge' ), 10 );

		// Price overrides for winners
		add_filter( 'woocommerce_product_get_price', array( $this, 'filter_winner_price' ), 10, 2 );
		add_filter( 'woocommerce_product_get_regular_price', array( $this, 'filter_winner_price' ), 10, 2 );
	}

	/**
	 * Keep live auction pages out of full-page caches.
	 *
	 * On a single, still-running auction the bid box, countdown, and — most
	 * importantly — the security nonce must be served fresh. A cached page can
	 * serve an expired nonce, which makes bids fail with a security error. We
	 * signal every major caching plugin to skip only live auction detail pages;
	 * ended auctions and all other pages (shop, archive, posts) remain cacheable.
	 *
	 * Compatible with WP Rocket, W3 Total Cache, WP Super Cache, WP Fastest
	 * Cache, LiteSpeed Cache, and any plugin honoring the DONOTCACHEPAGE constant.
	 */
	public function prevent_live_auction_page_cache() {
		if ( is_admin() || ! function_exists( 'is_product' ) || ! is_product() ) {
			return;
		}

		$product = wc_get_product( get_queried_object_id() );
		if ( ! $product || 'auction' !== $product->get_type() ) {
			return;
		}

		// Only bypass caching while the auction is live; ended auctions are static.
		$is_closed     = 'yes' === $product->get_meta( '_auctvibe_auction_closed' );
		$end_timestamp = (int) $product->get_meta( '_auctvibe_auction_end_timestamp' );
		if ( $is_closed || $end_timestamp <= 0 || $end_timestamp <= time() ) {
			return;
		}

		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Standard cross-plugin cache-bypass constant, not ours to prefix.
		}

		// LiteSpeed Cache: explicit no-cache signal for this dynamic request.
		do_action( 'litespeed_control_set_nocache', 'AuctionVibe live auction page' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Third-party (LiteSpeed) hook we intentionally fire.

		nocache_headers();
	}

	/**
	 * Force the product price to the highest bid for the winner.
	 */
	public function filter_winner_price( $price, $product ) {
		if ( 'auction' !== $product->get_type() ) {
			return $price;
		}

		$is_closed  = $product->get_meta( '_auctvibe_auction_closed' );
		$winner_id  = (int) $product->get_meta( '_auctvibe_auction_winner_user_id' );
		$current_id = (int) get_current_user_id();

		if ( 'yes' === $is_closed && $winner_id > 0 && $winner_id === $current_id ) {
			global $wpdb;
			$product_id  = $product->get_id();
			$cache_key   = 'auctvibe_winner_price_' . $product_id;
			$highest_bid = wp_cache_get( $cache_key );

			if ( false === $highest_bid ) {
				$highest_bid = $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
					$wpdb->prepare(
						"SELECT MAX(bid_amount) FROM {$wpdb->prefix}auctvibe_bids WHERE product_id = %d",
						$product_id
					)
				);
				wp_cache_set( $cache_key, $highest_bid, '', 60 );
			}

			if ( $highest_bid ) {
				return $highest_bid;
			}
		}

		return $price;
	}

	/**
	 * Whether the "Auction" badge should be displayed (store setting, default on).
	 *
	 * @return bool
	 */
	public static function badges_enabled() {
		return 'yes' === get_option( 'auctvibe_show_badges', 'yes' );
	}

	/**
	 * Render the auction badge on classic WooCommerce shop loops and single product pages.
	 * For block themes, the block filter handles dedup so this firing twice is safe.
	 */
	public function render_auctvibe_auction_badge() {
		global $product;
		if ( ! $product || 'auction' !== $product->get_type() || ! self::badges_enabled() ) {
			return;
		}

		echo '<span class="auctvibe-product-badge auctvibe-product-badge--auction">' . esc_html__( 'Auction', 'auctionvibe-for-woocommerce' ) . '</span>';
	}

	/**
	 * Inject the auction badge into block-theme product collection items.
	 * Hooks into `render_block_woocommerce/product-template` so the badge
	 * is rendered inside each product card with proper positioning context.
	 *
	 * Uses DOMDocument for robust HTML parsing instead of regex, so the
	 * injection survives edge cases like nested blocks, escaped attributes,
	 * and theme/builder-altered markup. Skips any <li> already containing
	 * the badge (idempotent across nested filter passes and the legacy
	 * shop-loop action).
	 *
	 * @param  string $block_content The rendered block HTML.
	 * @param  array  $block         Parsed block data.
	 * @return string
	 */
	// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- PHP DOM API uses camelCase properties (firstChild, childNodes).
	public function inject_block_auction_badge( $block_content, $block ) {  // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- Signature fixed by the render_block filter.
		if ( '' === $block_content || false === strpos( $block_content, 'product-type-auction' ) || ! self::badges_enabled() ) {
			return $block_content;
		}

		// Bail out gracefully if libxml is not available (rare on minimal hosts).
		if ( ! class_exists( '\DOMDocument' ) ) {
			return $block_content;
		}

		$badge_html = '<span class="auctvibe-product-badge auctvibe-product-badge--auction">' . esc_html__( 'Auction', 'auctionvibe-for-woocommerce' ) . '</span>';

		// Wrap content in a marker root so the parser keeps fragment structure intact.
		// Force UTF-8 to prevent libxml from mangling multi-byte characters.
		$wrapper = '<?xml version="1.0" encoding="UTF-8"?><div id="auctvibe-fragment-root">' . $block_content . '</div>';

		$dom            = new \DOMDocument();
		$previous_state = libxml_use_internal_errors( true );

		// LIBXML_HTML_NOIMPLIED + LIBXML_HTML_NODEFDTD prevent DOMDocument from
		// adding <html><body> wrapper around the fragment.
		$loaded = $dom->loadHTML( $wrapper, LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NONET );

		libxml_clear_errors();
		libxml_use_internal_errors( $previous_state );

		if ( ! $loaded ) {
			return $block_content;
		}

		$xpath = new \DOMXPath( $dom );
		// Find <li> elements whose class attribute contains the product-type-auction token.
		$nodes = $xpath->query( '//li[contains(concat(" ", normalize-space(@class), " "), " product-type-auction ")]' );

		if ( ! $nodes || 0 === $nodes->length ) {
			return $block_content;
		}

		$injected_any = false;

		foreach ( $nodes as $li ) {
			// Skip if already badged by an earlier pass or the classic action hook.
			if ( $li->hasAttribute( 'data-auctvibe-badge' ) ) {
				continue;
			}
			$existing_badges = $xpath->query( './/*[contains(concat(" ", normalize-space(@class), " "), " auctvibe-product-badge ")]', $li );
			if ( $existing_badges && $existing_badges->length > 0 ) {
				$li->setAttribute( 'data-auctvibe-badge', '1' );
				continue;
			}

			$badge_fragment = $dom->createDocumentFragment();
			$badge_fragment->appendXML( $badge_html );

			if ( $li->firstChild ) {
				$li->insertBefore( $badge_fragment, $li->firstChild );
			} else {
				$li->appendChild( $badge_fragment );
			}
			$li->setAttribute( 'data-auctvibe-badge', '1' );
			$injected_any = true;
		}

		if ( ! $injected_any ) {
			return $block_content;
		}

		// Extract the modified inner HTML of our wrapper.
		$root = $dom->getElementById( 'auctvibe-fragment-root' );
		if ( ! $root ) {
			return $block_content;
		}

		$result = '';
		foreach ( $root->childNodes as $child ) {
			$result .= $dom->saveHTML( $child );
		}

		return $result;
	}
	// phpcs:enable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase

	public function handle_non_ajax_bid() {
		// Only act on POST submissions for our specific action; nonce is verified below.
		if ( empty( $_POST['auctvibe_action'] ) || 'place_bid' !== sanitize_text_field( wp_unslash( $_POST['auctvibe_action'] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			return;
		}

		if ( ! isset( $_POST['security'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['security'] ) ), 'auctvibe_live_bid_nonce' ) ) {
			wc_add_notice( __( 'Security check failed. Please refresh the page and try again.', 'auctionvibe-for-woocommerce' ), 'error' );
			return;
		}

		if ( ! is_user_logged_in() ) {
			wc_add_notice( __( 'You must be logged in to place a bid.', 'auctionvibe-for-woocommerce' ), 'error' );
			return;
		}

		$product_id = isset( $_POST['product_id'] ) ? absint( wp_unslash( $_POST['product_id'] ) ) : 0;
		$bid_amount = isset( $_POST['bid_amount'] ) ? (float) sanitize_text_field( wp_unslash( $_POST['bid_amount'] ) ) : 0;

		if ( ! $product_id || $bid_amount <= 0 ) {
			wc_add_notice( __( 'Invalid bid amount or product.', 'auctionvibe-for-woocommerce' ), 'error' );
			return;
		}

		$product = wc_get_product( $product_id );
		if ( ! $product || 'auction' !== $product->get_type() ) {
			wc_add_notice( __( 'Invalid auction product.', 'auctionvibe-for-woocommerce' ), 'error' );
			wp_safe_redirect( get_permalink( $product_id ) );
			exit;
		}

		// Restriction: Admin Bidding.
		$allow_admin = get_option( 'auctvibe_allow_admin_bidding', 'yes' );
		$is_admin    = current_user_can( 'manage_options' );
		if ( 'yes' !== $allow_admin && $is_admin ) {
			wc_add_notice( __( 'Administrators are not allowed to place bids on this site.', 'auctionvibe-for-woocommerce' ), 'error' );
			wp_safe_redirect( get_permalink( $product_id ) );
			exit;
		}

		// Restriction: Self Bidding
		if ( ! ( $is_admin && 'yes' === $allow_admin ) ) {
			$product_post = get_post( $product_id );
			if ( $product_post && get_current_user_id() === (int) $product_post->post_author ) {
				wc_add_notice( __( 'You cannot bid on your own auction.', 'auctionvibe-for-woocommerce' ), 'error' );
				wp_safe_redirect( get_permalink( $product_id ) );
				exit;
			}
		}

		if ( 'yes' === $product->get_meta( '_auctvibe_auction_closed' ) ) {
			wc_add_notice( __( 'This auction has already closed.', 'auctionvibe-for-woocommerce' ), 'error' );
			wp_safe_redirect( get_permalink( $product_id ) );
			exit;
		}

		$end_timestamp = (int) $product->get_meta( '_auctvibe_auction_end_timestamp' );
		if ( $end_timestamp > 0 && (int) time() >= $end_timestamp ) {
			wc_add_notice( __( 'This auction has ended.', 'auctionvibe-for-woocommerce' ), 'error' );
			wp_safe_redirect( get_permalink( $product_id ) );
			exit;
		}

		$result = $this->insert_bid_atomic( $product, get_current_user_id(), $bid_amount );

		if ( 'ok' === $result['code'] ) {
			if ( $result['previous_user_id'] ) {
				WC()->mailer()->get_emails();
				do_action( 'auctvibe_user_outbid_notification', $result['previous_user_id'], $product_id, $bid_amount );
			}
			wc_add_notice( __( 'Bid placed successfully!', 'auctionvibe-for-woocommerce' ), 'success' );
		} elseif ( 'too_low' === $result['code'] ) {
			/* translators: %s: formatted minimum bid amount */
			wc_add_notice( sprintf( __( 'Your bid must be at least %s.', 'auctionvibe-for-woocommerce' ), wp_kses_post( wc_price( $result['min_bid'] ) ) ), 'error' );
		} else {
			wc_add_notice( __( 'A database error occurred. Please try again.', 'auctionvibe-for-woocommerce' ), 'error' );
		}

		wp_safe_redirect( get_permalink( $product_id ) );
		exit;
	}

	/**
	 * Insert a bid atomically.
	 *
	 * Uses a MySQL named lock scoped to the auction so two simultaneous bids
	 * cannot both validate against the same stale highest bid (which would
	 * corrupt the winner). The highest bid is re-read from the database inside
	 * the lock, the minimum-bid rule is enforced, the row is inserted, and the
	 * related caches are purged.
	 *
	 * @param  \WC_Product $product    The auction product.
	 * @param  int         $user_id    Bidding user ID.
	 * @param  float       $bid_amount The bid amount.
	 * @return array{code:string,min_bid:float,previous_user_id:int} code is 'ok', 'too_low', or 'db_error'.
	 */
	private function insert_bid_atomic( $product, $user_id, $bid_amount ) {
		global $wpdb;

		$product_id = $product->get_id();
		$lock_name  = substr( 'auctvibe_bid_' . $wpdb->prefix . $product_id, 0, 64 );

		// Acquire a short-lived advisory lock scoped to this auction.
		$got_lock = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, %d)', $lock_name, 5 ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- MySQL advisory lock; no caching applicable.

		try {
			// Re-read the current highest bid directly from the DB (no cache) inside the lock.
			$highest_bid_row = $wpdb->get_row( $wpdb->prepare( "SELECT bid_amount, user_id FROM {$wpdb->prefix}auctvibe_bids WHERE product_id = %d ORDER BY bid_amount DESC LIMIT 1", $product_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Fresh read required inside bid lock.

			$current_high_bid = $highest_bid_row ? (float) $highest_bid_row->bid_amount : null;
			$start_price      = (float) $product->get_meta( '_auctvibe_auction_start_price' );
			$bid_increment    = (float) $product->get_meta( '_auctvibe_auction_bid_increment' );
			$min_bid          = ( null === $current_high_bid ) ? $start_price : $current_high_bid + $bid_increment;

			if ( $bid_amount < $min_bid ) {
				return array(
					'code'             => 'too_low',
					'min_bid'          => $min_bid,
					'previous_user_id' => 0,
				);
			}

			$inserted = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
				"{$wpdb->prefix}auctvibe_bids",
				array(
					'product_id' => $product_id,
					'user_id'    => $user_id,
					'bid_amount' => $bid_amount,
					'date'       => gmdate( 'Y-m-d H:i:s' ),
				),
				array( '%d', '%d', '%f', '%s' )
			);

			if ( ! $inserted ) {
					return array(
						'code'             => 'db_error',
						'min_bid'          => $min_bid,
						'previous_user_id' => 0,
					);
			}

			// Purge bid-related caches now that the highest bid has changed.
			wp_cache_delete( 'auctvibe_highest_bid_' . $product_id );
			wp_cache_delete( 'auctvibe_max_bid_' . $product_id );
			wp_cache_delete( 'auctvibe_user_bid_' . $product_id . '_' . $user_id );
			wp_cache_delete( 'auctvibe_bid_history_' . $product_id );

			$previous_user_id = ( $highest_bid_row && (int) $highest_bid_row->user_id !== (int) $user_id ) ? (int) $highest_bid_row->user_id : 0;

			return array(
				'code'             => 'ok',
				'min_bid'          => $min_bid,
				'previous_user_id' => $previous_user_id,
			);
		} finally {
			if ( $got_lock ) {
				$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock_name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Releasing MySQL advisory lock.
			}
		}
	}

	public function ajax_place_bid_nopriv() {
		wp_send_json_error( array( 'message' => __( 'You must be logged in to place a bid.', 'auctionvibe-for-woocommerce' ) ), 401 );
	}

	public function ajax_place_bid() {
		check_ajax_referer( 'auctvibe_live_bid_nonce', 'security' );

		if ( ! is_user_logged_in() ) {
			wp_send_json_error( array( 'message' => __( 'You must be logged in to place a bid.', 'auctionvibe-for-woocommerce' ) ), 401 );
		}

		if ( ! current_user_can( 'read' ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions.', 'auctionvibe-for-woocommerce' ) ), 403 );
		}

		$product_id = isset( $_POST['product_id'] ) ? absint( wp_unslash( $_POST['product_id'] ) ) : 0;
		$bid_amount = isset( $_POST['bid_amount'] ) ? (float) sanitize_text_field( wp_unslash( $_POST['bid_amount'] ) ) : 0;

		if ( ! $product_id || $bid_amount <= 0 ) {
			wp_send_json_error( array( 'message' => __( 'Invalid bid parameters.', 'auctionvibe-for-woocommerce' ) ), 400 );
		}

		$product = wc_get_product( $product_id );
		if ( ! $product || 'auction' !== $product->get_type() ) {
			wp_send_json_error( array( 'message' => __( 'Invalid auction product.', 'auctionvibe-for-woocommerce' ) ), 400 );
		}

		// Restriction: Admin Bidding.
		$allow_admin = get_option( 'auctvibe_allow_admin_bidding', 'yes' );
		$is_admin    = current_user_can( 'manage_options' );
		if ( 'yes' !== $allow_admin && $is_admin ) {
			wp_send_json_error( array( 'message' => __( 'Administrators are not allowed to place bids on this site.', 'auctionvibe-for-woocommerce' ) ), 403 );
		}

		// Restriction: Self Bidding — sellers can never bid on their own auctions (admins exempted if admin bidding is allowed).
		if ( ! ( $is_admin && 'yes' === $allow_admin ) ) {
			$product_post = get_post( $product_id );
			if ( $product_post && get_current_user_id() === (int) $product_post->post_author ) {
				wp_send_json_error( array( 'message' => __( 'You cannot bid on your own auction.', 'auctionvibe-for-woocommerce' ) ), 403 );
			}
		}

		if ( 'yes' === $product->get_meta( '_auctvibe_auction_closed' ) ) {
			wp_send_json_error( array( 'message' => __( 'This auction has already closed.', 'auctionvibe-for-woocommerce' ) ), 409 );
		}

		$end_timestamp = (int) $product->get_meta( '_auctvibe_auction_end_timestamp' );
		if ( $end_timestamp > 0 ) {
			if ( (int) time() >= $end_timestamp ) {
				wp_send_json_error( array( 'message' => __( 'This auction has ended.', 'auctionvibe-for-woocommerce' ) ), 409 );
			}
		}

		$result = $this->insert_bid_atomic( $product, get_current_user_id(), $bid_amount );

		if ( 'ok' === $result['code'] ) {
			// Trigger outbid notification to the previous leader.
			if ( $result['previous_user_id'] ) {
				// Force WC email classes to init during AJAX — they aren't loaded by default.
				WC()->mailer()->get_emails();
				do_action( 'auctvibe_user_outbid_notification', $result['previous_user_id'], $product_id, $bid_amount );
			}

			$user_status_html = '<div class="auction-user-status auction-user-status--winning">' . esc_html__( 'You are currently the highest bidder!', 'auctionvibe-for-woocommerce' ) . '</div>';

			wp_send_json_success(
				array(
					'message'          => __( 'Your bid was placed successfully!', 'auctionvibe-for-woocommerce' ),
					'new_highest'      => '<strong>' . esc_html__( 'Current Bid:', 'auctionvibe-for-woocommerce' ) . '</strong> <span class="highest-bid-amount">' . wp_kses_post( wc_price( $bid_amount ) ) . '</span>',
					'user_status_html' => $user_status_html,
				)
			);
		} elseif ( 'too_low' === $result['code'] ) {
			/* translators: %s: formatted minimum bid amount */
			wp_send_json_error( array( 'message' => sprintf( __( 'Your bid must be at least %s.', 'auctionvibe-for-woocommerce' ), wp_kses_post( wc_price( $result['min_bid'] ) ) ) ), 400 );
		} else {
			wp_send_json_error( array( 'message' => __( 'A database error occurred. Please try again.', 'auctionvibe-for-woocommerce' ) ), 500 );
		}
	}

	/**
	 * Register and enqueue the public stylesheet plus the store's custom colour
	 * variables. Shared by the normal shop/product enqueue and the auctions
	 * shortcode, so auction cards are styled wherever they appear.
	 */
	public function enqueue_public_styles() {
		if ( wp_style_is( 'auctvibe-public', 'enqueued' ) ) {
			return;
		}

		wp_enqueue_style(
			'auctvibe-public',
			AUCTVIBE_PLUGIN_URL . 'public/css/auctvibe-public.css',
			array(),
			AUCTVIBE_VERSION
		);

		$primary = get_option( 'auctvibe_color_primary', '#1e40af' );
		$accent  = get_option( 'auctvibe_color_accent', '#d97706' );
		$success = get_option( 'auctvibe_color_success', '#059669' );
		$danger  = get_option( 'auctvibe_color_danger', '#dc2626' );

		$custom_css = '
			:root {
				--auctvibe-primary: ' . esc_attr( $primary ) . ';
				--auctvibe-accent: ' . esc_attr( $accent ) . ';
				--auctvibe-success: ' . esc_attr( $success ) . ';
				--auctvibe-danger: ' . esc_attr( $danger ) . ';
			}
		';
		wp_add_inline_style( 'auctvibe-public', wp_strip_all_tags( $custom_css ) );
	}

	/**
	 * Enqueue the shared public helper script (badge positioning + listing-card
	 * countdown timers) and its i18n. Shared by the shop/product enqueue and the
	 * auctions shortcode so listing timers work wherever auction cards appear.
	 */
	public function enqueue_public_script() {
		if ( wp_script_is( 'auctvibe-public', 'enqueued' ) ) {
			return;
		}
		wp_enqueue_script(
			'auctvibe-public',
			AUCTVIBE_PLUGIN_URL . 'public/js/auctvibe-public.js',
			array(),
			AUCTVIBE_VERSION,
			true
		);
		wp_localize_script(
			'auctvibe-public',
			'AuctvibePublic',
			array(
				'i18n' => array(
					'ended'   => get_option( 'auctvibe_string_auction_ended', __( 'Auction Ended', 'auctionvibe-for-woocommerce' ) ),
					/* translators: short unit label for days in a countdown, e.g. "2d". */
					'd'       => __( 'd', 'auctionvibe-for-woocommerce' ),
					/* translators: short unit label for hours in a countdown, e.g. "5h". */
					'h'       => __( 'h', 'auctionvibe-for-woocommerce' ),
					/* translators: short unit label for minutes in a countdown, e.g. "10m". */
					'm'       => __( 'm', 'auctionvibe-for-woocommerce' ),
					/* translators: short unit label for seconds in a countdown, e.g. "30s". */
					's'       => __( 's', 'auctionvibe-for-woocommerce' ),
					'dismiss' => __( 'Dismiss this notice', 'auctionvibe-for-woocommerce' ),
				),
			)
		);
	}

	/**
	 * Enqueue frontend scripts and styles.
	 */
	public function enqueue_scripts() {
		// Load CSS only on single product pages (auction type) or shop/archive pages.
		$should_load_css = false;

		if ( is_product() ) {
			$product = wc_get_product( get_the_ID() );
			if ( $product && 'auction' === $product->get_type() ) {
				$should_load_css = true;
			}
		} elseif ( is_shop() || is_product_taxonomy() ) {
			$should_load_css = true;
		}

		if ( $should_load_css ) {
			$this->enqueue_public_styles();
			$this->enqueue_public_script();
		}

		// Load JS only on single auction product pages
		if ( ! is_product() ) {
			return;
		}

		$product_id = get_the_ID();
		if ( ! $product_id ) {
			return;
		}

		$product = wc_get_product( $product_id );
		if ( ! $product || 'auction' !== $product->get_type() ) {
			return;
		}

		wp_enqueue_script(
			'auctvibe-live-bidding',
			AUCTVIBE_PLUGIN_URL . 'public/js/auctvibe-live-bidding.js',
			array( 'jquery' ),
			AUCTVIBE_VERSION,
			true
		);

		$is_closed        = $product->get_meta( '_auctvibe_auction_closed' );
		$end_timestamp    = (int) $product->get_meta( '_auctvibe_auction_end_timestamp' );
		$is_ended_on_load = false;
		if ( 'yes' === $is_closed || ( $end_timestamp > 0 && (int) time() >= $end_timestamp ) ) {
			$is_ended_on_load = true;
		}

		$current_wp_timestamp = (int) time();
		$seconds_remaining    = ( $end_timestamp > $current_wp_timestamp ) ? $end_timestamp - $current_wp_timestamp : 0;

		wp_localize_script(
			'auctvibe-live-bidding',
			'AuctvibeData',
			array(
				'ajax_url'                => admin_url( 'admin-ajax.php' ),
				'security'                => wp_create_nonce( 'auctvibe_live_bid_nonce' ),
				'product_id'              => $product->get_id(),
				'is_ended_on_load'        => $is_ended_on_load ? 'yes' : 'no',
				'is_closed_on_load'       => ( 'yes' === $is_closed ) ? 'yes' : 'no',
				'seconds_remaining'       => $seconds_remaining,
				'interval'                => 10000,
				'enable_ajax_bidding'     => get_option( 'auctvibe_enable_ajax_bidding', 'yes' ),
				'enable_bid_confirmation' => get_option( 'auctvibe_enable_bid_confirmation', 'yes' ),
				'countdown_format'        => get_option( 'auctvibe_countdown_format', 'full' ),
				'i18n'                    => array(
					'processing'  => __( 'Processing...', 'auctionvibe-for-woocommerce' ),
					'ended'       => esc_html( get_option( 'auctvibe_string_auction_ended', __( 'Auction Ended', 'auctionvibe-for-woocommerce' ) ) ),
					'error'       => __( 'An unexpected error occurred.', 'auctionvibe-for-woocommerce' ),
					'won'         => __( 'Congratulations! You won this auction!', 'auctionvibe-for-woocommerce' ),
					'sold'        => __( 'This item has been sold to the highest bidder.', 'auctionvibe-for-woocommerce' ),
					/* translators: %s: bid amount to be confirmed */
					'confirm_bid' => __( 'Are you sure you want to bid %s?', 'auctionvibe-for-woocommerce' ),
				),
				'currency'                => array(
					'symbol'   => html_entity_decode( get_woocommerce_currency_symbol() ),
					'position' => get_option( 'woocommerce_currency_pos', 'left' ),
					'decimal'  => wc_get_price_decimal_separator(),
					'thousand' => wc_get_price_thousand_separator(),
					'decimals' => wc_get_price_decimals(),
				),
			)
		);
	}

	/**
	 * Override the shop loop "Add to Cart" button for auction products.
	 */
	public function loop_add_to_cart_link( $html, $product, $args ) {
		if ( $product && 'auction' === $product->get_type() ) {
			$is_closed     = $product->get_meta( '_auctvibe_auction_closed' );
			$end_timestamp = (int) $product->get_meta( '_auctvibe_auction_end_timestamp' );
			$is_ended      = false;
			if ( 'yes' === $is_closed || ( $end_timestamp > 0 && (int) time() >= $end_timestamp ) || 0 === $end_timestamp ) {
				$is_ended = true;
			}

			if ( $is_ended ) {
				$button_text = __( 'View Bids', 'auctionvibe-for-woocommerce' );
				$btn_class   = 'button auctvibe-loop-btn auctvibe-loop-btn--ended';
			} else {
				$button_text = get_option( 'auctvibe_string_bid_now', __( 'Bid Now', 'auctionvibe-for-woocommerce' ) );
				$btn_class   = 'button auctvibe-loop-btn';
			}
			return sprintf(
				'<a href="%s" data-quantity="1" class="%s" %s>%s</a>',
				esc_url( $product->get_permalink() ),
				esc_attr( $btn_class ),
				isset( $args['attributes'] ) ? wc_implode_html_attributes( $args['attributes'] ) : '',
				esc_html( $button_text )
			);
		}
		return $html;
	}

	/**
	 * Override the shop loop price display for auction products.
	 *
	 * On the single product page, return an empty string so the bidding
	 * area below is the only place that shows the current bid (avoids
	 * "Current Bid: X" showing twice).
	 */
	public function loop_price_html( $price, $product ) {
		if ( 'auction' !== $product->get_type() ) {
			return $price;
		}

		// On single product pages, hide the price entirely — the bidding area
		// already shows current bid + status.
		if ( is_singular( 'product' ) && get_queried_object_id() === $product->get_id() ) {
			return '';
		}

		$is_closed     = $product->get_meta( '_auctvibe_auction_closed' );
		$end_timestamp = (int) $product->get_meta( '_auctvibe_auction_end_timestamp' );
		$is_ended      = ( 'yes' === $is_closed || ( $end_timestamp > 0 && (int) time() >= $end_timestamp ) || 0 === $end_timestamp );

		global $wpdb;
		$cache_key        = 'auctvibe_max_bid_' . $product->get_id();
		$current_high_bid = wp_cache_get( $cache_key );

		if ( false === $current_high_bid ) {
			$current_high_bid = $wpdb->get_var( $wpdb->prepare( "SELECT MAX(bid_amount) FROM {$wpdb->prefix}auctvibe_bids WHERE product_id = %d", $product->get_id() ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			wp_cache_set( $cache_key, $current_high_bid, '', 5 );
		}

		if ( $is_ended ) {
			if ( null !== $current_high_bid ) {
				return '<span class="price"><span class="auctvibe-bid-label">' . esc_html__( 'Winning Bid:', 'auctionvibe-for-woocommerce' ) . '</span> <span class="auctvibe-bid-amount auctvibe-bid-amount--won">' . wp_kses_post( wc_price( $current_high_bid ) ) . '</span></span>';
			}

			return '<span class="price"><span class="auctvibe-auction-ended-label auctvibe-auction-ended-label--no-bids">' . esc_html__( 'No Bids', 'auctionvibe-for-woocommerce' ) . '</span></span>';
		}

		if ( null !== $current_high_bid ) {
			return '<span class="price"><span class="auctvibe-bid-label">' . esc_html__( 'Current Bid:', 'auctionvibe-for-woocommerce' ) . '</span> <span class="auctvibe-bid-amount">' . wp_kses_post( wc_price( $current_high_bid ) ) . '</span></span>' . $this->loop_countdown_html( $end_timestamp );
		}

		$start_price = (float) $product->get_meta( '_auctvibe_auction_start_price' );
		return '<span class="price"><span class="auctvibe-bid-label">' . esc_html__( 'Starting Bid:', 'auctionvibe-for-woocommerce' ) . '</span> <span class="auctvibe-bid-amount">' . wp_kses_post( wc_price( $start_price ) ) . '</span></span>' . $this->loop_countdown_html( $end_timestamp );
	}

	/**
	 * Build a live countdown element for an auction listing card.
	 *
	 * Server renders the initial remaining time; a small script (auctvibe-public.js)
	 * ticks it down. Returns an empty string when the listing timer is disabled or
	 * the auction has no future end time.
	 *
	 * @param int $end_timestamp Auction end time (Unix).
	 * @return string
	 */
	private function loop_countdown_html( $end_timestamp ) {
		// The admin Products list table also renders price HTML (via the same
		// woocommerce_get_price_html filter) for its own price column — a
		// countdown has no use there and would just add needless script/markup
		// to every page load, so skip it there. Excludes AJAX explicitly because
		// front-end requests (e.g. WooCommerce cart-fragment refreshes) also run
		// through admin-ajax.php, where is_admin() is true even though the
		// visitor is on the storefront.
		if ( is_admin() && ! wp_doing_ajax() ) {
			return '';
		}
		if ( 'yes' !== get_option( 'auctvibe_show_timer_listing', 'yes' ) ) {
			return '';
		}
		$remaining = $end_timestamp - time();
		if ( $remaining <= 0 ) {
			return '';
		}
		return '<span class="auctvibe-loop-timer" data-auctvibe-end="' . esc_attr( (string) $end_timestamp ) . '">'
			. esc_html__( 'Ends in:', 'auctionvibe-for-woocommerce' ) . ' <span class="auctvibe-loop-timer__value">&hellip;</span></span>';
	}

	/**
	 * Build the winning bidder's call-to-action for a closed auction.
	 *
	 * Priority: pay an existing unpaid order → view a placed order → add the
	 * item to the cart to check out. Once a winner order exists the auction is
	 * fulfilled, so the winner can only ever view that order — they can never
	 * buy the item again. Shared by the bidding form and the live AJAX status.
	 *
	 * @param  \WC_Product $product         The auction product.
	 * @param  mixed       $winner_order_id Recorded winner order id (0/empty if none).
	 * @return string HTML for the winner action button.
	 */
	public function winner_action_html( $product, $winner_order_id ) {
		// Normalize: legacy/edge data may hold an order object rather than an id.
		if ( $winner_order_id instanceof \WC_Order ) {
			$winner_order_id = $winner_order_id->get_id();
		}
		$winner_order_id = (int) $winner_order_id;

		if ( $winner_order_id > 0 ) {
			$order = wc_get_order( $winner_order_id );
			if ( $order ) {
				if ( $order->needs_payment() ) {
					return '<a href="' . esc_url( $order->get_checkout_payment_url() ) . '" class="button alt auctvibe-pay-now-btn">' . esc_html__( 'You Won! Pay Now', 'auctionvibe-for-woocommerce' ) . '</a>';
				}
				return '<a href="' . esc_url( $order->get_view_order_url() ) . '" class="button alt auctvibe-pay-now-btn">' . esc_html__( 'View Your Order', 'auctionvibe-for-woocommerce' ) . '</a>';
			}
		}

		// No order yet — add the won item to the cart to check out.
		$add_to_cart_url = add_query_arg(
			array(
				'add-to-cart' => $product->get_id(),
				'quantity'    => 1,
			),
			wc_get_checkout_url()
		);
		return '<a href="' . esc_url( $add_to_cart_url ) . '" class="button alt auctvibe-pay-now-btn">' . esc_html__( 'Add to Cart & Pay', 'auctionvibe-for-woocommerce' ) . '</a>';
	}

	public function render_bidding_form() {
		global $product, $wpdb;

		if ( 'auction' !== $product->get_type() ) {
			return;
		}

		$end_timestamp = (int) $product->get_meta( '_auctvibe_auction_end_timestamp' );
		$start_price   = (float) $product->get_meta( '_auctvibe_auction_start_price' );
		$bid_increment = (float) $product->get_meta( '_auctvibe_auction_bid_increment' );

		$cache_key       = 'auctvibe_highest_bid_' . $product->get_id();
		$highest_bid_row = wp_cache_get( $cache_key );

		if ( false === $highest_bid_row ) {
			$highest_bid_row = $wpdb->get_row( $wpdb->prepare( "SELECT bid_amount, user_id FROM {$wpdb->prefix}auctvibe_bids WHERE product_id = %d ORDER BY bid_amount DESC LIMIT 1", $product->get_id() ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			wp_cache_set( $cache_key, $highest_bid_row, '', 5 );
		}

		$current_high_bid = $highest_bid_row ? $highest_bid_row->bid_amount : null;
		$min_bid          = ( null === $current_high_bid ) ? $start_price : (float) $current_high_bid + $bid_increment;

		$is_closed            = $product->get_meta( '_auctvibe_auction_closed' );
		$has_time_left        = false;
		$current_wp_timestamp = (int) time();
		if ( 'yes' !== $is_closed && $end_timestamp > 0 ) {
			if ( $end_timestamp > $current_wp_timestamp ) {
				$has_time_left = true;
			}
		}

		?>
		<div class="auctvibe-bidding-area">
			<h3><?php esc_html_e( 'Auction Status', 'auctionvibe-for-woocommerce' ); ?></h3>
			
			<p class="auction-highest-bid">
		<?php if ( null === $current_high_bid ) : ?>
					<strong><?php esc_html_e( 'Starting Bid:', 'auctionvibe-for-woocommerce' ); ?></strong> 
					<span class="highest-bid-amount">
			<?php echo wp_kses_post( wc_price( $start_price ) ); ?>
					</span>
				<?php else : ?>
					<strong><?php esc_html_e( 'Current Bid:', 'auctionvibe-for-woocommerce' ); ?></strong> 
					<span class="highest-bid-amount">
					<?php echo wp_kses_post( wc_price( $current_high_bid ) ); ?>
					</span>
				<?php endif; ?>
			</p>

			<div class="auction-user-status-container">
		<?php
		if ( $has_time_left && is_user_logged_in() ) {
			$current_user_id = get_current_user_id();
			if ( $highest_bid_row && $current_user_id === (int) $highest_bid_row->user_id ) {
				echo '<div class="auction-user-status auction-user-status--winning">' . esc_html__( 'You are currently the highest bidder!', 'auctionvibe-for-woocommerce' ) . '</div>';
			} else {
					$user_bid_cache_key = 'auctvibe_user_bid_' . $product->get_id() . '_' . $current_user_id;
					$user_bid           = wp_cache_get( $user_bid_cache_key );

				if ( false === $user_bid ) {
					$user_bid = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}auctvibe_bids WHERE product_id = %d AND user_id = %d LIMIT 1", $product->get_id(), $current_user_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
					wp_cache_set( $user_bid_cache_key, $user_bid, '', 10 );
				}

				if ( $user_bid ) {
					echo '<div class="auction-user-status auction-user-status--outbid">' . esc_html__( 'You have been outbid!', 'auctionvibe-for-woocommerce' ) . '</div>';
				}
			}
		}
		?>
			</div>

		<?php if ( $has_time_left ) : ?>
				<?php if ( 'yes' === get_option( 'auctvibe_show_timer_single', 'yes' ) ) : ?>
					<p class="auction-countdown">
						<strong><?php esc_html_e( 'Time Left:', 'auctionvibe-for-woocommerce' ); ?></strong>
						<span id="auction-timer-<?php echo esc_attr( $product->get_id() ); ?>" class="auctvibe-timer">--:--:--</span>
					</p>
				<?php endif; ?>
			<?php else : ?>
				<div class="auction-countdown" id="auctvibe-ended-status">
					<strong><?php esc_html_e( 'Auction Ended.', 'auctionvibe-for-woocommerce' ); ?></strong>
				<?php
				$is_closed = $product->get_meta( '_auctvibe_auction_closed' );
				if ( 'yes' === $is_closed ) {
					$winner_order_id = $product->get_meta( '_auctvibe_auction_winner_order_id' );
					$winner_user_id  = (int) $product->get_meta( '_auctvibe_auction_winner_user_id' );

					if ( is_user_logged_in() && get_current_user_id() === $winner_user_id ) {
						echo '<span class="auctvibe-status-badge auctvibe-status-badge--won">' . esc_html__( 'Congratulations! You won this auction!', 'auctionvibe-for-woocommerce' ) . '</span>';

						echo wp_kses_post( $this->winner_action_html( $product, $winner_order_id ) );
					} elseif ( $highest_bid_row ) {
						/* translators: %s: final auction sale price */
						echo '<span>' . wp_kses_post( sprintf( esc_html__( 'This item was securely sold for %s.', 'auctionvibe-for-woocommerce' ), wc_price( $highest_bid_row->bid_amount ) ) ) . '</span>';
					} else {
						echo esc_html__( 'No bids were placed on this item.', 'auctionvibe-for-woocommerce' );
					}
				} elseif ( $highest_bid_row ) {
					// Auction ended by time but cron hasn't processed the winner order yet.
					if ( is_user_logged_in() && get_current_user_id() === (int) $highest_bid_row->user_id ) {
						echo '<span class="auctvibe-status-badge auctvibe-status-badge--processing">' . esc_html__( 'Congratulations! You are the highest bidder!', 'auctionvibe-for-woocommerce' ) . '</span>';
						echo '<p>' . esc_html__( 'Your win is being finalized. Please refresh this page in a moment.', 'auctionvibe-for-woocommerce' ) . '</p>';
						echo '<a href="' . esc_url( get_permalink( $product->get_id() ) ) . '" class="button alt auctvibe-pay-now-btn">' . esc_html__( 'Refresh Page', 'auctionvibe-for-woocommerce' ) . '</a>';
					} else {
						echo esc_html__( 'This item has been sold to the highest bidder.', 'auctionvibe-for-woocommerce' );
					}
				} else {
					echo esc_html__( 'No bids were placed on this item.', 'auctionvibe-for-woocommerce' );
				}
				?>
				</div>
			<?php endif; ?>

		<?php if ( $has_time_left ) : ?>
			<?php if ( is_user_logged_in() ) : ?>
					<form id="auctvibe-bid-form" method="POST" action="" aria-label="<?php esc_attr_e( 'Place your bid', 'auctionvibe-for-woocommerce' ); ?>">
				<?php wp_nonce_field( 'auctvibe_live_bid_nonce', 'security' ); ?>
						<input type="hidden" name="auctvibe_action" value="place_bid">
						<label for="bid_amount" class="auctvibe-sr-only"><?php esc_html_e( 'Your Bid Amount', 'auctionvibe-for-woocommerce' ); ?></label>
						<input type="number" id="bid_amount" name="bid_amount" step="<?php echo esc_attr( (string) $bid_increment ); ?>" min="<?php echo esc_attr( (string) $min_bid ); ?>" placeholder="<?php echo esc_attr( (string) $min_bid ); ?>" required aria-describedby="bid-amount-desc">
						<p id="bid-amount-desc" class="description"><?php esc_html_e( 'Minimum bid:', 'auctionvibe-for-woocommerce' ); ?> <?php echo wp_kses_post( wc_price( $min_bid ) ); ?></p>
						<input type="hidden" id="product_id" name="product_id" value="<?php echo esc_attr( $product->get_id() ); ?>">
						<button type="submit" class="button alt" aria-label="<?php esc_attr_e( 'Submit your bid', 'auctionvibe-for-woocommerce' ); ?>"><?php esc_html_e( 'Place Bid', 'auctionvibe-for-woocommerce' ); ?></button>
					</form>
					<div id="auctvibe-bid-message" role="status" aria-live="polite"></div>

					<!-- Bid Confirmation Modal -->
					<div id="auctvibe-bid-modal" class="auctvibe-modal" style="display: none;" role="dialog" aria-modal="true" aria-labelledby="auctvibe-modal-title">
						<div class="auctvibe-modal-content">
							<h3 id="auctvibe-modal-title"><?php esc_html_e( 'Confirm Your Bid', 'auctionvibe-for-woocommerce' ); ?></h3>
							<p id="auctvibe-modal-text"></p>
							<div class="auctvibe-modal-actions">
								<button type="button" id="auctvibe-confirm-bid-btn" class="button alt" aria-label="<?php esc_attr_e( 'Confirm and place your bid', 'auctionvibe-for-woocommerce' ); ?>"><?php esc_html_e( 'Confirm and Bid', 'auctionvibe-for-woocommerce' ); ?></button>
								<button type="button" id="auctvibe-cancel-bid-btn" class="button secondary" aria-label="<?php esc_attr_e( 'Cancel and close dialog', 'auctionvibe-for-woocommerce' ); ?>"><?php esc_html_e( 'Cancel', 'auctionvibe-for-woocommerce' ); ?></button>
							</div>
						</div>
					</div>
					

				<?php else : ?>
					<p class="auctvibe-login-prompt">
						<em><?php esc_html_e( 'You must be logged in to place a bid.', 'auctionvibe-for-woocommerce' ); ?></em>
					</p>
				<?php endif; ?>
		<?php endif; ?>
		</div>
		<?php
	}

	public function add_bid_history_tab( $tabs ) {
		global $product;
		if ( ! $product || 'auction' !== $product->get_type() ) {
			return $tabs;
		}

		$show_tab = get_option( 'auctvibe_show_bid_history_tab', 'yes' );
		if ( 'yes' === $show_tab ) {
			$tabs['auctvibe_bids'] = array(
				'title'    => __( 'Bid History', 'auctionvibe-for-woocommerce' ),
				'priority' => 30,
				'callback' => array( $this, 'render_bid_history_tab_content' ),
			);
		}

		return $tabs;
	}

	public function render_bid_history_tab_content() {
		global $product, $wpdb;

		if ( ! $product || 'auction' !== $product->get_type() ) {
			return;
		}

		$auctvibe_bids_cache_key = 'auctvibe_bid_history_' . $product->get_id();
		$bids                    = wp_cache_get( $auctvibe_bids_cache_key );
		if ( false === $bids ) {
			$bids = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
				$wpdb->prepare(
					"SELECT * FROM {$wpdb->prefix}auctvibe_bids WHERE product_id = %d ORDER BY bid_amount DESC",
					$product->get_id()
				)
			);
			wp_cache_set( $auctvibe_bids_cache_key, $bids, '', 30 );
		}

		echo '<h2>' . esc_html__( 'Auction Bid History', 'auctionvibe-for-woocommerce' ) . '</h2>';

		if ( empty( $bids ) ) {
			echo '<p>' . esc_html__( 'No bids have been placed on this auction yet.', 'auctionvibe-for-woocommerce' ) . '</p>';
			return;
		}

		echo '<table class="shop_table shop_table_responsive auctvibe-bids-table" style="width:100%;text-align:left;">';
		echo '<thead><tr>';
		echo '<th>' . esc_html__( 'Bidder', 'auctionvibe-for-woocommerce' ) . '</th>';
		echo '<th>' . esc_html__( 'Amount', 'auctionvibe-for-woocommerce' ) . '</th>';
		echo '<th>' . esc_html__( 'Date', 'auctionvibe-for-woocommerce' ) . '</th>';
		echo '</tr></thead><tbody>';

		foreach ( $bids as $index => $bid ) {
			$user = get_user_by( 'id', $bid->user_id );
			// Full username shown for now; optional masking is on the roadmap.
			$display_name = $user ? $user->display_name : __( 'Guest', 'auctionvibe-for-woocommerce' );

			$highlight_style = ( 0 === $index ) ? 'font-weight:bold;color:var(--auctvibe-success,#059669);' : '';

			echo '<tr>';
			echo '<td data-title="' . esc_attr__( 'Bidder', 'auctionvibe-for-woocommerce' ) . '">' . esc_html( $display_name ) . '</td>';
			echo '<td data-title="' . esc_attr__( 'Amount', 'auctionvibe-for-woocommerce' ) . '" style="' . esc_attr( $highlight_style ) . '">' . wp_kses_post( wc_price( $bid->bid_amount ) ) . '</td>';
			echo '<td data-title="' . esc_attr__( 'Date', 'auctionvibe-for-woocommerce' ) . '">' . esc_html( date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $bid->date ) ) ) . '</td>';
			echo '</tr>';
		}

		echo '</tbody></table>';
	}
}

<?php

namespace SearchDesk;

defined( 'ABSPATH' ) || exit;

final class Pro_Notes {

	const PAGE = 'https://wedoingood.com/plugins/search-desk/';

	const TAB = 'pro';

	const SESSION_KEY = 'search_desk_pro_notes';

	const SINCE_OPTION = 'search_desk_since';

	const ACTION = 'search_desk_pro_notes';

	public static function init() {
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'handle' ) );
		add_filter( 'search_desk_admin_tabs', array( __CLASS__, 'add_tab' ), 99 );
		add_action( 'search_desk_admin_tab', array( __CLASS__, 'render_tab' ) );
	}

	public static function pro_loaded() {
		return defined( 'SEARCH_DESK_PRO_VERSION' );
	}

	public static function tab_visible() {
		if ( self::pro_loaded() || ! current_user_can( Admin::CAP ) ) {
			return false;
		}
		return (bool) apply_filters( 'search_desk_show_pro_notes', true );
	}

	public static function visible() {
		return self::tab_visible() && ! self::hidden_in_session( 'hide' );
	}

	public static function page_url( $place ) {
		return add_query_arg(
			array(
				'utm_source'   => 'plugin',
				'utm_medium'   => sanitize_key( $place ),
				'utm_campaign' => 'search-desk-pro',
			),
			self::PAGE
		);
	}

	public static function task_url( $task ) {
		return wp_nonce_url(
			add_query_arg(
				array(
					'action' => self::ACTION,
					'task'   => $task,
				),
				admin_url( 'admin-post.php' )
			),
			self::ACTION
		);
	}

	public static function remember_start() {
		if ( false === get_option( self::SINCE_OPTION, false ) ) {
			add_option( self::SINCE_OPTION, time(), '', false );
		}
	}

	public static function hidden_in_session( $what ) {
		$token = wp_get_session_token();
		if ( '' === $token ) {
			return false;
		}
		$session = \WP_Session_Tokens::get_instance( get_current_user_id() )->get( $token );
		return is_array( $session ) && ! empty( $session[ self::SESSION_KEY ][ $what ] );
	}

	private static function hide_in_session( $what, $on ) {
		$token = wp_get_session_token();
		if ( '' === $token ) {
			return;
		}
		$manager = \WP_Session_Tokens::get_instance( get_current_user_id() );
		$session = $manager->get( $token );
		if ( ! is_array( $session ) ) {
			return;
		}
		$hidden = isset( $session[ self::SESSION_KEY ] ) && is_array( $session[ self::SESSION_KEY ] ) ? $session[ self::SESSION_KEY ] : array();
		if ( $on ) {
			$hidden[ $what ] = 1;
		} else {
			unset( $hidden[ $what ] );
		}
		$session[ self::SESSION_KEY ] = $hidden;
		$manager->update( $token, $session );
	}

	public static function handle() {
		if ( ! current_user_can( Admin::CAP ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'search-desk' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::ACTION );

		$task = isset( $_GET['task'] ) && is_string( $_GET['task'] ) ? sanitize_key( wp_unslash( $_GET['task'] ) ) : '';
		if ( 'hide' === $task ) {
			self::hide_in_session( 'hide', true );
		} elseif ( 'show' === $task ) {
			self::hide_in_session( 'hide', false );
		}

		$back = wp_get_referer();
		wp_safe_redirect( $back ? $back : Admin::url() );
		exit;
	}

	public static function add_tab( $tabs ) {
		if ( is_array( $tabs ) && self::tab_visible() ) {
			unset( $tabs[ self::TAB ] );
			$tabs[ self::TAB ] = __( 'Search Desk Pro', 'search-desk' );
		}
		return $tabs;
	}

	public static function render_tab( $tab ) {
		if ( self::TAB === $tab ) {
			self::render_pro_tab();
		}
	}

	public static function duration( $seconds ) {
		$days = (int) floor( max( 0, (int) $seconds ) / DAY_IN_SECONDS );
		if ( $days < 14 ) {
			$count = $days + 1;
			/* translators: %d: number of days */
			return sprintf( _n( '%d day with Search Desk', '%d days with Search Desk', $count, 'search-desk' ), $count );
		}
		if ( $days < 56 ) {
			$weeks = (int) floor( $days / 7 );
			/* translators: %d: number of weeks */
			return sprintf( _n( '%d week with Search Desk', '%d weeks with Search Desk', $weeks, 'search-desk' ), $weeks );
		}
		if ( $days < 365 ) {
			$months = max( 2, (int) floor( $days / 30.44 ) );
			/* translators: %d: number of months */
			return sprintf( _n( '%d month with Search Desk', '%d months with Search Desk', $months, 'search-desk' ), $months );
		}
		$years = max( 1, (int) floor( $days / 365.25 ) );
		/* translators: %d: number of years */
		return sprintf( _n( '%d year with Search Desk', '%d years with Search Desk', $years, 'search-desk' ), $years );
	}

	public static function features() {
		return array(
			array(
				'chart-bar',
				__( 'Search statistics, with the words that find nothing', 'search-desk' ),
				__( 'see what shoppers search for, which searches find nothing and which words are missing from your shop.', 'search-desk' ),
				__( 'What shoppers search for, which searches find nothing, which words find nothing and how often a search leads to a click, per day, with a chart and CSV export. No IP address, account or cookie is stored, and searches that look like an email address or a phone or card number are never stored.', 'search-desk' ),
				'pro-statistics.webp',
				__( 'The Statistics tab of Search Desk Pro: searches, searches without results, click rate, orders and a chart of searches per day', 'search-desk' ),
			),
			array(
				'cart',
				__( 'Orders that came from search', 'search-desk' ),
				__( 'see which searches led to orders and how much they brought in.', 'search-desk' ),
				__( 'When a product found through search goes into the cart, the order is counted once it is placed. The statistics show orders and order value next to each search, so you see which searches sell.', 'search-desk' ),
				'pro-orders.webp',
				__( 'Searches that led to orders in Search Desk Pro, with orders and order value for each search', 'search-desk' ),
			),
			array(
				'sort',
				__( 'Rules: pin, hide, redirect, in stock first', 'search-desk' ),
				__( 'decide which products come first for a search, hide others, or send a search to a page.', 'search-desk' ),
				__( 'For an exact search, for searches with certain words, or for every search: pin products to the top, hide products or categories, show products in stock first, go to a page instead, or search other words. With optional start and end dates, and one click from the statistics.', 'search-desk' ),
				'pro-rules.webp',
				__( 'The Rules tab of Search Desk Pro: a pinned product for “backpack”, a redirect for “sale” and in stock first for every search', 'search-desk' ),
			),
			array(
				'lightbulb',
				__( '“Did you mean” and popular products when nothing is found', 'search-desk' ),
				__( 'a search that finds nothing offers the closest words of your shop and popular products.', 'search-desk' ),
				__( 'A search that finds nothing offers the closest words of your shop as a link, also for two swapped letters (“scraf” → scarf). Instead of an empty page shoppers see popular searches and popular products: best sellers, featured products or a category.', 'search-desk' ),
				'pro-did-you-mean.webp',
				__( 'A results page with Search Desk Pro: “Did you mean: scarf?” for “scraf”, and popular products under it', 'search-desk' ),
			),
			array(
				'products',
				__( '“Add to cart”, SKU and stock in the suggestions', 'search-desk' ),
				__( 'shoppers add products to the cart right from the search field.', 'search-desk' ),
				__( 'An “Add to cart” button in the suggestions for simple products and for a variation whose SKU the shopper typed, with the SKU and stock status. A click on the empty search field shows popular searches and the shopper’s recent searches.', 'search-desk' ),
				'pro-suggestions.webp',
				__( 'Search suggestions with Search Desk Pro: SKU, stock status and an “Add to cart” button', 'search-desk' ),
			),
			array(
				'list-view',
				__( 'Quick order: a list of SKUs into the cart at once', 'search-desk' ),
				'',
				__( 'A block and a shortcode where shoppers paste lines like “AB-123, 2”, check them and add everything to the cart at once. Up to 100 lines, with WooCommerce’s own checks. Open to everyone or to logged-in customers only.', 'search-desk' ),
				'pro-quick-order.webp',
				__( 'The Quick order block of Search Desk Pro: a checked list of SKUs and quantities with “Add all to cart”', 'search-desk' ),
			),
			array(
				'tag',
				__( 'Brands and EAN / GTIN barcodes', 'search-desk' ),
				'',
				__( 'Products are found by their WooCommerce brand, including parent brands, and products and variations by their GTIN, UPC, EAN or ISBN, with or without leading zeros.', 'search-desk' ),
				'pro-brands.webp',
				__( 'Search suggestions with Search Desk Pro: an EAN barcode number finds the Canvas Daypack', 'search-desk' ),
			),
			array(
				'admin-users',
				__( 'Admin search with typos and variation SKUs', 'search-desk' ),
				'',
				__( 'The search box of Products → All Products and the product search when you add items to an order use Search Desk’s ranking, typo tolerance, variation SKUs, brands and codes. A variation SKU picks that variation.', 'search-desk' ),
				'pro-admin-search.webp',
				__( 'Products → All Products with Search Desk Pro: “bakpak”, with a typo, finds the backpacks', 'search-desk' ),
			),
			array(
				'database',
				__( 'Large catalogs, a search tester and field weights', 'search-desk' ),
				'',
				__( 'Its own database tables answer searches on catalogs with tens of thousands of products. The search tester shows which products a search returns and why. Field weights decide how much the name, SKU, categories or descriptions count.', 'search-desk' ),
				'pro-tester.webp',
				__( 'The search tester of Search Desk Pro: for each product, the field each word matched and its score', 'search-desk' ),
			),
		);
	}

	private static function print_new_tab() {
		echo '<span class="dashicons dashicons-external searchdesk-pn-ext" aria-hidden="true"></span><span class="screen-reader-text"> ' . esc_html__( '(opens in a new tab)', 'search-desk' ) . '</span>';
	}

	private static function print_page_link( $place, $text, $button = false ) {
		echo '<a class="' . ( $button ? 'button searchdesk-pn-button' : 'searchdesk-pn-go' ) . '" href="' . esc_url( self::page_url( $place ) ) . '" target="_blank" rel="noopener">' . esc_html( $text );
		self::print_new_tab();
		echo '</a>';
	}

	private static function print_hide_link() {
		echo '<a class="searchdesk-pn-hide" href="' . esc_url( self::task_url( 'hide' ) ) . '">' . esc_html__( 'Hide Pro notes', 'search-desk' ) . '</a>';
	}

	public static function lines() {
		return array(
			'search'      => array( 'settings-search', __( 'also lets you pin, hide or redirect products for a search, and show products in stock first.', 'search-desk' ) ),
			'fields'      => array( 'settings-fields', __( 'also finds products by brand and by EAN / GTIN barcode, and lets you decide how much each field counts.', 'search-desk' ) ),
			'results'     => array( 'settings-results', __( 'also shows “Did you mean” and popular products when a search finds nothing.', 'search-desk' ) ),
			'suggestions' => array( 'settings-suggestions', __( 'also adds an “Add to cart” button, the SKU and the stock to the suggestions, and popular and recent searches when the empty field is clicked.', 'search-desk' ) ),
			'synonyms'    => array( 'synonyms-tab', __( 'also shows the words shoppers search for that find nothing, so you know which synonyms to add.', 'search-desk' ) ),
		);
	}

	public static function print_line( $where ) {
		$lines = self::lines();
		if ( ! isset( $lines[ $where ] ) || ! self::visible() ) {
			return;
		}
		echo '<p class="searchdesk-pn-line"><strong>' . esc_html__( 'Search Desk Pro', 'search-desk' ) . '</strong> ' . esc_html( $lines[ $where ][1] ) . ' ';
		self::print_page_link( $lines[ $where ][0], __( 'See Search Desk Pro', 'search-desk' ) );
		self::print_hide_link();
		echo '</p>';
	}

	public static function print_search_card() {
		self::remember_start();
		if ( ! self::visible() ) {
			return;
		}
		$since    = (int) get_option( self::SINCE_OPTION, 0 );
		$features = self::features();

		echo '<div class="searchdesk-pn-milestone" role="region" aria-label="' . esc_attr__( 'Search Desk Pro', 'search-desk' ) . '">';
		echo '<div class="searchdesk-pn-body">';
		echo '<h2>' . esc_html( self::duration( $since > 0 ? time() - $since : 0 ) ) . '</h2>';
		echo '<p class="searchdesk-pn-lead">' . esc_html__( 'Search Desk finds products with typos, SKUs and synonyms. Search Desk Pro also does this:', 'search-desk' ) . '</p><ul>';
		foreach ( array_slice( $features, 0, 5 ) as $item ) {
			echo '<li><span class="dashicons dashicons-' . esc_attr( $item[0] ) . '" aria-hidden="true"></span><span><strong>' . esc_html( $item[1] ) . '</strong> — ' . esc_html( $item[2] ) . '</span></li>';
		}
		echo '<li class="searchdesk-pn-more"><span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span><span>' . esc_html__( 'And many more great features.', 'search-desk' ) . ' ';
		self::print_page_link( 'search-card', __( 'See the full list on our site', 'search-desk' ) );
		echo '</span></li>';
		echo '</ul><p class="searchdesk-pn-actions">';
		self::print_page_link( 'search-card', __( 'See what Pro adds', 'search-desk' ), true );
		self::print_hide_link();
		echo '</p></div>';
		echo '<figure class="searchdesk-pn-example"><img src="' . esc_url( SEARCH_DESK_URL . 'assets/images/' . $features[0][4] ) . '" alt="' . esc_attr( $features[0][5] ) . '" width="900" height="546" loading="lazy" decoding="async" /></figure>';
		echo '</div>';
	}

	public static function render_pro_tab() {
		if ( ! self::tab_visible() ) {
			return;
		}
		echo '<div class="searchdesk-card searchdesk-pn-hero">';
		echo '<p class="searchdesk-pn-label"><span class="searchdesk-pn-dot" aria-hidden="true"></span>' . esc_html__( 'Search Desk Pro', 'search-desk' ) . '</p>';
		echo '<h2>' . esc_html__( 'See what shoppers search for and steer what they find', 'search-desk' ) . '</h2>';
		echo '<p>' . esc_html__( 'Search Desk is complete on its own and stays free. Search Desk Pro is a separate add-on that runs next to it and also does this:', 'search-desk' ) . '</p>';
		echo '<p class="searchdesk-pn-actions">';
		self::print_page_link( 'pro-tab', __( 'See plans and price', 'search-desk' ), true );
		if ( self::hidden_in_session( 'hide' ) ) {
			echo '<a class="searchdesk-pn-hide" href="' . esc_url( self::task_url( 'show' ) ) . '">' . esc_html__( 'Show Pro notes again', 'search-desk' ) . '</a>';
		}
		echo '</p></div>';

		echo '<div class="searchdesk-pn-features">';
		foreach ( self::features() as $feature ) {
			echo '<div class="searchdesk-pn-feature"><span class="dashicons dashicons-' . esc_attr( $feature[0] ) . '" aria-hidden="true"></span>';
			echo '<h3>' . esc_html( $feature[1] ) . '</h3><p>' . esc_html( $feature[3] ) . '</p>';
			echo '<img src="' . esc_url( SEARCH_DESK_URL . 'assets/images/' . $feature[4] ) . '" alt="' . esc_attr( $feature[5] ) . '" width="900" height="546" loading="lazy" decoding="async" />';
			echo '</div>';
		}
		echo '</div>';
	}
}

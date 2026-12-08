<?php
/**
 * Dokan-class extras (owner 2026-10-06: "my plug-in looks a little bland. Not like dokan" / "close the gaps and make me
 * look good so I can be competitive"): the seller overview's sales chart, top products, recent orders and profile
 * meter; a Reports tab; store social links, address and opening hours; store tabs (products, reviews, about) with
 * search and categories; a store directory with banners, ratings, search, sort and featured stores; the seller tab and
 * "more from this store" on products; seller and admin emails; and the admin overview's top sellers and to-do list.
 *
 * @package JoyvoMarketplace
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Marketplace extras.
 */
class JVMK_Pro {

	const EXTRA = 'jvmk_store_extra';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'jvmk_order_paid', array( __CLASS__, 'email_new_order' ), 20, 2 );
		add_action( 'jvmk_withdrawal_requested', array( __CLASS__, 'email_withdrawal_requested' ), 10, 3 );
		foreach ( array( 'approved', 'paid', 'rejected' ) as $s ) {
			add_action( 'jvmk_withdrawal_' . $s, array( __CLASS__, 'email_withdrawal_decided' ), 10, 2 );
		}
		add_action( 'jvmk_vendor_registered', array( __CLASS__, 'email_new_seller' ) );
		add_action( 'jvmk_vendor_status', array( __CLASS__, 'email_seller_status' ), 10, 3 );
		add_action( 'jvmk_store_form_extra', array( __CLASS__, 'store_form' ) );
		add_action( 'jvmk_store_saved', array( __CLASS__, 'store_save' ) );
		add_action( 'jvmk_store_header', array( __CLASS__, 'store_contact' ), 20 );
		add_filter( 'jvmk_store_products_args', array( __CLASS__, 'products_args' ), 10, 2 );
		add_filter( 'woocommerce_product_tabs', array( __CLASS__, 'seller_tab' ) );
		add_action( 'woocommerce_after_single_product_summary', array( __CLASS__, 'more_from_store' ), 25 );
		add_action( 'jvmk_dashboard_overview', array( __CLASS__, 'overview' ) );
		add_action( 'jvmk_admin_overview_bottom', array( __CLASS__, 'admin_overview' ) );
		add_action( 'jvmk_admin_seller_actions', array( __CLASS__, 'feature_button' ) );
		add_action( 'admin_post_jvmk_feature', array( __CLASS__, 'handle_feature' ) );
	}

	/* ── store profile extras ──────────────────────────────────────────── */

	/**
	 * Social links, address and opening hours.
	 *
	 * @param int $uid Seller.
	 * @return array
	 */
	public static function extra( $uid ) {
		$e = get_user_meta( (int) $uid, self::EXTRA, true );
		return wp_parse_args(
			is_array( $e ) ? $e : array(),
			array(
				'website'   => '',
				'facebook'  => '',
				'instagram' => '',
				'x'         => '',
				'tiktok'    => '',
				'youtube'   => '',
				'address'   => '',
				'city'      => '',
				'hours'     => '',
				'show_phone' => 0,
			)
		);
	}

	/**
	 * Fields in Store settings.
	 *
	 * @param int $uid Seller.
	 */
	public static function store_form( $uid ) {
		$e = self::extra( $uid );
		echo '<h3>' . esc_html__( 'Where to find you', 'joyvo-marketplace' ) . '</h3><div class="jvmk-row">';
		echo '<label>' . esc_html__( 'Street address (optional)', 'joyvo-marketplace' ) . '<input type="text" name="jvmk_address" maxlength="160" value="' . esc_attr( $e['address'] ) . '" /></label>';
		echo '<label>' . esc_html__( 'City and state', 'joyvo-marketplace' ) . '<input type="text" name="jvmk_city" maxlength="80" value="' . esc_attr( $e['city'] ) . '" /></label>';
		echo '</div><label>' . esc_html__( 'Opening hours (optional)', 'joyvo-marketplace' ) . '<input type="text" name="jvmk_hours" maxlength="160" placeholder="' . esc_attr__( 'Mon-Fri 9am-5pm, Sat 10am-2pm', 'joyvo-marketplace' ) . '" value="' . esc_attr( $e['hours'] ) . '" /></label>';
		echo '<label class="jvmk-check"><input type="checkbox" name="jvmk_show_phone" value="1" ' . checked( ! empty( $e['show_phone'] ), true, false ) . ' /> ' . esc_html__( 'Show my phone number on my store page', 'joyvo-marketplace' ) . '</label>';
		echo '<h3>' . esc_html__( 'Your links', 'joyvo-marketplace' ) . '</h3><div class="jvmk-row">';
		foreach ( self::socials() as $k => $label ) {
			echo '<label>' . esc_html( $label ) . '<input type="url" name="jvmk_' . esc_attr( $k ) . '" maxlength="200" placeholder="https://" value="' . esc_attr( $e[ $k ] ) . '" /></label>';
		}
		echo '</div>';
	}

	/**
	 * Save the extras (Store settings already checked the nonce and the owner).
	 *
	 * @param int $uid Seller.
	 */
	public static function store_save( $uid ) {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified by JVMK_Dashboard::guard( 'store' ).
		$e = array(
			'address'    => sanitize_text_field( wp_unslash( $_POST['jvmk_address'] ?? '' ) ),
			'city'       => sanitize_text_field( wp_unslash( $_POST['jvmk_city'] ?? '' ) ),
			'hours'      => sanitize_text_field( wp_unslash( $_POST['jvmk_hours'] ?? '' ) ),
			'show_phone' => empty( $_POST['jvmk_show_phone'] ) ? 0 : 1,
		);
		foreach ( array_keys( self::socials() ) as $k ) {
			$e[ $k ] = esc_url_raw( wp_unslash( $_POST[ 'jvmk_' . $k ] ?? '' ), array( 'http', 'https' ) );
		}
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		update_user_meta( (int) $uid, self::EXTRA, $e );
	}

	/**
	 * Social networks.
	 *
	 * @return array
	 */
	private static function socials() {
		return array(
			'website'   => __( 'Website', 'joyvo-marketplace' ),
			'facebook'  => __( 'Facebook', 'joyvo-marketplace' ),
			'instagram' => __( 'Instagram', 'joyvo-marketplace' ),
			'x'         => __( 'X (Twitter)', 'joyvo-marketplace' ),
			'tiktok'    => __( 'TikTok', 'joyvo-marketplace' ),
			'youtube'   => __( 'YouTube', 'joyvo-marketplace' ),
		);
	}

	/**
	 * Store page: city, hours, phone and links under the store name.
	 *
	 * @param int $vendor Seller.
	 */
	public static function store_contact( $vendor ) {
		$e     = self::extra( $vendor );
		$store = JVMK_Vendor::store( $vendor );
		$bits  = array();
		if ( $e['city'] ) {
			$bits[] = '<span class="jvmk-sf-fact"><svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M21 10c0 7-9 13-9 13S3 17 3 10a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/></svg>' . esc_html( $e['city'] ) . '</span>';
		}
		if ( $e['hours'] ) {
			$bits[] = '<span class="jvmk-sf-fact"><svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/></svg>' . esc_html( $e['hours'] ) . '</span>';
		}
		if ( ! empty( $e['show_phone'] ) && $store['phone'] ) {
			$bits[] = '<a class="jvmk-sf-fact" href="tel:' . esc_attr( preg_replace( '/[^0-9+]/', '', $store['phone'] ) ) . '"><svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M22 16.9v3a2 2 0 0 1-2.2 2 19.8 19.8 0 0 1-8.6-3.1 19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.1 4.2 2 2 0 0 1 4.1 2h3a2 2 0 0 1 2 1.7c.1.9.4 1.8.7 2.7a2 2 0 0 1-.5 2.1L8 9.8a16 16 0 0 0 6 6l1.3-1.3a2 2 0 0 1 2.1-.4c.9.3 1.8.6 2.7.7a2 2 0 0 1 1.7 2z"/></svg>' . esc_html( $store['phone'] ) . '</a>';
		}
		$links = '';
		foreach ( self::socials() as $k => $label ) {
			if ( $e[ $k ] ) {
				$links .= '<a class="jvmk-social" href="' . esc_url( $e[ $k ] ) . '" target="_blank" rel="noopener nofollow">' . esc_html( $label ) . '</a>';
			}
		}
		if ( $bits || $links ) {
			echo wp_kses( '<div class="jvmk-sf-facts">' . implode( '', $bits ) . ( $links ? '<span class="jvmk-socials">' . $links . '</span>' : '' ) . '</div>', JVMK_Dashboard::kses_ui() );
		}
	}

	/* ── store page: search, categories, reviews ───────────────────────── */

	/**
	 * Search and category filter on a store's products.
	 *
	 * @param array $args   Query args.
	 * @param int   $vendor Seller.
	 * @return array
	 */
	public static function products_args( $args, $vendor ) {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- a public, read-only filter.
		$q   = isset( $_GET['sq'] ) ? sanitize_text_field( wp_unslash( $_GET['sq'] ) ) : '';
		$cat = isset( $_GET['scat'] ) ? sanitize_title( wp_unslash( $_GET['scat'] ) ) : '';
		$by  = isset( $_GET['sort'] ) ? sanitize_key( wp_unslash( $_GET['sort'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		if ( '' !== $q ) {
			$args['s'] = $q;
		}
		if ( '' !== $cat ) {
			$args['tax_query'] = array( array( 'taxonomy' => 'product_cat', 'field' => 'slug', 'terms' => $cat ) ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
		}
		if ( 'price' === $by || 'price-desc' === $by ) {
			$args['meta_key'] = '_price'; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
			$args['orderby']  = 'meta_value_num';
			$args['order']    = 'price' === $by ? 'ASC' : 'DESC';
		} elseif ( 'popular' === $by ) {
			$args['meta_key'] = 'total_sales'; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
			$args['orderby']  = 'meta_value_num';
			$args['order']    = 'DESC';
		}
		return $args;
	}

	/**
	 * The product categories a store sells in.
	 *
	 * @param int $vendor Seller.
	 * @return WP_Term[]
	 */
	public static function store_categories( $vendor ) {
		$ids = get_posts(
			array(
				'post_type'      => 'product',
				'post_status'    => 'publish',
				'author'         => (int) $vendor,
				'posts_per_page' => 300,
				'fields'         => 'ids',
			)
		);
		if ( ! $ids ) {
			return array();
		}
		$terms = wp_get_object_terms( $ids, 'product_cat' );
		return is_wp_error( $terms ) ? array() : array_values( array_filter( $terms, fn( $t ) => 'uncategorized' !== $t->slug ) );
	}

	/**
	 * The store's product reviews, newest first.
	 *
	 * @param int $vendor Seller.
	 * @param int $limit  How many.
	 * @return WP_Comment[]
	 */
	public static function store_reviews( $vendor, $limit = 20 ) {
		return get_comments(
			array(
				'post_author' => (int) $vendor,
				'post_type'   => 'product',
				'type'        => 'review',
				'status'      => 'approve',
				'number'      => $limit,
				'parent'      => 0,
			)
		);
	}

	/**
	 * Stars for a rating.
	 *
	 * @param float $avg Average.
	 * @return string
	 */
	public static function stars( $avg ) {
		$full = (int) round( (float) $avg );
		return '<span class="jvmk-stars" aria-label="' . esc_attr( sprintf( /* translators: %s: rating */ __( 'Rated %s out of 5', 'joyvo-marketplace' ), number_format_i18n( (float) $avg, 1 ) ) ) . '">' . str_repeat( '&#9733;', $full ) . '<span class="jvmk-stars-off">' . str_repeat( '&#9733;', 5 - $full ) . '</span></span>';
	}

	/* ── store directory ───────────────────────────────────────────────── */

	/**
	 * [jvmk_stores] - every active store: banner cards, search, sort, featured first.
	 *
	 * @param array $atts Shortcode attributes: per_page, featured (1 = featured only).
	 * @return string
	 */
	public static function directory( $atts = array() ) {
		$atts = shortcode_atts( array( 'per_page' => 12, 'featured' => '' ), (array) $atts, 'jvmk_stores' );
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- a public, read-only listing.
		$q    = isset( $_GET['store_q'] ) ? sanitize_text_field( wp_unslash( $_GET['store_q'] ) ) : '';
		$sort = isset( $_GET['store_sort'] ) ? sanitize_key( wp_unslash( $_GET['store_sort'] ) ) : 'popular';
		$page = isset( $_GET['store_page'] ) ? max( 1, absint( $_GET['store_page'] ) ) : 1;
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		$ids = get_users(
			array(
				'role'       => JVMK_ROLE,
				'meta_key'   => 'jvmk_status', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value' => 'active', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
				'fields'     => 'ID',
				'number'     => 500,
			)
		);
		$rows = array();
		foreach ( $ids as $id ) {
			$id   = (int) $id;
			$name = JVMK_Vendor::store_name( $id );
			$e    = self::extra( $id );
			if ( '' !== $q && false === stripos( $name . ' ' . $e['city'], $q ) ) {
				continue;
			}
			$feat = (bool) get_user_meta( $id, 'jvmk_featured', true );
			if ( '1' === (string) $atts['featured'] && ! $feat ) {
				continue;
			}
			$rows[] = array(
				'id'       => $id,
				'name'     => $name,
				'featured' => $feat,
				'rating'   => JVMK_More::store_rating( $id ),
				'products' => (int) count_user_posts( $id, 'product', true ),
				'sales'    => count( (array) JVMK_Ledger::rows( $id ) ),
				'since'    => (string) get_userdata( $id )->user_registered,
				'city'     => $e['city'],
			);
		}
		usort(
			$rows,
			function ( $a, $b ) use ( $sort ) {
				if ( $a['featured'] !== $b['featured'] ) {
					return $a['featured'] ? -1 : 1;
				}
				if ( 'newest' === $sort ) {
					return strcmp( $b['since'], $a['since'] );
				}
				if ( 'rating' === $sort ) {
					return $b['rating']['avg'] <=> $a['rating']['avg'];
				}
				if ( 'name' === $sort ) {
					return strcasecmp( $a['name'], $b['name'] );
				}
				return $b['sales'] <=> $a['sales'];
			}
		);
		$per   = max( 1, min( 48, (int) $atts['per_page'] ) );
		$pages = max( 1, (int) ceil( count( $rows ) / $per ) );
		$rows  = array_slice( $rows, ( $page - 1 ) * $per, $per );
		$html  = '<div class="jvmk-dir"><form class="jvmk-dir-bar" method="get"><input type="search" name="store_q" value="' . esc_attr( $q ) . '" placeholder="' . esc_attr__( 'Search stores by name or city', 'joyvo-marketplace' ) . '" /><select name="store_sort" onchange="this.form.submit()">';
		foreach ( array(
			'popular' => __( 'Most popular', 'joyvo-marketplace' ),
			'rating'  => __( 'Top rated', 'joyvo-marketplace' ),
			'newest'  => __( 'Newest', 'joyvo-marketplace' ),
			'name'    => __( 'A to Z', 'joyvo-marketplace' ),
		) as $k => $label ) {
			$html .= '<option value="' . esc_attr( $k ) . '"' . selected( $sort, $k, false ) . '>' . esc_html( $label ) . '</option>';
		}
		$html .= '</select><button type="submit" class="jvmk-btn">' . esc_html__( 'Search', 'joyvo-marketplace' ) . '</button></form>';
		if ( ! $rows ) {
			return $html . '<p class="jvmk-empty">' . esc_html__( 'No stores match that yet.', 'joyvo-marketplace' ) . '</p></div>';
		}
		$html .= '<div class="jvmk-dir-grid">';
		foreach ( $rows as $r ) {
			$s      = JVMK_Vendor::store( $r['id'] );
			$banner = $s['banner'] ? wp_get_attachment_image( $s['banner'], 'medium_large', false, array( 'alt' => '' ) ) : '';
			$logo   = $s['logo'] ? wp_get_attachment_image( $s['logo'], 'thumbnail', false, array( 'class' => 'jvmk-dir-logo', 'alt' => '' ) ) : '<span class="jvmk-dir-logo jvmk-initial">' . esc_html( mb_substr( $r['name'], 0, 1 ) ) . '</span>';
			$html  .= '<a class="jvmk-dir-card" href="' . esc_url( JVMK_Vendor::store_url( $r['id'] ) ) . '"><span class="jvmk-dir-banner">' . $banner . ( $r['featured'] ? '<em class="jvmk-dir-flag">' . esc_html__( 'Featured', 'joyvo-marketplace' ) . '</em>' : '' ) . '</span>';
			$html  .= '<span class="jvmk-dir-body">' . $logo . '<strong class="jvmk-dir-name">' . esc_html( $r['name'] ) . ( get_user_meta( $r['id'], 'jvmk_verified', true ) ? ' <span class="jvmk-tick" title="' . esc_attr__( 'Verified seller', 'joyvo-marketplace' ) . '">&#10003;</span>' : '' ) . '</strong>';
			$html  .= '<span class="jvmk-dir-meta">' . ( $r['rating']['count'] ? self::stars( $r['rating']['avg'] ) . ' <span>(' . (int) $r['rating']['count'] . ')</span>' : '<span>' . esc_html__( 'New store', 'joyvo-marketplace' ) . '</span>' ) . '</span>';
			/* translators: %d: products */
			$html .= '<span class="jvmk-dir-meta">' . esc_html( sprintf( _n( '%d product', '%d products', $r['products'], 'joyvo-marketplace' ), $r['products'] ) ) . ( $r['city'] ? ' &middot; ' . esc_html( $r['city'] ) : '' ) . '</span>';
			$html .= '<span class="jvmk-dir-go">' . esc_html__( 'Visit store', 'joyvo-marketplace' ) . ' &rarr;</span></span></a>';
		}
		$html .= '</div>';
		if ( $pages > 1 ) {
			$html .= '<nav class="jvmk-pages">' . paginate_links(
				array(
					'base'    => add_query_arg( 'store_page', '%#%' ),
					'format'  => '',
					'current' => $page,
					'total'   => $pages,
				)
			) . '</nav>';
		}
		return $html . '</div>';
	}

	/* ── product page ──────────────────────────────────────────────────── */

	/**
	 * A "Seller" tab on a marketplace product.
	 *
	 * @param array $tabs Tabs.
	 * @return array
	 */
	public static function seller_tab( $tabs ) {
		$vendor = self::product_vendor();
		if ( $vendor ) {
			$tabs['jvmk_seller'] = array(
				'title'    => __( 'Seller', 'joyvo-marketplace' ),
				'priority' => 40,
				'callback' => array( __CLASS__, 'seller_tab_body' ),
			);
		}
		return $tabs;
	}

	/**
	 * The seller tab.
	 */
	public static function seller_tab_body() {
		$vendor = self::product_vendor();
		if ( ! $vendor ) {
			return;
		}
		$s = JVMK_Vendor::store( $vendor );
		$r = JVMK_More::store_rating( $vendor );
		$e = self::extra( $vendor );
		echo '<div class="jvmk-seller-card">';
		echo wp_kses( $s['logo'] ? wp_get_attachment_image( $s['logo'], 'thumbnail', false, array( 'class' => 'jvmk-store-logo', 'alt' => '' ) ) : '<span class="jvmk-store-logo jvmk-initial">' . esc_html( mb_substr( JVMK_Vendor::store_name( $vendor ), 0, 1 ) ) . '</span>', JVMK_Dashboard::kses_ui() );
		echo '<div><strong>' . esc_html( JVMK_Vendor::store_name( $vendor ) ) . '</strong>';
		echo wp_kses( '<p class="jvmk-muted">' . ( $r['count'] ? self::stars( $r['avg'] ) . ' ' . esc_html( sprintf( /* translators: %d: reviews */ _n( '%d review', '%d reviews', $r['count'], 'joyvo-marketplace' ), $r['count'] ) ) : esc_html__( 'New store', 'joyvo-marketplace' ) ) . ( $e['city'] ? ' &middot; ' . esc_html( $e['city'] ) : '' ) . '</p>', JVMK_Dashboard::kses_ui() );
		if ( $s['about'] ) {
			echo '<p>' . esc_html( wp_trim_words( wp_strip_all_tags( $s['about'] ), 40 ) ) . '</p>';
		}
		echo '<a class="jvmk-btn" href="' . esc_url( JVMK_Vendor::store_url( $vendor ) ) . '">' . esc_html__( 'Visit store', 'joyvo-marketplace' ) . '</a></div></div>';
	}

	/**
	 * "More from this store" under a marketplace product.
	 */
	public static function more_from_store() {
		$vendor = self::product_vendor();
		if ( ! $vendor ) {
			return;
		}
		$q = new WP_Query(
			array(
				'post_type'      => 'product',
				'post_status'    => 'publish',
				'author'         => $vendor,
				'posts_per_page' => 4,
				'post__not_in'   => array( get_the_ID() ), // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in -- leaves out the one product being viewed from a short related list
				'orderby'        => 'rand',
				'no_found_rows'  => true,
			)
		);
		if ( ! $q->have_posts() ) {
			return;
		}
		/* translators: %s: store name */
		echo '<section class="jvmk-sf jvmk-more"><h2 class="jvmk-sf-h2">' . esc_html( sprintf( __( 'More from %s', 'joyvo-marketplace' ), JVMK_Vendor::store_name( $vendor ) ) ) . '</h2><ul class="jvmk-sf-grid">';
		while ( $q->have_posts() ) {
			$q->the_post();
			$p = wc_get_product( get_the_ID() );
			if ( $p ) {
				echo wp_kses( '<li class="jvmk-sf-card"><a href="' . esc_url( get_permalink() ) . '"><span class="jvmk-sf-img">' . $p->get_image( 'woocommerce_thumbnail' ) . '</span><span class="jvmk-sf-name">' . esc_html( $p->get_name() ) . '</span><span class="jvmk-sf-price">' . wp_kses_post( $p->get_price_html() ) . '</span></a></li>', JVMK_Dashboard::kses_ui() );
			}
		}
		wp_reset_postdata();
		echo '</ul></section>';
	}

	/**
	 * The seller of the product being shown, 0 for the site's own products.
	 *
	 * @return int
	 */
	private static function product_vendor() {
		$id = get_the_ID();
		if ( ! $id || 'product' !== get_post_type( $id ) ) {
			return 0;
		}
		$author = (int) get_post_field( 'post_author', $id );
		return JVMK_Vendor::is_vendor( $author ) ? $author : 0;
	}

	/* ── seller overview and reports ───────────────────────────────────── */

	/**
	 * Sales in a period, by day / week / month.
	 *
	 * @param int $uid  Seller (0 = everyone).
	 * @param int $days Days back.
	 * @return array { buckets: label => gross, rows, gross, net, commission, orders }
	 */
	public static function period( $uid, $days ) {
		$rows    = JVMK_Ledger::rows( $uid, gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS ) );
		$fmt     = $days > 120 ? 'Y-m' : ( $days > 31 ? 'o-\WW' : 'Y-m-d' );
		$step    = $days > 120 ? 28 : ( $days > 31 ? 7 : 1 );
		$buckets = array();
		for ( $i = $days - 1; $i >= 0; $i -= $step ) {
			$buckets[ gmdate( $fmt, time() - $i * DAY_IN_SECONDS ) ] = 0.0;
		}
		$buckets[ gmdate( $fmt ) ] = $buckets[ gmdate( $fmt ) ] ?? 0.0;
		$out = array( 'gross' => 0.0, 'net' => 0.0, 'commission' => 0.0, 'orders' => array() );
		foreach ( $rows as $r ) {
			$k = gmdate( $fmt, strtotime( $r['created_at'] . ' UTC' ) );
			if ( isset( $buckets[ $k ] ) ) {
				$buckets[ $k ] += (float) $r['gross'];
			}
			$out['gross']                          += (float) $r['gross'];
			$out['net']                            += (float) $r['net'];
			$out['commission']                     += (float) $r['commission'];
			$out['orders'][ (int) $r['order_id'] ] = 1;
		}
		$out['orders']  = count( $out['orders'] );
		$out['buckets'] = $buckets;
		$out['rows']    = $rows;
		return $out;
	}

	/**
	 * A bar chart.
	 *
	 * @param array $buckets label => value.
	 * @return string
	 */
	public static function chart( $buckets ) {
		$max  = max( 1, max( $buckets ? $buckets : array( 0 ) ) );
		$html = '<div class="jvmk-bars">';
		foreach ( $buckets as $label => $v ) {
			$html .= '<span style="height:' . esc_attr( (string) max( 3, (int) round( 100 * $v / $max ) ) ) . '%" title="' . esc_attr( $label . ': ' . wp_strip_all_tags( wc_price( $v ) ) ) . '"></span>';
		}
		return $html . '</div>';
	}

	/**
	 * Best sellers from ledger rows.
	 *
	 * @param array $rows  Ledger rows.
	 * @param int   $limit How many.
	 * @return array product_id => [ name, qty, gross ]
	 */
	public static function top_products( $rows, $limit = 5 ) {
		$top = array();
		foreach ( $rows as $r ) {
			$item = WC_Order_Factory::get_order_item( (int) $r['item_id'] );
			if ( ! $item || ! is_callable( array( $item, 'get_product_id' ) ) ) {
				continue;
			}
			$pid = (int) $item->get_product_id();
			if ( ! isset( $top[ $pid ] ) ) {
				$top[ $pid ] = array( 'name' => $item->get_name(), 'qty' => 0, 'gross' => 0.0 );
			}
			$top[ $pid ]['qty']   += (int) $item->get_quantity();
			$top[ $pid ]['gross'] += (float) $r['gross'];
		}
		uasort( $top, fn( $a, $b ) => $b['gross'] <=> $a['gross'] );
		return array_slice( $top, 0, $limit, true );
	}

	/**
	 * Under the seller's stat cards: chart, profile meter, top products, recent orders.
	 *
	 * @param int $uid Seller.
	 */
	public static function overview( $uid ) {
		$p = self::period( $uid, 30 );
		echo wp_kses( '<div class="jvmk-ov-grid"><section class="jvmk-box jvmk-ov-chart"><header><h3>' . esc_html__( 'Sales, last 30 days', 'joyvo-marketplace' ) . '</h3><a href="' . esc_url( JVMK_Dashboard::url( 'reports' ) ) . '">' . esc_html__( 'Full report', 'joyvo-marketplace' ) . ' &rarr;</a></header>' . self::chart( $p['buckets'] ) . '</section>', JVMK_Dashboard::kses_ui() );
		self::profile_meter( $uid );
		echo '</div><div class="jvmk-ov-grid">';
		echo '<section class="jvmk-box"><header><h3>' . esc_html__( 'Top products', 'joyvo-marketplace' ) . '</h3></header>';
		$top = self::top_products( $p['rows'] );
		if ( ! $top ) {
			echo '<p class="jvmk-muted">' . esc_html__( 'Your best sellers show here after your first sales.', 'joyvo-marketplace' ) . '</p>';
		}
		echo '<ol class="jvmk-rank">';
		foreach ( $top as $pid => $t ) {
			$thumb = get_the_post_thumbnail( $pid, array( 48, 48 ) );
			/* translators: %d: units sold */
			echo wp_kses( '<li>' . ( $thumb ? $thumb : '<span class="jvmk-rank-ph"></span>' ) . '<span><strong>' . esc_html( $t['name'] ) . '</strong><small>' . esc_html( sprintf( _n( '%d sold', '%d sold', $t['qty'], 'joyvo-marketplace' ), $t['qty'] ) ) . '</small></span><b>' . wp_kses_post( wc_price( $t['gross'] ) ) . '</b></li>', JVMK_Dashboard::kses_ui() );
		}
		echo '</ol></section><section class="jvmk-box"><header><h3>' . esc_html__( 'Recent orders', 'joyvo-marketplace' ) . '</h3><a href="' . esc_url( JVMK_Dashboard::url( 'orders' ) ) . '">' . esc_html__( 'All orders', 'joyvo-marketplace' ) . ' &rarr;</a></header>';
		$seen = array();
		echo '<ul class="jvmk-recent">';
		foreach ( JVMK_Ledger::rows( $uid ) as $r ) {
			$oid = (int) $r['order_id'];
			if ( isset( $seen[ $oid ] ) ) {
				$seen[ $oid ]['gross'] += (float) $r['gross'];
				continue;
			}
			if ( count( $seen ) >= 5 ) {
				break;
			}
			$seen[ $oid ] = array( 'gross' => (float) $r['gross'], 'order' => wc_get_order( $oid ) );
		}
		foreach ( $seen as $oid => $o ) {
			$order = $o['order'];
			$who   = $order ? trim( $order->get_shipping_first_name() . ' ' . $order->get_shipping_last_name() ) : '';
			$st    = $order ? $order->get_status() : '';
			echo '<li><span><strong>#' . esc_html( (string) $oid ) . '</strong><small>' . esc_html( $who ) . ( $order ? ' &middot; ' . esc_html( wc_format_datetime( $order->get_date_created() ) ) : '' ) . '</small></span><em class="jvmk-st jvmk-st-' . esc_attr( $st ) . '">' . esc_html( $st ? wc_get_order_status_name( $st ) : '' ) . '</em><b>' . wp_kses_post( wc_price( $o['gross'] ) ) . '</b></li>';
		}
		if ( ! $seen ) {
			echo '<li class="jvmk-muted">' . esc_html__( 'No orders yet - share your store link to get your first one.', 'joyvo-marketplace' ) . '</li>';
		}
		echo '</ul></section></div>';
	}

	/**
	 * How complete the store profile is, with what is left.
	 *
	 * @param int $uid Seller.
	 */
	private static function profile_meter( $uid ) {
		$s     = JVMK_Vendor::store( $uid );
		$e     = self::extra( $uid );
		$links = array_filter( array_intersect_key( $e, self::socials() ) );
		$items = array(
			array( (bool) $s['logo'], __( 'Add your logo', 'joyvo-marketplace' ) ),
			array( (bool) $s['banner'], __( 'Add a banner', 'joyvo-marketplace' ) ),
			array( '' !== trim( wp_strip_all_tags( $s['about'] ) ), __( 'Tell buyers about your store', 'joyvo-marketplace' ) ),
			array( '' !== trim( wp_strip_all_tags( $s['policies'] ) ), __( 'Write your shipping and return policies', 'joyvo-marketplace' ) ),
			array( '' !== trim( $e['city'] ), __( 'Say where you are', 'joyvo-marketplace' ) ),
			array( (bool) $links, __( 'Link your website or social pages', 'joyvo-marketplace' ) ),
			array( '' !== trim( $s['payout']['details'] ), __( 'Add how you get paid', 'joyvo-marketplace' ) ),
			array( count_user_posts( $uid, 'product', true ) > 0, __( 'List your first product', 'joyvo-marketplace' ) ),
		);
		$done = count( array_filter( array_column( $items, 0 ) ) );
		$pct  = (int) round( 100 * $done / count( $items ) );
		/* translators: %d: percent */
		echo '<section class="jvmk-box jvmk-meter"><header><h3>' . esc_html( sprintf( __( 'Store profile %d%% complete', 'joyvo-marketplace' ), $pct ) ) . '</h3></header><div class="jvmk-meter-bar"><span style="width:' . esc_attr( (string) $pct ) . '%"></span></div><ul>';
		foreach ( $items as $it ) {
			echo '<li class="' . ( $it[0] ? 'is-done' : '' ) . '">' . ( $it[0] ? '&#10003; ' : '' ) . esc_html( $it[1] ) . '</li>';
		}
		echo '</ul>' . ( $pct < 100 ? '<a class="jvmk-btn jvmk-btn-ghost" href="' . esc_url( JVMK_Dashboard::url( 'store' ) ) . '">' . esc_html__( 'Finish my profile', 'joyvo-marketplace' ) . '</a>' : '' ) . '</section>';
	}

	/**
	 * Reports tab: sales, commission and best sellers for a period.
	 *
	 * @param int $uid Seller.
	 */
	public static function tab_reports( $uid ) {
		$range = isset( $_GET['range'] ) ? absint( $_GET['range'] ) : 30; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$ranges = (array) apply_filters( 'jvmk_seller_report_ranges', array(   // Pro adds 90 days and 12 months
			7  => __( '7 days', 'joyvo-marketplace' ),
			30 => __( '30 days', 'joyvo-marketplace' ),
		) );
		$range  = isset( $ranges[ $range ] ) ? $range : 30;
		$p      = self::period( $uid, $range );
		echo '<nav class="jvmk-seg">';
		foreach ( $ranges as $d => $label ) {
			echo '<a class="' . ( $d === $range ? 'is-on' : '' ) . '" href="' . esc_url( JVMK_Dashboard::url( 'reports', array( 'range' => $d ) ) ) . '">' . esc_html( $label ) . '</a>';
		}
		echo '</nav><div class="jvmk-cards">';
		foreach ( array(
			array( __( 'Sales', 'joyvo-marketplace' ), wc_price( $p['gross'] ), 'a' ),
			array( __( 'Your earnings', 'joyvo-marketplace' ), wc_price( $p['net'] ), 'g' ),
			array( __( 'Orders', 'joyvo-marketplace' ), esc_html( (string) $p['orders'] ), 'b' ),
			array( __( 'Average order', 'joyvo-marketplace' ), wc_price( $p['orders'] ? $p['gross'] / $p['orders'] : 0 ), 'o' ),
		) as $c ) {
			echo '<div class="jvmk-stat jvmk-tone-' . esc_attr( $c[2] ) . '"><span>' . esc_html( $c[0] ) . '</span><strong>' . wp_kses_post( $c[1] ) . '</strong></div>';
		}
		echo wp_kses( '</div><section class="jvmk-box"><header><h3>' . esc_html__( 'Sales over time', 'joyvo-marketplace' ) . '</h3></header>' . self::chart( $p['buckets'] ) . '</section>', JVMK_Dashboard::kses_ui() );
		echo '<section class="jvmk-box"><header><h3>' . esc_html__( 'Best sellers', 'joyvo-marketplace' ) . '</h3></header><table class="jvmk-table"><thead><tr><th>' . esc_html__( 'Product', 'joyvo-marketplace' ) . '</th><th>' . esc_html__( 'Sold', 'joyvo-marketplace' ) . '</th><th>' . esc_html__( 'Sales', 'joyvo-marketplace' ) . '</th></tr></thead><tbody>';
		$top = self::top_products( $p['rows'], 10 );
		foreach ( $top as $t ) {
			echo '<tr><td>' . esc_html( $t['name'] ) . '</td><td>' . esc_html( (string) $t['qty'] ) . '</td><td>' . wp_kses_post( wc_price( $t['gross'] ) ) . '</td></tr>';
		}
		if ( ! $top ) {
			echo '<tr><td colspan="3" class="jvmk-muted">' . esc_html__( 'No sales in this period.', 'joyvo-marketplace' ) . '</td></tr>';
		}
		echo '</tbody></table></section>';
	}

	/* ── emails ────────────────────────────────────────────────────────── */

	/**
	 * Send a plain email.
	 *
	 * @param string $to      Address.
	 * @param string $subject Subject.
	 * @param string $body    Body.
	 */
	private static function mail( $to, $subject, $body ) {
		if ( is_email( $to ) ) {
			wp_mail( $to, '[' . wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) . '] ' . $subject, $body );
		}
	}

	/**
	 * Each seller hears about their part of a new paid order.
	 *
	 * @param int   $order_id Order.
	 * @param int[] $vendors  Sellers on it.
	 */
	public static function email_new_order( $order_id, $vendors ) {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return;
		}
		foreach ( (array) $vendors as $v ) {
			$lines = array();
			foreach ( $order->get_items() as $item ) {
				if ( (int) $item->get_meta( '_jvmk_vendor' ) === (int) $v ) {
					$lines[] = '- ' . $item->get_name() . ' x ' . $item->get_quantity();
				}
			}
			$u = get_userdata( (int) $v );
			if ( $u && $lines ) {
				/* translators: %s: order number */
				self::mail( $u->user_email, sprintf( __( 'New order #%s', 'joyvo-marketplace' ), $order->get_order_number() ), implode( "\n", $lines ) . "\n\n" . __( 'Ship it from your seller dashboard:', 'joyvo-marketplace' ) . ' ' . JVMK_Dashboard::url( 'orders' ) );
			}
		}
	}

	/**
	 * The admin hears about a withdrawal request.
	 *
	 * @param int   $id     Withdrawal.
	 * @param int   $vendor Seller.
	 * @param float $amount Amount.
	 */
	public static function email_withdrawal_requested( $id, $vendor, $amount ) {
		/* translators: 1: store, 2: amount */
		self::mail( get_option( 'admin_email' ), sprintf( __( '%1$s asked to withdraw %2$s', 'joyvo-marketplace' ), JVMK_Vendor::store_name( $vendor ), wp_strip_all_tags( wc_price( $amount ) ) ), __( 'Review it in Marketplace > Withdrawals:', 'joyvo-marketplace' ) . ' ' . admin_url( 'admin.php?page=jvmk-withdrawals' ) );
	}

	/**
	 * The seller hears what happened to their withdrawal.
	 *
	 * @param int $id     Withdrawal.
	 * @param int $vendor Seller.
	 */
	public static function email_withdrawal_decided( $id, $vendor ) {
		$u = get_userdata( (int) $vendor );
		if ( ! $u ) {
			return;
		}
		$what = array(
			'jvmk_withdrawal_approved' => __( 'Your withdrawal was approved - payment is on its way.', 'joyvo-marketplace' ),
			'jvmk_withdrawal_paid'     => __( 'Your withdrawal has been paid.', 'joyvo-marketplace' ),
			'jvmk_withdrawal_rejected' => __( 'Your withdrawal was not approved. See the note in your seller dashboard.', 'joyvo-marketplace' ),
		);
		$msg = $what[ current_action() ] ?? '';
		if ( $msg ) {
			self::mail( $u->user_email, __( 'An update on your withdrawal', 'joyvo-marketplace' ), $msg . "\n\n" . JVMK_Dashboard::url( 'earnings' ) );
		}
	}

	/**
	 * The admin hears about a new seller waiting for approval.
	 *
	 * @param int $uid Seller.
	 */
	public static function email_new_seller( $uid ) {
		if ( 'pending' === JVMK_Vendor::status( $uid ) ) {
			/* translators: %s: store */
			self::mail( get_option( 'admin_email' ), sprintf( __( 'New seller waiting for approval: %s', 'joyvo-marketplace' ), JVMK_Vendor::store_name( $uid ) ), admin_url( 'admin.php?page=jvmk-sellers&status=pending' ) );
		}
	}

	/**
	 * The seller hears when their store goes live.
	 *
	 * @param int    $uid    Seller.
	 * @param string $status New status.
	 * @param string $old    Old status.
	 */
	public static function email_seller_status( $uid, $status, $old ) {
		$u = get_userdata( (int) $uid );
		if ( $u && 'active' === $status && 'pending' === $old ) {
			/* translators: %s: store */
			self::mail( $u->user_email, sprintf( __( 'Your store %s is live', 'joyvo-marketplace' ), JVMK_Vendor::store_name( $uid ) ), __( 'Add your products from your seller dashboard:', 'joyvo-marketplace' ) . ' ' . JVMK_Dashboard::url( 'products' ) );
		}
	}

	/* ── admin ─────────────────────────────────────────────────────────── */

	/**
	 * Admin overview: to-do list, top sellers, recent orders.
	 */
	public static function admin_overview() {
		$p    = self::period( 0, 30 );
		$todo = array(
			array( count( get_users( array( 'role' => JVMK_ROLE, 'meta_key' => 'jvmk_status', 'meta_value' => 'pending', 'fields' => 'ID' ) ) ), __( 'sellers waiting for approval', 'joyvo-marketplace' ), 'admin.php?page=jvmk-sellers&status=pending' ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			array( count( JVMK_Ledger::withdrawals( 0, 'pending' ) ), __( 'withdrawals to review', 'joyvo-marketplace' ), 'admin.php?page=jvmk-withdrawals' ),
			array( (int) ( new WP_Query( array( 'post_type' => 'product', 'post_status' => 'pending', 'posts_per_page' => 1, 'fields' => 'ids' ) ) )->found_posts, __( 'products waiting for review', 'joyvo-marketplace' ), 'edit.php?post_status=pending&post_type=product' ),
		);
		echo '<div class="jvmk-adm-grid"><div class="jvmk-adm-box"><h2>' . esc_html__( 'Needs your attention', 'joyvo-marketplace' ) . '</h2><ul class="jvmk-todo">';
		foreach ( $todo as $t ) {
			echo '<li class="' . ( $t[0] ? 'is-due' : '' ) . '"><a href="' . esc_url( admin_url( $t[2] ) ) . '"><b>' . esc_html( (string) $t[0] ) . '</b> ' . esc_html( $t[1] ) . '</a></li>';
		}
		echo '</ul></div><div class="jvmk-adm-box"><h2>' . esc_html__( 'Top sellers, last 30 days', 'joyvo-marketplace' ) . '</h2><table class="widefat striped"><thead><tr><th>' . esc_html__( 'Store', 'joyvo-marketplace' ) . '</th><th>' . esc_html__( 'Orders', 'joyvo-marketplace' ) . '</th><th>' . esc_html__( 'Sales', 'joyvo-marketplace' ) . '</th><th>' . esc_html__( 'Your commission', 'joyvo-marketplace' ) . '</th></tr></thead><tbody>';
		$by = array();
		foreach ( $p['rows'] as $r ) {
			$v = (int) $r['vendor_id'];
			if ( ! isset( $by[ $v ] ) ) {
				$by[ $v ] = array( 'orders' => array(), 'gross' => 0.0, 'commission' => 0.0 );
			}
			$by[ $v ]['orders'][ (int) $r['order_id'] ] = 1;
			$by[ $v ]['gross']                         += (float) $r['gross'];
			$by[ $v ]['commission']                    += (float) $r['commission'];
		}
		uasort( $by, fn( $a, $b ) => $b['gross'] <=> $a['gross'] );
		foreach ( array_slice( $by, 0, 6, true ) as $v => $t ) {
			echo '<tr><td><strong>' . esc_html( JVMK_Vendor::store_name( $v ) ) . '</strong></td><td>' . esc_html( (string) count( $t['orders'] ) ) . '</td><td>' . wp_kses_post( wc_price( $t['gross'] ) ) . '</td><td>' . wp_kses_post( wc_price( $t['commission'] ) ) . '</td></tr>';
		}
		if ( ! $by ) {
			echo '<tr><td colspan="4">' . esc_html__( 'No sales yet.', 'joyvo-marketplace' ) . '</td></tr>';
		}
		echo '</tbody></table></div></div><div class="jvmk-adm-box"><h2>' . esc_html__( 'Recent marketplace orders', 'joyvo-marketplace' ) . '</h2><table class="widefat striped"><thead><tr><th>' . esc_html__( 'Order', 'joyvo-marketplace' ) . '</th><th>' . esc_html__( 'Store', 'joyvo-marketplace' ) . '</th><th>' . esc_html__( 'Sale', 'joyvo-marketplace' ) . '</th><th>' . esc_html__( 'Commission', 'joyvo-marketplace' ) . '</th><th>' . esc_html__( 'Money', 'joyvo-marketplace' ) . '</th><th>' . esc_html__( 'Date', 'joyvo-marketplace' ) . '</th></tr></thead><tbody>';
		foreach ( array_slice( $p['rows'], 0, 8 ) as $r ) {
			echo '<tr><td><a href="' . esc_url( admin_url( 'post.php?post=' . (int) $r['order_id'] . '&action=edit' ) ) . '">#' . esc_html( (string) $r['order_id'] ) . '</a></td><td>' . esc_html( JVMK_Vendor::store_name( (int) $r['vendor_id'] ) ) . '</td><td>' . wp_kses_post( wc_price( $r['gross'] ) ) . '</td><td>' . wp_kses_post( wc_price( $r['commission'] ) ) . '</td><td>' . esc_html( ucfirst( $r['status'] ) ) . '</td><td>' . esc_html( mysql2date( get_option( 'date_format' ), $r['created_at'] ) ) . '</td></tr>';
		}
		echo '</tbody></table></div>';
	}

	/**
	 * Feature / unfeature a store (Sellers screen).
	 *
	 * @param int $id Seller.
	 */
	public static function feature_button( $id ) {
		$on = (bool) get_user_meta( $id, 'jvmk_featured', true );
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="jvmk-inline">';
		wp_nonce_field( 'jvmk_feature' );
		echo '<input type="hidden" name="action" value="jvmk_feature" /><input type="hidden" name="vendor" value="' . esc_attr( (string) $id ) . '" /><button class="button">' . ( $on ? '&#9733; ' . esc_html__( 'Featured', 'joyvo-marketplace' ) : esc_html__( 'Feature', 'joyvo-marketplace' ) ) . '</button></form> ';
	}

	/**
	 * Toggle featured.
	 */
	public static function handle_feature() {
		if ( ! current_user_can( 'manage_woocommerce' ) || ! check_admin_referer( 'jvmk_feature' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'joyvo-marketplace' ) );
		}
		$id = absint( $_POST['vendor'] ?? 0 );
		if ( $id && JVMK_Vendor::is_vendor( $id ) ) {
			if ( get_user_meta( $id, 'jvmk_featured', true ) ) {
				delete_user_meta( $id, 'jvmk_featured' );
			} else {
				update_user_meta( $id, 'jvmk_featured', 1 );
			}
		}
		wp_safe_redirect( admin_url( 'admin.php?page=jvmk-sellers' ) );
		exit;
	}
}

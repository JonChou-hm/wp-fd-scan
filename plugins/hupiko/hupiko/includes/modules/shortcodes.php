<?php
defined( 'ABSPATH' ) || exit;

class Hupiko_Shortcodes {

	public static function init() {
		self::register_shortcode( 'hupiko-year', 'year' );
		self::register_shortcode( 'hupiko-productcount', 'product_count' );
		self::register_shortcode( 'hupiko-reviewcount', 'review_count' );
		self::register_shortcode( 'hupiko-categories', 'cat_hierarchy' );
		self::register_shortcode( 'hupiko-reviews', 'woo_reviews' );
		self::register_shortcode( 'hupiko-whatsapporder', 'whatsapp_button' );
		self::register_shortcode( 'hupiko-orderbutton', 'place_order_button' );

		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ), 99999 );
	}

	public static function register_styles() {
		if ( ! wp_style_is( 'hupiko-whatsapp-button', 'registered' ) ) {
			wp_register_style( 'hupiko-whatsapp-button', HUPIKO_URL . 'assets/whatsapp-button.css', array(), HUPIKO_VERSION );
		}
		if ( ! wp_style_is( 'hupiko-reviews', 'registered' ) ) {
			wp_register_style( 'hupiko-reviews', HUPIKO_URL . 'assets/reviews.css', array(), HUPIKO_VERSION );
		}
	}

	public static function enqueue_assets() {
		self::register_styles();
		if ( '' !== preg_replace( '/[^0-9]/', '', (string) get_option( 'hupiko_general_whatsapp_phone', '' ) ) ) {
			wp_enqueue_style( 'hupiko-whatsapp-button' );
		}
		$post = is_singular() ? get_post() : null;
		if ( ( $post && has_shortcode( (string) $post->post_content, 'hupiko-reviews' ) )
			|| ( is_page() && (int) get_queried_object_id() === absint( get_option( 'hupiko_reviews_page_id', 0 ) ) ) ) {
			wp_enqueue_style( 'hupiko-reviews' );
		}
	}

	public static function register_shortcode( $tag, $method ) {
		if ( ! shortcode_exists( $tag ) ) {
			add_shortcode( $tag, array( __CLASS__, $method ) );
		}
	}

	public static function year() {
		if ( is_admin() || wp_doing_ajax() || wp_is_json_request() ) {
			return esc_html( date_i18n( 'Y' ) );
		}
		static $hooked = false;
		if ( ! $hooked ) {
			$hooked = true;
			add_action( 'wp_footer', array( __CLASS__, 'print_year_refresh' ), 90 );
		}
		return '<span data-hupiko-year>' . esc_html( date_i18n( 'Y' ) ) . '</span>';
	}

	public static function print_year_refresh() {
		wp_print_inline_script_tag( '(function(){var y=String(new Date().getFullYear());document.querySelectorAll("[data-hupiko-year]").forEach(function(el){if(el.textContent!==y){el.textContent=y;}});})();' );
	}

	public static function product_count() {
		return esc_html( (string) (int) wp_count_posts( 'product' )->publish );
	}

	public static function review_count() {
		return esc_html( (string) (int) get_comments( array(
			'status'      => 'approve',
			'post_type'   => 'product',
			'post_status' => 'publish',

			'meta_key'    => 'rating',
			'count'       => true,
		) ) );
	}

	public static function cat_hierarchy() {
		if ( ! function_exists( 'is_product' ) || ! is_product() ) {
			return '';
		}

		$terms = wp_get_post_terms( get_the_ID(), 'product_cat' );
		if ( empty( $terms ) || is_wp_error( $terms ) ) {
			return '';
		}

		$deepest_term = null;
		$max_depth    = -1;

		foreach ( $terms as $term ) {
			$depth = count( get_ancestors( $term->term_id, 'product_cat', 'taxonomy' ) );
			if ( $depth > $max_depth ) {
				$max_depth    = $depth;
				$deepest_term = $term;
			}
		}

		if ( ! $deepest_term ) {
			return '';
		}

		$names = array();
		foreach ( array_reverse( get_ancestors( $deepest_term->term_id, 'product_cat', 'taxonomy' ) ) as $ancestor_id ) {
			$ancestor = get_term( $ancestor_id, 'product_cat' );
			if ( $ancestor && ! is_wp_error( $ancestor ) ) {
				$names[] = '"' . $ancestor->name . '"';
			}
		}
		$names[] = '"' . $deepest_term->name . '"';

		return esc_html( implode( ' ', $names ) );
	}

	public static function render_whatsapp_button( $product_name = '', $label = '' ) {
		$phone = preg_replace( '/[^0-9]/', '', (string) get_option( 'hupiko_general_whatsapp_phone', '' ) );
		if ( ! $phone ) {
			return '';
		}

		$template = get_option( 'hupiko_general_whatsapp_msg', 'Merhaba, *{urun}* sipariş vermek istiyorum.' );
		$message  = str_replace( '{urun}', $product_name, $template );
		$url      = 'https://wa.me/' . $phone . '?text=' . rawurlencode( $message );

		$classes = apply_filters( 'hupiko_whatsapp_button_class', 'button hupiko-whatsapp-btn' );

		$icon = Hupiko_Whatsapp::icon_svg( 18, 'fill:currentColor;vertical-align:-4px;margin-right:8px;' );

		$label = '' !== trim( (string) $label )
			? $label
			: get_option( 'hupiko_general_whatsapp_label', 'WhatsApp ile Sipariş Ver' );

		self::register_styles();
		wp_enqueue_style( 'hupiko-whatsapp-button' );

		return sprintf(
			'<a class="%s" href="%s" target="_blank" rel="noopener noreferrer nofollow">%s%s</a>',
			esc_attr( $classes ),
			esc_url( $url ),
			wp_kses( $icon, Hupiko_Settings::svg_allowed_html() ),
			esc_html( $label )
		);
	}

	public static function whatsapp_button() {
		$product_name = '';
		if ( function_exists( 'is_product' ) && is_product() ) {
			global $product;
			$product_name = $product ? $product->get_name() : get_the_title();
		} else {
			$product_name = get_the_title();
		}

		return self::render_whatsapp_button( $product_name );
	}

	public static function place_order_button( $atts ) {
		if ( ! is_checkout() ) {
			return '';
		}

		if ( has_block( 'woocommerce/checkout' ) ) {
			return '';
		}

		$atts = shortcode_atts( array(
			'text'  => get_option( 'hupiko_checkout_btn_text', 'Siparişi Oluştur →' ),
			'class' => '',
		), $atts, 'hupiko-orderbutton' );

		$classes = implode( ' ', array_filter( array_map( 'sanitize_html_class', explode( ' ', $atts['class'] ) ) ) );

		ob_start();
		?>
		<?php

 ?>
		<div class="hupiko-place-order-wrapper" style="text-align:center;width:100%;">
			<button
				id="place_order"
				type="submit"
				style="width:100%;"
				class="button alt <?php echo esc_attr( $classes ); ?>"
				name="woocommerce_checkout_place_order"
				value="<?php echo esc_attr( $atts['text'] ); ?>"
				data-value="<?php echo esc_attr( $atts['text'] ); ?>"
			>
				<span><?php echo esc_html( $atts['text'] ); ?></span>
			</button>
		</div>
		<?php
		return ob_get_clean();
	}

	public static function default_reviews_message() {
		return 'Mağazamızdaki {urun_sayisi} ürün için müşterilerimiz tarafından paylaşılan {yorum_sayisi} değerlendirmeyi aşağıda bulabilirsiniz.';
	}

	private static function enqueue_reviews_css() {
		self::register_styles();
		wp_enqueue_style( 'hupiko-reviews' );
	}

	public static function woo_reviews() {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- single aggregate over core tables (no WP API for a rating histogram); static query, no user input.
		$results = $wpdb->get_results( "
			SELECT cm.meta_value AS rating, COUNT(*) AS count
			FROM {$wpdb->prefix}commentmeta cm
			JOIN {$wpdb->prefix}comments c ON cm.comment_id = c.comment_ID
			JOIN {$wpdb->prefix}posts p ON c.comment_post_ID = p.ID
			WHERE p.post_type = 'product'
			AND p.post_status = 'publish'
			AND c.comment_approved = '1'
			AND cm.meta_key = 'rating'
			GROUP BY cm.meta_value
		" );

		$total_products = (int) wp_count_posts( 'product' )->publish;

		$star_counts   = array( 5 => 0, 4 => 0, 3 => 0, 2 => 0, 1 => 0 );
		$total_reviews = 0;
		$total_score   = 0;

		foreach ( $results as $row ) {
			$r = intval( $row->rating );
			$c = intval( $row->count );

			if ( $r >= 1 && $r <= 5 ) {
				$star_counts[ $r ] = $c;
				$total_reviews    += $c;
				$total_score      += ( $r * $c );
			}
		}

		$average_rating         = ( $total_reviews > 0 ) ? round( $total_score / $total_reviews, 1 ) : 0;
		$average_rating_percent = ( $average_rating / 5 ) * 100;

		$message_template = trim( (string) get_option( 'hupiko_reviews_summary_message', self::default_reviews_message() ) );
		$intro_message    = str_replace(
			array( '{urun_sayisi}', '{yorum_sayisi}' ),
			array( '<strong>' . intval( $total_products ) . '</strong>', '<strong>' . intval( $total_reviews ) . '</strong>' ),
			$message_template
		);
		$intro_message = apply_filters( 'hupiko_reviews_love_message', $intro_message, $total_products, $total_reviews );

		self::enqueue_reviews_css();
		$html = '<div class="woo-reviews-container">';
		if ( '' !== trim( wp_strip_all_tags( $intro_message ) ) ) {
			$html .= '<div class="reviews-love-message">' . wp_kses_post( $intro_message ) . '</div>';
		}

		if ( $total_reviews > 0 && 'yes' === get_option( 'hupiko_reviews_show_summary', 'yes' ) ) {
			$html .= '<div class="review-summary-box">';
			$html .= '<div class="summary-left">';
			$html .= '<div class="average-score">' . esc_html( number_format_i18n( $average_rating, 1 ) ) . '</div>';
			$html .= '<div class="average-stars-wrapper" title="' . esc_attr( $average_rating ) . '/5">';
			$html .= '<div class="average-stars-bg">★★★★★</div>';
			$html .= '<div class="average-stars-fill" style="width:' . esc_attr( $average_rating_percent ) . '%">★★★★★</div>';
			$html .= '</div>';
			/* translators: %s: number of reviews */
			$html .= '<div class="total-count">' . esc_html( sprintf( _n( '%s review', '%s reviews', $total_reviews, 'hupiko' ), number_format_i18n( $total_reviews ) ) ) . '</div>';
			$html .= '</div>';

			$html .= '<div class="summary-right">';
			for ( $i = 5; $i >= 1; $i-- ) {
				$count   = $star_counts[ $i ];
				$percent = ( $total_reviews > 0 ) ? ( $count / $total_reviews ) * 100 : 0;

				$html .= '<div class="rating-bar-row">';
				/* translators: %s: star rating value (1-5) */
				$html .= '<span class="star-label">' . esc_html( sprintf( _n( '%s star', '%s stars', $i, 'hupiko' ), number_format_i18n( $i ) ) ) . '</span>';
				$html .= '<div class="bar-container"><div class="bar-fill" style="width:' . esc_attr( $percent ) . '%"></div></div>';
				$html .= '<span class="count-label">%' . round( $percent ) . '</span>';
				$html .= '</div>';
			}
			$html .= '</div>';
			$html .= '</div>';
		}

		$per_page = 20;

		$paged = max( 1, (int) get_query_var( 'paged' ), (int) get_query_var( 'page' ) );

		$comments = get_comments( array(
			'status'      => 'approve',
			'post_status' => 'publish',
			'post_type'   => 'product',

			'meta_key'    => 'rating',
			'number'      => $per_page,
			'offset'      => ( $paged - 1 ) * $per_page,
			'orderby'     => 'comment_date_gmt',
			'order'       => 'DESC',
		) );

		$total_pages = (int) ceil( $total_reviews / $per_page );

		$html .= '<div class="comments-list-wrapper">';

		if ( $comments ) {

			_prime_post_caches( wp_list_pluck( $comments, 'comment_post_ID' ), false, false );
			foreach ( $comments as $comment ) {
				$rating            = (float) get_comment_meta( $comment->comment_ID, 'rating', true );
				$rating_percentage = ( $rating / 5 ) * 100;

				$html .= '<div class="yorum-kutusu">';
				$html .= '<div class="yorum-header"><span class="star-rating-list">';
				$html .= '<span style="width:' . esc_attr( $rating_percentage ) . '%">★★★★★</span>★★★★★';
				$html .= '</span></div>';
				$html .= '<div class="yorum-icerik">' . wpautop( wp_kses_post( $comment->comment_content ) ) . '</div>';
				$html .= '<div class="yorumyapan"><strong>' . esc_html( $comment->comment_author ) . '</strong>';
				$html .= '<span> - <a href="' . esc_url( get_permalink( $comment->comment_post_ID ) ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( get_the_title( $comment->comment_post_ID ) ) . '</a></span>';
				$html .= '<time class="yorum-tarih" datetime="' . esc_attr( get_comment_date( 'c', $comment ) ) . '">' . esc_html( get_comment_date( '', $comment ) ) . '</time>';
				$html .= '</div></div>';
			}

			if ( $total_pages > 1 ) {
				$pagination_links = paginate_links( array(
					'base'      => str_replace( 999999999, '%#%', esc_url( get_pagenum_link( 999999999 ) ) ),
					'format'    => '?paged=%#%',
					'current'   => $paged,
					'total'     => $total_pages,
					'prev_text' => '&laquo;',
					'next_text' => '&raquo;',
					'type'      => 'list',
				) );

				if ( $pagination_links ) {
					$html .= '<div class="woo-reviews-pagination">' . wp_kses_post( $pagination_links ) . '</div>';
				}
			}
		} else {
			$html .= '<p>' . esc_html__( 'No reviews yet.', 'hupiko' ) . '</p>';
		}

		$html .= '</div></div>';

		return $html;
	}

	public static function settings_fields() {

		if ( 'general' !== Hupiko_Settings::current_section() ) {
			return array();
		}

		return array(
			array(
				'title' => __( 'Shortcodes', 'hupiko' ),
				'type'  => 'title',
				'desc'  => '<span style="display:block;margin:0 0 14px;">' . __( 'Shortcodes you can use in page and post content:', 'hupiko' ) . '</span>'
					. '<span style="display:block;margin:0 0 10px;">' . __( '<code>[hupiko-year]</code> - Prints the current year (e.g. for the copyright line in the footer: © <code>[hupiko-year]</code>).', 'hupiko' ) . '</span>'
					. '<span style="display:block;margin:0 0 10px;">' . __( '<code>[hupiko-productcount]</code> - Prints the total number of published products in the store.', 'hupiko' ) . '</span>'
					. '<span style="display:block;margin:0 0 10px;">' . __( '<code>[hupiko-reviewcount]</code> - Prints the total number of approved product reviews.', 'hupiko' ) . '</span>'
					. '<span style="display:block;margin:0 0 10px;">' . __( '<code>[hupiko-categories]</code> - Prints the product\'s category chain in quotes on the product page (e.g. "Furniture" "Chair"); returns empty outside the product page.', 'hupiko' ) . '</span>'
					. '<span style="display:block;margin:0 0 10px;">' . __( '<code>[hupiko-reviews]</code> - Displays all product reviews in the store on a single page: average rating, star distribution bars and a paginated review list. See the <strong>Product Reviews</strong> tab for a ready-made page setup.', 'hupiko' ) . '</span>'
					. '<span style="display:block;margin:0 0 10px;">' . __( '<code>[hupiko-whatsapporder]</code> - Prints an order via WhatsApp button; the number, button text and message template come from the settings on the <strong>WhatsApp</strong> tab, and the product name is added to the message on the product page. Shows nothing if the phone is empty.', 'hupiko' ) . '</span>'
					. '<span style="display:block;margin:0 0 10px;">' . __( '<code>[hupiko-whatsappsupport]</code> - Prints a customer service WhatsApp button; the number, button text and prefilled message come from the <strong>WhatsApp</strong> tab. Works independently of the floating button toggle; shows nothing if the phone is empty.', 'hupiko' ) . '</span>'
					. '<span style="display:block;margin:0 0 10px;">' . __( '<code>[hupiko-whatsappfloat]</code> - Shows the floating customer service button on the page it is added to (for the "Manual" page choice on the <strong>WhatsApp</strong> tab); it appears at the corner of the screen, not inside the content. Shows nothing if the phone is empty.', 'hupiko' ) . '</span>'
					. '<span style="display:block;margin:0 0 10px;">' . __( '<code>[hupiko-orderbutton]</code> - Prints the "Place Order" button wherever you want on the checkout page (for custom checkout page designs). Takes optional <code>text</code> and <code>class</code> parameters.', 'hupiko' ) . '</span>'
				. '<span style="display:block;">' . __( '<code>[hupiko-completelook]</code> - On the product page, lists other products sharing a tag with the current product as a small "complete the look" list: image, name, price and an add-to-cart button. Products sharing more tags come first, ties are broken by sales; out-of-stock products are hidden. Takes optional <code>title</code> and <code>limit</code> (product count, default 4) parameters; tags to ignore can be chosen on the <strong>Catalog</strong> tab. Returns empty outside the product page.', 'hupiko' ) . '</span>',
				'id'    => 'hupiko_shortcodes_section',
			),
			array(
				'type' => 'sectionend',
				'id'   => 'hupiko_shortcodes_section',
			),
		);
	}

}

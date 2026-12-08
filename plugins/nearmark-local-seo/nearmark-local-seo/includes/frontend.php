<?php
/**
 * What visitors see: shortcodes, the homepage heading, the FAQ under a chosen
 * page, the business details bar and image alt text.
 *
 * @package NearmarkLocalSEO
 */

defined( 'ABSPATH' ) || exit;

add_action( 'wp_enqueue_scripts', 'nearmark_register_style' );

/**
 * Register the small front-end stylesheet (enqueued only when something uses it).
 */
function nearmark_register_style() {
	wp_register_style( 'nearmark-local-seo', NEARMARK_URL . 'assets/css/nearmark.css', array(), NEARMARK_VERSION );
}

/**
 * Enqueue the front-end stylesheet.
 */
function nearmark_style() {
	wp_enqueue_style( 'nearmark-local-seo' );
}

/**
 * Register a shortcode under its Nearmark name and, on sites that came from
 * Findable Local SEO, under its old name too so existing pages keep working.
 *
 * @param string   $name     Name without prefix, e.g. "faq".
 * @param callable $callback Callback.
 */
function nearmark_add_shortcode( $name, $callback ) {
	add_shortcode( 'nearmark_' . $name, $callback );
	if ( get_option( 'nearmark_legacy_shortcodes' ) ) {
		add_shortcode( 'findable_' . $name, $callback );
	}
}

add_action( 'init', 'nearmark_register_shortcodes' );

/**
 * Register the free shortcodes.
 */
function nearmark_register_shortcodes() {
	nearmark_add_shortcode( 'contact', 'nearmark_contact_shortcode' );
	nearmark_add_shortcode( 'areas', 'nearmark_areas_shortcode' );
	nearmark_add_shortcode( 'faq', 'nearmark_faq_shortcode' );
	// Pro shortcodes print nothing (instead of the raw [code]) while Pro is off.
	if ( ! nearmark_has_pro() ) {
		nearmark_add_shortcode( 'services', '__return_empty_string' );
		nearmark_add_shortcode( 'person', '__return_empty_string' );
	}
}

/**
 * Digits and + only, for tel: links.
 *
 * @param string $phone Phone.
 * @return string
 */
function nearmark_tel( $phone ) {
	return preg_replace( '/[^0-9+]/', '', (string) $phone );
}

/**
 * [nearmark_contact show="name,address,areas,phone,email,hours"]
 *
 * @param array $atts Attributes.
 * @return string
 */
function nearmark_contact_shortcode( $atts ) {
	$a = shortcode_atts( array( 'show' => 'name,address,areas,phone,email' ), $atts, 'nearmark_contact' );
	nearmark_style();
	$show = array_map( 'trim', explode( ',', (string) $a['show'] ) );
	$rows = array();
	if ( in_array( 'name', $show, true ) ) {
		$rows[] = '<strong class="nearmark-name">' . esc_html( nearmark_name() ) . '</strong>';
	}
	if ( in_array( 'address', $show, true ) && nearmark_address_line() ) {
		$rows[] = '<span class="nearmark-address">' . esc_html( nearmark_address_line() ) . '</span>';
	}
	if ( in_array( 'areas', $show, true ) && nearmark_areas() ) {
		/* translators: list of towns */
		$rows[] = '<span class="nearmark-areas">' . esc_html( sprintf( __( 'Serving %s', 'nearmark-local-seo' ), nearmark_join_towns( nearmark_areas() ) ) ) . '</span>';
	}
	if ( in_array( 'phone', $show, true ) && nearmark_opt( 'phone' ) ) {
		$rows[] = '<a class="nearmark-phone" href="' . esc_attr( 'tel:' . nearmark_tel( nearmark_opt( 'phone' ) ) ) . '">' . esc_html( nearmark_opt( 'phone' ) ) . '</a>';
	}
	if ( in_array( 'email', $show, true ) && nearmark_opt( 'email' ) ) {
		$rows[] = '<a class="nearmark-email" href="' . esc_attr( 'mailto:' . antispambot( nearmark_opt( 'email' ) ) ) . '">' . esc_html( antispambot( nearmark_opt( 'email' ) ) ) . '</a>';
	}
	if ( in_array( 'hours', $show, true ) && nearmark_opt( 'hours' ) ) {
		$rows[] = '<span class="nearmark-hours">' . nl2br( esc_html( nearmark_opt( 'hours' ) ) ) . '</span>';
	}
	return $rows ? '<div class="nearmark-contact">' . implode( '', $rows ) . '</div>' : '';
}

/**
 * "Southbury, Oxford and Newtown, CT" when the towns share a state.
 *
 * @param string[] $towns Towns.
 * @return string
 */
function nearmark_join_towns( $towns ) {
	$states = array();
	$names  = array();
	foreach ( $towns as $t ) {
		$p        = array_map( 'trim', explode( ',', $t ) );
		$names[]  = $p[0];
		$states[] = isset( $p[1] ) ? $p[1] : '';
	}
	$same = count( array_unique( $states ) ) === 1 && '' !== $states[0];
	$list = $same ? $names : $towns;
	$last = array_pop( $list );
	$text = $list ? implode( ', ', $list ) . ' ' . __( 'and', 'nearmark-local-seo' ) . ' ' . $last : $last;
	return $same ? $text . ', ' . $states[0] : $text;
}

/**
 * [nearmark_areas prefix="Serving"]
 *
 * @param array $atts Attributes.
 * @return string
 */
function nearmark_areas_shortcode( $atts ) {
	$a     = shortcode_atts( array( 'prefix' => __( 'Serving', 'nearmark-local-seo' ) ), $atts, 'nearmark_areas' );
	$towns = nearmark_areas();
	if ( ! $towns && nearmark_town_line() ) {
		$towns = array( nearmark_town_line() );
	}
	return $towns ? '<span class="nearmark-areas">' . esc_html( trim( $a['prefix'] . ' ' . nearmark_join_towns( $towns ) ) ) . '</span>' : '';
}

/**
 * FAQ markup (native <details>, no JavaScript).
 *
 * @param string|null $title Heading, or null for the setting.
 * @return string
 */
function nearmark_faq_html( $title = null ) {
	$faq = nearmark_faq();
	if ( ! $faq ) {
		return '';
	}
	nearmark_style();
	$title = null === $title ? nearmark_opt( 'faq_title' ) : $title;
	$html  = '<section class="nearmark-faq" id="faq">';
	if ( $title ) {
		$html .= '<h2>' . esc_html( $title ) . '</h2>';
	}
	foreach ( $faq as $qa ) {
		$html .= '<details class="nearmark-q"><summary>' . esc_html( $qa[0] ) . '</summary><div class="nearmark-a">' . wpautop( make_clickable( esc_html( $qa[1] ) ) ) . '</div></details>';
	}
	return $html . '</section>';
}

/**
 * [nearmark_faq title="…"]
 *
 * @param array $atts Attributes.
 * @return string
 */
function nearmark_faq_shortcode( $atts ) {
	$a = shortcode_atts( array( 'title' => null ), $atts, 'nearmark_faq' );
	return nearmark_faq_html( $a['title'] );
}

add_filter( 'the_content', 'nearmark_content_additions', 20 );

/**
 * Add the FAQ under the chosen page (unless the page already uses the shortcode).
 *
 * @param string $content Content.
 * @return string
 */
function nearmark_content_additions( $content ) {
	if ( is_admin() || ! is_singular() || ! in_the_loop() || ! is_main_query() ) {
		return $content;
	}
	$id = get_the_ID();
	if ( get_queried_object_id() !== $id ) {
		return $content;
	}
	// Check the saved content: by now the shortcode has already been turned into HTML.
	$raw = (string) get_post_field( 'post_content', $id );
	if ( (int) nearmark_opt( 'faq_page' ) === $id && false === strpos( $raw, '[nearmark_faq' ) && false === strpos( $raw, '[findable_faq' ) ) {
		$content .= nearmark_faq_html();
	}
	return $content;
}

add_filter( 'the_title', 'nearmark_home_heading', 20, 2 );

/**
 * Homepage heading ("Home" → something useful).
 *
 * @param string $title Title.
 * @param int    $id    Post ID.
 * @return string
 */
function nearmark_home_heading( $title, $id = 0 ) {
	$heading = trim( (string) nearmark_opt( 'home_heading' ) );
	if ( '' === $heading || is_admin() || ! is_front_page() || wp_doing_ajax() || doing_filter( 'wp_title' ) ) {
		return $title;
	}
	$front = (int) get_option( 'page_on_front' );
	if ( $front && (int) $id === $front && (int) get_queried_object_id() === $front && ! doing_action( 'wp_head' ) ) {
		return esc_html( $heading );
	}
	return $title;
}

add_action( 'wp_footer', 'nearmark_details_bar', 5 );

/**
 * Business details bar at the bottom of the page.
 */
function nearmark_details_bar() {
	$mode = nearmark_opt( 'locbar' );
	if ( 'all' !== $mode && ! ( 'home' === $mode && nearmark_is_home() ) ) {
		return;
	}
	nearmark_style();
	/* translators: towns */
	$where = nearmark_areas() ? sprintf( __( 'Serving %s', 'nearmark-local-seo' ), nearmark_join_towns( nearmark_areas() ) ) : nearmark_address_line();
	echo '<div class="nearmark-bar"><strong>' . esc_html( nearmark_name() ) . '</strong>';
	if ( $where ) {
		echo ' <span aria-hidden="true">·</span> ' . esc_html( $where );
	}
	if ( nearmark_opt( 'phone' ) ) {
		echo ' <span aria-hidden="true">·</span> <a href="' . esc_attr( 'tel:' . nearmark_tel( nearmark_opt( 'phone' ) ) ) . '">' . esc_html( nearmark_opt( 'phone' ) ) . '</a>';
	}
	echo '</div>';
}

/**
 * Alt text for an attachment: its saved alt, else (with "fill in") its title
 * unless the title looks like a camera file name or it's marked decorative.
 *
 * @param int $att_id Attachment ID.
 * @return string
 */
function nearmark_alt_for( $att_id ) {
	$alt = trim( (string) get_post_meta( $att_id, '_wp_attachment_image_alt', true ) );
	if ( '' !== $alt ) {
		return $alt;
	}
	if ( ! nearmark_opt( 'alt_fill' ) || '1' === get_post_meta( $att_id, '_nearmark_decorative', true ) ) {
		return '';
	}
	$t = trim( (string) get_the_title( $att_id ) );
	if ( '' === $t || preg_match( '/^(img|image|dsc|photo|screenshot|pxl|whatsapp|[0-9a-f]{8}-)[\s_\-0-9a-f]*$/i', $t ) || preg_match( '/^[\d\s_\-]+$/', $t ) ) {
		return '';
	}
	return str_replace( array( '-', '_' ), ' ', $t );
}

add_filter( 'wp_get_attachment_image_attributes', 'nearmark_image_attributes', 10, 2 );

/**
 * Fill an empty alt on images printed by WordPress functions.
 *
 * @param array   $attr Attributes.
 * @param WP_Post $att  Attachment.
 * @return array
 */
function nearmark_image_attributes( $attr, $att ) {
	if ( ! isset( $attr['alt'] ) || '' === trim( $attr['alt'] ) ) {
		$alt = nearmark_alt_for( $att->ID );
		if ( $alt ) {
			$attr['alt'] = $alt;
		}
	}
	return $attr;
}

add_filter( 'wp_content_img_tag', 'nearmark_content_img_alt', 10, 3 );

/**
 * Images already placed in pages keep the alt text they had when inserted, so an
 * empty alt="" there is replaced with the description saved later.
 *
 * @param string $img     The <img> tag.
 * @param string $context Context.
 * @param int    $att_id  Attachment ID.
 * @return string
 */
function nearmark_content_img_alt( $img, $context, $att_id ) {
	if ( ! $att_id || ! preg_match( '/\salt=(""|\'\')/', $img ) ) {
		return $img;
	}
	$alt = nearmark_alt_for( $att_id );
	if ( ! $alt ) {
		return $img;
	}
	// A callback, so "$" or "\" in the description can't act as regex back-references.
	return preg_replace_callback(
		'/\salt=(""|\'\')/',
		function () use ( $alt ) {
			return ' alt="' . esc_attr( $alt ) . '"';
		},
		$img,
		1
	);
}

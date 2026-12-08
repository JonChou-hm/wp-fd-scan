<?php
/**
 * AI search: /llms.txt and AI crawler rules in robots.txt.
 *
 * @package NearmarkLocalSEO
 */

defined( 'ABSPATH' ) || exit;

/**
 * Crawlers used by AI assistants and AI training.
 *
 * @return string[]
 */
function nearmark_ai_bots() {
	return apply_filters( 'nearmark_ai_bots', array( 'GPTBot', 'OAI-SearchBot', 'ChatGPT-User', 'ClaudeBot', 'Claude-SearchBot', 'Claude-User', 'PerplexityBot', 'Perplexity-User', 'Google-Extended', 'Applebot-Extended', 'CCBot', 'Bytespider', 'meta-externalagent' ) );
}

add_filter( 'robots_txt', 'nearmark_robots_txt', 20, 2 );

/**
 * Add the AI crawler rules to the virtual robots.txt.
 *
 * @param string $output Robots.txt so far.
 * @param bool   $is_public Whether the site is public.
 * @return string
 */
function nearmark_robots_txt( $output, $is_public ) {
	if ( ! $is_public ) {
		return $output;
	}
	$add = "\n# Nearmark Local SEO\n";
	if ( 'block' === nearmark_opt( 'ai_bots' ) ) {
		foreach ( nearmark_ai_bots() as $bot ) {
			$add .= 'User-agent: ' . $bot . "\nDisallow: /\n\n";
		}
	} elseif ( nearmark_opt( 'llms' ) ) {
		$add .= '# AI assistants may read this site. Summary for them: ' . home_url( '/llms.txt' ) . "\n";
	}
	return rtrim( $output ) . "\n" . $add;
}

add_action( 'parse_request', 'nearmark_serve_llms', 0 );

/**
 * Serve /llms.txt.
 */
function nearmark_serve_llms() {
	if ( ! nearmark_opt( 'llms' ) || empty( $_SERVER['REQUEST_URI'] ) ) {
		return;
	}
	$path = (string) wp_parse_url( esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ), PHP_URL_PATH );
	$want = (string) wp_parse_url( home_url( '/llms.txt' ), PHP_URL_PATH );
	if ( $path !== $want ) {
		return;
	}
	status_header( 200 );
	header( 'Content-Type: text/plain; charset=utf-8' );
	header( 'X-Robots-Tag: noindex' );
	header( 'X-Content-Type-Options: nosniff' );
	// Plain-text (Markdown) file served as text/plain with nosniff, so no HTML escaping applies.
	echo nearmark_llms_txt(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- text/plain response, tags stripped in nearmark_llms_clean().
	exit;
}

/**
 * One line of plain text: tags stripped, spaces collapsed.
 *
 * @param string $s Text.
 * @return string
 */
function nearmark_llms_clean( $s ) {
	return trim( preg_replace( '/[ \t]+/', ' ', wp_strip_all_tags( (string) $s ) ) );
}

/**
 * Build llms.txt (Markdown, per llmstxt.org) from blocks add-ons can extend.
 *
 * @return string
 */
function nearmark_llms_txt() {
	$blocks = array();

	$head = '# ' . nearmark_llms_clean( nearmark_name() ) . "\n";
	$desc = nearmark_opt( 'description' ) ? nearmark_opt( 'description' ) : get_bloginfo( 'description' );
	if ( $desc ) {
		$head .= "\n> " . nearmark_llms_clean( $desc ) . "\n";
	}
	$blocks['intro'] = $head;

	$facts = array();
	$types = nearmark_business_types();
	if ( nearmark_opt( 'type' ) && 'LocalBusiness' !== nearmark_opt( 'type' ) && isset( $types[ nearmark_opt( 'type' ) ] ) ) {
		$facts[] = 'Type: ' . trim( preg_replace( '/\s*\(.*\)$/', '', $types[ nearmark_opt( 'type' ) ] ) );
	}
	if ( nearmark_address_line() ) {
		$facts[] = ( nearmark_is_online() ? 'Based in: ' : 'Location: ' ) . nearmark_address_line();
	}
	if ( nearmark_areas() ) {
		$facts[] = 'Serves: ' . implode( '; ', nearmark_areas() );
	}
	if ( nearmark_opt( 'phone' ) ) {
		$facts[] = 'Phone: ' . nearmark_opt( 'phone' );
	}
	if ( nearmark_opt( 'email' ) ) {
		$facts[] = 'Email: ' . nearmark_opt( 'email' );
	}
	if ( nearmark_opt( 'hours' ) ) {
		$facts[] = 'Hours: ' . implode( '; ', nearmark_lines( nearmark_opt( 'hours' ) ) );
	}
	if ( nearmark_opt( 'price_range' ) && ! nearmark_is_online() ) {
		$facts[] = 'Prices: ' . nearmark_opt( 'price_range' );
	}
	$facts[] = 'Website: ' . home_url( '/' );
	if ( nearmark_opt( 'gbp' ) ) {
		$facts[] = 'Google Maps: ' . nearmark_opt( 'gbp' );
	}
	$blocks['facts'] = '- ' . implode( "\n- ", array_map( 'nearmark_llms_clean', $facts ) ) . "\n";

	$pages = get_pages(
		array(
			'sort_column' => 'menu_order,post_title',
			'number'      => 60,
			'post_status' => 'publish',
		)
	);
	$skip  = array();
	if ( function_exists( 'wc_get_page_id' ) ) {
		foreach ( array( 'cart', 'checkout', 'myaccount' ) as $wc ) {
			$skip[] = (int) wc_get_page_id( $wc );
		}
	}
	$lines = array();
	foreach ( $pages as $p ) {
		if ( in_array( $p->ID, $skip, true ) || get_post_meta( $p->ID, '_nearmark_noindex', true ) || post_password_required( $p ) || ! empty( $p->post_password ) ) {
			continue;
		}
		$d = get_post_meta( $p->ID, '_nearmark_desc', true );
		if ( ! $d && (int) get_option( 'page_on_front' ) === $p->ID ) {
			$d = nearmark_opt( 'home_desc' );
		}
		if ( ! $d ) {
			$d = nearmark_auto_description( $p->post_content );
		}
		$lines[] = '- [' . nearmark_llms_clean( get_the_title( $p ) ) . '](' . get_permalink( $p ) . ')' . ( $d ? ': ' . nearmark_llms_clean( $d ) : '' );
	}
	if ( $lines ) {
		$blocks['pages'] = "## Pages\n\n" . implode( "\n", $lines ) . "\n";
	}

	if ( nearmark_faq() ) {
		$t = "## Frequently asked questions\n";
		foreach ( nearmark_faq() as $qa ) {
			$t .= "\n### " . nearmark_llms_clean( $qa[0] ) . "\n\n" . nearmark_llms_clean( $qa[1] ) . "\n";
		}
		$blocks['faq'] = $t;
	}

	$links = nearmark_profiles();
	if ( $links ) {
		$blocks['elsewhere'] = "## Elsewhere\n\n- " . implode( "\n- ", $links ) . "\n";
	}

	/**
	 * Add or change llms.txt sections (Markdown strings, in order).
	 *
	 * @param array $blocks key => Markdown.
	 */
	$blocks = apply_filters( 'nearmark_llms_blocks', $blocks );
	return apply_filters( 'nearmark_llms_txt', implode( "\n", array_filter( $blocks ) ) );
}

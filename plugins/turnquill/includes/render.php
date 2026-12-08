<?php
/**
 * Front-end output: the shortcode, the block, the book's own page and the iframe embed.
 *
 * @package Turnquill
 */

declare( strict_types=1 );

namespace Turnquill;

defined( 'ABSPATH' ) || exit;

function viewer_url(): string {
	return plugins_url( 'assets/viewer/turnquill.js', TURNQUILL_FILE );
}

function register_embeds(): void {
	wp_register_script_module( 'turnquill-viewer', viewer_url(), array(), VERSION );
	add_shortcode( 'turnquill', __NAMESPACE__ . '\\shortcode' );
	register_block_type(
		dirname( __DIR__ ) . '/block',
		array( 'render_callback' => __NAMESPACE__ . '\\render_block' )
	);
}

/**
 * Whether the current visitor may see this book. Drafts and private books stay
 * hidden from everyone who could not also open them in the editor.
 */
function can_view( \WP_Post $book ): bool {
	if ( POST_TYPE !== $book->post_type ) {
		return false;
	}
	if ( 'publish' === $book->post_status && ! post_password_required( $book ) ) {
		return true;
	}
	return 'trash' !== $book->post_status && current_user_can( 'edit_post', $book->ID );
}

/**
 * Builds the <turnquill-viewer> element for a book.
 *
 * @param int                  $book_id Book post ID.
 * @param array<string,string> $args    Optional overrides: page, height, class, mode ("inline", "lightbox", "page" or "embed").
 */
function render_book( int $book_id, array $args = array() ): string {
	$book = get_post( $book_id );
	if ( ! $book instanceof \WP_Post || ! can_view( $book ) ) {
		return '';
	}

	$config   = get_book_config( $book->ID );
	$settings = get_site_settings();
	// A book's own branding replaces the site-wide branding field by field.
	foreach ( array( 'brand_name', 'brand_url', 'brand_logo_id' ) as $key ) {
		if ( ! empty( $config[ $key ] ) ) {
			$settings[ $key ] = $config[ $key ];
		}
	}
	$mode  = (string) ( $args['mode'] ?? 'inline' );
	$attrs = array();
	$url   = '';

	if ( 'images' === $config['source'] ) {
		$urls      = array();
		$alts      = array();
		$positions = array();
		foreach ( $config['image_ids'] as $index => $image_id ) {
			$image_url = wp_get_attachment_url( $image_id );
			if ( $image_url ) {
				$positions[ $index ] = count( $urls );
				$urls[] = $image_url;
				$alts[] = (string) get_post_meta( $image_id, '_wp_attachment_image_alt', true );
			}
		}
		if ( ! $urls ) {
			return '<p>' . esc_html__( 'This flipbook has no readable file yet.', 'turnquill' ) . '</p>';
		}
		$attrs['pages']     = (string) wp_json_encode( $urls );
		$attrs['page-alts'] = (string) wp_json_encode( $alts );
		$hotspots = array();
		foreach ( $config['hotspots'] as $index => $regions ) {
			if ( ! isset( $positions[ $index ] ) ) {
				continue;
			}
			foreach ( $regions as $region ) {
				if ( isset( $region['page'] ) ) {
					if ( ! isset( $positions[ $region['page'] ] ) ) {
						continue;
					}
					$region['page'] = $positions[ $region['page'] ];
				}
				$hotspots[ $positions[ $index ] ][] = $region;
			}
		}
		if ( $hotspots ) {
			$attrs['hotspots'] = (string) wp_json_encode( (object) $hotspots );
		}
	} else {
		$url = $config['pdf_id'] ? wp_get_attachment_url( $config['pdf_id'] ) : false;
		if ( ! $url ) {
			return '<p>' . esc_html__( 'This flipbook has no readable file yet.', 'turnquill' ) . '</p>';
		}
		// Pages are fetched by script, so the PDF must come from the page's own scheme.
		$attrs['src'] = set_url_scheme( $url );
		if ( $config['download'] ) {
			$attrs['download'] = '';
		}
	}

	if ( $config['show_title'] ) {
		$attrs['book-title'] = get_the_title( $book );
		if ( '' !== $settings['brand_name'] ) {
			$attrs['brand-name'] = $settings['brand_name'];
		}
		$logo = $settings['brand_logo_id'] ? wp_get_attachment_image_url( $settings['brand_logo_id'], 'medium' ) : false;
		if ( $logo ) {
			$attrs['brand-logo'] = $logo;
		}
		if ( '' !== $settings['brand_url'] ) {
			$attrs['brand-url'] = $settings['brand_url'];
		}
	}

	$view_url = view_url( $book->ID );
	if ( '' !== $view_url ) {
		$attrs['view-url'] = $view_url;
	}
	if ( $config['rtl'] ) {
		$attrs['reading-direction'] = 'rtl';
	}
	if ( $config['turn_sound'] ) {
		$attrs['turn-sound'] = '';
	}
	$attrs['labels'] = (string) wp_json_encode( viewer_labels() );
	$attrs['theme']  = $config['theme'] ?: $settings['theme'];
	$attrs['layout'] = $config['layout'];
	$accent          = $config['accent'] ?: $settings['accent'];
	if ( '' !== $accent ) {
		$attrs['accent'] = $accent;
	}
	$page = absint( $args['page'] ?? 0 );
	if ( $page > 1 ) {
		$attrs['page'] = (string) $page;
	}
	if ( $config['share'] ) {
		$attrs['share-url'] = (string) get_permalink( $book );
	} else {
		$attrs['no-share'] = '';
	}
	if ( 'inline' !== $mode ) {
		// On the book's own page the address bar follows the reader.
		$attrs['deeplink'] = '';
	}

	$style = '';
	if ( 'embed' === $mode ) {
		$style = '--turnquill-height:100vh;--turnquill-radius:0';
	} else {
		$height = sanitize_height( (string) ( $args['height'] ?? '' ) ) ?: ( $config['height'] ?: $settings['height'] );
		if ( '' !== $height ) {
			$style = '--turnquill-height:' . $height;
		}
	}
	if ( '' !== $style ) {
		$attrs['style'] = $style;
	}
	$class = trim( 'turnquill ' . implode( ' ', array_map( 'sanitize_html_class', explode( ' ', (string) ( $args['class'] ?? '' ) ) ) ) );
	$attrs['class'] = $class;

	/**
	 * Filters the attributes of the <turnquill-viewer> element.
	 *
	 * @param array<string,string> $attrs Attribute name => value. An empty value prints a bare attribute.
	 * @param \WP_Post             $book  The book being rendered.
	 */
	$attrs = (array) apply_filters( 'turnquill_viewer_attributes', $attrs, $book );

	$html = '<turnquill-viewer';
	foreach ( $attrs as $name => $value ) {
		$name = preg_replace( '/[^a-z0-9-]/', '', strtolower( (string) $name ) );
		if ( '' === $name ) {
			continue;
		}
		$html .= ' ' . $name . ( '' === (string) $value ? '' : '="' . esc_attr( (string) $value ) . '"' );
	}
	// Without JavaScript, readers still get the title, the summary and the pages or the file.
	$fallback = '<noscript><h2>' . esc_html( get_the_title( $book ) ) . '</h2>' . wpautop( esc_html( wp_strip_all_tags( $book->post_content ) ) );
	if ( 'images' === $config['source'] ) {
		foreach ( $config['image_ids'] as $image_id ) {
			$fallback .= wp_get_attachment_image( $image_id, 'large' );
		}
	} else {
		$fallback .= '<p><a href="' . esc_url( (string) $url ) . '">' . esc_html__( 'Read the PDF', 'turnquill' ) . '</a></p>';
	}
	$html .= '>' . $fallback . '</noscript></turnquill-viewer>';

	if ( 'lightbox' === $mode ) {
		// The reader waits inside a template until the cover button is pressed.
		$html = sprintf(
			'<turnquill-popup dialog-label="%1$s" close-label="%2$s"><button type="button" data-open>%3$s<span>%4$s</span></button><template>%5$s</template><noscript><a href="%6$s">%7$s</a></noscript></turnquill-popup>',
			esc_attr( get_the_title( $book ) ),
			esc_attr__( 'Close publication', 'turnquill' ),
			get_the_post_thumbnail( $book->ID, 'medium' ),
			esc_html( get_the_title( $book ) ),
			$html,
			esc_url( (string) get_permalink( $book ) ),
			esc_html__( 'Read publication', 'turnquill' )
		);
	}

	if ( 'embed' !== $mode ) {
		wp_enqueue_script_module( 'turnquill-viewer' );
	}
	return $html;
}

/**
 * [turnquill id="12"], [turnquill slug="spring-catalogue" page="4" height="640px"]
 * or [turnquill id="12" mode="lightbox"] for a cover that opens the reader in a dialog.
 *
 * @param array<string,string>|string $atts Shortcode attributes.
 */
function shortcode( $atts ): string {
	$atts = shortcode_atts(
		array(
			'id'     => 0,
			'slug'   => '',
			'page'   => 0,
			'height' => '',
			'class'  => '',
			'mode'   => 'inline',
		),
		$atts,
		'turnquill'
	);
	$id   = absint( $atts['id'] );
	if ( ! $id && '' !== $atts['slug'] ) {
		$found = get_page_by_path( sanitize_title( $atts['slug'] ), OBJECT, POST_TYPE );
		$id    = $found ? $found->ID : 0;
	}
	// The "page" and "embed" modes belong to the book's own address.
	$atts['mode'] = 'lightbox' === $atts['mode'] ? 'lightbox' : 'inline';
	return $id ? render_book( $id, $atts ) : '';
}

/**
 * Renders the Flipbook block.
 *
 * @param array<string,mixed> $attributes Block attributes.
 */
function render_block( array $attributes ): string {
	$html = render_book(
		absint( $attributes['bookId'] ?? 0 ),
		array(
			'page'   => (string) ( $attributes['page'] ?? '' ),
			'height' => (string) ( $attributes['height'] ?? '' ),
		)
	);
	if ( '' === $html ) {
		return '';
	}
	return sprintf( '<div %s>%s</div>', get_block_wrapper_attributes(), $html );
}

/**
 * A book's own URL shows the flipbook in place of post content, whatever the theme.
 */
function book_page_content( string $content ): string {
	if ( is_singular( POST_TYPE ) && in_the_loop() && is_main_query() && ! post_password_required() ) {
		return render_book( (int) get_the_ID(), array( 'mode' => 'page' ) );
	}
	return $content;
}

/**
 * Registers the query variable that asks for the iframe view.
 *
 * @param string[] $vars Public query vars.
 * @return string[]
 */
function query_vars( array $vars ): array {
	$vars[] = 'turnquill_embed';
	return $vars;
}

/** Build a policy from the assets and media used by this viewer only. */
function embed_csp( string $html, string $nonce ): string {
	$tag    = new \WP_HTML_Tag_Processor( $html );
	$urls   = array( viewer_url() );
	$videos = array();
	if ( $tag->next_tag( 'turnquill-viewer' ) ) {
		$urls[] = $tag->get_attribute( 'src' );
		$urls[] = $tag->get_attribute( 'brand-logo' );
		$pages  = json_decode( (string) $tag->get_attribute( 'pages' ), true );
		if ( is_array( $pages ) ) {
			$urls = array_merge( $urls, $pages );
		}
		$hotspots = json_decode( (string) $tag->get_attribute( 'hotspots' ), true );
		foreach ( is_array( $hotspots ) ? $hotspots : array() as $links ) {
			foreach ( is_array( $links ) ? $links : array() as $link ) {
				if ( is_array( $link ) && isset( $link['video'] ) ) {
					$videos[] = $link['video'];
				}
			}
		}
	}
	$sources = csp_origins( $urls );
	$media   = csp_origins( $videos );
	// Inline styles are required by the shadow DOM and per-book sizing. Scripts
	// need a nonce; wasm supports PDF decoding without enabling JavaScript eval.
	// frame-ancestors is deliberately omitted to allow embeds on customer sites.
	return "default-src 'none'; base-uri 'none'; object-src 'none'; form-action 'none'; "
		. "script-src 'nonce-" . $nonce . "' 'strict-dynamic' 'wasm-unsafe-eval'; script-src-attr 'none'; "
		. "style-src 'unsafe-inline'; img-src " . $sources . ' data: blob:; '
		. 'connect-src ' . $sources . '; media-src ' . $media . "; font-src 'self' data:; worker-src 'self' blob:; frame-src 'none'";
}

/**
 * Reduces URLs to the origins a Content Security Policy may name.
 *
 * @param array<int,mixed> $urls Candidate URLs.
 */
function csp_origins( array $urls ): string {
	$origins = array( "'self'" );
	foreach ( $urls as $url ) {
		$parts = is_string( $url ) ? wp_parse_url( $url ) : false;
		if ( ! is_array( $parts ) || empty( $parts['host'] ) || ! in_array( $parts['scheme'] ?? '', array( 'http', 'https' ), true ) ) {
			continue;
		}
		// Only a URL origin may enter a header, never path, credentials or directives.
		if ( ! preg_match( '/^[a-z0-9.\[\]:-]+$/i', $parts['host'] ) ) {
			continue;
		}
		$origins[] = $parts['scheme'] . '://' . $parts['host'] . ( isset( $parts['port'] ) ? ':' . $parts['port'] : '' );
	}
	return implode( ' ', array_unique( $origins ) );
}

/**
 * A book's own URL, and its iframe URL, both skip the theme and serve the bare reader.
 */
function maybe_render_embed(): void {
	if ( ! is_singular( POST_TYPE ) ) {
		return;
	}
	$book = get_queried_object();
	if ( ! $book instanceof \WP_Post ) {
		return;
	}
	if ( 'publish' !== $book->post_status || '' !== $book->post_password ) {
		nocache_headers();
	}
	$embed = (bool) get_query_var( 'turnquill_embed' );
	if ( post_password_required( $book ) ) {
		render_standalone( $book, get_the_password_form( $book ) );
	}
	$args = array( 'mode' => $embed ? 'embed' : 'page' );
	if ( ! $embed ) {
		$args['height'] = '100vh';
	}
	$html = render_book( $book->ID, $args );
	if ( '' === $html ) {
		return;
	}
	render_standalone( $book, $html );
}

/**
 * Prints the bare document and stops. The viewer script and its CSP are added only when the HTML contains the reader.
 */
function render_standalone( \WP_Post $book, string $html ): void {
	$csp_nonce = '';
	if ( str_contains( $html, '<turnquill-viewer' ) ) {
		$csp_nonce = bin2hex( random_bytes( 16 ) );
		header( 'Content-Security-Policy: ' . embed_csp( $html, $csp_nonce ) );
	}
	require dirname( __DIR__ ) . '/includes/embed-template.php';
	exit;
}

/**
 * The address to put in an iframe for a book.
 */
function embed_url( int $book_id ): string {
	return add_query_arg( 'turnquill_embed', '1', (string) get_permalink( $book_id ) );
}

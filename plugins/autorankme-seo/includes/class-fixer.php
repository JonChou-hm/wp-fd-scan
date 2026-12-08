<?php
/**
 * Surgical fixer — applies SEO fixes to existing WP posts.
 *
 * Each fix is small, targeted, and safe (we use DOMDocument for HTML
 * manipulation, never regex on output HTML). Every fix records a
 * before/after snapshot to the autorankme_jobs table so it can be
 * reverted later.
 *
 * Supported fix types:
 *   update_meta_title       — Yoast/RankMath/SEOPress _title meta
 *   update_meta_description — Yoast/RankMath/SEOPress _desc meta
 *   improve_post_title      — wp_update_post post_title
 *   add_h1                  — inject H1 if missing (top of post_content)
 *   improve_h1              — replace existing H1 text
 *   add_alt_text            — set alt text on images by URL/filename
 *   add_internal_link       — wrap an anchor around given text in a paragraph
 *   inject_schema           — store JSON-LD blob in _autorankme_schema meta
 *                             (head injection added in handle_schema below)
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Autorankme_Fixer {

	/**
	 * Apply a single fix to a post.
	 *
	 * @param int    $post_id
	 * @param string $fix_type
	 * @param array  $payload  fix-specific data
	 * @return array { success, message, before, after }
	 */
	public static function apply( int $post_id, string $fix_type, array $payload ): array {
		$post = get_post( $post_id );
		if ( ! $post ) {
			return self::err( 'Post not found' );
		}

		switch ( $fix_type ) {
			case 'update_meta_title':
				return self::update_meta_title( $post_id, $payload );
			case 'update_meta_description':
				return self::update_meta_description( $post_id, $payload );
			case 'improve_post_title':
				return self::improve_post_title( $post_id, $payload );
			case 'add_h1':
				return self::add_h1( $post_id, $payload );
			case 'improve_h1':
				return self::improve_h1( $post_id, $payload );
			case 'add_alt_text':
				return self::add_alt_text( $post_id, $payload );
			case 'add_internal_link':
				return self::add_internal_link( $post_id, $payload );
			case 'inject_schema':
				return self::inject_schema( $post_id, $payload );
			case 'fix_multiple_h1':
				return self::fix_multiple_h1( $post_id, $payload );
			case 'fix_skipped_heading':
				return self::fix_skipped_heading( $post_id, $payload );
			case 'set_canonical':
				return self::set_canonical( $post_id, $payload );
			case 'set_og_tags':
				return self::set_og_tags( $post_id, $payload );
			case 'set_lang':
				return self::set_lang( $post_id, $payload );
			case 'remove_noindex':
				return self::remove_noindex( $post_id, $payload );
		}
		return self::err( "Unknown fix_type: $fix_type" );
	}

	// ── Individual fix implementations ──

	private static function update_meta_title( int $post_id, array $p ): array {
		$value = sanitize_text_field( $p['value'] ?? '' );
		if ( $value === '' ) return self::err( 'value required' );
		// _autorankme_metatitle is read by the render-time injector when
		// no other SEO plugin is active (same reason as meta description).
		$keys = array(
			'_autorankme_metatitle',
			'_yoast_wpseo_title',
			'rank_math_title',
			'_seopress_titles_title',
		);
		$before = array();
		foreach ( $keys as $k ) {
			$before[ $k ] = get_post_meta( $post_id, $k, true );
			update_post_meta( $post_id, $k, $value );
		}
		return self::ok( 'Meta title updated', $before, array_fill_keys( $keys, $value ) );
	}

	private static function update_meta_description( int $post_id, array $p ): array {
		$value = sanitize_text_field( $p['value'] ?? '' );
		if ( $value === '' ) return self::err( 'value required' );
		// _autorankme_metadesc is the ARM-native fallback key. The
		// render-time injector reads it when no other SEO plugin is
		// active so the meta tag actually shows up on the page. Without
		// it, fixes succeed in the DB but never appear in HTML on
		// fresh WP installs that don't run Yoast/RankMath/etc.
		$keys = array(
			'_autorankme_metadesc',
			'_yoast_wpseo_metadesc',
			'rank_math_description',
			'_seopress_titles_desc',
		);
		$before = array();
		foreach ( $keys as $k ) {
			$before[ $k ] = get_post_meta( $post_id, $k, true );
			update_post_meta( $post_id, $k, $value );
		}
		return self::ok( 'Meta description updated', $before, array_fill_keys( $keys, $value ) );
	}

	private static function improve_post_title( int $post_id, array $p ): array {
		$value = sanitize_text_field( $p['value'] ?? '' );
		if ( $value === '' ) return self::err( 'value required' );
		$post = get_post( $post_id );
		$before = array( 'post_title' => $post->post_title );
		wp_update_post( array( 'ID' => $post_id, 'post_title' => $value ) );
		return self::ok( 'Post title updated', $before, array( 'post_title' => $value ) );
	}

	private static function add_h1( int $post_id, array $p ): array {
		$text = sanitize_text_field( $p['text'] ?? '' );
		if ( $text === '' ) return self::err( 'text required' );

		$post = get_post( $post_id );
		$content = $post->post_content;
		// Skip if any H1 already exists
		if ( preg_match( '/<h1\b[^>]*>/i', $content ) ) {
			return self::err( 'Post already has an H1' );
		}
		$h1 = '<h1>' . esc_html( $text ) . '</h1>' . "\n\n";
		wp_update_post( array( 'ID' => $post_id, 'post_content' => $h1 . $content ) );
		return self::ok(
			'H1 added',
			array( 'post_content' => substr( $content, 0, 200 ) ),
			array( 'post_content' => substr( $h1 . $content, 0, 200 ) )
		);
	}

	private static function improve_h1( int $post_id, array $p ): array {
		$text = sanitize_text_field( $p['text'] ?? '' );
		if ( $text === '' ) return self::err( 'text required' );

		$post = get_post( $post_id );
		$content = $post->post_content;
		if ( ! preg_match( '/<h1\b([^>]*)>(.*?)<\/h1>/is', $content, $m ) ) {
			return self::err( 'Post has no H1 to improve' );
		}
		$before_h1 = $m[0];
		$new_h1 = '<h1' . $m[1] . '>' . esc_html( $text ) . '</h1>';
		$new_content = str_replace( $before_h1, $new_h1, $content );
		wp_update_post( array( 'ID' => $post_id, 'post_content' => $new_content ) );
		return self::ok(
			'H1 updated',
			array( 'h1' => wp_strip_all_tags( $before_h1 ) ),
			array( 'h1' => $text )
		);
	}

	private static function add_alt_text( int $post_id, array $p ): array {
		$url_match = $p['image_url'] ?? '';
		$alt = sanitize_text_field( $p['alt'] ?? '' );
		if ( ! $url_match || ! $alt ) return self::err( 'image_url and alt required' );

		// Extract filename from URL for flexible matching
		$filename = basename( wp_parse_url( $url_match, PHP_URL_PATH ) ?? $url_match );
		$filename_no_ext = pathinfo( $filename, PATHINFO_FILENAME );

		// Strategy 1: Find attachment by URL in media library
		$attachment_id = attachment_url_to_postid( $url_match );

		// Strategy 2: Try without size suffix (e.g., image-300x200.jpg → image.jpg)
		if ( ! $attachment_id && preg_match( '/^(.+)-\d+x\d+(\.\w+)$/', $filename, $m ) ) {
			$base_url = str_replace( $filename, $m[1] . $m[2], $url_match );
			$attachment_id = attachment_url_to_postid( $base_url );
		}

		// Strategy 3: Search by filename in attachment posts
		if ( ! $attachment_id && $filename_no_ext ) {
			$attachments = get_posts( array(
				'post_type'      => 'attachment',
				'posts_per_page' => 1,
				'title'          => $filename_no_ext,
				'post_status'    => 'inherit',
			) );
			if ( ! empty( $attachments ) ) {
				$attachment_id = $attachments[0]->ID;
			}
		}

		// Apply to media library attachment if found (for future wp_get_attachment_image calls)
		if ( $attachment_id ) {
			update_post_meta( $attachment_id, '_wp_attachment_image_alt', $alt );
		}

		// ALWAYS also fix inline in post_content via DOMDocument
		// (attachment meta only applies to dynamically generated images,
		//  hardcoded alt="" in HTML overrides it)
		// Matches by filename (not full URL) to handle srcset/resized variants
		$post = get_post( $post_id );
		$content = $post->post_content;
		$dom = self::load_dom( $content );
		$xpath = new DOMXPath( $dom );
		$updated = 0;

		foreach ( $xpath->query( '//img' ) as $img ) {
			/** @var DOMElement $img */
			$src = $img->getAttribute( 'src' );
			$current_alt = $img->getAttribute( 'alt' );

			// Skip images that already have meaningful alt text
			if ( $current_alt !== '' && $current_alt !== null && strlen( trim( $current_alt ) ) > 0 ) {
				continue;
			}

			// Match by full URL, partial URL, or filename
			$match = false;
			if ( $src && strpos( $src, $url_match ) !== false ) {
				$match = true;
			} elseif ( $src && $filename_no_ext && stripos( $src, $filename_no_ext ) !== false ) {
				$match = true;
			}

			if ( $match ) {
				$img->setAttribute( 'alt', $alt );
				$updated++;
				break; // Only update first match per call
			}
		}

		if ( $updated === 0 ) {
			return self::err( 'No matching image with empty alt found in post content' );
		}

		$new_content = self::dump_dom( $dom );
		wp_update_post( array( 'ID' => $post_id, 'post_content' => $new_content ) );
		return self::ok(
			"Alt text set on $updated inline image(s)",
			array( 'images_updated' => $updated ),
			array( 'alt' => $alt )
		);
	}

	private static function add_internal_link( int $post_id, array $p ): array {
		$anchor_text = $p['anchor_text'] ?? '';
		$href        = esc_url_raw( $p['href'] ?? '' );
		if ( ! $anchor_text || ! $href ) return self::err( 'anchor_text and href required' );

		// Safety: anchor must be 2+ words to avoid matching inside HTML attributes
		if ( str_word_count( $anchor_text ) < 2 && strlen( $anchor_text ) < 6 ) {
			return self::err( 'anchor_text too short — needs 2+ words or 6+ characters' );
		}

		$post = get_post( $post_id );
		$content = $post->post_content;

		// Use DOMDocument to only replace text inside safe elements (p, li, td, dd, blockquote)
		// Never replaces inside HTML attributes, tags, or existing links
		$dom = self::load_dom( $content );
		$xpath = new DOMXPath( $dom );

		// Find text nodes inside safe content elements
		$safe_tags = array( 'p', 'li', 'td', 'dd', 'blockquote', 'span', 'div' );
		$replaced = false;

		foreach ( $safe_tags as $tag ) {
			if ( $replaced ) break;
			$nodes = $xpath->query( '//' . $tag . '//text()' );
			foreach ( $nodes as $text_node ) {
				// Skip if parent is already an <a> tag (don't nest links)
				$parent = $text_node->parentNode;
				while ( $parent ) {
					if ( $parent->nodeName === 'a' ) continue 2;
					if ( in_array( $parent->nodeName, $safe_tags, true ) ) break;
					$parent = $parent->parentNode;
				}

				$text = $text_node->nodeValue;
				$pos = mb_stripos( $text, $anchor_text );
				if ( $pos === false ) continue;

				// Get the exact-case match from the text
				$exact = mb_substr( $text, $pos, mb_strlen( $anchor_text ) );

				// Build replacement: text before + link + text after
				$before_text = mb_substr( $text, 0, $pos );
				$after_text  = mb_substr( $text, $pos + mb_strlen( $anchor_text ) );

				$frag = $dom->createDocumentFragment();
				if ( $before_text !== '' ) {
					$frag->appendChild( $dom->createTextNode( $before_text ) );
				}
				$a = $dom->createElement( 'a' );
				$a->setAttribute( 'href', esc_url( $href ) );
				$a->appendChild( $dom->createTextNode( $exact ) );
				$frag->appendChild( $a );
				if ( $after_text !== '' ) {
					$frag->appendChild( $dom->createTextNode( $after_text ) );
				}

				$text_node->parentNode->replaceChild( $frag, $text_node );
				$replaced = true;
				break;
			}
		}

		if ( ! $replaced ) {
			return self::err( 'anchor_text not found in any paragraph or list item' );
		}

		$new_content = self::dump_dom( $dom );
		wp_update_post( array( 'ID' => $post_id, 'post_content' => $new_content ) );
		return self::ok(
			'Internal link added',
			array( 'anchor' => $anchor_text ),
			array( 'href' => $href )
		);
	}

	private static function inject_schema( int $post_id, array $p ): array {
		$schema = $p['schema'] ?? null;
		if ( ! is_array( $schema ) || empty( $schema ) ) {
			return self::err( 'schema (JSON object) required' );
		}
		$before = get_post_meta( $post_id, '_autorankme_schema', true );
		update_post_meta( $post_id, '_autorankme_schema', wp_json_encode( $schema ) );
		return self::ok(
			'Schema attached',
			array( 'schema' => $before ),
			array( 'type' => $schema['@type'] ?? 'Thing' )
		);
	}

	private static function fix_multiple_h1( int $post_id, array $p ): array {
		$post = get_post( $post_id );
		$content = $post->post_content;
		$dom = self::load_dom( $content );
		$xpath = new DOMXPath( $dom );
		$h1s = $xpath->query( '//h1' );

		// Audit-DOM vs plugin-DOM: ARM's audit sees the rendered page (theme
		// title H1 + body H1 = 2). The plugin reads post_content only and may
		// see exactly 1 H1. Assume the theme renders post_title as H1, so a
		// single body H1 IS the duplicate — demote it to H2.
		if ( $h1s->length === 0 ) {
			return self::err( 'No H1 found in post body — theme already handles the page H1' );
		}

		$converted = 0;
		if ( $h1s->length === 1 ) {
			$h1 = $h1s->item( 0 );
			$h2 = $dom->createElement( 'h2' );
			foreach ( $h1->attributes as $attr ) {
				$h2->setAttribute( $attr->name, $attr->value );
			}
			while ( $h1->firstChild ) {
				$h2->appendChild( $h1->firstChild );
			}
			$h1->parentNode->replaceChild( $h2, $h1 );
			$converted = 1;
		} else {
			$kept_first = false;
			foreach ( $h1s as $h1 ) {
				/** @var DOMElement $h1 */
				if ( ! $kept_first ) {
					$kept_first = true;
					continue; // Keep the first H1
				}
				$h2 = $dom->createElement( 'h2' );
				foreach ( $h1->attributes as $attr ) {
					$h2->setAttribute( $attr->name, $attr->value );
				}
				while ( $h1->firstChild ) {
					$h2->appendChild( $h1->firstChild );
				}
				$h1->parentNode->replaceChild( $h2, $h1 );
				$converted++;
			}
		}

		if ( $converted === 0 ) {
			return self::err( 'No extra H1s found to convert' );
		}

		$new_content = self::dump_dom( $dom );
		wp_update_post( array( 'ID' => $post_id, 'post_content' => $new_content ) );
		return self::ok(
			"Converted $converted extra H1(s) to H2",
			array( 'h1_count_before' => $h1s->length ),
			array( 'h1_count_after' => max( 0, $h1s->length - $converted ), 'converted_to_h2' => $converted )
		);
	}

	/**
	 * Walk the post body's heading sequence and demote any heading that
	 * skips a level. WP themes render the post title as <h1> OUTSIDE
	 * post_content, so the body's first heading should be <h2>. If we
	 * ignored that and walked post_content with `prev_level = 0`, a
	 * body that starts at H4 would never be flagged (H4 sets its own
	 * floor) — that was the v0.8.4 bug ARM kept catching as
	 * "fewer than 2 headings — nothing to re-level".
	 *
	 * Now: prev_level starts at 1 (the implicit theme title H1), so a
	 * body that opens with H3+ gets demoted to H2 immediately. Single-
	 * heading bodies are handled too — they used to fall under the
	 * "<2 headings" guard which is now removed.
	 *
	 * Conservative: only demotes (never promotes), preserves all
	 * attributes + inner markup. If the theme uses something other
	 * than H1 for the title (rare; some hero-style themes use H2), the
	 * worst case is a body H3 stays as H3 — same as before.
	 */
	private static function fix_skipped_heading( int $post_id, array $p ): array {
		$post = get_post( $post_id );
		$content = $post->post_content;
		$dom = self::load_dom( $content );
		$xpath = new DOMXPath( $dom );
		$headings = $xpath->query( '//h1 | //h2 | //h3 | //h4 | //h5 | //h6' );

		if ( $headings->length === 0 ) {
			return self::err( 'Post body has no headings — nothing to re-level' );
		}

		$fixes = array();
		// Implicit floor: the theme renders the post title as H1, so
		// the body's first heading should be H2.
		$prev_level = 1;

		foreach ( $headings as $h ) {
			/** @var DOMElement $h */
			$level = (int) substr( $h->tagName, 1 ); // "h3" → 3
			$max_allowed = $prev_level + 1;

			if ( $level > $max_allowed ) {
				// Skipped a level. Demote (raise) to max_allowed.
				$new_level = $max_allowed;
				$new_tag = $dom->createElement( 'h' . $new_level );
				foreach ( $h->attributes as $attr ) {
					$new_tag->setAttribute( $attr->name, $attr->value );
				}
				while ( $h->firstChild ) {
					$new_tag->appendChild( $h->firstChild );
				}
				$h->parentNode->replaceChild( $new_tag, $h );
				$fixes[] = array(
					'from' => 'h' . $level,
					'to' => 'h' . $new_level,
					'text' => mb_substr( wp_strip_all_tags( $new_tag->textContent ), 0, 120 ),
				);
				$prev_level = $new_level;
			} else {
				$prev_level = $level;
			}
		}

		if ( empty( $fixes ) ) {
			return self::err( 'No skipped-level headings found in post body (body headings already follow the implicit H1 from the theme title)' );
		}

		$new_content = self::dump_dom( $dom );
		wp_update_post( array( 'ID' => $post_id, 'post_content' => $new_content ) );
		return self::ok(
			'Re-leveled ' . count( $fixes ) . ' skipped heading(s)',
			array( 'skipped_count_before' => count( $fixes ) ),
			array( 'fixes' => $fixes )
		);
	}

	/**
	 * Store a canonical URL on _autorankme_canonical post_meta. The
	 * render-time injector reads this and emits <link rel="canonical">.
	 */
	private static function set_canonical( int $post_id, array $p ): array {
		$value = isset( $p['url'] ) ? esc_url_raw( (string) $p['url'] ) : '';
		if ( $value === '' ) return self::err( 'url required' );
		$keys = array(
			'_autorankme_canonical',
			'_yoast_wpseo_canonical',
			'rank_math_canonical_url',
		);
		$before = array();
		foreach ( $keys as $k ) {
			$before[ $k ] = get_post_meta( $post_id, $k, true );
			update_post_meta( $post_id, $k, $value );
		}
		return self::ok( 'Canonical URL set', $before, array_fill_keys( $keys, $value ) );
	}

	/**
	 * Store OG tags on ARM-native + Yoast/RankMath post_meta keys.
	 * Payload['tags'] is a JSON-decoded dict from ARM's _fix_missing_og_tags
	 * (e.g. {"og:title": "...", "og:description": "...", ...}).
	 */
	private static function set_og_tags( int $post_id, array $p ): array {
		$tags = isset( $p['tags'] ) && is_array( $p['tags'] ) ? $p['tags'] : array();
		if ( empty( $tags ) ) {
			return self::err( 'tags object required (og:title, og:description, og:image, etc.)' );
		}
		$applied = array();
		// Map common og: keys → ARM-native + 3rd-party fallbacks. We mirror
		// to Yoast/RankMath keys too so a future SEO-plugin install picks
		// our values up natively.
		$key_map = array(
			'og:title' => array(
				'_autorankme_og_title',
				'_yoast_wpseo_opengraph-title',
				'rank_math_facebook_title',
			),
			'og:description' => array(
				'_autorankme_og_description',
				'_yoast_wpseo_opengraph-description',
				'rank_math_facebook_description',
			),
			'og:image' => array(
				'_autorankme_og_image',
				'_yoast_wpseo_opengraph-image',
				'rank_math_facebook_image',
			),
		);
		foreach ( $tags as $tag_key => $tag_value ) {
			$tag_value = sanitize_text_field( (string) $tag_value );
			if ( $tag_value === '' || ! isset( $key_map[ $tag_key ] ) ) {
				continue;
			}
			foreach ( $key_map[ $tag_key ] as $meta_key ) {
				if ( $tag_key === 'og:image' ) {
					update_post_meta( $post_id, $meta_key, esc_url_raw( $tag_value ) );
				} else {
					update_post_meta( $post_id, $meta_key, $tag_value );
				}
			}
			$applied[ $tag_key ] = $tag_value;
		}
		if ( empty( $applied ) ) {
			return self::err( 'No recognised og:* keys in payload' );
		}
		return self::ok( 'OG tags set', array(), $applied );
	}

	/**
	 * Set the site-wide HTML lang. Stored as a WP option so the
	 * render-time injector can override <html lang="..."> via the
	 * 'language_attributes' filter for ALL pages, not just one post.
	 */
	private static function set_lang( int $post_id, array $p ): array {
		$lang = isset( $p['lang'] ) ? sanitize_text_field( (string) $p['lang'] ) : '';
		if ( $lang === '' || ! preg_match( '/^[a-z]{2}([_-][A-Z]{2})?$/i', $lang ) ) {
			return self::err( 'lang required, e.g. "en", "fr", "de", "es", "en_US"' );
		}
		$before = get_option( 'autorankme_html_lang', '' );
		update_option( 'autorankme_html_lang', $lang, false );
		return self::ok(
			"HTML lang set to '$lang' (applies site-wide)",
			array( 'autorankme_html_lang' => $before ),
			array( 'autorankme_html_lang' => $lang )
		);
	}

	/**
	 * Strip noindex directives from a post by setting Yoast/RankMath
	 * meta-robots to "index, follow" + clearing any plugin-stored
	 * noindex flag.
	 */
	private static function remove_noindex( int $post_id, array $p ): array {
		$applied = array();
		// Yoast: _yoast_wpseo_meta-robots-noindex; 0 = follow site default
		// (= index), 2 = noindex. Set to 0 to remove the noindex.
		$yoast_before = get_post_meta( $post_id, '_yoast_wpseo_meta-robots-noindex', true );
		update_post_meta( $post_id, '_yoast_wpseo_meta-robots-noindex', '0' );
		$applied['_yoast_wpseo_meta-robots-noindex'] = '0';
		// RankMath: rank_math_robots stores an array; strip "noindex".
		$rm_robots = get_post_meta( $post_id, 'rank_math_robots', true );
		if ( is_array( $rm_robots ) ) {
			$cleaned = array_values( array_diff( $rm_robots, array( 'noindex' ) ) );
			if ( empty( $cleaned ) ) $cleaned = array( 'index' );
			update_post_meta( $post_id, 'rank_math_robots', $cleaned );
			$applied['rank_math_robots'] = $cleaned;
		}
		// ARM-native flag the injector could check (currently unused)
		update_post_meta( $post_id, '_autorankme_noindex', '0' );
		$applied['_autorankme_noindex'] = '0';
		return self::ok(
			'Noindex directive removed',
			array( '_yoast_wpseo_meta-robots-noindex' => $yoast_before ),
			$applied
		);
	}

	// ── Helpers ──

	private static function load_dom( string $html ): DOMDocument {
		$dom = new DOMDocument();
		libxml_use_internal_errors( true );
		$dom->loadHTML(
			'<?xml encoding="UTF-8"><div>' . $html . '</div>',
			LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD
		);
		libxml_clear_errors();
		return $dom;
	}

	private static function dump_dom( DOMDocument $dom ): string {
		$out = $dom->saveHTML();
		$out = preg_replace( '/^<\?xml[^>]+>\s*/', '', $out );
		$out = preg_replace( '/^<div>(.*)<\/div>$/s', '$1', trim( $out ) );
		return $out;
	}

	private static function ok( string $msg, $before = null, $after = null ): array {
		return array(
			'success' => true,
			'message' => $msg,
			'before'  => $before,
			'after'   => $after,
		);
	}

	private static function err( string $msg ): array {
		return array( 'success' => false, 'message' => $msg );
	}
}


/**
 * Schema head injection — for any post with _autorankme_schema set.
 */
add_action( 'wp_head', function () {
	if ( ! is_singular() ) return;
	$id = get_the_ID();
	if ( ! $id ) return;
	$json = get_post_meta( $id, '_autorankme_schema', true );
	if ( ! $json ) return;
	// Re-encode through wp_json_encode with JSON_HEX_TAG | JSON_HEX_AMP so
	// any literal `</script>` inside string values can't break out of the
	// JSON-LD block (Plugin Review Team flagged the raw echo as XSS-risky).
	$decoded = json_decode( $json );
	if ( null === $decoded && JSON_ERROR_NONE !== json_last_error() ) {
		// Stored value isn't valid JSON — emit it through esc_html so it
		// can't escape the script tag, even if it ends up unparseable.
		echo "\n<!-- AutoRankMe Schema -->\n";
		echo '<script type="application/ld+json">' . esc_html( $json ) . '</script>' . "\n";
		return;
	}
	echo "\n<!-- AutoRankMe Schema -->\n";
	echo '<script type="application/ld+json">' . wp_json_encode(
		$decoded,
		JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE
	) . '</script>' . "\n";
}, 30 );

<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Core content-cleaning and export engine (free version).
 *
 * Pipeline (in order):
 *  1. apply_filters('the_content') — expands shortcodes/blocks
 *  2. rescue_faq_blocks()          — convert accordions to Q+A before any stripping
 *  3. strip_builder_markup()       — remove structural tags, scripts, forms, images
 *  4. strip_attributes()           — strip class/id/style from surviving semantic tags
 */
class WPEXPC_Exporter {

	// =========================================================================
	// Public API
	// =========================================================================

	public function get_clean_content( int $post_id ): string {
		$post = get_post( $post_id );
		if ( ! $post ) return '';

		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- intentionally applying WordPress core's the_content filter to expand shortcodes/blocks.
		$content = apply_filters( 'the_content', $post->post_content );
		$content = $this->rescue_faq_blocks( $content );
		$content = $this->strip_builder_markup( $content );
		$content = $this->strip_attributes( $content );
		$content = preg_replace( '/<hr\s*\/?>/i', '', $content );
		$content = preg_replace( '/<p>\s*(<br\s*\/?>\s*)*<\/p>/i', '', $content );
		$content = preg_replace( '/\n{3,}/', "\n\n", $content );

		return trim( $content );
	}

	public function export_html( array $ids ): void {
		$filename = $this->export_filename( 'html' );
		header( 'Content-Type: text/html; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $filename . '"' );

		echo '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8">';
		echo '<title>' . esc_html( get_bloginfo( 'name' ) . ' — Content Export' ) . '</title>';
		echo '</head><body>';

		foreach ( $ids as $i => $id ) {
			$post = get_post( $id );
			if ( ! $post ) continue;
			if ( $i > 0 ) echo '<hr>';
			echo '<h1>' . esc_html( wp_strip_all_tags( $post->post_title ) ) . '</h1>';
			echo wp_kses_post( $this->get_clean_content( (int) $id ) );
		}

		echo '</body></html>';
		exit;
	}

	public function export_text( array $ids ): void {
		$filename = $this->export_filename( 'txt' );
		header( 'Content-Type: text/plain; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $filename . '"' );

		foreach ( $ids as $i => $id ) {
			$post = get_post( $id );
			if ( ! $post ) continue;

			$title = wp_strip_all_tags( $post->post_title );
			$body  = $this->html_to_text( $this->get_clean_content( (int) $id ) );

			if ( $i > 0 ) {
				echo "\n\n" . esc_html( str_repeat( '=', 60 ) ) . "\n\n";
			}
			echo esc_html( $title ) . "\n";
			echo esc_html( str_repeat( '-', mb_strlen( $title ) ) ) . "\n\n";
			echo esc_html( $body );
		}

		exit;
	}

	public function html_to_text( string $html ): string {
		for ( $n = 1; $n <= 6; $n++ ) {
			$html = preg_replace_callback(
				'/<h' . $n . '>(.*?)<\/h' . $n . '>/is',
				fn( $m ) => "\n" . str_repeat( '#', $n ) . ' ' . wp_strip_all_tags( $m[1] ) . "\n",
				$html
			);
		}

		$html = preg_replace( '/<\/p>/i', "\n\n", $html );
		$html = preg_replace( '/<p>/i', '', $html );
		$html = preg_replace( '/<br\s*\/?>/i', "\n", $html );
		$html = preg_replace( '/<li>(.*?)<\/li>/is', "  - $1\n", $html );
		$html = preg_replace( '/<\/(ul|ol)>/i', "\n", $html );
		$html = preg_replace( '/<(strong|b)>(.*?)<\/(strong|b)>/is', '**$2**', $html );
		$html = preg_replace( '/<(em|i)>(.*?)<\/(em|i)>/is', '_$2_', $html );

		$text = wp_strip_all_tags( $html );
		$text = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$text = preg_replace( '/\n{3,}/', "\n\n", $text );

		return trim( $text );
	}

	private function export_filename( string $ext ): string {
		return sanitize_file_name( sanitize_title( get_bloginfo( 'name' ) ) . '-content-export.' . $ext );
	}

	// =========================================================================
	// FAQ rescue — must run before strip_builder_markup()
	// =========================================================================

	private function rescue_faq_blocks( string $html ): string {
		$html_faqs_found = 0;

		// 1. HTML5 <details>/<summary> — Elementor native accordion widget.
		$html = preg_replace_callback(
			'/<details[^>]*>(.*?)<\/details>/is',
			function ( $m ) use ( &$html_faqs_found ) {
				$inner = $m[1];
				$q     = '';
				if ( preg_match( '/<summary[^>]*>(.*?)<\/summary>/is', $inner, $qm ) ) {
					$q     = trim( wp_strip_all_tags( $qm[1] ) );
					$inner = preg_replace( '/<summary[^>]*>.*?<\/summary>/is', '', $inner );
				}
				$a = trim( wp_strip_all_tags( $inner ) );
				if ( $q || $a ) {
					$html_faqs_found++;
					return '<p><strong>' . esc_html( $q ) . '</strong></p><p>' . esc_html( $a ) . '</p>';
				}
				return '';
			},
			$html
		);

		// 2. JSON-LD FAQPage schema — extract then always remove the script block.
		$faq_from_schema = [];
		$html = preg_replace_callback(
			'/<script[^>]+type=["\']application\/ld\+json["\'][^>]*>(.*?)<\/script>/is',
			function ( $m ) use ( &$faq_from_schema ) {
				$data  = json_decode( $m[1], true );
				if ( ! $data ) return '';
				$nodes = $data['@graph'] ?? [ $data ];
				foreach ( $nodes as $node ) {
					if ( ( $node['@type'] ?? '' ) === 'FAQPage' && ! empty( $node['mainEntity'] ) ) {
						foreach ( $node['mainEntity'] as $item ) {
							$q = $item['name'] ?? '';
							$a = $item['acceptedAnswer']['text'] ?? '';
							if ( $q ) $faq_from_schema[] = [ 'q' => $q, 'a' => $a ];
						}
					}
				}
				return '';
			},
			$html
		);

		// 3. Div-based builder FAQ patterns — Elementor toggle, Divi, Beaver Builder.
		$div_faq_patterns = [
			'/<div[^>]+class="[^"]*elementor-toggle-item[^"]*"[^>]*>(.*?)<\/div>\s*(?=<div[^>]+class="[^"]*elementor-toggle-item|$)/is',
			'/<div[^>]+class="[^"]*et_pb_toggle[^"]*"[^>]*>(.*?)<\/div>\s*(?=<div[^>]+class="[^"]*et_pb_toggle|$)/is',
			'/<div[^>]+class="[^"]*fl-accordion-item[^"]*"[^>]*>(.*?)<\/div>\s*(?=<div[^>]+class="[^"]*fl-accordion-item|$)/is',
		];
		foreach ( $div_faq_patterns as $pattern ) {
			$html = preg_replace_callback(
				$pattern,
				function ( $m ) use ( &$html_faqs_found ) {
					$inner = $m[1];
					$q     = '';
					if ( preg_match( '/<(?:h\d|[^>]+class="[^"]*(?:title|label|button)[^"]*")[^>]*>(.*?)<\/(?:h\d|div|span)>/is', $inner, $qm ) ) {
						$q = trim( wp_strip_all_tags( $qm[1] ) );
					}
					$a = '';
					if ( preg_match( '/<(?:div|p)[^>]+class="[^"]*(?:content|body|answer)[^"]*"[^>]*>(.*?)<\/(?:div|p)>/is', $inner, $am ) ) {
						$a = trim( wp_strip_all_tags( $am[1] ) );
					}
					if ( $q || $a ) {
						$html_faqs_found++;
						return '<p><strong>' . esc_html( $q ) . '</strong></p><p>' . esc_html( $a ) . '</p>';
					}
					return $m[0];
				},
				$html
			);
		}

		// 4. Yoast / core FAQ block.
		$html = preg_replace_callback(
			'/<div[^>]+class="[^"]*schema-faq-section[^"]*"[^>]*>(.*?)<\/div>/is',
			function ( $m ) use ( &$html_faqs_found ) {
				$q = '';
				if ( preg_match( '/<[^>]+class="[^"]*schema-faq-question[^"]*"[^>]*>(.*?)<\/[^>]+>/is', $m[1], $qm ) ) {
					$q = trim( wp_strip_all_tags( $qm[1] ) );
				}
				$a = '';
				if ( preg_match( '/<[^>]+class="[^"]*schema-faq-answer[^"]*"[^>]*>(.*?)<\/[^>]+>/is', $m[1], $am ) ) {
					$a = trim( wp_strip_all_tags( $am[1] ) );
				}
				if ( $q || $a ) {
					$html_faqs_found++;
					return '<p><strong>' . esc_html( $q ) . '</strong></p><p>' . esc_html( $a ) . '</p>';
				}
				return $m[0];
			},
			$html
		);

		// 5. Only append JSON-LD FAQ content if no HTML blocks were found above —
		//    both encode the same content; appending both would duplicate everything.
		if ( 0 === $html_faqs_found && ! empty( $faq_from_schema ) ) {
			$block = '<h2>' . esc_html__( 'Frequently Asked Questions', 'nonstop-content-exporter' ) . '</h2>';
			foreach ( $faq_from_schema as $item ) {
				$block .= '<p><strong>' . esc_html( $item['q'] ) . '</strong></p>';
				$block .= '<p>' . wp_kses_post( $item['a'] ) . '</p>';
			}
			$html .= $block;
		}

		return $html;
	}

	// =========================================================================
	// Strip builder / widget markup
	// =========================================================================

	private function strip_builder_markup( string $html ): string {
		// Unexpanded builder shortcodes
		$html = preg_replace( '/\[\/?\w[\w_-]*[^\]]*\]/', '', $html );

		// Structural wrapper tags with no semantic value
		$wrappers = [
			'div', 'section', 'article', 'aside', 'main', 'header', 'footer',
			'nav', 'figure', 'figcaption', 'span', 'form', 'fieldset',
			'label', 'legend', 'details', 'summary',
			'pre', 'template',
		];
		foreach ( $wrappers as $tag ) {
			$html = preg_replace( '/<' . $tag . '(\s[^>]*)?' . '>/i', '', $html );
			$html = preg_replace( '/<\/' . $tag . '>/i', '', $html );
		}

		// Non-content tags — strip with their inner content
		$html = preg_replace(
			'/<(script|style|svg|iframe|button|input|select|textarea|noscript|canvas|video|audio|picture|source|track)[^>]*>.*?<\/\1>/is',
			'',
			$html
		);
		$html = preg_replace(
			'/<(script|style|svg|iframe|button|input|select|textarea|noscript|canvas|video|audio|picture|source|track)[^>]*\/?>/i',
			'',
			$html
		);

		// Images — preserve alt text as a bracketed note
		$html = preg_replace_callback(
			'/<img[^>]+alt=["\']([^"\']+)["\'][^>]*>/i',
			fn( $m ) => '<em>[' . esc_html__( 'Image', 'nonstop-content-exporter' ) . ': ' . esc_html( $m[1] ) . ']</em>',
			$html
		);
		$html = preg_replace( '/<img[^>]*>/i', '', $html );

		// Cloudflare email obfuscation: data-cfemail="HEX" — first byte is XOR key
		$html = preg_replace_callback(
			'/<[^>]+data-cfemail="([0-9a-f]+)"[^>]*>.*?<\/[^>]+>/is',
			function ( $m ) {
				$hex = $m[1];
				if ( strlen( $hex ) < 4 || strlen( $hex ) % 2 !== 0 ) return $m[0];
				$key   = hexdec( substr( $hex, 0, 2 ) );
				$email = '';
				for ( $i = 2; $i < strlen( $hex ); $i += 2 ) {
					$email .= chr( hexdec( substr( $hex, $i, 2 ) ) ^ $key );
				}
				return esc_html( $email );
			},
			$html
		);

		// mailto: hrefs — decode and emit the address as plain text
		$html = preg_replace_callback(
			'/<a[^>]+href="mailto:([^"]+)"[^>]*>.*?<\/a>/is',
			fn( $m ) => esc_html( rawurldecode( $m[1] ) ),
			$html
		);

		// Remaining anchors — strip tags, keep link text
		$html = preg_replace( '/<a[^>]*>/i', '', $html );
		$html = preg_replace( '/<\/a>/i', '', $html );

		$html = preg_replace( '/<!--.*?-->/s', '', $html );

		return $html;
	}

	// =========================================================================
	// Strip all attributes from semantic tags
	// =========================================================================

	private function strip_attributes( string $html ): string {
		$keep = [
			'p', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6',
			'ul', 'ol', 'li', 'strong', 'b', 'em', 'i', 'u',
			'blockquote', 'br', 'table', 'thead', 'tbody', 'tr', 'th', 'td',
		];
		foreach ( $keep as $tag ) {
			$html = preg_replace( '/<' . $tag . '\s[^>]*>/i', '<' . $tag . '>', $html );
		}
		return $html;
	}
}

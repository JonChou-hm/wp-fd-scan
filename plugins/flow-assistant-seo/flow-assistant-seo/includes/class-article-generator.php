<?php
namespace FlowAssistantSEO;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Creates a WordPress draft from an article generated in the browser.
 * Nothing sent by the browser is trusted: every field is cleaned here.
 */
class Article_Generator {

	const MAX_CONTENT_LENGTH = 200000;

	public static function allowed_html() {
		return array(
			'h2'         => array(),
			'h3'         => array(),
			'h4'         => array(),
			'p'          => array(),
			'ul'         => array(),
			'ol'         => array(),
			'li'         => array(),
			'strong'     => array(),
			'em'         => array(),
			'br'         => array(),
			'blockquote' => array(),
		);
	}

	private static function clean_html( $html ) {
		$html = preg_replace( '#<(script|style)\b[^>]*>.*?</\1>#is', '', $html );
		$html = preg_replace( '#<(/?)h1\b#i', '<$1h2', $html );
		$html = preg_replace( '#<(/?)h[56]\b#i', '<$1h4', $html );
		return trim( wp_kses( $html, self::allowed_html() ) );
	}

	/**
	 * Turns the FAQ section into questions the reader opens with a click (HTML details tags,
	 * understood by every editor and theme). The section is the last h2 that names a FAQ;
	 * it is changed only if all its h3 are questions (ending with "?") and there are at least two.
	 */
	private static function faq_accordion( $html ) {
		if ( ! preg_match_all( '#<h2>(.*?)</h2>#is', $html, $headings, PREG_OFFSET_CAPTURE | PREG_SET_ORDER ) ) {
			return $html;
		}
		$faq = -1;
		foreach ( $headings as $i => $heading ) {
			if ( preg_match( '/\b(faq|questions?|perguntas?|preguntas?)\b/iu', wp_strip_all_tags( $heading[1][0] ) ) ) {
				$faq = $i;
			}
		}
		if ( $faq < 0 ) {
			return $html;
		}
		$start = $headings[ $faq ][0][1] + strlen( $headings[ $faq ][0][0] );
		$end   = isset( $headings[ $faq + 1 ] ) ? $headings[ $faq + 1 ][0][1] : strlen( $html );
		$parts = preg_split( '#<h3>(.*?)</h3>#is', substr( $html, $start, $end - $start ), -1, PREG_SPLIT_DELIM_CAPTURE );
		if ( count( $parts ) < 5 ) {
			return $html;
		}
		$section = $parts[0];
		for ( $i = 1; $i < count( $parts ); $i += 2 ) {
			$question = trim( $parts[ $i ] );
			$answer   = trim( isset( $parts[ $i + 1 ] ) ? $parts[ $i + 1 ] : '' );
			if ( '?' !== mb_substr( rtrim( wp_strip_all_tags( $question ) ), -1 ) || '' === trim( wp_strip_all_tags( $answer ) ) ) {
				return $html;
			}
			$section .= '<details><summary>' . $question . '</summary>' . $answer . '</details>';
		}
		return substr( $html, 0, $start ) . $section . substr( $html, $end );
	}

	/**
	 * Alternative text of the featured image: filled with the main keyword only when the
	 * image has none. The image belongs to the media library and may be used elsewhere,
	 * so an existing text is never replaced.
	 */
	public static function fill_image_alt( $image_id, $text ) {
		$text = sanitize_text_field( $text );
		if ( ! $image_id || '' === $text || '' !== trim( (string) get_post_meta( $image_id, '_wp_attachment_image_alt', true ) ) ) {
			return false;
		}
		update_post_meta( $image_id, '_wp_attachment_image_alt', $text );
		return true;
	}

	private static function limit( $text, $max ) {
		if ( mb_strlen( $text ) <= $max ) {
			return $text;
		}
		$cut = mb_substr( $text, 0, $max );
		if ( preg_match( '/^(.*)\s/us', $cut, $match ) && mb_strlen( $match[1] ) > $max * 0.6 ) {
			$cut = $match[1];
		}
		return rtrim( $cut, ' ,;:-' );
	}

	/**
	 * SEO title, meta description and main keyword, cleaned: plain text, with
	 * a margin above the usual limits (60 and 155 characters).
	 */
	public static function seo_fields( $seo_title, $description, $keyword ) {
		return array(
			'seo_title'   => self::limit( sanitize_text_field( (string) $seo_title ), 70 ),
			'description' => self::limit( sanitize_text_field( (string) $description ), 170 ),
			'keyword'     => self::limit( sanitize_text_field( (string) $keyword ), 100 ),
		);
	}

	public static function create( array $data ) {
		// A long article is about 15 000 characters: anything far bigger is not a generated article.
		if ( isset( $data['content_html'] ) && strlen( (string) $data['content_html'] ) > self::MAX_CONTENT_LENGTH ) {
			return new \WP_Error( 'flow_assistant_seo_too_long', __( 'The article is too long to be saved. Choose a shorter length and try again.', 'flow-assistant-seo' ), array( 'status' => 413 ) );
		}

		$title   = isset( $data['title'] ) ? sanitize_text_field( (string) $data['title'] ) : '';
		$content = isset( $data['content_html'] ) ? self::clean_html( (string) $data['content_html'] ) : '';

		if ( '' === $title || '' === trim( wp_strip_all_tags( $content ) ) ) {
			return new \WP_Error( 'flow_assistant_seo_empty', __( 'The article is empty.', 'flow-assistant-seo' ), array( 'status' => 400 ) );
		}

		if ( ! empty( Settings::get()['faq_accordion'] ) ) {
			$content = self::faq_accordion( $content );
		}

		$slug = sanitize_title( isset( $data['slug'] ) ? (string) $data['slug'] : '' );
		if ( '' === $slug ) {
			$slug = sanitize_title( $title );
		}

		$fields    = self::seo_fields(
			isset( $data['seo_title'] ) ? $data['seo_title'] : '',
			isset( $data['meta_description'] ) ? $data['meta_description'] : '',
			isset( $data['focus_keyword'] ) ? $data['focus_keyword'] : ''
		);
		$seo_title = $fields['seo_title'];
		$meta      = $fields['description'];
		$focus     = $fields['keyword'];

		$language = isset( $data['language'] ) ? (string) $data['language'] : '';
		if ( ! array_key_exists( $language, Settings::languages() ) ) {
			$language = Settings::get()['language'];
		}

		$category_id   = isset( $data['category_id'] ) ? absint( $data['category_id'] ) : 0;
		$category      = $category_id ? get_term( $category_id, 'category' ) : null;
		$category_name = '';
		if ( $category instanceof \WP_Term ) {
			$category_name = wp_specialchars_decode( $category->name, ENT_QUOTES );
		} else {
			$category_id = 0;
		}

		// Featured image: it must be a landscape image the user is allowed to use.
		$image_id    = isset( $data['featured_image_id'] ) ? absint( $data['featured_image_id'] ) : 0;
		$image_error = '';
		if ( $image_id ) {
			if ( 'attachment' !== get_post_type( $image_id ) || ! wp_attachment_is_image( $image_id ) || ! current_user_can( 'edit_post', $image_id ) ) {
				$image_error = __( 'The image was not used: it is not available.', 'flow-assistant-seo' );
			} else {
				$image_meta = wp_get_attachment_metadata( $image_id );
				if ( is_array( $image_meta ) && isset( $image_meta['width'], $image_meta['height'] ) && (int) $image_meta['width'] <= (int) $image_meta['height'] ) {
					$image_error = __( 'The image was not used: it is not a landscape image (wider than tall).', 'flow-assistant-seo' );
				}
			}
			if ( '' !== $image_error ) {
				$image_id = 0;
			}
		}

		$post = array(
			'post_type'    => 'post',
			'post_status'  => 'draft',
			'post_title'   => $title,
			'post_name'    => $slug,
			'post_content' => $content,
			'post_author'  => get_current_user_id(),
		);
		if ( $category_id ) {
			$post['post_category'] = array( $category_id );
		}

		// With Elementor, the article is also built as widgets. The classic content stays as a fallback.
		$elementor_meta = array();
		if ( ! empty( $data['elementor'] ) && Elementor_Builder::is_active() ) {
			try {
				$elementor_meta = Elementor_Builder::create( $title, $content, (int) Settings::get()['elementor_model'] );
			} catch ( \Throwable $e ) {
				$elementor_meta = array();
			}
		}

		// Saved together with the post, so that SEO plugins see the values from the first save.
		$post['meta_input'] = array_merge(
			array(
				'_flow_assistant_seo_title'       => $seo_title,
				'_flow_assistant_seo_description' => $meta,
				'_flow_assistant_seo_keyword'     => $focus,
				'_flow_assistant_seo_language'    => $language,
			),
			Seo_Adapter::meta( $seo_title, $meta, $focus ),
			$elementor_meta,
			$image_id ? array( '_thumbnail_id' => $image_id ) : array()
		);

		$post_id = wp_insert_post( wp_slash( $post ), true );
		if ( is_wp_error( $post_id ) ) {
			return new \WP_Error( 'flow_assistant_seo_insert', $post_id->get_error_message(), array( 'status' => 500 ) );
		}

		if ( $image_id ) {
			self::fill_image_alt( $image_id, '' !== $focus ? $focus : $title );
		}

		return array(
			'post_id'          => $post_id,
			'edit_url'         => get_edit_post_link( $post_id, 'raw' ),
			'title'            => $title,
			'slug'             => $slug,
			'seo_title'        => $seo_title,
			'meta_description' => $meta,
			'focus_keyword'    => $focus,
			'category'         => $category_name,
			'language'         => $language,
			'seo_plugins'      => Seo_Adapter::labels(),
			'image_set'        => (bool) $image_id,
			'image_error'      => $image_error,
			'elementor_url'    => empty( $elementor_meta ) ? '' : admin_url( 'post.php?post=' . $post_id . '&action=elementor' ),
		);
	}
}

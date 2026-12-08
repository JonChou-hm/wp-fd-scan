<?php
/**
 * Alt text: where an image's description lives, and writing it there.
 *
 * WordPress keeps an image's alt text in two places, and which one a visitor
 * gets depends on how the image reached the page:
 *
 *   - An Image block (or the classic editor) copies the alt into the post's
 *     own HTML when the image is inserted. Filling the media library field
 *     afterwards does not change that copy; the page keeps alt="".
 *   - A featured image, a gallery, an Elementor image widget and most theme
 *     output print the media library field (_wp_attachment_image_alt) at the
 *     moment the page is shown.
 *
 * So an apply writes both, but only where each is empty: the alt attribute on
 * this image's tags in this post's content, and the media library field. A
 * description a person already wrote is never replaced. Rollback removes
 * exactly what was written — it does not restore a whole revision, which
 * would also throw away anything the editor changed since.
 *
 * @package StudioMeta_SEO_Audit_Fix
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SMSEO_Alt {

	const META_KEY = '_wp_attachment_image_alt';

	/**
	 * Give an image with no alt attribute its media library description.
	 *
	 * Divi 5 prints an image module's <img> with no alt at all when the module
	 * has none of its own, and keeps the module in block data the content edit
	 * cannot reach. On rds-persian.ca an applied description therefore went
	 * into the media library and never reached the page. Only a tag with no
	 * alt attribute is filled: alt="" is how an editor marks an image as
	 * decorative, and that choice stays.
	 *
	 * @param string $tag           The <img> tag.
	 * @param string $context       Where it is being shown.
	 * @param int    $attachment_id Its media library entry (0 when unknown).
	 */
	public static function fill_missing_alt( $tag, $context, $attachment_id ) {
		unset( $context );
		if ( ! $attachment_id || preg_match( '/\salt\s*=/i', (string) $tag ) ) {
			return $tag;
		}
		$alt = trim( (string) get_post_meta( (int) $attachment_id, self::META_KEY, true ) );
		return '' === $alt ? $tag : self::with_alt( $tag, $alt );
	}

	/**
	 * The image regardless of size variant: host without www, path without
	 * -1024x683 or -scaled, no query. Same as imageKey() in the backend.
	 */
	public static function image_key( $src ) {
		$parts = wp_parse_url( (string) $src );
		if ( empty( $parts['path'] ) ) {
			return (string) $src;
		}
		$host = isset( $parts['host'] ) ? strtolower( preg_replace( '/^www\./i', '', $parts['host'] ) ) : strtolower( preg_replace( '/^www\./i', '', (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) );
		$path = preg_replace( '/-\d{2,5}x\d{2,5}(?=\.[a-z0-9]+$)/i', '', $parts['path'] );
		$path = preg_replace( '/-scaled(?=\.[a-z0-9]+$)/i', '', $path );
		return $host . $path;
	}

	/** The media library entry for the image, or 0. */
	public static function attachment_id( array $target ) {
		$id = isset( $target['attachment_id'] ) ? (int) $target['attachment_id'] : 0;
		if ( $id && 'attachment' === get_post_type( $id ) ) {
			return $id;
		}
		$src = isset( $target['src'] ) ? (string) $target['src'] : '';
		if ( '' === $src ) {
			return 0;
		}
		$id = attachment_url_to_postid( $src );
		if ( ! $id ) {
			// attachment_url_to_postid knows only the original file's address,
			// and pages show a resized copy.
			$original = preg_replace( '/-\d{2,5}x\d{2,5}(?=\.[a-z0-9]+(\?.*)?$)/i', '', $src );
			$id       = attachment_url_to_postid( $original );
			if ( ! $id ) {
				$id = attachment_url_to_postid( preg_replace( '/(?=\.[a-z0-9]+(\?.*)?$)/i', '-scaled', $original, 1 ) );
			}
		}
		return (int) $id;
	}

	/**
	 * Find this image's <img> tags in some HTML.
	 *
	 * @return array<int,array{0:string,1:int}> Each tag and its byte offset.
	 */
	private static function find_tags( $html, $attachment_id, $key ) {
		$found = array();
		if ( ! preg_match_all( '/<img\b[^>]*>/i', (string) $html, $m, PREG_OFFSET_CAPTURE ) ) {
			return $found;
		}
		foreach ( $m[0] as $hit ) {
			$tag = $hit[0];
			$is  = false;
			if ( $attachment_id && preg_match( '/\sclass\s*=\s*(["\'])[^"\']*\bwp-image-' . (int) $attachment_id . '\b/i', $tag ) ) {
				$is = true;
			} elseif ( preg_match( '/\ssrc\s*=\s*(["\'])(.*?)\1/i', $tag, $src ) && self::image_key( html_entity_decode( $src[2], ENT_QUOTES ) ) === $key ) {
				$is = true;
			}
			if ( $is ) {
				$found[] = $hit;
			}
		}
		return $found;
	}

	/** The alt attribute of one tag: a string, or null when there is none. */
	private static function tag_alt( $tag ) {
		if ( preg_match( '/\salt\s*=\s*(["\'])(.*?)\1/is', $tag, $m ) ) {
			return html_entity_decode( $m[2], ENT_QUOTES );
		}
		return null;
	}

	/** The same tag with this alt attribute, replacing any there was. */
	private static function with_alt( $tag, $alt ) {
		$attr = ' alt="' . esc_attr( $alt ) . '"';
		if ( preg_match( '/\salt\s*=\s*(["\']).*?\1/is', $tag ) ) {
			return preg_replace( '/\salt\s*=\s*(["\']).*?\1/is', $attr, $tag, 1 );
		}
		return preg_replace( '/^<img\b/i', '<img' . $attr, $tag, 1 );
	}

	/** Content edits are skipped on Elementor pages, which do not render post_content. */
	private static function edits_content( $post ) {
		return ! SMSEO_Content_Source::is_elementor_page( (int) $post->ID );
	}

	/**
	 * What a visitor gets for this image on this page now.
	 *
	 * The post's own copy when the image is in its content, otherwise the
	 * media library field. Null when the image is in neither — then there is
	 * nothing this plugin can write.
	 *
	 * @return string|null
	 */
	public static function current( $post, array $target ) {
		$attachment_id = self::attachment_id( $target );
		$key           = isset( $target['key'] ) ? (string) $target['key'] : self::image_key( isset( $target['src'] ) ? $target['src'] : '' );

		if ( self::edits_content( $post ) ) {
			$tags = self::find_tags( $post->post_content, $attachment_id, $key );
			if ( $tags ) {
				foreach ( $tags as $hit ) {
					$alt = self::tag_alt( $hit[0] );
					if ( null !== $alt && '' !== trim( $alt ) ) {
						return $alt;
					}
				}
				return '';
			}
		}
		if ( $attachment_id ) {
			return (string) get_post_meta( $attachment_id, self::META_KEY, true );
		}
		return null;
	}

	/**
	 * Write the description where it is missing.
	 *
	 * @return array{content:bool,meta:bool,attachment_id:int}|WP_Error
	 */
	public static function write( $post, array $target, $alt ) {
		$alt = trim( wp_strip_all_tags( (string) $alt ) );
		if ( '' === $alt ) {
			return new WP_Error( 'empty_alt', __( 'The suggested description is empty, so nothing was changed.', 'studiometa-seo-audit-fix' ) );
		}

		$attachment_id = self::attachment_id( $target );
		$key           = isset( $target['key'] ) ? (string) $target['key'] : self::image_key( isset( $target['src'] ) ? $target['src'] : '' );
		$done          = array( 'content' => false, 'meta' => false, 'attachment_id' => $attachment_id );

		if ( self::edits_content( $post ) ) {
			$content = self::replace_alts( $post->post_content, $attachment_id, $key, '', $alt );
			if ( $content !== $post->post_content ) {
				$saved = wp_update_post( wp_slash( array( 'ID' => $post->ID, 'post_content' => $content ) ), true );
				if ( is_wp_error( $saved ) ) {
					return $saved;
				}
				$done['content'] = true;
			}
		}

		if ( $attachment_id && current_user_can( 'edit_post', $attachment_id )
			&& '' === trim( (string) get_post_meta( $attachment_id, self::META_KEY, true ) ) ) {
			update_post_meta( $attachment_id, self::META_KEY, wp_slash( $alt ) );
			$done['meta'] = true;
		}

		if ( ! $done['content'] && ! $done['meta'] ) {
			return new WP_Error( 'image_not_found', __( 'This image was not found in the page content or the media library, so there was nowhere to put the description. It may come from your theme.', 'studiometa-seo-audit-fix' ) );
		}
		return $done;
	}

	/**
	 * Undo a write: remove the description from wherever it was put, but only
	 * where it still reads exactly as written. A description someone has
	 * since edited is theirs.
	 */
	public static function undo( $post, array $target, $alt ) {
		$attachment_id = self::attachment_id( $target );
		$key           = isset( $target['key'] ) ? (string) $target['key'] : self::image_key( isset( $target['src'] ) ? $target['src'] : '' );

		if ( ! empty( $target['content_written'] ) && self::edits_content( $post ) ) {
			$content = self::replace_alts( $post->post_content, $attachment_id, $key, $alt, '' );
			if ( $content !== $post->post_content ) {
				$saved = wp_update_post( wp_slash( array( 'ID' => $post->ID, 'post_content' => $content ) ), true );
				if ( is_wp_error( $saved ) ) {
					return $saved;
				}
			}
		}
		if ( ! empty( $target['meta_written'] ) && $attachment_id
			&& (string) get_post_meta( $attachment_id, self::META_KEY, true ) === (string) $alt ) {
			update_post_meta( $attachment_id, self::META_KEY, '' );
		}
		return true;
	}

	/**
	 * Set the alt on this image's tags whose alt currently equals $from
	 * ('' also matches a missing attribute). Inside an Image block the alt is
	 * read from this attribute, so the block stays valid.
	 */
	private static function replace_alts( $html, $attachment_id, $key, $from, $to ) {
		$tags = self::find_tags( $html, $attachment_id, $key );
		// Back to front, so earlier offsets stay right as lengths change.
		foreach ( array_reverse( $tags ) as $hit ) {
			$alt = self::tag_alt( $hit[0] );
			$now = null === $alt ? '' : trim( $alt );
			if ( $now !== trim( (string) $from ) ) {
				continue;
			}
			$html = substr_replace( $html, self::with_alt( $hit[0], $to ), $hit[1], strlen( $hit[0] ) );
		}
		return $html;
	}
}

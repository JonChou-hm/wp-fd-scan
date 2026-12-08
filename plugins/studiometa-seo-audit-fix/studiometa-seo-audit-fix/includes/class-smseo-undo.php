<?php
/**
 * Undo one change, and only that change.
 *
 * Undo used to restore the whole WordPress revision saved before a change (the
 * whole Elementor tree on those pages). Everything written afterwards went with
 * it: the author's own edits and every later suggestion, while the history
 * still listed them as applied.
 *
 * What is kept instead, for each part of the page a change touched, is the
 * stretch of text it replaced, what it put there and a little of what stood on
 * both sides. Undo swaps that stretch back where it still reads as written. If
 * it was edited since, nothing is changed and the owner is told.
 *
 * @package StudioMeta_SEO_Audit_Fix
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SMSEO_Undo {

	/** Bytes of surrounding text kept on each side. */
	const CONTEXT = 300;

	/** The shortest text that is trusted to find its own place again. */
	const MIN_NEEDLE = 24;

	/** The parts of a post this plugin writes, as they are stored right now. */
	public static function capture( $post_id ) {
		clean_post_cache( (int) $post_id );
		$post = get_post( (int) $post_id );
		return array(
			'post_title'   => $post ? (string) $post->post_title : '',
			'post_excerpt' => $post ? (string) $post->post_excerpt : '',
			'post_content' => $post ? (string) $post->post_content : '',
			'elementor'    => (string) get_post_meta( (int) $post_id, '_elementor_data', true ),
		);
	}

	/**
	 * What turns $after back into $before.
	 *
	 * @param array      $before A capture() from before the write.
	 * @param array      $after  A capture() from after it.
	 * @param array|null $only   Limit to these parts.
	 * @return array{parts:array} No parts: the change was not to the post itself.
	 */
	public static function diff( array $before, array $after, $only = null ) {
		$parts = array();
		foreach ( $before as $part => $old ) {
			if ( ! isset( $after[ $part ] ) || $after[ $part ] === $old || ( null !== $only && ! in_array( $part, $only, true ) ) ) {
				continue;
			}
			$parts[ $part ] = self::span( (string) $old, (string) $after[ $part ] );
		}
		return array( 'parts' => $parts );
	}

	/**
	 * Reverse every part of a change, or none of them.
	 *
	 * @return true|WP_Error
	 */
	public static function restore( $post_id, array $patch ) {
		$now = self::capture( $post_id );
		$new = array();
		foreach ( (array) $patch['parts'] as $part => $span ) {
			if ( ! isset( $now[ $part ] ) ) {
				continue;
			}
			$reversed = self::reverse( $now[ $part ], $span );
			if ( null === $reversed || ( 'elementor' === $part && null === json_decode( $reversed ) ) ) {
				return new WP_Error(
					'changed_since',
					__( 'Nothing was undone. The part of the page this change touched has been edited since, and undoing it would overwrite that work. Edit the page, or use its Revisions screen in the editor.', 'studiometa-seo-audit-fix' )
				);
			}
			$new[ $part ] = $reversed;
		}

		$elementor = isset( $new['elementor'] ) ? $new['elementor'] : null;
		unset( $new['elementor'] );
		if ( $new ) {
			$saved = wp_update_post( wp_slash( array_merge( array( 'ID' => (int) $post_id ), $new ) ), true );
			if ( is_wp_error( $saved ) ) {
				return $saved;
			}
		}
		if ( null !== $elementor ) {
			SMSEO_Builders::write( (int) $post_id, $elementor );
		}
		return true;
	}

	/**
	 * The patch for a change recorded before patches were kept, worked out from
	 * the WordPress revision saved before it and the one the write itself made.
	 *
	 * @return array|null Null when the revisions are gone.
	 */
	public static function from_revisions( $post_id, $revision_id, array $only ) {
		$revisions = self::revisions( $post_id );
		if ( ! isset( $revisions[ $revision_id ] ) ) {
			return null;
		}
		foreach ( $revisions as $id => $revision ) {
			if ( $id <= $revision_id ) {
				continue;
			}
			$patch = self::diff( self::fields( $revisions[ $revision_id ] ), self::fields( $revision ), $only );
			return $patch['parts'] ? $patch : null;
		}
		return null;
	}

	/**
	 * The same for a change known only by the content from before it.
	 *
	 * @return array|null
	 */
	public static function from_content( $post_id, $content ) {
		foreach ( array_reverse( self::revisions( $post_id ), true ) as $id => $revision ) {
			if ( (string) $revision->post_content === (string) $content ) {
				return self::from_revisions( $post_id, $id, array( 'post_content' ) );
			}
		}
		return null;
	}

	/** Revisions by id, oldest first, without autosaves. */
	private static function revisions( $post_id ) {
		$out = array();
		foreach ( wp_get_post_revisions( (int) $post_id, array( 'check_enabled' => false ) ) as $revision ) {
			if ( ! wp_is_post_autosave( $revision ) ) {
				$out[ (int) $revision->ID ] = $revision;
			}
		}
		ksort( $out );
		return $out;
	}

	private static function fields( $post ) {
		return array(
			'post_title'   => (string) $post->post_title,
			'post_excerpt' => (string) $post->post_excerpt,
			'post_content' => (string) $post->post_content,
		);
	}

	/** The one stretch in which two texts differ, cut on character boundaries. */
	private static function span( $old, $new ) {
		$max   = min( strlen( $old ), strlen( $new ) );
		$start = $max ? strspn( $old ^ $new, "\0" ) : 0;
		while ( $start > 0 && ( self::mid_character( $old, $start ) || self::mid_character( $new, $start ) ) ) {
			--$start;
		}
		$end = $max ? strspn( strrev( $old ) ^ strrev( $new ), "\0" ) : 0;
		$end = min( $end, $max - $start );
		while ( $end > 0 && ( self::mid_character( $old, strlen( $old ) - $end ) || self::mid_character( $new, strlen( $new ) - $end ) ) ) {
			--$end;
		}

		return array(
			'at'     => $start,
			'before' => (string) substr( $old, $start, strlen( $old ) - $end - $start ),
			'after'  => (string) substr( $new, $start, strlen( $new ) - $end - $start ),
			'left'   => self::tail( (string) substr( $new, 0, $start ), self::CONTEXT ),
			'right'  => self::head( (string) substr( $new, strlen( $new ) - $end ), self::CONTEXT ),
			'hash'   => sha1( $new ),
		);
	}

	/** @return string|null The text with the change taken out, or null if it cannot be found. */
	private static function reverse( $current, array $span ) {
		$after = (string) $span['after'];
		if ( sha1( $current ) === $span['hash'] ) {
			return substr_replace( $current, (string) $span['before'], (int) $span['at'], strlen( $after ) );
		}

		// Edited since: find the written text again, taking more of its
		// surroundings until there is exactly one place it can be.
		foreach ( array( 0, 16, 48, 128, self::CONTEXT ) as $size ) {
			$left   = self::tail( (string) $span['left'], $size );
			$needle = $left . $after . self::head( (string) $span['right'], $size );
			if ( strlen( $needle ) < self::MIN_NEEDLE ) {
				continue;
			}
			$at = strpos( $current, $needle );
			if ( false === $at ) {
				return null;
			}
			if ( false === strpos( $current, $needle, $at + 1 ) ) {
				return substr_replace( $current, (string) $span['before'], $at + strlen( $left ), strlen( $after ) );
			}
		}
		return null;
	}

	/** Whether this byte offset falls inside a UTF-8 character. */
	private static function mid_character( $text, $at ) {
		return $at > 0 && $at < strlen( $text ) && 0x80 === ( ord( $text[ $at ] ) & 0xC0 );
	}

	private static function head( $text, $bytes ) {
		$cut = min( $bytes, strlen( $text ) );
		while ( $cut > 0 && self::mid_character( $text, $cut ) ) {
			--$cut;
		}
		return (string) substr( $text, 0, $cut );
	}

	private static function tail( $text, $bytes ) {
		$from = max( 0, strlen( $text ) - $bytes );
		while ( $from < strlen( $text ) && self::mid_character( $text, $from ) ) {
			++$from;
		}
		return (string) substr( $text, $from );
	}
}

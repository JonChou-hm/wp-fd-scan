<?php
/**
 * Page builders: editing the copy of a page that is not stored in post_content.
 *
 * Elementor keeps a page's real copy in the `_elementor_data` postmeta, a JSON
 * tree of sections > columns > widgets; the page renders from that, and
 * post_content is empty or stale. Writing post_content therefore reports
 * "applied" and changes nothing a visitor sees, which is why every body edit
 * used to be refused on Elementor pages.
 *
 * The approach here keeps all the existing editing logic (find a paragraph,
 * wrap a phrase in a link, demote a heading) and feeds it one piece of the
 * page at a time: every Heading widget becomes `<hN>title</hN>` and every
 * Text Editor widget is its own HTML. The first piece the operation succeeds
 * on is written back into the tree. Nothing else in the tree is touched.
 *
 * Divi (version 4) stores its copy in post_content as shortcodes, which the
 * normal path already edits; its Heading module is handled in
 * SMSEO_Content_Source.
 *
 * @package StudioMeta_SEO_Audit_Fix
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SMSEO_Builders {

	/** Id of the undo copy made by the last save, for the apply ledger. */
	public static $last_undo_id = null;

	/** How many undo copies one page keeps. */
	const UNDO_KEEP = 20;

	/** The decoded tree, from an in-memory override (verification) or the meta. */
	private static function tree( $post ) {
		$raw = isset( $post->elementor_data ) ? $post->elementor_data : get_post_meta( (int) $post->ID, '_elementor_data', true );
		if ( ! is_string( $raw ) || '' === trim( $raw ) ) {
			return null;
		}
		$data = json_decode( $raw, true );
		return is_array( $data ) ? $data : null;
	}

	public static function is_elementor( $post ) {
		return (int) $post->ID > 0 && SMSEO_Content_Source::is_elementor_page( (int) $post->ID ) && null !== self::tree( $post );
	}

	/**
	 * The page's text pieces, in reading order.
	 *
	 * @return array<int,array{type:string,html:string,path:int[]}>
	 */
	public static function fragments( $post ) {
		$tree = self::tree( $post );
		if ( null === $tree ) {
			return array();
		}
		$out = array();
		self::collect( $tree, array(), $out, 0 );
		return $out;
	}

	private static function collect( array $elements, array $path, array &$out, $depth ) {
		if ( $depth > 14 ) {
			return;
		}
		foreach ( $elements as $i => $el ) {
			if ( ! is_array( $el ) ) {
				continue;
			}
			$here = array_merge( $path, array( $i ) );
			$type = isset( $el['widgetType'] ) ? (string) $el['widgetType'] : '';

			if ( 'heading' === $type && ! empty( $el['settings']['title'] ) && is_string( $el['settings']['title'] ) ) {
				$size  = self::heading_size( $el['settings'] );
				$out[] = array( 'type' => 'heading', 'html' => '<' . $size . '>' . $el['settings']['title'] . '</' . $size . '>', 'path' => $here );
			} elseif ( 'text-editor' === $type && ! empty( $el['settings']['editor'] ) && is_string( $el['settings']['editor'] ) ) {
				$out[] = array( 'type' => 'editor', 'html' => $el['settings']['editor'], 'path' => $here );
			}

			if ( ! empty( $el['elements'] ) && is_array( $el['elements'] ) ) {
				self::collect( $el['elements'], $here, $out, $depth + 1 );
			}
		}
	}

	/** Elementor's Heading widget defaults to h2 when no size is stored. */
	private static function heading_size( array $settings ) {
		$size = isset( $settings['header_size'] ) ? strtolower( (string) $settings['header_size'] ) : 'h2';
		return preg_match( '/^h[1-6]$/', $size ) ? $size : 'h2';
	}

	/** All the page's text as one HTML string, for the read-only helpers. */
	public static function body_html( $post ) {
		return implode( "\n", wp_list_pluck( self::fragments( $post ), 'html' ) );
	}

	/**
	 * Apply an edit to the first piece it works on.
	 *
	 * @param callable $op   function( object $piece_post, string $type ): string|WP_Error
	 *                       where $piece_post->post_content is the piece's HTML.
	 * @param bool     $all  Apply to every piece it works on, not just the first.
	 * @return array{elementor:string}|WP_Error The new `_elementor_data` JSON.
	 */
	public static function edit( $post, callable $op, $all = false ) {
		$tree = self::tree( $post );
		if ( null === $tree ) {
			return SMSEO_Content_Source::elementor_refusal();
		}

		$first_error = null;
		$changed     = false;
		foreach ( self::fragments( $post ) as $frag ) {
			$piece  = (object) array( 'ID' => 0, 'post_content' => $frag['html'], 'post_title' => $post->post_title );
			$result = $op( $piece, $frag['type'] );
			if ( is_wp_error( $result ) ) {
				$first_error = $first_error ? $first_error : $result;
				continue;
			}
			if ( ! is_string( $result ) || $result === $frag['html'] ) {
				continue;
			}
			if ( ! self::write_piece( $tree, $frag, $result ) ) {
				continue;
			}
			$changed = true;
			if ( ! $all ) {
				break;
			}
		}

		if ( $changed ) {
			return array( 'elementor' => wp_json_encode( $tree ) );
		}

		return $first_error
			? $first_error
			: new WP_Error(
				'builder_text_not_found',
				__( 'That text could not be found in this page\'s Elementor content, so nothing was changed.', 'studiometa-seo-audit-fix' )
			);
	}

	/** Put an edited piece back into the tree. */
	private static function write_piece( array &$tree, array $frag, $html ) {
		$node = &$tree;
		foreach ( $frag['path'] as $n => $index ) {
			if ( ! isset( $node[ $index ] ) ) {
				return false;
			}
			$node = &$node[ $index ];
			if ( $n < count( $frag['path'] ) - 1 ) {
				if ( ! isset( $node['elements'] ) ) {
					return false;
				}
				$node = &$node['elements'];
			}
		}

		if ( 'heading' === $frag['type'] ) {
			if ( ! preg_match( '/^\s*<h([1-6])\b[^>]*>(.*)<\/h\1>\s*$/is', $html, $m ) ) {
				return false;
			}
			$node['settings']['title']       = $m[2];
			$node['settings']['header_size'] = 'h' . $m[1];
			return true;
		}

		$node['settings']['editor'] = $html;
		return true;
	}

	/**
	 * Save an edit result: a new post_content string (classic pages and Divi)
	 * or an Elementor tree. For Elementor the previous JSON is kept under an
	 * undo id, because a WordPress revision does not contain postmeta and so
	 * could never restore the page.
	 *
	 * @param string|array|WP_Error $content
	 * @return true|int|WP_Error
	 */
	public static function save( $post, $content ) {
		self::$last_undo_id = null;
		if ( is_wp_error( $content ) ) {
			return $content;
		}
		if ( ! is_array( $content ) || ! isset( $content['elementor'] ) ) {
			// wp_update_post() unslashes what it is given. Unslashed content
			// lost every backslash: Divi 5 keeps its block attributes as JSON
			// with < / " escapes, and rds-persian.ca's contact page
			// came out with u003c printed as text and a Contact Form 7 id of
			// u0022edde79cu0022 — no form at all — after an internal link.
			return wp_update_post( wp_slash( array( 'ID' => $post->ID, 'post_content' => $content ) ), true );
		}

		$old = get_post_meta( (int) $post->ID, '_elementor_data', true );
		$id  = (int) round( microtime( true ) * 1000 );
		update_post_meta( (int) $post->ID, '_smseo_el_undo_' . $id, wp_slash( (string) $old ) );
		self::prune_undo( (int) $post->ID );

		update_post_meta( (int) $post->ID, '_elementor_data', wp_slash( $content['elementor'] ) );
		self::refresh( (int) $post->ID );

		self::$last_undo_id = $id;
		return (int) $post->ID;
	}

	/** Restore the page as it was before an edit; false when the copy is gone. */
	public static function restore( $post_id, $undo_id ) {
		$old = get_post_meta( (int) $post_id, '_smseo_el_undo_' . (int) $undo_id, true );
		if ( ! is_string( $old ) || '' === $old ) {
			return false;
		}
		self::write( (int) $post_id, $old );
		return true;
	}

	/** Store an Elementor tree and make the page show it. */
	public static function write( $post_id, $json ) {
		update_post_meta( (int) $post_id, '_elementor_data', wp_slash( $json ) );
		self::refresh( (int) $post_id );
	}

	public static function has_undo( $post_id, $undo_id ) {
		$old = get_post_meta( (int) $post_id, '_smseo_el_undo_' . (int) $undo_id, true );
		return is_string( $old ) && '' !== $old;
	}

	/**
	 * Make the change show: Elementor serves generated CSS and caches output,
	 * and page caches key on the post's modified time.
	 */
	private static function refresh( $post_id ) {
		delete_post_meta( $post_id, '_elementor_css' );
		if ( class_exists( '\Elementor\Plugin' ) && isset( \Elementor\Plugin::$instance->files_manager ) ) {
			\Elementor\Plugin::$instance->files_manager->clear_cache();
		}
		clean_post_cache( $post_id );
		// An update with no changes still fires save hooks, so caching plugins purge the page.
		wp_update_post( array( 'ID' => $post_id ) );
	}

	private static function prune_undo( $post_id ) {
		// Undo copies are saved under keys that end in a millisecond timestamp,
		// so sorting on that number newest-first keeps the most recent UNDO_KEEP.
		$keys = array_filter(
			array_keys( (array) get_post_meta( $post_id ) ),
			function ( $key ) {
				return 0 === strpos( $key, '_smseo_el_undo_' );
			}
		);
		usort(
			$keys,
			function ( $a, $b ) {
				return (int) substr( $b, strlen( '_smseo_el_undo_' ) ) <=> (int) substr( $a, strlen( '_smseo_el_undo_' ) );
			}
		);
		foreach ( array_slice( $keys, self::UNDO_KEEP ) as $key ) {
			delete_post_meta( $post_id, $key );
		}
	}
}

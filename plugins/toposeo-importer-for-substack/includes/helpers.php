<?php
/**
 * Core helpers: image URL parsing, media sideloading, HTML cleanup, and
 * turning a Substack post into a WordPress post.
 *
 * @package toposeo-importer-for-substack
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* ---------- Small utilities ---------- */

if ( ! function_exists( 'toposub_media_includes' ) ) {
	/**
	 * Load the WP admin media/file helpers we need outside of admin (e.g. cron, CLI).
	 */
	function toposub_media_includes() {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
	}
}

if ( ! function_exists( 'toposub_slug_from_url' ) ) {
	/**
	 * Extract the post slug from a Substack canonical URL (…/p/<slug>).
	 *
	 * @param string $url Canonical Substack post URL.
	 * @return string Sanitized slug, or '' when the URL isn't a post URL.
	 */
	function toposub_slug_from_url( $url ) {
		$path = (string) wp_parse_url( $url, PHP_URL_PATH );
		if ( preg_match( '#/p/([^/?#]+)#', $path, $m ) ) {
			return sanitize_title( $m[1] );
		}
		return '';
	}
}

if ( ! function_exists( 'toposub_slug_from_post_id' ) ) {
	/**
	 * Slug from an export `post_id` like "139876543.bar-senza-nome" → "bar-senza-nome".
	 * The slug is the part after the FIRST ".".
	 *
	 * @param string $post_id The export post_id.
	 * @return string Sanitized slug.
	 */
	function toposub_slug_from_post_id( $post_id ) {
		$post_id = (string) $post_id;
		$parts   = explode( '.', $post_id, 2 );
		$slug    = isset( $parts[1] ) ? $parts[1] : $parts[0];
		return sanitize_title( $slug );
	}
}

if ( ! function_exists( 'toposub_find_imported' ) ) {
	/**
	 * Find an already-imported post by its Substack slug.
	 *
	 * @param string $slug Substack slug.
	 * @return int Post ID, or 0 if not found.
	 */
	function toposub_find_imported( $slug ) {
		$found = get_posts(
			array(
				'post_type'   => 'post',
				'post_status' => 'any',
				'meta_key'    => '_substack_slug', // phpcs:ignore WordPress.DB.SlowDBQuery
				'meta_value'  => $slug, // phpcs:ignore WordPress.DB.SlowDBQuery
				'numberposts' => 1,
				'fields'      => 'ids',
			)
		);
		return $found ? (int) $found[0] : 0;
	}
}

if ( ! function_exists( 'toposub_imported_slugs' ) ) {
	/**
	 * Map of Substack slugs already fully imported (value => post ID). Posts still
	 * holding only a preview (flagged _substack_needs_full_text) are excluded, so
	 * the export can still fill in their full text.
	 *
	 * @return array<string,int>
	 */
	function toposub_imported_slugs() {
		$ids = get_posts(
			array(
				'post_type'   => 'post',
				'post_status' => 'any',
				'meta_key'    => '_substack_slug', // phpcs:ignore WordPress.DB.SlowDBQuery
				'numberposts' => -1,
				'fields'      => 'ids',
			)
		);
		$slugs = array();
		foreach ( $ids as $id ) {
			if ( get_post_meta( $id, '_substack_needs_full_text', true ) ) {
				continue;
			}
			$slug = get_post_meta( $id, '_substack_slug', true );
			if ( $slug ) {
				$slugs[ $slug ] = (int) $id;
			}
		}
		return $slugs;
	}
}

if ( ! function_exists( 'toposub_publication_hosts' ) ) {
	/**
	 * The host(s) that identify "this publication" for internal-link rewriting,
	 * derived from the saved Substack address (plus its www/apex variant). Filterable
	 * via `toposub_publication_hosts` so a custom domain can be added.
	 *
	 * @return string[] Lower-case hosts (empty if no address is set).
	 */
	function toposub_publication_hosts() {
		$s     = function_exists( 'toposub_settings' ) ? toposub_settings() : array();
		$host  = strtolower( (string) wp_parse_url( isset( $s['substack_url'] ) ? $s['substack_url'] : '', PHP_URL_HOST ) );
		$hosts = array();
		if ( '' !== $host ) {
			$hosts[] = $host;
			$hosts[] = ( 0 === strpos( $host, 'www.' ) ) ? substr( $host, 4 ) : 'www.' . $host;
		}
		$hosts = array_filter( array_map( 'strtolower', (array) apply_filters( 'toposub_publication_hosts', $hosts ) ) );
		return array_values( array_unique( $hosts ) );
	}
}

if ( ! function_exists( 'toposub_content_has_internal_links' ) ) {
	/**
	 * Cheap check: does this HTML contain at least one link to a post on this
	 * publication (…<pubhost>/p/…)? Used to flag posts for the link-rewrite phase.
	 *
	 * @param string $html Post HTML.
	 * @return bool
	 */
	function toposub_content_has_internal_links( $html ) {
		$html = (string) $html;
		if ( '' === $html ) {
			return false;
		}
		foreach ( toposub_publication_hosts() as $h ) {
			if ( false !== stripos( $html, '//' . $h . '/p/' ) ) {
				return true;
			}
		}
		return false;
	}
}

if ( ! function_exists( 'toposub_rewrite_internal_links' ) ) {
	/**
	 * Rewrite same-publication Substack post links (…<pubhost>/p/<slug>) in the given
	 * HTML to the corresponding imported WordPress permalink, so a migrated site links
	 * to itself instead of back to Substack. Links whose slug is NOT (yet) imported are
	 * left untouched and counted in $unresolved.
	 *
	 * @param string $html       Post HTML.
	 * @param array  $map        slug => WP post ID (from toposub_imported_slugs()).
	 * @param int    $unresolved Out: number of internal links left pointing to Substack.
	 * @return string Rewritten HTML.
	 */
	function toposub_rewrite_internal_links( $html, $map, &$unresolved = 0 ) {
		$unresolved = 0;
		$html       = (string) $html;
		$hosts      = toposub_publication_hosts();
		if ( empty( $hosts ) || '' === $html ) {
			return $html;
		}
		return (string) preg_replace_callback(
			'#href="(https?://[^"]+)"#i',
			function ( $m ) use ( $hosts, $map, &$unresolved ) {
				$url  = html_entity_decode( $m[1] );
				$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
				if ( ! in_array( $host, $hosts, true ) ) {
					return $m[0];
				}
				$path = (string) wp_parse_url( $url, PHP_URL_PATH );
				if ( ! preg_match( '#^/p/([^/?\#]+)#', $path, $pm ) ) {
					return $m[0];
				}
				$slug = sanitize_title( rawurldecode( $pm[1] ) );
				if ( '' !== $slug && isset( $map[ $slug ] ) ) {
					$perma = get_permalink( (int) $map[ $slug ] );
					if ( $perma ) {
						return 'href="' . esc_url( $perma ) . '"';
					}
				}
				$unresolved++;
				return $m[0];
			},
			$html
		);
	}
}

if ( ! function_exists( 'toposub_rewrite_post_internal_links' ) ) {
	/**
	 * Rewrite internal links in one imported post and update its pending flag. Only
	 * writes when the content actually changed; clears the `_substack_pending_links`
	 * meta once no internal links remain unresolved.
	 *
	 * @param int   $post_id Post to process.
	 * @param array $map     slug => WP post ID.
	 * @return int Number of links rewritten in this post.
	 */
	function toposub_rewrite_post_internal_links( $post_id, $map ) {
		$post = get_post( $post_id );
		if ( ! $post ) {
			delete_post_meta( $post_id, '_substack_pending_links' );
			return 0;
		}
		$before     = $post->post_content;
		$unresolved = 0;
		$after      = toposub_rewrite_internal_links( $before, $map, $unresolved );
		$rewritten  = 0;
		if ( $after !== $before ) {
			// Count rewrites as the drop in same-pub /p/ links still present.
			$rewritten = max( 0, toposub_count_internal_links( $before ) - toposub_count_internal_links( $after ) );
			wp_update_post(
				array(
					'ID'           => (int) $post_id,
					'post_content' => $after,
				)
			);
		}
		if ( $unresolved < 1 ) {
			delete_post_meta( $post_id, '_substack_pending_links' );
		}
		return $rewritten;
	}
}

if ( ! function_exists( 'toposub_count_internal_links' ) ) {
	/**
	 * Count same-publication …<pubhost>/p/ links in a string (for rewrite tallies).
	 *
	 * @param string $html HTML.
	 * @return int
	 */
	function toposub_count_internal_links( $html ) {
		$html = (string) $html;
		$n    = 0;
		foreach ( toposub_publication_hosts() as $h ) {
			$n += substr_count( strtolower( $html ), '//' . $h . '/p/' );
		}
		return $n;
	}
}

if ( ! function_exists( 'toposub_default_author' ) ) {
	/**
	 * The post author to attribute imports to: first Administrator or Editor.
	 *
	 * @return int User ID (falls back to 1).
	 */
	function toposub_default_author() {
		$users = get_users(
			array(
				'role__in' => array( 'administrator', 'editor' ),
				'number'   => 1,
				'orderby'  => 'ID',
				'fields'   => 'ID',
			)
		);
		return $users ? (int) $users[0] : 1;
	}
}

if ( ! function_exists( 'toposub_target_category' ) ) {
	/**
	 * Which category a new post should land in before any filing rules run: the
	 * "Default category" setting when set, otherwise the site's default category.
	 *
	 * @return int Term ID.
	 */
	function toposub_target_category() {
		$s = toposub_settings();
		if ( ! empty( $s['default_category'] ) && term_exists( (int) $s['default_category'], 'category' ) ) {
			return (int) $s['default_category'];
		}
		return (int) get_option( 'default_category' );
	}
}

/* ---------- Images ---------- */

if ( ! function_exists( 'toposub_image_urls' ) ) {
	/**
	 * Substack serves images through its CDN with the ORIGINAL URL encoded at the end.
	 * Returns [download URL (large JPEG), original URL used for de-duplication].
	 *
	 * @param string $src The <img src> from Substack HTML.
	 * @return array{0:string,1:string} [download_url, original_url].
	 */
	function toposub_image_urls( $src ) {
		$src = html_entity_decode( trim( (string) $src ) );
		if ( '' === $src ) {
			return array( '', '' );
		}

		/*
		 * Find the ORIGINAL image URL. Two shapes occur:
		 *  - Rendered/RSS HTML: a substackcdn "…/image/fetch/…/<encoded original>" URL,
		 *    with the original URL-encoded on the end.
		 *  - The .zip EXPORT: the <img src> is the direct S3 original
		 *    (https://substack-post-media.s3.amazonaws.com/…), not encoded.
		 */
		if ( preg_match( '#(https?%3A%2F%2F.+)$#i', $src, $m ) ) {
			$original = rawurldecode( $m[1] );
		} elseif ( preg_match( '#^https?://#i', $src ) ) {
			$original = $src;
		} else {
			return array( $src, $src );
		}

		/*
		 * Always download through Substack's CDN, re-encoded as JPEG. This:
		 *  - normalizes format (raw HEIC would fail in WordPress/GD),
		 *  - strips EXIF/GPS metadata (privacy) as a side effect of re-encoding,
		 *  - hands WordPress a full-resolution master; WP's "big image" threshold
		 *    (2560px) resizes and the optimizer (EWWW) compresses it.
		 * Transform is filterable via toposub_image_cdn_transform.
		 */
		$transform = apply_filters( 'toposub_image_cdn_transform', 'f_jpg,q_auto:good,fl_progressive:steep' );
		$download  = 'https://substackcdn.com/image/fetch/' . $transform . '/' . rawurlencode( $original );
		return array( $download, $original );
	}
}

if ( ! function_exists( 'toposub_allowed_image_hosts' ) ) {
	/**
	 * Host suffixes an image may be downloaded from by default. Substack exports
	 * only ever reference images on Substack-controlled infrastructure
	 * (substack-post-media and bucketeer-* S3 buckets, served through substackcdn),
	 * so the importer stays a migration tool — not a general web downloader — by
	 * only retrieving media from these hosts unless the user opts in to external
	 * images. Filterable via `toposub_allowed_image_hosts`.
	 *
	 * @return string[] Lower-case host suffixes.
	 */
	function toposub_allowed_image_hosts() {
		// phpcs:disable PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- Not offloading: these are the source hosts the user's OWN Substack images are downloaded FROM and copied INTO this site's Media Library.
		$hosts = array(
			'substackcdn.com',
			'substack.com',
			'amazonaws.com', // covers substack-post-media.s3… and bucketeer-*.s3…
		);
		// phpcs:enable PluginCheck.CodeAnalysis.Offloading.OffloadedContent
		return array_map( 'strtolower', (array) apply_filters( 'toposub_allowed_image_hosts', $hosts ) );
	}
}

if ( ! function_exists( 'toposub_is_allowed_image_host' ) ) {
	/**
	 * Whether a URL's host is on the allowed list (exact host or a subdomain of a
	 * listed suffix). A URL with no parseable host is treated as not allowed.
	 *
	 * @param string $url Image URL (the original source URL, not the CDN wrapper).
	 * @return bool
	 */
	function toposub_is_allowed_image_host( $url ) {
		$host = strtolower( (string) wp_parse_url( (string) $url, PHP_URL_HOST ) );
		if ( '' === $host ) {
			return false;
		}
		foreach ( toposub_allowed_image_hosts() as $suffix ) {
			$suffix = ltrim( $suffix, '.' );
			if ( '' === $suffix ) {
				continue;
			}
			if ( $host === $suffix || substr( $host, -( strlen( $suffix ) + 1 ) ) === '.' . $suffix ) {
				return true;
			}
		}
		return false;
	}
}

if ( ! function_exists( 'toposub_import_external_images' ) ) {
	/**
	 * Whether the user has opted in to downloading images referenced by their export
	 * that are NOT on a Substack host (off by default). Filterable via
	 * `toposub_import_external_images`.
	 *
	 * @return bool
	 */
	function toposub_import_external_images() {
		$s  = function_exists( 'toposub_settings' ) ? toposub_settings() : array();
		$on = ! empty( $s['import_external_images'] );
		return (bool) apply_filters( 'toposub_import_external_images', $on );
	}
}

if ( ! function_exists( 'toposub_sideload_tally' ) ) {
	/**
	 * Per-request accumulator of image sideload outcomes, so the import screen can
	 * report how many images came in, which failed, and which were deliberately
	 * skipped. Pass 'ok' for a successful new download, ['src'=>…,'reason'=>…] for a
	 * failure, ['skip'=>true,'src'=>…,'reason'=>…] for an intentional skip (e.g. an
	 * external image left in place), or 'reset' to read and clear the running totals.
	 *
	 * @param mixed $event 'ok' | array{src:string,reason:string,skip?:bool} | 'reset' | null.
	 * @return array{ok:int,fail:array,skip:array}
	 */
	function toposub_sideload_tally( $event = null ) {
		static $t = array(
			'ok'   => 0,
			'fail' => array(),
			'skip' => array(),
		);
		if ( 'ok' === $event ) {
			$t['ok']++;
		} elseif ( is_array( $event ) && ! empty( $event['skip'] ) ) {
			$t['skip'][] = $event;
		} elseif ( is_array( $event ) ) {
			$t['fail'][] = $event;
		} elseif ( 'reset' === $event ) {
			$out = $t;
			$t   = array(
				'ok'   => 0,
				'fail' => array(),
				'skip' => array(),
			);
			return $out;
		}
		return $t;
	}
}

if ( ! function_exists( 'toposub_sideload' ) ) {
	/**
	 * Download an image into the Media Library, de-duplicating on the original URL.
	 *
	 * @param string $src     Substack image src.
	 * @param int    $post_id Parent post.
	 * @param string $alt     Alt text (or caption fallback).
	 * @return int Attachment ID, or 0 on failure.
	 */
	function toposub_sideload( $src, $post_id, $alt = '' ) {
		list( $download, $original ) = toposub_image_urls( $src );

		if ( ! wp_http_validate_url( $download ) ) {
			toposub_sideload_tally( array( 'src' => (string) $src, 'reason' => __( 'invalid image URL', 'toposeo-importer-for-substack' ) ) );
			return 0;
		}

		// Allowed-host policy: by default only migrate images hosted on Substack's own
		// infrastructure (the only hosts a real export references). Images on other
		// hosts are left in place — hotlinked to their original source, not copied —
		// unless the user opts in to importing external images.
		if ( ! toposub_is_allowed_image_host( $original ) && ! toposub_import_external_images() ) {
			toposub_sideload_tally(
				array(
					'skip'   => true,
					'src'    => (string) $original,
					'reason' => __( 'external image (not on Substack) left in place', 'toposeo-importer-for-substack' ),
				)
			);
			return 0;
		}

		// De-dup: the same original image is only ever stored once.
		$existing = get_posts(
			array(
				'post_type'   => 'attachment',
				'post_status' => 'inherit',
				'meta_key'    => '_substack_source', // phpcs:ignore WordPress.DB.SlowDBQuery
				'meta_value'  => $original, // phpcs:ignore WordPress.DB.SlowDBQuery
				'numberposts' => 1,
				'fields'      => 'ids',
			)
		);
		if ( $existing ) {
			return (int) $existing[0];
		}

		toposub_media_includes();
		$tmp = download_url( $download, 60 );
		if ( is_wp_error( $tmp ) ) {
			toposub_sideload_tally( array( 'src' => (string) $src, 'reason' => $tmp->get_error_message() ) );
			return 0;
		}

		$base = pathinfo( (string) wp_parse_url( $original, PHP_URL_PATH ), PATHINFO_FILENAME );
		$ext  = ( $download === $original )
			? strtolower( pathinfo( (string) wp_parse_url( $original, PHP_URL_PATH ), PATHINFO_EXTENSION ) )
			: 'jpg';
		if ( ! in_array( $ext, array( 'jpg', 'jpeg', 'png', 'gif', 'webp' ), true ) ) {
			$ext = 'jpg';
		}
		$name = sanitize_file_name( ( $base ? $base : 'substack-photo' ) . '.' . $ext );

		$id = media_handle_sideload(
			array(
				'name'     => $name,
				'tmp_name' => $tmp,
			),
			$post_id,
			null,
			array( 'post_title' => $alt ? wp_strip_all_tags( $alt ) : '' )
		);
		if ( is_wp_error( $id ) ) {
			@unlink( $tmp ); // phpcs:ignore
			toposub_sideload_tally( array( 'src' => (string) $src, 'reason' => $id->get_error_message() ) );
			return 0;
		}

		update_post_meta( $id, '_substack_source', $original );
		if ( $alt ) {
			update_post_meta( $id, '_wp_attachment_image_alt', sanitize_text_field( $alt ) );
		}
		toposub_sideload_tally( 'ok' );
		// Optional throttle between real downloads — flattens the CPU/IO spike on
		// resource-limited shared hosts (CloudLinux LVE). 0 = no delay.
		$throttle = (int) apply_filters( 'toposub_image_throttle_us', 0 );
		if ( $throttle > 0 ) {
			usleep( $throttle );
		}
		return (int) $id;
	}
}

if ( ! function_exists( 'toposub_best_alt' ) ) {
	/**
	 * Choose alt text for an imported image. Priority: the image's own alt, then a
	 * post-title fallback (with a photo index for gallery images so a page of photos
	 * doesn't repeat one identical alt). Never returns ''. The caption is NOT used —
	 * it's already shown as a visible <figcaption>, so reusing it as alt would make a
	 * screen reader announce the same text twice.
	 *
	 * Filterable via `toposub_image_alt` so an AI-vision integration can supply a
	 * descriptive alt per image without touching the import pipeline.
	 *
	 * @param string $existing The original <img alt>, if any.
	 * @param int    $post_id  Parent post.
	 * @param int    $index    1-based photo index within a gallery (0 = not a gallery).
	 * @param string $src      Source image URL (for AI hooks).
	 * @return string Non-empty alt text.
	 */
	function toposub_best_alt( $existing, $post_id, $index = 0, $src = '' ) {
		$existing = trim( wp_strip_all_tags( (string) $existing ) );
		$fallback = trim( wp_strip_all_tags( get_the_title( $post_id ) ) );
		if ( '' === $fallback ) {
			$fallback = __( 'Imported photo', 'toposeo-importer-for-substack' );
		}
		if ( '' !== $existing ) {
			$alt = $existing;
		} else {
			$alt = $index > 0 ? sprintf( '%s (photo %d)', $fallback, $index ) : $fallback;
		}
		/**
		 * Filter the alt text for an imported image. Return a replacement string to
		 * override the deterministic caption/title chain — e.g. an AI-generated
		 * description.
		 *
		 * @param string $alt     Chosen alt text.
		 * @param string $src     Source image URL.
		 * @param int    $post_id Parent post.
		 * @param int    $index   1-based gallery index (0 if not a gallery).
		 */
		$alt = (string) apply_filters( 'toposub_image_alt', $alt, $src, (int) $post_id, (int) $index );
		return '' !== trim( $alt ) ? $alt : $fallback;
	}
}

if ( ! function_exists( 'toposub_count_images_in_html' ) ) {
	/**
	 * Count the images a post will actually sideload: inline <img> tags PLUS the
	 * gallery / JSON-only image embeds whose URLs live in a data-attrs attribute
	 * (Substack galleries hide their photos there, with no <img> tag). Mirrors
	 * toposub_expand_substack_galleries so the pre-import estimate matches reality on
	 * gallery-heavy publications.
	 *
	 * @param string $html Raw post HTML.
	 * @return int Estimated image count.
	 */
	function toposub_count_images_in_html( $html ) {
		$html  = (string) $html;
		$count = substr_count( $html, '<img' );

		if ( false === strpos( $html, 'data-attrs' ) || ! class_exists( 'DOMDocument' ) ) {
			return $count;
		}

		$doc  = new DOMDocument();
		$prev = libxml_use_internal_errors( true );
		$doc->loadHTML( '<?xml encoding="utf-8"?><div id="toposub-count-root">' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD );
		libxml_clear_errors();
		libxml_use_internal_errors( $prev );

		$xp   = new DOMXPath( $doc );
		$divs = $xp->query( '//div[@data-attrs]' );
		if ( ! $divs ) {
			return $count;
		}
		foreach ( iterator_to_array( $divs ) as $div ) {
			$is_gallery = ( false !== strpos( (string) $div->getAttribute( 'class' ), 'image-gallery-embed' ) );
			$data       = json_decode( html_entity_decode( (string) $div->getAttribute( 'data-attrs' ) ), true );
			if ( ! is_array( $data ) ) {
				continue;
			}
			if ( $is_gallery && ! empty( $data['gallery']['images'] ) && is_array( $data['gallery']['images'] ) ) {
				foreach ( $data['gallery']['images'] as $im ) {
					if ( ! empty( $im['src'] ) ) {
						$count++;
					}
				}
			} else {
				foreach ( array( 'url', 'src', 'imageUrl' ) as $k ) {
					if ( ! empty( $data[ $k ] ) && is_string( $data[ $k ] )
						&& preg_match( '#(substack-post-media|substackcdn\.com|amazonaws\.com)#i', $data[ $k ] ) ) {
						$count++;
						break;
					}
				}
			}
		}
		return $count;
	}
}

if ( ! function_exists( 'toposub_expand_substack_galleries' ) ) {
	/**
	 * Localize image embeds whose URLs live only in a JSON `data-attrs` attribute,
	 * with no <img> tag — so the image rewrite in toposub_clean_substack_html never
	 * sees them. Two shapes occur in Substack exports:
	 *   - multi-image galleries:
	 *       <div class="image-gallery-embed" data-attrs='{"gallery":{"images":[{"src":"…s3…"}]}}'>
	 *   - single-image error embeds:
	 *       <div data-attrs='{"url":"…s3…"}' data-component-name="AssetErrorToDOM">
	 * Each image is sideloaded into the Media Library and the div is replaced with
	 * clean <figure>s. Without this, gallery photos stay hotlinked to Substack's S3
	 * and never render.
	 *
	 * @param DOMDocument $doc     Document being cleaned.
	 * @param DOMXPath    $xp      XPath over $doc.
	 * @param DOMNode     $root    The #toposub-root wrapper.
	 * @param int         $post_id Parent post.
	 * @param int         $first   Current first-attachment id (for the featured image).
	 * @return int Updated first-attachment id.
	 */
	function toposub_expand_substack_galleries( $doc, $xp, $root, $post_id, $first ) {
		$divs = $xp->query( '//div[@data-attrs]' );
		if ( ! $divs ) {
			return $first;
		}
		foreach ( iterator_to_array( $divs ) as $div ) {
			if ( ! toposub_node_in( $div, $root ) || ! $div->parentNode ) {
				continue;
			}
			$is_gallery = ( false !== strpos( (string) $div->getAttribute( 'class' ), 'image-gallery-embed' ) );
			$data       = json_decode( html_entity_decode( (string) $div->getAttribute( 'data-attrs' ) ), true );
			if ( ! is_array( $data ) ) {
				continue;
			}

			// Collect image URLs: gallery images, or a single url/src on an image host.
			$srcs = array();
			if ( $is_gallery && ! empty( $data['gallery']['images'] ) && is_array( $data['gallery']['images'] ) ) {
				foreach ( $data['gallery']['images'] as $im ) {
					if ( ! empty( $im['src'] ) ) {
						$srcs[] = (string) $im['src'];
					}
				}
			} else {
				foreach ( array( 'url', 'src', 'imageUrl' ) as $k ) {
					if ( ! empty( $data[ $k ] ) && is_string( $data[ $k ] )
						&& preg_match( '#(substack-post-media|substackcdn\.com|amazonaws\.com)#i', $data[ $k ] ) ) {
						$srcs[] = (string) $data[ $k ];
						break;
					}
				}
			}

			if ( ! $srcs ) {
				continue; // Not an image embed we handle — leave it for the other steps.
			}

			// Sideload each image and build a clean figure; then replace the div.
			$frag = $doc->createDocumentFragment();
			$made = 0;
			$gi   = 0;
			foreach ( $srcs as $src ) {
				$gi++;
				$g_alt = toposub_best_alt( '', $post_id, $gi, $src );
				$att   = toposub_sideload( $src, $post_id, $g_alt );
				if ( ! $att ) {
					continue;
				}
				if ( ! $first ) {
					$first = $att;
				}
				$fig = $doc->createElement( 'figure' );
				$fig->setAttribute( 'class', 'wp-block-image size-large' );
				$img = $doc->createElement( 'img' );
				$img->setAttribute( 'src', (string) wp_get_attachment_image_url( $att, 'large' ) );
				$img->setAttribute( 'alt', $g_alt );
				$img->setAttribute( 'class', 'wp-image-' . $att );
				$fig->appendChild( $img );
				$frag->appendChild( $fig );
				$made++;
			}

			if ( $made ) {
				$div->parentNode->replaceChild( $frag, $div );
			} else {
				// An image embed we couldn't localize (e.g. a dead S3 url): drop the
				// dead reference rather than leave a hotlink to Substack.
				$div->parentNode->removeChild( $div );
			}
		}
		return $first;
	}
}

/* ---------- HTML cleanup ---------- */

if ( ! function_exists( 'toposub_node_in' ) ) {
	/**
	 * Is $node still a descendant of $root? (Guards against touching detached nodes.)
	 */
	function toposub_node_in( $node, $root ) {
		for ( $p = $node; $p; $p = $p->parentNode ) {
			if ( $p === $root ) {
				return true;
			}
		}
		return false;
	}
}

if ( ! function_exists( 'toposub_strip_phrases' ) ) {
	/**
	 * Footer boilerplate paragraphs to remove by PREFIX. Paragraphs whose text
	 * STARTS WITH one of these phrases are dropped. These are Substack's standard
	 * calls-to-action. Filterable via `toposub_strip_phrases`.
	 *
	 * @return string[]
	 */
	function toposub_strip_phrases() {
		$phrases = array(
			'thanks for reading',
			'subscribe now',
			'share this post',
			'leave a comment',
			'give a gift subscription',
		);
		return (array) apply_filters( 'toposub_strip_phrases', $phrases );
	}
}

if ( ! function_exists( 'toposub_strip_contains' ) ) {
	/**
	 * Footer boilerplate paragraphs to remove by SUBSTRING. Paragraphs whose text
	 * CONTAINS one of these phrases are dropped. This catches Substack's standard
	 * subscription call-to-action, whose leading text is the publication's own name
	 * (which differs site to site, so a prefix match cannot be generic).
	 * Filterable via `toposub_strip_contains`.
	 *
	 * @return string[]
	 */
	function toposub_strip_contains() {
		$phrases = array(
			'is a reader-supported publication',
			'to receive new posts and support my work',
			'consider becoming a free or paid subscriber',
			'subscribe to keep reading',
		);
		return (array) apply_filters( 'toposub_strip_contains', $phrases );
	}
}

if ( ! function_exists( 'toposub_normalize_text' ) ) {
	/**
	 * Normalize text for boilerplate matching: strip tags, fold curly quotes to
	 * straight, lowercase, and trim leading whitespace.
	 *
	 * @param string $s Raw text.
	 * @return string
	 */
	function toposub_normalize_text( $s ) {
		$s = wp_strip_all_tags( (string) $s );
		$s = str_replace( array( '’', '‘', '“', '”' ), array( "'", "'", '"', '"' ), $s );
		return ltrim( strtolower( $s ) );
	}
}

if ( ! function_exists( 'toposub_text_starts_with_phrase' ) ) {
	/**
	 * Does $text begin with any strip-phrase? Comparison ignores curly/straight
	 * quote differences and leading whitespace.
	 *
	 * @param string   $text    Candidate paragraph text.
	 * @param string[] $phrases Phrase list.
	 * @return bool
	 */
	function toposub_text_starts_with_phrase( $text, $phrases ) {
		$t = toposub_normalize_text( $text );
		if ( '' === $t ) {
			return false;
		}
		foreach ( $phrases as $p ) {
			$p = toposub_normalize_text( $p );
			if ( '' !== $p && 0 === strpos( $t, $p ) ) {
				return true;
			}
		}
		return false;
	}
}

if ( ! function_exists( 'toposub_text_contains_phrase' ) ) {
	/**
	 * Does $text contain any strip-phrase as a substring? Same normalization as
	 * toposub_text_starts_with_phrase().
	 *
	 * @param string   $text    Candidate paragraph text.
	 * @param string[] $phrases Phrase list.
	 * @return bool
	 */
	function toposub_text_contains_phrase( $text, $phrases ) {
		$t = toposub_normalize_text( $text );
		if ( '' === $t ) {
			return false;
		}
		foreach ( $phrases as $p ) {
			$p = toposub_normalize_text( $p );
			if ( '' !== $p && false !== strpos( $t, $p ) ) {
				return true;
			}
		}
		return false;
	}
}

if ( ! function_exists( 'toposub_embed_url_from_iframe' ) ) {
	/**
	 * If an iframe points at YouTube or Vimeo, return a bare watch URL so WordPress
	 * auto-embeds it. Otherwise ''.
	 *
	 * @param string $iframe_src The iframe src attribute.
	 * @return string A canonical video URL, or ''.
	 */
	function toposub_embed_url_from_iframe( $iframe_src ) {
		$src = html_entity_decode( trim( (string) $iframe_src ) );
		if ( preg_match( '#youtube(?:-nocookie)?\.com/embed/([A-Za-z0-9_-]{6,})#i', $src, $m ) ) {
			return 'https://www.youtube.com/watch?v=' . $m[1];
		}
		if ( preg_match( '#youtu\.be/([A-Za-z0-9_-]{6,})#i', $src, $m ) ) {
			return 'https://www.youtube.com/watch?v=' . $m[1];
		}
		if ( preg_match( '#player\.vimeo\.com/video/(\d+)#i', $src, $m ) ) {
			return 'https://vimeo.com/' . $m[1];
		}
		return '';
	}
}

if ( ! function_exists( 'toposub_clean_substack_html' ) ) {
	/**
	 * Clean Substack HTML into the theme's output contract:
	 *  - drop subscribe/share widgets, footer boilerplate, footnotes, scripts, etc.
	 *  - copy every image into the Media Library and rewrite as
	 *    <figure class="wp-block-image size-large"><img><figcaption></figure>
	 *  - convert YouTube/Vimeo iframes into a bare URL line for auto-embedding.
	 *
	 * FOOTNOTES: Substack footnote anchors and the footnote block are REMOVED
	 * (not converted). Documented choice per the output contract.
	 *
	 * @param string $html    Raw Substack body HTML.
	 * @param int    $post_id Parent post (for image attachment).
	 * @return array{html:string,first:int} Clean HTML and the first sideloaded attachment ID.
	 */
	function toposub_clean_substack_html( $html, $post_id ) {
		$html = (string) $html;
		if ( '' === trim( $html ) || ! class_exists( 'DOMDocument' ) ) {
			return array(
				'html'  => $html,
				'first' => 0,
			);
		}

		$doc  = new DOMDocument();
		$prev = libxml_use_internal_errors( true );
		// The <?xml encoding> trick keeps emoji/accents intact (e.g. "Ragù", "🇮🇹").
		$doc->loadHTML(
			'<?xml encoding="utf-8"?><div id="toposub-root">' . $html . '</div>',
			LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD
		);
		libxml_clear_errors();
		libxml_use_internal_errors( $prev );

		$xp   = new DOMXPath( $doc );
		$list = $xp->query( '//div[@id="toposub-root"]' );
		if ( ! $list || ! $list->length ) {
			return array(
				'html'  => $html,
				'first' => 0,
			);
		}
		$root = $list->item( 0 );

		// 1) Remove Substack widget wrappers by class.
		$junk = array(
			'subscription-widget-wrap',
			'subscription-widget-wrap-editor',
			'subscribe-widget',
			'button-wrapper',
			'captioned-button-wrap',
			'share-dialog',
			'image-link-expand',
			'restack-image',
			'view-image',
			'footnote-hovercard',
			'poll-embed',
			'paywall',
			'post-ufi',
			// Footnotes block.
			'footnote',
			'footnotes',
		);
		foreach ( $junk as $c ) {
			$nodes = $xp->query( "//*[contains(concat(' ', normalize-space(@class), ' '), ' " . $c . " ')]" );
			foreach ( iterator_to_array( $nodes ) as $n ) {
				if ( $n->parentNode ) {
					$n->parentNode->removeChild( $n );
				}
			}
		}

		// 2) Convert YouTube/Vimeo iframes to a bare URL paragraph BEFORE removing iframes.
		foreach ( iterator_to_array( $doc->getElementsByTagName( 'iframe' ) ) as $iframe ) {
			if ( ! toposub_node_in( $iframe, $root ) ) {
				continue;
			}
			$url = toposub_embed_url_from_iframe( $iframe->getAttribute( 'src' ) );
			if ( $url ) {
				$p = $doc->createElement( 'p' );
				$p->appendChild( $doc->createTextNode( $url ) );
				// Replace the closest figure/div wrapper if there is one, else the iframe itself.
				$target = $iframe;
				for ( $a = $iframe->parentNode; $a && $a !== $root; $a = $a->parentNode ) {
					$tag = strtolower( $a->nodeName );
					if ( 'figure' === $tag || 'div' === $tag ) {
						$target = $a;
						break;
					}
				}
				if ( $target->parentNode ) {
					$target->parentNode->replaceChild( $p, $target );
				}
			}
		}

		// NOTE: destructive tag removal (script/style/source/iframe/…) happens AFTER
		// the image rewrite below. Substack's export nests each <img> inside a
		// <picture><source>, and libxml parses the <img> as a *child* of <source>;
		// removing <source> here would delete every image before we process it.

		// 4) Remove leftover Substack footnote anchor links (keep their text out).
		foreach ( iterator_to_array( $doc->getElementsByTagName( 'a' ) ) as $a ) {
			$class = (string) $a->getAttribute( 'class' );
			if ( false !== strpos( $class, 'footnote-anchor' ) && $a->parentNode ) {
				$a->parentNode->removeChild( $a );
			}
		}

		// 5) Drop footer boilerplate paragraphs (prefix match + substring match).
		$prefixes = toposub_strip_phrases();
		$contains = toposub_strip_contains();
		foreach ( iterator_to_array( $doc->getElementsByTagName( 'p' ) ) as $p ) {
			if ( ! toposub_node_in( $p, $root ) || ! $p->parentNode ) {
				continue;
			}
			$text = $p->textContent;
			if ( toposub_text_starts_with_phrase( $text, $prefixes ) || toposub_text_contains_phrase( $text, $contains ) ) {
				$p->parentNode->removeChild( $p );
			}
		}

		// 6) Rewrite every image as a clean figure and sideload it.
		$first = 0;
		foreach ( iterator_to_array( $doc->getElementsByTagName( 'img' ) ) as $img ) {
			if ( ! toposub_node_in( $img, $root ) ) {
				continue; // Already handled as part of a gallery, or detached.
			}
			$src = $img->getAttribute( 'src' );
			if ( ! $src ) {
				if ( $img->parentNode ) {
					$img->parentNode->removeChild( $img );
				}
				continue;
			}
			$alt = $img->getAttribute( 'alt' );

			// Find the wrapper to replace: closest <figure>, else outermost picture/a/div[class*=image].
			$container = $img;
			for ( $p = $img->parentNode; $p && $p !== $root; $p = $p->parentNode ) {
				$tag = strtolower( $p->nodeName );
				if ( 'figure' === $tag ) {
					$container = $p;
					break;
				}
				if ( 'picture' === $tag || 'a' === $tag
					|| ( 'div' === $tag && false !== strpos( (string) $p->getAttribute( 'class' ), 'image' ) ) ) {
					$container = $p;
				}
			}

			$caption = '';
			if ( 'figure' === strtolower( $container->nodeName ) ) {
				$caps = $container->getElementsByTagName( 'figcaption' );
				if ( $caps->length ) {
					$caption = trim( $caps->item( 0 )->textContent );
				}
			}

			$alt_final = toposub_best_alt( $alt, $post_id, 0, $src );
			$att       = toposub_sideload( $src, $post_id, $alt_final );
			if ( $att && ! $first ) {
				$first = $att;
			}

			$fig = $doc->createElement( 'figure' );
			$fig->setAttribute( 'class', 'wp-block-image size-large' );
			$new = $doc->createElement( 'img' );
			$new->setAttribute( 'src', $att ? (string) wp_get_attachment_image_url( $att, 'large' ) : $src );
			$new->setAttribute( 'alt', $alt_final );
			if ( $att ) {
				$new->setAttribute( 'class', 'wp-image-' . $att );
			}
			$fig->appendChild( $new );
			if ( '' !== $caption ) {
				$fc = $doc->createElement( 'figcaption' );
				$fc->setAttribute( 'class', 'wp-element-caption' );
				$fc->appendChild( $doc->createTextNode( $caption ) );
				$fig->appendChild( $fc );
			}
			if ( $container->parentNode ) {
				$container->parentNode->replaceChild( $fig, $container );
			}
		}

		// 6a2) Localize gallery / JSON-only image embeds (no <img> tag), e.g.
		// Substack photo galleries, so their photos reach the Media Library too.
		$first = toposub_expand_substack_galleries( $doc, $xp, $root, $post_id, $first );

		// 6b) Now remove unwanted tags outright. Safe here: images have already been
		// rewritten into clean figures, so any remaining <source>/<picture> are orphans.
		foreach ( array( 'script', 'style', 'form', 'button', 'svg', 'input', 'source', 'picture', 'iframe' ) as $tag ) {
			foreach ( iterator_to_array( $doc->getElementsByTagName( $tag ) ) as $n ) {
				if ( $n->parentNode ) {
					$n->parentNode->removeChild( $n );
				}
			}
		}

		// 7) Output the inner HTML of #toposub-root.
		$out = '';
		foreach ( iterator_to_array( $root->childNodes ) as $child ) {
			$out .= $doc->saveHTML( $child );
		}
		return array(
			'html'  => trim( $out ),
			'first' => $first,
		);
	}
}

/* ---------- Post creation / update ---------- */

if ( ! function_exists( 'toposub_import_post_status' ) ) {
	/**
	 * The status new imported posts are created with: 'publish' (default, goes live
	 * immediately) or 'draft' (staged for review before publishing). Chosen per
	 * import on the upload step and stored in the toposub_import_post_status option, so
	 * the choice holds across a chunked/resumable run. Filterable.
	 *
	 * Drafts compose cleanly with the SEO features: toposub_redirect_pairs() gathers
	 * only published posts, so a draft is not a 301 target and carries no canonical
	 * until the owner publishes it — at which point it joins the redirect map on its
	 * own.
	 *
	 * @return string 'publish' or 'draft'.
	 */
	function toposub_import_post_status() {
		$status = get_option( 'toposub_import_post_status', 'publish' );
		$status = ( 'draft' === $status ) ? 'draft' : 'publish';
		return (string) apply_filters( 'toposub_import_post_status', $status );
	}
}

if ( ! function_exists( 'toposub_create_post' ) ) {
	/**
	 * Create one post from a Substack item.
	 *
	 * @param array $d {
	 *     @type string $slug
	 *     @type string $title
	 *     @type string $subtitle
	 *     @type string $date_gmt   'Y-m-d H:i:s' in UTC.
	 *     @type string $html       Raw Substack HTML.
	 *     @type string $cover      Optional cover image URL (RSS enclosure).
	 *     @type string $source     Canonical …/p/<slug> URL.
	 *     @type string $audience   Optional: 'everyone' | 'only_paid'.
	 *     @type bool   $needs_full Optional: paid RSS preview, full text pending.
	 * }
	 * @return int New post ID, or 0 on failure.
	 */
	function toposub_create_post( $d ) {
		$post_id = wp_insert_post(
			array(
				'post_type'     => 'post',
				'post_status'   => toposub_import_post_status(),
				'post_title'    => wp_strip_all_tags( $d['title'] ),
				'post_name'     => sanitize_title( $d['slug'] ),
				'post_excerpt'  => empty( $d['subtitle'] ) ? '' : wp_strip_all_tags( $d['subtitle'] ),
				'post_content'  => '',
				'post_date_gmt' => $d['date_gmt'],
				'post_date'     => get_date_from_gmt( $d['date_gmt'] ),
				'post_author'   => toposub_default_author(),
				'post_category' => array( toposub_target_category() ),
			),
			true
		);
		if ( is_wp_error( $post_id ) || ! $post_id ) {
			return 0;
		}

		update_post_meta( $post_id, '_substack_slug', $d['slug'] );
		if ( ! empty( $d['source'] ) ) {
			update_post_meta( $post_id, '_substack_url', esc_url_raw( $d['source'] ) );
		}
		if ( ! empty( $d['audience'] ) ) {
			update_post_meta( $post_id, '_substack_audience', sanitize_key( $d['audience'] ) );
		}
		if ( ! empty( $d['needs_full'] ) ) {
			update_post_meta( $post_id, '_substack_needs_full_text', 1 );
		}

		$clean = toposub_clean_substack_html( $d['html'], $post_id );
		wp_update_post(
			array(
				'ID'           => $post_id,
				'post_content' => $clean['html'],
			)
		);

		// Flag for the internal-link rewrite phase if this post links to other
		// posts on the same publication (rewritten once all posts exist).
		if ( toposub_content_has_internal_links( $clean['html'] ) ) {
			update_post_meta( $post_id, '_substack_pending_links', 1 );
		}

		// Featured image rule: the FIRST image used in the post is always the hero.
		// Only if the post has no inline images do we fall back to the RSS cover.
		$thumb = $clean['first'];
		if ( ! $thumb && ! empty( $d['cover'] ) ) {
			$thumb = toposub_sideload( $d['cover'], $post_id );
		}
		if ( $thumb ) {
			set_post_thumbnail( $post_id, $thumb );
		}

		/**
		 * Fires after a Substack post has been imported and its body cleaned.
		 *
		 * The filing engine subscribes to this to sort the post into a category
		 * based on its subtitle/title; third parties can subscribe too (e.g. to
		 * add tags, geocode, or notify).
		 *
		 * @param int   $post_id The newly created post ID.
		 * @param array $d       The import item (slug, title, subtitle, source, …).
		 */
		do_action( 'toposub_post_imported', (int) $post_id, $d );

		return (int) $post_id;
	}
}

if ( ! function_exists( 'toposub_update_full_text' ) ) {
	/**
	 * Replace a paid post's preview with its full text from the export, and clear
	 * the pending flag. Used when the export meets a post flagged _substack_needs_full_text.
	 *
	 * @param int    $post_id Existing post.
	 * @param string $html    Full Substack HTML.
	 * @return bool True on update.
	 */
	function toposub_update_full_text( $post_id, $html ) {
		$clean = toposub_clean_substack_html( $html, $post_id );
		$ok    = wp_update_post(
			array(
				'ID'           => $post_id,
				'post_content' => $clean['html'],
			),
			true
		);
		if ( is_wp_error( $ok ) || ! $ok ) {
			return false;
		}
		delete_post_meta( $post_id, '_substack_needs_full_text' );
		if ( toposub_content_has_internal_links( $clean['html'] ) ) {
			update_post_meta( $post_id, '_substack_pending_links', 1 );
		}
		if ( ! get_post_thumbnail_id( $post_id ) && $clean['first'] ) {
			set_post_thumbnail( $post_id, $clean['first'] );
		}
		return true;
	}
}

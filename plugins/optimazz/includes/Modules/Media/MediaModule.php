<?php
/**
 * Advanced image/media optimization module.
 *
 * Front-end (output buffer):
 *  - lazy-load <img>/<iframe> + decoding=async, LCP-safe (first N stay eager),
 *  - add missing width/height (CLS), preload the LCP image,
 *  - serve AVIF/WebP via <picture> when a generated sibling exists,
 *  - YouTube facade (replace iframe with a click-to-load preview),
 *  - lazy-load CSS background images via IntersectionObserver.
 *
 * Back-end:
 *  - generate WebP/AVIF on upload, compress + resize + strip metadata.
 *
 * @package Optimazz
 */

namespace Optimazz\Modules\Media;

use Optimazz\Core\AbstractModule;
use Optimazz\Core\Paths;

defined( 'ABSPATH' ) || exit;

class MediaModule extends AbstractModule {

	/**
	 * Per-request image counter (for the LCP skip).
	 *
	 * @var int
	 */
	private $img_index = 0;

	/**
	 * Per-request counter of autoplaying <video>s (the first one is the hero and stays as it is).
	 *
	 * @var int
	 */
	private $video_index = 0;

	/**
	 * Captured LCP image src to preload.
	 *
	 * @var string
	 */
	private $lcp_src = '';

	/**
	 * The LCP image's own srcset/sizes, so the preload fetches the same
	 * right-sized file the browser would pick (no oversize, no duplicate).
	 *
	 * @var string
	 */
	private $lcp_srcset = '';

	/**
	 * @var string
	 */
	private $lcp_sizes = '';

	/**
	 * Whether the hero/LCP image has been identified this request (so it is
	 * kept eager and only one image is treated as the LCP).
	 *
	 * @var bool
	 */
	private $lcp_found = false;

	/**
	 * First above-the-fold CSS background image (the likely LCP hero on page
	 * builders), captured for preload.
	 *
	 * @var string
	 */
	private $lcp_bg = '';

	public function id() {
		return 'media';
	}

	public function name() {
		return __( 'Image Optimization', 'optimazz' );
	}

	/**
	 * Register back-end (upload) hooks always; front-end transforms only on the
	 * front end for anonymous visitors.
	 *
	 * @return void
	 */
	public function register() {
		// Compression / resize / strip on upload.
		if ( $this->option( 'compress', false ) ) {
			$q = (int) $this->option( 'quality', 82 );
			add_filter( 'jpeg_quality', function () use ( $q ) {
				return $q; } );
			add_filter( 'wp_editor_set_quality', function () use ( $q ) {
				return $q; } );
			add_filter( 'big_image_size_threshold', function () {
				return (int) $this->option( 'max_width', 2560 ); } );
		}

		// Generate next-gen formats when new images are uploaded.
		if ( $this->option( 'webp_generate', false ) ) {
			add_filter( 'wp_generate_attachment_metadata', array( $this, 'on_upload' ), 20, 2 );
		}

		if ( is_admin() || is_user_logged_in() ) {
			return;
		}
		add_action( 'template_redirect', array( $this, 'start_buffer' ), 1 );
	}

	/**
	 * Generate WebP/AVIF for a freshly uploaded image.
	 *
	 * @param array $metadata      Attachment metadata.
	 * @param int   $attachment_id Attachment ID.
	 * @return array
	 */
	public function on_upload( $metadata, $attachment_id ) {
		Converter::generate_for_attachment(
			$attachment_id,
			(int) $this->option( 'quality', 82 ),
			(bool) $this->option( 'avif', false )
		);
		return $metadata;
	}

	/**
	 * @return void
	 */
	public function start_buffer() {
		if ( is_feed() || is_embed() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return;
		}
		ob_start( array( $this, 'process' ) );
	}

	/**
	 * Transform media in the final HTML.
	 *
	 * @param string $html Page HTML.
	 * @return string
	 */
	public function process( $html ) {
		if ( ! $html ) {
			return $html;
		}

		$lazy       = (bool) $this->option( 'lazy_load', true );
		$dimensions = (bool) $this->option( 'add_dimensions', true );
		$webp       = (bool) $this->option( 'webp', false );
		$avif       = (bool) $this->option( 'avif', false );
		$lazy_ifr   = (bool) $this->option( 'lazy_iframes', true );
		$lazy_bg    = (bool) $this->option( 'lazy_bg', false );
		$lazy_video = (bool) $this->option( 'lazy_video', true );
		$yt         = (bool) $this->option( 'youtube_preview', false );
		$preload    = (bool) $this->option( 'preload_lcp', false );

		$skip_first = (int) $this->option( 'skip_first', 1 );
		$exclude    = array_filter( array_map( 'strval', (array) $this->option( 'exclusions', array() ) ) );

		// Each transform below fails open: if PCRE bails out (backtrack limit on
		// a very large page) preg_replace_callback returns null, and using that
		// would blank the page. Keep the last good HTML instead.

		// 1) Images.
		if ( $lazy || $dimensions || $webp || $avif || $preload ) {
			$out = preg_replace_callback(
				'#<img\b([^>]*)>#i',
				function ( $m ) use ( $lazy, $dimensions, $webp, $avif, $preload, $skip_first, $exclude ) {
					return $this->process_img( $m[0], $m[1], $lazy, $dimensions, $webp, $avif, $preload, $skip_first, $exclude );
				},
				$html
			);
			if ( null !== $out ) {
				$html = $out;
			}
		}

		// 2) YouTube facade (before generic iframe lazyload so it wins).
		if ( $yt ) {
			$out = preg_replace_callback(
				'#<iframe\b([^>]*)>\s*</iframe>#i',
				function ( $m ) {
					return $this->youtube_facade( $m[0], $m[1] );
				},
				$html
			);
			if ( null !== $out ) {
				$html = $out;
			}
		}

		// 3) Lazy-load remaining iframes.
		if ( $lazy_ifr ) {
			$out = preg_replace_callback(
				'#<iframe\b([^>]*)>#i',
				function ( $m ) {
					$attrs = $m[1];
					$add   = '';
					if ( '' === $this->attr( $attrs, 'loading' ) ) {
						$add .= ' loading="lazy"';
					}
					// Reserve embed space to prevent CLS when the iframe carries
					// width/height attributes and has no aspect-ratio yet.
					$w = (int) $this->attr( $attrs, 'width' );
					$h = (int) $this->attr( $attrs, 'height' );
					if ( $w > 0 && $h > 0 && false === stripos( $attrs, 'aspect-ratio' ) ) {
						$ar = 'aspect-ratio:' . $w . '/' . $h;
						if ( preg_match( '/\sstyle=(["\'])(.*?)\1/i', $attrs, $sm ) ) {
							$style = rtrim( trim( $sm[2] ), ';' );
							$style = '' === $style ? $ar : $style . ';' . $ar;
							$attrs = str_replace( $sm[0], ' style=' . $sm[1] . $style . $sm[1], $attrs );
						} else {
							$add .= ' style="' . $ar . '"';
						}
					}
					return '' === $add ? $m[0] : '<iframe' . $attrs . $add . '>';
				},
				$html
			);
			if ( null !== $out ) {
				$html = $out;
			}
		}

		// 3b) Videos: no download before play, and autoplaying videos further
		// down the page start loading only when scrolled near.
		$did_video = false;
		if ( $lazy_video ) {
			$out = preg_replace_callback(
				'#<video\b([^>]*)>(.*?)</video>#is',
				function ( $m ) use ( $exclude, &$did_video ) {
					return $this->process_video( $m[0], $m[1], $m[2], $exclude, $did_video );
				},
				$html
			);
			if ( null !== $out ) {
				$html = $out;
			} else {
				$did_video = false;
			}
		}
		// Capture the first inline background image (the likely LCP hero on
		// page-builder sites, which use CSS backgrounds rather than <img>).
		if ( $preload ) {
			$this->lcp_bg = self::first_bg_url( $html );
		}

		// 4) Lazy-load inline CSS background images. The FIRST one is left eager
		// — it is the above-the-fold hero and lazy-loading it would delay LCP.
		$did_bg = false;
		if ( $lazy_bg ) {
			$bg_seen = 0;
			$out     = preg_replace_callback(
				'#\sstyle=("|\')([^"\']*background-image\s*:\s*url\([^"\']*\)[^"\']*)\1#i',
				function ( $m ) use ( &$did_bg, &$bg_seen ) {
					if ( 0 === $bg_seen++ ) {
						return $m[0]; // Keep the hero background eager.
					}
					$did_bg = true;
					return ' data-oz-bg=' . $m[1] . esc_attr( $m[2] ) . $m[1];
				},
				$html
			);
			if ( null !== $out ) {
				$html = $out;
			} else {
				$did_bg = false;
			}
		}

		// 5) Inject a single LCP preload into <head>. Prefer a real hero <img>
		// (with its own srcset/sizes so the right-sized file is fetched); fall
		// back to the hero background only when there is no <img> to preload.
		// Preloading just one image avoids competing high-priority downloads.
		if ( $preload && false !== stripos( $html, '</head>' ) ) {
			$link = '';
			if ( '' !== $this->lcp_src ) {
				$link = '<link rel="preload" as="image" href="' . esc_url( $this->lcp_src ) . '"';
				// Only responsive-preload when both srcset and sizes exist, so
				// the browser can resolve the same variant it renders.
				if ( '' !== $this->lcp_srcset && '' !== $this->lcp_sizes ) {
					$link .= ' imagesrcset="' . esc_attr( $this->lcp_srcset ) . '" imagesizes="' . esc_attr( $this->lcp_sizes ) . '"';
				}
				$link .= ' fetchpriority="high">';
			} elseif ( '' !== $this->lcp_bg ) {
				$link = '<link rel="preload" as="image" href="' . esc_url( $this->lcp_bg ) . '" fetchpriority="high">';
			}
			if ( '' !== $link ) {
				$pos  = stripos( $html, '</head>' );
				$html = substr( $html, 0, $pos ) . $link . substr( $html, $pos );
			}
		}

		// 6) Inject the loader for YouTube / lazy backgrounds / lazy videos.
		if ( ( $yt || $did_bg || $did_video ) && false !== stripos( $html, '</body>' ) ) {
			$loader = '<style>' . self::facade_css() . '</style><script id="optimazz-media">' . self::loader_js() . '</script>';
			$pos    = strripos( $html, '</body>' );
			$html   = substr( $html, 0, $pos ) . $loader . substr( $html, $pos );
		}

		return $html;
	}

	/**
	 * Transform a single <img> tag.
	 *
	 * @param string $tag        Full tag.
	 * @param string $attrs      Attribute string.
	 * @param bool   $lazy       Lazy-load.
	 * @param bool   $dimensions Add width/height.
	 * @param bool   $webp       WebP <picture>.
	 * @param bool   $avif       AVIF <picture>.
	 * @param bool   $preload    Capture LCP preload.
	 * @param int    $skip_first Keep first N eager.
	 * @param array  $exclude    Exclusion keywords.
	 * @return string
	 */
	private function process_img( $tag, $attrs, $lazy, $dimensions, $webp, $avif, $preload, $skip_first, $exclude ) {
		foreach ( $exclude as $needle ) {
			if ( '' !== $needle && false !== stripos( $tag, $needle ) ) {
				return $tag;
			}
		}

		$src = $this->attr( $attrs, 'src' );
		if ( '' === $src || 0 === strpos( $src, 'data:' ) ) {
			return $tag;
		}

		$index = $this->img_index++;
		$add   = '';

		// Identify the LCP (hero) image FIRST — the first plausible hero, not
		// simply the first <img> (which is almost always the header logo). This
		// must happen before the lazy decision so we never lazy-load the hero:
		// lazy-loading the LCP image is the single biggest cause of a *worse*
		// LCP after activation, especially on mobile. Runs regardless of the
		// preload option so the eager/lazy choice is always correct; the preload
		// <link> itself is still gated by $preload below.
		$is_lcp_candidate = false;
		if ( ! $this->lcp_found && ! self::is_probable_logo( $tag ) ) {
			$w = (int) $this->attr( $attrs, 'width' );
			if ( 0 === $w || $w >= 150 ) { // when width is known, skip icon/logo-sized images.
				$is_lcp_candidate  = true;
				$this->lcp_found   = true;
				if ( $preload ) {
					$this->lcp_src    = $src;
					$this->lcp_srcset = $this->attr( $attrs, 'srcset' );
					$this->lcp_sizes  = $this->attr( $attrs, 'sizes' );
				}
			}
		}

		// Lazy / eager decision. The hero is always eager + high priority; a
		// small buffer of leading images stays eager; everything else lazy-loads.
		if ( $lazy && '' === $this->attr( $attrs, 'loading' ) ) {
			// Never duplicate attributes the theme already set.
			$dec = '' === $this->attr( $attrs, 'decoding' ) ? ' decoding="async"' : '';
			if ( $is_lcp_candidate ) {
				$add .= ( '' === $this->attr( $attrs, 'fetchpriority' ) ? ' fetchpriority="high"' : '' ) . $dec;
			} elseif ( $index < $skip_first ) {
				$add .= $dec; // above-the-fold buffer — keep eager, no lazy.
			} else {
				$add .= ' loading="lazy"' . $dec;
			}
		}

		$w_attr = (int) $this->attr( $attrs, 'width' );
		$h_attr = (int) $this->attr( $attrs, 'height' );

		if ( $dimensions && '' === $this->attr( $attrs, 'width' ) && '' === $this->attr( $attrs, 'height' ) ) {
			$path = $this->url_to_path( $src );
			if ( $path && is_readable( $path ) ) {
				$size = @getimagesize( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
				if ( $size && ! empty( $size[0] ) && ! empty( $size[1] ) ) {
					$w_attr = (int) $size[0];
					$h_attr = (int) $size[1];
					$add   .= ' width="' . $w_attr . '" height="' . $h_attr . '"';
				}
			}
		}

		// Reserve the image box to prevent layout shift (CLS). aspect-ratio only
		// takes effect when a dimension is auto, so it never overrides an explicit
		// CSS height — it just stops themes that force height:auto from collapsing
		// the box before the image loads. Merged into any existing style attr.
		if ( $dimensions && $w_attr > 0 && $h_attr > 0
			&& false === stripos( $attrs . $add, 'aspect-ratio' ) ) {
			$ar = 'aspect-ratio:' . $w_attr . '/' . $h_attr;
			if ( preg_match( '/\sstyle=(["\'])(.*?)\1/i', $attrs, $sm ) ) {
				$style = rtrim( trim( $sm[2] ), ';' );
				$style = '' === $style ? $ar : $style . ';' . $ar;
				$attrs = str_replace( $sm[0], ' style=' . $sm[1] . $style . $sm[1], $attrs );
			} else {
				$add .= ' style="' . $ar . '"';
			}
		}

		// Drop a trailing self-closing "/" before appending, so new attributes
		// don't land after it (`<img … / loading="lazy">`).
		$img = '' === $add ? $tag : '<img' . preg_replace( '#\s*/\s*$#', '', $attrs ) . $add . '>';

		// Wrap in <picture> with AVIF/WebP sources when siblings exist.
		if ( $webp || $avif ) {
			$srcset  = $this->attr( $attrs, 'srcset' );
			$sources = '';
			if ( $avif ) {
				$sources .= $this->source( 'avif', 'image/avif', $src, $srcset );
			}
			if ( $webp ) {
				$sources .= $this->source( 'webp', 'image/webp', $src, $srcset );
			}
			if ( '' !== $sources ) {
				$img = '<picture>' . $sources . $img . '</picture>';
				// This image is now served via client-negotiated <picture>
				// (webp/avif). We cannot know from the server which format the
				// browser will pick, so preloading the plain src would download
				// a file the browser never uses. Drop the preload for it.
				if ( $is_lcp_candidate ) {
					$this->lcp_src    = '';
					$this->lcp_srcset = '';
					$this->lcp_sizes  = '';
				}
			}
		}

		return $img;
	}

	/**
	 * Build a <source> for a next-gen format if a sibling exists.
	 *
	 * @param string $ext    Extension (webp|avif).
	 * @param string $mime   MIME type.
	 * @param string $src    Original src.
	 * @param string $srcset Original srcset.
	 * @return string
	 */
	private function source( $ext, $mime, $src, $srcset ) {
		if ( ! preg_match( '#\.(jpe?g|png)(\?.*)?$#i', $src ) ) {
			return '';
		}

		// Build the next-gen srcset candidate by candidate, keeping ONLY sizes
		// whose sibling file really exists. A browser that picks a <source> never
		// falls back to the <img> if that file fails, so listing a missing size
		// shows a broken image.
		$candidates = array();
		if ( '' !== trim( (string) $srcset ) ) {
			foreach ( explode( ',', $srcset ) as $cand ) {
				$cand = trim( $cand );
				if ( '' === $cand ) {
					continue;
				}
				$parts = preg_split( '/\s+/', $cand, 2 );
				$next  = $this->sibling_url( $parts[0], $ext );
				if ( '' !== $next ) {
					$candidates[] = $next . ( isset( $parts[1] ) ? ' ' . trim( $parts[1] ) : '' );
				}
			}
		}
		if ( empty( $candidates ) ) {
			$next = $this->sibling_url( $src, $ext );
			if ( '' === $next ) {
				return '';
			}
			$candidates[] = $next;
		}
		return '<source type="' . $mime . '" srcset="' . esc_attr( implode( ', ', $candidates ) ) . '">';
	}

	/**
	 * URL of the next-gen sibling of an image, or '' if that file doesn't exist.
	 *
	 * On an HTTPS page an http:// URL is upgraded to https://. Old content often
	 * hard-codes http:// image URLs; a plain <img> gets auto-upgraded by the
	 * browser, but an http:// candidate inside <picture><source> is BLOCKED as
	 * mixed content — and since a chosen <source> never falls back to the <img>,
	 * the image would render broken.
	 *
	 * @param string $url Image URL (jpg/png).
	 * @param string $ext Target extension (webp|avif).
	 * @return string
	 */
	private function sibling_url( $url, $ext ) {
		if ( ! preg_match( '#\.(jpe?g|png)(\?.*)?$#i', $url ) ) {
			return '';
		}
		$path = $this->url_to_path( $url );
		if ( ! $path || ! is_readable( preg_replace( '#\.(jpe?g|png)$#i', '.' . $ext, $path ) ) ) {
			return '';
		}
		$next = preg_replace( '#\.(jpe?g|png)(\?.*)?$#i', '.' . $ext . '$2', $url );
		if ( is_ssl() && 0 === stripos( $next, 'http://' ) ) {
			$next = 'https://' . substr( $next, 7 );
		}
		return $next;
	}

	/**
	 * Transform one <video> element.
	 *
	 * - A video that doesn't autoplay downloads nothing until it is played
	 *   when it has a poster image (preload="none"); without a poster it loads
	 *   only its first frame and length (preload="metadata"). An explicit
	 *   preload="none" / "metadata" set by the theme is kept.
	 * - An autoplaying video (a background video) keeps working: the first
	 *   autoplaying video on the page is left alone (it is usually the hero, above the
	 *   fold); later ones get their sources only when scrolled near.
	 *
	 * @param string $tag       Full <video>…</video>.
	 * @param string $attrs     <video> attribute string.
	 * @param string $inner     Inner HTML (<source>, <track>, fallback).
	 * @param array  $exclude   Exclusion keywords.
	 * @param bool   $did_video Set to true when the loader script is needed.
	 * @return string
	 */
	private function process_video( $tag, $attrs, $inner, $exclude, &$did_video ) {
		foreach ( array_merge( $exclude, array( 'no-lazy', 'skip-lazy', 'data-oz-video' ) ) as $needle ) {
			if ( '' !== $needle && false !== stripos( $attrs, $needle ) ) {
				return $tag;
			}
		}

		if ( preg_match( '/\sautoplay(?=[\s=>\/]|$)/i', $attrs ) ) {
			if ( 0 === $this->video_index++ ) {
				return $tag; // Probably the hero — loading it late would hurt LCP.
			}
			$attrs = preg_replace( '/\ssrc=/i', ' data-oz-src=', $attrs, -1, $c1 );
			$inner = preg_replace_callback(
				'#<source\b[^>]*>#i',
				function ( $s ) {
					return preg_replace( '/\ssrc=/i', ' data-oz-src=', $s[0] );
				},
				$inner,
				-1,
				$c2
			);
			$moved = $c1 + $c2;
			if ( null === $attrs || null === $inner || 0 === $moved ) {
				return $tag;
			}
			$did_video = true;
			return '<video' . self::set_attr( $attrs, 'preload', 'none' ) . ' data-oz-video>' . $inner . '</video>';
		}

		$preload = strtolower( $this->attr( $attrs, 'preload' ) );
		if ( '' === $preload && preg_match( '/\spreload(?=[\s>\/]|$)/i', $attrs ) ) {
			$preload = 'auto'; // A bare "preload" attribute means auto.
		}
		$poster = '' !== $this->attr( $attrs, 'poster' );
		if ( $poster && in_array( $preload, array( '', 'auto', 'metadata' ), true ) ) {
			$attrs = self::set_attr( $attrs, 'preload', 'none' );
		} elseif ( in_array( $preload, array( '', 'auto' ), true ) ) {
			$attrs = self::set_attr( $attrs, 'preload', 'metadata' );
		} else {
			return $tag;
		}
		return '<video' . $attrs . '>' . $inner . '</video>';
	}

	/**
	 * Set (or replace) one attribute in an attribute string.
	 *
	 * @param string $attrs Attribute string.
	 * @param string $name  Attribute name.
	 * @param string $value Value (plain word, no quotes).
	 * @return string
	 */
	private static function set_attr( $attrs, $name, $value ) {
		$pattern = '/\s' . preg_quote( $name, '/' ) . '(?:\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+))?(?=[\s>\/]|$)/i';
		$attrs   = (string) preg_replace( $pattern, '', $attrs );
		$attrs   = rtrim( $attrs );
		$self    = '/' === substr( $attrs, -1 );
		$attrs   = $self ? rtrim( substr( $attrs, 0, -1 ) ) : $attrs;
		return $attrs . ' ' . $name . '="' . $value . '"';
	}
	/**
	 * Replace a YouTube iframe with a click-to-load preview.
	 *
	 * @param string $tag   Full iframe tag.
	 * @param string $attrs Attribute string.
	 * @return string
	 */
	private function youtube_facade( $tag, $attrs ) {
		$src = $this->attr( $attrs, 'src' );
		if ( ! preg_match( '#(?:youtube(?:-nocookie)?\.com/embed/|youtu\.be/|youtube\.com/watch\?v=)([A-Za-z0-9_-]{6,})#i', $src, $m ) ) {
			return $tag;
		}
		$id    = $m[1];
		$title = $this->attr( $attrs, 'title' );
		$thumb = 'https://i.ytimg.com/vi/' . $id . '/hqdefault.jpg';
		return '<div class="oz-yt" data-oz-yt="' . esc_attr( $id ) . '" role="button" tabindex="0"'
			. ' aria-label="' . esc_attr( $title ? $title : __( 'Play video', 'optimazz' ) ) . '"'
			. ' style="background-image:url(' . esc_url( $thumb ) . ')"><span class="oz-yt__play"></span></div>';
	}

	/**
	 * Whether an <img> tag looks like a site logo or icon (so it should not be
	 * treated as the LCP hero). Matches the usual logo/icon markers in the
	 * src, class, id or alt.
	 *
	 * @param string $tag Full <img> tag.
	 * @return bool
	 */
	private static function is_probable_logo( $tag ) {
		return (bool) preg_match( '#logo|site-icon|custom-logo|favicon|/emoji/|wp-smiley#i', $tag );
	}

	/**
	 * Extract the first inline `background-image: url(...)` from a style
	 * attribute — the likely above-the-fold hero on page-builder sites.
	 * Returns '' when none is found or it is a data URI.
	 *
	 * @param string $html Page HTML.
	 * @return string
	 */
	private static function first_bg_url( $html ) {
		if ( ! preg_match(
			'#\sstyle\s*=\s*("|\')[^"\']*?background-image\s*:\s*url\(([^)]+)\)#i',
			$html,
			$m
		) ) {
			return '';
		}
		// Page builders (Elementor) HTML-encode the quotes inside the attribute
		// as &quot; / &#34; / &#039;, so decode entities then strip any quotes.
		$url = html_entity_decode( trim( $m[2] ), ENT_QUOTES );
		$url = trim( $url, " \t\"'" );
		if ( '' === $url || 0 === stripos( $url, 'data:' ) ) {
			return '';
		}
		return $url;
	}

	/**
	 * Map a same-origin URL to a local path (or '' if external).
	 *
	 * @param string $url URL.
	 * @return string
	 */
	private function url_to_path( $url ) {
		return Paths::url_to_path( $url );
	}

	/**
	 * Get an attribute value from an attribute string.
	 *
	 * @param string $attrs Attribute string.
	 * @param string $name  Attribute name.
	 * @return string
	 */
	private function attr( $attrs, $name ) {
		if ( preg_match( '#\s' . preg_quote( $name, '#' ) . '\s*=\s*("([^"]*)"|\'([^\']*)\')#i', $attrs, $m ) ) {
			return isset( $m[3] ) && '' !== $m[3] ? $m[3] : $m[2];
		}
		return '';
	}

	/**
	 * Minimal CSS for the YouTube facade.
	 *
	 * @return string
	 */
	private static function facade_css() {
		return '.oz-yt{position:relative;width:100%;aspect-ratio:16/9;background-size:cover;background-position:center;cursor:pointer}'
			. '.oz-yt__play{position:absolute;top:50%;left:50%;width:68px;height:48px;transform:translate(-50%,-50%);'
			. 'background:rgba(0,0,0,.55);border-radius:12px}'
			. '.oz-yt__play:before{content:"";position:absolute;top:50%;left:50%;transform:translate(-40%,-50%);'
			. 'border-style:solid;border-width:11px 0 11px 18px;border-color:transparent transparent transparent #fff}';
	}

	/**
	 * Vanilla loader for the YouTube facade, lazy backgrounds and lazy videos.
	 *
	 * @return string
	 */
	private static function loader_js() {
		return <<<'JS'
(function(){
"use strict";
function yt(el){var id=el.getAttribute("data-oz-yt");var f=document.createElement("iframe");
 f.setAttribute("src","https://www.youtube.com/embed/"+id+"?autoplay=1&rel=0");
 f.setAttribute("frameborder","0");f.setAttribute("allowfullscreen","");
 f.setAttribute("allow","accelerometer;autoplay;encrypted-media;gyroscope;picture-in-picture");
 f.style.width="100%";f.style.height="100%";f.style.position="absolute";f.style.inset="0";
 el.innerHTML="";el.appendChild(f);}
document.addEventListener("click",function(e){var el=e.target.closest&&e.target.closest(".oz-yt");if(el)yt(el);});
document.addEventListener("keydown",function(e){if((e.key==="Enter"||e.key===" ")&&e.target.classList&&e.target.classList.contains("oz-yt"))yt(e.target);});
var bg=[].slice.call(document.querySelectorAll("[data-oz-bg]"));
if(bg.length&&"IntersectionObserver"in window){
 var io=new IntersectionObserver(function(es){es.forEach(function(en){if(en.isIntersecting){
  en.target.setAttribute("style",en.target.getAttribute("data-oz-bg"));
  en.target.removeAttribute("data-oz-bg");io.unobserve(en.target);}});},{rootMargin:"200px"});
 bg.forEach(function(n){io.observe(n);});
}else{bg.forEach(function(n){n.setAttribute("style",n.getAttribute("data-oz-bg"));n.removeAttribute("data-oz-bg");});}
function lv(v){v.removeAttribute("data-oz-video");[v].concat([].slice.call(v.querySelectorAll("source"))).forEach(function(n){var s=n.getAttribute("data-oz-src");if(s){n.setAttribute("src",s);n.removeAttribute("data-oz-src");}});
 v.preload="auto";v.load();if(v.autoplay){var p=v.play();if(p&&p.catch){p.catch(function(){});}}}
var vs=[].slice.call(document.querySelectorAll("video[data-oz-video]"));
if(vs.length&&"IntersectionObserver"in window){
 var vo=new IntersectionObserver(function(es){es.forEach(function(en){if(en.isIntersecting){vo.unobserve(en.target);lv(en.target);}});},{rootMargin:"300px"});
 vs.forEach(function(v){vo.observe(v);});
}else{vs.forEach(lv);}
})();
JS;
	}
}

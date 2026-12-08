<?php
/**
 * Core Web Vitals Optimizer — automatic performance patches via WP filters.
 *
 * Phase 6B: No theme edits required. All optimizations use standard WordPress
 * filter hooks. Each optimization is independently toggleable via wp_options.
 *
 * Optimizations:
 *   1. Lazy loading + decoding=async on below-fold images
 *   2. fetchpriority=high on hero/LCP image
 *   3. Defer non-critical scripts
 *   4. font-display:swap for Google Fonts
 *   5. Preload hints for critical resources
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Autorankme_CWV_Optimizer {

	const OPTIONS_KEY = 'autorankme_cwv_settings';

	private static $image_count = 0;
	private static $initialized = false;

	/**
	 * Initialize CWV optimizations based on saved settings.
	 * Called on plugins_loaded if any optimizations are enabled.
	 */
	public static function init(): void {
		if ( self::$initialized ) return;
		self::$initialized = true;

		$settings = self::get_settings();

		// Don't run in admin or for logged-in users editing (preview should be clean)
		if ( is_admin() ) return;

		if ( $settings['lazy_images'] ) {
			add_filter( 'wp_get_attachment_image_attributes', array( __CLASS__, 'optimize_image_attrs' ), 20, 3 );
			add_filter( 'the_content', array( __CLASS__, 'optimize_content_images' ), 999 );
		}

		if ( $settings['defer_scripts'] ) {
			add_filter( 'script_loader_tag', array( __CLASS__, 'defer_scripts' ), 10, 3 );
		}

		if ( $settings['font_display_swap'] ) {
			add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_font_display_swap' ), 1 );
		}

		if ( $settings['preload_hints'] ) {
			add_action( 'wp_head', array( __CLASS__, 'inject_preload_hints' ), 2 );
		}
	}

	/**
	 * Get current CWV settings (all default to false = opt-in).
	 */
	public static function get_settings(): array {
		$defaults = array(
			'lazy_images'       => false,
			'defer_scripts'     => false,
			'font_display_swap' => false,
			'preload_hints'     => false,
		);
		$saved = get_option( self::OPTIONS_KEY, array() );
		return array_merge( $defaults, (array) $saved );
	}

	/**
	 * Update CWV settings.
	 */
	public static function update_settings( array $settings ): array {
		$allowed_keys = array( 'lazy_images', 'defer_scripts', 'font_display_swap', 'preload_hints' );
		$clean = array();
		foreach ( $allowed_keys as $key ) {
			$clean[ $key ] = ! empty( $settings[ $key ] );
		}
		update_option( self::OPTIONS_KEY, $clean );
		return $clean;
	}

	// ── 1. Image Optimization ──────────────────────────────────────────────

	/**
	 * Optimize attachment image attributes.
	 * First image gets fetchpriority=high (LCP), rest get lazy loading.
	 */
	public static function optimize_image_attrs( array $attr, WP_Post $attachment, $size ): array {
		self::$image_count++;

		if ( self::$image_count === 1 ) {
			// First image = likely hero/LCP → prioritize
			$attr['fetchpriority'] = 'high';
			$attr['loading']  = 'eager';
			$attr['decoding'] = 'sync';
		} else {
			// Below-fold images → lazy load
			if ( ! isset( $attr['loading'] ) ) {
				$attr['loading'] = 'lazy';
			}
			$attr['decoding'] = 'async';
		}

		return $attr;
	}

	/**
	 * Optimize inline images in post content.
	 *
	 * This is a `the_content` filter callback — its return value is
	 * rendered as HTML on the page. WordPress.org Plugin Review
	 * (R/8May26/T2) flagged the previous version because the rebuilt
	 * `<img>` tag concatenated the raw captured attribute substring
	 * back into the output without per-attribute escaping. Fixed by
	 * parsing each name/value pair, rejecting non-alphanumeric
	 * attribute names, and applying contextual escaping:
	 *   - esc_url()  for src / longdesc / usemap
	 *   - esc_attr() for everything else (including srcset; esc_attr's
	 *                HTML-attribute encoding does not break the
	 *                comma-separated URL list)
	 *
	 * Inline event handlers (on*) and `style` are dropped — they are
	 * never needed for CWV optimization, and removing them removes an
	 * XSS surface that would otherwise depend on upstream KSES.
	 */
	public static function optimize_content_images( string $content ): string {
		if ( empty( $content ) ) return $content;

		return preg_replace_callback( '/<img\s([^>]+)>/i', function( $matches ) {
			$raw_attrs = (string) $matches[1];

			// Parse name="value" / name='value' / name=value into pairs.
			// Preserves insertion order so the rebuilt tag visually
			// matches the source (helpful for diff-noise reviews).
			$pairs = array();
			if ( preg_match_all(
				'/([a-zA-Z_:][a-zA-Z0-9_:.-]*)\s*=\s*("([^"]*)"|\'([^\']*)\'|([^\s>]*))/',
				$raw_attrs,
				$found,
				PREG_SET_ORDER
			) ) {
				foreach ( $found as $p ) {
					$name  = strtolower( $p[1] );
					$value = '';
					if ( isset( $p[3] ) && $p[3] !== '' ) {
						$value = $p[3];
					} elseif ( isset( $p[4] ) && $p[4] !== '' ) {
						$value = $p[4];
					} elseif ( isset( $p[5] ) ) {
						$value = $p[5];
					}
					$pairs[ $name ] = $value;
				}
			}

			// Skip tiny/tracking images — same behaviour as before.
			if ( isset( $pairs['width'] ) && $pairs['width'] === '1' ) {
				return $matches[0];
			}

			// Inject our lazy/decoding hints only when the author
			// hasn't already set them. Mirrors the prior behaviour.
			if ( ! isset( $pairs['loading'] ) ) {
				$pairs['loading'] = 'lazy';
			}
			if ( ! isset( $pairs['decoding'] ) ) {
				$pairs['decoding'] = 'async';
			}

			$blocked   = array( 'style' );
			$url_attrs = array( 'src', 'longdesc', 'usemap' );

			$rebuilt = '<img';
			foreach ( $pairs as $name => $value ) {
				// Strip inline event handlers (onerror, onload, etc.).
				if ( strpos( $name, 'on' ) === 0 ) {
					continue;
				}
				if ( in_array( $name, $blocked, true ) ) {
					continue;
				}
				// Belt-and-suspenders: only allow standard HTML
				// attribute name characters in the rebuilt tag.
				if ( ! preg_match( '/^[a-zA-Z_:][a-zA-Z0-9_:.-]*$/', $name ) ) {
					continue;
				}
				if ( in_array( $name, $url_attrs, true ) ) {
					$rebuilt .= ' ' . $name . '="' . esc_url( $value ) . '"';
				} else {
					$rebuilt .= ' ' . $name . '="' . esc_attr( $value ) . '"';
				}
			}
			$rebuilt .= '>';
			return $rebuilt;
		}, $content );
	}

	// ── 2. Script Deferral ─────────────────────────────────────────────────

	/**
	 * Add defer to non-critical scripts.
	 * Skips: jQuery core, inline scripts, scripts already async/defer.
	 */
	public static function defer_scripts( string $tag, string $handle, string $src ): string {
		// Don't defer these critical scripts
		$skip = array( 'jquery-core', 'jquery', 'jquery-migrate', 'wp-polyfill' );
		if ( in_array( $handle, $skip, true ) ) return $tag;

		// Skip if already has defer or async
		if ( strpos( $tag, 'defer' ) !== false || strpos( $tag, 'async' ) !== false ) {
			return $tag;
		}

		// Skip inline scripts (no src)
		if ( empty( $src ) ) return $tag;

		// Add defer
		return str_replace( ' src=', ' defer src=', $tag );
	}

	// ── 3. Font Display Swap ───────────────────────────────────────────────

	/**
	 * Inject CSS to force font-display: swap on Google Fonts.
	 * Prevents Flash of Invisible Text (FOIT).
	 */
	public static function enqueue_font_display_swap(): void {
		// Empty anchor handle so we can attach inline CSS via the WP enqueue
		// system (per Plugin Review Team guidance — no raw <style> echoes).
		wp_register_style( 'autorankme-font-swap', false, array(), AUTORANKME_VERSION );
		wp_enqueue_style( 'autorankme-font-swap' );
		wp_add_inline_style(
			'autorankme-font-swap',
			'@font-face { font-display: swap !important; }'
		);
	}

	// ── 4. Preload Hints ───────────────────────────────────────────────────

	/**
	 * Inject preload hints for critical resources.
	 */
	public static function inject_preload_hints(): void {
		// Preload the main stylesheet
		$style_uri = get_stylesheet_uri();
		if ( $style_uri ) {
			echo '<link rel="preload" href="' . esc_url( $style_uri ) . '" as="style">' . "\n";
		}

		// Preload hero image if this is a singular post with a featured image
		if ( is_singular() && has_post_thumbnail() ) {
			$thumb_url = get_the_post_thumbnail_url( null, 'large' );
			if ( $thumb_url ) {
				echo '<link rel="preload" href="' . esc_url( $thumb_url ) . '" as="image">' . "\n";
			}
		}
	}
}

<?php
defined( 'ABSPATH' ) || exit;

/**
 * Handles CSS background-image optimisation.
 *
 * Strategy:
 *  1. Parse inline `style="background-image:url(...)"` attributes in the HTML.
 *  2. Enqueue a small JavaScript snippet that detects AVIF/WebP support and
 *     swaps background-image URLs to the optimised versions at runtime.
 *     (A CSS-only approach via @media type="image/avif" isn't universally
 *     supported, so JS detection is more reliable.)
 *  3. For server-rendered CSS files we rewrite the file contents and cache a
 *     converted copy, then swap the enqueued URL.
 */
class Dcawio_CSS_Handler {

    private Dcawio_Converter $converter;
    private Dcawio_Settings  $settings;

    // Hold a map of original URL → {avif, webp} for inline style injection
    private array $bg_map = [];

    const IMG_REGEX = '/url\s*\(\s*["\']?([^"\')\s]+\.(?:jpe?g|png|gif|bmp|webp))(\?[^"\')\s]*)?\s*["\']?\)/i';

    public function __construct( Dcawio_Converter $converter, Dcawio_Settings $settings ) {
        $this->converter = $converter;
        $this->settings  = $settings;
    }

    public function init(): void {
        if ( ! $this->settings->get( 'process_backgrounds', true ) ) {
            return;
        }

        add_action( 'wp_footer', [ $this, 'inject_bg_switcher_script' ], 99 );
    }

    /**
     * Scan HTML for inline background-image styles and replace with optimised URLs.
     */
    public function process_html( string $html ): string {
        // Find all style attributes containing background-image
        $html = preg_replace_callback(
            '/\bstyle=["\']([^"\']*background(?:-image)?\s*:[^"\']+)["\']/',
            [ $this, 'rewrite_style_attr' ],
            $html
        );

        // Also handle <style> blocks inside the page (theme inline styles)
        $html = preg_replace_callback(
            '/<style\b[^>]*>(.*?)<\/style>/is',
            [ $this, 'rewrite_style_block' ],
            $html
        );

        return $html;
    }

    // ─────────────────────────────────────────────────────────────────────────

    private function rewrite_style_attr( array $m ): string {
        $full_attr  = $m[0];     // style="..."
        $style_val  = $m[1];     // the value inside quotes

        $rewritten = $this->replace_bg_urls( $style_val );
        if ( $rewritten === $style_val ) {
            return $full_attr; // nothing changed
        }

        // Determine quote character used
        $quote = $full_attr[6]; // 6th char after "style=" is the opening quote
        return 'style=' . $quote . $rewritten . $quote;
    }

    private function rewrite_style_block( array $m ): string {
        $full_block = $m[0];
        $css        = $m[1];

        $rewritten = $this->replace_bg_urls( $css );
        if ( $rewritten === $css ) {
            return $full_block;
        }

        // Preserve opening <style> tag
        preg_match( '/<style\b[^>]*>/i', $full_block, $open );
        return ( $open[0] ?? '<style>' ) . $rewritten . '</style>';
    }

    /**
     * Replace background-image URL() references in a CSS string with the
     * best available optimised version AND register them in $bg_map for the
     * JS switcher (so browsers that support AVIF/WebP get the right file).
     */
    private function replace_bg_urls( string $css ): string {
        return preg_replace_callback(
            self::IMG_REGEX,
            function ( array $m ) {
                $original_url = $m[1] . ( $m[2] ?? '' );
                $absolute_url = $this->make_absolute( $original_url );
                if ( ! $absolute_url ) {
                    return $m[0];
                }

                // Convert for desktop (server will decide; JS will swap for mobile)
                $desktop = $this->converter->convert( $absolute_url, false );
                $mobile  = $this->converter->convert( $absolute_url, true );

                if ( empty( $desktop ) && empty( $mobile ) ) {
                    return $m[0]; // failed
                }

                // Register for JS switcher
                $this->bg_map[ $absolute_url ] = [
                    'desktop' => $desktop,
                    'mobile'  => $mobile,
                    'original' => $absolute_url,
                ];

                // Pick best desktop URL to use as the default (server-side)
                $best = $this->pick_best( $desktop ) ?? $absolute_url;

                return 'url("' . esc_url( $best ) . '")';
            },
            $css
        );
    }

    // ─────────────────────────────────────────────────────────────────────────
    // JS switcher – runs in browser to swap backgrounds per format support
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Inject a small inline script that:
     *  a) Detects AVIF/WebP support via a tiny image probe.
     *  b) Swaps background-image of any element whose computed style contains
     *     one of our optimised URLs.
     */
    public function inject_bg_switcher_script(): void {
        if ( empty( $this->bg_map ) ) {
            // Even if bg_map is empty (e.g. buffering order issue), inject
            // the format-detection helper so themes can use it.
        }

        $breakpoint = (int) $this->settings->get( 'mobile_breakpoint', 768 );
        $map_json   = wp_json_encode( array_values( $this->bg_map ) );
        ?>
<script id="dcawio-bg-switcher">
(function(){
    'use strict';

    var BG_MAP       = <?php echo wp_json_encode( array_values( $this->bg_map ) ); ?>;
    var BREAKPOINT   = <?php echo (int) $breakpoint; ?>;
    var isMobile     = window.innerWidth <= BREAKPOINT;

    // Format detection via tiny probes
    function supportsFormat(type, dataUri, cb) {
        var img = new Image();
        img.onload  = function(){ cb(img.width === 1 && img.height === 1); };
        img.onerror = function(){ cb(false); };
        img.src = dataUri;
    }

    var AVIF_PROBE = 'data:image/avif;base64,AAAAIGZ0eXBhdmlmAAAAAGF2aWZtaWYxbWlhZk1BMUEAAADybWV0YQAAAAAAAAAoaGRscgAAAAAAAAAAcGljdAAAAAAAAAAAAAAAAGxpYmF2aWYAAAAADnBpdG0AAAAAAAEAAAAeaWxvYwAAAABEAAABAAEAAAABAAABGgAAABcAAAAoaWluZgAAAAAAAQAAABppbmZlAgAAAAABAABhdjAxQ29sb3IAAAAAamlwcnAAAABLaXBjbwAAABRpc3BlAAAAAAAAAAEAAAABAAAAEHBpeGkAAAAAAwgICAAAAAxhdjFDgS0AAAAAABNjb2xybmNseAACAAIAAoAAAAAXaXBtYQAAAAAAAAABAAEEAQKDBAAAAB9tZGF0EgAKBzgADlAgIGkyCR/wAABAAACeyCR/TkAAAA==';
    var WEBP_PROBE = 'data:image/webp;base64,UklGRiIAAABXRUJQVlA4IBYAAAAwAQCdASoBAAEADsD+JaQAA3AAAAAA';

    function pickUrl(entry, format) {
        var variants = isMobile ? entry.mobile : entry.desktop;
        if (variants && variants[format]) return variants[format];
        // Fallback to the other device's variant
        var other = isMobile ? entry.desktop : entry.mobile;
        if (other && other[format]) return other[format];
        return null;
    }

    function swapBackgrounds(format) {
        if (!BG_MAP || !BG_MAP.length) return;
        BG_MAP.forEach(function(entry) {
            var url = pickUrl(entry, format);
            if (!url) return;
            // Find all elements that might reference the original background
            swapOnElements(entry.original, url);
        });
    }

    function swapOnElements(originalUrl, newUrl) {
        // Walk all elements and check computed background-image
        var all = document.querySelectorAll('[style*="background"]');
        all.forEach(function(el) {
            var style = el.getAttribute('style') || '';
            if (style.indexOf(originalUrl) !== -1) {
                el.setAttribute('style', style.replace(
                    new RegExp(escapeReg(originalUrl), 'g'), newUrl
                ));
            }
        });

        // Also handle elements whose background is set via inline style during PHP rewrite
        var bgEls = document.querySelectorAll('[data-dcawio-bg]');
        bgEls.forEach(function(el) {
            if (el.dataset.dcawioBgOriginal === originalUrl) {
                el.style.backgroundImage = 'url("' + newUrl + '")';
            }
        });
    }

    function escapeReg(s) {
        return s.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
    }

    // Run detection after DOM ready
    document.addEventListener('DOMContentLoaded', function() {
        supportsFormat('avif', AVIF_PROBE, function(avif) {
            if (avif) {
                swapBackgrounds('avif');
                return;
            }
            supportsFormat('webp', WEBP_PROBE, function(webp) {
                if (webp) {
                    swapBackgrounds('webp');
                }
                // else: keep original URLs already in place
            });
        });
    });

    // Expose for theme use
    window.DCAWIO = { supportsFormat: supportsFormat };
})();
</script>
        <?php
    }

    // ─────────────────────────────────────────────────────────────────────────

    private function make_absolute( string $url ): string|false {
        $url = strtok( $url, '?' );
        if ( str_starts_with( $url, 'http' ) ) {
            return $url;
        }
        if ( str_starts_with( $url, '//' ) ) {
            return 'https:' . $url;
        }
        if ( str_starts_with( $url, '/' ) ) {
            return rtrim( site_url(), '/' ) . $url;
        }
        if ( str_starts_with( $url, 'wp-content/' ) || str_starts_with( $url, 'wp-includes/' ) ) {
            return rtrim( site_url(), '/' ) . '/' . $url;
        }
        return false;
    }

    private function pick_best( array $variants ): string|null {
        return $variants['avif'] ?? $variants['webp'] ?? null;
    }
}

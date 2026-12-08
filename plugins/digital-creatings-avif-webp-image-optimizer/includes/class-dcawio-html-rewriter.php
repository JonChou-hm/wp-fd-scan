<?php
defined( 'ABSPATH' ) || exit;

/**
 * Intercepts final HTML output and rewrites <img> tags to <picture> elements
 * that serve AVIF/WebP variants based on browser support and device type.
 */
class Dcawio_HTML_Rewriter {

    private Dcawio_Converter $converter;
    private Dcawio_Settings  $settings;
    private ?Dcawio_Gravatar $gravatar;
    private ?Dcawio_CSS_Handler $css_handler = null;
    private bool $buffer_started = false;
    private int $buffer_level = 0;

    // Image extensions we process
    const IMG_EXTENSIONS = 'jpe?g|png|gif|bmp|webp';

    public function __construct( Dcawio_Converter $converter, Dcawio_Settings $settings, ?Dcawio_Gravatar $gravatar = null ) {
        $this->converter = $converter;
        $this->settings  = $settings;
        $this->gravatar  = $gravatar;
    }

    public function set_css_handler( Dcawio_CSS_Handler $css_handler ): void {
        $this->css_handler = $css_handler;
    }

    public function init(): void {
        // Buffer the entire page output (CSS background processing runs inside this callback).
        add_action( 'template_redirect', [ $this, 'start_buffering' ] );
        add_action( 'shutdown', [ $this, 'stop_buffering' ], 0 );
        add_action( 'wp_head', [ $this, 'inject_frontend_styles' ] );
        add_filter( 'woocommerce_single_product_image_thumbnail_html', [ $this, 'rewrite_woocommerce_gallery_html' ], 99, 2 );
    }

    public function inject_frontend_styles(): void {
        echo '<style id="dcawio-frontend-compat">picture { display: contents; }</style>' . "\n";
    }

    public function start_buffering(): void {
        // Don't process admin, feeds, REST, AJAX, or non-HTML responses
        if ( is_admin() || is_feed() || is_robots() || defined( 'REST_REQUEST' ) || wp_doing_ajax() ) {
            return;
        }
        if ( $this->buffer_started ) {
            return;
        }
        $this->buffer_level = ob_get_level();
        ob_start( [ $this, 'rewrite_html' ] );
        $this->buffer_started = true;
    }

    public function stop_buffering(): void {
        if ( ! $this->buffer_started ) {
            return;
        }

        if ( ob_get_level() === $this->buffer_level + 1 ) {
            ob_end_flush();
        }

        $this->buffer_started = false;
    }

    /**
     * Main callback for output buffering.
     */
    public function rewrite_html( string $html ): string {
        if ( empty( trim( $html ) ) ) {
            return $html;
        }

        // Only process HTML documents
        if ( stripos( $html, '<html' ) === false && stripos( $html, '<!DOCTYPE' ) === false ) {
            return $html;
        }

        $html = $this->rewrite_img_tags( $html );
        $html = $this->rewrite_gallery_attributes( $html );
        $html = $this->inject_lazy_script( $html );

        if ( $this->css_handler instanceof Dcawio_CSS_Handler ) {
            $html = $this->css_handler->process_html( $html );
        }

        return $html;
    }

    // ─────────────────────────────────────────────────────────────────────────
    // <img> → <picture> rewriting
    // ─────────────────────────────────────────────────────────────────────────

    private function rewrite_img_tags( string $html ): string {
        // Match <img ...> tags (self-closing or not)
        return preg_replace_callback(
            '/<img\s[^>]+>/i',
            [ $this, 'process_img_tag' ],
            $html
        );
    }

    private function process_img_tag( array $matches ): string {
        $tag = $matches[0];

        // Extract src attribute
        if ( ! preg_match( '/\bsrc=["\']([^"\']+)["\']/', $tag, $src_m ) ) {
            return $tag;
        }
        $src = $src_m[1];

        // Only process supported image types
        if ( ! preg_match( '/\.(' . self::IMG_EXTENSIONS . ')(\?|$)/i', $src ) ) {
            return $tag;
        }

        // Make absolute URL
        $src = $this->make_absolute( $src );
        if ( ! $src ) {
            return $tag;
        }

        if ( $this->gravatar && $this->gravatar->is_enabled() && $this->gravatar->is_gravatar_url( $src ) ) {
            return $this->gravatar->rewrite_img_tag( $tag, $src );
        }

        if ( $this->settings->is_excluded( $src ) ) {
            return $tag;
        }

        // Handle WooCommerce gallery images inside output buffering rewriter
        if ( $this->is_woocommerce_gallery_image( $tag ) ) {
            $variants = $this->converter->convert_responsive( $src );
            if ( empty( $variants['desktop'] ) && empty( $variants['mobile'] ) ) {
                return $this->maybe_add_lazy( $tag );
            }
            return $this->rewrite_img_tag_attributes( $tag, $src, $variants );
        }

        if ( apply_filters( 'dcawio_skip_img_rewrite', false, $tag, $src ) ) {
            return $this->maybe_add_lazy( $tag );
        }

        // Get converted variants
        $variants = $this->converter->convert_responsive( $src );
        if ( empty( $variants['desktop'] ) && empty( $variants['mobile'] ) ) {
            if ( class_exists( 'Dcawio_Cloudflare', false ) && Dcawio_Cloudflare::compatibility_enabled() ) {
                Dcawio_Cloudflare::mark_page_incomplete();
            }

            // Conversion failed or not supported; still add lazy load
            return $this->maybe_add_lazy( $tag );
        }

        return $this->build_picture( $tag, $src, $variants );
    }

    /**
     * Build a <picture> element with <source> tags for each format and device.
     */
    private function build_picture( string $original_img, string $src, array $variants ): string {
        $breakpoint = (int) $this->settings->get( 'mobile_breakpoint', 768 );
        $lazy       = (bool) $this->settings->get( 'lazy_load', true );

        // Extract width/height/class/alt/style/etc from original tag for the fallback <img>
        $img_attrs = $this->strip_src( $original_img );

        // Add loading="lazy" if enabled and not already present (skip LCP / priority images).
        if ( $lazy && ! preg_match( '/\bloading=["\']/', $img_attrs ) && ! $this->is_priority_img( $img_attrs ) ) {
            $img_attrs = rtrim( $img_attrs, ' /' ) . ' loading="lazy"';
        }

        // Add decoding="async"
        if ( ! preg_match( '/\bdecoding=["\']/', $img_attrs ) ) {
            $img_attrs = rtrim( $img_attrs, ' /' ) . ' decoding="async"';
        }

        $sources = '';

        // Build sources: mobile first (narrow screens), then desktop
        $formats = $variants['formats'];
        foreach ( $formats as $format ) {
            if ( $format === 'original' ) {
                continue;
            }

            $mime = $this->format_mime( $format );

            if ( ! empty( $variants['mobile'][ $format ] ) ) {
                $mobile_url = esc_url( $variants['mobile'][ $format ] );
                $sources .= sprintf(
                    '<source media="(max-width: %dpx)" srcset="%s" type="%s">%s',
                    $breakpoint,
                    $mobile_url,
                    $mime,
                    "\n"
                );
            }

            if ( ! empty( $variants['desktop'][ $format ] ) ) {
                $desktop_url = esc_url( $variants['desktop'][ $format ] );
                $sources .= sprintf(
                    '<source srcset="%s" type="%s">%s',
                    $desktop_url,
                    $mime,
                    "\n"
                );
            }
        }

        // Fallback <img> keeps original src for browsers with no <picture> support
        $fallback_img = sprintf( '<img src="%s" %s>', esc_url( $src ), trim( $img_attrs ) );

        $picture = sprintf(
            "<picture>\n%s%s\n</picture>",
            $sources,
            $fallback_img
        );

        return (string) apply_filters( 'dcawio_picture_html', $picture, $original_img, $src, $variants );
    }

    /**
     * Hero / logo / other above-the-fold images should keep eager or high fetchpriority.
     */
    private function is_priority_img( string $img_attrs ): bool {
        if ( apply_filters( 'dcawio_is_priority_img', false, $img_attrs ) ) {
            return true;
        }
        if ( preg_match( '/\bfetchpriority=["\']high["\']/', $img_attrs ) ) {
            return true;
        }
        if ( preg_match( '/\bloading=["\']eager["\']/', $img_attrs ) ) {
            return true;
        }
        if ( preg_match( '/\bii-img-priority\b/', $img_attrs ) ) {
            return true;
        }
        if ( preg_match( '/\bdata-dcawio-skip-lazy\b/', $img_attrs ) ) {
            return true;
        }

        return false;
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Lazy load script injection
    // ─────────────────────────────────────────────────────────────────────────

    private function inject_lazy_script( string $html ): string {
        // The browser's native loading="lazy" handles lazy loading now.
        // We only add a small script for background images (handled by CSS handler).
        return $html;
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Helpers
    // ─────────────────────────────────────────────────────────────────────────

    private function make_absolute( string $url ): string|false {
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

    private function is_woocommerce_gallery_image( string $img_attrs ): bool {
        // WooCommerce gallery main images and thumbnails have data-large_image or data-src attributes
        if ( preg_match( '/\bdata-large_image=["\']/', $img_attrs ) || preg_match( '/\bdata-src=["\']/', $img_attrs ) ) {
            return true;
        }
        // Match standard WooCommerce gallery classes
        if ( preg_match( '/\bclass=["\'][^"\']*(?:wp-post-image|attachment-woocommerce_thumbnail|woocommerce-product-gallery)/', $img_attrs ) ) {
            return true;
        }
        return false;
    }

    private function strip_src( string $tag ): string {
        // Remove src="..." from tag and strip the <img tag start/end
        $attrs = preg_replace( '/<img\s*/i', '', $tag );
        $attrs = preg_replace( '/\bsrc=["\'][^"\']*["\']/', '', $attrs );
        $attrs = rtrim( $attrs, '>/\s' );
        return trim( $attrs );
    }

    private function maybe_add_lazy( string $tag ): string {
        if ( ! $this->settings->get( 'lazy_load', true ) ) {
            return $tag;
        }
        if ( preg_match( '/\bloading=["\']/', $tag ) ) {
            return $tag;
        }
        $attrs = preg_replace( '/^<img\s*/i', '', $tag );
        $attrs = rtrim( (string) $attrs, '>/' );
        if ( $this->is_priority_img( $attrs ) ) {
            return $tag;
        }

        return str_replace( '<img ', '<img loading="lazy" ', $tag );
    }

    private function format_mime( string $format ): string {
        return match ( $format ) {
            'avif'  => 'image/avif',
            'webp'  => 'image/webp',
            default => 'image/jpeg',
        };
    }

    public function rewrite_woocommerce_gallery_html( string $html, $attachment_id = null ): string {
        if ( empty( trim( $html ) ) ) {
            return $html;
        }

        // 1. Rewrite standard single URL attributes (src, href, data-thumb, data-src, data-large_image)
        $html = preg_replace_callback(
            '/(href|src|data-thumb|data-src|data-large_image)=["\']([^"\']+)["\']/i',
            function ( array $m ) {
                $attr = $m[1];
                $url  = $m[2];

                if ( ! preg_match( '/\.(' . self::IMG_EXTENSIONS . ')(\?|$)/i', $url ) ) {
                    return $m[0];
                }

                $absolute_url = $this->make_absolute( $url );
                if ( ! $absolute_url ) {
                    return $m[0];
                }

                if ( $this->settings->is_excluded( $absolute_url ) ) {
                    return $m[0];
                }

                $optimized_url = $this->get_best_format_url( $absolute_url );
                if ( $optimized_url === $absolute_url ) {
                    return $m[0];
                }

                return $attr . '="' . esc_url( $optimized_url ) . '"';
            },
            $html
        );

        // 2. Rewrite srcset attributes
        $html = preg_replace_callback(
            '/srcset=["\']([^"\']+)["\']/i',
            function ( array $m ) {
                $srcset_val = $m[1];
                $parts = explode( ',', $srcset_val );
                $new_parts = [];

                foreach ( $parts as $part ) {
                    $part = trim( $part );
                    if ( empty( $part ) ) {
                        continue;
                    }
                    $subparts = preg_split( '/\s+/', $part );
                    if ( empty( $subparts[0] ) ) {
                        $new_parts[] = $part;
                        continue;
                    }

                    $url = $subparts[0];
                    if ( ! preg_match( '/\.(' . self::IMG_EXTENSIONS . ')(\?|$)/i', $url ) ) {
                        $new_parts[] = $part;
                        continue;
                    }

                    $absolute_url = $this->make_absolute( $url );
                    if ( ! $absolute_url ) {
                        $new_parts[] = $part;
                        continue;
                    }

                    if ( $this->settings->is_excluded( $absolute_url ) ) {
                        $new_parts[] = $part;
                        continue;
                    }

                    $optimized_url = $this->get_best_format_url( $absolute_url );
                    $subparts[0] = $optimized_url;
                    $new_parts[] = implode( ' ', $subparts );
                }

                return 'srcset="' . esc_attr( implode( ', ', $new_parts ) ) . '"';
            },
            $html
        );

        return $html;
    }

    private function get_best_format_url( string $src ): string {
        $variants = $this->converter->convert_responsive( $src );
        if ( empty( $variants['desktop'] ) ) {
            return $src;
        }

        $formats = $variants['formats'];
        $accept  = $_SERVER['HTTP_ACCEPT'] ?? '';

        if ( in_array( 'avif', $formats, true ) && ! empty( $variants['desktop']['avif'] ) && str_contains( $accept, 'image/avif' ) ) {
            return $variants['desktop']['avif'];
        }

        if ( in_array( 'webp', $formats, true ) && ! empty( $variants['desktop']['webp'] ) ) {
            return $variants['desktop']['webp'];
        }

        return $src;
    }

    private function rewrite_img_tag_attributes( string $tag, string $src, array $variants ): string {
        $optimized_url = $this->get_best_format_url_from_variants( $variants );
        if ( $optimized_url === $src ) {
            return $tag;
        }

        // 1. Rewrite src attribute
        $tag = preg_replace( '/\bsrc=["\']([^"\']+)["\']/i', 'src="' . esc_url( $optimized_url ) . '"', $tag );

        // 2. Rewrite data-src attribute if present
        if ( preg_match( '/\bdata-src=["\']/', $tag ) ) {
            $tag = preg_replace( '/\bdata-src=["\']([^"\']+)["\']/i', 'data-src="' . esc_url( $optimized_url ) . '"', $tag );
        }

        // 3. Rewrite data-large_image attribute if present
        if ( preg_match( '/\bdata-large_image=["\']/', $tag, $large_m ) ) {
            $large_src = $large_m[1];
            $large_absolute = $this->make_absolute( $large_src );
            if ( $large_absolute ) {
                $large_optimized = $this->get_best_format_url( $large_absolute );
                $tag = preg_replace( '/\bdata-large_image=["\']([^"\']+)["\']/i', 'data-large_image="' . esc_url( $large_optimized ) . '"', $tag );
            }
        }

        // 4. Rewrite srcset attribute if present
        if ( preg_match( '/\bsrcset=["\']([^"\']+)["\']/i', $tag, $srcset_m ) ) {
            $srcset_val = $srcset_m[1];
            $parts = explode( ',', $srcset_val );
            $new_parts = [];

            foreach ( $parts as $part ) {
                $part = trim( $part );
                if ( empty( $part ) ) {
                    continue;
                }
                $subparts = preg_split( '/\s+/', $part );
                if ( empty( $subparts[0] ) ) {
                    $new_parts[] = $part;
                    continue;
                }

                $url = $subparts[0];
                $absolute_url = $this->make_absolute( $url );
                if ( $absolute_url && ! $this->settings->is_excluded( $absolute_url ) ) {
                    $subparts[0] = $this->get_best_format_url( $absolute_url );
                }
                $new_parts[] = implode( ' ', $subparts );
            }

            $tag = preg_replace( '/\bsrcset=["\']([^"\']+)["\']/i', 'srcset="' . esc_attr( implode( ', ', $new_parts ) ) . '"', $tag );
        }

        return $tag;
    }

    private function get_best_format_url_from_variants( array $variants ): string {
        $formats = $variants['formats'];
        $accept  = $_SERVER['HTTP_ACCEPT'] ?? '';

        if ( in_array( 'avif', $formats, true ) && ! empty( $variants['desktop']['avif'] ) && str_contains( $accept, 'image/avif' ) ) {
            return $variants['desktop']['avif'];
        }

        if ( in_array( 'webp', $formats, true ) && ! empty( $variants['desktop']['webp'] ) ) {
            return $variants['desktop']['webp'];
        }

        return $variants['original'] ?? '';
    }

    private function rewrite_gallery_attributes( string $html ): string {
        // Rewrite data-thumb and data-large_image globally
        $html = preg_replace_callback(
            '/\b(data-thumb|data-large_image)=["\']([^"\']+)["\']/i',
            function ( array $m ) {
                $attr = $m[1];
                $url  = $m[2];

                if ( ! preg_match( '/\.(' . self::IMG_EXTENSIONS . ')(\?|$)/i', $url ) ) {
                    return $m[0];
                }

                $absolute_url = $this->make_absolute( $url );
                if ( ! $absolute_url ) {
                    return $m[0];
                }

                if ( $this->settings->is_excluded( $absolute_url ) ) {
                    return $m[0];
                }

                $optimized_url = $this->get_best_format_url( $absolute_url );
                if ( $optimized_url === $absolute_url ) {
                    return $m[0];
                }

                return $attr . '="' . esc_url( $optimized_url ) . '"';
            },
            $html
        );

        // Rewrite href attributes in anchors wrapping images or pointing to images
        $html = preg_replace_callback(
            '/<a\s[^>]*\bhref=["\']([^"\']+)["\'][^>]*>/i',
            function ( array $m ) {
                $tag = $m[0];
                $url = $m[1];

                if ( ! preg_match( '/\.(' . self::IMG_EXTENSIONS . ')(\?|$)/i', $url ) ) {
                    return $tag;
                }

                $absolute_url = $this->make_absolute( $url );
                if ( ! $absolute_url ) {
                    return $tag;
                }

                if ( $this->settings->is_excluded( $absolute_url ) ) {
                    return $tag;
                }

                $optimized_url = $this->get_best_format_url( $absolute_url );
                if ( $optimized_url === $absolute_url ) {
                    return $tag;
                }

                return str_replace( $url, esc_url( $optimized_url ), $tag );
            },
            $html
        );

        return $html;
    }
}

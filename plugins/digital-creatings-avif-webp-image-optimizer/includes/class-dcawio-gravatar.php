<?php
defined( 'ABSPATH' ) || exit;

/**
 * Downloads Gravatar images locally, optimises them, and serves from dcaw-cache.
 *
 * Reduces third-party requests to secure.gravatar.com and allows AVIF/WebP delivery.
 */
class Dcawio_Gravatar {

    private Dcawio_Settings  $settings;
    private Dcawio_Converter $converter;

    /** Re-fetch avatars from Gravatar after this many seconds. */
    const SOURCE_TTL = 604800; // 7 days

    const CACHE_SUBDIR = 'gravatars';

    public function __construct( Dcawio_Settings $settings, Dcawio_Converter $converter ) {
        $this->settings  = $settings;
        $this->converter = $converter;
    }

    public function init(): void {
        if ( ! $this->is_enabled() ) {
            return;
        }

        add_filter( 'get_avatar_url', [ $this, 'filter_avatar_url' ], 99, 3 );
    }

    public function is_enabled(): bool {
        return (bool) $this->settings->get( 'cache_gravatars', true );
    }

    /**
     * Whether a filesystem path is inside the Gravatar cache (skip bulk upload scans).
     */
    public static function is_gravatar_cache_path( string $path ): bool {
        $path = wp_normalize_path( $path );

        return str_contains( $path, '/' . self::CACHE_SUBDIR . '/' )
            || str_contains( $path, '\\' . self::CACHE_SUBDIR . '\\' );
    }

    /**
     * Human-readable label for admin queue / cache lists (includes author hash).
     */
    public static function display_label_for_path( string $path_or_url ): string {
        $parsed = wp_parse_url( $path_or_url );
        $path   = wp_normalize_path( (string) ( $parsed['path'] ?? $path_or_url ) );
        if ( ! self::is_gravatar_cache_path( $path ) ) {
            return basename( $path );
        }

        $parsed = self::parse_source_basename( basename( $path ) );
        if ( $parsed && ! empty( $parsed['hash'] ) ) {
            $short = strlen( $parsed['hash'] ) > 12 ? substr( $parsed['hash'], 0, 12 ) . '…' : $parsed['hash'];

            return $short . ' · ' . $parsed['size'] . 'px';
        }

        $dir_hash = basename( dirname( $path ) );
        if ( preg_match( '/^[a-f0-9]{32}$|^[a-f0-9]{64}$/i', $dir_hash ) ) {
            $short = strlen( $dir_hash ) > 12 ? substr( $dir_hash, 0, 12 ) . '…' : $dir_hash;

            return $short . ' · ' . basename( $path );
        }

        return basename( $path );
    }

    /**
     * @return array{hash: string, size: int, ext: string}|null
     */
    public static function parse_source_basename( string $basename ): ?array {
        if ( preg_match( '/^([a-f0-9]{32}|[a-f0-9]{64})-(\d+)-source\.(\w+)$/i', $basename, $m ) ) {
            return [
                'hash' => strtolower( $m[1] ),
                'size' => (int) $m[2],
                'ext'  => strtolower( $m[3] ),
            ];
        }

        if ( preg_match( '/^(\d+)-source\.(\w+)$/i', $basename, $m ) ) {
            return [
                'hash' => '',
                'size' => (int) $m[1],
                'ext'  => strtolower( $m[2] ),
            ];
        }

        return null;
    }

    /**
     * Variant output path for a cached Gravatar source file.
     */
    public static function variant_path_for_source( string $source_path, string $format, bool $is_mobile ): string {
        $parsed = self::parse_source_basename( basename( $source_path ) );
        $size   = $parsed['size'] ?? 0;
        $hash   = $parsed['hash'] ?? '';

        if ( $hash === '' ) {
            $dir_hash = basename( dirname( $source_path ) );
            if ( preg_match( '/^[a-f0-9]{32}$|^[a-f0-9]{64}$/i', $dir_hash ) ) {
                $hash = strtolower( $dir_hash );
            }
        }

        if ( $size < 1 ) {
            $size = (int) preg_replace( '/-source\.\w+$/', '', basename( $source_path ) );
        }

        $prefix = $hash !== '' ? $hash . '-' : '';
        $device = $is_mobile ? 'mobile' : 'desktop';

        return dirname( $source_path ) . '/' . $prefix . $size . '-' . $device . '.' . $format;
    }

    /**
     * Replace Gravatar CDN URLs with locally cached optimised URLs.
     */
    public function filter_avatar_url( string $url, $id_or_email, $args ): string {
        if ( ! $this->is_gravatar_url( $url ) ) {
            return $url;
        }

        $size  = max( 1, min( 2048, (int) ( $args['size'] ?? 96 ) ) );
        $local = $this->resolve_url( $url, $size );

        return $local ?: $url;
    }

    /**
     * Rewrite a Gravatar <img> tag (used by the HTML rewriter).
     */
    public function rewrite_img_tag( string $tag, string $src ): string {
        $parsed = $this->parse_gravatar_url( $src );
        if ( ! $parsed ) {
            return $tag;
        }

        $size     = $parsed['size'];
        $variants = $this->get_responsive_variants( $src, $size );
        if ( empty( $variants['desktop'] ) && empty( $variants['mobile'] ) ) {
            $local = $this->resolve_url( $src, $size );
            if ( ! $local || $local === $src ) {
                return $tag;
            }

            return $this->replace_img_src( $tag, $local );
        }

        $fallback_src = $this->resolve_url( $src, $size ) ?: $src;

        return $this->build_picture_tag( $tag, $fallback_src, $variants );
    }

    /**
     * @return array{formats: list<string>, desktop: array<string, string>, mobile: array<string, string>}
     */
    public function get_responsive_variants( string $gravatar_url, int $size ): array {
        $formats = $this->settings->get_formats();
        $out     = [ 'formats' => $formats, 'desktop' => [], 'mobile' => [] ];

        $source = $this->ensure_source( $gravatar_url, $size );
        if ( ! $source ) {
            return $out;
        }

        foreach ( $formats as $format ) {
            if ( $format === 'original' ) {
                continue;
            }

            foreach ( [ true, false ] as $is_mobile ) {
                $dest = $this->variant_path( $source, $format, $is_mobile );
                $url  = $this->variant_url( $source, $format, $is_mobile );

                if ( ! $this->variant_is_fresh( $source, $dest ) ) {
                    if ( $this->defer_gravatar_variant( $this->source_url( $source ), $format, $is_mobile ) ) {
                        continue;
                    }

                    $max = $is_mobile ? min( $size, (int) $this->settings->get( 'mobile_max_width', 828 ) ) : $size;
                    if ( ! $this->converter->convert_file_at( $source, $dest, $format, $is_mobile, $max ) ) {
                        continue;
                    }
                }

                if ( file_exists( $dest ) ) {
                    if ( $is_mobile ) {
                        $out['mobile'][ $format ] = $url;
                    } else {
                        $out['desktop'][ $format ] = $url;
                    }
                }
            }
        }

        return $out;
    }

    /**
     * Return the best locally cached URL for a Gravatar request.
     */
    public function resolve_url( string $gravatar_url, int $size ): string {
        $gravatar_url = $this->normalize_gravatar_url( $gravatar_url, $size );
        $source       = $this->ensure_source( $gravatar_url, $size );
        if ( ! $source ) {
            return '';
        }

        foreach ( $this->settings->get_formats() as $format ) {
            if ( $format === 'original' ) {
                continue;
            }

            $dest = $this->variant_path( $source, $format, false );
            $url  = $this->variant_url( $source, $format, false );

            if ( ! $this->variant_is_fresh( $source, $dest ) ) {
                if ( $this->defer_gravatar_variant( $this->source_url( $source ), $format, false ) ) {
                    continue;
                }

                if ( ! $this->converter->convert_file_at( $source, $dest, $format, false, $size ) ) {
                    continue;
                }
            }

            if ( file_exists( $dest ) ) {
                return (string) apply_filters( 'dcawio_gravatar_url', $url, $gravatar_url, $size, $format );
            }
        }

        $source_url = $this->source_url( $source );

        return (string) apply_filters( 'dcawio_gravatar_url', $source_url, $gravatar_url, $size, 'original' );
    }

    public function is_gravatar_url( string $url ): bool {
        return null !== $this->parse_gravatar_url( $url );
    }

    public static function flush_cache(): void {
        $dir = trailingslashit( DCAWIO_CACHE_DIR ) . self::CACHE_SUBDIR;
        if ( ! is_dir( $dir ) ) {
            return;
        }

        $converter = new Dcawio_Converter( Dcawio_Settings::instance() );
        $converter->remove_directory( $dir );
    }

    // ── Download & cache paths ───────────────────────────────────────────────

    private function ensure_source( string $gravatar_url, int $size ): string {
        $parsed = $this->parse_gravatar_url( $gravatar_url );
        if ( ! $parsed ) {
            return '';
        }

        $hash         = $parsed['hash'];
        $gravatar_url = $this->normalize_gravatar_url( $gravatar_url, $size );
        $dir          = $this->cache_dir( $hash );
        wp_mkdir_p( $dir );

        $existing = $this->find_fresh_source( $dir, $hash, $size );
        if ( $existing !== '' ) {
            return $existing;
        }

        $response = wp_remote_get(
            $gravatar_url,
            [
                'timeout'   => 10,
                'sslverify' => true,
                'headers'   => [
                    'Accept' => 'image/avif,image/webp,image/apng,image/*,*/*;q=0.8',
                ],
            ]
        );

        if ( is_wp_error( $response ) || (int) wp_remote_retrieve_response_code( $response ) !== 200 ) {
            return $this->find_fresh_source( $dir, $hash, $size );
        }

        $body = wp_remote_retrieve_body( $response );
        if ( $body === '' ) {
            return $this->find_fresh_source( $dir, $hash, $size );
        }

        $mime = wp_remote_retrieve_header( $response, 'content-type' );
        if ( is_array( $mime ) ) {
            $mime = $mime[0] ?? '';
        }

        $ext = match ( true ) {
            str_contains( (string) $mime, 'png' )  => 'png',
            str_contains( (string) $mime, 'gif' )  => 'gif',
            str_contains( (string) $mime, 'webp' ) => 'webp',
            default                                => 'jpg',
        };

        $source = $dir . $this->source_basename( $hash, $size, $ext );
        if ( false === file_put_contents( $source, $body ) ) {
            return $this->find_fresh_source( $dir, $hash, $size );
        }

        $this->remove_legacy_sources( $dir, $hash, $size, $source );

        return $source;
    }

    private function source_basename( string $hash, int $size, string $ext ): string {
        return $hash . '-' . $size . '-source.' . $ext;
    }

    /**
     * Prefer hash-prefixed sources; accept legacy {size}-source.* in the same folder.
     */
    private function find_fresh_source( string $dir, string $hash, int $size ): string {
        foreach ( [ 'jpg', 'jpeg', 'png', 'gif', 'webp' ] as $ext ) {
            $path = $dir . $this->source_basename( $hash, $size, $ext );
            if ( $this->source_is_fresh( $path ) ) {
                return $path;
            }
        }

        foreach ( [ 'jpg', 'jpeg', 'png', 'gif', 'webp' ] as $ext ) {
            $legacy = $dir . $size . '-source.' . $ext;
            if ( $this->source_is_fresh( $legacy ) ) {
                return $legacy;
            }
        }

        return '';
    }

    /**
     * Remove legacy {size}-* files after migrating to {hash}-{size}-* naming.
     */
    private function remove_legacy_sources( string $dir, string $hash, int $size, string $keep_source ): void {
        $keep = wp_normalize_path( $keep_source );

        foreach ( glob( $dir . $size . '-source.*' ) ?: [] as $file ) {
            if ( wp_normalize_path( $file ) !== $keep && is_file( $file ) ) {
                wp_delete_file( $file );
            }
        }

        foreach ( glob( $dir . $size . '-desktop.*' ) ?: [] as $file ) {
            wp_delete_file( $file );
        }

        foreach ( glob( $dir . $size . '-mobile.*' ) ?: [] as $file ) {
            wp_delete_file( $file );
        }
    }

    private function source_is_fresh( string $path ): bool {
        return file_exists( $path ) && ( time() - filemtime( $path ) ) < self::SOURCE_TTL;
    }

    private function variant_is_fresh( string $source, string $dest ): bool {
        return file_exists( $dest )
            && filemtime( $source ) <= filemtime( $dest )
            && $this->source_is_fresh( $source );
    }

    private function cache_dir( string $hash ): string {
        return trailingslashit( DCAWIO_CACHE_DIR ) . self::CACHE_SUBDIR . '/' . $hash . '/';
    }

    private function variant_path( string $source, string $format, bool $is_mobile ): string {
        return self::variant_path_for_source( $source, $format, $is_mobile );
    }

    private function variant_url( string $source, string $format, bool $is_mobile ): string {
        $dest     = $this->variant_path( $source, $format, $is_mobile );
        $relative = ltrim( str_replace( '\\', '/', str_replace( trailingslashit( DCAWIO_CACHE_DIR ), '', $dest ) ), '/' );

        return (string) apply_filters(
            'dcawio_cache_url',
            trailingslashit( DCAWIO_CACHE_URL ) . $relative,
            $source,
            $format,
            $is_mobile
        );
    }

    private function source_url( string $source ): string {
        $relative = ltrim( str_replace( '\\', '/', str_replace( trailingslashit( DCAWIO_CACHE_DIR ), '', $source ) ), '/' );

        return trailingslashit( DCAWIO_CACHE_URL ) . $relative;
    }

    /**
     * Queue gravatar variants using the same rules as upload images (respects cancel/lock).
     */
    private function defer_gravatar_variant( string $source_url, string $format, bool $is_mobile ): bool {
        if ( $this->converter->gravatar_variant_cache_ready( $source_url, $format, $is_mobile ) ) {
            return true;
        }

        if ( ! $this->converter->is_queue_mode()
            && ! ( class_exists( 'Dcawio_Cloudflare', false ) && Dcawio_Cloudflare::should_defer_to_queue() ) ) {
            return false;
        }

        if ( get_transient( Dcawio_Media_Scanner::DISCOVERY_PAUSE_KEY ) ) {
            return true;
        }

        if ( class_exists( 'Dcawio_Media_Scanner', false ) && (bool) get_transient( Dcawio_Media_Scanner::SCAN_CANCELLED_KEY ) ) {
            return true;
        }

        if ( Dcawio_Queue::instance()->is_pending_full() ) {
            return true;
        }

        Dcawio_Queue::instance()->enqueue( $source_url, $format, $is_mobile );
        do_action( 'dcawio_conversion_deferred' );

        return true;
    }

    // ── URL parsing ──────────────────────────────────────────────────────────

    /**
     * @return array{hash: string, size: int}|null
     */
    private function parse_gravatar_url( string $url ): ?array {
        $url = html_entity_decode( $url, ENT_QUOTES, 'UTF-8' );

        // WordPress 6.6+ uses SHA-256 (64 hex); older URLs may still use MD5 (32 hex).
        if ( ! preg_match( '#https?://[^/]*gravatar\.com/avatar/([a-f0-9]{32}|[a-f0-9]{64})(?:\.(?:jpg|jpeg|png|gif|webp))?(?:\?|$)#i', $url, $m ) ) {
            return null;
        }

        $size = 96;
        if ( preg_match( '/[?&]s=(\d+)/', $url, $sm ) ) {
            $size = max( 1, min( 2048, (int) $sm[1] ) );
        }

        return [
            'hash' => strtolower( $m[1] ),
            'size' => $size,
        ];
    }

    private function normalize_gravatar_url( string $url, int $size ): string {
        $parsed = $this->parse_gravatar_url( $url );
        if ( ! $parsed ) {
            return $url;
        }

        $query = [];
        if ( preg_match( '/\?(.*)$/', $url, $qm ) ) {
            parse_str( $qm[1], $query );
        }

        $query['s'] = $size;

        return sprintf(
            'https://secure.gravatar.com/avatar/%s?%s',
            $parsed['hash'],
            http_build_query( $query, '', '&', PHP_QUERY_RFC3986 )
        );
    }

    // ── HTML helpers ─────────────────────────────────────────────────────────

    private function replace_img_src( string $tag, string $new_src ): string {
        $tag = preg_replace( '/\bsrc=["\'][^"\']*["\']/', 'src="' . esc_url( $new_src ) . '"', $tag, 1 ) ?? $tag;
        $tag = preg_replace( '/\bsrcset=["\'][^"\']*["\']/', '', $tag ) ?? $tag;

        return $tag;
    }

    /**
     * @param array{formats: list<string>, desktop: array<string, string>, mobile: array<string, string>} $variants
     */
    private function build_picture_tag( string $original_img, string $src, array $variants ): string {
        $breakpoint = (int) $this->settings->get( 'mobile_breakpoint', 768 );
        $img_attrs  = $this->strip_src( $original_img );
        $sources    = '';

        foreach ( $variants['formats'] as $format ) {
            if ( $format === 'original' ) {
                continue;
            }

            $mime = match ( $format ) {
                'avif'  => 'image/avif',
                'webp'  => 'image/webp',
                default => 'image/jpeg',
            };

            if ( ! empty( $variants['mobile'][ $format ] ) ) {
                $sources .= sprintf(
                    '<source media="(max-width: %dpx)" srcset="%s" type="%s">' . "\n",
                    $breakpoint,
                    esc_url( $variants['mobile'][ $format ] ),
                    $mime
                );
            }

            if ( ! empty( $variants['desktop'][ $format ] ) ) {
                $sources .= sprintf(
                    '<source srcset="%s" type="%s">' . "\n",
                    esc_url( $variants['desktop'][ $format ] ),
                    $mime
                );
            }
        }

        $fallback = sprintf( '<img src="%s" %s>', esc_url( $src ), trim( $img_attrs ) );

        return sprintf( "<picture>\n%s%s\n</picture>", $sources, $fallback );
    }

    private function strip_src( string $tag ): string {
        $attrs = preg_replace( '/<img\s*/i', '', $tag );
        $attrs = preg_replace( '/\bsrc=["\'][^"\']*["\']/', '', (string) $attrs );
        $attrs = rtrim( (string) $attrs, '>/\s' );

        return trim( (string) $attrs );
    }
}

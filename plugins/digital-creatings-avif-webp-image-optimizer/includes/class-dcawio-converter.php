<?php
defined( 'ABSPATH' ) || exit;

/**
 * Converts images to AVIF/WebP and caches them.
 *
 * Conversion engine priority:
 *  1. GD  (for WebP — always fastest)
 *  2. GD  (for AVIF — only if PHP 8.1+ with GD+libavif)
 *  3. ImageMagick via exec() — for AVIF when GD lacks support
 *  4. ImageMagick PHP extension (Imagick) — alternative IM path
 *
 * Cache filename: wp-content/uploads/dcaw-cache/<same-relative-path>/<basename>/<device>.<format>
 * e.g. uploads/dcaw-cache/wp-content/uploads/2024/01/hero/desktop.avif
 */
class Dcawio_Converter {

    private Dcawio_Settings $settings;

    /** When true, cache misses are queued instead of converted during the request. */
    private bool $queue_mode = true;

    const SUPPORTED_TYPES = [
        'image/jpeg',
        'image/png',
        'image/gif',
        'image/bmp',
        'image/webp',
        'image/avif',
    ];

    public function __construct( Dcawio_Settings $settings ) {
        $this->settings = $settings;
    }

    public function set_queue_mode( bool $enabled ): void {
        $this->queue_mode = $enabled;
    }

    public function is_queue_mode(): bool {
        $enabled = $this->queue_mode && (bool) $this->settings->get( 'queue_enabled', true );

        return (bool) apply_filters( 'dcawio_use_queue_mode', $enabled );
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Public API
    // ─────────────────────────────────────────────────────────────────────────

    public function convert( string $src_url, bool $is_mobile = false ): array {
        if ( $this->settings->is_excluded( $src_url ) ) {
            return [];
        }
        $src_path = $this->url_to_path( $src_url );
        if ( ! $src_path || ! file_exists( $src_path ) ) {
            return [];
        }
        $mime = $this->get_mime( $src_path );
        if ( ! in_array( $mime, self::SUPPORTED_TYPES, true ) ) {
            return [];
        }

        $formats = $this->settings->get_formats();
        $result  = [];

        foreach ( $formats as $format ) {
            if ( $format === 'original' ) { continue; }
            $cached_path = $this->cache_path( $src_path, $format, $is_mobile );
            $cached_url  = $this->cache_url(  $src_path, $format, $is_mobile );

            if ( ! file_exists( $cached_path ) || filemtime( $src_path ) > filemtime( $cached_path ) ) {
                if ( $this->should_defer_conversion( $src_url ) ) {
                    $this->maybe_enqueue( $src_url, $format, $is_mobile );
                    do_action( 'dcawio_conversion_deferred' );
                    continue;
                }
                if ( ! $this->do_convert( $src_path, $cached_path, $format, $is_mobile ) ) {
                    continue;
                }
                do_action( 'dcawio_image_sync_converted' );
            }
            if ( file_exists( $cached_path ) ) {
                $result[ $format ] = $cached_url;
            }
        }
        return $result;
    }

    /**
     * Convert a single variant (used by the queue worker; bypasses queue mode).
     */
    public function convert_variant( string $src_url, string $format, bool $is_mobile ): bool {
        if ( self::is_gravatar_source_url( $src_url ) ) {
            return $this->convert_gravatar_variant( $src_url, $format, $is_mobile );
        }

        if ( $this->settings->is_excluded( $src_url ) ) {
            return false;
        }

        $src_path = $this->url_to_path( $src_url );
        if ( ! $src_path || ! file_exists( $src_path ) ) {
            return false;
        }

        $mime = $this->get_mime( $src_path );
        if ( ! in_array( $mime, self::SUPPORTED_TYPES, true ) ) {
            return false;
        }

        $cached_path = $this->cache_path( $src_path, $format, $is_mobile );

        if ( $this->cache_is_fresh( $src_path, $cached_path ) ) {
            return true;
        }

        return $this->do_convert( $src_path, $cached_path, $format, $is_mobile );
    }

    /**
     * Whether an optimised cache file exists and is up to date.
     */
    public function variant_cache_ready( string $src_url, string $format, bool $is_mobile ): bool {
        if ( self::is_gravatar_source_url( $src_url ) ) {
            return $this->gravatar_variant_cache_ready( $src_url, $format, $is_mobile );
        }

        if ( $this->settings->is_excluded( $src_url ) ) {
            return false;
        }

        $src_path = $this->url_to_path( $src_url );
        if ( ! $src_path || ! file_exists( $src_path ) ) {
            return false;
        }

        $cached_path = $this->cache_path( $src_path, $format, $is_mobile );

        return $this->cache_is_fresh( $src_path, $cached_path );
    }

    /**
     * Whether the queue job source file still exists on disk.
     */
    public function source_file_exists( string $src_url ): bool {
        $src_path = $this->url_to_path( $src_url );

        return (bool) ( $src_path && is_file( $src_path ) );
    }

    private function cache_is_fresh( string $src_path, string $cached_path ): bool {
        return file_exists( $cached_path ) && filemtime( $src_path ) <= filemtime( $cached_path );
    }

    public static function is_gravatar_source_url( string $url ): bool {
        return ( str_contains( $url, '/dcaw-cache/gravatars/' ) || str_contains( $url, '/sio-cache/gravatars/' ) )
            && str_contains( $url, '-source.' );
    }

    public function gravatar_variant_cache_ready( string $source_url, string $format, bool $is_mobile ): bool {
        $source_path = $this->url_to_path( $source_url );
        if ( ! $source_path || ! is_file( $source_path ) ) {
            return false;
        }

        $dest = $this->gravatar_variant_path( $source_path, $format, $is_mobile );

        return $this->cache_is_fresh( $source_path, $dest );
    }

    public function convert_gravatar_variant( string $source_url, string $format, bool $is_mobile ): bool {
        $source_path = $this->url_to_path( $source_url );
        if ( ! $source_path || ! is_file( $source_path ) ) {
            return false;
        }

        $dest = $this->gravatar_variant_path( $source_path, $format, $is_mobile );
        if ( $this->cache_is_fresh( $source_path, $dest ) ) {
            return true;
        }

        $parsed = Dcawio_Gravatar::parse_source_basename( basename( $source_path ) );
        $size   = $parsed['size'] ?? 0;
        if ( $size < 1 ) {
            $size = (int) preg_replace( '/-source\.\w+$/', '', basename( $source_path ) );
        }
        $max  = $is_mobile ? min( $size, (int) $this->settings->get( 'mobile_max_width', 828 ) ) : $size;

        return $this->convert_file_at( $source_path, $dest, $format, $is_mobile, $max );
    }

    private function gravatar_variant_path( string $source_path, string $format, bool $is_mobile ): string {
        return Dcawio_Gravatar::variant_path_for_source( $source_path, $format, $is_mobile );
    }

    /**
     * Fast path-based cache check (avoids URL round-trips during bulk scans).
     */
    public function variant_cache_ready_for_path( string $src_path, string $format, bool $is_mobile, ?int $src_mtime = null ): bool {
        if ( ! is_file( $src_path ) ) {
            return false;
        }

        $mtime       = $src_mtime ?? (int) @filemtime( $src_path );
        $cached_path = $this->cache_path( $src_path, $format, $is_mobile );

        return is_file( $cached_path ) && $mtime <= (int) @filemtime( $cached_path );
    }

    /**
     * @return list<array{format: string, is_mobile: bool}>
     */
    public function missing_variants_for_path( string $src_path, ?int $src_mtime = null ): array {
        if ( ! is_file( $src_path ) ) {
            return [];
        }

        $mtime    = $src_mtime ?? (int) @filemtime( $src_path );
        $missing  = [];

        foreach ( $this->settings->get_formats() as $format ) {
            if ( 'original' === $format ) {
                continue;
            }

            foreach ( [ false, true ] as $is_mobile ) {
                if ( ! $this->variant_cache_ready_for_path( $src_path, $format, $is_mobile, $mtime ) ) {
                    $missing[] = [
                        'format'    => $format,
                        'is_mobile' => $is_mobile,
                    ];
                }
            }
        }

        return $missing;
    }

    public function path_to_url_fast( string $path, string $upload_basedir, string $upload_baseurl ): string|false {
        $normalized = wp_normalize_path( $path );

        if ( $upload_basedir !== '' && $upload_baseurl !== '' && str_starts_with( $normalized, $upload_basedir ) ) {
            $relative = ltrim( substr( $normalized, strlen( $upload_basedir ) ), '/' );

            return trailingslashit( $upload_baseurl ) . str_replace( '\\', '/', $relative );
        }

        return $this->path_to_url( $path );
    }

    public function convert_responsive( string $src_url ): array {
        $formats = $this->settings->get_formats();
        $out = [ 'formats' => $formats, 'desktop' => [], 'mobile' => [] ];

        $src_path = $this->url_to_path( $src_url );
        if ( ! $src_path || ! file_exists( $src_path ) ) { return $out; }

        $mime = $this->get_mime( $src_path );
        if ( ! in_array( $mime, self::SUPPORTED_TYPES, true ) ) { return $out; }

        foreach ( $formats as $format ) {
            if ( $format === 'original' ) { continue; }
            foreach ( [ true, false ] as $is_mobile ) {
                $cached_path = $this->cache_path( $src_path, $format, $is_mobile );
                $cached_url  = $this->cache_url(  $src_path, $format, $is_mobile );

                if ( ! file_exists( $cached_path ) || filemtime( $src_path ) > filemtime( $cached_path ) ) {
                    if ( $this->should_defer_conversion( $src_url ) ) {
                        $this->maybe_enqueue( $src_url, $format, $is_mobile );
                        do_action( 'dcawio_conversion_deferred' );
                        continue;
                    }
                    if ( ! $this->do_convert( $src_path, $cached_path, $format, $is_mobile ) ) {
                        continue;
                    }
                    do_action( 'dcawio_image_sync_converted' );
                }
                if ( file_exists( $cached_path ) ) {
                    if ( $is_mobile ) {
                        $out['mobile'][ $format ] = $cached_url;
                    } else {
                        $out['desktop'][ $format ] = $cached_url;
                    }
                }
            }
        }
        return $out;
    }

    // ── Cache management ──────────────────────────────────────────────────────

    public function flush_cache(): void {
        if ( class_exists( 'Dcawio_Media_Scanner', false ) ) {
            Dcawio_Media_Scanner::cancel_scan();
            Dcawio_Media_Scanner::resume_after_clear();
            Dcawio_Media_Scanner::clear_scan_summary();
            delete_transient( Dcawio_Media_Scanner::STATE_KEY );
        }

        if ( class_exists( 'Dcawio_Queue_Runner', false ) ) {
            Dcawio_Queue_Runner::unschedule();
        }

        Dcawio_Queue::unlock_writes();
        delete_transient( Dcawio_Queue::CLEAR_LOCK_KEY );
        delete_transient( 'dcawio_queue_processing_lock' );
        delete_transient( 'dcawio_cache_live_snapshot' );
        delete_transient( 'dcawio_queue_reconcile_ts' );
        delete_transient( 'dcawio_queue_reconcile_force_ts' );

        $this->rrmdir( DCAWIO_CACHE_DIR, false );
        Dcawio_Queue::instance()->flush_all();
    }

    /**
     * Convert an arbitrary local file to a destination path (used by Gravatar cache, etc.).
     */
    public function convert_file_at( string $src_path, string $dest_path, string $format, bool $is_mobile, ?int $max_width = null ): bool {
        if ( ! file_exists( $src_path ) ) {
            return false;
        }

        $mime = $this->get_mime( $src_path );
        if ( ! in_array( $mime, self::SUPPORTED_TYPES, true ) ) {
            return false;
        }

        wp_mkdir_p( dirname( $dest_path ) );

        return $this->do_convert( $src_path, $dest_path, $format, $is_mobile, $max_width );
    }

    /**
     * Remove a directory tree (public wrapper for shared cache cleanup).
     */
    public function remove_directory( string $dir ): void {
        $this->rrmdir( $dir );
    }

    /**
     * Enqueue conversion when queue mode is active.
     *
     * @return bool True if enqueued (caller should skip sync convert).
     */
    private function should_defer_conversion( ?string $src_url = null ): bool {
        if ( $this->is_queue_mode() ) {
            // Check if the URL is provided and resides outside the uploads directory.
            // If so, we bypass the queue to process it synchronously (instant display of optimized logo, theme backgrounds).
            if ( $src_url ) {
                $upload  = wp_upload_dir();
                $baseurl = (string) ( $upload['baseurl'] ?? '' );
                if ( $baseurl !== '' ) {
                    $upload_path = wp_normalize_path( (string) wp_parse_url( $baseurl, PHP_URL_PATH ) );
                        if ( $url_path !== '' && ! str_starts_with( strtolower( $url_path ), strtolower( $upload_path ) ) ) {
                            return false;
                        }
                }
            }
            return true;
        }

        return class_exists( 'Dcawio_Cloudflare', false ) && Dcawio_Cloudflare::should_defer_to_queue();
    }

    private function maybe_enqueue( string $src_url, string $format, bool $is_mobile ): bool {
        if ( ! $this->is_queue_mode() && ! $this->should_defer_conversion( $src_url ) ) {
            return false;
        }

        if ( get_transient( Dcawio_Media_Scanner::DISCOVERY_PAUSE_KEY ) ) {
            return false;
        }

        if ( class_exists( 'Dcawio_Media_Scanner', false ) && (bool) get_transient( Dcawio_Media_Scanner::SCAN_CANCELLED_KEY ) ) {
            return false;
        }

        if ( Dcawio_Queue::instance()->is_pending_full() ) {
            return false;
        }

        Dcawio_Queue::instance()->enqueue( $src_url, $format, $is_mobile );

        return true;
    }

    public function cache_stats(): array {
        $count = 0;
        $size  = 0;
        if ( is_dir( DCAWIO_CACHE_DIR ) ) {
            foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( DCAWIO_CACHE_DIR, FilesystemIterator::SKIP_DOTS ) ) as $file ) {
                if ( $file->isFile() && ! str_starts_with( $file->getFilename(), '.' ) ) {
                    $count++;
                    $size += $file->getSize();
                }
            }
        }

        return compact( 'count', 'size' );
    }

    /**
     * Cached cache stats + recent files for the admin live dashboard.
     *
     * @return array{count: int, size: int, size_label: string, files: list<array<string, mixed>>}
     */
    public function cache_live_snapshot( int $recent_limit = 30, bool $force = false ): array {
        $cache_key = 'dcawio_cache_live_snapshot';

        if ( ! $force ) {
            $cached = get_transient( $cache_key );
            if ( is_array( $cached ) && isset( $cached['optimized_compare_size_label'] ) ) {
                return $cached;
            }
        }

        $count  = 0;
        $size   = 0;
        $recent = [];
        $image_variants = [];

        if ( is_dir( DCAWIO_CACHE_DIR ) ) {
            $cache_root = wp_normalize_path( DCAWIO_CACHE_DIR );
            $url_root   = trailingslashit( DCAWIO_CACHE_URL );
            $upload     = wp_upload_dir();
            $basedir    = wp_normalize_path( (string) ( $upload['basedir'] ?? '' ) );
            $content    = wp_normalize_path( WP_CONTENT_DIR );

            foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( DCAWIO_CACHE_DIR, FilesystemIterator::SKIP_DOTS ) ) as $file ) {
                if ( ! $file->isFile() || str_starts_with( $file->getFilename(), '.' ) ) {
                    continue;
                }

                $count++;
                $file_size = $file->getSize();
                $size += $file_size;

                $path = wp_normalize_path( $file->getPathname() );
                
                $relative_path = ltrim( str_replace( $cache_root, '', $path ), '/' );
                $relative_dir  = dirname( $relative_path );
                $filename      = pathinfo( $path, PATHINFO_FILENAME );
                $name_without_suffix = preg_replace( '/-(desktop|mobile)$/i', '', $filename );
                
                if ( str_starts_with( $relative_path, 'uploads/' ) ) {
                    $original_dir = wp_normalize_path( $basedir . '/' . substr( $relative_dir, 8 ) );
                } elseif ( str_starts_with( $relative_path, 'wp-content/' ) ) {
                    $original_dir = wp_normalize_path( $content . '/' . substr( $relative_dir, 11 ) );
                } else {
                    $original_dir = wp_normalize_path( $content . '/' . $relative_dir );
                }

                $original_key = $original_dir . '/' . $name_without_suffix;
                
                if ( ! isset( $image_variants[ $original_key ] ) ) {
                    $image_variants[ $original_key ] = [
                        'original_size' => 0,
                        'variants_size' => 0,
                        'variants_count' => 0,
                    ];
                    
                    if ( is_dir( $original_dir ) ) {
                        foreach ( scandir( $original_dir ) as $cand_file ) {
                            if ( $cand_file === '.' || $cand_file === '..' ) {
                                continue;
                            }
                            $cand_name = pathinfo( $cand_file, PATHINFO_FILENAME );
                            if ( $cand_name === $name_without_suffix ) {
                                $cand_ext = strtolower( pathinfo( $cand_file, PATHINFO_EXTENSION ) );
                                if ( in_array( $cand_ext, [ 'jpg', 'jpeg', 'png', 'gif', 'bmp', 'webp' ], true ) ) {
                                    $cand_path = $original_dir . '/' . $cand_file;
                                    $cand_size = @filesize( $cand_path );
                                    if ( $cand_size ) {
                                        $image_variants[ $original_key ]['original_size'] = $cand_size;
                                    }
                                    break;
                                }
                            }
                        }
                    }
                }
                
                $image_variants[ $original_key ]['variants_size'] += $file_size;
                $image_variants[ $original_key ]['variants_count']++;

                $recent[] = [
                    'path'  => $path,
                    'mtime' => $file->getMTime(),
                    'size'  => $file_size,
                ];
            }

            usort(
                $recent,
                static function ( array $a, array $b ): int {
                    return (int) $b['mtime'] <=> (int) $a['mtime'];
                }
            );

            $recent = array_slice( $recent, 0, max( 1, $recent_limit ) );
            $files  = [];

            foreach ( $recent as $item ) {
                $path     = (string) $item['path'];
                $basename = class_exists( 'Dcawio_Gravatar', false )
                    ? Dcawio_Gravatar::display_label_for_path( $path )
                    : basename( $path );
                $relative = ltrim( str_replace( $cache_root, '', $path ), '/' );
                $ext      = strtolower( pathinfo( $path, PATHINFO_EXTENSION ) );
                $device   = 'desktop';

                if ( preg_match( '/-(desktop|mobile)\.(avif|webp)$/i', $basename, $m ) ) {
                    $device = strtolower( $m[1] );
                    $ext    = strtolower( $m[2] );
                }

                $files[] = [
                    'basename'  => $basename,
                    'relative'  => $relative,
                    'format'    => $ext,
                    'device'    => $device,
                    'size'      => (int) $item['size'],
                    'size_label'=> size_format( (int) $item['size'] ),
                    'mtime'     => (int) $item['mtime'],
                    'mtime_label' => wp_date( 'M j, g:i a', (int) $item['mtime'] ),
                    'url'       => $url_root . str_replace( '\\', '/', $relative ),
                ];
            }
        } else {
            $files = [];
        }

        $original_size = 0;
        $optimized_compare_size = 0;

        foreach ( $image_variants as $key => $data ) {
            if ( $data['original_size'] > 0 ) {
                $original_size += $data['original_size'];
                $optimized_compare_size += (int) round( $data['variants_size'] / $data['variants_count'] );
            }
        }

        $savings = max( 0, $original_size - $optimized_compare_size );
        $savings_pct = $original_size > 0 ? round( ( $savings / $original_size ) * 100, 1 ) : 0;

        $snapshot = [
            'count'       => $count,
            'size'        => $size,
            'size_label'  => size_format( $size ),
            'original_size' => $original_size,
            'original_size_label' => size_format( $original_size ),
            'optimized_compare_size' => $optimized_compare_size,
            'optimized_compare_size_label' => size_format( $optimized_compare_size ),
            'savings'     => $savings,
            'savings_label' => size_format( $savings ),
            'savings_pct' => $savings_pct,
            'files'       => $files,
        ];

        set_transient( $cache_key, $snapshot, 120 );

        return $snapshot;
    }

    // ── Server capability detection ───────────────────────────────────────────

    /**
     * Returns detailed capability info for the admin page.
     */
    public static function server_capabilities(): array {
        $gd      = extension_loaded( 'gd' );
        $gd_info = $gd ? gd_info() : [];

        $avif_gd      = $gd && ! empty( $gd_info['AVIF Support'] );
        $webp_gd      = $gd && ! empty( $gd_info['WebP Support'] );
        $im_ext       = extension_loaded( 'imagick' );
        $avif_im_ext  = false;
        $webp_im_ext  = false;
        if ( $im_ext ) {
            $formats     = \Imagick::queryFormats();
            $avif_im_ext = in_array( 'AVIF', $formats, true );
            $webp_im_ext = in_array( 'WEBP', $formats, true );
        }

        // Check CLI ImageMagick
        $im_cli      = self::im_cli_version();
        $avif_im_cli = false;
        $webp_im_cli = false;
        if ( $im_cli ) {
            $avif_im_cli = self::im_cli_supports( 'avif' );
            $webp_im_cli = self::im_cli_supports( 'webp' );
        }

        return [
            'gd_loaded'    => $gd,
            'gd_webp'      => $webp_gd,
            'gd_avif'      => $avif_gd,
            'im_ext'       => $im_ext,
            'im_ext_avif'  => $avif_im_ext,
            'im_ext_webp'  => $webp_im_ext,
            'im_cli'       => $im_cli,
            'im_cli_avif'  => $avif_im_cli,
            'im_cli_webp'  => $webp_im_cli,
            'avif_any'     => $avif_gd || $avif_im_ext || $avif_im_cli,
            'webp_any'     => $webp_gd || $webp_im_ext || $webp_im_cli,
            'php_version'  => PHP_VERSION,
            'exec_enabled' => function_exists( 'exec' ) && ! in_array( 'exec', array_map( 'trim', explode( ',', ini_get( 'disable_functions' ) ) ) ),
        ];
    }

    public static function im_cli_version(): string|false {
        if ( ! function_exists( 'exec' ) ) { return false; }
        $disabled = array_map( 'trim', explode( ',', ini_get( 'disable_functions' ) ) );
        if ( in_array( 'exec', $disabled ) ) { return false; }
        $out = [];
        exec( 'convert --version 2>&1', $out );
        foreach ( $out as $line ) {
            if ( str_contains( $line, 'ImageMagick' ) ) {
                return trim( $line );
            }
        }
        return false;
    }

    public static function im_cli_supports( string $format ): bool {
        if ( ! function_exists( 'exec' ) ) { return false; }
        $out = [];
        exec( 'convert -list format 2>&1', $out );
        $fmt = strtoupper( $format );
        foreach ( $out as $line ) {
            if ( preg_match( '/^\s*' . $fmt . '\b/i', $line ) ) {
                return true;
            }
        }
        return false;
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Private: conversion dispatch
    // ─────────────────────────────────────────────────────────────────────────

    private function do_convert( string $src_path, string $dst_path, string $format, bool $is_mobile, ?int $max_width = null ): bool {
        wp_mkdir_p( dirname( $dst_path ) );

        $quality = (int) $this->settings->get( $is_mobile ? 'mobile_quality' : 'desktop_quality' );
        if ( null === $max_width ) {
            $max_width = (int) $this->settings->get( $is_mobile ? 'mobile_max_width' : 'desktop_max_width' );
        }

        // ── Try GD first ──────────────────────────────────────────────────────
        if ( $format === 'webp' && function_exists( 'imagewebp' ) ) {
            return $this->convert_via_gd( $src_path, $dst_path, $format, $quality, $max_width );
        }
        if ( $format === 'avif' && function_exists( 'imageavif' ) ) {
            return $this->convert_via_gd( $src_path, $dst_path, $format, $quality, $max_width );
        }

        // ── Try Imagick PHP extension ─────────────────────────────────────────
        if ( extension_loaded( 'imagick' ) ) {
            $result = $this->convert_via_imagick( $src_path, $dst_path, $format, $quality, $max_width );
            if ( $result ) { return true; }
        }

        // ── Try ImageMagick CLI (exec) ─────────────────────────────────────────
        if ( function_exists( 'exec' ) ) {
            $disabled = array_map( 'trim', explode( ',', ini_get( 'disable_functions' ) ) );
            if ( ! in_array( 'exec', $disabled ) ) {
                return $this->convert_via_im_cli( $src_path, $dst_path, $format, $quality, $max_width );
            }
        }

        return false;
    }

    // ─────────────────────────────────────────────────────────────────────────
    // GD engine
    // ─────────────────────────────────────────────────────────────────────────

    private function convert_via_gd( string $src_path, string $dst_path, string $format, int $quality, int $max_width ): bool {
        $image = $this->load_image_gd( $src_path );
        if ( ! $image ) { return false; }

        if ( imagesx( $image ) > $max_width ) {
            $image = $this->resize_gd( $image, $max_width );
            if ( ! $image ) { return false; }
        }

        $ok = match ( $format ) {
            'avif'  => imageavif( $image, $dst_path, $quality ),
            'webp'  => imagewebp( $image, $dst_path, $quality ),
            default => false,
        };
        imagedestroy( $image );
        return (bool) $ok;
    }

    private function load_image_gd( string $path ): \GdImage|false {
        return match ( $this->get_mime( $path ) ) {
            'image/jpeg' => imagecreatefromjpeg( $path ),
            'image/png'  => $this->load_png_gd( $path ),
            'image/gif'  => imagecreatefromgif( $path ),
            'image/bmp'  => imagecreatefrombmp( $path ),
            'image/webp' => imagecreatefromwebp( $path ),
            'image/avif' => function_exists( 'imagecreatefromavif' ) ? imagecreatefromavif( $path ) : false,
            default      => false,
        };
    }

    private function load_png_gd( string $path ): \GdImage|false {
        $img = imagecreatefrompng( $path );
        if ( ! $img ) { return false; }
        imagealphablending( $img, false );
        imagesavealpha( $img, true );
        return $img;
    }

    private function resize_gd( \GdImage $image, int $max_width ): \GdImage|false {
        $orig_w  = imagesx( $image );
        $orig_h  = imagesy( $image );
        $new_h   = (int) round( $orig_h * ( $max_width / $orig_w ) );
        $resized = imagecreatetruecolor( $max_width, $new_h );
        if ( ! $resized ) { imagedestroy( $image ); return false; }
        imagealphablending( $resized, false );
        imagesavealpha( $resized, true );
        $transparent = imagecolorallocatealpha( $resized, 0, 0, 0, 127 );
        imagefilledrectangle( $resized, 0, 0, $max_width, $new_h, $transparent );
        imagealphablending( $resized, true );
        imagecopyresampled( $resized, $image, 0, 0, 0, 0, $max_width, $new_h, $orig_w, $orig_h );
        imagedestroy( $image );
        return $resized;
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Imagick PHP extension engine
    // ─────────────────────────────────────────────────────────────────────────

    private function convert_via_imagick( string $src_path, string $dst_path, string $format, int $quality, int $max_width ): bool {
        try {
            $im = new \Imagick( $src_path );
            $im->setImageCompressionQuality( $quality );

            // Flatten multi-layer images (GIF, PSD) to handle transparency
            if ( $im->getNumberImages() > 1 ) {
                $im = $im->mergeImageLayers( \Imagick::LAYERMETHOD_FLATTEN );
            }

            // Resize
            $geom = $im->getImageGeometry();
            if ( $geom['width'] > $max_width ) {
                $im->resizeImage( $max_width, 0, \Imagick::FILTER_LANCZOS, 1 );
            }

            $im->setFormat( strtoupper( $format ) );

            if ( $format === 'avif' ) {
                // Encourage lossless-friendly colour space
                $im->transformImageColorspace( \Imagick::COLORSPACE_SRGB );
            }

            if ( $format === 'webp' ) {
                $im->setOption( 'webp:lossless', 'false' );
                $im->setOption( 'webp:method', '6' );
            }

            return $im->writeImage( $dst_path );
        } catch ( \Exception $e ) {
            return false;
        }
    }

    // ─────────────────────────────────────────────────────────────────────────
    // ImageMagick CLI engine
    // ─────────────────────────────────────────────────────────────────────────

    private function convert_via_im_cli( string $src_path, string $dst_path, string $format, int $quality, int $max_width ): bool {
        $src_esc = escapeshellarg( $src_path );
        $dst_esc = escapeshellarg( $dst_path );

        $resize_flag = "-resize {$max_width}x\\> "; // only shrink, never enlarge

        if ( $format === 'avif' ) {
            $cmd = "convert {$src_esc} -quality {$quality} {$resize_flag}-define avif:speed=4 {$dst_esc} 2>&1";
        } else {
            $cmd = "convert {$src_esc} -quality {$quality} {$resize_flag}{$dst_esc} 2>&1";
        }

        exec( $cmd, $output, $exit_code );
        return $exit_code === 0 && file_exists( $dst_path );
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Cache path helpers — mirror upload folders; SEO-friendly filenames
    // Path: sio-cache/wp-content/uploads/2024/01/zakynthos-1-640x400-mobile.webp
    // ─────────────────────────────────────────────────────────────────────────

    private function cache_path( string $src_path, string $format, bool $is_mobile ): string {
        return $this->cache_dir( $src_path, DCAWIO_CACHE_DIR )
            . $this->cache_filename( $src_path, $format, $is_mobile );
    }

    private function cache_url( string $src_path, string $format, bool $is_mobile ): string {
        $url = $this->cache_dir( $src_path, DCAWIO_CACHE_URL )
            . $this->cache_filename( $src_path, $format, $is_mobile );

        return (string) apply_filters( 'dcawio_cache_url', $url, $src_path, $format, $is_mobile );
    }

    /**
     * Shared upload-relative directory inside sio-cache (no per-image subfolder).
     */
    private function cache_dir( string $src_path, string $root ): string {
        $relative = $this->source_relative_path( $src_path );
        $subdir   = dirname( $relative );

        if ( $subdir === '.' || $subdir === '' ) {
            return trailingslashit( $root );
        }

        return trailingslashit( $root ) . trailingslashit( $subdir );
    }

    private function source_relative_path( string $src_path ): string {
        $normalized = wp_normalize_path( realpath( $src_path ) ?: $src_path );

        $upload  = wp_upload_dir();
        $basedir = wp_normalize_path( (string) ( $upload['basedir'] ?? '' ) );
        if ( $basedir !== '' && str_starts_with( $normalized, $basedir ) ) {
            return ltrim( 'uploads/' . ltrim( substr( $normalized, strlen( $basedir ) ), '/' ), '/' );
        }

        $content = wp_normalize_path( WP_CONTENT_DIR );
        if ( str_starts_with( $normalized, $content ) ) {
            return ltrim( 'wp-content/' . ltrim( substr( $normalized, strlen( $content ) ), '/' ), '/' );
        }

        return ltrim( basename( $normalized ), '/' );
    }

    /**
     * e.g. Zakynthos-1-640x400-mobile.webp (original basename + device suffix + format).
     */
    private function cache_filename( string $src_path, string $format, bool $is_mobile ): string {
        $basename = $this->sanitize_cache_basename(
            pathinfo( $src_path, PATHINFO_FILENAME ),
            $src_path
        );
        $device   = $is_mobile ? 'mobile' : 'desktop';

        return $basename . '-' . $device . '.' . $format;
    }

    private function sanitize_cache_basename( string $name, string $src_path ): string {
        if ( function_exists( 'remove_accents' ) ) {
            $name = remove_accents( $name );
        }

        $name = preg_replace( '/[^a-zA-Z0-9._-]+/', '-', $name ) ?? '';
        $name = preg_replace( '/-+/', '-', $name ) ?? '';
        $name = trim( $name, '-._' );

        if ( $name === '' ) {
            $name = 'image';
        }

        return (string) apply_filters( 'dcawio_cache_basename', $name, $src_path );
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Shared helpers
    // ─────────────────────────────────────────────────────────────────────────

    private function get_mime( string $path ): string {
        $info = getimagesize( $path );
        return $info['mime'] ?? '';
    }

    public function path_to_url( string $path ): string|false {
        $normalized = wp_normalize_path( realpath( $path ) ?: $path );
        if ( $normalized === '' ) {
            return false;
        }

        $upload  = wp_upload_dir();
        $basedir = wp_normalize_path( (string) ( $upload['basedir'] ?? '' ) );
        $baseurl = (string) ( $upload['baseurl'] ?? '' );

        if ( $basedir !== '' && $baseurl !== '' && str_starts_with( $normalized, $basedir ) ) {
            $relative = ltrim( substr( $normalized, strlen( $basedir ) ), '/' );

            return trailingslashit( $baseurl ) . str_replace( '\\', '/', $relative );
        }

        $abspath = wp_normalize_path( ABSPATH );
        if ( ! str_starts_with( $normalized, $abspath ) ) {
            return false;
        }

        $relative = ltrim( substr( $normalized, strlen( $abspath ) ), '/' );

        return site_url( $relative );
    }

    private function url_to_path( string $url ): string|false {
        if ( class_exists( 'Dcawio_Cloudflare', false ) ) {
            $path = Dcawio_Cloudflare::url_to_local_path( $url );
            if ( $path ) {
                return realpath( $path ) ?: $path;
            }
        }

        $url = strtok( $url, '?' ) ?: $url;
        if ( str_starts_with( $url, '//' ) ) {
            $url = 'https:' . $url;
        }

        $parsed = wp_parse_url( $url );
        if ( ! is_array( $parsed ) ) {
            return false;
        }
        $url_path = wp_normalize_path( (string) ( $parsed['path'] ?? '' ) );
        if ( $url_path === '' ) {
            return false;
        }

        $upload  = wp_upload_dir();
        $baseurl = (string) ( $upload['baseurl'] ?? '' );
        $basedir = wp_normalize_path( (string) ( $upload['basedir'] ?? '' ) );
        if ( $baseurl !== '' && $basedir !== '' ) {
            $upload_path = wp_normalize_path( (string) wp_parse_url( $baseurl, PHP_URL_PATH ) );
            if ( $upload_path !== '' && str_starts_with( strtolower( $url_path ), strtolower( $upload_path ) ) ) {
                $relative = ltrim( substr( $url_path, strlen( $upload_path ) ), '/' );
                $candidate = wp_normalize_path( trailingslashit( $basedir ) . $relative );
                $resolved = realpath( $candidate );
                if ( false !== $resolved ) {
                    return $resolved;
                }
                if ( is_file( $candidate ) ) {
                    return $candidate;
                }
            }
        }

        $content_url_path = wp_normalize_path( (string) wp_parse_url( content_url(), PHP_URL_PATH ) );
        if ( $content_url_path !== '' && str_starts_with( strtolower( $url_path ), strtolower( $content_url_path ) ) ) {
            $relative = ltrim( substr( $url_path, strlen( $content_url_path ) ), '/' );
            $candidate = wp_normalize_path( trailingslashit( WP_CONTENT_DIR ) . $relative );
            $resolved = realpath( $candidate );
            if ( false !== $resolved ) {
                return $resolved;
            }
            if ( is_file( $candidate ) ) {
                return $candidate;
            }
        }

        $site_url_path = wp_normalize_path( (string) wp_parse_url( site_url(), PHP_URL_PATH ) );
        if ( $site_url_path !== '' && str_starts_with( strtolower( $url_path ), strtolower( $site_url_path ) ) ) {
            $relative = ltrim( substr( $url_path, strlen( $site_url_path ) ), '/' );
            $candidate = wp_normalize_path( trailingslashit( ABSPATH ) . $relative );
            $resolved = realpath( $candidate );
            if ( false !== $resolved ) {
                return $resolved;
            }
            if ( is_file( $candidate ) ) {
                return $candidate;
            }
        }

        return false;
    }

    private function rrmdir( string $dir, bool $remove_self = true ): void {
        if ( ! is_dir( $dir ) ) {
            return;
        }

        global $wp_filesystem;

        if ( empty( $wp_filesystem ) ) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
            WP_Filesystem();
        }

        if ( $wp_filesystem && $remove_self ) {
            $wp_filesystem->delete( trailingslashit( $dir ), true, 'd' );

            return;
        }

        foreach ( scandir( $dir ) ?: [] as $item ) {
            if ( in_array( $item, [ '.', '..', '.htaccess' ], true ) ) {
                continue;
            }

            $path = $dir . DIRECTORY_SEPARATOR . $item;

            if ( is_dir( $path ) ) {
                $this->rrmdir( $path );
            } else {
                wp_delete_file( $path );
            }
        }

        if ( $remove_self ) {
            global $wp_filesystem;
            if ( $wp_filesystem ) {
                $wp_filesystem->delete( trailingslashit( $dir ), false, 'd' );
            }
        }
    }
}

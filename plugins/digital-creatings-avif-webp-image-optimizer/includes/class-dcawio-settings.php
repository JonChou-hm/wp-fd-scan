<?php
defined( 'ABSPATH' ) || exit;

/**
 * Manages all plugin settings stored in wp_options.
 */
class Dcawio_Settings {

    private static ?Dcawio_Settings $instance = null;
    private array $options = [];

    // Option key in wp_options
    const OPTION_KEY = 'dcawio_settings';

    // Supported output formats
    const FORMAT_AVIF = 'avif';
    const FORMAT_WEBP = 'webp';

    private function __construct() {
        $this->options = get_option( self::OPTION_KEY, [] );
    }

    public static function instance(): self {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    // ── Defaults ─────────────────────────────────────────────────────────────

    public function set_defaults(): void {
        $existing = get_option( self::OPTION_KEY, null );
        if ( null === $existing ) {
            update_option( self::OPTION_KEY, $this->defaults() );
            $this->options = $this->defaults();
        }
    }

    public function defaults(): array {
        $defaults = [
            // Format preference: 'avif', 'webp', or 'auto' (browser decides via <picture>)
            'format'              => 'auto',

            // Desktop settings
            'desktop_quality'     => 82,
            'desktop_max_width'   => 1920,

            // Mobile settings
            'mobile_quality'      => 75,
            'mobile_max_width'    => 828,

            // Mobile breakpoint (px) – screens <= this are treated as mobile
            'mobile_breakpoint'   => 768,

            // Whether to process CSS background images
            'process_backgrounds' => true,

            // Whether to lazy-load images
            'lazy_load'           => true,

            // Excluded paths (comma-separated URL substrings)
            'excluded_paths'      => '',

            // Cache busting key
            'cache_version'       => 1,

            // Background queue (reduces real-time conversion load)
            'queue_enabled'          => true,
            'queue_batch_size'       => 2,
            'queue_interval'         => 1,
            'queue_time_limit'       => 20,
            'queue_shutdown_process' => true,

            // Cloudflare: auto-detect proxy and sync-convert on origin hits
            'cloudflare_mode'        => 'auto',

            // Cache Gravatar profile images locally (reduces third-party requests)
            'cache_gravatars'        => true,
        ];

        return apply_filters( 'dcawio_defaults', $defaults );
    }

    // ── Getters ───────────────────────────────────────────────────────────────

    public function get( string $key, $fallback = null ) {
        $defaults = $this->defaults();
        return $this->options[ $key ] ?? $defaults[ $key ] ?? $fallback;
    }

    public function all(): array {
        return array_merge( $this->defaults(), $this->options );
    }

    // ── Setters ───────────────────────────────────────────────────────────────

    public function update( array $new_values ): void {
        $this->options = array_merge( $this->all(), $new_values );
        update_option( self::OPTION_KEY, $this->options );
    }

    // ── Helpers ───────────────────────────────────────────────────────────────

    /**
     * Returns the preferred output format(s) for <picture> element.
     * 'auto' → offer avif first (if server supports), then webp, then original.
     */
    public function get_formats(): array {
        $f = $this->get( 'format' );
        return match ( $f ) {
            'avif'  => [ 'avif' ],
            'webp'  => [ 'webp' ],
            default => $this->server_supported_formats(), // auto
        };
    }

    /**
     * Detect which formats this server can encode (GD, Imagick, or ImageMagick CLI).
     * AVIF is listed first so <picture> serves it to capable browsers before WebP.
     */
    public function server_supported_formats(): array {
        return self::encodable_formats();
    }

    /**
     * Ordered list of formats the converter can produce on this server.
     *
     * @return list<string>
     */
    public static function encodable_formats(): array {
        $caps    = Dcawio_Converter::server_capabilities();
        $formats = [];

        if ( $caps['avif_any'] ) {
            $formats[] = self::FORMAT_AVIF;
        }
        if ( $caps['webp_any'] ) {
            $formats[] = self::FORMAT_WEBP;
        }

        return $formats ?: [ 'original' ];
    }

    public function is_excluded( string $url ): bool {
        $excluded = $this->get( 'excluded_paths', '' );
        if ( empty( $excluded ) ) {
            return false;
        }
        foreach ( array_map( 'trim', explode( ',', $excluded ) ) as $path ) {
            if ( $path && str_contains( $url, $path ) ) {
                return true;
            }
        }

        return (bool) apply_filters( 'dcawio_is_excluded', false, $url );
    }
}

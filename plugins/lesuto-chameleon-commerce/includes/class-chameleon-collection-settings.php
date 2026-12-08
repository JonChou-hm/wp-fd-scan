<?php
/**
 * Lesuto Chameleon Commerce - collection page settings
 *
 * Store tab settings for the /collections/<slug>/ route the plugin renders:
 *   - the page hero (variant, height, overlay, call to action). Every setting is empty by
 *     default and an empty setting leaves the hero exactly as the route prints it.
 *   - collections hidden from the Lesuto sitemap.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Lesuto_Collection_Settings {

    const HERO_VARIANT  = 'lesuto_collection_hero_variant';
    const HERO_HEIGHT   = 'lesuto_collection_hero_height';
    const HERO_OVERLAY  = 'lesuto_collection_hero_overlay';
    const HERO_CTA_TEXT = 'lesuto_collection_hero_cta_text';
    const HERO_CTA_URL  = 'lesuto_collection_hero_cta_url';
    const SITEMAP_HIDDEN = 'lesuto_sitemap_hidden_collections';

    /** hero-banner variants that work with one collection image (video needs a video URL). */
    const HERO_VARIANTS = [ 'compact', 'editorial', 'page', 'slideshow', 'split' ];

    /** hero-banner height presets (shared/module-config.json). A CSS length also works. */
    const HERO_HEIGHTS = [ 'page', 'small', 'medium', 'large', 'full' ];

    public static function instance(): void {
        add_action( 'admin_init', [ __CLASS__, 'register_settings' ] );
    }

    public static function register_settings(): void {
        $settings = [
            self::HERO_VARIANT   => [ __CLASS__, 'sanitize_variant' ],
            self::HERO_HEIGHT    => [ __CLASS__, 'sanitize_height' ],
            self::HERO_OVERLAY   => [ __CLASS__, 'sanitize_overlay' ],
            self::HERO_CTA_TEXT  => [ __CLASS__, 'sanitize_cta_text' ],
            self::HERO_CTA_URL   => [ __CLASS__, 'sanitize_cta_url' ],
            self::SITEMAP_HIDDEN => [ __CLASS__, 'sanitize_slug_list' ],
        ];
        foreach ( $settings as $option => $sanitize ) {
            register_setting( 'lesuto_settings', $option, [
                'type'              => 'string',
                'sanitize_callback' => $sanitize,
                'default'           => '',
            ] );
        }
    }

    // ---- Hero ----------------------------------------------------------------

    /**
     * The route's own hero attributes with the merchant's settings applied. Empty settings change
     * nothing: same keys, same order, same values. A call to action needs both text and a URL.
     *
     * @param array<string, string> $atts
     * @return array<string, string>
     */
    public static function hero_atts( array $atts ): array {
        $variant = self::sanitize_variant( get_option( self::HERO_VARIANT, '' ) );
        if ( $variant !== '' ) {
            $atts['variant'] = $variant;
        }
        $height = self::sanitize_height( get_option( self::HERO_HEIGHT, '' ) );
        if ( $height !== '' ) {
            $atts['height'] = $height;
        }
        $overlay = self::sanitize_overlay( get_option( self::HERO_OVERLAY, '' ) );
        if ( $overlay !== '' ) {
            $atts['overlay'] = $overlay;
        }
        $cta_text = self::sanitize_cta_text( get_option( self::HERO_CTA_TEXT, '' ) );
        $cta_url  = self::sanitize_cta_url( get_option( self::HERO_CTA_URL, '' ) );
        if ( $cta_text !== '' && $cta_url !== '' ) {
            $atts['cta_text'] = $cta_text;
            $atts['cta_url']  = $cta_url;
        }
        return $atts;
    }

    public static function sanitize_variant( $value ): string {
        $value = strtolower( trim( (string) $value ) );
        return in_array( $value, self::HERO_VARIANTS, true ) ? $value : '';
    }

    public static function sanitize_height( $value ): string {
        $value = strtolower( trim( (string) $value ) );
        if ( in_array( $value, self::HERO_HEIGHTS, true ) ) {
            return $value;
        }
        return class_exists( 'Lesuto_Settings' ) ? Lesuto_Settings::sanitize_css_length( $value ) : '';
    }

    /**
     * A color or gradient drawn over the hero image, or "none" to turn the overlay off. No url(),
     * no declarations: the value lands in a data attribute the SDK reads as one CSS value.
     */
    public static function sanitize_overlay( $value ): string {
        $value = trim( (string) $value );
        if ( $value === '' || strlen( $value ) > 300 ) {
            return '';
        }
        if ( in_array( strtolower( $value ), [ 'none', 'off' ], true ) ) {
            return 'none';
        }
        if ( ! preg_match( '#^[a-zA-Z0-9\#%.,()\s/-]+$#', $value ) || preg_match( '/url\s*\(|expression|javascript/i', $value ) ) {
            return '';
        }
        return $value;
    }

    public static function sanitize_cta_text( $value ): string {
        $value = trim( sanitize_text_field( (string) $value ) );
        return function_exists( 'mb_substr' ) ? mb_substr( $value, 0, 60 ) : substr( $value, 0, 60 );
    }

    /** Site path, fragment, or http(s) URL. Never protocol-relative or a script scheme. */
    public static function sanitize_cta_url( $value ): string {
        $value = trim( (string) $value );
        if ( $value === '' || strlen( $value ) > 500 || str_starts_with( $value, '//' ) ) {
            return '';
        }
        if ( preg_match( '/[\x00-\x20\x7F<>"\'\\\\]/', $value ) ) {
            return '';
        }
        return preg_match( '~^(/|#|https?://)~i', $value ) ? $value : '';
    }

    // ---- Sitemap -------------------------------------------------------------

    /**
     * Collection slugs the merchant keeps out of the Lesuto sitemap.
     *
     * @return string[]
     */
    public static function sitemap_hidden(): array {
        $raw = self::sanitize_slug_list( get_option( self::SITEMAP_HIDDEN, '' ) );
        return $raw === '' ? [] : explode( ',', $raw );
    }

    /** Commas, spaces or new lines in; one comma-separated list of unique slugs out. */
    public static function sanitize_slug_list( $value ): string {
        $slugs = [];
        foreach ( preg_split( '/[\s,]+/', (string) $value ) ?: [] as $slug ) {
            $slug = sanitize_title( $slug );
            if ( $slug !== '' ) {
                $slugs[ $slug ] = true;
            }
        }
        return implode( ',', array_keys( $slugs ) );
    }

    // ---- Settings rows (Store tab) -------------------------------------------

    public static function render_rows(): void {
        $variant = (string) get_option( self::HERO_VARIANT, '' );
        ?>
        <tr>
            <th scope="row">
                <label for="<?php echo esc_attr( self::HERO_VARIANT ); ?>"><?php esc_html_e( 'Collection page hero', 'lesuto-chameleon-commerce' ); ?></label>
            </th>
            <td>
                <select name="<?php echo esc_attr( self::HERO_VARIANT ); ?>" id="<?php echo esc_attr( self::HERO_VARIANT ); ?>">
                    <option value="" <?php selected( $variant, '' ); ?>><?php esc_html_e( 'Default (page banner)', 'lesuto-chameleon-commerce' ); ?></option>
                    <?php foreach ( self::HERO_VARIANTS as $option ) : ?>
                    <option value="<?php echo esc_attr( $option ); ?>" <?php selected( $variant, $option ); ?>><?php echo esc_html( ucfirst( $option ) ); ?></option>
                    <?php endforeach; ?>
                </select>
                <p style="margin: 8px 0 4px;">
                    <label for="<?php echo esc_attr( self::HERO_HEIGHT ); ?>"><?php esc_html_e( 'Height', 'lesuto-chameleon-commerce' ); ?></label>
                    <input type="text" name="<?php echo esc_attr( self::HERO_HEIGHT ); ?>" id="<?php echo esc_attr( self::HERO_HEIGHT ); ?>"
                           value="<?php echo esc_attr( get_option( self::HERO_HEIGHT, '' ) ); ?>" class="regular-text" placeholder="page" />
                </p>
                <p style="margin: 4px 0;">
                    <label for="<?php echo esc_attr( self::HERO_OVERLAY ); ?>"><?php esc_html_e( 'Overlay', 'lesuto-chameleon-commerce' ); ?></label>
                    <input type="text" name="<?php echo esc_attr( self::HERO_OVERLAY ); ?>" id="<?php echo esc_attr( self::HERO_OVERLAY ); ?>"
                           value="<?php echo esc_attr( get_option( self::HERO_OVERLAY, '' ) ); ?>" class="regular-text" placeholder="linear-gradient(90deg, rgba(0,0,0,0.6), transparent)" />
                </p>
                <p style="margin: 4px 0;">
                    <label for="<?php echo esc_attr( self::HERO_CTA_TEXT ); ?>"><?php esc_html_e( 'Button text', 'lesuto-chameleon-commerce' ); ?></label>
                    <input type="text" name="<?php echo esc_attr( self::HERO_CTA_TEXT ); ?>" id="<?php echo esc_attr( self::HERO_CTA_TEXT ); ?>"
                           value="<?php echo esc_attr( get_option( self::HERO_CTA_TEXT, '' ) ); ?>" class="regular-text" />
                    <label for="<?php echo esc_attr( self::HERO_CTA_URL ); ?>"><?php esc_html_e( 'Button link', 'lesuto-chameleon-commerce' ); ?></label>
                    <input type="text" name="<?php echo esc_attr( self::HERO_CTA_URL ); ?>" id="<?php echo esc_attr( self::HERO_CTA_URL ); ?>"
                           value="<?php echo esc_attr( get_option( self::HERO_CTA_URL, '' ) ); ?>" class="regular-text" placeholder="/contact/" />
                </p>
                <p class="description">
                    <?php esc_html_e( 'Applies to every /collections/ page this plugin renders. Leave a field empty to keep the default: page banner, page height, the standard overlay, no button. Height takes page, small, medium, large, full, or a length such as 420px. Overlay takes a color, a gradient, or none. The button shows when both text and link are set.', 'lesuto-chameleon-commerce' ); ?>
                </p>
            </td>
        </tr>
        <tr>
            <th scope="row">
                <label for="<?php echo esc_attr( self::SITEMAP_HIDDEN ); ?>"><?php esc_html_e( 'Hide collections from sitemap', 'lesuto-chameleon-commerce' ); ?></label>
            </th>
            <td>
                <textarea name="<?php echo esc_attr( self::SITEMAP_HIDDEN ); ?>" id="<?php echo esc_attr( self::SITEMAP_HIDDEN ); ?>"
                          rows="3" class="large-text code" placeholder="new-arrivals, gift-ideas"><?php echo esc_textarea( str_replace( ',', ', ', (string) get_option( self::SITEMAP_HIDDEN, '' ) ) ); ?></textarea>
                <p class="description">
                    <?php esc_html_e( 'Collection slugs to leave out of the Lesuto collections sitemap, separated by commas. Collections with no products are left out on their own, and their pages tell search engines not to index them.', 'lesuto-chameleon-commerce' ); ?>
                </p>
            </td>
        </tr>
        <?php
    }
}

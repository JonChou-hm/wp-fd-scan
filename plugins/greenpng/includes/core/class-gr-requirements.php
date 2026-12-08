<?php
/**
 * Optional PHP extensions: which features need which extension, and a
 * notice on the plugin's own screens when one is missing. Each feature
 * also checks for itself before use and fails with a readable reason;
 * this class only tells the owner why.
 *
 * @package GreenPNG
 */

declare( strict_types = 1 );

namespace GreenPNG\Core;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Extension availability and the owner-facing explanation.
 */
final class Gr_Requirements {

    /**
     * Hook registration.
     *
     * @return void
     */
    public static function register_hooks(): void {
        add_action( 'admin_notices', array( __CLASS__, 'render_notice' ) );
    }

    /**
     * Whether credential and contact encryption can run.
     *
     * @return bool
     */
    public static function has_openssl(): bool {
        return function_exists( 'openssl_encrypt' ) && function_exists( 'openssl_decrypt' );
    }

    /**
     * Whether the DB-IP archive can be unpacked.
     *
     * @return bool
     */
    public static function has_zlib(): bool {
        return function_exists( 'gzdecode' );
    }

    /**
     * Whether the MaxMind tarball can be extracted.
     *
     * @return bool
     */
    public static function has_phar(): bool {
        return class_exists( 'PharData' );
    }

    /**
     * Whether the plugin scanner can tokenize PHP source.
     *
     * @return bool
     */
    public static function has_tokenizer(): bool {
        return function_exists( 'token_get_all' );
    }

    /**
     * Missing extensions mapped to the feature each one disables.
     *
     * @return array<string, string> Extension name => affected feature.
     */
    public static function missing(): array {
        $missing = array();

        if ( ! self::has_openssl() ) {
            $missing['openssl'] = __( 'API keys and contact emails cannot be stored, because they are only ever saved encrypted.', 'greenpng' );
        }
        if ( ! self::has_zlib() ) {
            $missing['zlib'] = __( 'The DB-IP country database update cannot unpack its download.', 'greenpng' );
        }
        if ( ! self::has_phar() ) {
            $missing['phar'] = __( 'The MaxMind GeoLite2 download cannot extract its archive.', 'greenpng' );
        }
        if ( ! self::has_tokenizer() ) {
            $missing['tokenizer'] = __( 'The plugin scanner on the Ecosystem page cannot read plugin source.', 'greenpng' );
        }

        return $missing;
    }

    /**
     * The notice, shown only to owners and only on the plugin's own
     * screens.
     *
     * @return void
     */
    public static function render_notice(): void {
        if ( ! current_user_can( 'manage_options' ) || ! self::on_own_screen() ) {
            return;
        }

        $missing = self::missing();
        if ( array() === $missing ) {
            return;
        }

        echo '<div class="notice notice-warning"><p>' . esc_html__( 'greenpng: some PHP extensions are missing on this server. The features below stay off until your host enables them; everything else works normally.', 'greenpng' ) . '</p><ul>';
        foreach ( $missing as $extension => $feature ) {
            echo '<li><code>' . esc_html( $extension ) . '</code> — ' . esc_html( $feature ) . '</li>';
        }
        echo '</ul></div>';
    }

    /**
     * Whether the current admin screen belongs to this plugin.
     *
     * @return bool
     */
    private static function on_own_screen(): bool {
        if ( ! function_exists( 'get_current_screen' ) ) {
            return false;
        }

        $screen = get_current_screen();

        return null !== $screen && false !== strpos( (string) $screen->id, 'greenpng' );
    }
}

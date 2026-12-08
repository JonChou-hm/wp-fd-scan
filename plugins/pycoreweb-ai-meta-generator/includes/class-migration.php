<?php
/**
 * PyCoreWeb_AI_Meta_Migration
 * One-time move of settings and post data from the plugin's previous name
 * (WP SmartMeta, prefix "wpsmartmeta") to PyCoreWeb AI Meta Generator (prefix "aiseometa").
 */
if ( ! defined( 'ABSPATH' ) ) exit;

class PyCoreWeb_AI_Meta_Migration {

    const FLAG       = 'aiseometa_migrated';
    const OLD_PREFIX = 'wpsmartmeta';
    const NEW_PREFIX = 'aiseometa';

    /** Settings carried over from the old plugin. */
    const OPTIONS = [
        'api_key', 'api_base', 'auto_generate', 'post_types',
        'compat_yoast', 'compat_aioseo', 'compat_rank', 'compat_pirajki',
    ];

    /** Post meta suffixes: _wpsmartmeta_{suffix} → _aiseometa_{suffix}. */
    const META = [ 'title', 'desc', 'og_title', 'og_desc', 'schema', 'generated_at' ];

    /** Main file of the old plugin, as WordPress identifies it. */
    const OLD_PLUGIN = 'wp-smartmeta/wp-smartmeta.php';

    /**
     * Run once. Safe to call on every load: returns immediately after the first run.
     */
    public static function maybe_run(): void {
        if ( get_option( self::FLAG ) ) return;

        // Don't move post data while the old plugin is still running and writing to it.
        if ( self::old_plugin_active() ) return;

        self::migrate_options();
        self::migrate_post_meta();
        wp_clear_scheduled_hook( self::OLD_PREFIX . '_async_generate' );

        update_option( self::FLAG, PYCOREWEB_AI_META_VERSION, false );
    }

    public static function old_plugin_active(): bool {
        if ( ! function_exists( 'is_plugin_active' ) ) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }
        return is_plugin_active( self::OLD_PLUGIN );
    }

    private static function migrate_options(): void {
        $missing = new stdClass();

        foreach ( self::OPTIONS as $suffix ) {
            $old = get_option( self::OLD_PREFIX . '_' . $suffix, $missing );
            if ( $old !== $missing ) {
                update_option( self::NEW_PREFIX . '_' . $suffix, $old );
            }
        }

        // 1.0.0 stored the Pirajki SEO setting under a misspelt name.
        $old = get_option( self::OLD_PREFIX . '_compat_piraki', $missing );
        if ( $old !== $missing && get_option( self::OLD_PREFIX . '_compat_pirajki', $missing ) === $missing ) {
            update_option( self::NEW_PREFIX . '_compat_pirajki', $old ? '1' : '0' );
        }
    }

    private static function migrate_post_meta(): void {
        global $wpdb;
        $changed = 0;

        foreach ( self::META as $suffix ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-time bulk rename
            $changed += (int) $wpdb->query( $wpdb->prepare(
                "UPDATE {$wpdb->postmeta} SET meta_key = %s WHERE meta_key = %s",
                '_' . self::NEW_PREFIX . '_' . $suffix,
                '_' . self::OLD_PREFIX . '_' . $suffix
            ) );
        }

        if ( $changed ) {
            // Post meta was changed directly in the database; drop stale cached copies.
            wp_cache_flush();
        }
    }

    /**
     * Admin notice while the old plugin is still active.
     */
    public static function admin_notice(): void {
        if ( ! current_user_can( 'activate_plugins' ) ) return;

        // AI SEO Meta (pre-release name) uses the same data, so it only needs switching off.
        if ( is_plugin_active( 'ai-seo-meta/ai-seo-meta.php' ) ) {
            echo '<div class="notice notice-warning"><p><strong>PyCoreWeb AI Meta Generator:</strong> ';
            echo esc_html__( 'AI SEO Meta is an earlier version of this plugin. Please deactivate and delete it — your settings and generated meta are kept.', 'pycoreweb-ai-meta-generator' );
            echo '</p></div>';
        }

        if ( ! self::old_plugin_active() ) return;
        echo '<div class="notice notice-warning"><p><strong>PyCoreWeb AI Meta Generator:</strong> ';
        echo esc_html__( 'WP SmartMeta is the previous version of this plugin. Please deactivate and delete it — your settings and generated meta will then be moved to PyCoreWeb AI Meta Generator automatically.', 'pycoreweb-ai-meta-generator' );
        echo '</p></div>';
    }
}

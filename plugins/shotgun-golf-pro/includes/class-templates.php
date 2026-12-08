<?php

/**
 * Template Loader & Universal Hierarchy Interceptor
 *
 * Ensures Shotgun Golf Pro works seamlessly on both Vanilla WordPress themes
 * (Block themes & Classic themes) and visual builders (Oxygen, Bricks, Elementor).
 *
 * @package Shotgun_Pro
 */
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
class WP_Charity_Golf_Templates {
    public static function init() : void {
        add_action( 'template_redirect', [__CLASS__, 'intercept_template_redirect'], 1 );
        add_filter( 'template_include', [__CLASS__, 'intercept_templates'], 999999 );
        add_filter( 'theme_page_templates', [__CLASS__, 'register_page_templates'] );
    }

    /**
     * Intercept template_redirect for standalone kiosk and single tournament fallback
     * (guarantees execution before builder hijackers render empty pages)
     */
    public static function intercept_template_redirect() : void {
        if ( self::is_builder_editor_active() ) {
            return;
        }
        // 2. Single Golf Event fallback (when builder or theme has no template assigned)
        if ( is_singular( 'golf_event' ) ) {
            $has_builder_template = false;
            if ( function_exists( 'ct_get_post_template' ) ) {
                $has_builder_template = (bool) ct_get_post_template( get_the_ID() );
            }
            if ( !$has_builder_template ) {
                $theme_file = locate_template( ['single-golf_event.php'] );
                $target_file = ( !empty( $theme_file ) ? $theme_file : SHOTGUN_PRO_GOLF_PATH . 'templates/single-golf_event.php' );
                if ( file_exists( $target_file ) ) {
                    include $target_file;
                    exit;
                }
            }
        }
    }

    /**
     * Register standalone canvas in Page Template selector
     */
    public static function register_page_templates( array $templates ) : array {
        if ( Shotgun_Pro_Gate::can_use_kiosk() ) {
            $templates['golf-kiosk-canvas.php'] = __( 'Shotgun Golf Pro Kiosk Fullscreen Canvas (App Mode)', 'shotgun-golf-pro' );
        }
        return $templates;
    }

    /**
     * Intercept template hierarchy for standalone kiosk and single tournament views
     */
    public static function intercept_templates( string $template ) : string {
        // Do not intercept when inside visual builder editing frames
        if ( self::is_builder_editor_active() ) {
            return $template;
        }
        // 2. Intercept Single Golf Event permalink fallback
        if ( is_singular( 'golf_event' ) ) {
            $theme_override = locate_template( ['single-golf_event.php'] );
            if ( !empty( $theme_override ) ) {
                return $theme_override;
            }
            $bundled_single = SHOTGUN_PRO_GOLF_PATH . 'templates/single-golf_event.php';
            if ( file_exists( $bundled_single ) ) {
                return $bundled_single;
            }
        }
        return $template;
    }

    /**
     * Check if request should render the standalone mobile scorecard canvas
     */
    public static function is_scorecard_requested() : bool {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public GET routing parameter.
        return !empty( $_GET['sgp_scorecard'] ) || isset( $_GET['shotgun_action'] ) && $_GET['shotgun_action'] === 'scorecard';
    }

    /**
     * Check if request should render the standalone Clubhouse TV leaderboard canvas
     */
    public static function is_leaderboard_tv_requested() : bool {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public GET routing parameter.
        return !empty( $_GET['sgp_leaderboard'] ) && !empty( $_GET['tv'] );
    }

    /**
     * Check if request should render the standalone kiosk canvas
     */
    public static function is_kiosk_standalone_requested() : bool {
        // Explicit query parameter toggle: ?standalone=1 or ?kiosk_mode=standalone
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public GET routing parameter.
        if ( !empty( $_GET['standalone'] ) || isset( $_GET['kiosk_mode'] ) && $_GET['kiosk_mode'] === 'standalone' ) {
            return true;
        }
        // Page Template attribute assigned in WP Admin
        if ( is_page() ) {
            $template_slug = get_page_template_slug();
            if ( $template_slug === 'golf-kiosk-canvas.php' ) {
                return true;
            }
        }
        // Global settings toggle: Kiosk display mode configured as 'standalone'
        $settings = get_option( 'shotgun_pro_golf_settings', [] );
        $kiosk_mode = $settings['kiosk_display_mode'] ?? 'standard';
        if ( $kiosk_mode === 'standalone' ) {
            $kiosk_id = WP_Charity_Golf_CPT::get_kiosk_page_id();
            if ( $kiosk_id && is_page( $kiosk_id ) ) {
                // If user clicked "Exit App Mode", respect ?standalone=0
                // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public GET routing parameter.
                if ( isset( $_GET['standalone'] ) && $_GET['standalone'] === '0' ) {
                    return false;
                }
                return true;
            }
        }
        return false;
    }

    /**
     * Check if currently inside any visual page builder live editor
     */
    private static function is_builder_editor_active() : bool {
        // Oxygen Builder
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Builder preview detection.
        if ( defined( 'SHOW_CT_BUILDER' ) || !empty( $_GET['oxygen'] ) || !empty( $_GET['ct_builder'] ) ) {
            return true;
        }
        // Elementor
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Builder preview detection.
        if ( !empty( $_GET['elementor-preview'] ) || !empty( $_GET['action'] ) && $_GET['action'] === 'elementor' ) {
            return true;
        }
        // Beaver Builder
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Builder preview detection.
        if ( !empty( $_GET['fl_builder'] ) ) {
            return true;
        }
        // Bricks Builder
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Builder preview detection.
        if ( !empty( $_GET['bricks'] ) && $_GET['bricks'] === 'run' ) {
            return true;
        }
        // Divi Builder
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Builder preview detection.
        if ( !empty( $_GET['et_fb'] ) ) {
            return true;
        }
        return false;
    }

}

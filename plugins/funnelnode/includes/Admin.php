<?php

declare (strict_types = 1);
namespace FunnelNode;

defined( 'ABSPATH' ) || exit;
final class Admin {
    public const MENU_SLUG = 'funnelnode';

    public const PAGE_DASHBOARD = 'funnelnode-leads';

    public const PAGE_SETTINGS = 'funnelnode-settings';

    public const PAGE_PRO = 'funnelnode-pro';

    public const DOCS_URL = 'https://docs.funnelnode.io';

    public static function docs_url() : string {
        return ( str_starts_with( (string) get_user_locale(), 'de' ) ? self::DOCS_URL : self::DOCS_URL . '/en/' );
    }

    private array $page_hooks = [];

    public function register() : void {
        add_action( 'admin_menu', [$this, 'register_menu'] );
        add_action( 'admin_enqueue_scripts', [$this, 'enqueue_assets'] );
        add_filter(
            'plugin_row_meta',
            [$this, 'plugin_row_meta'],
            10,
            2
        );
        add_filter( 'plugin_action_links_' . FUNNELNODE_BASENAME, [$this, 'plugin_action_links'] );
    }

    public function plugin_action_links( array $links ) : array {
        $links['funnelnode_upgrade'] = '<a href="' . esc_url( Edition::manage_url() ) . '">' . esc_html__( 'FunnelNode Pro', 'funnelnode' ) . '</a>';
        return $links;
    }

    public function plugin_row_meta( array $links, string $file ) : array {
        if ( FUNNELNODE_BASENAME === $file ) {
            $links[] = '<a href="' . esc_url( self::docs_url() ) . '" target="_blank" rel="noopener">' . esc_html__( 'Documentation', 'funnelnode' ) . '</a>';
        }
        return $links;
    }

    public function register_menu() : void {
        $builder_hook = add_menu_page(
            __( 'Funnels', 'funnelnode' ),
            __( 'Funnels', 'funnelnode' ),
            Plugin::capability(),
            self::MENU_SLUG,
            [$this, 'render_builder'],
            $this->menu_icon(),
            26
        );
        add_submenu_page(
            self::MENU_SLUG,
            __( 'All Funnels', 'funnelnode' ),
            __( 'All Funnels', 'funnelnode' ),
            Plugin::capability(),
            self::MENU_SLUG,
            [$this, 'render_builder']
        );
        $dashboard_hook = add_submenu_page(
            self::MENU_SLUG,
            __( 'Leads', 'funnelnode' ),
            __( 'Leads', 'funnelnode' ),
            Plugin::capability(),
            self::PAGE_DASHBOARD,
            [$this, 'render_dashboard']
        );
        $settings_hook = add_submenu_page(
            self::MENU_SLUG,
            __( 'Settings', 'funnelnode' ),
            __( 'Settings', 'funnelnode' ),
            'manage_options',
            self::PAGE_SETTINGS,
            [$this, 'render_settings']
        );
        $license_label = __( 'FunnelNode Pro', 'funnelnode' );
        $license_hook = add_submenu_page(
            self::MENU_SLUG,
            $license_label,
            $license_label,
            'manage_options',
            self::PAGE_PRO,
            [$this, 'render_license']
        );
        $this->page_hooks = array_filter( [$builder_hook, $dashboard_hook, $settings_hook] );
        if ( $license_hook ) {
            $this->page_hooks[] = $license_hook;
        }
    }

    public function render_license() : void {
        $this->render_view( 'page-upgrade.php' );
    }

    public function render_builder() : void {
        $this->render_view( 'page-builder.php' );
    }

    public function render_dashboard() : void {
        $this->render_view( 'page-dashboard.php' );
    }

    public function render_settings() : void {
        $this->render_view( 'page-settings.php' );
    }

    public function enqueue_assets( string $hook_suffix ) : void {
        if ( !in_array( $hook_suffix, $this->page_hooks, true ) ) {
            return;
        }
        $dir = Edition::assets_subdir();
        $js = FUNNELNODE_DIR . 'assets/dist/' . $dir . 'builder.js';
        $css = FUNNELNODE_DIR . 'assets/dist/' . $dir . 'builder.css';
        if ( !is_readable( $js ) ) {
            return;
        }
        wp_enqueue_media();
        wp_enqueue_script(
            'funnelnode-builder',
            FUNNELNODE_ASSETS_URL . $dir . 'builder.js',
            ['media-editor'],
            (string) filemtime( $js ),
            true
        );
        if ( is_readable( $css ) ) {
            wp_enqueue_style(
                'funnelnode-builder',
                FUNNELNODE_ASSETS_URL . $dir . 'builder.css',
                [],
                (string) filemtime( $css )
            );
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $funnel_id = ( isset( $_GET['funnel'] ) ? absint( wp_unslash( $_GET['funnel'] ) ) : 0 );
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $force_wizard = isset( $_GET['funnelnode_wizard'] );
        $data = [
            'nonce'        => wp_create_nonce( 'wp_rest' ),
            'apiBase'      => esc_url_raw( rest_url( Api::NAMESPACE ) ),
            'restRoot'     => esc_url_raw( rest_url() ),
            'funnelId'     => $funnel_id,
            'adminUrl'     => esc_url_raw( admin_url( 'admin.php?page=' . self::MENU_SLUG ) ),
            'locale'       => str_replace( '_', '-', get_user_locale() ),
            'version'      => FUNNELNODE_VERSION,
            'i18n'         => apply_filters( 'funnelnode_builder_strings', I18n::builder_strings() ),
            'mailFallback' => [
                'globalRecipients' => (string) (Settings::all()['email']['default_recipients'] ?? ''),
                'adminEmail'       => (string) get_option( 'admin_email' ),
            ],
            'brandLogo'    => esc_url_raw( FUNNELNODE_URL . 'assets/brand/funnelnode-logo.svg' ),
            'previewUrl'   => esc_url_raw( home_url( '/?_wpnonce=' . wp_create_nonce( 'funnelnode_preview' ) . '&funnelnode_preview=' ) ),
            'nav'          => [
                'funnels'     => esc_url_raw( admin_url( 'admin.php?page=' . self::MENU_SLUG ) ),
                'submissions' => esc_url_raw( admin_url( 'admin.php?page=' . self::PAGE_DASHBOARD ) ),
                'settings'    => esc_url_raw( admin_url( 'admin.php?page=' . self::PAGE_SETTINGS ) ),
                'docs'        => esc_url_raw( self::docs_url() ),
            ],
            'branding'     => [
                'primary_color'     => (string) (Settings::branding()['primary_color'] ?? ''),
                'button_text_color' => (string) (Settings::branding()['button_text_color'] ?? ''),
                'button_radius'     => (string) (Settings::branding()['button_radius'] ?? ''),
                'card_background'   => (string) (Settings::branding()['card_background'] ?? ''),
                'text_color'        => (string) (Settings::branding()['text_color'] ?? ''),
            ],
            'privacy'      => [
                'consent_text' => (string) (Settings::all()['privacy']['consent_text'] ?? ''),
            ],
            'onboarding'   => [
                'wizardDone'      => (bool) get_option( 'funnelnode_onboarding_done' ),
                'tourListDone'    => (bool) get_user_meta( get_current_user_id(), 'funnelnode_tour_list_done', true ),
                'tourBuilderDone' => (bool) get_user_meta( get_current_user_id(), 'funnelnode_tour_builder_done', true ),
                'canManage'       => current_user_can( 'manage_options' ),
                'forceWizard'     => $force_wizard,
            ],
        ];
        wp_localize_script( 'funnelnode-builder', 'funnelnodeBuilder', $data );
    }

    private function render_view( string $file ) : void {
        $path = FUNNELNODE_DIR . 'admin/views/' . $file;
        if ( is_readable( $path ) ) {
            require $path;
        }
    }

    private function menu_icon() : string {
        if ( is_readable( FUNNELNODE_DIR . 'assets/brand/funnelnode-menu.svg' ) ) {
            return esc_url( FUNNELNODE_URL . 'assets/brand/funnelnode-menu.svg' );
        }
        return 'dashicons-randomize';
    }

}

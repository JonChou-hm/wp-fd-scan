<?php
defined( 'ABSPATH' ) || exit;


function clavyz_easy_mobile_menu_render_icon( array $icon ): void {
    $paths = array(
        'fas fa-bars' => 'M4 6h16M4 12h16M4 18h16',
        'fas fa-times' => 'm6 6 12 12M18 6 6 18',
    );
    $path = $paths[$icon['value'] ?? ''] ?? $paths['fas fa-bars'];
    echo '<svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="' . esc_attr( $path ) . '"></path></svg>';
}

function clavyz_easy_mobile_menu_enqueue_frontend(): void {
    $file = 'lite';
    wp_enqueue_style( 'clavyz-easy-mobile-menu-public', CLAVYZ_EASY_MOBILE_MENU_URL . "assets/css/$file.css", array(), CLAVYZ_EASY_MOBILE_MENU_VERSION . '.glass-shadow.3' );
    wp_enqueue_script( 'clavyz-easy-mobile-menu-public', CLAVYZ_EASY_MOBILE_MENU_URL . "assets/js/$file.js", array(), CLAVYZ_EASY_MOBILE_MENU_VERSION . '.scrollfade.1', true );
    wp_localize_script( 'clavyz-easy-mobile-menu-public', 'ClavyzEasyMobileMenuI18n', array(
        'openMenu'    => __( 'Open menu', 'clavyz-easy-mobile-menu-lite' ),
        'closeMenu'   => __( 'Close menu', 'clavyz-easy-mobile-menu-lite' ),
        'submenu'     => __( 'Submenu', 'clavyz-easy-mobile-menu-lite' ),
        'openSubmenu' => __( 'Open submenu', 'clavyz-easy-mobile-menu-lite' ),
        'back'        => __( 'Back', 'clavyz-easy-mobile-menu-lite' ),
    ) );
}

function clavyz_easy_mobile_menu_render( array $settings, bool $editor = false, string $placement_id = '' ): string {
    if ( wp_installing() ) {
        return '';
    }
        require_once CLAVYZ_EASY_MOBILE_MENU_PATH . 'includes/class-clavyz-easy-mobile-menu-lite-renderer.php';
        $renderer = new Clavyz_Easy_Mobile_Menu_Lite_Renderer();
    ob_start();
    $renderer->render( $settings, $editor, $placement_id );
    return ob_get_clean();
}

function clavyz_easy_mobile_menu_placement( bool $editor = false, string $placement_id = '' ): string {
    $settings = clavyz_easy_mobile_menu_settings();
    return clavyz_easy_mobile_menu_render( $settings, $editor, $placement_id );
}

add_action( 'wp_enqueue_scripts', static function () {
    if ( ! empty( clavyz_easy_mobile_menu_settings()['menu_id'] ) ) {
        clavyz_easy_mobile_menu_enqueue_frontend();
        clavyz_easy_mobile_menu_enqueue_native_navigation();
    }
} );

function clavyz_easy_mobile_menu_enqueue_native_navigation(): void {
    wp_enqueue_script( 'clavyz-easy-mobile-menu-native-navigation', CLAVYZ_EASY_MOBILE_MENU_URL . 'assets/js/native-navigation.js', array( 'clavyz-easy-mobile-menu-public' ), CLAVYZ_EASY_MOBILE_MENU_VERSION . '.siteheader.5', true );
    wp_add_inline_style( 'clavyz-easy-mobile-menu-public', '
        .wp-block-navigation__responsive-container-open[data-vmm-native-replaced],
        .elementor-widget-nav-menu .elementor-menu-toggle[data-vmm-native-replaced],
        .elementor-widget-nav-menu:has(.elementor-menu-toggle[data-vmm-native-replaced]) .elementor-nav-menu--dropdown,
        .wp-block-navigation:has(.wp-block-navigation__responsive-container-open[data-vmm-native-replaced]) .wp-block-navigation__responsive-container {
            display: none !important;
        }
    ' );
}

add_action( 'wp_footer', static function () {
    if ( wp_installing() ) {
        return;
    }
    if ( class_exists( '\\Elementor\\Plugin' ) && isset( \Elementor\Plugin::$instance->preview ) && \Elementor\Plugin::$instance->preview->is_preview_mode() ) {
        return;
    }
    $menu = clavyz_easy_mobile_menu_render( clavyz_easy_mobile_menu_settings() );
    if ( '' !== $menu ) {
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The renderer escapes text and attributes.
        echo '<template id="vmm-native-navigation-template">' . $menu . '</template>';
    }
}, 5 );

add_action( 'init', static function () {
    $clavyz_shortcode = static function () {
        return clavyz_easy_mobile_menu_placement();
    };
    add_shortcode( 'clavyz_easy_mobile_menu', $clavyz_shortcode );
    add_shortcode( 'vizy_mobile_menu', $clavyz_shortcode ); // Existing content remains valid.
    wp_register_script(
        'clavyz-easy-mobile-menu-block',
        CLAVYZ_EASY_MOBILE_MENU_URL . 'assets/js/placement-block.js',
        array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-i18n' ),
        CLAVYZ_EASY_MOBILE_MENU_VERSION,
        true
    );
    wp_set_script_translations(
        'clavyz-easy-mobile-menu-block',
        'clavyz-easy-mobile-menu-lite',
        CLAVYZ_EASY_MOBILE_MENU_PATH . 'languages'
    );
    register_block_type( 'clavyz/mobile-menu', array(
        'api_version'           => 3,
        'editor_script_handles' => array( 'clavyz-easy-mobile-menu-block' ),
        'render_callback'       => static function () {
            return clavyz_easy_mobile_menu_placement();
        },
    ) );
    register_block_type( 'vizy/mobile-menu', array(
        'api_version'           => 3,
        'editor_script_handles' => array( 'clavyz-easy-mobile-menu-block' ),
        'render_callback'       => static function () {
            return clavyz_easy_mobile_menu_placement();
        },
    ) );
} );

add_action( 'elementor/elements/categories_registered', static function ( $manager ) {
    if ( ! isset( $manager->get_categories()['clavyz'] ) ) {
        $manager->add_category( 'clavyz', array( 'title' => 'Clavyz', 'icon' => 'eicon-menu-bar' ) );
    }
} );

add_action( 'elementor/widgets/register', static function ( $manager ) {
    require_once CLAVYZ_EASY_MOBILE_MENU_PATH . 'includes/class-clavyz-easy-mobile-menu-placement-widget.php';
    $manager->register( new Clavyz_Easy_Mobile_Menu_Placement_Widget() );
    $manager->register( new Clavyz_Easy_Mobile_Menu_Legacy_Widget() );
} );

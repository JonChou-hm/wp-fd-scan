<?php
defined( 'ABSPATH' ) || exit;

function clavyz_easy_mobile_menu_admin_title(): string {
    return 'Clavyz Easy Mobile Menu Lite';
}

add_action( 'admin_menu', static function () {
    add_menu_page( clavyz_easy_mobile_menu_admin_title(), clavyz_easy_mobile_menu_admin_title(), 'manage_options', 'clavyz-easy-mobile-menu', 'clavyz_easy_mobile_menu_admin_page', CLAVYZ_EASY_MOBILE_MENU_URL . 'assets/images/clavyz-menu-icon.png', 58 );
} );

add_action( 'admin_enqueue_scripts', static function ( $page ) {
    if ( 'toplevel_page_clavyz-easy-mobile-menu' !== $page ) {
        return;
    }
    wp_enqueue_style( 'clavyz-easy-mobile-menu-admin', CLAVYZ_EASY_MOBILE_MENU_URL . 'assets/css/admin.css', array(), CLAVYZ_EASY_MOBILE_MENU_VERSION . '.promo.2' );
} );

add_filter( 'plugin_action_links_' . CLAVYZ_EASY_MOBILE_MENU_BASENAME, static function ( $links ) {
    array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=clavyz-easy-mobile-menu' ) ) . '">' . esc_html__( 'Overview', 'clavyz-easy-mobile-menu-lite' ) . '</a>' );
    return $links;
} );

function clavyz_easy_mobile_menu_admin_page(): void {
    if ( ! current_user_can( 'manage_options' ) ) {
        return;
    }
    ?>
    <div class="wrap vmm-admin">
        <header class="vmm-admin-hero">
            <div class="vmm-admin-heading">
                <img class="vmm-admin-brand-logo" src="<?php echo esc_url( CLAVYZ_EASY_MOBILE_MENU_URL . 'assets/images/clavyz-logo.png' ); ?>" width="56" height="56" alt="" aria-hidden="true">
                <div>
                <h1><?php echo esc_html( clavyz_easy_mobile_menu_admin_title() ); ?></h1>
                <p><?php esc_html_e( 'Mobile navigation for WordPress.', 'clavyz-easy-mobile-menu-lite' ); ?></p>
                </div>
            </div>
            <div class="vmm-admin-header-actions">
                <a class="button vmm-admin-support-link" href="<?php echo esc_url( 'https://vigitals.de/kontakt/' ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Support', 'clavyz-easy-mobile-menu-lite' ); ?></a>
                <a class="button vmm-admin-get-pro" href="<?php echo esc_url( 'https://vigitals.de/produkt/clavyz-easy-mobile-menue-pro/' ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Pro holen', 'clavyz-easy-mobile-menu-lite' ); ?></a>
            </div>
            <div class="vmm-admin-version"><span><?php esc_html_e( 'Version', 'clavyz-easy-mobile-menu-lite' ); ?></span><strong><?php echo esc_html( CLAVYZ_EASY_MOBILE_MENU_VERSION ); ?></strong></div>
        </header>
        <hr class="wp-header-end">
        <?php clavyz_easy_mobile_menu_render_setup(); ?>
    </div>
    <?php
}

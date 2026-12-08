<?php

/**
 * Admin page registration, submenu, and setup-wizard redirects
 *
 * @package Fluentor
 */
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
// phpcs:disable WordPress.Security.NonceVerification.Recommended -- All superglobal reads in this file are read-only request-parameter access (display/routing) with no state change; nonce verification does not apply.
/**
 * Render admin notices.
 *
 * @param array $messages Messages to display.
 * @return void
 */
function fluentor_render_admin_notices(  array $messages  ) {
    if ( empty( $messages ) ) {
        return;
    }
    foreach ( $messages as $message ) {
        ?>
        <div class="notice notice-<?php 
        echo esc_attr( ( isset( $message['type'] ) ? $message['type'] : 'info' ) );
        ?> is-dismissible" style="margin-bottom: 15px;">
            <p><?php 
        echo wp_kses_post( ( isset( $message['text'] ) ? $message['text'] : '' ) );
        ?></p>
        </div>
    <?php 
    }
}

/**
 * Whether the current admin screen belongs to Fluentor.
 *
 * @return bool
 */
function fluentor_is_fluentor_admin_screen() {
    $screen = ( function_exists( 'get_current_screen' ) ? get_current_screen() : null );
    if ( !$screen instanceof WP_Screen ) {
        return false;
    }
    return strpos( (string) $screen->id, 'fluentor' ) !== false;
}

/**
 * Explain the automatic URL-routing change once, on a single-language site.
 *
 * Routing mode 'auto' stops rewriting URLs when only one language is enabled.
 * That is a behaviour change for sites updating from an earlier version, so it is
 * called out once with a link to the setting and a dismiss link.
 *
 * @return void
 */
function fluentor_maybe_render_language_routing_notice() {
    if ( !current_user_can( 'manage_options' ) || !fluentor_is_fluentor_admin_screen() ) {
        return;
    }
    if ( get_user_meta( get_current_user_id(), 'fluentor_routing_notice_dismissed', true ) ) {
        return;
    }
    if ( !function_exists( 'fluentor_get_translation_tools_only_mode' ) || fluentor_get_translation_tools_only_mode() !== 'auto' ) {
        return;
    }
    if ( !function_exists( 'fluentor_get_languages' ) || count( fluentor_get_languages() ) >= 2 ) {
        return;
    }
    $fluentor_settings_slug = ( function_exists( 'fluentor_get_multilingual_settings_page_slug' ) ? fluentor_get_multilingual_settings_page_slug() : 'fluentor-multilingual-settings' );
    $fluentor_settings_url = add_query_arg( 'page', $fluentor_settings_slug, admin_url( 'admin.php' ) );
    $fluentor_dashboard_slug = ( function_exists( 'fluentor_get_dashboard_page_slug' ) ? fluentor_get_dashboard_page_slug() : 'fluentor' );
    $fluentor_dismiss_url = wp_nonce_url( add_query_arg( 'fluentor_dismiss_routing_notice', '1', admin_url( 'admin.php?page=' . $fluentor_dashboard_slug ) ), 'fluentor_dismiss_routing_notice' );
    ?>
    <div class="notice notice-info">
        <p>
            <?php 
    esc_html_e( 'Fluentor is not rewriting your site URLs because only one language is active. Translation Files, language entries and AI translation keep working exactly as before.', 'fluentor' );
    ?>
            <a href="<?php 
    echo esc_url( $fluentor_settings_url );
    ?>"><?php 
    esc_html_e( 'Review language routing', 'fluentor' );
    ?></a>
            <a href="<?php 
    echo esc_url( $fluentor_dismiss_url );
    ?>" style="margin-left:8px;"><?php 
    esc_html_e( 'Dismiss', 'fluentor' );
    ?></a>
        </p>
    </div>
<?php 
}

add_action( 'admin_notices', 'fluentor_maybe_render_language_routing_notice' );
/**
 * Persist dismissal of the language routing notice for the current admin.
 *
 * @return void
 */
function fluentor_handle_language_routing_notice_dismiss() {
    if ( !current_user_can( 'manage_options' ) || !isset( $_GET['fluentor_dismiss_routing_notice'] ) ) {
        return;
    }
    check_admin_referer( 'fluentor_dismiss_routing_notice' );
    update_user_meta( get_current_user_id(), 'fluentor_routing_notice_dismissed', 1 );
    $fluentor_redirect = ( wp_get_referer() ? wp_get_referer() : admin_url( 'admin.php' ) );
    wp_safe_redirect( remove_query_arg( ['fluentor_dismiss_routing_notice', '_wpnonce'], $fluentor_redirect ) );
    exit;
}

add_action( 'admin_init', 'fluentor_handle_language_routing_notice_dismiss' );
/**
 * Register translation submenus.
 *
 * @return void
 */
function fluentor_register_translation_admin_pages() {
    $parent_slug = ( function_exists( 'fluentor_get_admin_parent_slug' ) ? fluentor_get_admin_parent_slug() : 'fluentor' );
    $dashboard_page_slug = ( function_exists( 'fluentor_get_dashboard_page_slug' ) ? fluentor_get_dashboard_page_slug() : 'fluentor' );
    $translation_page_slug = ( function_exists( 'fluentor_get_translation_page_slug' ) ? fluentor_get_translation_page_slug() : 'fluentor-ai-translation' );
    $settings_page_slug = ( function_exists( 'fluentor_get_multilingual_settings_page_slug' ) ? fluentor_get_multilingual_settings_page_slug() : 'fluentor-multilingual-settings' );
    $bridge_page_slug = ( function_exists( 'fluentor_get_polylang_bridge_page_slug' ) ? fluentor_get_polylang_bridge_page_slug() : 'fluentor-polylang-bridge' );
    if ( function_exists( 'fluentor_is_fluentor_plugin' ) && fluentor_is_fluentor_plugin() ) {
        // The official Fluentor logo (PNG) as the sidebar icon. WP core does
        // NOT scale URL-based <img> menu icons, so assets/css/admin-menu-icon.css
        // constrains it to the standard 20x20 menu-icon size (served from the
        // 256px source so it stays as sharp as possible on retina).
        add_menu_page(
            __( 'Fluentor', 'fluentor' ),
            __( 'Fluentor', 'fluentor' ),
            'manage_options',
            $dashboard_page_slug,
            'fluentor_render_dashboard_page',
            FLUENTOR_PLUGIN_URL . 'assets/img/fluentor-menu.png',
            80
        );
        // The top-level page auto-generates a submenu entry labelled "Fluentor";
        // re-register it as "Dashboard" so the menu reads Fluentor > Dashboard.
        add_submenu_page(
            $parent_slug,
            __( 'Dashboard', 'fluentor' ),
            __( 'Dashboard', 'fluentor' ),
            'manage_options',
            $dashboard_page_slug,
            'fluentor_render_dashboard_page'
        );
    }
    add_submenu_page(
        $parent_slug,
        __( 'Multilingual Setup Wizard', 'fluentor' ),
        __( 'Multilingual Setup Wizard', 'fluentor' ),
        'manage_options',
        'fluentor-setup-wizard',
        'fluentor_render_setup_wizard_page'
    );
    add_submenu_page(
        $parent_slug,
        __( 'Multilingual Settings', 'fluentor' ),
        __( 'Multilingual Settings', 'fluentor' ),
        'manage_options',
        $settings_page_slug,
        'fluentor_render_multilingual_settings_page'
    );
    if ( function_exists( 'fluentor_is_polylang_available' ) && fluentor_is_polylang_available() ) {
        add_submenu_page(
            $parent_slug,
            __( 'Polylang Bridge', 'fluentor' ),
            __( 'Polylang Bridge', 'fluentor' ),
            'manage_options',
            $bridge_page_slug,
            'fluentor_render_polylang_bridge_page'
        );
    }
}

add_action( 'admin_menu', 'fluentor_register_translation_admin_pages' );
/**
 * Append an external "Upgrade to Pro" link at the bottom of the Fluentor menu.
 *
 * The same pattern other wp.org plugins use (e.g. Code Snippets): a plain
 * external link in the plugin's own submenu — never a gate, and never shown on
 * paid installs. The green styling is applied conditionally (see
 * fluentor_maybe_enqueue_pro_upgrade_menu_style()), so no real menu item is
 * ever recolored when the link is absent.
 *
 * @return void
 */
function fluentor_add_pro_upgrade_submenu_item() {
    if ( !function_exists( 'fluentor_freemius_is_not_paying' ) || !fluentor_freemius_is_not_paying() ) {
        return;
    }
    $fluentor_upgrade_url = fluentor_freemius_upgrade_url();
    if ( $fluentor_upgrade_url === '' ) {
        return;
    }
    $parent_slug = ( function_exists( 'fluentor_get_admin_parent_slug' ) ? fluentor_get_admin_parent_slug() : 'fluentor' );
    global $submenu;
    if ( !isset( $submenu[$parent_slug] ) || !is_array( $submenu[$parent_slug] ) ) {
        return;
    }
    $submenu[$parent_slug][] = [__( 'Upgrade to Pro', 'fluentor' ), 'manage_options', $fluentor_upgrade_url];
}

add_action( 'admin_menu', 'fluentor_add_pro_upgrade_submenu_item', 1000 );
/**
 * Paint the Fluentor "Upgrade to Pro" submenu link green.
 *
 * The rule is only attached when the link was actually appended (same
 * conditions as fluentor_add_pro_upgrade_submenu_item()), so on paid installs
 * — where the item does not exist — no other Fluentor menu item is affected.
 *
 * @return void
 */
function fluentor_maybe_enqueue_pro_upgrade_menu_style() {
    if ( !is_admin() ) {
        return;
    }
    if ( !function_exists( 'fluentor_freemius_is_not_paying' ) || !fluentor_freemius_is_not_paying() ) {
        return;
    }
    if ( fluentor_freemius_upgrade_url() === '' ) {
        return;
    }
    $parent_slug = ( function_exists( 'fluentor_get_admin_parent_slug' ) ? fluentor_get_admin_parent_slug() : 'fluentor' );
    $menu_id = 'toplevel_page_' . sanitize_key( $parent_slug );
    $fluentor_css = '#adminmenu li#' . $menu_id . ' .wp-submenu li:last-child a{background:#00a32a;color:#fff;font-weight:600;}' . '#adminmenu li#' . $menu_id . ' .wp-submenu li:last-child a:hover,' . '#adminmenu li#' . $menu_id . ' .wp-submenu li:last-child a:focus{background:#007017;color:#fff;}';
    wp_add_inline_style( 'fluentor-admin-menu-icon', $fluentor_css );
}

add_action( 'admin_enqueue_scripts', 'fluentor_maybe_enqueue_pro_upgrade_menu_style', 20 );
/**
 * Hide the setup wizard submenu except while it is being viewed.
 *
 * @return void
 */
function fluentor_maybe_hide_setup_wizard_submenu() {
    $page = ( isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '' );
    if ( $page === 'fluentor-setup-wizard' ) {
        return;
    }
    $parent_slug = ( function_exists( 'fluentor_get_admin_parent_slug' ) ? fluentor_get_admin_parent_slug() : 'fluentor' );
    remove_submenu_page( $parent_slug, 'fluentor-setup-wizard' );
}

add_action( 'admin_menu', 'fluentor_maybe_hide_setup_wizard_submenu', 999 );
/**
 * Provide an explicit admin title for hidden translation admin pages.
 *
 * Hidden submenu pages do not always resolve a page title through core menu
 * lookups, which can leave `$title` as null on newer PHP versions.
 *
 * @param string $admin_title Full admin title.
 * @param string $title Current page title.
 * @return string
 */
function fluentor_filter_hidden_translation_admin_title(  $admin_title, $title  ) {
    if ( !is_admin() ) {
        return $admin_title;
    }
    $page = ( isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '' );
    if ( $page !== 'fluentor-setup-wizard' ) {
        return $admin_title;
    }
    $page_title = __( 'Multilingual Setup Wizard', 'fluentor' );
    $site_name = get_bloginfo( 'name', 'display' );
    if ( $site_name === '' ) {
        return $page_title;
    }
    return sprintf( '%1$s ‹ %2$s — WordPress', $page_title, $site_name );
}

add_filter(
    'admin_title',
    'fluentor_filter_hidden_translation_admin_title',
    10,
    2
);
/**
 * Redirect first-time users into the setup wizard.
 *
 * @return void
 */
function fluentor_maybe_redirect_to_setup_wizard() {
    if ( !is_admin() || !current_user_can( 'manage_options' ) || wp_doing_ajax() ) {
        return;
    }
    // Yield to the Freemius connection (consent) flow in Pro builds: never
    // auto-route to the setup wizard while the SDK still needs opt-in consent
    // ("Allow & Continue" on fresh installs) or is awaiting email confirmation
    // (an existing email). The SDK owns that flow — it redirects to its own
    // connect screen and shows the consent UI; hijacking it here would silently
    // skip the required step. The SDK-free WordPress.org build has no SDK, so
    // the bridge reports false and the wizard redirect proceeds as before.
    if ( fluentor_freemius_is_activation_mode() || fluentor_freemius_is_pending_activation() ) {
        return;
    }
    // Durable marker: the wizard was finished/skipped (or the settings were
    // saved) at some point, so never force it again — including after a
    // Free → Pro upgrade that re-seeds a wiped configuration. The wizard stays
    // reachable from the Fluentor menu for anyone who wants to run it again.
    if ( get_option( FLUENTOR_SETUP_WIZARD_COMPLETED_OPTION, false ) ) {
        delete_option( 'fluentor_show_setup_wizard' );
        return;
    }
    if ( !get_option( 'fluentor_show_setup_wizard' ) ) {
        return;
    }
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Capability-gated (manage_options) redirect helper; clearing the one-time setup-wizard flag is non-sensitive and runs on ordinary admin navigation.
    $page = ( isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '' );
    $settings_page_slug = ( function_exists( 'fluentor_get_multilingual_settings_page_slug' ) ? fluentor_get_multilingual_settings_page_slug() : 'fluentor-multilingual-settings' );
    $bridge_page_slug = ( function_exists( 'fluentor_get_polylang_bridge_page_slug' ) ? fluentor_get_polylang_bridge_page_slug() : 'fluentor-polylang-bridge' );
    if ( function_exists( 'fluentor_is_polylang_available' ) && fluentor_is_polylang_available() ) {
        if ( $page === $bridge_page_slug ) {
            return;
        }
        delete_option( 'fluentor_show_setup_wizard' );
        wp_safe_redirect( admin_url( 'admin.php?page=' . $bridge_page_slug ) );
        exit;
    }
    if ( in_array( $page, ['fluentor-setup-wizard', $settings_page_slug], true ) ) {
        return;
    }
    delete_option( 'fluentor_show_setup_wizard' );
    wp_safe_redirect( admin_url( 'admin.php?page=fluentor-setup-wizard' ) );
    exit;
}

add_action( 'admin_init', 'fluentor_maybe_redirect_to_setup_wizard' );
// phpcs:enable WordPress.Security.NonceVerification.Recommended
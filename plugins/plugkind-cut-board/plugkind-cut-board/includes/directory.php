<?php
if ( ! defined( 'ABSPATH' ) ) exit;

function pkcut_date( $value ) {
    if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/D', $value, $parts ) ) return '';
    return checkdate( (int) $parts[2], (int) $parts[3], (int) $parts[1] ) ? $value : '';
}

function pkcut_google_settings() {
    $credentials = pkcut_google_cfg();
    echo '<details class="gdk-admin-card"><summary>' . esc_html__( 'Optional Google sign-in', 'plugkind-cut-board' ) . '</summary>';
    echo '<p>' . esc_html__( 'Google receives a sign-in request only when a visitor chooses Google. Configure this redirect URI in your Google OAuth client.', 'plugkind-cut-board' ) . ' <code>' . esc_html( pkcut_google_redirect() ) . '</code></p>';
    echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="pkcut_google_settings">';
    wp_nonce_field( 'pkcut_google_settings' );
    echo '<p><label><input type="checkbox" name="enabled" value="1" ' . checked( (bool) get_option( 'pkcut_google_optin' ), true, false ) . '> ' . esc_html__( 'Enable Google sign-in', 'plugkind-cut-board' ) . '</label></p>';
    echo '<p><label>Client ID <input name="client_id" value="' . esc_attr( $credentials['client_id'] ) . '"></label></p>';
    echo '<p><label>Client secret <input type="password" name="client_secret" autocomplete="new-password"></label> ' . esc_html__( 'Leave blank to keep the saved secret.', 'plugkind-cut-board' ) . '</p>';
    submit_button();
    echo '</form></details>';
}

add_action( 'admin_post_pkcut_google_settings', function () {
    if ( ! current_user_can( 'manage_options' ) ) wp_die( esc_html__( 'Administrator permission required.', 'plugkind-cut-board' ) );
    check_admin_referer( 'pkcut_google_settings' );
    $old = pkcut_google_cfg();
    $id = sanitize_text_field( wp_unslash( $_POST['client_id'] ?? '' ) );
    $secret = sanitize_text_field( wp_unslash( $_POST['client_secret'] ?? '' ) );
    if ( '' === $secret && $id === $old['client_id'] ) $secret = $old['client_secret'];
    $enabled = isset( $_POST['enabled'] );
    if ( $enabled && ( '' === $secret || '' === $id ) ) wp_die( esc_html__( 'Enter a client ID and secret to enable Google sign-in.', 'plugkind-cut-board' ) );
    update_option( 'pkcut_google_credentials', array( 'client_id' => $id, 'client_secret' => $secret ), false );
    update_option( 'pkcut_google_optin', $enabled, false );
    wp_safe_redirect( admin_url( 'admin.php?page=pkcut-kesim-panosu&tab=ekayarlar' ) );
    exit;
} );

add_action( 'woocommerce_login_form_end', function () {
    if ( ! get_option( 'pkcut_google_optin' ) ) return;
    echo '<p><a class="button" href="' . esc_url( add_query_arg( 'pkcut_google_start', '1', home_url( '/' ) ) ) . '">' . esc_html__( 'Sign in with Google', 'plugkind-cut-board' ) . '</a></p>';
} );

function pkcut_upgrade_options() {
    if ( get_option( 'pkcut_schema_version' ) === '1' ) return;
    $options = array(
        'gdk_biten_gun' => 'pkcut_biten_gun',
        'gdk_cut_color_pairs' => 'pkcut_cut_color_pairs',
        'gdk_cut_flow' => 'pkcut_cut_flow',
        'gdk_cut_manual_delivery' => 'pkcut_cut_manual_delivery',
        'gdk_cut_shipments' => 'pkcut_cut_shipments',
        'gdk_cut_workflow' => 'pkcut_cut_workflow',
        'gdk_cut_workflow_required' => 'pkcut_cut_workflow_required',
        'gdk_cut_workflow_steps' => 'pkcut_cut_workflow_steps',
        'gdk_kesim_adetler' => 'pkcut_kesim_adetler',
        'gdk_kesim_eslesme' => 'pkcut_kesim_eslesme',
        'gdk_kesim_hazir' => 'pkcut_kesim_hazir',
        'gdk_kesim_kayit_olcu' => 'pkcut_kesim_kayit_olcu',
        'gdk_kesim_kesildi' => 'pkcut_kesim_kesildi',
        'gdk_kesim_manuel' => 'pkcut_kesim_manuel',
        'gdk_kesim_ozel' => 'pkcut_kesim_ozel',
        'gdk_kesim_parcalar' => 'pkcut_kesim_parcalar',
        'gdk_kesim_ty' => 'pkcut_kesim_ty',
        'gdk_kesim_ty_hata' => 'pkcut_kesim_ty_hata',
        'gdk_kesim_uretim' => 'pkcut_kesim_uretim',
        'gdkn_log' => 'pkcut_notify_log',
        'gdkn_opts' => 'pkcut_notify_opts',
        'gdkn_seen' => 'pkcut_notify_seen',
        'kup_dil' => 'pkcut_ui_dil',
    );
    foreach ( $options as $old => $new ) {
        $value = get_option( $old, null );
        if ( null !== $value ) add_option( $new, $value, '', false );
    }
    update_option( 'pkcut_schema_version', '1', false );
}
add_action( 'plugins_loaded', 'pkcut_upgrade_options' );

// Preserve bookmarks and board links in notifications sent by earlier releases.
add_action( 'admin_init', function () {
    if ( 'GET' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || 'admin.php' !== ( $GLOBALS['pagenow'] ?? '' ) ) return;
    $page = sanitize_key( wp_unslash( $_GET['page'] ?? '' ) );
    $legacy_pages = array(
        'gdk-kesim-panosu' => 'pkcut-kesim-panosu',
        'gdk-akis' => 'pkcut-akis',
        'gdk-bildirim' => 'pkcut-bildirim',
    );
    if ( ! isset( $legacy_pages[ $page ] ) ) return;
    $args = array( 'page' => $legacy_pages[ $page ] );
    if ( isset( $_GET['tab'] ) ) $args['tab'] = sanitize_key( wp_unslash( $_GET['tab'] ) );
    wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php' ) ) );
    exit;
} );

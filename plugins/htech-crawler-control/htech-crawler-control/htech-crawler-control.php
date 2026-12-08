<?php
/**
 * Plugin Name: HTech Crawler Control
 * Plugin URI: https://www.htech-solutions.com/wordpress-plugins.html
 * Description: Manage crawler directives in the WordPress virtual robots.txt file.
 * Version: 1.0.0
 * Requires at least: 6.4
 * Requires PHP: 7.4
 * Author: HTech Solutions
 * Author URI: https://www.htech-solutions.com/
 * License: GPL-2.0-or-later
 * Text Domain: htech-crawler-control
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

function htech_cc_agents() {
    return array( 'GPTBot', 'OAI-SearchBot', 'ChatGPT-User', 'ClaudeBot', 'Claude-SearchBot', 'Claude-User', 'Google-Extended', 'PerplexityBot', 'Applebot-Extended', 'CCBot', 'Bytespider', 'Meta-ExternalAgent' );
}
function htech_cc_sanitize( $input ) {
    $result = array();
    foreach ( htech_cc_agents() as $agent ) {
        $value = is_array( $input ) && isset( $input[ $agent ] ) ? $input[ $agent ] : 'default';
        $result[ $agent ] = in_array( $value, array( 'allow', 'block' ), true ) ? $value : 'default';
    }
    return $result;
}
function htech_cc_rules( $output, $public ) {
    if ( ! $public ) { return $output; }
    $settings = htech_cc_sanitize( get_option( 'htech_cc_settings', array() ) );
    foreach ( $settings as $agent => $value ) {
        if ( 'default' === $value ) { continue; }
        // Do not override existing explicit crawler groups, including groups supplied by SEO plugins.
        if ( preg_match( '/^\s*User-agent\s*:\s*' . preg_quote( $agent, '/' ) . '\s*(?:#.*)?$/mi', $output ) ) { continue; }
        $output = rtrim( $output ) . "\n\nUser-agent: " . $agent . "\n" . ( 'block' === $value ? 'Disallow: /' : "Allow: /\nDisallow: /wp-admin/\nAllow: /wp-admin/admin-ajax.php" ) . "\n";
    }
    return $output;
}
add_filter( 'robots_txt', 'htech_cc_rules', 99, 2 );
function htech_cc_register() {
    register_setting( 'htech_cc', 'htech_cc_settings', array( 'type' => 'array', 'sanitize_callback' => 'htech_cc_sanitize', 'default' => array() ) );
}
add_action( 'admin_init', 'htech_cc_register' );
function htech_cc_menu() {
    add_options_page( __( 'HTech Crawler Control', 'htech-crawler-control' ), __( 'Crawler Control', 'htech-crawler-control' ), 'manage_options', 'htech-crawler-control', 'htech_cc_page' );
}
add_action( 'admin_menu', 'htech_cc_menu' );
function htech_cc_preview() {
    ob_start();
    do_robots();
    return (string) ob_get_clean();
}
function htech_cc_page() {
    if ( ! current_user_can( 'manage_options' ) ) { return; }
    $settings = htech_cc_sanitize( get_option( 'htech_cc_settings', array() ) );
    ?>
    <div class="wrap">
    <h1><?php esc_html_e( 'HTech Crawler Control', 'htech-crawler-control' ); ?></h1>
    <p><?php esc_html_e( 'Robots.txt is voluntary, not access control. Existing explicit crawler rules take precedence. Allow creates a crawler-specific group and may bypass wildcard restrictions other than the WordPress admin restriction. Review the preview before use.', 'htech-crawler-control' ); ?></p>
    <?php if ( ! get_option( 'blog_public' ) ) : ?><p><?php esc_html_e( 'Search engine visibility is disabled. This plugin will not add crawler rules.', 'htech-crawler-control' ); ?></p><?php endif; ?>
    <?php if ( is_file( ABSPATH . 'robots.txt' ) ) : ?><div class="notice notice-warning"><p><?php esc_html_e( 'A physical robots.txt was found in the WordPress directory. It may override virtual rules.', 'htech-crawler-control' ); ?></p></div><?php endif; ?>
    <form method="post" action="options.php">
    <?php settings_fields( 'htech_cc' ); ?>
    <table class="form-table"><tbody>
    <?php foreach ( $settings as $agent => $value ) : ?>
    <tr><th scope="row"><label for="<?php echo esc_attr( 'htech-cc-' . $agent ); ?>"><?php echo esc_html( $agent ); ?></label></th><td>
    <select id="<?php echo esc_attr( 'htech-cc-' . $agent ); ?>" name="htech_cc_settings[<?php echo esc_attr( $agent ); ?>]">
    <option value="default" <?php selected( $value, 'default' ); ?>><?php esc_html_e( 'Default (unchanged)', 'htech-crawler-control' ); ?></option>
    <option value="allow" <?php selected( $value, 'allow' ); ?>><?php esc_html_e( 'Allow', 'htech-crawler-control' ); ?></option>
    <option value="block" <?php selected( $value, 'block' ); ?>><?php esc_html_e( 'Block', 'htech-crawler-control' ); ?></option>
    </select></td></tr>
    <?php endforeach; ?></tbody></table>
    <?php submit_button(); ?></form>
    <h2><?php esc_html_e( 'Virtual robots.txt preview (saved settings)', 'htech-crawler-control' ); ?></h2>
    <textarea readonly rows="18" class="large-text code" aria-label="<?php esc_attr_e( 'Robots.txt preview', 'htech-crawler-control' ); ?>"><?php echo esc_textarea( htech_cc_preview() ); ?></textarea>
    <p><a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=htech_cc_download' ), 'htech_cc_download' ) ); ?>" class="button"><?php esc_html_e( 'Download robots.txt', 'htech-crawler-control' ); ?></a> <a href="<?php echo esc_url( home_url( '/robots.txt' ) ); ?>"><?php esc_html_e( 'View public robots.txt', 'htech-crawler-control' ); ?></a></p>
    <p><a href="https://www.htech-solutions.com/wordpress-plugins.html"><?php esc_html_e( 'HTech WordPress Plugins', 'htech-crawler-control' ); ?></a></p>
    </div>
    <?php
}
function htech_cc_download() {
    if ( ! current_user_can( 'manage_options' ) ) { wp_die( esc_html__( 'Access denied.', 'htech-crawler-control' ) ); }
    check_admin_referer( 'htech_cc_download' );
    $output = htech_cc_preview();
    nocache_headers();
    header( 'Content-Type: text/plain; charset=UTF-8' );
    header( 'X-Content-Type-Options: nosniff' );
    header( 'Content-Disposition: attachment; filename="robots.txt"' );
    // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Plain-text attachment; HTML escaping would corrupt robots.txt directives.
    echo $output;
    exit;
}
add_action( 'admin_post_htech_cc_download', 'htech_cc_download' );

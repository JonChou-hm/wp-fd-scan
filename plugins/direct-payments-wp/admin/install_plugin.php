<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * AJAX handler for installing plugin (secure)
 *
 * Expects POST:
 *  - nonce (checked via check_ajax_referer('woodp_nonce', 'nonce'))
 *  - url   (string)  -> plugin zip URL (must be downloads.wordpress.org)
 *  - slug  (string)  -> plugin slug (eg. classic-editor)
 *  - path  (string)  -> expected plugin folder/file path (eg. classic-editor/classic-editor.php)
 *
 * Returns JSON success with ['plugin_path' => $plugin_path] or wp_send_json_error( $msg ).
 */
add_action( 'wp_ajax_digages_dp_woodp_install_plugin', 'digages_dp_woodp_install_plugin' );

function digages_dp_woodp_install_plugin() {
    // Nonce check (die with -1 on failure by default; but we'll rely on check_ajax_referer which returns -1)
    check_ajax_referer( 'woodp_nonce', 'nonce' );

    // Capability check
    if ( ! current_user_can( 'install_plugins' ) ) {
        wp_send_json_error( __( 'Insufficient permissions',  'direct-payments-wp' ) );
    }

    // Pull inputs (unslash then sanitize)
    $plugin_url  = isset( $_POST['url'] )  ? esc_url_raw( wp_unslash( $_POST['url'] ) ) : '';
    $plugin_slug = isset( $_POST['slug'] ) ? sanitize_text_field( wp_unslash( $_POST['slug'] ) ) : '';
    $plugin_path = isset( $_POST['path'] ) ? sanitize_text_field( wp_unslash( $_POST['path'] ) ) : '';

    // Basic presence checks
    if ( empty( $plugin_url ) || empty( $plugin_slug ) || empty( $plugin_path ) ) {
        wp_send_json_error( __( 'Invalid plugin data',  'direct-payments-wp' ) );
    }

    // Validate plugin slug and path (no traversal, only allowed chars)
    if ( ! preg_match( '#^[a-z0-9\-_/\.]+$#i', $plugin_slug ) ) {
        wp_send_json_error( __( 'Invalid plugin slug',  'direct-payments-wp' ) );
    }
    if ( ! preg_match( '#^[a-z0-9\-_/\.]+$#i', $plugin_path ) ) {
        wp_send_json_error( __( 'Invalid plugin path',  'direct-payments-wp' ) );
    }

    // Parse and validate URL
    $parsed = wp_parse_url( $plugin_url );
    if ( empty( $parsed ) || empty( $parsed['host'] ) || empty( $parsed['path'] ) ) {
        wp_send_json_error( __( 'Invalid plugin URL',  'direct-payments-wp' ) );
    }

    // Only allow trusted host(s) — WordPress.org downloads host
    $allowed_hosts = array( 'downloads.wordpress.org' );
    if ( ! in_array( strtolower( $parsed['host'] ), $allowed_hosts, true ) ) {
        wp_send_json_error( __( 'Plugin source not allowed. Only downloads.wordpress.org is permitted.',  'direct-payments-wp' ) );
    }

    // Ensure it looks like a zip
    if ( ! preg_match( '#\.zip$#i', $parsed['path'] ) ) {
        wp_send_json_error( __( 'Plugin URL must point to a .zip file',  'direct-payments-wp' ) );
    }

    // Required admin files for upgrader
    if ( ! function_exists( 'plugins_api' ) ) {
        require_once ABSPATH . 'wp-admin/includes/plugin-install.php';
    }
    require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
    require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader-skin.php';

    // Quiet_Skin definition (keeps output silent)
    if ( ! class_exists( 'Quiet_Skin' ) ) {
        class Quiet_Skin extends WP_Upgrader_Skin {
            public function feedback( $string, ...$args ) {}
            public function header() {}
            public function footer() {}
        }
    }

    // Perform the install
    $upgrader = new Plugin_Upgrader( new Quiet_Skin() );

    // At this point we pass only a trusted URL (from downloads.wordpress.org) to the installer.
    $result = $upgrader->install( $plugin_url );

    if ( is_wp_error( $result ) ) {
        wp_send_json_error( $result->get_error_message() );
    }

    // Clear the plugin cache so WP recognizes the newly-installed plugin
    wp_cache_delete( 'plugins', 'plugins' );

    // Confirm installation by verifying the expected plugin path exists
    // Normalize expected path: plugin_path is typically something like "folder/file.php"
    $expected_plugin_file = WP_PLUGIN_DIR . '/' . ltrim( $plugin_path, '/\\' );

    if ( file_exists( $expected_plugin_file ) ) {
        // Success
        wp_send_json_success( array( 'plugin_path' => $plugin_path ) );
    } else {
        // Fallback: try to find plugin by slug inside plugins dir (best-effort)
        $found = false;
        $plugin_dir = WP_PLUGIN_DIR . '/' . trim( $plugin_slug, '/\\' );
        if ( is_dir( $plugin_dir ) ) {
            // try find any php file matching plugin_slug root file
            $possible_main = $plugin_dir . '/' . $plugin_slug . '.php';
            if ( file_exists( $possible_main ) ) {
                $found = true;
                $plugin_path = trim( $plugin_slug . '/' . $plugin_slug . '.php', '/\\' );
            } else {
                // attempt to find first php file in plugin dir
                $files = glob( $plugin_dir . '/*.php' );
                if ( ! empty( $files ) ) {
                    $found = true;
                    $first = basename( $files[0] );
                    $plugin_path = trim( $plugin_slug . '/' . $first, '/\\' );
                }
            }
        }

        if ( $found ) {
            wp_send_json_success( array( 'plugin_path' => $plugin_path ) );
        }

        // If nothing found — report an error
        wp_send_json_error( __( 'Plugin installed but expected path not found',  'direct-payments-wp' ) );
    }
}

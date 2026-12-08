<?php
/**
 * Plugin Name: XClick Live Chat
 * Description: Add the ChatX.click live chat widget to your site and reply from your ChatX.click dashboard.
 * Version: 1.0.4
 * Requires at least: 6.3
 * Requires PHP: 7.4
 * Author: ChatX.click
 * Author URI: https://chatx.click/
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: xclick-live-chat
 */

namespace ChatXClick\LiveChat;

defined( 'ABSPATH' ) || exit;

const VERSION        = '1.0.4';
const PAGE_SLUG      = 'xclick-live-chat';
const SETTINGS_GROUP = 'chatx_click';
const OPTION_NAME    = 'chatx_live_chat_settings';
const SCRIPT_BASE    = 'https://code.chatx.click/widget/';
const KEY_PATTERN    = '[a-zA-Z0-9_-]{1,128}';

add_action( 'admin_init', __NAMESPACE__ . '\\register_settings' );
add_action( 'admin_menu', __NAMESPACE__ . '\\add_menu' );
add_action( 'admin_enqueue_scripts', __NAMESPACE__ . '\\enqueue_admin_style' );
add_action( 'wp_enqueue_scripts', __NAMESPACE__ . '\\enqueue_widget' );
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), __NAMESPACE__ . '\\add_settings_link' );

function register_settings() {
    register_setting(
        SETTINGS_GROUP,
        OPTION_NAME,
        array(
            'type'              => 'array',
            'sanitize_callback' => __NAMESPACE__ . '\\sanitize_settings',
            'default'           => array(
                'widget'  => '',
                'enabled' => false,
            ),
        )
    );
}

function is_widget_key( $value ) {
    return is_string( $value ) && 1 === preg_match( '~\A' . KEY_PATTERN . '\z~', $value );
}

/**
 * Accept a public widget key, an official loader URL, or a copied script tag.
 * Persist only the key so the front end always loads the official HTTPS URL.
 */
function extract_widget_key( $input ) {
    $input = trim( $input );

    if ( is_widget_key( $input ) ) {
        return $input;
    }

    if ( '' === $input || strlen( $input ) > 4096 ) {
        return '';
    }

    if ( '<' === $input[0] ) {
        $tags = new \WP_HTML_Tag_Processor( $input );
        if ( ! $tags->next_tag( 'SCRIPT' ) ) {
            return '';
        }

        $input = $tags->get_attribute( 'src' );
        if ( ! is_string( $input ) || $tags->next_tag( 'SCRIPT' ) ) {
            return '';
        }
        $input = trim( $input );
    }

    $url_pattern = '~\A(?:https:)?//(?i:code\.chatx\.click)/widget/(' . KEY_PATTERN . ')\z~';
    return 1 === preg_match( $url_pattern, $input, $matches ) ? $matches[1] : '';
}

function get_widget_settings() {
    $saved = get_option( OPTION_NAME );
    $key   = is_array( $saved ) ? ( $saved['widget'] ?? '' ) : '';
    $key   = is_widget_key( $key ) ? $key : '';

    return array(
        'widget'  => $key,
        'enabled' => '' !== $key && ! empty( $saved['enabled'] ),
    );
}

function sanitize_settings( $input ) {
    if ( ! is_array( $input ) || ! isset( $input['widget'] ) || ! is_string( $input['widget'] ) ) {
        add_settings_error( OPTION_NAME, 'invalid_input', __( 'Enter a ChatX.click widget key or paste the installation code from your ChatX.click dashboard.', 'xclick-live-chat' ) );
        return get_widget_settings();
    }

    $widget  = trim( $input['widget'] );
    $key     = extract_widget_key( $widget );
    $enabled = in_array( $input['enabled'] ?? false, array( true, 1, '1' ), true );

    if ( '' !== $widget && '' === $key ) {
        add_settings_error( OPTION_NAME, 'invalid_widget', __( 'Use a ChatX.click widget key or an installation code pointing to code.chatx.click/widget/.', 'xclick-live-chat' ) );
        return get_widget_settings();
    }

    if ( $enabled && '' === $key ) {
        add_settings_error( OPTION_NAME, 'missing_widget', __( 'Enter a widget key or installation code before enabling the chat.', 'xclick-live-chat' ) );
        return get_widget_settings();
    }

    return array(
        'widget'  => $key,
        'enabled' => $enabled,
    );
}

function enqueue_widget() {
    if ( is_feed() || is_embed() || is_preview() ) {
        return;
    }

    $settings = get_widget_settings();
    if ( ! $settings['enabled'] ) {
        return;
    }

    wp_enqueue_script(
        'chatx-click-widget',
        SCRIPT_BASE . rawurlencode( $settings['widget'] ),
        array(),
        VERSION,
        array(
            'in_footer' => true,
            'strategy'  => 'defer',
        )
    );
}

function add_menu() {
    $name = __( 'XClick Live Chat', 'xclick-live-chat' );
    add_menu_page( $name, $name, 'manage_options', PAGE_SLUG, __NAMESPACE__ . '\\render_settings_page', 'dashicons-format-chat', 81 );
}

function enqueue_admin_style( $page_hook ) {
    if ( 'toplevel_page_' . PAGE_SLUG === $page_hook ) {
        wp_enqueue_style( 'chatx-click-admin', plugins_url( 'assets/admin.css', __FILE__ ), array(), VERSION );
    }
}

function add_settings_link( $links ) {
    if ( current_user_can( 'manage_options' ) ) {
        array_unshift(
            $links,
            sprintf(
                '<a href="%s">%s</a>',
                esc_url( admin_url( 'admin.php?page=' . PAGE_SLUG ) ),
                esc_html__( 'Settings', 'xclick-live-chat' )
            )
        );
    }

    return $links;
}

function render_settings_page() {
    if ( ! current_user_can( 'manage_options' ) ) {
        return;
    }

    $settings = get_widget_settings();
    $status   = __( 'Widget not configured', 'xclick-live-chat' );
    if ( $settings['enabled'] ) {
        $status = __( 'Enabled on the site', 'xclick-live-chat' );
    } elseif ( '' !== $settings['widget'] ) {
        $status = __( 'Disabled on the site', 'xclick-live-chat' );
    }

    require __DIR__ . '/settings-page.php';
}

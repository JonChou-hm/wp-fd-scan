<?php
/**
 * Plugin Name: Video Dashboard
 * Plugin URI: https://pagecrafter.com/embed-videos-in-dashboard-plugin/
 * Description: Build a video training and resource library directly in the WordPress dashboard with drag-and-drop ordering, role controls, titles, descriptions, and support for popular video providers.
 * Version: 2.0.0
 * Author: PageCrafter
 * Author URI: https://pagecrafter.com
 * License: GPLv2 or later
 * Text Domain: video-dashboard
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

define( 'VDB_VERSION', '2.0.0-beta5' );
define( 'VDB_PLUGIN_FILE', __FILE__ );
define( 'VDB_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'VDB_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

require_once VDB_PLUGIN_DIR . 'includes/admin-page.php';

register_activation_hook( __FILE__, 'vdb_activate' );
add_action( 'plugins_loaded', 'vdb_maybe_migrate_settings' );
add_action( 'wp_dashboard_setup', 'vdb_dashboard' );
add_action( 'admin_enqueue_scripts', 'vdb_load_scripts' );
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'vdb_plugin_action_links' );

/**
 * Add quick links to the Plugins screen so administrators can immediately
 * configure the plugin or jump to the dashboard where videos are displayed.
 */
function vdb_plugin_action_links( $links ) {
    $quick_links = array(
        '<a href="' . esc_url( admin_url( 'options-general.php?page=vdb-options' ) ) . '">' . esc_html__( 'Settings', 'video-dashboard' ) . '</a>',
        '<a href="' . esc_url( admin_url( 'index.php' ) ) . '">' . esc_html__( 'View Videos', 'video-dashboard' ) . '</a>',
    );

    return array_merge( $quick_links, $links );
}

/**
 * Create default settings for a brand-new installation.
 * Existing installations are intentionally left untouched here.
 */
function vdb_activate() {
    if ( false === get_option( 'vdb_settings', false ) ) {
        add_option(
            'vdb_settings',
            array(
                'minimum_role'  => 'administrator',
                'videos'        => array(),
                'schema_version'=> 2,
            )
        );
    }
}

/**
 * Convert the legacy youtube_id1...youtube_id50 structure into a video array.
 *
 * Important compatibility behavior:
 * - The original values are copied exactly as they were stored.
 * - Legacy keys are NOT deleted.
 * - Migration runs only when the new `videos` key does not exist.
 * - Only videos within the legacy youtube_number are migrated, matching what
 *   the old plugin would actually have displayed.
 */
function vdb_maybe_migrate_settings() {
    $settings = get_option( 'vdb_settings', false );

    if ( false === $settings || ! is_array( $settings ) ) {
        return;
    }

    if ( array_key_exists( 'videos', $settings ) ) {
        return;
    }

    $legacy_count = isset( $settings['youtube_number'] ) ? absint( $settings['youtube_number'] ) : 0;
    $legacy_count = min( 50, $legacy_count );
    $videos       = array();

    for ( $i = 1; $i <= $legacy_count; $i++ ) {
        $key = 'youtube_id' . $i;

        if ( ! array_key_exists( $key, $settings ) ) {
            continue;
        }

        // Do not sanitize or normalize here. Preserving the exact old value is deliberate.
        $legacy_value = is_scalar( $settings[ $key ] ) ? (string) $settings[ $key ] : '';

        if ( '' === trim( $legacy_value ) ) {
            continue;
        }

        $videos[] = array(
            'url'         => $legacy_value,
            'title'       => '',
            'description' => '',
        );
    }

    $settings['videos']         = $videos;
    $settings['schema_version'] = 2;

    update_option( 'vdb_settings', $settings );
}

/**
 * Enqueue plugin assets only where they are needed.
 */
function vdb_load_scripts( $hook ) {
    if ( 'index.php' === $hook ) {
        wp_enqueue_style(
            'vdb-dashboard',
            VDB_PLUGIN_URL . 'includes/video-dashboard.css',
            array(),
            VDB_VERSION
        );
    }

    if ( 'settings_page_vdb-options' === $hook ) {
        wp_enqueue_style(
            'vdb-admin',
            VDB_PLUGIN_URL . 'includes/admin-page.css',
            array(),
            VDB_VERSION
        );

        wp_enqueue_script( 'jquery-ui-sortable' );
        wp_enqueue_script(
            'vdb-admin',
            VDB_PLUGIN_URL . 'includes/admin-page.js',
            array( 'jquery', 'jquery-ui-sortable' ),
            VDB_VERSION,
            true
        );

        wp_localize_script(
            'vdb-admin',
            'vdbAdmin',
            array(
                'ajaxUrl'       => admin_url( 'admin-ajax.php' ),
                'nonce'         => wp_create_nonce( 'vdb_video_preview' ),
                'previewAction' => 'vdb_get_video_preview',
                'previewing'    => __( 'Loading preview…', 'video-dashboard' ),
                'previewError'  => __( 'Preview unavailable. The video may still work on the dashboard.', 'video-dashboard' ),
                'notFoundError' => __( 'Video not found. Check the URL or confirm the video is still available.', 'video-dashboard' ),
                'videoLabel'    => __( 'Video', 'video-dashboard' ),
                'removeLabel'   => __( 'Remove', 'video-dashboard' ),
            )
        );
    }
}

/**
 * Add the dashboard widget when the current user meets the configured role.
 */
function vdb_dashboard() {
    $settings = vdb_get_settings();

    if ( ! vdb_current_user_can_view( $settings['minimum_role'] ) ) {
        return;
    }

    wp_add_dashboard_widget(
        'vdb_youtube_videos',
        __( 'Videos', 'video-dashboard' ),
        'vdb_display_videos'
    );
}

/**
 * Retrieve settings with safe defaults.
 */
function vdb_get_settings() {
    $settings = get_option( 'vdb_settings', array() );

    if ( ! is_array( $settings ) ) {
        $settings = array();
    }

    if ( empty( $settings['minimum_role'] ) ) {
        $settings['minimum_role'] = 'administrator';
    }

    if ( ! isset( $settings['videos'] ) || ! is_array( $settings['videos'] ) ) {
        $settings['videos'] = array();
    }

    return $settings;
}

/**
 * Match the original plugin's minimum-role hierarchy without relying on a
 * user's primary role or on a single capability that custom roles may inherit.
 */
function vdb_current_user_can_view( $minimum_role ) {
    $role_levels = array(
        'subscriber'    => 0,
        'contributor'   => 1,
        'author'        => 2,
        'editor'        => 3,
        'administrator' => 4,
    );

    if ( ! isset( $role_levels[ $minimum_role ] ) ) {
        $minimum_role = 'administrator';
    }

    $user = wp_get_current_user();

    if ( ! $user || empty( $user->roles ) ) {
        return false;
    }

    // Preserve the old behavior that administrators always see the widget.
    if ( in_array( 'administrator', (array) $user->roles, true ) ) {
        return true;
    }

    foreach ( (array) $user->roles as $role ) {
        if ( isset( $role_levels[ $role ] ) && $role_levels[ $role ] >= $role_levels[ $minimum_role ] ) {
            return true;
        }
    }

    return false;
}

/**
 * Display all configured videos.
 */
function vdb_display_videos() {
    $settings = vdb_get_settings();

    if ( empty( $settings['videos'] ) ) {
        return;
    }

    foreach ( $settings['videos'] as $index => $video ) {
        if ( ! is_array( $video ) || empty( $video['url'] ) ) {
            continue;
        }

        $value       = (string) $video['url'];
        $title       = isset( $video['title'] ) ? trim( (string) $video['title'] ) : '';
        $description = isset( $video['description'] ) ? trim( (string) $video['description'] ) : '';
        $embed       = vdb_get_embed_html( $value );

        if ( '' === $embed ) {
            printf(
                '<p class="vdb-error">%s</p>',
                esc_html(
                    sprintf(
                        /* translators: %d: video number. */
                        __( 'Error: Video #%d could not be embedded.', 'video-dashboard' ),
                        $index + 1
                    )
                )
            );
            continue;
        }

        echo '<div class="vdb-video">';

        if ( '' !== $title ) {
            echo '<h3 class="vdb-video-title">' . esc_html( $title ) . '</h3>';
        }

        if ( '' !== $description ) {
            echo '<div class="vdb-video-description">' . wpautop( wp_kses_post( $description ) ) . '</div>';
        }

        echo '<div class="video-container">' . $embed . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Embed HTML is generated/filtered by this plugin or WordPress oEmbed.
        echo '</div>';
    }
}

/**
 * Resolve a stored value into safe embed HTML.
 *
 * Order is deliberate:
 * 1. Local YouTube parser (works without a remote oEmbed request).
 * 2. Local Vimeo parser, including common unlisted privacy hashes.
 * 3. WordPress oEmbed/discovery for other providers.
 * 4. The exact legacy parsing strategy as a final compatibility fallback.
 */
function vdb_get_embed_html( $value ) {
    $value = trim( (string) $value );

    if ( '' === $value ) {
        return '';
    }

    $youtube_id = vdb_extract_youtube_id( $value );
    if ( $youtube_id ) {
        return vdb_youtube_iframe( $youtube_id );
    }

    $vimeo = vdb_extract_vimeo_data( $value );
    if ( $vimeo ) {
        return vdb_vimeo_iframe( $vimeo['id'], $vimeo['hash'] );
    }

    $wistia_id = vdb_extract_wistia_id( $value );
    if ( $wistia_id ) {
        return vdb_wistia_iframe( $wistia_id );
    }

    $vidyard_id = vdb_extract_vidyard_id( $value );
    if ( $vidyard_id ) {
        return vdb_vidyard_embed( $vidyard_id );
    }

    if ( filter_var( $value, FILTER_VALIDATE_URL ) ) {
        $oembed = wp_oembed_get(
            $value,
            array(
                'discover' => true,
            )
        );

        if ( $oembed ) {
            return wp_kses(
                $oembed,
                vdb_allowed_embed_html()
            );
        }
    }

    // Last resort: preserve the old plugin's interpretation exactly enough
    // that odd legacy values that worked before still have a chance to work.
    return vdb_legacy_embed_html( $value );
}

/**
 * Extract a YouTube ID from raw IDs and common current/legacy URL formats.
 */
function vdb_extract_youtube_id( $value ) {
    $value = trim( (string) $value );

    if ( preg_match( '/^[A-Za-z0-9_-]{11}$/', $value ) ) {
        return $value;
    }

    $parts = wp_parse_url( $value );
    if ( ! is_array( $parts ) || empty( $parts['host'] ) ) {
        return false;
    }

    $host = strtolower( preg_replace( '/^www\./', '', $parts['host'] ) );
    $path = isset( $parts['path'] ) ? trim( $parts['path'], '/' ) : '';
    $id   = '';

    if ( in_array( $host, array( 'youtu.be' ), true ) ) {
        $segments = explode( '/', $path );
        $id       = isset( $segments[0] ) ? $segments[0] : '';
    } elseif ( in_array( $host, array( 'youtube.com', 'm.youtube.com', 'music.youtube.com', 'youtube-nocookie.com' ), true ) ) {
        if ( isset( $parts['query'] ) ) {
            parse_str( $parts['query'], $query );
            if ( ! empty( $query['v'] ) ) {
                $id = $query['v'];
            }
        }

        if ( '' === $id && '' !== $path ) {
            $segments = explode( '/', $path );
            if ( count( $segments ) >= 2 && in_array( $segments[0], array( 'embed', 'shorts', 'live', 'v' ), true ) ) {
                $id = $segments[1];
            }
        }
    }

    if ( preg_match( '/^[A-Za-z0-9_-]{11}$/', $id ) ) {
        return $id;
    }

    return false;
}

/**
 * Extract Vimeo ID and, where present, an unlisted-video privacy hash.
 */
function vdb_extract_vimeo_data( $value ) {
    $parts = wp_parse_url( trim( (string) $value ) );

    if ( ! is_array( $parts ) || empty( $parts['host'] ) ) {
        return false;
    }

    $host = strtolower( preg_replace( '/^www\./', '', $parts['host'] ) );
    if ( ! in_array( $host, array( 'vimeo.com', 'player.vimeo.com' ), true ) ) {
        return false;
    }

    $path     = isset( $parts['path'] ) ? trim( $parts['path'], '/' ) : '';
    $segments = array_values( array_filter( explode( '/', $path ), 'strlen' ) );
    $id       = '';
    $hash     = '';
    $id_index = null;

    foreach ( $segments as $index => $segment ) {
        if ( preg_match( '/^\d{6,12}$/', $segment ) ) {
            $id       = $segment;
            $id_index = $index;
            break;
        }
    }

    if ( '' === $id ) {
        return false;
    }

    if ( null !== $id_index && isset( $segments[ $id_index + 1 ] ) && preg_match( '/^[A-Za-z0-9]+$/', $segments[ $id_index + 1 ] ) ) {
        $hash = $segments[ $id_index + 1 ];
    }

    if ( isset( $parts['query'] ) ) {
        parse_str( $parts['query'], $query );
        if ( ! empty( $query['h'] ) && preg_match( '/^[A-Za-z0-9]+$/', $query['h'] ) ) {
            $hash = $query['h'];
        }
    }

    return array(
        'id'   => $id,
        'hash' => $hash,
    );
}

/**
 * Extract a Wistia media ID from common public and embed URL formats.
 */
function vdb_extract_wistia_id( $value ) {
    $parts = wp_parse_url( trim( (string) $value ) );

    if ( ! is_array( $parts ) || empty( $parts['host'] ) ) {
        return false;
    }

    $host = strtolower( preg_replace( '/^www\./', '', $parts['host'] ) );
    if ( false === strpos( $host, 'wistia.com' ) && 'wi.st' !== $host && false === strpos( $host, 'wistia.net' ) ) {
        return false;
    }

    $path = isset( $parts['path'] ) ? trim( $parts['path'], '/' ) : '';
    if ( preg_match( '#(?:medias|embed/iframe)/([A-Za-z0-9]+)#', $path, $matches ) ) {
        return $matches[1];
    }

    return false;
}

/**
 * Extract a Vidyard player UUID from common sharing and player URLs.
 */
function vdb_extract_vidyard_id( $value ) {
    $parts = wp_parse_url( trim( (string) $value ) );

    if ( ! is_array( $parts ) || empty( $parts['host'] ) ) {
        return false;
    }

    $host = strtolower( preg_replace( '/^www\./', '', $parts['host'] ) );
    if ( false === strpos( $host, 'vidyard.com' ) ) {
        return false;
    }

    $path = isset( $parts['path'] ) ? trim( $parts['path'], '/' ) : '';
    $segments = array_values( array_filter( explode( '/', $path ), 'strlen' ) );

    if ( 'share.vidyard.com' === $host && count( $segments ) >= 2 && 'watch' === $segments[0] ) {
        return preg_match( '/^[A-Za-z0-9_-]+$/', $segments[1] ) ? $segments[1] : false;
    }

    if ( in_array( $host, array( 'play.vidyard.com', 'embed.vidyard.com' ), true ) && ! empty( $segments ) ) {
        $candidate = end( $segments );
        $candidate = preg_replace( '/\.(?:jpg|jpeg|png|html|js)$/i', '', $candidate );
        return preg_match( '/^[A-Za-z0-9_-]+$/', $candidate ) ? $candidate : false;
    }

    return false;
}

/**
 * Build a Wistia iframe using the provider's documented iframe URL format.
 */
function vdb_wistia_iframe( $media_id ) {
    $src = 'https://fast.wistia.net/embed/iframe/' . rawurlencode( $media_id );

    return sprintf(
        '<iframe src="%s" title="%s" frameborder="0" allow="autoplay; fullscreen" allowtransparency="true" scrolling="no" allowfullscreen></iframe>',
        esc_url( $src ),
        esc_attr__( 'Wistia video player', 'video-dashboard' )
    );
}

/**
 * Build Vidyard's current responsive inline player markup from a known player ID.
 */
function vdb_vidyard_embed( $player_id ) {
    $id = preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $player_id );
    if ( '' === $id ) {
        return '';
    }

    return sprintf(
        '<script type="text/javascript" async src="https://play.vidyard.com/embed/v4.js"></script><img class="vidyard-player-embed" style="width:100%%;margin:auto;display:block;" src="https://play.vidyard.com/%1$s.jpg" data-uuid="%1$s" data-v="4" data-type="inline" alt="%2$s">',
        esc_attr( $id ),
        esc_attr__( 'Vidyard video player', 'video-dashboard' )
    );
}

/**
 * Build a YouTube iframe.
 */
function vdb_youtube_iframe( $video_id ) {
    $src = 'https://www.youtube.com/embed/' . rawurlencode( $video_id );

    return sprintf(
        '<iframe src="%s" title="%s" frameborder="0" allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share" referrerpolicy="strict-origin-when-cross-origin" allowfullscreen></iframe>',
        esc_url( $src ),
        esc_attr__( 'YouTube video player', 'video-dashboard' )
    );
}

/**
 * Build a Vimeo iframe.
 */
function vdb_vimeo_iframe( $video_id, $hash = '' ) {
    $src = 'https://player.vimeo.com/video/' . rawurlencode( $video_id );

    if ( '' !== $hash ) {
        $src = add_query_arg( 'h', rawurlencode( $hash ), $src );
    }

    return sprintf(
        '<iframe src="%s" title="%s" frameborder="0" allow="autoplay; fullscreen; picture-in-picture; clipboard-write; encrypted-media; web-share" referrerpolicy="strict-origin-when-cross-origin" allowfullscreen></iframe>',
        esc_url( $src ),
        esc_attr__( 'Vimeo video player', 'video-dashboard' )
    );
}

/**
 * Reproduce the original plugin's parsing logic as a final fallback.
 */
function vdb_legacy_embed_html( $legacy_value ) {
    $legacy_value = (string) $legacy_value;
    $video_id     = $legacy_value;

    if ( false !== strpos( $legacy_value, 'v=' ) ) {
        $query = wp_parse_url( $legacy_value, PHP_URL_QUERY );
        if ( is_string( $query ) ) {
            parse_str( $query, $vars );
            if ( isset( $vars['v'] ) ) {
                $video_id = (string) $vars['v'];
            }
        }
    }

    if ( 11 === strlen( $video_id ) ) {
        // Old code accepted any 11-character string. Keep that behavior, but
        // constrain it before output so it cannot create an unsafe iframe URL.
        if ( preg_match( '/^[A-Za-z0-9_-]{11}$/', $video_id ) ) {
            return vdb_youtube_iframe( $video_id );
        }
        return '';
    }

    if ( preg_match( '/vimeo\.com\/([0-9]{1,10})/', $legacy_value, $matches ) && ! empty( $matches[1] ) ) {
        return vdb_vimeo_iframe( $matches[1] );
    }

    return '';
}

/**
 * Allowed HTML for WordPress oEmbed output.
 */
function vdb_allowed_embed_html() {
    $allowed = wp_kses_allowed_html( 'post' );

    $allowed['iframe'] = array(
        'src'             => true,
        'width'           => true,
        'height'          => true,
        'frameborder'     => true,
        'allow'           => true,
        'allowfullscreen' => true,
        'title'           => true,
        'loading'         => true,
        'referrerpolicy'  => true,
        'style'           => true,
        'class'           => true,
    );

    return $allowed;
}

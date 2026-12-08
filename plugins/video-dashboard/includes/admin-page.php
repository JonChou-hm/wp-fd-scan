<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

add_action( 'admin_menu', 'vdb_add_options_link' );
add_action( 'admin_init', 'vdb_register_settings' );
add_action( 'wp_ajax_vdb_get_video_preview', 'vdb_ajax_get_video_preview' );

/**
 * Add settings page.
 */
function vdb_add_options_link() {
    add_options_page(
        __( 'Video Dashboard Options', 'video-dashboard' ),
        __( 'Video Dashboard', 'video-dashboard' ),
        'manage_options',
        'vdb-options',
        'vdb_settings_page'
    );
}

/**
 * Register the existing option with a modern sanitization callback.
 */
function vdb_register_settings() {
    register_setting(
        'vdb_settings_group',
        'vdb_settings',
        array(
            'type'              => 'array',
            'sanitize_callback' => 'vdb_sanitize_settings',
            'default'           => array(
                'minimum_role' => 'administrator',
                'videos'       => array(),
            ),
        )
    );
}

/**
 * Sanitize editable fields while retaining legacy keys as a recovery path.
 */
function vdb_sanitize_settings( $input ) {
    $existing = get_option( 'vdb_settings', array() );
    if ( ! is_array( $existing ) ) {
        $existing = array();
    }

    $output = $existing;

    $allowed_roles = array( 'subscriber', 'contributor', 'author', 'editor', 'administrator' );
    $minimum_role  = isset( $input['minimum_role'] ) ? sanitize_key( $input['minimum_role'] ) : 'administrator';

    if ( ! in_array( $minimum_role, $allowed_roles, true ) ) {
        $minimum_role = 'administrator';
    }

    $output['minimum_role']  = $minimum_role;
    $output['schema_version'] = 2;
    $output['videos']         = array();

    if ( isset( $input['videos'] ) && is_array( $input['videos'] ) ) {
        foreach ( $input['videos'] as $video ) {
            if ( ! is_array( $video ) ) {
                continue;
            }

            $url = isset( $video['url'] ) ? trim( wp_unslash( (string) $video['url'] ) ) : '';

            if ( '' === $url ) {
                continue;
            }

            $output['videos'][] = array(
                // This field intentionally supports both URLs and legacy raw IDs.
                'url'         => sanitize_text_field( $url ),
                'title'       => isset( $video['title'] ) ? sanitize_text_field( wp_unslash( (string) $video['title'] ) ) : '',
                'description' => isset( $video['description'] ) ? sanitize_textarea_field( wp_unslash( (string) $video['description'] ) ) : '',
            );
        }
    }

    return $output;
}

/**
 * Render settings page.
 */
function vdb_settings_page() {
    if ( ! current_user_can( 'manage_options' ) ) {
        return;
    }

    $settings = vdb_get_settings();
    $videos   = $settings['videos'];
    ?>
    <div class="wrap vdb-settings-wrap">
        <h1><?php esc_html_e( 'Video Dashboard Options', 'video-dashboard' ); ?></h1>

        <form method="post" action="options.php">
            <?php settings_fields( 'vdb_settings_group' ); ?>

            <table class="form-table" role="presentation">
                <tbody>
                    <tr>
                        <th scope="row">
                            <label for="vdb-minimum-role"><?php esc_html_e( 'Minimum user role', 'video-dashboard' ); ?></label>
                        </th>
                        <td>
                            <select id="vdb-minimum-role" name="vdb_settings[minimum_role]">
                                <?php
                                $roles = array(
                                    'subscriber'    => __( 'Subscriber', 'video-dashboard' ),
                                    'contributor'   => __( 'Contributor', 'video-dashboard' ),
                                    'author'        => __( 'Author', 'video-dashboard' ),
                                    'editor'        => __( 'Editor', 'video-dashboard' ),
                                    'administrator' => __( 'Administrator', 'video-dashboard' ),
                                );

                                foreach ( $roles as $value => $label ) {
                                    printf(
                                        '<option value="%1$s" %2$s>%3$s</option>',
                                        esc_attr( $value ),
                                        selected( $settings['minimum_role'], $value, false ),
                                        esc_html( $label )
                                    );
                                }
                                ?>
                            </select>
                            <p class="description"><?php esc_html_e( 'Choose the minimum standard WordPress role that can see the videos in the dashboard. Administrators can always see them.', 'video-dashboard' ); ?></p>
                        </td>
                    </tr>
                </tbody>
            </table>

            <hr>

            <div class="vdb-videos-heading">
                <div>
                    <h2><?php esc_html_e( 'Videos', 'video-dashboard' ); ?></h2>
                    <p><?php esc_html_e( 'Paste a video URL below. Existing raw YouTube IDs are also supported for backward compatibility.', 'video-dashboard' ); ?></p>
                </div>
                <button type="button" class="button button-secondary vdb-add-video"><?php esc_html_e( 'Add Video', 'video-dashboard' ); ?></button>
            </div>

            <div id="vdb-video-list" class="vdb-video-list">
                <?php foreach ( $videos as $index => $video ) : ?>
                    <?php vdb_render_video_row( $index, $video ); ?>
                <?php endforeach; ?>
            </div>

            <div class="vdb-empty-state" <?php echo ! empty( $videos ) ? 'hidden' : ''; ?>>
                <p><?php esc_html_e( 'No videos have been added yet.', 'video-dashboard' ); ?></p>
            </div>

            <p>
                <button type="button" class="button button-secondary vdb-add-video vdb-add-video-bottom"><?php esc_html_e( 'Add Video', 'video-dashboard' ); ?></button>
            </p>

            <?php submit_button( __( 'Save Options', 'video-dashboard' ) ); ?>
        </form>
    </div>

    <script type="text/html" id="tmpl-vdb-video-row">
        <?php
        vdb_render_video_row(
            '{{data.index}}',
            array(
                'url'         => '',
                'title'       => '',
                'description' => '',
            ),
            true
        );
        ?>
    </script>
    <?php
}

/**
 * Render one sortable video settings row.
 */
function vdb_render_video_row( $index, $video, $template = false ) {
    $url         = isset( $video['url'] ) ? (string) $video['url'] : '';
    $title       = isset( $video['title'] ) ? (string) $video['title'] : '';
    $description = isset( $video['description'] ) ? (string) $video['description'] : '';
    $display_num = $template ? '{{data.number}}' : ( (int) $index + 1 );
    ?>
    <div class="vdb-video-row" data-index="<?php echo esc_attr( $index ); ?>">
        <div class="vdb-video-handle" title="<?php esc_attr_e( 'Drag to reorder', 'video-dashboard' ); ?>" aria-label="<?php esc_attr_e( 'Drag to reorder', 'video-dashboard' ); ?>">
            <span class="dashicons dashicons-menu" aria-hidden="true"></span>
        </div>

        <div class="vdb-preview" aria-live="polite">
            <div class="vdb-preview-placeholder">
                <span class="dashicons dashicons-video-alt3" aria-hidden="true"></span>
            </div>
            <img class="vdb-preview-image" src="" alt="" hidden>
            <div class="vdb-preview-text">
                <strong class="vdb-preview-title"><?php printf( esc_html__( 'Video %s', 'video-dashboard' ), esc_html( $display_num ) ); ?></strong>
                <span class="vdb-preview-provider"></span>
            </div>
        </div>

        <div class="vdb-video-fields">
            <div class="vdb-field vdb-url-field">
                <label><?php esc_html_e( 'Video URL', 'video-dashboard' ); ?></label>
                <input
                    type="text"
                    class="regular-text vdb-video-url"
                    name="vdb_settings[videos][<?php echo esc_attr( $index ); ?>][url]"
                    value="<?php echo esc_attr( $url ); ?>"
                    placeholder="https://www.youtube.com/watch?v=..."
                    autocomplete="off"
                >
            </div>

            <div class="vdb-field">
                <label><?php esc_html_e( 'Custom title', 'video-dashboard' ); ?> <span class="vdb-optional"><?php esc_html_e( '(optional)', 'video-dashboard' ); ?></span></label>
                <input
                    type="text"
                    class="regular-text"
                    name="vdb_settings[videos][<?php echo esc_attr( $index ); ?>][title]"
                    value="<?php echo esc_attr( $title ); ?>"
                >
            </div>

            <div class="vdb-field">
                <label><?php esc_html_e( 'Description', 'video-dashboard' ); ?> <span class="vdb-optional"><?php esc_html_e( '(optional)', 'video-dashboard' ); ?></span></label>
                <textarea
                    rows="2"
                    class="large-text"
                    name="vdb_settings[videos][<?php echo esc_attr( $index ); ?>][description]"
                ><?php echo esc_textarea( $description ); ?></textarea>
            </div>
        </div>

        <button type="button" class="button button-secondary vdb-remove-video"><?php esc_html_e( 'Remove', 'video-dashboard' ); ?></button>
    </div>
    <?php
}

/**
 * AJAX endpoint used by the settings screen to identify a pasted video.
 */
function vdb_ajax_get_video_preview() {
    check_ajax_referer( 'vdb_video_preview', 'nonce' );

    if ( ! current_user_can( 'manage_options' ) ) {
        wp_send_json_error( array( 'message' => __( 'You do not have permission to do that.', 'video-dashboard' ) ), 403 );
    }

    $value = isset( $_POST['url'] ) ? sanitize_text_field( wp_unslash( $_POST['url'] ) ) : '';

    if ( '' === trim( $value ) ) {
        wp_send_json_error( array( 'message' => __( 'Enter a video URL.', 'video-dashboard' ) ) );
    }

    $data = vdb_get_video_preview_data( $value );

    if ( is_wp_error( $data ) ) {
        wp_send_json_error(
            array(
                'message' => $data->get_error_message(),
                'code'    => $data->get_error_code(),
            )
        );
    }

    if ( ! $data ) {
        wp_send_json_error( array( 'message' => __( 'Preview unavailable. The video may still work on the dashboard.', 'video-dashboard' ) ) );
    }

    wp_send_json_success( $data );
}

/**
 * Get lightweight title/thumbnail/provider data for the admin preview.
 * Results are cached so opening the settings page does not repeatedly contact
 * remote providers.
 */
function vdb_get_video_preview_data( $value ) {
    $value     = trim( (string) $value );
    $cache_key = 'vdb_preview_' . md5( VDB_VERSION . '|' . $value );
    $cached    = get_transient( $cache_key );

    if ( is_array( $cached ) ) {
        return $cached;
    }

    $youtube_id = vdb_extract_youtube_id( $value );
    if ( $youtube_id ) {
        $data = array(
            'provider'  => 'YouTube',
            'title'     => '',
            'thumbnail' => 'https://i.ytimg.com/vi/' . rawurlencode( $youtube_id ) . '/hqdefault.jpg',
        );

        // Ask oEmbed for the title when possible, but do not depend on it.
        $metadata = vdb_fetch_oembed_data( vdb_youtube_watch_url( $youtube_id ) );
        if ( $metadata && ! empty( $metadata->title ) ) {
            $data['title'] = sanitize_text_field( $metadata->title );
        }

        set_transient( $cache_key, $data, WEEK_IN_SECONDS );
        return $data;
    }

    $vimeo = vdb_extract_vimeo_data( $value );
    if ( $vimeo ) {
        $metadata = vdb_fetch_oembed_data( $value );
        $data     = array(
            'provider'  => 'Vimeo',
            'title'     => $metadata && ! empty( $metadata->title ) ? sanitize_text_field( $metadata->title ) : '',
            'thumbnail' => $metadata && ! empty( $metadata->thumbnail_url ) ? esc_url_raw( $metadata->thumbnail_url ) : '',
        );

        set_transient( $cache_key, $data, WEEK_IN_SECONDS );
        return $data;
    }

    $wistia_id = vdb_extract_wistia_id( $value );
    if ( $wistia_id ) {
        $metadata = vdb_fetch_provider_oembed_data( 'https://fast.wistia.net/oembed', $value );
        $data = array(
            'provider'  => 'Wistia',
            'title'     => $metadata && ! empty( $metadata->title ) ? sanitize_text_field( $metadata->title ) : '',
            'thumbnail' => $metadata && ! empty( $metadata->thumbnail_url ) ? esc_url_raw( $metadata->thumbnail_url ) : '',
        );
        set_transient( $cache_key, $data, WEEK_IN_SECONDS );
        return $data;
    }

    $vidyard_id = vdb_extract_vidyard_id( $value );
    if ( $vidyard_id ) {
        $result = vdb_fetch_provider_oembed_result( 'https://api.vidyard.com/dashboard/v1.1/oembed', $value );

        if ( in_array( $result['status'], array( 404, 410 ), true ) ) {
            return new WP_Error( 'video_not_found', __( 'Video not found. Check the URL or confirm the video is still available.', 'video-dashboard' ) );
        }

        $metadata = $result['data'];
        if ( $metadata ) {
            $data = array(
                'provider'  => 'Vidyard',
                'title'     => ! empty( $metadata->title ) ? sanitize_text_field( $metadata->title ) : '',
                'thumbnail' => 'https://play.vidyard.com/' . rawurlencode( $vidyard_id ) . '.jpg',
            );
            set_transient( $cache_key, $data, WEEK_IN_SECONDS );
            return $data;
        }

        return false;
    }

    if ( filter_var( $value, FILTER_VALIDATE_URL ) ) {
        $metadata = vdb_fetch_oembed_data( $value );
        if ( $metadata ) {
            $data = array(
                'provider'  => ! empty( $metadata->provider_name ) ? sanitize_text_field( $metadata->provider_name ) : __( 'Video', 'video-dashboard' ),
                'title'     => ! empty( $metadata->title ) ? sanitize_text_field( $metadata->title ) : '',
                'thumbnail' => ! empty( $metadata->thumbnail_url ) ? esc_url_raw( $metadata->thumbnail_url ) : '',
            );

            set_transient( $cache_key, $data, WEEK_IN_SECONDS );
            return $data;
        }
    }

    // A value that only works through the legacy fallback should still be
    // shown as recognized rather than marked broken in the settings page.
    if ( vdb_legacy_embed_html( $value ) ) {
        $data = array(
            'provider'  => __( 'Legacy video', 'video-dashboard' ),
            'title'     => '',
            'thumbnail' => '',
        );
        set_transient( $cache_key, $data, WEEK_IN_SECONDS );
        return $data;
    }

    return false;
}

/**
 * Fetch oEmbed metadata using WordPress' built-in provider handling and discovery.
 */
function vdb_fetch_oembed_data( $url ) {
    require_once ABSPATH . WPINC . '/class-oembed.php';

    $oembed = _wp_oembed_get_object();

    if ( ! $oembed ) {
        return false;
    }

    return $oembed->get_data(
        $url,
        array(
            'discover' => true,
        )
    );
}

/**
 * Fetch JSON oEmbed data from a provider endpoint we explicitly support.
 */
function vdb_fetch_provider_oembed_data( $endpoint, $url ) {
    $result = vdb_fetch_provider_oembed_result( $endpoint, $url );
    return $result['data'];
}

/**
 * Fetch provider oEmbed metadata while preserving the HTTP status so the UI
 * can distinguish a confirmed missing video from a temporary preview failure.
 */
function vdb_fetch_provider_oembed_result( $endpoint, $url ) {
    $request_url = add_query_arg(
        array(
            'url'      => $url,
            'format'   => 'json',
            'maxwidth' => 960,
        ),
        $endpoint
    );

    $response = wp_safe_remote_get( $request_url, array( 'timeout' => 8 ) );
    if ( is_wp_error( $response ) ) {
        return array( 'status' => 0, 'data' => false );
    }

    $status = (int) wp_remote_retrieve_response_code( $response );
    if ( 200 !== $status ) {
        return array( 'status' => $status, 'data' => false );
    }

    $data = json_decode( wp_remote_retrieve_body( $response ) );
    return array(
        'status' => $status,
        'data'   => is_object( $data ) ? $data : false,
    );
}

/**
 * Canonical YouTube watch URL used only for metadata lookup.
 */
function vdb_youtube_watch_url( $video_id ) {
    return 'https://www.youtube.com/watch?v=' . rawurlencode( $video_id );
}

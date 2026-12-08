<?php
/**
 * Plugin Name: GEO Tool Connector
 * Plugin URI: https://www.geo-tool.com/en/integrations
 * Description: Connect WordPress to GEO Tool for AI visibility insights, safe Elementor/Gutenberg draft workflows with backups, and local AI crawler checks.
 * Version: 1.3.2
 * Author: GEO Tool
 * Author URI: https://www.geo-tool.com
 * Requires at least: 5.8
 * Requires PHP: 7.4
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: geo-tool-connector
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

define( 'GEO_TOOL_CONNECTOR_VERSION', '1.3.2' );
define( 'GEO_TOOL_CONNECTOR_OPTION', 'geo_tool_connector_connection' );
define( 'GEO_TOOL_CONNECTOR_CACHE_PREFIX', 'geo_tool_connector_insight_' );
define( 'GEO_TOOL_CONNECTOR_DEFAULT_BASE', 'https://www.geo-tool.com' );
define( 'GEO_TOOL_CONNECTOR_REST_NAMESPACE', 'geo-tool-connector/v1' );

/** Return 'de' for German WordPress installations, otherwise 'en'. */
function geo_tool_connector_locale() {
    return 0 === strpos( get_locale(), 'de' ) ? 'de' : 'en';
}

/** Build a localized legal document URL on geo-tool.com. */
function geo_tool_connector_legal_url( $slug ) {
    return GEO_TOOL_CONNECTOR_DEFAULT_BASE . '/' . geo_tool_connector_locale() . '/' . ltrim( (string) $slug, '/' );
}

/** Pre-filled GEO Tool analysis URL for this WordPress site. */
function geo_tool_connector_signup_url() {
    return GEO_TOOL_CONNECTOR_DEFAULT_BASE . '/' . geo_tool_connector_locale()
        . '/geo-digger?input=' . rawurlencode( home_url( '/' ) )
        . '&utm_source=wp-plugin&utm_medium=plugin&utm_campaign=free-live-check';
}

/** Restrict authenticated requests to the documented GEO Tool service. */
function geo_tool_connector_valid_service( $url ) {
    if ( ! is_string( $url ) ) {
        return false;
    }
    $service = wp_parse_url( $url );
    return is_array( $service )
        && 'https' === ( $service['scheme'] ?? '' )
        && in_array( strtolower( $service['host'] ?? '' ), array( 'geo-tool.com', 'www.geo-tool.com' ), true )
        && ! isset( $service['user'] )
        && ! isset( $service['pass'] )
        && ! isset( $service['port'] )
        && ! isset( $service['query'] )
        && ! isset( $service['fragment'] )
        && in_array( $service['path'] ?? '', array( '', '/' ), true );
}

/**
 * Decode connection code "geotool_<base64url>" into { workspace_id, token, base_url }.
 * Matches buildPluginConnectionCode on the GEO Tool server.
 */
function geo_tool_connector_parse_code( $code ) {
    $code = trim( (string) $code );
    if ( strpos( $code, 'geotool_' ) !== 0 ) {
        return null;
    }
    $payload = substr( $code, strlen( 'geotool_' ) );
    $decoded = base64_decode( strtr( $payload, '-_', '+/' ), true );
    if ( false === $decoded ) {
        return null;
    }
    $data = json_decode( $decoded, true );
    if ( ! is_array( $data ) || empty( $data['w'] ) || ! is_string( $data['w'] ) || empty( $data['t'] ) || ! is_string( $data['t'] ) || empty( $data['u'] ) || ! geo_tool_connector_valid_service( $data['u'] ) ) {
        return null;
    }
    return array(
        'workspace_id' => sanitize_text_field( $data['w'] ),
        'token'        => sanitize_text_field( $data['t'] ),
        'base_url'     => esc_url_raw( $data['u'] ),
    );
}

function geo_tool_connector_get_connection() {
    $connection = get_option( GEO_TOOL_CONNECTOR_OPTION );
    if ( ! is_array( $connection ) || empty( $connection['workspace_id'] ) || ! is_string( $connection['workspace_id'] ) || empty( $connection['token'] ) || ! is_string( $connection['token'] ) || empty( $connection['base_url'] ) || ! geo_tool_connector_valid_service( $connection['base_url'] ) ) {
        return null;
    }
    return $connection;
}

/**
 * Fetch AI visibility insights for a URL from GEO Tool (server-side with Bearer token).
 * Cached in a transient for 1 hour.
 */
function geo_tool_connector_fetch_insight( $page_url, $force = false ) {
    $connection = geo_tool_connector_get_connection();
    if ( ! $connection ) {
        return new WP_Error( 'geo_tool_connector_not_connected', __( 'Not yet connected to GEO Tool.', 'geo-tool-connector' ) );
    }

    $cache_key = GEO_TOOL_CONNECTOR_CACHE_PREFIX . md5( $page_url );
    if ( ! $force ) {
        $cached = get_transient( $cache_key );
        if ( false !== $cached ) {
            return $cached;
        }
    }

    $endpoint = rtrim( $connection['base_url'], '/' )
        . '/api/plugin/workspaces/' . rawurlencode( $connection['workspace_id'] )
        . '/page-insight?url=' . rawurlencode( $page_url );

    $response = wp_safe_remote_get(
        $endpoint,
        array(
            'timeout'             => 12,
            'redirection'         => 0,
            'limit_response_size' => 1000000,
            'headers'             => array( 'Authorization' => 'Bearer ' . $connection['token'] ),
        )
    );

    if ( is_wp_error( $response ) ) {
        return $response;
    }
    $status = wp_remote_retrieve_response_code( $response );
    $body   = json_decode( wp_remote_retrieve_body( $response ), true );
    if ( 200 !== $status || ! is_array( $body ) ) {
        $message = is_array( $body ) && ! empty( $body['error'] )
            ? sanitize_text_field( $body['error'] )
            /* translators: %d: HTTP response status code. */
            : sprintf( __( 'GEO Tool responded with HTTP status %d.', 'geo-tool-connector' ), $status );
        return new WP_Error( 'geo_tool_connector_api_error', $message );
    }

    set_transient( $cache_key, $body, HOUR_IN_SECONDS );
    return $body;
}

/* ------------------------------- Settings -------------------------------- */

function geo_tool_connector_register_admin_menu() {
    add_options_page(
        __( 'GEO Tool Connector', 'geo-tool-connector' ),
        __( 'GEO Tool', 'geo-tool-connector' ),
        'manage_options',
        'geo-tool-connector',
        'geo_tool_connector_render_settings'
    );
}
add_action( 'admin_menu', 'geo_tool_connector_register_admin_menu' );

function geo_tool_connector_enqueue_admin_assets( $hook_suffix ) {
    if ( 'settings_page_geo-tool-connector' !== $hook_suffix ) {
        return;
    }

    wp_enqueue_style(
        'geo-tool-connector-admin',
        plugins_url( 'assets/admin.css', __FILE__ ),
        array(),
        GEO_TOOL_CONNECTOR_VERSION
    );

    if ( geo_tool_connector_get_connection() ) {
        return;
    }

    wp_enqueue_script(
        'geo-tool-connector-live-check',
        plugins_url( 'assets/admin-live-check.js', __FILE__ ),
        array(),
        GEO_TOOL_CONNECTOR_VERSION,
        true
    );

    wp_localize_script(
        'geo-tool-connector-live-check',
        'geoToolConnectorLiveCheck',
        array(
            'endpoint' => GEO_TOOL_CONNECTOR_DEFAULT_BASE . '/api/live-visibility-check',
            'site'     => home_url( '/' ),
            'locale'   => geo_tool_connector_locale(),
            'labels'   => array(
                'preparing' => __( 'Preparing a buyer question for your site...', 'geo-tool-connector' ),
                'asking'    => __( 'Asking ChatGPT live (30-90 seconds):', 'geo-tool-connector' ),
                'mentioned' => __( 'is mentioned in the answer', 'geo-tool-connector' ),
                'missing'   => __( 'is NOT mentioned in the answer', 'geo-tool-connector' ),
                'rank'      => __( 'Mention position', 'geo-tool-connector' ),
                'sources'   => __( 'Sources cited by the AI:', 'geo-tool-connector' ),
                'failed'    => __( 'The live check is currently unavailable.', 'geo-tool-connector' ),
            ),
        )
    );
}
add_action( 'admin_enqueue_scripts', 'geo_tool_connector_enqueue_admin_assets' );

function geo_tool_connector_handle_settings_submit() {
    if ( ! current_user_can( 'manage_options' ) ) {
        return;
    }
    if ( isset( $_POST['geo_tool_connector_code'] ) && check_admin_referer( 'geo_tool_connector_save' ) ) {
        $raw = sanitize_text_field( wp_unslash( $_POST['geo_tool_connector_code'] ) );
        if ( '' === trim( $raw ) ) {
            delete_option( GEO_TOOL_CONNECTOR_OPTION );
            add_settings_error( 'geo-tool-connector', 'disconnected', __( 'Connection removed.', 'geo-tool-connector' ), 'updated' );
            return;
        }
        $connection = geo_tool_connector_parse_code( $raw );
        if ( ! $connection ) {
            add_settings_error( 'geo-tool-connector', 'invalid', __( 'The connection code is invalid. Copy the full code from your GEO Tool workspace (starts with "geotool_").', 'geo-tool-connector' ) );
            return;
        }
        update_option( GEO_TOOL_CONNECTOR_OPTION, $connection, false );

        $test = geo_tool_connector_fetch_insight( home_url( '/' ), true );
        if ( is_wp_error( $test ) ) {
            /* translators: %s: connection error message. */
            add_settings_error( 'geo-tool-connector', 'test-failed', sprintf( __( 'Code saved, but the connection test failed: %s', 'geo-tool-connector' ), $test->get_error_message() ) );
        } else {
            add_settings_error( 'geo-tool-connector', 'connected', __( 'Connected! The test succeeded and AI visibility insights will appear in the dashboard and page editor.', 'geo-tool-connector' ), 'updated' );
        }
    }
}
add_action( 'admin_init', 'geo_tool_connector_handle_settings_submit' );

/**
 * Optional free live visibility check in WP Admin (only triggered on user click).
 */
function geo_tool_connector_render_free_check() {
    ?>
    <div class="geo-tool-connector-card">
        <h2><?php esc_html_e( 'Optional Live Check: Is your website mentioned in ChatGPT?', 'geo-tool-connector' ); ?></h2>
        <p><?php esc_html_e( 'Ask ChatGPT search a real buyer question about your offering and see whether your website appears in the answer — no account required.', 'geo-tool-connector' ); ?></p>
        <p>
            <?php esc_html_e( 'Starting the check sends your site URL, language, and standard request metadata to geo-tool.com. The service fetches public pages and uses AI providers to run the analysis.', 'geo-tool-connector' ); ?>
            <a href="<?php echo esc_url( geo_tool_connector_legal_url( 'datenschutz' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Privacy policy', 'geo-tool-connector' ); ?></a>
        </p>
        <p>
            <button type="button" class="button button-primary" id="geo-tool-connector-live-check-start">
                <?php /* translators: %s: hostname of this WordPress site. */ ?>
                <?php echo esc_html( sprintf( __( 'Start live check for %s', 'geo-tool-connector' ), wp_parse_url( home_url(), PHP_URL_HOST ) ) ); ?>
            </button>
        </p>
        <div id="geo-tool-connector-live-check-result"></div>
        <p class="geo-tool-connector-card-footer">
            <a class="button" href="<?php echo esc_url( geo_tool_connector_signup_url() ); ?>" target="_blank" rel="noopener">
                <?php esc_html_e( 'Open GEO Tool workspace for this site', 'geo-tool-connector' ); ?> &rarr;
            </a>
        </p>
    </div>
    <?php
}

function geo_tool_connector_render_settings() {
    if ( ! current_user_can( 'manage_options' ) ) {
        return;
    }
    $connection = geo_tool_connector_get_connection();
    ?>
    <div class="wrap">
        <h1><?php esc_html_e( 'GEO Tool Connector', 'geo-tool-connector' ); ?></h1>
        <?php settings_errors( 'geo-tool-connector' ); ?>

        <div class="geo-tool-connector-card">
            <h2><?php esc_html_e( 'Native Page Drafts in Your Website Editor', 'geo-tool-connector' ); ?></h2>
            <p><?php esc_html_e( 'The connector bridge is active. GEO Tool uses your WordPress username and an Application Password to create isolated draft copies with backups — no extra connection code is required for the editor workflow.', 'geo-tool-connector' ); ?></p>
            <ol>
                <li><?php esc_html_e( 'Connect your website in the WordPress settings of your GEO Tool workspace.', 'geo-tool-connector' ); ?></li>
                <li><?php esc_html_e( 'Approve a draft in GEO Tool and prepare an isolated WordPress draft copy (Elementor, Gutenberg, or WPBakery).', 'geo-tool-connector' ); ?></li>
                <li><?php esc_html_e( 'Edit and preview the draft copy in your native editor. Apply updates to the original page only after explicit confirmation.', 'geo-tool-connector' ); ?></li>
            </ol>
            <p class="geo-tool-connector-card-footer">
                <a class="button" href="<?php echo esc_url( admin_url( 'profile.php#application-passwords-section' ) ); ?>">
                    <?php esc_html_e( 'Manage Application Passwords in your profile', 'geo-tool-connector' ); ?>
                </a>
            </p>
        </div>

        <?php if ( ! $connection ) : ?>
            <?php geo_tool_connector_render_free_check(); ?>
        <?php endif; ?>

        <div class="geo-tool-connector-card">
            <h2><?php esc_html_e( 'Connect GEO Tool Workspace (AI Visibility Sync)', 'geo-tool-connector' ); ?></h2>
            <p><?php esc_html_e( 'Copy the connection code from your GEO Tool workspace (Content > WordPress Connection) and paste it below to display saved AI visibility metrics in your dashboard and page editor.', 'geo-tool-connector' ); ?></p>
            <?php if ( $connection ) : ?>
                <p>
                    <strong class="geo-tool-connector-status-ok">&#10003; <?php esc_html_e( 'Connected', 'geo-tool-connector' ); ?></strong>
                    &middot; <?php esc_html_e( 'Workspace', 'geo-tool-connector' ); ?> <code><?php echo esc_html( $connection['workspace_id'] ); ?></code>
                </p>
            <?php endif; ?>
            <p><?php esc_html_e( 'By clicking "Connect & test", you allow WordPress to fetch visibility metrics from geo-tool.com using your workspace ID, connection token, and page URL. You can disconnect at any time.', 'geo-tool-connector' ); ?></p>
            <p>
                <a href="<?php echo esc_url( geo_tool_connector_legal_url( 'datenschutz' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Privacy policy', 'geo-tool-connector' ); ?></a>
                &middot;
                <a href="<?php echo esc_url( geo_tool_connector_legal_url( 'agb' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Terms of service', 'geo-tool-connector' ); ?></a>
            </p>
            <form method="post">
                <?php wp_nonce_field( 'geo_tool_connector_save' ); ?>
                <table class="form-table" role="presentation">
                    <tr>
                        <th scope="row"><label for="geo_tool_connector_code"><?php esc_html_e( 'Connection code', 'geo-tool-connector' ); ?></label></th>
                        <td>
                            <input type="text" class="regular-text code" id="geo_tool_connector_code" name="geo_tool_connector_code" placeholder="geotool_..." autocomplete="off" />
                            <p class="description"><?php esc_html_e( 'Save an empty field to disconnect.', 'geo-tool-connector' ); ?></p>
                        </td>
                    </tr>
                </table>
                <?php submit_button( $connection ? __( 'Update code & test', 'geo-tool-connector' ) : __( 'Connect & test', 'geo-tool-connector' ) ); ?>
            </form>
        </div>

        <?php geo_tool_connector_render_standalone_tools(); ?>
    </div>
    <?php
}

/* --------------------------- Dashboard Widget ---------------------------- */

function geo_tool_connector_register_dashboard_widget() {
    if ( ! current_user_can( 'edit_posts' ) ) {
        return;
    }
    wp_add_dashboard_widget(
        'geo_tool_connector_widget',
        __( 'GEO Tool · AI Visibility', 'geo-tool-connector' ),
        'geo_tool_connector_render_widget'
    );
}
add_action( 'wp_dashboard_setup', 'geo_tool_connector_register_dashboard_widget' );

function geo_tool_connector_render_insight_block( $insight ) {
    if ( is_wp_error( $insight ) ) {
        echo '<p>' . esc_html( $insight->get_error_message() ) . '</p>';
        return;
    }
    $score   = isset( $insight['score'] ) && is_array( $insight['score'] ) ? $insight['score'] : array();
    $checked = isset( $score['checkedPrompts'] ) ? (int) $score['checkedPrompts'] : 0;
    if ( empty( $insight['matched'] ) ) {
        echo '<p>' . esc_html__( 'No tracked buyer questions are assigned to this URL in your workspace yet.', 'geo-tool-connector' ) . '</p>';
        return;
    }
    if ( $checked < 1 ) {
        echo '<p>' . esc_html__( 'Buyer questions linked — no verified AI check yet. Run monitoring in your GEO Tool workspace.', 'geo-tool-connector' ) . '</p>';
        return;
    }
    $mentioned = isset( $score['mentionedPrompts'] ) ? (int) $score['mentionedPrompts'] : 0;
    $rate      = isset( $score['mentionRate'] ) && null !== $score['mentionRate'] ? (int) $score['mentionRate'] : null;
    $best_rank = isset( $score['bestRank'] ) && null !== $score['bestRank'] ? (int) $score['bestRank'] : null;

    /* translators: 1: number of answers mentioning the website, 2: total checked answers. */
    echo '<p><strong>' . esc_html( sprintf( __( 'Mentioned in %1$d of %2$d AI answers', 'geo-tool-connector' ), $mentioned, $checked ) );
    if ( null !== $rate ) {
        echo esc_html( ' (' . $rate . '%)' );
    }
    echo '</strong></p>';
    if ( null !== $best_rank ) {
        /* translators: %d: mention position within an AI answer. */
        echo '<p>' . esc_html( sprintf( __( 'Best mention position: #%d', 'geo-tool-connector' ), $best_rank ) ) . '</p>';
    }
    if ( ! empty( $insight['competitors'] ) && is_array( $insight['competitors'] ) ) {
        echo '<p><strong>' . esc_html__( 'Mentioned instead of you:', 'geo-tool-connector' ) . '</strong></p><ul>';
        foreach ( array_slice( $insight['competitors'], 0, 5 ) as $competitor ) {
            if ( empty( $competitor['name'] ) ) {
                continue;
            }
            echo '<li>' . esc_html( $competitor['name'] ) . ' <span>(' . (int) $competitor['mentions'] . ')</span></li>';
        }
        echo '</ul>';
    }
}

function geo_tool_connector_render_widget() {
    $connection = geo_tool_connector_get_connection();
    if ( ! $connection ) {
        echo '<p>' . esc_html__( 'Check whether your website is mentioned in ChatGPT answers or configure your GEO Tool workspace connection.', 'geo-tool-connector' ) . '</p>';
        echo '<p><a class="button button-primary" href="' . esc_url( admin_url( 'options-general.php?page=geo-tool-connector' ) ) . '">' . esc_html__( 'Open GEO Tool settings', 'geo-tool-connector' ) . '</a></p>';
        return;
    }
    geo_tool_connector_render_insight_block( geo_tool_connector_fetch_insight( home_url( '/' ) ) );
    echo '<p class="description">' . esc_html__( 'Data: verified AI checks from your GEO Tool workspace · cached for 1 hour.', 'geo-tool-connector' ) . '</p>';
}

/* ------------------------ Page Editor Meta Box --------------------------- */

function geo_tool_connector_register_meta_boxes() {
    if ( ! geo_tool_connector_get_connection() ) {
        return;
    }
    foreach ( array( 'page', 'post' ) as $post_type ) {
        add_meta_box(
            'geo_tool_connector_meta',
            __( 'GEO Tool · AI Visibility', 'geo-tool-connector' ),
            'geo_tool_connector_render_meta_box',
            $post_type,
            'side',
            'default'
        );
    }
}
add_action( 'add_meta_boxes', 'geo_tool_connector_register_meta_boxes' );

function geo_tool_connector_render_meta_box( $post ) {
    $permalink = get_permalink( $post );
    if ( ! $permalink ) {
        echo '<p>' . esc_html__( 'This page does not have a public URL yet.', 'geo-tool-connector' ) . '</p>';
        return;
    }
    geo_tool_connector_render_insight_block( geo_tool_connector_fetch_insight( $permalink ) );
}


/* ------------------------- Native Editor Bridge -------------------------- */

define( 'GEO_TOOL_CONNECTOR_EDITOR_META', '_geo_tool_connector_editor' );
define( 'GEO_TOOL_CONNECTOR_ATTEMPT_PREFIX', 'geo_tool_connector_attempt_' );

function geo_tool_connector_editor_error( $code, $status = 409 ) {
    return new WP_Error( $code, $code, array( 'status' => $status ) );
}

function geo_tool_connector_editor_is_supported_post( $post ) {
    return $post instanceof WP_Post && in_array( $post->post_type, array( 'page', 'post' ), true );
}

function geo_tool_connector_editor_can_access_draft( $draft_id, $expected_source_id = null ) {
    $draft_id = absint( $draft_id );
    if ( ! $draft_id ) {
        return geo_tool_connector_editor_error( 'geo_tool_connector_editor_forbidden', 403 );
    }
    $draft = get_post( $draft_id );
    if ( ! geo_tool_connector_editor_is_supported_post( $draft ) || ! current_user_can( 'edit_post', $draft_id ) ) {
        return geo_tool_connector_editor_error( 'geo_tool_connector_editor_forbidden', 403 );
    }
    $record = get_post_meta( $draft_id, GEO_TOOL_CONNECTOR_EDITOR_META, true );
    if ( ! is_array( $record ) || ! isset( $record['owner'], $record['source_id'] ) ) {
        return geo_tool_connector_editor_error( 'geo_tool_connector_editor_not_managed', 403 );
    }
    if ( (int) $record['owner'] !== get_current_user_id() ) {
        return geo_tool_connector_editor_error( 'geo_tool_connector_editor_forbidden', 403 );
    }
    $source_id = absint( $record['source_id'] );
    if ( null !== $expected_source_id && $source_id !== absint( $expected_source_id ) ) {
        return geo_tool_connector_editor_error( 'geo_tool_connector_editor_forbidden', 403 );
    }
    $source = get_post( $source_id );
    if ( ! geo_tool_connector_editor_is_supported_post( $source ) || ! current_user_can( 'edit_post', $source_id ) ) {
        return geo_tool_connector_editor_error( 'geo_tool_connector_editor_forbidden', 403 );
    }
    return $record;
}

function geo_tool_connector_editor_permission_basic() {
    if ( ! is_user_logged_in() ) {
        return geo_tool_connector_editor_error( 'geo_tool_connector_editor_login_required', 401 );
    }
    if ( current_user_can( 'edit_posts' ) || current_user_can( 'edit_pages' ) ) {
        return true;
    }
    return geo_tool_connector_editor_error( 'geo_tool_connector_editor_forbidden', 403 );
}

function geo_tool_connector_editor_permission_source( $request ) {
    if ( ! is_user_logged_in() ) {
        return geo_tool_connector_editor_error( 'geo_tool_connector_editor_login_required', 401 );
    }
    $id   = absint( $request['id'] );
    $post = get_post( $id );
    if ( ! geo_tool_connector_editor_is_supported_post( $post ) || ! current_user_can( 'edit_post', $id ) ) {
        return geo_tool_connector_editor_error( 'geo_tool_connector_editor_forbidden', 403 );
    }
    $record = get_post_meta( $id, GEO_TOOL_CONNECTOR_EDITOR_META, true );
    if ( is_array( $record ) ) {
        $access = geo_tool_connector_editor_can_access_draft( $id );
        if ( is_wp_error( $access ) ) {
            return $access;
        }
    }
    return true;
}

function geo_tool_connector_editor_permission_create( $request ) {
    if ( ! is_user_logged_in() ) {
        return geo_tool_connector_editor_error( 'geo_tool_connector_editor_login_required', 401 );
    }
    $body          = $request->get_json_params();
    $source_id     = absint( is_array( $body ) && isset( $body['sourceId'] ) ? $body['sourceId'] : 0 );
    $source        = get_post( $source_id );
    $post_type_obj = $source ? get_post_type_object( $source->post_type ) : null;
    if ( ! geo_tool_connector_editor_is_supported_post( $source ) || ! $post_type_obj || ! current_user_can( 'edit_post', $source_id ) || ! current_user_can( $post_type_obj->cap->create_posts ) ) {
        return geo_tool_connector_editor_error( 'geo_tool_connector_editor_forbidden', 403 );
    }
    $key = is_array( $body ) && isset( $body['key'] ) ? $body['key'] : '';
    if ( is_string( $key ) && preg_match( '/^[a-f0-9]{64}$/', $key ) ) {
        $existing = get_option( GEO_TOOL_CONNECTOR_ATTEMPT_PREFIX . $key );
        if ( is_array( $existing ) ) {
            if ( ! isset( $existing['owner'], $existing['source_id'] ) || (int) $existing['owner'] !== get_current_user_id() || (int) $existing['source_id'] !== $source_id ) {
                return geo_tool_connector_editor_error( 'geo_tool_connector_editor_forbidden', 403 );
            }
            if ( ! empty( $existing['draft_id'] ) ) {
                $draft_access = geo_tool_connector_editor_can_access_draft( (int) $existing['draft_id'], $source_id );
                if ( is_wp_error( $draft_access ) ) {
                    return $draft_access;
                }
            }
        }
    }
    return true;
}

function geo_tool_connector_editor_permission_draft( $request ) {
    if ( ! is_user_logged_in() ) {
        return geo_tool_connector_editor_error( 'geo_tool_connector_editor_login_required', 401 );
    }
    $access = geo_tool_connector_editor_can_access_draft( absint( $request['id'] ) );
    return is_wp_error( $access ) ? $access : true;
}

function geo_tool_connector_editor_permission_apply( $request ) {
    if ( ! is_user_logged_in() ) {
        return geo_tool_connector_editor_error( 'geo_tool_connector_editor_login_required', 401 );
    }
    $record = geo_tool_connector_editor_can_access_draft( absint( $request['id'] ) );
    if ( is_wp_error( $record ) ) {
        return $record;
    }
    $source        = get_post( absint( $record['source_id'] ) );
    $post_type_obj = $source ? get_post_type_object( $source->post_type ) : null;
    if ( ! $post_type_obj || ! current_user_can( $post_type_obj->cap->publish_posts ) ) {
        return geo_tool_connector_editor_error( 'geo_tool_connector_editor_forbidden', 403 );
    }
    return true;
}

function geo_tool_connector_editor_permission_attempt( $request ) {
    if ( ! is_user_logged_in() ) {
        return geo_tool_connector_editor_error( 'geo_tool_connector_editor_login_required', 401 );
    }
    if ( ! current_user_can( 'edit_posts' ) && ! current_user_can( 'edit_pages' ) ) {
        return geo_tool_connector_editor_error( 'geo_tool_connector_editor_forbidden', 403 );
    }
    $record = get_option( GEO_TOOL_CONNECTOR_ATTEMPT_PREFIX . $request['key'] );
    if ( ! is_array( $record ) ) {
        return true;
    }
    if ( ! isset( $record['owner'], $record['source_id'] ) || (int) $record['owner'] !== get_current_user_id() ) {
        return geo_tool_connector_editor_error( 'geo_tool_connector_editor_forbidden', 403 );
    }
    $source_id = absint( $record['source_id'] );
    $source    = get_post( $source_id );
    if ( ! geo_tool_connector_editor_is_supported_post( $source ) || ! current_user_can( 'edit_post', $source_id ) ) {
        return geo_tool_connector_editor_error( 'geo_tool_connector_editor_forbidden', 403 );
    }
    if ( ! empty( $record['draft_id'] ) ) {
        $draft_access = geo_tool_connector_editor_can_access_draft( (int) $record['draft_id'], $source_id );
        if ( is_wp_error( $draft_access ) ) {
            return $draft_access;
        }
    }
    return true;
}

function geo_tool_connector_editor_meta_keys() {
    return array( '_elementor_data', '_elementor_page_settings', '_elementor_edit_mode', '_elementor_template_type', '_elementor_version', '_wp_page_template', '_thumbnail_id', '_wpb_vc_js_status', '_wpb_shortcodes_custom_css', '_wpb_post_custom_css' );
}

function geo_tool_connector_editor_snapshot( $id ) {
    $post = get_post( $id );
    if ( ! $post ) {
        return array( 'missing' => true );
    }
    $meta = array();
    foreach ( geo_tool_connector_editor_meta_keys() as $key ) {
        if ( metadata_exists( 'post', $id, $key ) ) {
            $meta[ $key ] = get_post_meta( $id, $key, true );
        }
    }
    return array( 'content' => $post->post_content, 'title' => $post->post_title, 'excerpt' => $post->post_excerpt, 'meta' => $meta );
}

function geo_tool_connector_editor_fingerprint( $snapshot ) {
    return hash( 'sha256', wp_json_encode( $snapshot ) );
}

function geo_tool_connector_editor_source( $id ) {
    $post = get_post( $id );
    if ( ! $post ) {
        return geo_tool_connector_editor_error( 'geo_tool_connector_editor_source_missing', 404 );
    }
    $snapshot  = geo_tool_connector_editor_snapshot( $id );
    $elementor = isset( $snapshot['meta']['_elementor_edit_mode'] ) && 'builder' === $snapshot['meta']['_elementor_edit_mode'];
    $editor    = $elementor ? 'elementor' : ( preg_match( '/\[vc_(row|column|section)\b/', $post->post_content ) ? 'wpbakery' : ( has_blocks( $post ) ? 'gutenberg' : 'unsupported' ) );
    $result    = array( 'id' => $id, 'title' => $post->post_title, 'status' => $post->post_status, 'url' => get_permalink( $id ), 'editor' => $editor, 'content' => $post->post_content, 'fingerprint' => geo_tool_connector_editor_fingerprint( $snapshot ), 'modified' => $post->post_modified_gmt );
    if ( $elementor ) {
        if ( ! class_exists( '\Elementor\Plugin' ) ) {
            return geo_tool_connector_editor_error( 'geo_tool_connector_editor_elementor_unavailable' );
        }
        $elements = json_decode( get_post_meta( $id, '_elementor_data', true ), true );
        if ( ! is_array( $elements ) ) {
            return geo_tool_connector_editor_error( 'geo_tool_connector_editor_invalid_elements' );
        }
        $result['elements']       = $elements;
        $result['pageSettings']   = get_post_meta( $id, '_elementor_page_settings', true );
        $result['builderVersion'] = defined( 'ELEMENTOR_VERSION' ) ? ELEMENTOR_VERSION : '';
    }
    return $result;
}

function geo_tool_connector_editor_draft( $id ) {
    $record = geo_tool_connector_editor_can_access_draft( $id );
    if ( is_wp_error( $record ) ) {
        return $record;
    }
    if ( 'ready' !== ( isset( $record['state'] ) ? $record['state'] : '' ) ) {
        return geo_tool_connector_editor_error( 'geo_tool_connector_editor_attempt_pending' );
    }
    $result = geo_tool_connector_editor_source( $id );
    if ( is_wp_error( $result ) ) {
        return $result;
    }
    $result['sourceId'] = (int) $record['source_id'];
    $result['editUrl']  = get_edit_post_link( $id, 'raw' );
    if ( 'elementor' === $result['editor'] ) {
        $document = \Elementor\Plugin::$instance->documents->get( $id );
        if ( ! $document ) {
            return geo_tool_connector_editor_error( 'geo_tool_connector_editor_elementor_unavailable' );
        }
        $result['editUrl'] = $document->get_edit_url();
    }
    $result['previewUrl'] = get_preview_post_link( $id );
    if ( isset( $record['apply']['state'] ) && 'pending' === $record['apply']['state'] ) {
        $current = geo_tool_connector_editor_fingerprint( geo_tool_connector_editor_snapshot( $record['source_id'] ) );
        if ( hash_equals( $record['apply']['draft_fingerprint'], $current ) ) {
            $record['apply']['state']              = 'applied';
            $record['apply']['result_fingerprint'] = $current;
            update_post_meta( $id, GEO_TOOL_CONNECTOR_EDITOR_META, $record );
        }
    }
    $result['applyState']    = isset( $record['apply']['state'] ) ? $record['apply']['state'] : 'none';
    $result['sourceChanged'] = ! hash_equals( $record['source_fingerprint'], geo_tool_connector_editor_fingerprint( geo_tool_connector_editor_snapshot( $record['source_id'] ) ) );
    if ( 'applied' === $result['applyState'] ) {
        $result['appliedMatches'] = hash_equals( $record['apply']['result_fingerprint'], geo_tool_connector_editor_fingerprint( geo_tool_connector_editor_snapshot( $record['source_id'] ) ) );
    }
    return $result;
}

function geo_tool_connector_editor_save_content( $id, $payload, $editor ) {
    if ( 'draft' !== get_post_status( $id ) ) {
        return geo_tool_connector_editor_error( 'geo_tool_connector_editor_draft_required' );
    }
    if ( 'elementor' === $editor ) {
        if ( ! isset( $payload['elements'] ) || ! is_array( $payload['elements'] ) || strlen( wp_json_encode( $payload['elements'] ) ) > 2000000 ) {
            return geo_tool_connector_editor_error( 'geo_tool_connector_editor_invalid_elements', 400 );
        }
        $document = \Elementor\Plugin::$instance->documents->get( $id );
        if ( ! $document || ! $document->save( array( 'elements' => $payload['elements'] ) ) ) {
            return geo_tool_connector_editor_error( 'geo_tool_connector_editor_save_failed', 500 );
        }
    } else {
        if ( ! isset( $payload['content'] ) || ! is_string( $payload['content'] ) || strlen( $payload['content'] ) > 2000000 ) {
            return geo_tool_connector_editor_error( 'geo_tool_connector_editor_invalid_content', 400 );
        }
        $saved = wp_update_post( wp_slash( array( 'ID' => $id, 'post_content' => $payload['content'] ) ), true );
        if ( is_wp_error( $saved ) ) {
            return geo_tool_connector_editor_error( 'geo_tool_connector_editor_save_failed', 500 );
        }
    }
    clean_post_cache( $id );
    return true;
}

function geo_tool_connector_editor_create( $request ) {
    $body          = $request->get_json_params();
    $source_id     = absint( is_array( $body ) && isset( $body['sourceId'] ) ? $body['sourceId'] : 0 );
    $source        = get_post( $source_id );
    $post_type_obj = $source ? get_post_type_object( $source->post_type ) : null;
    $key           = is_array( $body ) && isset( $body['key'] ) ? $body['key'] : '';
    if ( ! geo_tool_connector_editor_is_supported_post( $source ) || ! $post_type_obj || ! current_user_can( 'edit_post', $source_id ) || ! current_user_can( $post_type_obj->cap->create_posts ) ) {
        return geo_tool_connector_editor_error( 'geo_tool_connector_editor_forbidden', 403 );
    }
    if ( ! is_string( $key ) || ! preg_match( '/^[a-f0-9]{64}$/', $key ) ) {
        return geo_tool_connector_editor_error( 'geo_tool_connector_editor_invalid_key', 400 );
    }
    $option   = GEO_TOOL_CONNECTOR_ATTEMPT_PREFIX . $key;
    $existing = get_option( $option );
    if ( is_array( $existing ) ) {
        if ( ! isset( $existing['owner'], $existing['source_id'] ) || (int) $existing['owner'] !== get_current_user_id() || (int) $existing['source_id'] !== $source_id ) {
            return geo_tool_connector_editor_error( 'geo_tool_connector_editor_forbidden', 403 );
        }
        if ( ! empty( $existing['draft_id'] ) ) {
            $draft_access = geo_tool_connector_editor_can_access_draft( (int) $existing['draft_id'], $source_id );
            if ( is_wp_error( $draft_access ) ) {
                return $draft_access;
            }
        }
        return ! empty( $existing['draft_id'] ) && isset( $existing['state'] ) && 'ready' === $existing['state']
            ? geo_tool_connector_editor_draft( (int) $existing['draft_id'] )
            : geo_tool_connector_editor_error( 'geo_tool_connector_editor_attempt_pending' );
    }
    $snapshot    = geo_tool_connector_editor_snapshot( $source_id );
    $fingerprint = geo_tool_connector_editor_fingerprint( $snapshot );
    if ( ! isset( $body['fingerprint'] ) || ! hash_equals( $fingerprint, (string) $body['fingerprint'] ) ) {
        return geo_tool_connector_editor_error( 'geo_tool_connector_editor_source_changed' );
    }
    $info = geo_tool_connector_editor_source( $source_id );
    if ( is_wp_error( $info ) ) {
        return $info;
    }
    if ( 'unsupported' === $info['editor'] ) {
        return geo_tool_connector_editor_error( 'geo_tool_connector_editor_unsupported' );
    }
    // A durable claim precedes remote side effects; retries cannot create a second copy.
    $record = array( 'owner' => get_current_user_id(), 'source_id' => $source_id, 'source_fingerprint' => $fingerprint, 'key' => $key );
    if ( ! add_option( $option, $record, '', false ) ) {
        return geo_tool_connector_editor_error( 'geo_tool_connector_editor_attempt_pending' );
    }
    $id = wp_insert_post( wp_slash( array( 'post_type' => $source->post_type, 'post_status' => 'draft', 'post_title' => $source->post_title, 'post_content' => $source->post_content, 'post_excerpt' => $source->post_excerpt, 'post_author' => get_current_user_id(), 'meta_input' => array( GEO_TOOL_CONNECTOR_EDITOR_META => $record ) ) ), true );
    if ( is_wp_error( $id ) ) {
        return geo_tool_connector_editor_error( 'geo_tool_connector_editor_save_failed', 500 );
    }
    // Store the new id before copying data so an interrupted preparation is recoverable.
    $record['draft_id'] = $id;
    $record['state']    = 'preparing';
    update_option( $option, $record, false );
    update_post_meta( $id, GEO_TOOL_CONNECTOR_EDITOR_META, $record );
    foreach ( $snapshot['meta'] as $meta_key => $value ) {
        update_post_meta( $id, $meta_key, wp_slash( $value ) );
    }
    if ( has_post_thumbnail( $source_id ) ) {
        set_post_thumbnail( $id, get_post_thumbnail_id( $source_id ) );
    }
    $saved = geo_tool_connector_editor_save_content( $id, $body, $info['editor'] );
    if ( is_wp_error( $saved ) ) {
        return $saved;
    }
    $record['state'] = 'ready';
    update_post_meta( $id, GEO_TOOL_CONNECTOR_EDITOR_META, $record );
    update_option( $option, $record, false );
    return geo_tool_connector_editor_draft( $id );
}

function geo_tool_connector_editor_apply( $request ) {
    global $wpdb;
    $id     = absint( $request['id'] );
    $record = geo_tool_connector_editor_can_access_draft( $id );
    if ( is_wp_error( $record ) ) {
        return $record;
    }
    $body = $request->get_json_params();
    if ( ! isset( $record['state'] ) || 'ready' !== $record['state'] ) {
        return geo_tool_connector_editor_error( 'geo_tool_connector_editor_not_managed', 403 );
    }
    $source_id     = (int) $record['source_id'];
    $source        = get_post( $source_id );
    $post_type_obj = $source ? get_post_type_object( $source->post_type ) : null;
    if ( ! $source || ! $post_type_obj || ! current_user_can( 'edit_post', $source_id ) || ! current_user_can( $post_type_obj->cap->publish_posts ) ) {
        return geo_tool_connector_editor_error( 'geo_tool_connector_editor_forbidden', 403 );
    }
    if ( true !== ( is_array( $body ) && isset( $body['confirmPublish'] ) ? $body['confirmPublish'] : false ) ) {
        return geo_tool_connector_editor_error( 'geo_tool_connector_editor_confirmation_required' );
    }
    $lock_key = 'geo_tool_connector_lock_' . md5( $wpdb->prefix . $source_id );
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- A database advisory lock must be acquired atomically and cannot be cached.
    if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 0)', $lock_key ) ) ) {
        return geo_tool_connector_editor_error( 'geo_tool_connector_editor_busy' );
    }
    try {
        $record = get_post_meta( $id, GEO_TOOL_CONNECTOR_EDITOR_META, true );
        if ( isset( $record['apply'] ) ) {
            // Recover an acknowledged write after a lost response without writing again.
            $current_fingerprint = geo_tool_connector_editor_fingerprint( geo_tool_connector_editor_snapshot( $source_id ) );
            if ( 'pending' === $record['apply']['state'] && hash_equals( $record['apply']['draft_fingerprint'], $current_fingerprint ) ) {
                $record['apply']['state']              = 'applied';
                $record['apply']['result_fingerprint'] = $current_fingerprint;
                update_post_meta( $id, GEO_TOOL_CONNECTOR_EDITOR_META, $record );
            }
            return geo_tool_connector_editor_draft( $id );
        }
        if ( 'draft' !== get_post_status( $id ) || 'publish' !== get_post_status( $source_id ) ) {
            return geo_tool_connector_editor_error( 'geo_tool_connector_editor_draft_required' );
        }
        $draft    = geo_tool_connector_editor_snapshot( $id );
        $original = geo_tool_connector_editor_snapshot( $source_id );
        if ( ! isset( $body['fingerprint'] ) || ! hash_equals( geo_tool_connector_editor_fingerprint( $draft ), (string) $body['fingerprint'] ) ) {
            return geo_tool_connector_editor_error( 'geo_tool_connector_editor_draft_changed' );
        }
        if ( ! hash_equals( $record['source_fingerprint'], geo_tool_connector_editor_fingerprint( $original ) ) ) {
            return geo_tool_connector_editor_error( 'geo_tool_connector_editor_source_changed' );
        }
        require_once ABSPATH . 'wp-admin/includes/post.php';
        if ( wp_check_post_lock( $source_id ) ) {
            return geo_tool_connector_editor_error( 'geo_tool_connector_editor_source_locked' );
        }
        $record['apply'] = array( 'state' => 'pending', 'original' => $original, 'created_at' => gmdate( 'c' ), 'draft_fingerprint' => geo_tool_connector_editor_fingerprint( $draft ) );
        // Backup includes native builder metadata, not merely rendered HTML.
        if ( ! update_post_meta( $id, GEO_TOOL_CONNECTOR_EDITOR_META, $record ) ) {
            return geo_tool_connector_editor_error( 'geo_tool_connector_editor_backup_failed', 500 );
        }
        $result = wp_update_post( wp_slash( array( 'ID' => $source_id, 'post_content' => $draft['content'], 'post_title' => $draft['title'], 'post_excerpt' => $draft['excerpt'] ) ), true );
        if ( is_wp_error( $result ) ) {
            return geo_tool_connector_editor_error( 'geo_tool_connector_editor_apply_uncertain', 500 );
        }
        foreach ( geo_tool_connector_editor_meta_keys() as $key ) {
            if ( array_key_exists( $key, $draft['meta'] ) ) {
                update_post_meta( $source_id, $key, wp_slash( $draft['meta'][ $key ] ) );
            } else {
                delete_post_meta( $source_id, $key );
            }
        }
        if ( isset( $draft['meta']['_elementor_edit_mode'] ) && 'builder' === $draft['meta']['_elementor_edit_mode'] ) {
            $document = \Elementor\Plugin::$instance->documents->get( $source_id );
            if ( ! $document || ! $document->save( array( 'elements' => json_decode( $draft['meta']['_elementor_data'], true ) ) ) ) {
                return geo_tool_connector_editor_error( 'geo_tool_connector_editor_apply_uncertain', 500 );
            }
        }
        clean_post_cache( $source_id );
        $current = geo_tool_connector_editor_snapshot( $source_id );
        // Engine normalization was already applied when saving the draft.
        if ( geo_tool_connector_editor_fingerprint( $current ) !== geo_tool_connector_editor_fingerprint( $draft ) ) {
            return geo_tool_connector_editor_error( 'geo_tool_connector_editor_apply_uncertain', 500 );
        }
        $record['apply']['state']              = 'applied';
        $record['apply']['result_fingerprint'] = geo_tool_connector_editor_fingerprint( $current );
        update_post_meta( $id, GEO_TOOL_CONNECTOR_EDITOR_META, $record );
        return geo_tool_connector_editor_draft( $id );
    } finally {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Release the same live advisory lock; caching would break mutual exclusion.
        $wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock_key ) );
    }
}

function geo_tool_connector_editor_capabilities() {
    return array( 'protocol' => 1, 'elementor' => class_exists( '\Elementor\Plugin' ) );
}

function geo_tool_connector_editor_get_source( $request ) {
    return geo_tool_connector_editor_source( absint( $request['id'] ) );
}

function geo_tool_connector_editor_get_draft( $request ) {
    return geo_tool_connector_editor_draft( absint( $request['id'] ) );
}

function geo_tool_connector_editor_get_backup( $request ) {
    $record = get_post_meta( absint( $request['id'] ), GEO_TOOL_CONNECTOR_EDITOR_META, true );
    return is_array( $record ) && isset( $record['apply']['original'] )
        ? $record['apply']['original']
        : geo_tool_connector_editor_error( 'geo_tool_connector_editor_backup_missing', 404 );
}

function geo_tool_connector_editor_get_attempt( $request ) {
    $record = get_option( GEO_TOOL_CONNECTOR_ATTEMPT_PREFIX . $request['key'] );
    if ( ! is_array( $record ) ) {
        return geo_tool_connector_editor_error( 'geo_tool_connector_editor_attempt_missing', 404 );
    }
    if ( ! isset( $record['owner'], $record['source_id'] ) || (int) $record['owner'] !== get_current_user_id() || ! current_user_can( 'edit_post', absint( $record['source_id'] ) ) ) {
        return geo_tool_connector_editor_error( 'geo_tool_connector_editor_forbidden', 403 );
    }
    if ( empty( $record['draft_id'] ) || 'ready' !== ( isset( $record['state'] ) ? $record['state'] : '' ) ) {
        return geo_tool_connector_editor_error( 'geo_tool_connector_editor_attempt_pending' );
    }
    return geo_tool_connector_editor_draft( (int) $record['draft_id'] );
}

function geo_tool_connector_editor_register_routes() {
    register_rest_route(
        GEO_TOOL_CONNECTOR_REST_NAMESPACE,
        '/editor/capabilities',
        array(
            'methods'             => WP_REST_Server::READABLE,
            'permission_callback' => 'geo_tool_connector_editor_permission_basic',
            'callback'            => 'geo_tool_connector_editor_capabilities',
        )
    );
    register_rest_route(
        GEO_TOOL_CONNECTOR_REST_NAMESPACE,
        '/editor/source/(?P<id>\d+)',
        array(
            'methods'             => WP_REST_Server::READABLE,
            'permission_callback' => 'geo_tool_connector_editor_permission_source',
            'callback'            => 'geo_tool_connector_editor_get_source',
        )
    );
    register_rest_route(
        GEO_TOOL_CONNECTOR_REST_NAMESPACE,
        '/editor/drafts',
        array(
            'methods'             => WP_REST_Server::CREATABLE,
            'permission_callback' => 'geo_tool_connector_editor_permission_create',
            'callback'            => 'geo_tool_connector_editor_create',
        )
    );
    register_rest_route(
        GEO_TOOL_CONNECTOR_REST_NAMESPACE,
        '/editor/drafts/(?P<id>\d+)',
        array(
            'methods'             => WP_REST_Server::READABLE,
            'permission_callback' => 'geo_tool_connector_editor_permission_draft',
            'callback'            => 'geo_tool_connector_editor_get_draft',
        )
    );
    register_rest_route(
        GEO_TOOL_CONNECTOR_REST_NAMESPACE,
        '/editor/drafts/(?P<id>\d+)/apply',
        array(
            'methods'             => WP_REST_Server::CREATABLE,
            'permission_callback' => 'geo_tool_connector_editor_permission_apply',
            'callback'            => 'geo_tool_connector_editor_apply',
        )
    );
    register_rest_route(
        GEO_TOOL_CONNECTOR_REST_NAMESPACE,
        '/editor/drafts/(?P<id>\d+)/backup',
        array(
            'methods'             => WP_REST_Server::READABLE,
            'permission_callback' => 'geo_tool_connector_editor_permission_draft',
            'callback'            => 'geo_tool_connector_editor_get_backup',
        )
    );
    register_rest_route(
        GEO_TOOL_CONNECTOR_REST_NAMESPACE,
        '/editor/attempts/(?P<key>[a-f0-9]{64})',
        array(
            'methods'             => WP_REST_Server::READABLE,
            'permission_callback' => 'geo_tool_connector_editor_permission_attempt',
            'callback'            => 'geo_tool_connector_editor_get_attempt',
        )
    );
}
add_action( 'rest_api_init', 'geo_tool_connector_editor_register_routes' );


/* ---------------------- Standalone Local GEO Features ---------------------- */

define( 'GEO_TOOL_CONNECTOR_LLMS_OPTION', 'geo_tool_connector_llms_txt' );
define( 'GEO_TOOL_CONNECTOR_AGENT_OPTION', 'geo_tool_connector_agent_discovery' );

function geo_tool_connector_get_llms_settings() {
    $raw = get_option( GEO_TOOL_CONNECTOR_LLMS_OPTION, array() );
    if ( ! is_array( $raw ) ) {
        $raw = array();
    }
    return array(
        'enabled' => ! empty( $raw['enabled'] ),
        'content' => isset( $raw['content'] ) && is_string( $raw['content'] ) ? $raw['content'] : '',
    );
}

function geo_tool_connector_get_agent_settings() {
    $raw = get_option( GEO_TOOL_CONNECTOR_AGENT_OPTION, array() );
    if ( ! is_array( $raw ) ) {
        $raw = array();
    }
    return array(
        'enabled' => ! empty( $raw['enabled'] ),
    );
}

/** Decode entities and strip tags so plain-text outputs show "&" instead of "&#038;". */
function geo_tool_connector_plain_text( $text ) {
    $text = html_entity_decode( wp_strip_all_tags( (string) $text ), ENT_QUOTES, 'UTF-8' );
    $collapsed = preg_replace( '/\s+/u', ' ', $text );
    if ( null === $collapsed ) {
        // Invalid UTF-8: fall back to a byte-based collapse instead of dropping the text.
        $collapsed = preg_replace( '/\s+/', ' ', $text );
    }
    return trim( (string) $collapsed );
}

/** Multibyte-safe plain excerpt (never cuts a UTF-8 character in half). */
function geo_tool_connector_plain_excerpt( $post, $max_chars ) {
    $text = has_excerpt( $post ) ? $post->post_excerpt : strip_shortcodes( $post->post_content );
    $text = geo_tool_connector_plain_text( $text );
    if ( mb_strlen( $text, 'UTF-8' ) > $max_chars ) {
        $text = rtrim( mb_substr( $text, 0, $max_chars - 1, 'UTF-8' ) ) . '...';
    }
    return $text;
}

function geo_tool_connector_build_starter_llms_txt() {
    $site_name = geo_tool_connector_plain_text( get_bloginfo( 'name' ) );
    if ( '' === $site_name ) {
        $site_name = (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST );
    }
    $tagline = geo_tool_connector_plain_text( get_bloginfo( 'description' ) );

    $lines   = array();
    $lines[] = '# ' . $site_name;
    $lines[] = '';
    if ( '' !== $tagline ) {
        $lines[] = '> ' . $tagline;
        $lines[] = '';
    }
    $lines[] = 'Website: ' . esc_url_raw( home_url( '/' ) );
    $lines[] = '';
    $lines[] = '## Key Pages';

    $posts = get_posts(
        array(
            'post_type'      => array( 'page', 'post' ),
            'post_status'    => 'publish',
            'has_password'   => false,
            'posts_per_page' => 12,
            'orderby'        => 'menu_order date',
            'order'          => 'DESC',
            'no_found_rows'  => true,
        )
    );

    if ( ! empty( $posts ) ) {
        foreach ( $posts as $item ) {
            $title = geo_tool_connector_plain_text( get_the_title( $item ) );
            $url   = get_permalink( $item );
            if ( '' === $title || ! $url ) {
                continue;
            }
            $excerpt = geo_tool_connector_plain_excerpt( $item, 140 );
            $entry = '- [' . $title . '](' . esc_url_raw( $url ) . ')';
            if ( '' !== $excerpt ) {
                $entry .= ': ' . $excerpt;
            }
            $lines[] = $entry;
        }
    } else {
        $lines[] = '- [' . $site_name . '](' . esc_url_raw( home_url( '/' ) ) . ')';
    }

    return implode( "\n", $lines ) . "\n";
}

function geo_tool_connector_get_local_robots_txt() {
    $physical_path = ABSPATH . 'robots.txt';
    if ( file_exists( $physical_path ) && is_readable( $physical_path ) ) {
        if ( ! function_exists( 'WP_Filesystem' ) ) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
        }
        global $wp_filesystem;
        if ( WP_Filesystem() && $wp_filesystem && $wp_filesystem->exists( $physical_path ) ) {
            $contents = $wp_filesystem->get_contents( $physical_path );
            if ( is_string( $contents ) && '' !== trim( $contents ) ) {
                return array(
                    'source'  => 'file',
                    'content' => $contents,
                );
            }
        }
    }

    $public  = (string) get_option( 'blog_public', '1' );
    $default = "User-agent: *\n";
    if ( '0' === $public ) {
        $default .= "Disallow: /\n";
    } else {
        $site_url = wp_parse_url( home_url() );
        $path     = ! empty( $site_url['path'] ) ? $site_url['path'] : '';
        $default .= 'Disallow: ' . $path . "/wp-admin/\n";
        $default .= 'Allow: ' . $path . "/wp-admin/admin-ajax.php\n";
    }
    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Applying core WordPress robots_txt filter.
    $virtual = apply_filters( 'robots_txt', $default, $public );
    return array(
        'source'  => 'virtual',
        'content' => is_string( $virtual ) ? $virtual : $default,
    );
}

/**
 * RFC 9309 multi-User-agent robots.txt evaluator for root path "/" access.
 *
 * @param string $robots_txt Raw robots.txt content.
 * @param string $bot_name   Crawler User-agent token (e.g. "PerplexityBot").
 * @return string 'blocked' | 'allowed'
 */
function geo_tool_connector_parse_robots_for_bot( $robots_txt, $bot_name ) {
    $lines     = preg_split( '/\r\n|\r|\n/', (string) $robots_txt );
    $groups    = array();
    $current   = array(
        'agents' => array(),
        'rules'  => array(),
    );
    $seen_rule = false;

    foreach ( $lines as $raw_line ) {
        $hash_pos = strpos( $raw_line, '#' );
        if ( false !== $hash_pos ) {
            $raw_line = substr( $raw_line, 0, $hash_pos );
        }
        $line = trim( $raw_line );
        if ( '' === $line ) {
            if ( ! empty( $current['agents'] ) && $seen_rule ) {
                $groups[]  = $current;
                $current   = array( 'agents' => array(), 'rules' => array() );
                $seen_rule = false;
            }
            continue;
        }

        $colon_pos = strpos( $line, ':' );
        if ( false === $colon_pos ) {
            continue;
        }
        $field = strtolower( trim( substr( $line, 0, $colon_pos ) ) );
        $value = trim( substr( $line, $colon_pos + 1 ) );

        if ( 'user-agent' === $field ) {
            if ( $seen_rule && ! empty( $current['agents'] ) ) {
                $groups[]  = $current;
                $current   = array( 'agents' => array(), 'rules' => array() );
                $seen_rule = false;
            }
            if ( '' !== $value ) {
                $current['agents'][] = strtolower( $value );
            }
        } elseif ( 'allow' === $field || 'disallow' === $field ) {
            if ( ! empty( $current['agents'] ) ) {
                $seen_rule          = true;
                $current['rules'][] = array(
                    'type' => $field,
                    'path' => $value,
                );
            }
        }
    }

    if ( ! empty( $current['agents'] ) ) {
        $groups[] = $current;
    }

    $needle         = strtolower( trim( (string) $bot_name ) );
    $specific_rules = array();
    $wildcard_rules = array();

    foreach ( $groups as $group ) {
        $has_specific = false;
        $has_wildcard = false;
        foreach ( $group['agents'] as $agent ) {
            if ( '*' === $agent ) {
                $has_wildcard = true;
            } elseif ( $agent === $needle || false !== strpos( $needle, $agent ) ) {
                $has_specific = true;
            }
        }
        if ( $has_specific ) {
            $specific_rules = array_merge( $specific_rules, $group['rules'] );
        } elseif ( $has_wildcard ) {
            $wildcard_rules = array_merge( $wildcard_rules, $group['rules'] );
        }
    }

    $active_rules = ! empty( $specific_rules ) ? $specific_rules : $wildcard_rules;
    $best_len     = -1;
    $best_type    = 'allow';

    foreach ( $active_rules as $rule ) {
        $pattern = (string) $rule['path'];
        if ( '' === $pattern ) {
            continue;
        }
        $clean_pattern = rtrim( $pattern, '$' );
        $matches_root  = ( '/' === $clean_pattern || '/*' === $clean_pattern || '/*' === $pattern );
        if ( ! $matches_root ) {
            continue;
        }
        $len = strlen( $pattern );
        if ( $len > $best_len || ( $len === $best_len && 'allow' === $rule['type'] ) ) {
            $best_len  = $len;
            $best_type = $rule['type'];
        }
    }

    return 'disallow' === $best_type ? 'blocked' : 'allowed';
}

function geo_tool_connector_audit_ai_crawlers() {
    $robots_data = geo_tool_connector_get_local_robots_txt();
    $crawlers    = array(
        'GPTBot'            => 'OpenAI Training / GPTBot',
        'OAI-SearchBot'     => 'ChatGPT Search / OAI-SearchBot',
        'ClaudeBot'         => 'Anthropic / ClaudeBot',
        'PerplexityBot'     => 'Perplexity / PerplexityBot',
        'Google-Extended'   => 'Google Gemini / Google-Extended',
        'Applebot-Extended' => 'Apple Intelligence / Applebot-Extended',
    );
    $results = array();
    foreach ( $crawlers as $bot => $label ) {
        $results[] = array(
            'bot'    => $bot,
            'label'  => $label,
            'status' => geo_tool_connector_parse_robots_for_bot( $robots_data['content'], $bot ),
        );
    }
    return array(
        'source'      => $robots_data['source'],
        'blog_public' => (string) get_option( 'blog_public', '1' ),
        'crawlers'    => $results,
    );
}

function geo_tool_connector_agent_search_payload( $query = '', $limit = 5 ) {
    $clean_query = mb_substr( sanitize_text_field( (string) $query ), 0, 120, 'UTF-8' );
    $clean_limit = absint( $limit );
    if ( $clean_limit < 1 ) {
        $clean_limit = 5;
    } elseif ( $clean_limit > 10 ) {
        $clean_limit = 10;
    }

    $args = array(
        'post_type'      => array( 'page', 'post' ),
        'post_status'    => 'publish',
        'has_password'   => false,
        'posts_per_page' => $clean_limit,
        'orderby'        => '' !== $clean_query ? 'relevance' : 'modified',
        'order'          => 'DESC',
        'no_found_rows'  => true,
    );
    if ( '' !== $clean_query ) {
        $args['s'] = $clean_query;
    }

    $q       = new WP_Query( $args );
    $results = array();
    if ( $q->have_posts() ) {
        foreach ( $q->posts as $post ) {
            $excerpt = geo_tool_connector_plain_excerpt( $post, 220 );
            $results[] = array(
                'title'    => geo_tool_connector_plain_text( get_the_title( $post ) ),
                'url'      => esc_url_raw( get_permalink( $post ) ),
                'type'     => $post->post_type,
                'excerpt'  => $excerpt,
                'modified' => get_post_modified_time( 'c', true, $post ),
            );
        }
    }

    $llms = geo_tool_connector_get_llms_settings();
    return array(
        'version'  => '1.0',
        'site'     => array(
            'name'        => html_entity_decode( wp_strip_all_tags( (string) get_bloginfo( 'name' ) ), ENT_QUOTES, 'UTF-8' ),
            'description' => html_entity_decode( wp_strip_all_tags( (string) get_bloginfo( 'description' ) ), ENT_QUOTES, 'UTF-8' ),
            'url'         => esc_url_raw( home_url( '/' ) ),
        ),
        'endpoint' => esc_url_raw( rest_url( GEO_TOOL_CONNECTOR_REST_NAMESPACE . '/agent-search' ) ),
        'llms_txt' => ( $llms['enabled'] && '' !== trim( $llms['content'] ) ) ? esc_url_raw( home_url( '/llms.txt' ) ) : null,
        'query'    => $clean_query,
        'results'  => $results,
    );
}

function geo_tool_connector_handle_agent_search( $request ) {
    $agent = geo_tool_connector_get_agent_settings();
    if ( ! $agent['enabled'] ) {
        return new WP_Error(
            'geo_tool_connector_agent_discovery_disabled',
            __( 'Agent Discovery is not enabled in the plugin settings.', 'geo-tool-connector' ),
            array( 'status' => 404 )
        );
    }
    return rest_ensure_response(
        geo_tool_connector_agent_search_payload(
            $request->get_param( 'q' ),
            $request->get_param( 'limit' )
        )
    );
}

function geo_tool_connector_register_agent_search_route() {
    register_rest_route(
        GEO_TOOL_CONNECTOR_REST_NAMESPACE,
        '/agent-search',
        array(
            'methods'             => WP_REST_Server::READABLE,
            'permission_callback' => '__return_true',
            'args'                => array(
                'q'     => array(
                    'type'              => 'string',
                    'required'          => false,
                    'sanitize_callback' => 'sanitize_text_field',
                ),
                'limit' => array(
                    'type'              => 'integer',
                    'required'          => false,
                    'default'           => 5,
                    'sanitize_callback' => 'absint',
                ),
            ),
            'callback'            => 'geo_tool_connector_handle_agent_search',
        )
    );
}
add_action( 'rest_api_init', 'geo_tool_connector_register_agent_search_route' );

function geo_tool_connector_serve_virtual_endpoints() {
    if ( is_admin() || empty( $_SERVER['REQUEST_URI'] ) ) {
        return;
    }
    $request_path = wp_parse_url( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ), PHP_URL_PATH );
    if ( ! is_string( $request_path ) ) {
        return;
    }

    $llms_path = wp_parse_url( home_url( '/llms.txt' ), PHP_URL_PATH );
    if ( is_string( $llms_path ) && $request_path === $llms_path ) {
        $llms = geo_tool_connector_get_llms_settings();
        if ( $llms['enabled'] && '' !== trim( $llms['content'] ) ) {
            status_header( 200 );
            header( 'Content-Type: text/markdown; charset=utf-8' );
            header( 'X-Content-Type-Options: nosniff' );
            header( 'X-Robots-Tag: noindex' );
            header( 'Cache-Control: public, max-age=3600' );
            echo wp_strip_all_tags( $llms['content'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Plain text/markdown response body served with text/markdown and nosniff headers.
            exit;
        }
    }

    $well_known_path = wp_parse_url( home_url( '/.well-known/search' ), PHP_URL_PATH );
    if ( is_string( $well_known_path ) && $request_path === $well_known_path ) {
        $agent = geo_tool_connector_get_agent_settings();
        if ( $agent['enabled'] ) {
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public read-only discovery endpoint.
            $q = isset( $_GET['q'] ) ? sanitize_text_field( wp_unslash( $_GET['q'] ) ) : '';
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public read-only discovery endpoint.
            $limit = isset( $_GET['limit'] ) ? absint( $_GET['limit'] ) : 5;
            header( 'Cache-Control: public, max-age=300' );
            wp_send_json( geo_tool_connector_agent_search_payload( $q, $limit ), 200 );
        }
    }
}
add_action( 'template_redirect', 'geo_tool_connector_serve_virtual_endpoints', 1 );

function geo_tool_connector_render_discovery_head() {
    $agent = geo_tool_connector_get_agent_settings();
    $llms  = geo_tool_connector_get_llms_settings();

    if ( $agent['enabled'] ) {
        $endpoint = rest_url( GEO_TOOL_CONNECTOR_REST_NAMESPACE . '/agent-search' );
        echo '<link rel="alternate" type="application/json" href="' . esc_url( $endpoint ) . '" title="Agent Search" />' . "\n";
        echo '<meta name="agent:endpoint" content="' . esc_url( $endpoint ) . '" />' . "\n";
    }
    if ( $llms['enabled'] && '' !== trim( $llms['content'] ) ) {
        echo '<link rel="alternate" type="text/markdown" href="' . esc_url( home_url( '/llms.txt' ) ) . '" title="llms.txt" />' . "\n";
    }
}
add_action( 'wp_head', 'geo_tool_connector_render_discovery_head', 20 );

function geo_tool_connector_handle_standalone_submit() {
    if ( ! current_user_can( 'manage_options' ) ) {
        return;
    }
    if ( isset( $_POST['geo_tool_connector_generate_llms'] ) && check_admin_referer( 'geo_tool_connector_standalone_save' ) ) {
        $current = geo_tool_connector_get_llms_settings();
        update_option(
            GEO_TOOL_CONNECTOR_LLMS_OPTION,
            array(
                'enabled' => $current['enabled'],
                'content' => geo_tool_connector_build_starter_llms_txt(),
            ),
            false
        );
        add_settings_error( 'geo-tool-connector', 'llms-generated', __( 'Starter llms.txt generated from your published pages and posts. Review the text and enable delivery when ready.', 'geo-tool-connector' ), 'updated' );
        return;
    }

    if ( isset( $_POST['geo_tool_connector_standalone_submit'] ) && check_admin_referer( 'geo_tool_connector_standalone_save' ) ) {
        $llms_enabled  = ! empty( $_POST['geo_tool_connector_llms_enabled'] );
        $llms_content  = isset( $_POST['geo_tool_connector_llms_content'] ) ? sanitize_textarea_field( wp_unslash( $_POST['geo_tool_connector_llms_content'] ) ) : '';
        $agent_enabled = ! empty( $_POST['geo_tool_connector_agent_enabled'] );

        update_option(
            GEO_TOOL_CONNECTOR_LLMS_OPTION,
            array(
                'enabled' => $llms_enabled,
                'content' => $llms_content,
            ),
            false
        );
        update_option(
            GEO_TOOL_CONNECTOR_AGENT_OPTION,
            array(
                'enabled' => $agent_enabled,
            ),
            false
        );
        add_settings_error( 'geo-tool-connector', 'standalone-saved', __( 'Local AI readiness settings saved.', 'geo-tool-connector' ), 'updated' );
    }
}
add_action( 'admin_init', 'geo_tool_connector_handle_standalone_submit' );

function geo_tool_connector_render_standalone_tools() {
    $llms                = geo_tool_connector_get_llms_settings();
    $agent               = geo_tool_connector_get_agent_settings();
    $audit               = geo_tool_connector_audit_ai_crawlers();
    $llms_exists_on_disk = file_exists( ABSPATH . 'llms.txt' );
    $wk_exists_on_disk   = file_exists( ABSPATH . '.well-known/search' );
    ?>
    <div class="geo-tool-connector-section">
        <div class="geo-tool-connector-card">
            <h2><?php esc_html_e( 'Local AI Crawler Audit (robots.txt)', 'geo-tool-connector' ); ?></h2>
            <p class="description">
                <?php
                if ( 'file' === $audit['source'] ) {
                    esc_html_e( 'Source: physical robots.txt in your WordPress root. Evaluated 100% locally.', 'geo-tool-connector' );
                } else {
                    esc_html_e( 'Source: virtual WordPress robots.txt. Evaluated 100% locally.', 'geo-tool-connector' );
                }
                ?>
            </p>
            <?php if ( '0' === $audit['blog_public'] ) : ?>
                <p class="geo-tool-connector-status-bad"><?php esc_html_e( 'Notice: "Discourage search engines from indexing this site" is enabled under Settings > Reading.', 'geo-tool-connector' ); ?></p>
            <?php endif; ?>
            <table class="widefat striped geo-tool-connector-table">
                <thead>
                    <tr>
                        <th><?php esc_html_e( 'Crawler', 'geo-tool-connector' ); ?></th>
                        <th><?php esc_html_e( 'System', 'geo-tool-connector' ); ?></th>
                        <th><?php esc_html_e( 'Status', 'geo-tool-connector' ); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ( $audit['crawlers'] as $row ) : ?>
                        <tr>
                            <td><code><?php echo esc_html( $row['bot'] ); ?></code></td>
                            <td><?php echo esc_html( $row['label'] ); ?></td>
                            <td>
                                <?php if ( 'blocked' === $row['status'] ) : ?>
                                    <span class="geo-tool-connector-status-bad">&#10007; <?php esc_html_e( 'Blocked', 'geo-tool-connector' ); ?></span>
                                <?php else : ?>
                                    <span class="geo-tool-connector-status-ok">&#10003; <?php esc_html_e( 'Allowed', 'geo-tool-connector' ); ?></span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <div class="geo-tool-connector-card">
            <h2><?php esc_html_e( 'Local AI Discovery Utilities (Optional)', 'geo-tool-connector' ); ?></h2>
            <p><?php esc_html_e( 'These optional utilities run completely locally in your WordPress database without an external account or outbound requests.', 'geo-tool-connector' ); ?></p>
            <form method="post">
                <?php wp_nonce_field( 'geo_tool_connector_standalone_save' ); ?>
                <table class="form-table" role="presentation">
                    <tr>
                        <th scope="row"><?php esc_html_e( 'Agent Discovery (/.well-known/search)', 'geo-tool-connector' ); ?></th>
                        <td>
                            <label>
                                <input type="checkbox" name="geo_tool_connector_agent_enabled" value="1" <?php checked( $agent['enabled'] ); ?> />
                                <?php esc_html_e( 'Enable public read-only JSON search for AI agents', 'geo-tool-connector' ); ?>
                            </label>
                            <p class="description">
                                <?php
                                echo wp_kses(
                                    sprintf(
                                        /* translators: 1: REST search endpoint URL, 2: .well-known/search URL. */
                                        __( 'Enables the local endpoint %1$s and %2$s plus discovery tags in the HTML head (published non-passworded pages only, no external links).', 'geo-tool-connector' ),
                                        '<code>' . esc_html( rest_url( GEO_TOOL_CONNECTOR_REST_NAMESPACE . '/agent-search' ) ) . '</code>',
                                        '<code>' . esc_html( home_url( '/.well-known/search' ) ) . '</code>'
                                    ),
                                    array( 'code' => array() )
                                );
                                ?>
                            </p>
                            <?php if ( $wk_exists_on_disk ) : ?>
                                <p class="description geo-tool-connector-warning"><?php esc_html_e( 'Notice: a physical .well-known/search file already exists on the server and may take precedence.', 'geo-tool-connector' ); ?></p>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e( 'Virtual /llms.txt', 'geo-tool-connector' ); ?></th>
                        <td>
                            <label>
                                <input type="checkbox" name="geo_tool_connector_llms_enabled" value="1" <?php checked( $llms['enabled'] ); ?> />
                                <?php
                                echo wp_kses(
                                    sprintf(
                                        /* translators: %s: clickable link to the site's /llms.txt URL. */
                                        __( 'Serve llms.txt at %s', 'geo-tool-connector' ),
                                        '<a href="' . esc_url( home_url( '/llms.txt' ) ) . '" target="_blank" rel="noopener"><code>' . esc_html( home_url( '/llms.txt' ) ) . '</code></a>'
                                    ),
                                    array(
                                        'a'    => array(
                                            'href'   => array(),
                                            'target' => array(),
                                            'rel'    => array(),
                                        ),
                                        'code' => array(),
                                    )
                                );
                                ?>
                            </label>
                            <?php if ( $llms_exists_on_disk ) : ?>
                                <p class="description geo-tool-connector-warning"><?php esc_html_e( 'Notice: a physical llms.txt file already exists on the server and may take precedence.', 'geo-tool-connector' ); ?></p>
                            <?php endif; ?>
                            <p class="geo-tool-connector-field-gap">
                                <textarea name="geo_tool_connector_llms_content" rows="8" class="large-text code" placeholder="# Website Name&#10;&#10;&gt; Short summary..."><?php echo esc_textarea( $llms['content'] ); ?></textarea>
                            </p>
                            <p>
                                <button type="submit" name="geo_tool_connector_generate_llms" value="1" class="button">
                                    <?php esc_html_e( 'Generate starter llms.txt from published pages', 'geo-tool-connector' ); ?>
                                </button>
                            </p>
                        </td>
                    </tr>
                </table>
                <p class="submit">
                    <button type="submit" name="geo_tool_connector_standalone_submit" value="1" class="button button-primary">
                        <?php esc_html_e( 'Save local AI readiness settings', 'geo-tool-connector' ); ?>
                    </button>
                </p>
            </form>
        </div>
    </div>
    <?php
}


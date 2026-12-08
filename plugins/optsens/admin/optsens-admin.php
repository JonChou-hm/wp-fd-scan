<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Register Settings
 */
function optsens_register_settings() {
    register_setting(
        OPTSENS_SETTINGS_GROUP,
        OPTSENS_OPTION_KEY,
        array(
            'sanitize_callback' => 'optsens_sanitize_site_id',
            'type'              => 'string',
            'default'           => '',
        )
    );
}
add_action( 'admin_init', 'optsens_register_settings' );

/**
 * Sanitize + validate site_id format on save.
 * Format: hex string, 5 to 128 chars. Rejects anything else early.
 */
function optsens_sanitize_site_id( $value ) {
    $value = sanitize_text_field( (string) $value );
    if ( $value === '' ) {
        return '';
    }
    if ( ! preg_match( '/^[A-Za-z0-9_-]{5,128}$/', $value ) ) {
        add_settings_error(
            OPTSENS_OPTION_KEY,
            'optsens_invalid_format',
            esc_html__( 'Domain ID has an invalid format. Use only letters, numbers, hyphens, or underscores.', 'optsens' )
        );
        return get_option( OPTSENS_OPTION_KEY );
    }
    return $value;
}

/**
 * Admin Menu
 */
function optsens_add_admin_menu() {
    add_menu_page(
        esc_html__( 'OptSens', 'optsens' ),
        esc_html__( 'OptSens', 'optsens' ),
        'manage_options',
        'optsens',
        'optsens_dashboard_page',
        'dashicons-admin-generic',
        26
    );

    add_submenu_page(
        'optsens',
        esc_html__( 'Settings', 'optsens' ),
        esc_html__( 'Settings', 'optsens' ),
        'manage_options',
        'optsens',
        'optsens_dashboard_page'
    );

    add_submenu_page(
        'optsens',
        esc_html__( 'Help Center', 'optsens' ),
        esc_html__( 'Help Center', 'optsens' ),
        'manage_options',
        'https://docs.optsens.com'
    );
}
add_action( 'admin_menu', 'optsens_add_admin_menu' );

/**
 * Open the external Help Center link in a new tab.
 * Attached to the core admin "common" handle, which is enqueued on every admin
 * screen, so the tweak applies wherever the OptSens menu renders.
 */
function optsens_help_open_new_tab() {
    if ( ! is_user_logged_in() || ! current_user_can( 'manage_options' ) ) {
        return;
    }
    $js = "document.addEventListener('DOMContentLoaded',function(){"
        . "var l=document.querySelector('#adminmenu a[href=\"https://docs.optsens.com\"]');"
        . "if(l){l.setAttribute('target','_blank');l.setAttribute('rel','noopener noreferrer');}});";
    wp_add_inline_script( 'common', $js );
}
add_action( 'admin_enqueue_scripts', 'optsens_help_open_new_tab' );

/**
 * Enqueue admin assets.
 * Sidebar icon CSS loads on ALL admin pages so the icon styling stays consistent.
 * Settings page CSS + JS only loads on the OptSens settings screen.
 */
function optsens_enqueue_admin_assets( $hook ) {
    wp_enqueue_style(
        'optsens-admin-sidebar',
        OPTSENS_URL . 'admin/css/optsens-sidebar.css',
        array(),
        OPTSENS_VERSION
    );

    $icon_css = optsens_admin_menu_icon_css();
    if ( $icon_css !== '' ) {
        wp_add_inline_style( 'optsens-admin-sidebar', $icon_css );
    }

    if ( $hook === 'toplevel_page_optsens' ) {
        wp_enqueue_style(
            'optsens-admin',
            OPTSENS_URL . 'admin/css/optsens-admin.css',
            array(),
            OPTSENS_VERSION
        );
        wp_enqueue_script(
            'optsens-admin',
            OPTSENS_URL . 'admin/js/optsens-admin.js',
            array(),
            OPTSENS_VERSION,
            true
        );
        wp_localize_script( 'optsens-admin', 'OptSensAdmin', array(
            'ajaxUrl' => admin_url( 'admin-ajax.php' ),
            'nonce'   => wp_create_nonce( OPTSENS_NONCE_ACTION ),
            'i18n'    => array(
                'tooShort'   => esc_html__( 'ID too short', 'optsens' ),
                'checking'   => esc_html__( 'Checking...', 'optsens' ),
                'valid'      => esc_html__( 'Valid', 'optsens' ),
                'cantVerify' => esc_html__( 'Could not verify', 'optsens' ),
                'invalid'    => esc_html__( 'Invalid', 'optsens' ),
            ),
        ) );
    }
}
add_action( 'admin_enqueue_scripts', 'optsens_enqueue_admin_assets' );

/**
 * Build the sidebar menu icon CSS (SVG mask via data URI).
 * SVG is read from the plugin's own assets folder (trusted source, not user
 * input) and rawurlencoded, so it carries no characters that could break out
 * of the CSS url() it is embedded in.
 */
function optsens_admin_menu_icon_css() {
    $icon_path = plugin_dir_path( __FILE__ ) . 'assets/optsens-icon.svg';

    if ( ! file_exists( $icon_path ) ) {
        return '';
    }

    $svg = file_get_contents( $icon_path );
    if ( $svg === false ) {
        return '';
    }
    $svg = str_replace( array( "\n", "\r", "\t" ), '', $svg );
    $svg = rawurlencode( $svg );

    return '#adminmenu .toplevel_page_optsens .wp-menu-image:before{'
        . '-webkit-mask-image:url("data:image/svg+xml,' . $svg . '");'
        . 'mask-image:url("data:image/svg+xml,' . $svg . '");}';
}

/**
 * Translate a validation status code into a localized error string.
 * Codes are stored in the transient cache so the message follows the current
 * admin's language rather than the one in effect when the cache was written.
 */
function optsens_validation_error_message( $code, $http_code = 0 ) {
    switch ( $code ) {
        case 'no_key':
            return esc_html__( 'No API key configured', 'optsens' );
        case 'connection_failed':
            return esc_html__( 'Connection failed', 'optsens' );
        case 'invalid_response':
            return esc_html__( 'Invalid response from API', 'optsens' );
        case 'domain_mismatch':
            return esc_html__( 'This API key is not authorized for this domain', 'optsens' );
        case 'not_found':
            return esc_html__( 'API key not found', 'optsens' );
        case 'invalid_format':
            return esc_html__( 'Invalid API key format', 'optsens' );
        case 'api_error':
            /* translators: %d: HTTP status code returned by the API */
            return sprintf( esc_html__( 'API error (%d)', 'optsens' ), (int) $http_code );
        default:
            return '';
    }
}

/**
 * Cached server-side validation of site_id against OptSens API.
 * Caches the status CODE (not translated message) so language switches
 * resolve correctly without flushing the cache.
 */
function optsens_validate_api_key( $api_key ) {
    if ( empty( $api_key ) ) {
        return array(
            'valid' => false,
            'code'  => 'no_key',
            'error' => optsens_validation_error_message( 'no_key' ),
        );
    }

    $cache_key = 'optsens_validate_' . md5( $api_key );
    $cached    = get_transient( $cache_key );
    if ( is_array( $cached ) && isset( $cached['code'] ) ) {
        $cached['error'] = $cached['valid']
            ? ''
            : optsens_validation_error_message( $cached['code'], $cached['http_code'] ?? 0 );
        return $cached;
    }

    $response = wp_remote_get(
        OPTSENS_API_BASE . '/api/public/banner/' . rawurlencode( $api_key ),
        array(
            'timeout' => 10,
            'headers' => array( 'Accept' => 'application/json' ),
        )
    );

    if ( is_wp_error( $response ) ) {
        // Short TTL on connection errors so a transient outage clears quickly.
        $cached = array( 'valid' => false, 'code' => 'connection_failed', 'http_code' => 0 );
        set_transient( $cache_key, $cached, MINUTE_IN_SECONDS );
        $cached['error'] = optsens_validation_error_message( 'connection_failed' );
        return $cached;
    }

    $http_code = wp_remote_retrieve_response_code( $response );
    $cached    = array( 'valid' => false, 'code' => 'api_error', 'http_code' => (int) $http_code );

    if ( $http_code === 200 ) {
        $data = json_decode( wp_remote_retrieve_body( $response ), true );
        if ( ! is_array( $data ) || ! isset( $data['domain_hash'] ) ) {
            $cached['code'] = 'invalid_response';
        } else {
            $domain_hash = (string) $data['domain_hash'];
            $site_host   = strtolower( preg_replace( '/^www\./', '', (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) );
            $site_hash   = substr( hash( 'sha256', $site_host ), 0, 16 );
            if ( $site_hash === $domain_hash ) {
                $cached = array( 'valid' => true, 'code' => 'ok' );
            } else {
                $cached['code'] = 'domain_mismatch';
            }
        }
    } elseif ( $http_code === 404 ) {
        $cached['code'] = 'not_found';
    } elseif ( $http_code === 400 ) {
        $cached['code'] = 'invalid_format';
    }

    set_transient( $cache_key, $cached, OPTSENS_VALIDATE_TRANSIENT_TTL );
    $cached['error'] = $cached['valid']
        ? ''
        : optsens_validation_error_message( $cached['code'], $cached['http_code'] ?? 0 );
    return $cached;
}

/**
 * AJAX handler for live API key validation in the settings page.
 */
function optsens_ajax_validate_key() {
    check_ajax_referer( OPTSENS_NONCE_ACTION, 'nonce' );
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_send_json_error( array( 'message' => 'Unauthorized' ), 403 );
    }
    $api_key = isset( $_POST['api_key'] ) ? sanitize_text_field( wp_unslash( $_POST['api_key'] ) ) : '';
    if ( ! preg_match( '/^[A-Za-z0-9_-]{5,128}$/', $api_key ) ) {
        wp_send_json( array(
            'valid' => false,
            'error' => esc_html__( 'Invalid API key format', 'optsens' ),
        ) );
    }
    wp_send_json( optsens_validate_api_key( $api_key ) );
}
add_action( 'wp_ajax_optsens_validate_key', 'optsens_ajax_validate_key' );

/**
 * Settings page renderer.
 */
function optsens_dashboard_page() {
    $site_id = get_option( OPTSENS_OPTION_KEY );
    settings_errors( OPTSENS_OPTION_KEY );
    ?>
    <div class="wrap optsens-admin">

        <?php // Other plugins' admin notices are placed here, above the card, not under the first h1 inside it. ?>
        <hr class="wp-header-end">

        <div class="optsens-header">
            <div class="optsens-header-left">
                <a href="https://optsens.com" target="_blank" rel="noopener noreferrer">
                    <img src="<?php echo esc_url( OPTSENS_URL . 'admin/assets/optsens-logo.svg' ); ?>" alt="<?php esc_attr_e( 'OptSens Logo', 'optsens' ); ?>" />
                </a>
            </div>
            <div class="optsens-header-right">
                <a href="https://optsens.com/pricing" target="_blank" rel="noopener noreferrer" class="optsens-link"><?php esc_html_e( 'Plans', 'optsens' ); ?></a>
                <a href="https://my.optsens.com" target="_blank" rel="noopener noreferrer" class="optsens-link"><?php esc_html_e( 'Dashboard', 'optsens' ); ?></a>
            </div>
        </div>

        <div class="optsens-container">

            <div class="optsens-card">

                <h1 class="optsens-title"><?php esc_html_e( 'ID Configuration', 'optsens' ); ?></h1>

                <p class="optsens-title-description">
                    <?php esc_html_e( 'If you have already created an account, type your domain code below.', 'optsens' ); ?>
                </p>

                <form method="post" action="options.php" class="optsens-form">
                    <?php settings_fields( OPTSENS_SETTINGS_GROUP ); ?>

                    <div class="optsens-input-row">
                        <div class="optsens-input-wrap">
                            <label for="optsens_site_id" class="screen-reader-text">
                                <?php esc_html_e( 'Domain ID', 'optsens' ); ?>
                            </label>
                            <input
                                type="text"
                                id="optsens_site_id"
                                name="<?php echo esc_attr( OPTSENS_OPTION_KEY ); ?>"
                                value="<?php echo esc_attr( $site_id ); ?>"
                                placeholder="<?php esc_attr_e( 'Enter your Domain ID', 'optsens' ); ?>"
                                class="optsens-input"
                                autocomplete="off"
                                spellcheck="false"
                            />
                            <span id="optsens-key-status" class="optsens-key-status" role="status" aria-live="polite"></span>
                        </div>

                        <button type="submit" class="optsens-button-primary">
                            <?php esc_html_e( 'Connect website', 'optsens' ); ?>
                        </button>
                    </div>

                    <div class="optsens-help-row">
                        <a
                            href="https://docs.optsens.com/docs/install/wordpress"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="optsens-button-link"
                        >
                            <?php esc_html_e( 'How can I find my domain code?', 'optsens' ); ?>
                        </a>
                    </div>
                </form>

                <hr class="optsens-divider" />

                <h2 class="optsens-section-title"><?php esc_html_e( 'Configuration in a few simple steps', 'optsens' ); ?></h2>

                <ol class="optsens-steps">
                    <li>
                        <?php
                        printf(
                            /* translators: %s: link to OptSens login or registration page */
                            esc_html__( '%s on our platform.', 'optsens' ),
                            '<a href="https://my.optsens.com" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Login or register', 'optsens' ) . '</a>'
                        );
                        ?>
                    </li>
                    <li><?php esc_html_e( 'Select the plan that best suits your requirements.', 'optsens' ); ?></li>
                    <li><?php esc_html_e( 'Customize the banner to match your website design or choose from preconfigured options.', 'optsens' ); ?></li>
                    <li><?php esc_html_e( 'Choose integration via the WordPress plugin.', 'optsens' ); ?></li>
                </ol>

                <p class="optsens-important">
                    <strong><?php esc_html_e( 'Important:', 'optsens' ); ?></strong>
                    <?php esc_html_e( 'Please follow the platform guided steps and select the WordPress plugin option to successfully complete your integration.', 'optsens' ); ?>
                </p>

                <div class="optsens-card-footer">
                    <span class="optsens-status">
                        <?php esc_html_e( 'Status:', 'optsens' ); ?>
                        <?php if ( empty( $site_id ) ) : ?>
                            <strong class="status-inactive"><?php esc_html_e( 'Not Configured', 'optsens' ); ?></strong>
                        <?php else :
                            $check = optsens_validate_api_key( $site_id );
                            if ( $check['valid'] ) : ?>
                                <strong class="status-active"><?php esc_html_e( 'Active', 'optsens' ); ?></strong>
                            <?php elseif ( ( $check['code'] ?? '' ) === 'connection_failed' ) : ?>
                                <strong class="status-pending"><?php esc_html_e( 'Saved, awaiting verification', 'optsens' ); ?></strong>
                            <?php else : ?>
                                <strong class="status-inactive"><?php echo esc_html( $check['error'] ); ?></strong>
                            <?php endif;
                        endif; ?>
                    </span>

                    <a href="https://docs.optsens.com" target="_blank" rel="noopener noreferrer" class="optsens-footer-link">
                        <?php esc_html_e( 'Documentation', 'optsens' ); ?>
                    </a>

                    <span class="optsens-version">
                        <?php
                        printf(
                            /* translators: %s: plugin version number */
                            esc_html__( 'Version: %s', 'optsens' ),
                            esc_html( OPTSENS_VERSION )
                        );
                        ?>
                    </span>
                </div>

            </div>

        </div>
    </div>
    <?php
}

/**
 * Plugins list notice when plugin is installed but not configured.
 */
function optsens_plugins_page_notice() {
    if ( ! current_user_can( 'manage_options' ) ) {
        return;
    }
    if ( ! function_exists( 'get_current_screen' ) ) {
        return;
    }
    $screen = get_current_screen();
    if ( ! isset( $screen->id ) || $screen->id !== 'plugins' ) {
        return;
    }
    $site_id = get_option( OPTSENS_OPTION_KEY );
    if ( ! empty( $site_id ) ) {
        return;
    }
    ?>
    <div class="notice notice-warning is-dismissible optsens-notice">
        <p>
            <?php
            printf(
                /* translators: %s: link to settings page */
                esc_html__( 'OptSens plugin is not set up yet. %s to connect your website and enable cookie compliance.', 'optsens' ),
                '<a href="' . esc_url( admin_url( 'admin.php?page=optsens' ) ) . '">' . esc_html__( 'Click here', 'optsens' ) . '</a>'
            );
            ?>
        </p>
    </div>
    <?php
}
add_action( 'admin_notices', 'optsens_plugins_page_notice' );

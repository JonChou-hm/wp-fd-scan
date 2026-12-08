<?php
/**
 * Admin interface controller
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class StaticForm_Admin {

    private $auth;
    private $stats = null;

    public function __construct() {
        $this->auth = new StaticForm_API_Key_Auth();

        add_action( 'admin_menu', [ $this, 'add_admin_menu' ] );
        add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_admin_assets' ] );

        add_action( 'wp_ajax_staticform_connect_api_key',    [ $this, 'ajax_connect_api_key' ] );
        add_action( 'wp_ajax_staticform_disconnect',          [ $this, 'ajax_disconnect' ] );
        add_action( 'wp_ajax_staticform_save_form_config',    [ $this, 'ajax_save_form_config' ] );
        add_action( 'wp_ajax_staticform_delete_form_config',  [ $this, 'ajax_delete_form_config' ] );
        add_action( 'wp_ajax_staticform_refresh_stats',       [ $this, 'ajax_refresh_stats' ] );
    }

    private function fetch_stats( $refresh = false ) {
        if ( $this->stats === null || $refresh ) {
            $this->stats = $refresh ? StaticForm_Stats::refresh() : StaticForm_Stats::read();
        }
        return $this->stats;
    }

    public function add_admin_menu() {
        $menu_title = __( 'StaticForm', 'staticform-app' );

        if ( $this->auth->is_authenticated() && current_user_can( StaticForm_Forms_Storage::CAPABILITY ) ) {
            $stats  = $this->fetch_stats();
            $unread = $stats['unread'] ?? 0;
            if ( $unread > 0 ) {
                $menu_title .= ' <span class="awaiting-mod count-' . absint( $unread ) . '">'
                    . '<span class="pending-count">' . absint( $unread ) . '</span>'
                    . '</span>';
            }
        }

        add_menu_page(
            __( 'StaticForm', 'staticform-app' ),
            $menu_title,
            StaticForm_Forms_Storage::CAPABILITY,
            'staticform-forms',
            [ $this, 'render_forms_page' ],
            'dashicons-feedback',
            30
        );

        add_submenu_page(
            'staticform-forms',
            __( 'Forms', 'staticform-app' ),
            __( 'Forms', 'staticform-app' ),
            StaticForm_Forms_Storage::CAPABILITY,
            'staticform-forms',
            [ $this, 'render_forms_page' ]
        );

        $submissions_title = __( 'Submissions', 'staticform-app' );
        if ( $this->auth->is_authenticated() && current_user_can( 'manage_options' ) ) {
            $stats  = $this->fetch_stats();
            $unread = $stats['unread'] ?? 0;
            if ( $unread > 0 ) {
                $submissions_title .= ' <span class="awaiting-mod count-' . absint( $unread ) . '">'
                    . '<span class="pending-count">' . absint( $unread ) . '</span>'
                    . '</span>';
            }
        }

        add_submenu_page(
            'staticform-forms',
            __( 'Submissions', 'staticform-app' ),
            $submissions_title,
            'manage_options',
            'staticform-submissions',
            [ $this, 'render_submissions_page' ]
        );

        add_submenu_page(
            'staticform-forms',
            __( 'Settings', 'staticform-app' ),
            __( 'Settings', 'staticform-app' ),
            'manage_options',
            'staticform-settings',
            [ $this, 'render_settings_page' ]
        );
    }

    public function enqueue_admin_assets( $hook ) {
        if ( strpos( $hook, 'staticform' ) === false ) {
            return;
        }

        wp_enqueue_style( 'staticform-sensitive', STATICFORM_PLUGIN_URL . 'admin/css/staticform-sensitive.css', [], STATICFORM_VERSION );
        wp_enqueue_style(
            'staticform-admin',
            STATICFORM_PLUGIN_URL . 'admin/css/staticform-admin.css',
            [],
            STATICFORM_VERSION
        );

        wp_enqueue_script(
            'staticform-admin',
            STATICFORM_PLUGIN_URL . 'admin/js/staticform-admin.js',
            [ 'jquery' ],
            STATICFORM_VERSION,
            true
        );

        $stats = $this->auth->is_authenticated() ? $this->fetch_stats() : null;

        wp_localize_script( 'staticform-admin', 'staticformAdmin', [
            'ajaxUrl'         => admin_url( 'admin-ajax.php' ),
            'nonce'           => wp_create_nonce( 'staticform_admin' ),
            'isAuthenticated' => $this->auth->is_authenticated(),
            'stats'           => $stats,
            'inboxUrl'        => 'https://app.staticform.app/submissions',
            'i18n'            => [
                'enterApiKey'   => __( 'Please enter an API key.', 'staticform-app' ),
                'connecting'    => __( 'Connecting…', 'staticform-app' ),
                'connect'       => __( 'Connect', 'staticform-app' ),
                'failedConnect' => __( 'Failed to connect.', 'staticform-app' ),
                'serverError'   => __( 'Error connecting to server.', 'staticform-app' ),
                'confirmDisconnect' => __( 'Are you sure you want to disconnect?', 'staticform-app' ),
            ],
        ] );

        if ( $hook === 'toplevel_page_staticform-forms' ) {
            wp_enqueue_style(
                'staticform-public',
                STATICFORM_PLUGIN_URL . 'public/css/staticform-public.css',
                [],
                STATICFORM_VERSION
            );

            wp_enqueue_script(
                'staticform-field-utils',
                STATICFORM_PLUGIN_URL . 'admin/js/staticform-field-utils.js',
                [],
                STATICFORM_VERSION,
                true
            );

            wp_enqueue_script(
                'staticform-forms',
                STATICFORM_PLUGIN_URL . 'admin/js/staticform-forms.js',
                [ 'staticform-field-utils' ],
                STATICFORM_VERSION,
                true
            );

            wp_localize_script( 'staticform-forms', 'staticformFormsData', [
                'restUrl'   => rest_url( 'staticform/v1/' ),
                'restNonce' => wp_create_nonce( 'wp_rest' ),
                'ajaxUrl'   => admin_url( 'admin-ajax.php' ),
                'ajaxNonce' => wp_create_nonce( 'staticform_forms' ),
                'configs'   => array_values( StaticForm_Forms_Storage::all() ),
                'sensitiveLabel' => __( 'Sensitive field', 'staticform-app' ),
                'sensitiveNotice' => __( 'StaticForm encrypts submitted values and masks ordinary reads. Manage protection and permission to share originals in StaticForm.', 'staticform-app' ),
                'manageProtection' => __( 'Manage protection in StaticForm', 'staticform-app' ),
            ] );
        }
    }

    public function render_submissions_page() {
        $stats        = $this->auth->is_authenticated() ? $this->fetch_stats() : null;
        $form_configs = array_values( StaticForm_Forms_Storage::all() );
        include STATICFORM_PLUGIN_DIR . 'admin/views/submissions.php';
    }

    public function render_settings_page() {
        include STATICFORM_PLUGIN_DIR . 'admin/views/settings.php';
    }

    public function render_forms_page() {
        include STATICFORM_PLUGIN_DIR . 'admin/views/forms.php';
    }

    public function ajax_connect_api_key() {
        check_ajax_referer( 'staticform_admin', 'nonce' );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( [ 'message' => __( 'Permission denied', 'staticform-app' ) ] );
        }

        $api_key = sanitize_text_field( wp_unslash( $_POST['api_key'] ?? '' ) );

        if ( empty( $api_key ) ) {
            wp_send_json_error( [ 'message' => __( 'API key is required', 'staticform-app' ) ] );
        }

        $test_result = $this->auth->test_api_key( $api_key );

        if ( is_wp_error( $test_result ) ) {
            wp_send_json_error( [ 'message' => $test_result->get_error_message() ] );
        }

        if ( $this->auth->save_api_key( $api_key ) ) {
            if ( isset( $test_result['email'] ) ) {
                update_option( 'staticform_user_email', sanitize_email( $test_result['email'] ) );
            }
            wp_send_json_success( [ 'message' => __( 'Connected successfully', 'staticform-app' ) ] );
        } else {
            wp_send_json_error( [ 'message' => __( 'Failed to save API key', 'staticform-app' ) ] );
        }
    }

    public function ajax_disconnect() {
        check_ajax_referer( 'staticform_admin', 'nonce' );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( [ 'message' => __( 'Permission denied', 'staticform-app' ) ] );
        }

        $this->auth->disconnect();
        wp_send_json_success( [ 'message' => __( 'Disconnected successfully', 'staticform-app' ) ] );
    }

    public function ajax_save_form_config() {
        // Nonce arrives as a URL query param so it lands in $_GET / $_REQUEST.
        check_ajax_referer( 'staticform_forms', 'nonce' );

        if ( ! current_user_can( StaticForm_Forms_Storage::CAPABILITY ) ) {
            wp_send_json_error( [ 'message' => 'Permission denied' ], 403 );
        }

        $raw = json_decode( file_get_contents( 'php://input' ), true );
        if ( ! is_array( $raw ) ) {
            wp_send_json_error( [ 'message' => 'Invalid payload' ], 400 );
        }

        if ( empty( $raw['name'] ) || empty( $raw['sf_form_id'] ) ) {
            wp_send_json_error( [ 'message' => 'Name and form are required' ], 400 );
        }

        $clean = StaticForm_Forms_Storage::sanitize( $raw );
        $saved = StaticForm_Forms_Storage::save( $clean );

        wp_send_json_success( $saved );
    }

    public function ajax_delete_form_config() {
        check_ajax_referer( 'staticform_forms', 'nonce' );

        if ( ! current_user_can( StaticForm_Forms_Storage::CAPABILITY ) ) {
            wp_send_json_error( [ 'message' => 'Permission denied' ], 403 );
        }

        $id = sanitize_key( $_POST['config_id'] ?? '' );
        if ( empty( $id ) ) {
            wp_send_json_error( [ 'message' => 'Missing config ID' ], 400 );
        }

        StaticForm_Forms_Storage::delete( $id );
        wp_send_json_success( [ 'id' => $id ] );
    }

    public function ajax_refresh_stats() {
        check_ajax_referer( 'staticform_admin', 'nonce' );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( [ 'message' => 'Permission denied' ], 403 );
        }

        wp_send_json_success( $this->fetch_stats( true ) );
    }
}

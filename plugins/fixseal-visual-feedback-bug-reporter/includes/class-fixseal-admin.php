<?php
/**
 * FixSeal Admin — Menu, Dashboard & Settings
 */

if ( ! defined( 'ABSPATH' ) ) exit;

class FixSeal_Admin {

    const OPTION_KEY = 'fixseal_settings';
    const MENU_SLUG  = 'fixseal';

    public function __construct() {
        add_action( 'admin_menu',            [ $this, 'add_menu' ] );
        add_action( 'admin_init',            [ $this, 'register_settings' ] );
        add_filter( 'parent_file',           [ $this, 'fix_parent_file' ] );
        add_filter( 'submenu_file',          [ $this, 'fix_submenu_file' ] );
        add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_admin_assets' ] );
        add_action( 'add_meta_boxes',        [ $this, 'add_request_meta_box' ] );
        add_filter( 'manage_fixseal_lead_posts_columns',       [ $this, 'custom_columns' ] );
        add_action( 'manage_fixseal_lead_posts_custom_column', [ $this, 'render_column' ], 10, 2 );
        add_action( 'wp_ajax_fixseal_test_email',        [ $this, 'ajax_test_email' ] );
        add_action( 'wp_ajax_fixseal_run_check_now',     [ $this, 'ajax_run_check_now' ] );
        add_action( 'wp_ajax_fixseal_reset_wizard',      [ $this, 'ajax_reset_wizard' ] );
        add_action( 'wp_ajax_fixseal_enable_monitoring', [ $this, 'ajax_enable_monitoring' ] );
        add_action( 'wp_ajax_fixseal_save_redirect',     [ $this, 'ajax_save_redirect' ] );
        add_action( 'wp_ajax_fixseal_delete_redirect',   [ $this, 'ajax_delete_redirect' ] );
        add_action( 'wp_ajax_fixseal_bulk_redirect',     [ $this, 'ajax_bulk_redirect' ] );
        add_action( 'wp_ajax_fixseal_clear_mail_log',   [ $this, 'ajax_clear_mail_log' ] );
        add_action( 'wp_ajax_fixseal_fix_all_404s',        [ $this, 'ajax_fix_all_404s' ] );
        add_action( 'wp_ajax_fixseal_mark_read',         [ $this, 'ajax_mark_read' ] );
        add_filter( 'pre_get_posts',                     [ $this, 'sort_unread_first' ] );
        add_filter( 'posts_join',                        [ $this, 'sort_unread_join' ],    10, 2 );
        add_filter( 'posts_orderby',                     [ $this, 'sort_unread_orderby' ], 10, 2 );
    }

    // ─── Menu registration ────────────────────────────────────────────────────
    public function add_menu() {
        // Count unread fix requests for badges (private posts with _sd_read != 1)
        $unread_count = (int) ( new WP_Query( [
            'post_type'      => 'fixseal_lead',
            'post_status'    => 'private',
            'posts_per_page' => -1,
            'fields'         => 'ids',
            'meta_query'     => [ [ // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
                'key'     => '_sd_read',
                'value'   => '1',
                'compare' => '!=',
            ] ],
            'no_found_rows'  => false,
        ] ) )->found_posts;

        $badge = '';
        if ( $unread_count > 0 ) {
            $badge = ' <span class="update-plugins count-' . $unread_count . '">'
                   . '<span class="plugin-count">' . $unread_count . '</span></span>';
        }

        // Top-level FixSeal menu (with unread badge)
        add_menu_page(
            'FixSeal',
            'FixSeal' . $badge,
            'manage_options',
            self::MENU_SLUG,
            [ $this, 'render_dashboard_page' ],
            'data:image/svg+xml;base64,' . base64_encode( '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20"><text y="15" font-size="15" font-family="system-ui,sans-serif">🦭</text></svg>' ),
            30
        );

        add_submenu_page( self::MENU_SLUG, 'Dashboard',    'Dashboard',    'manage_options', self::MENU_SLUG,                    [ $this, 'render_dashboard_page' ] );

        $fix_label = 'Fix Requests' . $badge;
        add_submenu_page( self::MENU_SLUG, 'Fix Requests', $fix_label, 'manage_options', 'edit.php?post_type=fixseal_lead', null );
        add_submenu_page( self::MENU_SLUG, 'Tools',         'Tools',         'manage_options', 'fixseal-tools',         [ $this, 'render_tools_page' ] );
        add_submenu_page( self::MENU_SLUG, 'Broken Links', 'Broken Links',  'manage_options', 'fixseal-broken-links',  [ $this, 'render_broken_links_page' ] );
        add_submenu_page( self::MENU_SLUG, 'Settings',     'Settings',      'manage_options', 'fixseal-settings',      [ $this, 'render_settings_page' ] );
        // Setup Wizard — accessible via URL, hidden from nav
        add_submenu_page( null, 'Setup Wizard', 'Setup Wizard', 'manage_options', 'fixseal-wizard', [ $this, 'render_wizard_page' ] );
    }

    /** Keep FixSeal top-level menu open when viewing fix requests */
    public function fix_parent_file( $parent_file ) {
        global $current_screen;
        if ( isset( $current_screen->post_type ) && 'fixseal_lead' === $current_screen->post_type ) {
            $parent_file = self::MENU_SLUG;
        }
        return $parent_file;
    }

    public function fix_submenu_file( $submenu_file ) {
        global $current_screen;
        if ( isset( $current_screen->post_type ) && 'fixseal_lead' === $current_screen->post_type ) {
            $submenu_file = 'edit.php?post_type=fixseal_lead';
        }
        return $submenu_file;
    }

    public function register_settings() {
        register_setting( 'fixseal_group', self::OPTION_KEY, [
            'sanitize_callback' => [ $this, 'sanitize_settings' ],
        ] );
    }

    public function sanitize_settings( $input ) {
        $clean = [];
        $clean['developer_name']     = sanitize_text_field( $input['developer_name']    ?? 'FixSeal' ) ?: 'FixSeal';
        $clean['notification_email'] = sanitize_email(      $input['notification_email'] ?? '' );
        $clean['sender_name']        = sanitize_text_field( $input['sender_name']        ?? '' );
        $clean['sender_email']       = sanitize_email(      $input['sender_email']       ?? '' );
        $clean['button_label']       = sanitize_text_field( $input['button_label']       ?? 'FixSeal' ) ?: 'FixSeal';
        $clean['button_color']       = sanitize_hex_color(  $input['button_color']       ?? '#0f0f0f' ) ?: '#0f0f0f';
        $clean['button_position']    = in_array( $input['button_position'] ?? '', [ 'bottom-right', 'bottom-left' ], true )
                                         ? $input['button_position'] : 'bottom-right';
        $clean['show_to']            = in_array( $input['show_to'] ?? '', [ 'everyone', 'loggedin', 'roles' ], true )
                                         ? $input['show_to'] : 'everyone';
        $clean['allowed_roles']      = sanitize_text_field( $input['allowed_roles']      ?? '' );
        $prev_monitoring             = get_option( self::OPTION_KEY, [] )['monitoring_opt_in'] ?? '0';
        $clean['monitoring_opt_in']  = ! empty( $input['monitoring_opt_in'] ) ? '1' : '0';
        // Fire an immediate health check the first time monitoring is switched on
        if ( '0' === $prev_monitoring && '1' === $clean['monitoring_opt_in'] ) {
            wp_schedule_single_event( time(), 'fixseal_health_check' );
        }
        $clean['owner_name']         = sanitize_text_field( $input['owner_name']         ?? '' );
        $clean['owner_email']        = sanitize_email(      $input['owner_email']        ?? '' );
        $clean['plan']               = in_array( $input['plan'] ?? '', [ 'free', 'maintain', 'pro', 'priority' ], true )
                                         ? $input['plan'] : 'free';

        // Email delivery settings
        $mail_methods = apply_filters( 'fixseal_mail_methods', [
            'wp_mail' => 'WordPress default (wp_mail)',
            'smtp'    => 'Custom SMTP',
        ] );
        $clean['mail_method']        = array_key_exists( $input['mail_method'] ?? '', $mail_methods )
                                         ? sanitize_key( $input['mail_method'] ) : 'wp_mail';
        $clean['smtp_host']          = sanitize_text_field( $input['smtp_host']       ?? '' );
        $clean['smtp_port']          = absint( $input['smtp_port']                    ?? 587 ) ?: 587;
        $clean['smtp_encryption']    = in_array( $input['smtp_encryption'] ?? '', [ 'tls', 'ssl', '' ], true )
                                         ? $input['smtp_encryption'] : 'tls';
        $clean['smtp_user']          = sanitize_email( $input['smtp_user']            ?? '' );
        // Never wipe the stored password if the field was left blank (masked)
        $submitted_pass = $input['smtp_pass'] ?? '';
        $existing_pass  = get_option( self::OPTION_KEY, [] )['smtp_pass'] ?? '';
        $clean['smtp_pass']          = ( '' === $submitted_pass ) ? $existing_pass : wp_unslash( $submitted_pass );

        $clean['show_fixseal_badge'] = ! empty( $input['show_fixseal_badge'] ) ? '1' : '0';
        $clean['seal_emoji']        = sanitize_text_field( $input['seal_emoji']        ?? '🦭' ) ?: '🦭';
        $clean['show_button_label'] = isset( $input['show_button_label'] ) ? ( ! empty( $input['show_button_label'] ) ? '1' : '0' ) : '1';
        $clean['show_button_emoji'] = isset( $input['show_button_emoji'] ) ? ( ! empty( $input['show_button_emoji'] ) ? '1' : '0' ) : '1';
        $clean['button_size']       = max( 32, min( 120, (int) ( $input['button_size'] ?? 56 ) ) );
        $clean['button_gradient']    = in_array( $input['button_gradient'] ?? 'dark', [ 'none', 'dark', 'purple', 'indigo', 'teal', 'rose' ], true ) ? $input['button_gradient'] : 'dark';

        // Admin UI preferences
        $clean['hide_frontend_button'] = ! empty( $input['hide_frontend_button'] ) ? '1' : '0';

        // Spam / rate limiting
        $clean['rate_limit_max']    = min( 100, max( 1, absint( $input['rate_limit_max']    ?? 5 ) ) );
        $clean['rate_limit_window'] = min( 60,  max( 1, absint( $input['rate_limit_window'] ?? 10 ) ) );

        // Auto-delete screenshot images (0 = disabled)
        $clean['auto_delete_images_days'] = min( 365, absint( $input['auto_delete_images_days'] ?? 7 ) );

        return apply_filters( 'fixseal_sanitize_settings', $clean, $input );
    }

    // ─── Assets ───────────────────────────────────────────────────────────────
    public function enqueue_admin_assets( $hook ) {
        $is_dashboard     = ( $hook === 'toplevel_page_fixseal' );
        $is_settings      = ( $hook === 'fixseal_page_fixseal-settings' );
        $is_tools         = ( $hook === 'fixseal_page_fixseal-tools' );
        $is_broken_links  = ( $hook === 'fixseal_page_fixseal-broken-links' );
        $is_wizard        = ( $hook === 'admin_page_fixseal-wizard' );
        $screen           = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
        $is_leads_list    = ( $hook === 'edit.php' && $screen && 'fixseal_lead' === $screen->post_type );
        $is_lead_edit     = ( $hook === 'post.php' && $screen && 'fixseal_lead' === $screen->post_type );

        if ( ! $is_dashboard && ! $is_settings && ! $is_tools && ! $is_broken_links && ! $is_wizard && ! $is_leads_list && ! $is_lead_edit ) return;

        wp_enqueue_style( 'wp-color-picker' );
        wp_enqueue_script( 'wp-color-picker' );
        wp_enqueue_style( 'fixseal-admin', FIXSEAL_PLUGIN_URL . 'assets/css/admin.css', [ 'wp-color-picker' ], FIXSEAL_VERSION );
        wp_enqueue_script( 'fixseal-admin', FIXSEAL_PLUGIN_URL . 'assets/js/admin.js', [ 'wp-color-picker' ], FIXSEAL_VERSION, true );

        $auto_mark_read = [
            'postId' => 0,
            'nonce'  => '',
        ];
        if ( $is_lead_edit ) {
            global $post;
            if ( $post instanceof WP_Post && 'fixseal_lead' === $post->post_type && current_user_can( 'edit_post', $post->ID ) ) {
                $auto_mark_read = [
                    'postId' => (int) $post->ID,
                    'nonce'  => wp_create_nonce( 'fixseal_mark_read' ),
                ];
            }
        }

        wp_localize_script( 'fixseal-admin', 'fixsealAdminData', [
            'autoMarkRead' => $auto_mark_read,
        ] );
    }

    // ─── AJAX handlers ────────────────────────────────────────────────────────
    public function ajax_test_email() {
        if ( ! current_user_can( 'manage_options' ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ?? '' ) ), 'fixseal_test_email' ) ) {
            wp_send_json_error( 'Unauthorized' );
        }
        $to = sanitize_email( wp_unslash( $_POST['to'] ?? '' ) );
        if ( ! is_email( $to ) ) {
            wp_send_json_error( 'Invalid email address.' );
        }
        $result = FixSeal_Mailer::send_test( $to );
        if ( is_wp_error( $result ) ) {
            wp_send_json_error( $result->get_error_message() );
        }
        $result ? wp_send_json_success( 'Test email sent to ' . $to ) : wp_send_json_error( 'wp_mail() returned false — check your server mail configuration.' );
    }

    public function ajax_run_check_now() {
        if ( ! current_user_can( 'manage_options' ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ?? '' ) ), 'fixseal_run_check' ) ) {
            wp_send_json_error( 'Unauthorized' );
        }
        ob_start();
        try {
            $monitor = new FixSeal_Monitor();
            $monitor->run_and_report();
            ob_end_clean();
            wp_send_json_success();
        } catch ( Exception $e ) {
            ob_end_clean();
            wp_send_json_error( $e->getMessage() );
        }
    }

    public function ajax_reset_wizard() {
        if ( ! current_user_can( 'manage_options' ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ?? '' ) ), 'fixseal_reset_wizard' ) ) {
            wp_send_json_error( 'Unauthorized' );
        }
        delete_option( 'fixseal_wizard_done' );
        delete_option( 'fixseal_setup_completed' );
        wp_send_json_success( [ 'redirect' => admin_url( 'admin.php?page=fixseal-wizard' ) ] );
    }

    public function ajax_enable_monitoring() {
        if ( ! current_user_can( 'manage_options' ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ?? '' ) ), 'fixseal_enable_monitoring' ) ) {
            wp_send_json_error( 'Unauthorized' );
        }
        $opts = get_option( self::OPTION_KEY, [] );
        $opts['monitoring_opt_in'] = '1';
        update_option( self::OPTION_KEY, $opts );
        wp_send_json_success();
    }

    // ─── Redirect management ──────────────────────────────────────────────────

    public function ajax_save_redirect() {
        if ( ! current_user_can( 'manage_options' ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ?? '' ) ), 'fixseal_redirects' ) ) {
            wp_send_json_error( 'Unauthorized' );
        }

        $from = '/' . ltrim( sanitize_text_field( wp_unslash( $_POST['from'] ?? '' ) ), '/' );
        $to   = esc_url_raw( wp_unslash( $_POST['to'] ?? '' ) );

        if ( ! $from || ! $to ) {
            wp_send_json_error( 'Both "from" and "to" are required.' );
        }

        // "from" must be an internal path (no scheme/host), "to" can be internal or external
        if ( preg_match( '#^https?://#i', $from ) ) {
            wp_send_json_error( '"From" must be a relative path, e.g. /old-page.' );
        }

        $redirects = get_option( 'fixseal_redirects', [] );

        // Replace existing entry for the same "from" path (upsert)
        $redirects = array_values( array_filter( $redirects, function ( $r ) use ( $from ) {
            return rtrim( $r['from'] ?? '', '/' ) !== rtrim( $from, '/' );
        } ) );

        $redirects[] = [
            'from'       => $from,
            'to'         => $to,
            'created_at' => current_time( 'c' ),
        ];

        update_option( 'fixseal_redirects', $redirects );

        // Remove this URL from the 404 log so the count refreshes correctly
        global $wpdb;
        $wpdb->query( $wpdb->prepare( // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            'DELETE FROM `' . $wpdb->prefix . 'fixseal_404_log` WHERE url LIKE %s',
            '%' . $wpdb->esc_like( $from ) . '%'
        ) );

        // Update the dashboard snapshot immediately so the count reflects correctly
        $this->refresh_snapshot_404();

        wp_send_json_success( [ 'count' => count( $redirects ) ] );
    }

    public function ajax_delete_redirect() {
        if ( ! current_user_can( 'manage_options' ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ?? '' ) ), 'fixseal_redirects' ) ) {
            wp_send_json_error( 'Unauthorized' );
        }

        $from = '/' . ltrim( sanitize_text_field( wp_unslash( $_POST['from'] ?? '' ) ), '/' );

        $redirects = get_option( 'fixseal_redirects', [] );
        $redirects = array_values( array_filter( $redirects, function ( $r ) use ( $from ) {
            return rtrim( $r['from'] ?? '', '/' ) !== rtrim( $from, '/' );
        } ) );
        update_option( 'fixseal_redirects', $redirects );
        wp_send_json_success();
    }

    public function ajax_bulk_redirect() {
        if ( ! current_user_can( 'manage_options' ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ?? '' ) ), 'fixseal_redirects' ) ) {
            wp_send_json_error( 'Unauthorized' );
        }

        $to   = esc_url_raw( wp_unslash( $_POST['to'] ?? get_home_url() ) );
        $urls = isset( $_POST['urls'] ) && is_array( $_POST['urls'] ) ? array_map( 'esc_url_raw', wp_unslash( $_POST['urls'] ) ) : [];
        if ( ! is_array( $urls ) ) {
            wp_send_json_error( 'Invalid URL list.' );
        }

        $redirects = get_option( 'fixseal_redirects', [] );

        $added = 0;
        foreach ( $urls as $raw_url ) {
            $parsed = wp_parse_url( sanitize_text_field( wp_unslash( $raw_url ) ) );
            $from   = '/' . ltrim( $parsed['path'] ?? '', '/' );
            if ( ! $from ) continue;

            // Upsert
            $redirects = array_values( array_filter( $redirects, function ( $r ) use ( $from ) {
                return rtrim( $r['from'] ?? '', '/' ) !== rtrim( $from, '/' );
            } ) );
            $redirects[] = [
                'from'       => $from,
                'to'         => $to,
                'created_at' => current_time( 'c' ),
            ];
            $added++;
        }

        update_option( 'fixseal_redirects', $redirects );

        // Remove all redirected URLs from the 404 log so counts refresh
        if ( $added > 0 ) {
            global $wpdb;
            foreach ( $urls as $raw_url ) {
                $parsed = wp_parse_url( sanitize_text_field( wp_unslash( $raw_url ) ) );
                $path   = '/' . ltrim( $parsed['path'] ?? '', '/' );
                if ( $path ) {
                    $wpdb->query( $wpdb->prepare( // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                        'DELETE FROM `' . $wpdb->prefix . 'fixseal_404_log` WHERE url LIKE %s',
                        '%' . $wpdb->esc_like( $path ) . '%'
                    ) );
                }
            }
            // Update the dashboard snapshot immediately
            $this->refresh_snapshot_404();
        }

        wp_send_json_success( [ 'added' => $added, 'total' => count( $redirects ) ] );
    }

    public function ajax_clear_mail_log() {
        if ( ! current_user_can( 'manage_options' ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ?? '' ) ), 'fixseal_clear_mail_log' ) ) {
            wp_send_json_error( 'Unauthorized' );
        }
        FixSeal_Mailer::clear_log();
        wp_send_json_success();
    }

    // ─── Patch the stored snapshot's 404 entry to reflect current DB count ───
    private function refresh_snapshot_404() {
        $result   = ( new FixSeal_Check_404s() )->run();
        $snapshot = get_option( 'fixseal_last_snapshot', [] );
        if ( empty( $snapshot['checks'] ) ) return;
        foreach ( $snapshot['checks'] as &$check ) {
            if ( $check['check'] === '404s' ) {
                $check = $result;
                break;
            }
        }
        unset( $check );
        update_option( 'fixseal_last_snapshot', $snapshot, false );

        // If the 404 check is now ok/warning, clear any pending alert for it
        // so the alert banner stops showing after broken links are fixed.
        if ( in_array( $result['status'], [ 'ok', 'skip' ], true ) ) {
            $alert = get_option( 'fixseal_pending_alert', [] );
            if ( ! empty( $alert ) && ( $alert['check'] ?? '' ) === '404s' ) {
                delete_option( 'fixseal_pending_alert' );
            }
        }
    }

    // ─── Fix all unresolved 404s at once ──────────────────────────────────────
    public function ajax_fix_all_404s() {
        if ( ! current_user_can( 'manage_options' ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ?? '' ) ), 'fixseal_redirects' ) ) {
            wp_send_json_error( 'Unauthorized' );
        }

        $to = esc_url_raw( wp_unslash( $_POST['to'] ?? get_home_url() ) );

        global $wpdb;
        $table_404 = $wpdb->prefix . 'fixseal_404_log'; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        $all_urls  = $wpdb->get_col( "SELECT url FROM {$table_404}" ); // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared

        $redirects = get_option( 'fixseal_redirects', [] );
        $redir_map = [];
        foreach ( $redirects as $r ) {
            $redir_map[ rtrim( $r['from'] ?? '', '/' ) ] = true;
        }

        $added       = 0;
        $added_paths = [];

        foreach ( $all_urls as $url ) {
            $parsed = wp_parse_url( sanitize_text_field( $url ) );
            $from   = '/' . ltrim( $parsed['path'] ?? '', '/' );
            if ( ! $from ) continue;
            if ( isset( $redir_map[ rtrim( $from, '/' ) ] ) ) continue; // already has redirect

            $redirects = array_values( array_filter( $redirects, function ( $r ) use ( $from ) {
                return rtrim( $r['from'] ?? '', '/' ) !== rtrim( $from, '/' );
            } ) );
            $redirects[] = [
                'from'       => $from,
                'to'         => $to,
                'created_at' => current_time( 'c' ),
            ];
            $added_paths[] = $from;
            $added++;
        }

        update_option( 'fixseal_redirects', $redirects );

        // Remove fixed URLs from the 404 log
        foreach ( $added_paths as $path ) {
            $wpdb->query( $wpdb->prepare( // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                "DELETE FROM {$table_404} WHERE url LIKE %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                '%' . $wpdb->esc_like( $path ) . '%'
            ) );
        }

        // Update the dashboard snapshot immediately
        if ( $added > 0 ) {
            $this->refresh_snapshot_404();
        }

        wp_send_json_success( [ 'added' => $added ] );
    }

    // ─── Mark a fix request as read ───────────────────────────────────────────
    public function ajax_mark_read() {
        if ( ! current_user_can( 'manage_options' ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ?? '' ) ), 'fixseal_mark_read' ) ) {
            wp_send_json_error( 'Unauthorized' );
        }
        $post_id = absint( wp_unslash( $_POST['post_id'] ?? 0 ) );
        if ( ! $post_id ) wp_send_json_error( 'Invalid post.' );
        if ( 'fixseal_lead' !== get_post_type( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
            wp_send_json_error( 'Unauthorized' );
        }
        update_post_meta( $post_id, '_sd_read', '1' );
        wp_send_json_success();
    }

    // ─── Sort unread fix requests to top in WP admin list ─────────────────────
    // Uses a LEFT JOIN so ALL requests remain visible — read ones just sort last.
    public function sort_unread_first( $query ) {
        if ( ! is_admin() ) return;
        if ( $query->get( 'post_type' ) !== 'fixseal_lead' ) return;
        if ( ! $query->is_main_query() ) return;
        if ( $query->get( 'orderby' ) ) return; // respect explicit sort
        // Flag this query so the join/orderby filters know to activate
        $query->set( 'fixseal_sort_unread', true );
    }

    public function sort_unread_join( $join, $query ) {
        global $wpdb;
        if ( ! $query->get( 'fixseal_sort_unread' ) ) return $join;
        $join .= " LEFT JOIN {$wpdb->postmeta} AS sd_read_sort"
               . " ON ( sd_read_sort.post_id = {$wpdb->posts}.ID"
               . "      AND sd_read_sort.meta_key = '_sd_read' )";
        return $join;
    }

    public function sort_unread_orderby( $orderby, $query ) {
        global $wpdb;
        if ( ! $query->get( 'fixseal_sort_unread' ) ) return $orderby;
        // Unread (no meta or meta != '1') first, then newest first
        return "CASE WHEN sd_read_sort.meta_value = '1' THEN 1 ELSE 0 END ASC,"
             . " {$wpdb->posts}.post_date DESC";
    }

    // ═════════════════════════════════════════════════════════════════════════
    // DASHBOARD PAGE
    // ═════════════════════════════════════════════════════════════════════════
    public function render_dashboard_page() {
        if ( ! current_user_can( 'manage_options' ) ) return;
        global $wpdb;

        // Sync the snapshot's 404 entry on every dashboard load so resolved links
        // don't keep showing as broken (no full check run needed).
        $this->refresh_snapshot_404();

        $opts          = get_option( self::OPTION_KEY, [] );
        $monitoring    = ! empty( $opts['monitoring_opt_in'] ) && '1' === $opts['monitoring_opt_in'];
        $snapshot      = get_option( 'fixseal_last_snapshot', [] );
        $last_ts       = get_option( 'fixseal_last_check_ts' );
        $pending_alert = get_option( 'fixseal_pending_alert', [] );

        $status_color = [ 'ok' => '#10b981', 'warning' => '#f59e0b', 'critical' => '#ef4444', 'error' => '#6b7280', 'skip' => '#d1d5db' ];
        $status_dot   = [ 'ok' => '#10b981', 'warning' => '#f59e0b', 'critical' => '#ef4444', 'error' => '#9ca3af', 'skip' => '#d1d5db' ];
        $overall      = $snapshot['overall_status'] ?? null;
        $score        = $snapshot['overall_score']  ?? null;
        $score_color  = $status_color[ $overall ] ?? '#6b7280';
        ?>

        <div class="wrap sd-dash-wrap" style="margin-top:20px">

            <!-- ─── Hero Header ─── -->
            <div class="sd-hero">
                <div>
                    <span style="display:inline-flex;align-items:center;gap:7px;background:linear-gradient(135deg,#6366f1,#8b5cf6);padding:4px 10px 4px 8px;border-radius:8px;margin-bottom:12px;">
                        <span style="font-size:14px;line-height:1">🦭</span>
                        <span style="color:#fff;font-size:11px;font-weight:700;letter-spacing:.2px;">FixSeal</span>
                    </span>
                    <h1 style="margin:0 0 4px;font-size:22px;font-weight:800;color:#fff;letter-spacing:-0.3px;"><?php echo esc_html( get_bloginfo( 'name' ) ); ?></h1>
                    <p style="margin:0;font-size:13px;color:rgba(255,255,255,0.45);"><?php echo esc_html( get_site_url() ); ?></p>
                </div>
                <?php if ( $overall ) : ?>
                <div class="sd-hero-score" style="margin-left:auto">
                    <div style="font-size:28px;font-weight:900;line-height:1;color:<?php echo esc_attr( $score_color ); ?>"><?php echo $score !== null ? esc_html( (int) $score ) : '&mdash;'; ?></div>
                    <div style="font-size:9px;text-transform:uppercase;letter-spacing:.8px;color:rgba(255,255,255,0.4);margin-top:4px;">Health</div>
                </div>
                <?php endif; ?>
                <div style="display:flex;flex-direction:column;gap:8px;<?php echo esc_attr( $overall ? '' : 'margin-left:auto' ); ?>">
                    <button type="button" id="sd-run-check-now" class="button button-primary" style="background:rgba(255,255,255,0.12);border-color:rgba(255,255,255,0.2);color:#fff;font-size:12px;padding:5px 14px;"
                        data-nonce="<?php echo esc_attr( wp_create_nonce( 'fixseal_run_check' ) ); ?>">▶ Run Check Now</button>
                    <a href="<?php echo esc_url( admin_url( 'admin.php?page=fixseal-settings' ) ); ?>" style="font-size:12px;color:rgba(255,255,255,0.4);text-decoration:none;text-align:center;">⚙ Settings</a>
                </div>
            </div>

            <?php if ( ! $monitoring ) : ?>
            <!-- ─── Monitoring not enabled ─── -->
            <div style="background:linear-gradient(135deg,#f0f9ff,#e0f2fe);border:1px solid #bae6fd;border-radius:14px;padding:32px;text-align:center;margin-bottom:24px">
                <div style="width:56px;height:56px;background:#0ea5e9;border-radius:14px;display:flex;align-items:center;justify-content:center;margin:0 auto 16px;font-size:26px;">🩺</div>
                <h2 style="margin:0 0 8px;font-size:20px;font-weight:800;color:#0f0f0f;">Site Monitoring is Off</h2>
                <p style="color:#6b7280;margin:0 0 20px;font-size:14px;max-width:400px;margin-left:auto;margin-right:auto;line-height:1.6">Enable automatic checks for SSL, PHP errors, 404s, page speed, and plugin updates — every 6 hours, for free.</p>
                <button type="button" id="sd-enable-monitoring-btn" class="button button-primary"
                    style="font-size:13px;padding:8px 24px;background:#0ea5e9;border-color:#0ea5e9;"
                    data-nonce="<?php echo esc_attr( wp_create_nonce( 'fixseal_enable_monitoring' ) ); ?>">
                    Enable Monitoring →
                </button>
            </div>
            <?php else : ?>

            <?php if ( ! empty( $pending_alert ) && empty( $pending_alert['shown'] ) ) : ?>
            <!-- ─── Active alert banner ─── -->
            <div style="background:#fef2f2;border:1px solid #fecaca;border-left:4px solid #ef4444;border-radius:8px;padding:16px 20px;margin-bottom:20px;display:flex;align-items:flex-start;gap:14px">
                <span style="font-size:20px;flex-shrink:0">🚨</span>
                <div style="flex:1">
                    <strong style="font-size:13px;color:#991b1b">Active Alert — <?php echo esc_html( $pending_alert['check'] ?? '' ); ?></strong><br>
                    <span style="font-size:13px;color:#7f1d1d"><?php echo esc_html( $pending_alert['message'] ?? '' ); ?></span>
                    <br><span style="font-size:11px;color:#9ca3af"><?php echo $pending_alert['timestamp'] ? esc_html( human_time_diff( strtotime( $pending_alert['timestamp'] ) ) . ' ago' ) : ''; ?></span>
                </div>
            </div>
            <?php endif; ?>

            <!-- ─── Last check bar ─── -->
            <div class="sd-stat-bar">
                <div>
                    <div style="font-size:10px;text-transform:uppercase;font-weight:700;color:#9ca3af;letter-spacing:.6px;margin-bottom:3px;">Last Check</div>
                    <div style="font-size:14px;font-weight:600;color:#111827;">
                        <?php echo $last_ts ? esc_html( human_time_diff( $last_ts ) . ' ago · ' . wp_date( 'D j M, H:i', $last_ts ) ) : 'Not run yet'; ?>
                    </div>
                </div>
                <div>
                    <div style="font-size:10px;text-transform:uppercase;font-weight:700;color:#9ca3af;letter-spacing:.6px;margin-bottom:3px;">Status</div>
                    <div style="font-size:14px;font-weight:700;color:<?php echo esc_attr( $status_color[ $overall ] ?? '#6b7280' ); ?>;">
                        <?php echo esc_html( ucfirst( $overall ?? 'No data' ) ); ?>
                    </div>
                </div>
                <div style="margin-left:auto;display:flex;gap:8px">
                    <a href="<?php echo esc_url( admin_url( 'edit.php?post_type=fixseal_lead' ) ); ?>" class="button" style="font-size:12px">📋 Fix Requests</a>
                    <a href="<?php echo esc_url( admin_url( 'admin.php?page=fixseal-settings' ) ); ?>" class="button" style="font-size:12px">⚙ Settings</a>
                </div>
            </div>

            <?php if ( ! empty( $snapshot['checks'] ) ) : ?>
            <!-- ─── Check results grid ─── -->
            <div class="sd-check-grid">
            <?php
            $check_labels = [
                'ssl'         => [ 'label' => 'SSL Certificate',      'icon' => '🔒' ],
                'forms'       => [ 'label' => 'Form Submissions',      'icon' => '📬' ],
                'php_errors'  => [ 'label' => 'PHP Error Log',         'icon' => '🐛' ],
                '404s'        => [ 'label' => 'Broken Links',          'icon' => '🔗' ],
                'updates'     => [ 'label' => 'Plugin & Core Updates', 'icon' => '🔄' ],
                'speed'       => [ 'label' => 'Page Speed',            'icon' => '⚡' ],
                'elementor'   => [ 'label' => 'Elementor Health',      'icon' => '🧩' ],
                'environment' => [ 'label' => 'Server Environment',    'icon' => '🖥️' ],
            ];

            // 404 count for inline display — exclude URLs that already have a redirect (resolved)
            $table_404     = $wpdb->prefix . 'fixseal_404_log'; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
            $has_404_table = ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table_404 ) ) === $table_404 ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
            $all_redirects = get_option( 'fixseal_redirects', [] );
            $redir_paths   = array_map( function ( $r ) {
                return rtrim( $r['from'] ?? '', '/' );
            }, $all_redirects );
            $log_urls  = $has_404_table ? $wpdb->get_col( "SELECT url FROM {$table_404} WHERE last_hit > DATE_SUB(NOW(), INTERVAL 7 DAY)" ) : []; // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $count_404 = 0;
            foreach ( $log_urls as $log_url ) {
                $path = rtrim( (string) wp_parse_url( $log_url, PHP_URL_PATH ), '/' );
                if ( ! in_array( $path, $redir_paths, true ) ) {
                    $count_404++;
                }
            }

            // One-click fix actions per check
            $fix_actions = [
                'elementor'   => [ 'label' => 'Clear CSS Cache',    'action' => 'clear_elementor_css', 'nonce' => wp_create_nonce( 'fixseal_tools' ) ],
                'updates'     => [ 'label' => 'Go to Updates',       'link' => admin_url( 'update-core.php' ) ],
                'speed'       => [ 'label' => 'Flush Permalinks',    'action' => 'flush_rewrite', 'nonce' => wp_create_nonce( 'fixseal_tools' ) ],
                '404s'        => [ 'label' => $count_404 > 0 ? "View {$count_404} Broken Link(s)" : 'View Broken Links Log', 'link' => admin_url( 'admin.php?page=fixseal-broken-links' ) ],
                'forms'       => [ 'label' => 'Open Troubleshooter', 'link' => admin_url( 'admin.php?page=fixseal-tools' ) ],
                'php_errors'  => [ 'label' => 'Open Troubleshooter', 'link' => admin_url( 'admin.php?page=fixseal-tools' ) ],
                'ssl'         => [ 'label' => 'Open Troubleshooter', 'link' => admin_url( 'admin.php?page=fixseal-tools' ) ],
                'environment' => [ 'label' => 'View Details',        'link' => admin_url( 'admin.php?page=fixseal-tools#sd-environment' ) ],
            ];
            foreach ( $snapshot['checks'] as $check ) :
                $st     = $check['status'];
                $dot    = $status_dot[ $st ]   ?? '#9ca3af';
                $col    = $status_color[ $st ]  ?? '#6b7280';
                $meta   = $check_labels[ $check['check'] ] ?? [ 'label' => ucfirst( $check['check'] ), 'icon' => '🔍' ];
                $fix    = $fix_actions[ $check['check'] ] ?? null;
                $show_fix = ( $st === 'warning' || $st === 'critical' ) && $fix;
            ?>
            <div class="sd-check-card">
                <div class="sd-check-dot" style="background:<?php echo esc_attr( $dot ); ?>"></div>
                <div style="flex:1;min-width:0">
                    <div style="display:flex;align-items:center;gap:6px;margin-bottom:4px">
                        <span style="font-size:13px"><?php echo esc_html( $meta['icon'] ); ?></span>
                        <span style="font-size:12px;font-weight:700;color:#374151"><?php echo esc_html( $meta['label'] ); ?></span>
                        <span style="margin-left:auto;font-size:10px;font-weight:700;color:<?php echo esc_attr( $col ); ?>;text-transform:uppercase;letter-spacing:.4px"><?php echo esc_html( $st ); ?></span>
                    </div>
                    <div style="font-size:12px;color:#6b7280;line-height:1.5"><?php echo esc_html( $check['message'] ); ?></div>
                    <?php if ( is_numeric( $check['score'] ) && $st !== 'skip' ) : ?>
                    <div class="sd-check-bar" style="margin-top:10px">
                        <div class="sd-check-bar-fill" style="width:<?php echo (int) $check['score']; ?>%;background:<?php echo esc_attr( $dot ); ?>"></div>
                    </div>
                    <?php endif; ?>
                    <?php if ( $show_fix ) : ?>
                    <div style="margin-top:10px;display:flex;gap:6px;flex-wrap:wrap">
                        <?php if ( ! empty( $fix['link'] ) ) : ?>
                        <a href="<?php echo esc_url( $fix['link'] ); ?>" class="button button-small" style="font-size:11px"><?php echo esc_html( $fix['label'] ); ?> →</a>
                        <?php elseif ( ! empty( $fix['action'] ) ) : ?>
                        <button class="button button-small sd-fix-btn"
                            data-fix-action="<?php echo esc_attr( $fix['action'] ); ?>"
                            data-nonce="<?php echo esc_attr( $fix['nonce'] ); ?>"
                            data-label="<?php echo esc_attr( $fix['label'] ); ?>"
                            style="font-size:11px"><?php echo esc_html( $fix['label'] ); ?></button>
                        <?php endif; ?>
                    </div>
                    <div class="sd-fix-result" style="display:none;font-size:11px;margin-top:4px;font-weight:600"></div>
                    <?php endif; ?>
                </div>
            </div>
            <?php endforeach; ?>
            </div>
            <?php else : ?>
            <div style="background:#fff;border:1.5px dashed #e2e8f0;border-radius:14px;padding:44px;text-align:center;margin-bottom:24px">
                <div style="font-size:36px;margin-bottom:12px">⏳</div>
                <h3 style="margin:0 0 8px;font-size:17px;font-weight:700;color:#0f0f0f">Waiting for first health check</h3>
                <p style="color:#9ca3af;margin:0 0 20px;font-size:13px;line-height:1.6">The first check runs 60 seconds after activation, then every 6 hours via WP-Cron.</p>
                <button type="button" id="sd-run-check-now" class="button button-primary" style="font-size:13px;padding:7px 20px"
                    data-nonce="<?php echo esc_attr( wp_create_nonce( 'fixseal_run_check' ) ); ?>">
                    ▶ Run First Check Now
                </button>
            </div>
            <?php endif; ?>

            <?php endif; // monitoring enabled ?>

            <!-- ─── Quick links ─── -->
            <div style="margin-top:16px;display:flex;gap:8px;flex-wrap:wrap">
                <a href="<?php echo esc_url( admin_url( 'admin.php?page=fixseal-tools' ) ); ?>" class="button" style="font-size:12px">🛠 Tools</a>
            </div>

            <!-- ─── Broken Links Summary ─── -->
            <?php
            $bl_table      = $wpdb->prefix . 'fixseal_404_log'; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
            $bl_has_table  = ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $bl_table ) ) === $bl_table ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
            $bl_redirects  = get_option( 'fixseal_redirects', [] );
            $bl_redir_map  = [];
            foreach ( $bl_redirects as $r ) {
                $bl_redir_map[ rtrim( $r['from'] ?? '', '/' ) ] = true;
            }
            $bl_rows = [];
            $bl_total_unresolved = 0;
            if ( $bl_has_table ) {
                // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                $bl_all = $wpdb->get_results( // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                    "SELECT url, hit_count, last_hit FROM {$bl_table}
                     WHERE last_hit > DATE_SUB(NOW(), INTERVAL 30 DAY)
                     ORDER BY hit_count DESC, last_hit DESC LIMIT 200",
                    ARRAY_A
                // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                );
                foreach ( $bl_all as $r ) {
                    $path = rtrim( (string) wp_parse_url( $r['url'], PHP_URL_PATH ), '/' );
                    if ( ! isset( $bl_redir_map[ $path ] ) ) {
                        $bl_total_unresolved++;
                        if ( count( $bl_rows ) < 5 ) $bl_rows[] = $r;
                    }
                }
            }
            $bl_nonce = wp_create_nonce( 'fixseal_redirects' );
            ?>
            <div style="background:#fff;border:1px solid #e5e7eb;border-radius:10px;padding:20px;margin-top:16px" id="sd-dash-404">
                <div style="display:flex;align-items:center;gap:10px;margin-bottom:14px">
                    <span style="font-size:20px">🔗</span>
                    <div style="flex:1">
                        <h3 style="margin:0;font-size:14px;font-weight:700">Broken Links
                            <?php if ( $bl_total_unresolved > 0 ) : ?>
                            <span style="display:inline-block;background:#ef4444;color:#fff;font-size:10px;font-weight:700;border-radius:100px;padding:1px 7px;vertical-align:middle;margin-left:4px"><?php echo (int) $bl_total_unresolved; ?></span>
                            <?php endif; ?>
                        </h3>
                        <p style="margin:0;font-size:12px;color:#9ca3af">Unresolved 404 errors from the last 30 days</p>
                    </div>
                    <a href="<?php echo esc_url( admin_url( 'admin.php?page=fixseal-broken-links' ) ); ?>" class="button button-small" style="font-size:11px">View All →</a>
                </div>

                <?php if ( ! $bl_has_table ) : ?>
                <p style="color:#9ca3af;font-size:13px;margin:0">404 log not available yet.</p>

                <?php elseif ( empty( $bl_rows ) ) : ?>
                <div style="display:flex;align-items:center;gap:8px;padding:12px 0">
                    <span style="color:#10b981;font-size:16px">✅</span>
                    <span style="font-size:13px;color:#6b7280">No unresolved broken links detected in the last 30 days.</span>
                </div>

                <?php else : ?>
                <table style="width:100%;border-collapse:collapse;font-size:12px">
                    <thead>
                        <tr style="border-bottom:1px solid #e5e7eb;text-align:left">
                            <th style="padding:6px 8px;font-weight:600;color:#6b7280">URL</th>
                            <th style="padding:6px 8px;font-weight:600;color:#6b7280;width:50px;text-align:center">Hits</th>
                            <th style="padding:6px 8px;font-weight:600;color:#6b7280;width:100px">Last Seen</th>
                            <th style="padding:6px 8px;width:120px"></th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ( $bl_rows as $row ) :
                        $path     = rtrim( (string) wp_parse_url( $row['url'], PHP_URL_PATH ), '/' ) ?: '/';
                        $display  = strlen( $path ) > 55 ? '…' . substr( $path, -52 ) : $path;
                        $age      = human_time_diff( strtotime( $row['last_hit'] ) ) . ' ago';
                        $hits     = (int) $row['hit_count'];
                    ?>
                    <tr style="border-bottom:1px solid #f3f4f6" data-url="<?php echo esc_attr( $row['url'] ); ?>" data-path="<?php echo esc_attr( $path ); ?>">
                        <td style="padding:8px;font-family:monospace;color:#111827;word-break:break-all"><?php echo esc_html( $display ); ?></td>
                        <td style="padding:8px;text-align:center;font-weight:700;color:<?php echo esc_attr( $hits >= 10 ? '#ef4444' : '#f59e0b' ); ?>"><?php echo esc_html( $hits ); ?></td>
                        <td style="padding:8px;color:#9ca3af"><?php echo esc_html( $age ); ?></td>
                        <td style="padding:8px">
                            <button class="button button-small sd-dash-fix-404" style="font-size:11px;white-space:nowrap"
                                data-url="<?php echo esc_attr( $row['url'] ); ?>"
                                data-path="<?php echo esc_attr( $path ); ?>"
                                data-nonce="<?php echo esc_attr( $bl_nonce ); ?>">
                                Create Redirect
                            </button>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                <?php if ( $bl_total_unresolved > 5 ) : ?>
                <p style="margin:10px 0 0;font-size:12px;color:#9ca3af">
                    Showing top 5 of <?php echo (int) $bl_total_unresolved; ?> unresolved links.
                    <a href="<?php echo esc_url( admin_url( 'admin.php?page=fixseal-broken-links' ) ); ?>">View all →</a>
                </p>
                <?php endif; ?>
                <?php endif; ?>
            </div>

        </div><!-- /wrap -->
        <?php
    }

    // ═════════════════════════════════════════════════════════════════════════
    // SETTINGS PAGE
    // ═════════════════════════════════════════════════════════════════════════
    public function render_settings_page() {
        if ( ! current_user_can( 'manage_options' ) ) return;
        $opts     = get_option( self::OPTION_KEY, [] );
        $ok       = self::OPTION_KEY;
        $mail_log = FixSeal_Mailer::get_log();
        ?>
        <div class="wrap">
        <?php settings_errors( 'fixseal_group' ); ?>
        <div class="sd-sw">

            <!-- ── Sidebar nav ── -->
            <nav class="sd-snav">
                <div class="sd-snav-logo">
                    <span style="width:28px;height:28px;background:linear-gradient(135deg,#6366f1,#8b5cf6);border-radius:7px;display:inline-flex;align-items:center;justify-content:center;flex-shrink:0;font-size:16px;line-height:1">🦭</span>
                    <span style="color:#fff;font-size:13px;font-weight:700;letter-spacing:-0.3px;">FixSeal</span>
                </div>
                <button type="button" class="sd-stab active" data-sdtab="general"><span class="tic">⚙️</span> General</button>
                <button type="button" class="sd-stab" data-sdtab="appearance"><span class="tic">🎨</span> Appearance</button>
                <button type="button" class="sd-stab" data-sdtab="email"><span class="tic">📧</span> Email</button>
                <button type="button" class="sd-stab" data-sdtab="monitoring"><span class="tic">📡</span> Monitoring</button>
                <hr class="sd-snav-sep">
                <button type="button" class="sd-stab" data-sdtab="integrations"><span class="tic">🔌</span> Add-ons</button>
                <div style="margin-top:auto;padding:16px 20px 8px">
                    <div style="background:rgba(255,255,255,0.06);border-radius:7px;padding:8px 10px;margin-bottom:10px;display:flex;align-items:center;gap:7px">
                        <span style="width:7px;height:7px;border-radius:50%;background:#10b981;flex-shrink:0"></span>
                        <span style="font-size:11px;color:rgba(255,255,255,0.5);font-weight:600">WordPress.org Edition</span>
                    </div>
                    <a href="<?php echo esc_url( admin_url( 'admin.php?page=fixseal' ) ); ?>" style="font-size:11px;color:rgba(255,255,255,0.3);text-decoration:none;">← Dashboard</a>
                </div>
            </nav>

            <!-- ── Main content ── -->
            <div class="sd-sc">
                <form method="post" action="options.php" id="sd-settings-form">
                <?php settings_fields( 'fixseal_group' ); ?>

                <!-- ─────────── GENERAL ─────────── -->
                <div class="sd-sp on" id="sd-panel-general">
                    <h2>General</h2>
                    <p class="sd-sub">Your agency contact details and submission security settings.</p>
                    <div class="sd-fg">
                        <div class="sd-f">
                            <label>Developer / Agency Name</label>
                            <input type="text" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[developer_name]" value="<?php echo esc_attr( $opts['developer_name'] ?? 'FixSeal' ); ?>" placeholder="Acme Web Studio">
                            <p class="hint">Shown in the request panel header and outbound emails.</p>
                        </div>
                        <div class="sd-f">
                            <label>Notification Email</label>
                            <input type="email" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[notification_email]" value="<?php echo esc_attr( $opts['notification_email'] ?? get_option( 'admin_email' ) ); ?>">
                            <p class="hint">Receives an email for every new fix request.</p>
                        </div>
                    </div>
                    <hr class="sd-div">
                    <details style="margin-bottom:4px">
                        <summary style="font-size:12px;font-weight:700;text-transform:uppercase;letter-spacing:.6px;color:#374151;cursor:pointer;list-style:none;display:flex;align-items:center;gap:6px">
                            <span class="sd-adv-arrow" style="font-size:10px;color:#9ca3af;transition:transform .15s">▶</span> Advanced
                        </summary>
                        <div style="padding-top:14px">
                        <p class="sd-sh" style="margin-bottom:14px">Spam / Rate Limiting</p>
                        <div class="sd-fg">
                            <div class="sd-f">
                                <label>Max submissions per window</label>
                                <div style="display:flex;align-items:center;gap:8px">
                                    <input type="number" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[rate_limit_max]" style="width:70px" min="1" max="100" value="<?php echo esc_attr( $opts['rate_limit_max'] ?? 5 ); ?>">
                                    <span style="font-size:13px;color:#6b7280">per</span>
                                    <input type="number" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[rate_limit_window]" style="width:70px" min="1" max="60" value="<?php echo esc_attr( $opts['rate_limit_window'] ?? 10 ); ?>">
                                    <span style="font-size:13px;color:#6b7280">min / IP</span>
                                </div>
                            </div>
                            <div class="sd-f">
                                <label>Auto-delete screenshots after</label>
                                <div style="display:flex;align-items:center;gap:8px">
                                    <input type="number" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[auto_delete_images_days]" style="width:70px" min="0" max="365" value="<?php echo esc_attr( $opts['auto_delete_images_days'] ?? 7 ); ?>">
                                    <span style="font-size:13px;color:#6b7280">days (0 = never)</span>
                                </div>
                                <p class="hint">Removes screenshot files from media library to save disk space.</p>
                            </div>
                        </div>
                        </div>
                    </details>
                    <div class="sd-savebar"><input type="submit" class="button button-primary" value="Save Settings"></div>
                </div>

                <!-- ─────────── APPEARANCE ─────────── -->
                <div class="sd-sp" id="sd-panel-appearance">
                    <h2>Appearance</h2>
                    <p class="sd-sub">Customize the floating button shown on client sites.</p>
                    <p class="sd-sh">Button</p>
                    <div class="sd-fg">
                        <div class="sd-f">
                            <label>Button Label</label>
                            <input id="sd-btn-label" type="text" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[button_label]" value="<?php echo esc_attr( $opts['button_label'] ?? 'FixSeal' ); ?>" placeholder="FixSeal">
                        </div>
                        <div class="sd-f">
                            <label>Seal Emoji</label>
                            <input id="sd-seal-emoji" type="text" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[seal_emoji]" style="width:80px;font-size:20px;text-align:center" value="<?php echo esc_attr( $opts['seal_emoji'] ?? '🦭' ); ?>" maxlength="8">
                        </div>
                        <div class="sd-f">
                            <label>Button Color</label>
                            <input id="sd-btn-color" type="text" class="sd-color-picker" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[button_color]" value="<?php echo esc_attr( $opts['button_color'] ?? '#0f0f0f' ); ?>">
                        </div>
                        <div class="sd-f">
                            <label>Button Size</label>
                            <?php $cur_size = (int)( $opts['button_size'] ?? 56 ); ?>
                            <select name="<?php echo esc_attr( self::OPTION_KEY ); ?>[button_size]">
                                <?php foreach ( [ 40 => 'Small (40px)', 56 => 'Medium (56px)', 72 => 'Large (72px)' ] as $px => $lbl ) : ?>
                                <option value="<?php echo esc_attr( (int) $px ); ?>" <?php selected( $cur_size, $px ); ?>><?php echo esc_html( $lbl ); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="sd-f">
                            <label>Visibility</label>
                            <div style="display:flex;gap:6px;flex-wrap:wrap">
                                <label style="display:flex;align-items:center;gap:6px;font-size:13px;cursor:pointer"><input type="hidden" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[show_button_label]" value="0"><input type="checkbox" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[show_button_label]" value="1" <?php checked( '1', $opts['show_button_label'] ?? '1' ); ?>> Show label</label>
                                <label style="display:flex;align-items:center;gap:6px;font-size:13px;cursor:pointer"><input type="hidden" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[show_button_emoji]" value="0"><input type="checkbox" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[show_button_emoji]" value="1" <?php checked( '1', $opts['show_button_emoji'] ?? '1' ); ?>> Show emoji</label>
                            </div>
                        </div>
                        <div class="sd-f">
                            <label>Position</label>
                            <div style="display:flex;gap:16px">
                                <?php foreach ( [ 'bottom-right' => 'Bottom Right', 'bottom-left' => 'Bottom Left' ] as $val => $lbl ) : ?>
                                <label style="display:flex;align-items:center;gap:6px;font-size:13px;cursor:pointer"><input type="radio" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[button_position]" value="<?php echo esc_attr( $val ); ?>" <?php checked( $opts['button_position'] ?? 'bottom-right', $val ); ?>> <?php echo esc_html( $lbl ); ?></label>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>
                    <div class="sd-f" style="margin-top:16px;grid-column:1/-1">
                        <label>Button Gradient</label>
                        <?php
                        $cur_grad = $opts['button_gradient'] ?? 'dark';
                        $grad_opts = [
                            'none'   => [ 'label' => 'None',   'end' => null,      'preview' => 'background:#0f0f0f' ],
                            'dark'   => [ 'label' => 'Dark',   'end' => '#0f172a', 'preview' => 'background:linear-gradient(135deg,#0f0f0f,#0f172a)' ],
                            'purple' => [ 'label' => 'Purple', 'end' => '#7c3aed', 'preview' => 'background:linear-gradient(135deg,#0f0f0f,#7c3aed)' ],
                            'indigo' => [ 'label' => 'Indigo', 'end' => '#3730a3', 'preview' => 'background:linear-gradient(135deg,#0f0f0f,#3730a3)' ],
                            'teal'   => [ 'label' => 'Teal',   'end' => '#134e4a', 'preview' => 'background:linear-gradient(135deg,#0f0f0f,#134e4a)' ],
                            'rose'   => [ 'label' => 'Rose',   'end' => '#9f1239', 'preview' => 'background:linear-gradient(135deg,#0f0f0f,#9f1239)' ],
                        ];
                        ?>
                        <div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:4px">
                            <?php foreach ( $grad_opts as $val => $g ) : ?>
                            <label style="cursor:pointer;text-align:center">
                                <input type="radio" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[button_gradient]" value="<?php echo esc_attr( $val ); ?>" <?php checked( $cur_grad, $val ); ?> style="display:none" class="sd-grad-radio">
                                <span class="sd-grad-swatch" style="display:block;width:52px;height:30px;border-radius:8px;<?php echo esc_attr( $g['preview'] ); ?>;border:2px solid <?php echo $cur_grad === $val ? '#8b5cf6' : '#e2e8f0'; ?>;transition:border-color .15s;margin-bottom:4px"></span>
                                <span style="font-size:11px;color:#6b7280;font-weight:500"><?php echo esc_html( $g['label'] ); ?></span>
                            </label>
                            <?php endforeach; ?>
                        </div>
                        <p class="hint">Gradient fades from your button color to the chosen tone. "None" shows a flat solid color.</p>
                    </div>
                    <div class="sd-f" style="margin-top:16px">
                        <label>Show button to</label>
                        <div class="sd-ropts">
                            <?php foreach ( [ 'everyone' => 'Everyone', 'loggedin' => 'Logged-in users only', 'roles' => 'Specific roles' ] as $val => $lbl ) : ?>
                            <label class="sd-ropt">
                                <input type="radio" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[show_to]" value="<?php echo esc_attr( $val ); ?>" <?php checked( $opts['show_to'] ?? 'everyone', $val ); ?>>
                                <span><?php echo esc_html( $lbl ); ?></span>
                            </label>
                            <?php endforeach; ?>
                        </div>
                        <input type="text" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[allowed_roles]" value="<?php echo esc_attr( $opts['allowed_roles'] ?? '' ); ?>" placeholder="e.g. editor, author" style="margin-top:10px">
                        <p class="hint">Comma-separated role slugs (used with "Specific roles").</p>
                    </div>
                    <hr class="sd-div">
                    <p class="sd-sh">Attribution</p>
                    <div class="sd-f" style="grid-column:1/-1">
                        <label style="display:flex;align-items:center;gap:8px;cursor:pointer">
                            <input type="hidden" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[show_fixseal_badge]" value="0">
                            <input type="checkbox" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[show_fixseal_badge]" value="1" <?php checked( '1', $opts['show_fixseal_badge'] ?? '0' ); ?>>
                            Show "Powered by FixSeal" in the feedback overlay on your site
                        </label>
                        <p class="hint">Displays a small "Powered by <a href="https://fixseal.dmitru.com" target="_blank" rel="noopener">FixSeal</a>" link inside the feedback popup. Opt-in only — off by default.</p>
                    </div>
                    <?php do_action( 'fixseal_appearance_settings_fields', $opts, self::OPTION_KEY ); ?>
                    <hr class="sd-div">
                    <p class="sd-sh">Admin UI</p>
                    <div class="sd-f">
                        <label style="display:flex;align-items:center;gap:8px;cursor:pointer">
                            <input type="hidden" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[hide_frontend_button]" value="0">
                            <input type="checkbox" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[hide_frontend_button]" value="1" <?php checked( '1', $opts['hide_frontend_button'] ?? '0' ); ?>>
                            Hide the FixSeal floating button on the frontend
                        </label>
                        <p class="hint">Disables the popup button on all pages — useful when managing the site directly and not offering the widget to visitors.</p>
                    </div>
                    <div class="sd-savebar"><input type="submit" class="button button-primary" value="Save Settings"></div>
                </div>

                <!-- ─────────── EMAIL ─────────── -->
                <div class="sd-sp" id="sd-panel-email">
                    <h2>Email Delivery</h2>
                    <p class="sd-sub">Configure how FixSeal sends notifications. Custom SMTP is available in this plugin.</p>
                    <div style="background:#fffbeb;border:1px solid #fde68a;border-left:4px solid #f59e0b;border-radius:8px;padding:12px 16px;margin-bottom:20px;font-size:12px;color:#92400e;line-height:1.6">
                        <strong>VPS / cloud hosting users:</strong> Port 25 is often blocked. Use Custom SMTP with your preferred authenticated SMTP provider.
                    </div>
                    <div class="sd-f">
                        <label>Mail Method</label>
                        <div class="sd-ropts">
                            <?php $cur_method = $opts['mail_method'] ?? 'wp_mail'; ?>
                            <?php foreach ( apply_filters( 'fixseal_mail_methods', [ 'wp_mail' => 'WordPress default (wp_mail)', 'smtp' => 'Custom SMTP' ] ) as $val => $lbl ) : ?>
                            <label class="sd-ropt">
                                <input type="radio" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[mail_method]" value="<?php echo esc_attr( $val ); ?>" <?php checked( $cur_method, $val ); ?>>
                                <span><?php echo esc_html( $lbl ); ?></span>
                            </label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <div class="sd-fg sd-smtp-row" data-fixseal-mail-method="smtp" style="margin-top:16px">
                        <div class="sd-f">
                            <label>SMTP Host</label>
                            <input id="sd-smtp-host" type="text" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[smtp_host]" value="<?php echo esc_attr( $opts['smtp_host'] ?? '' ); ?>" placeholder="smtp.gmail.com">
                        </div>
                        <div class="sd-f">
                            <label>Port &amp; Encryption</label>
                            <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap">
                                <input id="sd-smtp-port" type="number" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[smtp_port]" value="<?php echo esc_attr( $opts['smtp_port'] ?? 587 ); ?>" min="1" max="65535" style="width:80px">
                                <?php foreach ( [ 'tls' => 'TLS', 'ssl' => 'SSL', '' => 'None' ] as $v => $l ) : ?>
                                <label style="display:flex;align-items:center;gap:4px;font-size:13px;cursor:pointer"><input type="radio" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[smtp_encryption]" value="<?php echo esc_attr( $v ); ?>" <?php checked( $opts['smtp_encryption'] ?? 'tls', $v ); ?>> <?php echo esc_html( $l ); ?></label>
                                <?php endforeach; ?>
                            </div>
                        </div>
                        <div class="sd-f">
                            <label>SMTP Username</label>
                            <input id="sd-smtp-user" type="email" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[smtp_user]" value="<?php echo esc_attr( $opts['smtp_user'] ?? '' ); ?>" placeholder="you@example.com" autocomplete="off">
                        </div>
                        <div class="sd-f">
                            <label>SMTP Password</label>
                            <input id="sd-smtp-pass" type="password" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[smtp_pass]" value="" placeholder="<?php echo ! empty( $opts['smtp_pass'] ) ? '••••••••' : ''; ?>" autocomplete="new-password">
                            <p class="hint">Leave blank to keep the current stored password.</p>
                        </div>
                    </div>
                    <?php do_action( 'fixseal_email_settings_fields', $opts, self::OPTION_KEY ); ?>
                    <hr class="sd-div">
                    <p class="sd-sh">Sender Identity</p>
                    <div class="sd-fg">
                        <div class="sd-f">
                            <label>Sender Name <span style="font-weight:400;font-size:11px;text-transform:none;letter-spacing:0">(From)</span></label>
                            <input type="text" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[sender_name]" value="<?php echo esc_attr( $opts['sender_name'] ?? '' ); ?>" placeholder="<?php echo esc_attr( $opts['developer_name'] ?? get_bloginfo('name') ); ?>">
                            <p class="hint">Name shown as email sender. Defaults to your configured name.</p>
                        </div>
                        <div class="sd-f">
                            <label>Sender Email <span style="font-weight:400;font-size:11px;text-transform:none;letter-spacing:0">(From)</span></label>
                            <input type="email" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[sender_email]" value="<?php echo esc_attr( $opts['sender_email'] ?? '' ); ?>" placeholder="<?php echo esc_attr( $opts['notification_email'] ?? get_option('admin_email') ); ?>">
                            <p class="hint">Email address shown as sender. Defaults to notification email.</p>
                        </div>
                    </div>
                    <hr class="sd-div">
                    <div class="sd-f">
                        <label>Send Test Email</label>
                        <div style="display:flex;gap:8px;align-items:center">
                            <input id="sd-test-email-to" type="email" value="<?php echo esc_attr( get_option( 'admin_email' ) ); ?>" placeholder="you@example.com" style="max-width:260px">
                            <button type="button" id="sd-test-email-btn" class="button" data-nonce="<?php echo esc_attr( wp_create_nonce( 'fixseal_test_email' ) ); ?>">Send Test</button>
                        </div>
                        <div id="sd-test-email-result" style="display:none;margin-top:6px;font-size:13px;font-weight:600"></div>
                        <p class="hint">Save your settings first, then send a test.</p>
                    </div>
                    <div style="margin-top:20px">
                        <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:10px">
                            <p class="sd-sh" style="margin:0">Delivery Log <span style="font-weight:400;color:#9ca3af;text-transform:none;letter-spacing:0">(last <?php echo count( $mail_log ); ?> sends)</span></p>
                            <?php if ( ! empty( $mail_log ) ) : ?>
                            <button type="button" id="sd-clear-mail-log" class="button button-small" data-nonce="<?php echo esc_attr( wp_create_nonce( 'fixseal_clear_mail_log' ) ); ?>">Clear log</button>
                            <?php endif; ?>
                        </div>
                        <?php if ( empty( $mail_log ) ) : ?>
                        <p style="color:#9ca3af;font-size:13px;margin:0">No emails sent yet. Use the test button above to verify your configuration.</p>
                        <?php else : ?>
                        <div style="overflow-x:auto;border:1px solid #e2e8f0;border-radius:8px">
                        <table style="width:100%;border-collapse:collapse;font-size:12px">
                            <thead><tr style="background:#f8fafc;border-bottom:1px solid #e2e8f0">
                                <th style="padding:8px 10px;text-align:left;font-weight:600;color:#6b7280">Time</th>
                                <th style="padding:8px 10px;text-align:left;font-weight:600;color:#6b7280">Method</th>
                                <th style="padding:8px 10px;text-align:left;font-weight:600;color:#6b7280">To</th>
                                <th style="padding:8px 10px;text-align:left;font-weight:600;color:#6b7280">Subject</th>
                                <th style="padding:8px 10px;text-align:center;font-weight:600;color:#6b7280">OK</th>
                                <th style="padding:8px 10px;text-align:left;font-weight:600;color:#6b7280">Error</th>
                            </tr></thead>
                            <tbody id="sd-mail-log-body">
                            <?php foreach ( $mail_log as $entry ) :
                                $ok_e = ! empty( $entry['ok'] );
                                $ts   = strtotime( $entry['time'] ?? '' );
                                $tl   = $ts ? date_i18n( 'M j, H:i:s', $ts ) : esc_html( $entry['time'] ?? '' );
                            ?>
                            <tr style="border-top:1px solid #f1f5f9">
                                <td style="padding:7px 10px;color:#6b7280;white-space:nowrap"><?php echo esc_html( $tl ); ?></td>
                                <td style="padding:7px 10px"><code style="font-size:11px;background:#f3f4f6;padding:2px 5px;border-radius:3px"><?php echo esc_html( strtoupper( $entry['method'] ?? '' ) ); ?></code></td>
                                <td style="padding:7px 10px;max-width:140px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap"><?php echo esc_html( $entry['to'] ?? '' ); ?></td>
                                <td style="padding:7px 10px;max-width:180px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap"><?php echo esc_html( $entry['subject'] ?? '' ); ?></td>
                                <td style="padding:7px 10px;text-align:center"><?php echo $ok_e ? '&#x2705;' : '&#x274C;'; ?></td>
                                <td style="padding:7px 10px;color:#ef4444;font-size:11px"><?php echo esc_html( $entry['error'] ?? '' ); ?></td>
                            </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                        </div>
                        <?php endif; ?>
                    </div>
                    <div class="sd-savebar"><input type="submit" class="button button-primary" value="Save Settings"></div>
                </div>

                <!-- ─────────── MONITORING ─────────── -->
                <div class="sd-sp" id="sd-panel-monitoring">
                    <h2>Monitoring</h2>
                    <p class="sd-sub">Automated health checks every 6 hours — SSL, PHP errors, 404s, page speed, plugin updates. <a href="<?php echo esc_url( admin_url( 'admin.php?page=fixseal' ) ); ?>">View results on Dashboard →</a></p>
                    <div style="background:#f0fdf4;border:1px solid #bbf7d0;border-radius:10px;padding:20px;margin-bottom:20px">
                        <label style="display:flex;align-items:flex-start;gap:12px;cursor:pointer">
                            <input name="<?php echo esc_attr( self::OPTION_KEY ); ?>[monitoring_opt_in]" type="checkbox" value="1" style="margin-top:3px;width:16px;height:16px;accent-color:#10b981" <?php checked( $opts['monitoring_opt_in'] ?? '0', '1' ); ?>>
                            <span>
                                <strong style="font-size:14px;color:#0f0f0f">Enable free site monitoring</strong><br>
                                <span style="font-size:12px;color:#6b7280;line-height:1.6">Runs server-side via WP-Cron. No visitor data collected. Checks run every 6 hours automatically.</span>
                            </span>
                        </label>
                    </div>
                    <div class="sd-fg">
                        <div class="sd-f">
                            <label>Your Name</label>
                            <input type="text" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[owner_name]" value="<?php echo esc_attr( $opts['owner_name'] ?? '' ); ?>" placeholder="Jane Smith">
                        </div>
                        <div class="sd-f">
                            <label>Your Email</label>
                            <input type="email" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[owner_email]" value="<?php echo esc_attr( $opts['owner_email'] ?? '' ); ?>" placeholder="jane@example.com">
                        </div>
                    </div>
                    <div class="sd-savebar"><input type="submit" class="button button-primary" value="Save Settings"></div>
                </div>

                </form><!-- /form -->

                <!-- ─────────── INTEGRATIONS (AJAX, outside form) ─────────── -->
                <div class="sd-sp" id="sd-panel-integrations">
                    <?php $this->render_integrations_settings( $opts ); ?>
                    <div style="margin-top:24px;padding-top:20px;border-top:1px solid #f1f5f9">
                        <p class="sd-sh" style="margin:0 0 6px">Setup Wizard</p>
                        <p style="margin:0 0 12px;font-size:13px;color:#9ca3af">Re-run the initial setup to reconfigure your name, button, and monitoring settings.</p>
                        <a href="<?php echo esc_url( admin_url( 'admin.php?page=fixseal-wizard' ) ); ?>" class="button">🧙 Run Setup Wizard Again</a>
                    </div>
                </div>


            </div><!-- /content -->
        </div><!-- /sd-sw grid -->
        </div><!-- /wrap -->

        <?php
    }


    // ─── Add-ons settings panel ─────────────────────────────────────────────
    private function render_integrations_settings( $opts = [] ) {
        $plans_url = 'https://fixseal.dmitru.com';
        ?>
        <div class="postbox" style="padding:20px;margin-top:16px" id="sd-integrations">
            <h2 class="hndle" style="margin:0 0 4px;font-size:14px;font-weight:700">Optional Pro and Agency add-ons</h2>
            <p style="color:#6b7280;font-size:13px;margin:0 0 16px;line-height:1.6">This WordPress.org plugin is fully functional on its own. Paid features are provided by separate add-on plugins and services from FixSeal; no feature in this plugin requires a license key.</p>

            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:14px;margin-bottom:16px">
                <div style="border:1px solid #e5e7eb;border-radius:10px;padding:16px;background:#fff">
                    <div style="font-size:11px;font-weight:800;text-transform:uppercase;letter-spacing:.6px;color:#6366f1;margin-bottom:8px">Pro add-on</div>
                    <h3 style="font-size:14px;margin:0 0 8px;color:#111827">Workflow automation</h3>
                    <p style="font-size:12px;color:#6b7280;margin:0 0 10px;line-height:1.6">Adds Mailgun and SendGrid delivery, Jira/Teamwork/Linear/GitHub integrations, webhooks, and ticket push workflows in a separate plugin.</p>
                    <a class="button" href="<?php echo esc_url( $plans_url ); ?>" target="_blank" rel="noopener noreferrer">View Pro add-on</a>
                </div>
                <div style="border:1px solid #111827;border-radius:10px;padding:16px;background:#111827">
                    <div style="font-size:11px;font-weight:800;text-transform:uppercase;letter-spacing:.6px;color:#a5b4fc;margin-bottom:8px">Agency add-on</div>
                    <h3 style="font-size:14px;margin:0 0 8px;color:#fff">Client and multi-site tools</h3>
                    <p style="font-size:12px;color:rgba(255,255,255,.68);margin:0 0 10px;line-height:1.6">Adds white-label overlay branding, booking CTAs, central client-site reporting, and agency workflow features in a separate plugin.</p>
                    <a class="button button-primary" href="<?php echo esc_url( $plans_url ); ?>" target="_blank" rel="noopener noreferrer">View Agency add-on</a>
                </div>
            </div>

            <p style="font-size:12px;color:#9ca3af;margin:0">Add-ons are optional and installed separately. This screen advertises them only inside the WordPress admin area.</p>
            <?php do_action( 'fixseal_render_addons_panel', $opts, self::OPTION_KEY ); ?>
        </div>
        <?php
    }

    // ═════════════════════════════════════════════════════════════════════════
    // SETUP WIZARD PAGE
    // ═════════════════════════════════════════════════════════════════════════
    public function render_wizard_page() {
        if ( ! current_user_can( 'manage_options' ) ) return;

        // Delegate to the shared full-screen setup wizard (same design, same AJAX handler)
        $setup = new FixSeal_Setup();
        $setup->render();
        // render() calls exit, so nothing below runs
    }

    // ═════════════════════════════════════════════════════════════════════════
    // TOOLS PAGE
    // ═════════════════════════════════════════════════════════════════════════
    public function render_tools_page() {
        if ( ! current_user_can( 'manage_options' ) ) return;
        $nonce        = wp_create_nonce( 'fixseal_tools' );
        $report_nonce = wp_create_nonce( 'fixseal_fix_report' );
        ?>
        <div class="wrap" style="max-width:940px">

            <!-- ── Hero ── -->
            <div class="sd-tools-hero">
                <div class="sd-tools-hero-icon">🛠</div>
                <div>
                    <h1>Dev Tools</h1>
                    <p>Cache management, scheduled jobs, quick fixes, and server diagnostics.</p>
                </div>
                <div class="sd-tools-hero-actions">
                    <a href="<?php echo esc_url( admin_url( 'admin.php?page=fixseal-broken-links' ) ); ?>"
                       style="background:rgba(239,68,68,.15);color:#fca5a5;border:1px solid rgba(239,68,68,.3);border-radius:8px;padding:8px 14px;font-size:12px;font-weight:600;text-decoration:none;white-space:nowrap">
                        🔗 Broken Links
                    </a>
                    <a href="<?php echo esc_url( admin_url( 'admin.php?page=fixseal' ) ); ?>"
                       style="background:rgba(255,255,255,.1);color:rgba(255,255,255,.7);border:1px solid rgba(255,255,255,.15);border-radius:8px;padding:8px 14px;font-size:12px;font-weight:600;text-decoration:none;white-space:nowrap">
                        ← Dashboard
                    </a>
                </div>
            </div>

            <div class="sd-tools-grid">

                <!-- ── Cache Manager ── -->
                <div class="sd-tool-card">
                    <div class="sd-tool-card-top" style="background:#0ea5e9"></div>
                    <div class="sd-tool-card-header">
                        <div class="sd-tool-card-icon" style="background:#f0f9ff">🗄️</div>
                        <div>
                            <h2>Cache Manager</h2>
                            <p class="sd-tool-desc">Purge cache from installed cache plugins in one click — no hunting through plugin menus.</p>
                        </div>
                    </div>
                    <?php
                    $cache_plugins = FixSeal_Tools::detected_cache_plugins();
                    if ( empty( $cache_plugins ) ) : ?>
                        <p style="font-size:13px;color:#9ca3af;margin:0">No supported cache plugin detected.<br><span style="font-size:12px">Supports: W3 Total Cache, WP Super Cache, LiteSpeed Cache, WP Rocket, Autoptimize.</span></p>
                    <?php else : ?>
                        <div style="display:flex;flex-direction:column;gap:8px">
                        <?php foreach ( $cache_plugins as $cp ) : ?>
                            <div style="display:flex;align-items:center;gap:10px">
                                <button class="sd-cache-btn"
                                    data-cache-plugin="<?php echo esc_attr( $cp['id'] ); ?>"
                                    data-nonce="<?php echo esc_attr( $nonce ); ?>"
                                    data-label="<?php echo esc_attr( $cp['name'] ); ?>"
                                    style="border-left:3px solid <?php echo esc_attr( $cp['color'] ); ?>">
                                    <span style="width:8px;height:8px;border-radius:50%;background:<?php echo esc_attr( $cp['color'] ); ?>;flex-shrink:0"></span>
                                    <?php echo esc_html( $cp['name'] ); ?> — Purge Cache
                                </button>
                                <span class="sd-cache-result" style="display:none;font-size:12px;font-weight:600"></span>
                            </div>
                        <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- ── Quick Fixes ── -->
                <div class="sd-tool-card">
                    <div class="sd-tool-card-top" style="background:#f59e0b"></div>
                    <div class="sd-tool-card-header">
                        <div class="sd-tool-card-icon" style="background:#fffbeb">⚡</div>
                        <div>
                            <h2>One-Click Quick Fixes</h2>
                            <p class="sd-tool-desc">Safe, reversible fixes for the most common WordPress issues.</p>
                        </div>
                    </div>
                    <?php
                    $fixes = [
                        'clear_elementor_css' => [ 'label' => '🎨 Clear Elementor CSS Cache', 'desc' => 'Deletes stale CSS — pages regenerate on next visit.' ],
                        'flush_rewrite'       => [ 'label' => '🔗 Flush Permalinks',           'desc' => 'Rebuilds URL routing — fixes 404s on post/page URLs.' ],
                        'reset_gf_locks'      => [ 'label' => '🔓 Reset GF Entry Locks',       'desc' => 'Clears Gravity Forms locks from editing sessions.' ],
                        'clear_transients'    => [ 'label' => '🗑️ Clear All Transients',        'desc' => 'Resets all plugin and theme cached data.' ],
                    ];
                    foreach ( $fixes as $action => $meta ) : ?>
                    <div style="margin-bottom:12px">
                        <button class="button sd-fix-btn"
                            data-fix-action="<?php echo esc_attr( $action ); ?>"
                            data-nonce="<?php echo esc_attr( $nonce ); ?>"
                            data-label="<?php echo esc_attr( $meta['label'] ); ?>"
                            style="border-radius:6px;font-size:12px">
                            <?php echo esc_html( $meta['label'] ); ?>
                        </button>
                        <p style="margin:3px 0 0 0;font-size:11px;color:#9ca3af"><?php echo esc_html( $meta['desc'] ); ?></p>
                        <div class="sd-fix-result" style="display:none;font-size:12px;margin-top:4px;font-weight:600"></div>
                    </div>
                    <?php endforeach; ?>
                </div>

                <!-- ── WP Cron Inspector ── -->
                <div class="sd-tool-card sd-tool-card-full">
                    <div class="sd-tool-card-top" style="background:#6366f1"></div>
                    <div class="sd-tool-card-header">
                        <div class="sd-tool-card-icon" style="background:#eef2ff">⏱️</div>
                        <div>
                            <h2>WP-Cron Inspector</h2>
                            <p class="sd-tool-desc">Upcoming scheduled jobs — spot stuck or overdue tasks before they cause silent failures.</p>
                        </div>
                    </div>
                    <?php
                    $cron_array = (array) get_option( 'cron' );
                    $events     = [];
                    $now        = time();
                    if ( is_array( $cron_array ) ) {
                        foreach ( $cron_array as $timestamp => $hooks ) {
                            foreach ( $hooks as $hook => $instances ) {
                                foreach ( $instances as $args ) {
                                    $events[] = [
                                        'hook'      => $hook,
                                        'next_run'  => (int) $timestamp,
                                        'schedule'  => $args['schedule'] ?? false,
                                        'interval'  => $args['interval'] ?? 0,
                                        'overdue'   => (int) $timestamp < $now,
                                    ];
                                }
                            }
                        }
                    }
                    usort( $events, fn( $a, $b ) => $a['next_run'] - $b['next_run'] );
                    $events = array_slice( $events, 0, 20 );
                    ?>
                    <?php if ( empty( $events ) ) : ?>
                        <p style="font-size:13px;color:#9ca3af;margin:0">No scheduled cron events found.</p>
                    <?php else : ?>
                        <div style="background:#f9fafb;border-radius:8px;overflow:hidden;border:1px solid #f3f4f6">
                            <!-- Header row -->
                            <div class="sd-cron-row" style="background:#f3f4f6;border-bottom:1px solid #e5e7eb;padding:7px 14px">
                                <div style="font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:.5px;color:#6b7280">Hook</div>
                                <div style="font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:.5px;color:#6b7280">Next Run</div>
                                <div style="font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:.5px;color:#6b7280">Schedule</div>
                            </div>
                            <?php foreach ( $events as $ev ) :
                                $diff    = $ev['next_run'] - $now;
                                $is_over = $ev['overdue'];
                                $dot_col = $is_over ? '#ef4444' : '#10b981';
                                if ( ! $is_over && $diff < 300 ) $dot_col = '#f59e0b'; // due in < 5 min

                                if ( $is_over ) {
                                    $when = 'Overdue by ' . human_time_diff( $ev['next_run'], $now );
                                } elseif ( $diff < 60 ) {
                                    $when = 'In < 1 min';
                                } else {
                                    $when = 'In ' . human_time_diff( $now, $ev['next_run'] );
                                }

                                $schedule_label = $ev['schedule'] ?: 'once';
                                if ( $ev['interval'] > 0 ) {
                                    $secs = (int) $ev['interval'];
                                    if ( $secs >= DAY_IN_SECONDS )      $schedule_label .= ' (' . round( $secs / DAY_IN_SECONDS ) . 'd)';
                                    elseif ( $secs >= HOUR_IN_SECONDS ) $schedule_label .= ' (' . round( $secs / HOUR_IN_SECONDS ) . 'h)';
                                    else                                 $schedule_label .= ' (' . round( $secs / 60 ) . 'm)';
                                }
                            ?>
                            <div class="sd-cron-row" style="padding:8px 14px">
                                <div style="display:flex;align-items:center;gap:7px;min-width:0">
                                    <span style="width:7px;height:7px;border-radius:50%;background:<?php echo esc_attr( $dot_col ); ?>;flex-shrink:0"></span>
                                    <code style="font-size:11px;color:#374151;word-break:break-all"><?php echo esc_html( $ev['hook'] ); ?></code>
                                </div>
                                <div style="font-size:12px;color:<?php echo $is_over ? '#ef4444' : '#374151'; ?>;font-weight:<?php echo $is_over ? '700' : '400'; ?>">
                                    <?php echo esc_html( $when ); ?>
                                </div>
                                <div style="font-size:11px;color:#9ca3af;font-family:monospace"><?php echo esc_html( $schedule_label ); ?></div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                        <p style="margin:8px 0 0;font-size:11px;color:#9ca3af">Showing next <?php echo count( $events ); ?> events. Overdue (red) = WP-Cron has not fired on schedule — check if the site has traffic or if <code>DISABLE_WP_CRON</code> is set.</p>
                    <?php endif; ?>
                </div>

                <!-- ── Free Fix Report ── -->
                <div class="sd-tool-card sd-tool-card-dark sd-tool-card-full">
                    <div class="sd-tool-card-header">
                        <div class="sd-tool-card-icon" style="background:rgba(255,255,255,.1)">📄</div>
                        <div>
                            <h2>Free Fix Report</h2>
                            <p class="sd-tool-desc">Diagnose any issue and email a professional report to yourself or a client instantly.</p>
                        </div>
                    </div>
                    <form id="sd-report-form" data-nonce="<?php echo esc_attr( $report_nonce ); ?>">
                        <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-bottom:10px">
                            <div>
                                <label for="sd-report-name" style="display:block;font-size:11px;font-weight:700;color:rgba(255,255,255,.5);text-transform:uppercase;letter-spacing:.5px;margin-bottom:4px">Name</label>
                                <input id="sd-report-name" type="text" placeholder="Jane Smith"
                                    style="width:100%;background:rgba(255,255,255,.08);border:1px solid rgba(255,255,255,.15);color:#fff;border-radius:6px;padding:8px 10px;font-size:13px;box-sizing:border-box">
                            </div>
                            <div>
                                <label for="sd-report-email" style="display:block;font-size:11px;font-weight:700;color:rgba(255,255,255,.5);text-transform:uppercase;letter-spacing:.5px;margin-bottom:4px">Email</label>
                                <input id="sd-report-email" type="email" placeholder="jane@example.com"
                                    style="width:100%;background:rgba(255,255,255,.08);border:1px solid rgba(255,255,255,.15);color:#fff;border-radius:6px;padding:8px 10px;font-size:13px;box-sizing:border-box">
                            </div>
                        </div>
                        <div style="margin-bottom:14px">
                            <label for="sd-report-issue" style="display:block;font-size:11px;font-weight:700;color:rgba(255,255,255,.5);text-transform:uppercase;letter-spacing:.5px;margin-bottom:4px">Describe the Issue</label>
                            <textarea id="sd-report-issue" rows="3" placeholder="e.g. Contact form doesn't send emails since the last update."
                                style="width:100%;background:rgba(255,255,255,.08);border:1px solid rgba(255,255,255,.15);color:#fff;border-radius:6px;padding:8px 10px;font-size:13px;resize:vertical;box-sizing:border-box"></textarea>
                        </div>
                        <div style="display:flex;align-items:center;gap:12px">
                            <button type="submit" class="button"
                                style="background:#fff;color:#0f0f0f;border-color:#fff;font-weight:700;border-radius:8px;padding:8px 18px">
                                Send Free Report
                            </button>
                            <span style="font-size:12px;color:rgba(255,255,255,.35)">Emailed instantly — no login needed.</span>
                        </div>
                        <div id="sd-report-result" style="display:none;margin-top:10px;font-size:13px;font-weight:600"></div>
                    </form>
                </div>

                <!-- ── Server Environment ── -->
                <div class="sd-tool-card sd-tool-card-full" id="sd-environment">
                    <div class="sd-tool-card-top" style="background:#10b981"></div>
                    <div class="sd-tool-card-header">
                        <div class="sd-tool-card-icon" style="background:#ecfdf5">🖥️</div>
                        <div>
                            <h2>Server Environment</h2>
                            <p class="sd-tool-desc">Current server configuration and security settings.</p>
                        </div>
                    </div>
                    <?php
                    $php_ver   = phpversion();
                    $php_ok    = version_compare( $php_ver, '8.0', '>=' );
                    $php_warn  = ! $php_ok && version_compare( $php_ver, '7.4', '>=' );
                    $debug_on  = defined( 'WP_DEBUG' ) && WP_DEBUG;
                    $mem_raw   = ini_get( 'memory_limit' );
                    $mem_bytes = wp_convert_hr_to_bytes( $mem_raw );
                    $mem_ok    = $mem_bytes <= 0 || $mem_bytes >= 128 * MB_IN_BYTES;
                    $file_edit = ! ( defined( 'DISALLOW_FILE_EDIT' ) && DISALLOW_FILE_EDIT );
                    $rows_env  = [
                        [ 'label' => 'PHP Version',        'value' => $php_ver,                    'status' => $php_ok ? 'ok' : ( $php_warn ? 'warning' : 'critical' ), 'note' => $php_ok ? 'Recommended' : ( $php_warn ? 'Upgrade to PHP 8.0+ recommended' : 'End-of-life — upgrade immediately' ) ],
                        [ 'label' => 'WordPress Version',  'value' => get_bloginfo( 'version' ),   'status' => 'ok',                                                    'note' => '' ],
                        [ 'label' => 'PHP Memory Limit',   'value' => $mem_raw,                    'status' => $mem_ok ? 'ok' : 'warning',                              'note' => $mem_ok ? '' : 'Below recommended 128 MB' ],
                        [ 'label' => 'WP_DEBUG',           'value' => $debug_on ? 'ON' : 'Off',    'status' => $debug_on ? 'warning' : 'ok',                            'note' => $debug_on ? 'Disable in production' : '' ],
                        [ 'label' => 'File Editor',        'value' => $file_edit ? 'Enabled' : 'Disabled', 'status' => $file_edit ? 'warning' : 'ok',                  'note' => $file_edit ? 'Consider DISALLOW_FILE_EDIT' : 'Good' ],
                        [ 'label' => 'PHP max_input_vars', 'value' => ini_get( 'max_input_vars' ) ?: 'default', 'status' => 'ok',                                       'note' => '' ],
                        [ 'label' => 'Upload Max Size',    'value' => ini_get( 'upload_max_filesize' ), 'status' => 'ok',                                               'note' => '' ],
                    ];
                    $s_colors = [ 'ok' => '#10b981', 'warning' => '#f59e0b', 'critical' => '#ef4444' ];
                    ?>
                    <div style="display:grid;grid-template-columns:1fr 1fr;gap:0">
                    <?php foreach ( $rows_env as $r ) :
                        $col = $s_colors[ $r['status'] ] ?? '#9ca3af';
                    ?>
                        <div class="sd-env-row">
                            <div class="sd-env-dot" style="background:<?php echo esc_attr( $col ); ?>"></div>
                            <div>
                                <div style="font-size:11px;font-weight:700;color:#6b7280;text-transform:uppercase;letter-spacing:.4px"><?php echo esc_html( $r['label'] ); ?></div>
                                <div style="font-size:13px;color:#111827;font-family:monospace;margin-top:1px"><?php echo esc_html( $r['value'] ); ?>
                                    <?php if ( $r['note'] ) : ?>
                                    <span style="font-family:sans-serif;font-size:11px;color:<?php echo esc_attr( $col ); ?>;font-weight:600;margin-left:6px"><?php echo esc_html( $r['note'] ); ?></span>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                    </div>
                </div>

            </div><!-- /sd-tools-grid -->
        </div>
        <?php
    }

    // ─── Broken Links page ────────────────────────────────────────────────────
    public function render_broken_links_page() {
        if ( ! current_user_can( 'manage_options' ) ) return;
        global $wpdb;

        $table_404   = $wpdb->prefix . 'fixseal_404_log'; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        $has_table   = ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table_404 ) ) === $table_404 ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        $redir_nonce = wp_create_nonce( 'fixseal_redirects' );
        $redirects   = get_option( 'fixseal_redirects', [] );
        $redir_map   = [];
        foreach ( $redirects as $r ) {
            $redir_map[ rtrim( $r['from'], '/' ) ] = $r['to'];
        }

        // ── One-time cleanup: purge junk entries already in the log ──────────
        if ( $has_table ) {
            $probe_like_clauses = [
                "url LIKE '%/.git/%'",
                "url LIKE '%/.env%'",
                "url LIKE '%.sql%'",
                "url LIKE '%.bak%'",
                "url LIKE '%wp-plain.php%'",
                "url LIKE '%/up.php%'",
                "url LIKE '%/shell.php%'",
                "url LIKE '%/r57.php%'",
                "url LIKE '%/c99.php%'",
                "url LIKE '%/fixseal_lead/%'",
                "url LIKE '%?%'", // strip query-string entries
            ];
            $wpdb->query( "DELETE FROM {$table_404} WHERE " . implode( ' OR ', $probe_like_clauses ) ); // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared
        }

        $per_page   = 50;
        $curr_page  = max( 1, absint( wp_unslash( $_GET['sd404page'] ?? 1 ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended

        $total_unresolved = 0;
        if ( $has_table ) {
            $total_unresolved = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table_404}" ); // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        }

        ?>
        <div class="wrap" style="max-width:940px">

            <!-- ── Hero ── -->
            <div class="sd-bl-hero">
                <div class="sd-bl-hero-icon">🔗</div>
                <div>
                    <h1>Broken Links</h1>
                    <p>Genuine 404 errors from real page requests — bot probes, security scanners, and the plugin's own URLs are automatically filtered out.</p>
                    <?php if ( $total_unresolved > 0 ) : ?>
                    <span class="sd-bl-badge"><?php echo (int) $total_unresolved; ?> URLs logged</span>
                    <?php endif; ?>
                </div>
                <div style="margin-left:auto;display:flex;gap:8px;flex-shrink:0">
                    <a href="<?php echo esc_url( admin_url( 'admin.php?page=fixseal-tools' ) ); ?>"
                       style="background:rgba(255,255,255,.1);color:rgba(255,255,255,.7);border:1px solid rgba(255,255,255,.15);border-radius:8px;padding:8px 14px;font-size:12px;font-weight:600;text-decoration:none;white-space:nowrap">
                        ← Tools
                    </a>
                </div>
            </div>

            <!-- ── 404 Log ── -->
            <div class="sd-bl-card" id="sd-404-log" data-nonce="<?php echo esc_attr( $redir_nonce ); ?>">
                <div style="display:flex;align-items:center;gap:10px;margin-bottom:16px">
                    <div>
                        <h2 style="margin:0 0 3px;font-size:16px;font-weight:700">404 Log &amp; Redirects</h2>
                        <p style="margin:0;font-size:13px;color:#9ca3af">Pages returning 404 errors. Set a 301 redirect to restore each URL.</p>
                    </div>
                </div>

                <?php if ( ! $has_table ) : ?>
                <p style="color:#9ca3af;font-size:13px">404 log table not yet created — activate the plugin to initialise it.</p>
                <?php else :
                    $total_count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table_404}" ); // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                    $total_pages = max( 1, (int) ceil( $total_count / $per_page ) );
                    $curr_page   = min( $curr_page, $total_pages );

                    // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                    $all_rows = $wpdb->get_results( // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                        "SELECT url, referrer, hit_count, last_hit FROM {$table_404}
                         ORDER BY hit_count DESC, last_hit DESC LIMIT 2000",
                        ARRAY_A
                    // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                    );

                    usort( $all_rows, function ( $a, $b ) use ( $redir_map ) {
                        $pa = rtrim( wp_parse_url( $a['url'], PHP_URL_PATH ) ?? '', '/' );
                        $pb = rtrim( wp_parse_url( $b['url'], PHP_URL_PATH ) ?? '', '/' );
                        $ia = isset( $redir_map[ $pa ] ) ? 1 : 0;
                        $ib = isset( $redir_map[ $pb ] ) ? 1 : 0;
                        if ( $ia !== $ib ) return $ia - $ib;
                        return $b['hit_count'] - $a['hit_count'];
                    } );

                    $rows = array_slice( $all_rows, ( $curr_page - 1 ) * $per_page, $per_page );

                    if ( empty( $all_rows ) ) : ?>
                    <div style="display:flex;align-items:center;gap:8px;padding:16px 0">
                        <span style="color:#10b981;font-size:20px">✅</span>
                        <span style="font-size:14px;color:#6b7280;font-weight:500">No 404 errors logged yet — you're clean!</span>
                    </div>
                    <?php else : ?>

                    <!-- Bulk action bar -->
                    <div class="sd-bl-bar">
                        <label style="font-size:13px;font-weight:600;color:#374151;white-space:nowrap">Bulk redirect selected to:</label>
                        <input id="sd-bulk-redirect-dest" type="url" placeholder="https://yourdomain.com/"
                            style="flex:1;min-width:200px;padding:6px 10px;border:1px solid #d1d5db;border-radius:6px;font-size:13px"
                            value="<?php echo esc_attr( get_home_url( null, '/' ) ); ?>">
                        <button id="sd-bulk-redirect-btn" class="button button-primary" style="font-size:12px;white-space:nowrap;border-radius:6px">
                            Bulk Redirect Selected
                        </button>
                        <button id="sd-fix-all-404s-btn" class="button" style="font-size:12px;white-space:nowrap;background:#fef2f2;color:#b91c1c;border-color:#fca5a5;border-radius:6px"
                            data-nonce="<?php echo esc_attr( wp_create_nonce( 'fixseal_redirects' ) ); ?>">
                            Fix All Unresolved →
                        </button>
                        <span style="font-size:11px;color:#9ca3af">301 permanent redirects — best for SEO</span>
                        <div id="sd-bulk-redirect-msg" style="display:none;width:100%;font-size:12px;font-weight:600;margin-top:2px"></div>
                    </div>

                    <div style="overflow-x:auto">
                    <table class="sd-bl-table">
                        <thead>
                            <tr>
                                <th style="width:32px"><input type="checkbox" id="sd-404-check-all" title="Select all"></th>
                                <th>404 URL</th>
                                <th style="white-space:nowrap">Hits</th>
                                <th style="white-space:nowrap">Last Seen</th>
                                <th>Referrer</th>
                                <th style="white-space:nowrap">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ( $rows as $row ) :
                            $age      = human_time_diff( strtotime( $row['last_hit'] ) ) . ' ago';
                            $parsed   = wp_parse_url( $row['url'] );
                            $path     = rtrim( $parsed['path'] ?? '', '/' );
                            $is_redir = isset( $redir_map[ $path ] );
                            $hits     = (int) $row['hit_count'];
                        ?>
                            <tr style="<?php echo esc_attr( $is_redir ? 'opacity:.5' : '' ); ?>">
                                <td><input type="checkbox" class="sd-404-url-cb" value="<?php echo esc_attr( $row['url'] ); ?>" <?php echo $is_redir ? 'disabled' : ''; ?>></td>
                                <td style="max-width:320px;word-break:break-all">
                                    <a href="<?php echo esc_url( $row['url'] ); ?>" target="_blank" rel="noopener"
                                       style="color:#ef4444;text-decoration:none;font-family:monospace;font-size:11px">
                                        <?php echo esc_html( $row['url'] ); ?>
                                    </a>
                                    <?php if ( $is_redir ) : ?>
                                    <div style="font-size:11px;color:#10b981;margin-top:2px">↪ 301 → <?php echo esc_html( $redir_map[ $path ] ); ?></div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span style="font-weight:700;color:<?php echo esc_attr( $hits >= 10 ? '#ef4444' : '#f59e0b' ); ?>;background:<?php echo esc_attr( $hits >= 10 ? '#fef2f2' : '#fffbeb' ); ?>;padding:2px 8px;border-radius:100px;font-size:12px">
                                        <?php echo esc_html( $hits ); ?>
                                    </span>
                                </td>
                                <td style="color:#6b7280;white-space:nowrap;font-size:12px"><?php echo esc_html( $age ); ?></td>
                                <td style="max-width:160px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;color:#9ca3af;font-size:11px">
                                    <?php echo $row['referrer'] ? esc_html( $row['referrer'] ) : '<span style="color:#d1d5db">direct</span>'; ?>
                                </td>
                                <td style="white-space:nowrap">
                                    <?php if ( $is_redir ) : ?>
                                    <button class="button button-small sd-delete-redirect-btn" type="button" style="font-size:11px;color:#ef4444;border-color:#fca5a5;border-radius:5px"
                                        data-path="<?php echo esc_attr( $path ); ?>">
                                        Remove
                                    </button>
                                    <?php else : ?>
                                    <button class="button button-small sd-fix-404-btn" type="button" style="font-size:11px;border-radius:5px"
                                        data-url="<?php echo esc_attr( $row['url'] ); ?>">
                                        Set redirect →
                                    </button>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                    </div>

                    <?php if ( $total_pages > 1 ) :
                        $base_url = add_query_arg( [ 'page' => 'fixseal-broken-links' ], admin_url( 'admin.php' ) );
                    ?>
                    <div style="margin-top:16px;display:flex;align-items:center;gap:8px;flex-wrap:wrap">
                        <span style="font-size:12px;color:#6b7280">
                            Showing <?php echo esc_html( ( $curr_page - 1 ) * $per_page + 1 ); ?>–<?php echo esc_html( min( $curr_page * $per_page, $total_count ) ); ?> of <?php echo esc_html( $total_count ); ?>
                        </span>
                        <div style="margin-left:auto;display:flex;gap:4px">
                            <?php if ( $curr_page > 1 ) : ?>
                            <a href="<?php echo esc_url( add_query_arg( 'sd404page', $curr_page - 1, $base_url ) ); ?>" class="button button-small" style="font-size:11px">← Prev</a>
                            <?php endif; ?>
                            <?php for ( $p = max( 1, $curr_page - 2 ); $p <= min( $total_pages, $curr_page + 2 ); $p++ ) : ?>
                            <a href="<?php echo esc_url( add_query_arg( 'sd404page', $p, $base_url ) ); ?>"
                               class="button button-small <?php echo esc_attr( $p === $curr_page ? 'button-primary' : '' ); ?>"
                               style="font-size:11px"><?php echo esc_html( $p ); ?></a>
                            <?php endfor; ?>
                            <?php if ( $curr_page < $total_pages ) : ?>
                            <a href="<?php echo esc_url( add_query_arg( 'sd404page', $curr_page + 1, $base_url ) ); ?>" class="button button-small" style="font-size:11px">Next →</a>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endif; ?>

                    <p style="font-size:11px;color:#9ca3af;margin:12px 0 0">
                        <strong>SEO tip:</strong> 301 redirects pass ~90% of link equity to the destination page. Redirect to the closest matching live page — avoid routing everything to the homepage.
                    </p>
                    <?php endif; // empty rows ?>
                <?php endif; // has_table ?>
            </div>

            <!-- ── Active Redirects ── -->
            <?php if ( ! empty( $redirects ) ) : ?>
            <div style="background:#f0fdf4;border:1px solid #bbf7d0;border-radius:12px;padding:24px">
                <div style="display:flex;align-items:center;gap:10px;margin-bottom:16px">
                    <span style="font-size:20px">✅</span>
                    <h3 style="margin:0;font-size:15px;font-weight:700;color:#166534">Active 301 Redirects <span style="font-size:13px;font-weight:400;color:#16a34a">(<?php echo count( $redirects ); ?>)</span></h3>
                </div>
                <table style="width:100%;border-collapse:collapse;font-size:13px">
                    <thead>
                        <tr style="border-bottom:2px solid #bbf7d0;text-align:left">
                            <th style="padding:7px 10px;font-size:11px;font-weight:700;color:#166534;text-transform:uppercase">From (404 path)</th>
                            <th style="padding:7px 10px;font-size:11px;font-weight:700;color:#166534;text-transform:uppercase">To (destination)</th>
                            <th style="padding:7px 10px;font-size:11px;font-weight:700;color:#166534;text-transform:uppercase;white-space:nowrap">Created</th>
                            <th style="padding:7px 10px"></th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ( $redirects as $r ) :
                        $created = $r['created_at'] ? human_time_diff( strtotime( $r['created_at'] ) ) . ' ago' : '—';
                    ?>
                        <tr style="border-bottom:1px solid #bbf7d0">
                            <td style="padding:7px 10px;font-family:monospace;font-size:12px;color:#374151"><?php echo esc_html( $r['from'] ); ?></td>
                            <td style="padding:7px 10px;font-size:12px;max-width:260px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">
                                <a href="<?php echo esc_url( $r['to'] ); ?>" target="_blank" rel="noopener" style="color:#166534"><?php echo esc_html( $r['to'] ); ?></a>
                            </td>
                            <td style="padding:7px 10px;font-size:11px;color:#6b7280;white-space:nowrap"><?php echo esc_html( $created ); ?></td>
                            <td style="padding:7px 10px">
                                <button class="button button-small sd-delete-redirect-btn" type="button" style="font-size:11px;color:#ef4444;border-color:#fca5a5;border-radius:5px"
                                    data-path="<?php echo esc_attr( $r['from'] ); ?>">
                                    Remove
                                </button>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php endif; ?>

        </div>
        <?php
    }

    // ─── Fix Requests list columns ────────────────────────────────────────────
    public function custom_columns( $columns ) {
        $new = [];
        foreach ( $columns as $key => $label ) {
            if ( 'title' === $key ) {
                $new['sd_status'] = ''; // Unread indicator before title
            }
            $new[ $key ] = $label;
            if ( 'title' === $key ) {
                $new['sd_type']       = 'Type';
                $new['sd_urgency']    = 'Urgency';
                $new['sd_submitter']  = 'From';
                $new['sd_screenshot'] = 'Screenshot';
            }
        }
        unset( $new['date'] );
        $new['date'] = 'Date';
        return $new;
    }

    public function render_column( $column, $post_id ) {
        switch ( $column ) {
            case 'sd_status':
                $is_read = get_post_meta( $post_id, '_sd_read', true );
                if ( '1' !== $is_read ) {
                    echo '<span class="sd-new-badge" data-post="' . esc_attr( $post_id ) . '" '
                       . 'style="display:inline-block;background:#2563eb;color:#fff;font-size:9px;font-weight:800;padding:2px 6px;border-radius:10px;text-transform:uppercase;letter-spacing:.5px;vertical-align:middle;white-space:nowrap">New</span> ';
                    echo '<button class="sd-mark-read-btn" data-post="' . esc_attr( $post_id ) . '" '
                       . 'data-nonce="' . esc_attr( wp_create_nonce( 'fixseal_mark_read' ) ) . '" '
                       . 'style="background:none;border:none;font-size:10px;color:#9ca3af;cursor:pointer;padding:0;vertical-align:middle;white-space:nowrap">✓ Mark read</button>';
                }
                break;
            case 'sd_type':
                $type   = get_post_meta( $post_id, '_sd_request_type', true );
                $labels = [ 'fix' => '🔧 Fix', 'improve' => '✨ Improve', 'add' => '➕ Add', 'security' => '🔒 Security' ];
                echo esc_html( $labels[ $type ] ?? ucfirst( $type ) );
                break;
            case 'sd_urgency':
                $urgency = get_post_meta( $post_id, '_sd_urgency', true );
                $labels  = [ 'low' => 'Whenever', 'medium' => 'This week', 'high' => '🔴 URGENT' ];
                echo esc_html( $labels[ $urgency ] ?? $urgency );
                break;
            case 'sd_submitter':
                $name  = get_post_meta( $post_id, '_sd_submitter_name', true );
                $email = get_post_meta( $post_id, '_sd_submitter_email', true );
                if ( $name )  echo '<strong>' . esc_html( $name ) . '</strong><br>';
                if ( $email ) echo '<a href="mailto:' . esc_attr( $email ) . '">' . esc_html( $email ) . '</a>';
                break;
            case 'sd_screenshot':
                $url = get_post_meta( $post_id, '_sd_screenshot_url', true );
                if ( $url ) {
                    echo '<a href="' . esc_url( $url ) . '" target="_blank">';
                    echo '<img src="' . esc_url( $url ) . '" style="max-width:80px;max-height:50px;border-radius:4px;border:1px solid #ddd">';
                    echo '</a>';
                } else {
                    echo '<span style="color:#aaa">—</span>';
                }
                break;
        }
    }

    // ─── Fix Request detail meta box ──────────────────────────────────────────
    public function add_request_meta_box() {
        add_meta_box( 'fixseal_request_details', 'Request Details',    [ $this, 'render_request_meta_box' ],      'fixseal_lead', 'normal', 'high' );
        do_action( 'fixseal_add_request_meta_boxes' );
    }

    public function render_request_meta_box( $post ) {
        $url        = get_post_meta( $post->ID, '_sd_page_url', true );
        $type       = get_post_meta( $post->ID, '_sd_request_type', true );
        $name       = get_post_meta( $post->ID, '_sd_submitter_name', true );
        $email      = get_post_meta( $post->ID, '_sd_submitter_email', true );
        $screenshot      = get_post_meta( $post->ID, '_sd_screenshot_url', true );
        $attachment_url  = get_post_meta( $post->ID, '_sd_attachment_url', true );
        $attachment_mime = get_post_meta( $post->ID, '_sd_attachment_mime', true );
        $sel             = json_decode( get_post_meta( $post->ID, '_sd_selection', true ), true );
        $meta       = json_decode( get_post_meta( $post->ID, '_sd_meta', true ), true );
        $ip         = get_post_meta( $post->ID, '_sd_ip_address', true );
        $type_labels = [
            'bug' => '🐛 Something is broken', 'visual' => '👁️ Visual issue',
            'missing' => '❓ Can\'t find something', 'other' => '💡 Other feedback',
            'fix' => '🔧 Fix request', 'improve' => '✨ Improvement', 'add' => '➕ New feature', 'security' => '🔒 Security',
        ];
        ?>
        <div class="sd-meta-grid">
            <div class="sd-meta-item"><label>From</label>
                <span><strong><?php echo esc_html( $name ); ?></strong><br><a href="mailto:<?php echo esc_attr( $email ); ?>"><?php echo esc_html( $email ); ?></a></span></div>
            <div class="sd-meta-item"><label>Page</label>
                <a href="<?php echo esc_url( $url ); ?>" target="_blank" style="font-size:12px;word-break:break-all"><?php echo esc_html( $url ); ?></a></div>
            <div class="sd-meta-item"><label>Issue Type</label>
                <span><?php echo esc_html( $type_labels[ $type ] ?? $type ); ?></span></div>
            <?php if ( $ip ) : ?>
            <div class="sd-meta-item"><label>IP Address</label>
                <span style="font-family:monospace;font-size:12px"><?php echo esc_html( $ip ); ?></span></div>
            <?php endif; ?>
            <?php if ( ! empty( $meta['device_type'] ) ) : ?>
            <div class="sd-meta-item"><label>Device</label>
                <span><?php echo esc_html( $meta['device_type'] . ( ! empty( $meta['browser_name'] ) ? ' · ' . $meta['browser_name'] : '' ) ); ?></span></div>
            <?php endif; ?>
            <?php if ( ! empty( $meta['viewport'] ) ) : ?>
            <div class="sd-meta-item"><label>Viewport / Screen</label>
                <span style="font-size:12px"><?php echo esc_html( $meta['viewport'] . ( ! empty( $meta['screen_resolution'] ) ? ' (screen: ' . $meta['screen_resolution'] . ')' : '' ) ); ?></span></div>
            <?php endif; ?>
            <?php if ( ! empty( $meta['language'] ) || ! empty( $meta['timezone'] ) ) : ?>
            <div class="sd-meta-item"><label>Locale</label>
                <span style="font-size:12px"><?php echo esc_html( implode( ' · ', array_filter( [ $meta['language'] ?? '', $meta['timezone'] ?? '' ] ) ) ); ?></span></div>
            <?php endif; ?>
            <?php if ( $sel && ! empty( $sel['width'] ) ) : ?>
            <div class="sd-meta-item"><label>Selected Area</label>
                <span style="font-family:monospace;font-size:12px"><?php printf( 'x=%d y=%d %dpx × %dpx', intval( $sel['x'] ), intval( $sel['y'] ), intval( $sel['width'] ), intval( $sel['height'] ) ); ?></span></div>
            <?php endif; ?>
        </div>
        <?php if ( $screenshot ) : ?>
        <div class="sd-screenshot-box">
            <label style="font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.5px;color:#6b7280">Screenshot</label>
            <a href="<?php echo esc_url( $screenshot ); ?>" target="_blank"><img src="<?php echo esc_url( $screenshot ); ?>" alt="Screenshot"></a>
        </div>
        <?php endif; ?>
        <?php if ( $attachment_url ) : ?>
        <div class="sd-screenshot-box" style="margin-top:12px">
            <label style="font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.5px;color:#6b7280">Attached File</label>
            <?php if ( $attachment_mime && strncmp( $attachment_mime, 'image/', 6 ) === 0 ) : ?>
                <a href="<?php echo esc_url( $attachment_url ); ?>" target="_blank">
                    <img src="<?php echo esc_url( $attachment_url ); ?>" alt="Attached file" style="max-width:100%;border-radius:6px;border:1px solid #e5e7eb;display:block;margin-top:6px">
                </a>
            <?php else : ?>
                <a href="<?php echo esc_url( $attachment_url ); ?>" target="_blank"
                   style="display:inline-flex;align-items:center;gap:6px;margin-top:6px;font-size:13px;color:#0070cc;text-decoration:none;padding:8px 12px;background:#f9fafb;border:1px solid #e5e7eb;border-radius:6px">
                    <?php echo strncmp( $attachment_mime, 'video/', 6 ) === 0 ? '🎬' : '📄'; ?>
                    <?php echo esc_html( basename( $attachment_url ) ); ?>
                    <span style="font-size:11px;color:#9ca3af">(<?php echo esc_html( $attachment_mime ); ?>)</span>
                </a>
            <?php endif; ?>
        </div>
        <?php endif; ?>
        <?php if ( $meta ) : ?>
        <div class="sd-tech-box"><?php
            printf( 'WP %s · PHP %s · Theme: %s<br>%s<br>%s',
                esc_html( $meta['wordpress_version'] ?? '' ), esc_html( $meta['php_version'] ?? '' ),
                esc_html( $meta['active_theme'] ?? '' ), esc_html( mb_substr( $meta['browser'] ?? '', 0, 100 ) ),
                esc_html( $meta['timestamp'] ?? '' ) );
        ?></div>
        <?php endif; ?>
        <?php
    }
}

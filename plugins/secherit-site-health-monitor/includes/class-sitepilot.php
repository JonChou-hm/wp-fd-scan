<?php
// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Own scan-history tables; dashboard queries must reflect the latest scan and pruning.
if ( ! defined( 'ABSPATH' ) ) { exit; }
class Secherit_SitePilot {
    private static $instance;
    protected $settings;
    private $scan_writes_failed = false;
    private $admin_screens = array();
    public static function instance() {
        if ( ! self::$instance ) {
            self::$instance = class_exists( 'Secherit_SitePilot_Pro', false ) ? new Secherit_SitePilot_Pro() : new self();
        }
        return self::$instance;
    }
    public static function defaults() {
        return array( 'watch_urls' => array( home_url( '/' ) ) );
    }
    public static function activate() {
        self::ensure_schema( true );
        if ( false === get_option( 'sitepilot_settings', false ) ) {
            add_option( 'sitepilot_settings', self::defaults(), '', false );
        }
        self::schedule_events();
    }
    public static function ensure_schema( $force = false ) {
        global $wpdb;
        if ( ! $force && '1' === get_option( 'sitepilot_schema_version' ) ) { return true; }
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $charset = $wpdb->get_charset_collate();
        $c = $wpdb->prefix . 'sitepilot_checks';
        $e = $wpdb->prefix . 'sitepilot_events';
        dbDelta( "CREATE TABLE $c (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            kind varchar(32) NOT NULL,
            target varchar(255) NOT NULL DEFAULT '',
            status varchar(16) NOT NULL,
            summary text NOT NULL,
            details longtext NULL,
            metric decimal(12,3) NULL,
            created_at datetime NOT NULL,
            PRIMARY KEY  (id),
            KEY created_at (created_at),
            KEY kind_status (kind,status)
        ) $charset;" );
        dbDelta( "CREATE TABLE $e (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            severity varchar(16) NOT NULL,
            source varchar(32) NOT NULL,
            message text NOT NULL,
            context longtext NULL,
            created_at datetime NOT NULL,
            PRIMARY KEY  (id),
            KEY created_at (created_at),
            KEY severity (severity)
        ) $charset;" );
        $ok = self::tables_exist();
        if ( $ok ) { update_option( 'sitepilot_schema_version', '1', false ); }
        else { delete_option( 'sitepilot_schema_version' ); }
        return $ok;
    }
    private static function tables_exist() {
        global $wpdb;
        foreach ( array( 'sitepilot_checks', 'sitepilot_events' ) as $suffix ) {
            $table = $wpdb->prefix . $suffix;
            if ( $table !== $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) ) { return false; }
        }
        return true;
    }
    public static function deactivate() {
        // Single events have arguments (schedule signatures or backup IDs).
        // wp_clear_scheduled_hook without arguments does not remove those events.
        foreach ( array( 'sitepilot_scan_event', 'sitepilot_weekly_event', 'sitepilot_license_event', 'sitepilot_visual_event', 'sitepilot_advanced_event', 'sitepilot_after_update_event', 'sitepilot_backup_verify' ) as $hook ) {
            wp_unschedule_hook( $hook );
        }
    }
    public static function schedule_events() {
        self::ensure_schema();
        $pilot = self::instance();
        if ( $pilot instanceof Secherit_SitePilot_Pro ) {
            $pilot->schedule_pro_events();
            return;
        }
        // Upgrades from 1.1.1 may still have old jobs in the cron queue.
        self::deactivate();
    }
    /** DB-backed lease: compare-and-delete prevents one request releasing another's lock. */
    public static function acquire_monitor_lock( $name, $ttl = 300 ) {
        global $wpdb;
        $name = 'sitepilot_lease_' . sanitize_key( $name );
        $now = time();
        $token = ( $now + max( 60, (int) $ttl ) ) . ':' . wp_generate_uuid4();
        $old = $wpdb->get_var( $wpdb->prepare( 'SELECT option_value FROM %i WHERE option_name = %s', $wpdb->options, $name ) );
        if ( null !== $old && (int) $old > $now ) { return false; }
        if ( null !== $old ) {
            $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE option_name = %s AND option_value = %s', $wpdb->options, $name, $old ) );
        }
        // The unique option_name index makes INSERT IGNORE atomic across workers.
        $won = $wpdb->query( $wpdb->prepare( 'INSERT IGNORE INTO %i (option_name, option_value, autoload) VALUES (%s, %s, %s)', $wpdb->options, $name, $token, 'no' ) );
        return 1 === $won ? $token : false;
    }
    public static function release_monitor_lock( $name, $token ) {
        global $wpdb;
        if ( ! is_string( $token ) || '' === $token ) { return; }
        $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE option_name = %s AND option_value = %s', $wpdb->options, 'sitepilot_lease_' . sanitize_key( $name ), $token ) );
    }
    /** GET requests must not follow arbitrary query-driven actions. Only core plain permalinks are allowed. */
    public static function public_query( $query ) {
        if ( null === $query || '' === $query ) { return ''; }
        return preg_match( '/\A(?:p|page_id)=[1-9][0-9]{0,9}\z/D', $query ) ? '?' . $query : null;
    }
    private function clean_public_url( $url ) {
        if ( ! is_string( $url ) ) { return ''; }
        $url = trim( $url );
        if ( ! $url ) { return ''; }
        if ( '/' === $url[0] && ( ! isset( $url[1] ) || '/' !== $url[1] ) ) {
            $site = wp_parse_url( home_url() );
            $origin = $site['scheme'] . '://' . $site['host'] . ( isset( $site['port'] ) ? ':' . $site['port'] : '' );
            $url = $origin . $url;
        }
        $url = esc_url_raw( $url, array( 'https', 'http' ) );
        if ( ! $url ) { return ''; }
        $host = wp_parse_url( $url, PHP_URL_HOST );
        $our_host = wp_parse_url( home_url( '/' ), PHP_URL_HOST );
        if ( ! $host || strcasecmp( $host, $our_host ) !== 0 ) { return ''; }
        if ( wp_parse_url( $url, PHP_URL_USER ) || wp_parse_url( $url, PHP_URL_PASS ) ) { return ''; }
        $query = self::public_query( wp_parse_url( $url, PHP_URL_QUERY ) );
        if ( null === $query ) { return ''; }
        $path = wp_parse_url( $url, PHP_URL_PATH ) ?: '/';
        // Avoid administrative and action endpoints, including encoded traversal.
        $decoded = rawurldecode( $path );
        if ( preg_match( '~(?:^|/)(?:wp-admin|wp-login\.php|wp-cron\.php|xmlrpc\.php|wp-json)(?:/|$)~i', $decoded ) || preg_match( '~(?:^|/)\.\.?(?:/|$)~', $decoded ) || false !== strpos( $decoded, '\\' ) ) { return ''; }
        $scheme = wp_parse_url( home_url(), PHP_URL_SCHEME ) ?: 'https';
        $port = wp_parse_url( home_url(), PHP_URL_PORT );
        $base = wp_parse_url( home_url( '/' ), PHP_URL_PATH ) ?: '/';
        if ( '/' !== $base && 0 !== strpos( $path . '/', trailingslashit( $base ) ) ) { return ''; }
        $canonical = $scheme . '://' . $our_host . ( $port ? ':' . (int) $port : '' ) . $path . $query;
        // History uses a 255-byte target column. Do not probe or store a truncated URL.
        return strlen( $canonical ) <= 255 ? $canonical : '';
    }
    protected function __construct() {
        $this->settings = wp_parse_args( (array) get_option( 'sitepilot_settings', array() ), static::defaults() );
        add_action( 'admin_menu', array( $this, 'menu' ) );
        add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
        add_action( 'admin_enqueue_scripts', array( $this, 'menu_assets' ) );
        add_action( 'rest_api_init', array( $this, 'routes' ) );
        add_action( 'admin_post_sitepilot_first_scan', array( $this, 'first_scan' ) );
        add_action( 'admin_post_sitepilot_settings', array( $this, 'save_settings' ) );
        add_action( 'admin_post_sitepilot_export', array( $this, 'export_csv' ) );
        add_action( 'admin_post_sitepilot_repair', array( $this, 'safe_repair' ) );
        add_action( 'admin_post_sitepilot_ignore', array( $this, 'ignore_check' ) );
    }
    public function pro() { return false; }
    public function has_pro_addon() { return false; }
    // The separately installed add-on supplies pro(); Free alone always returns false.
    public function page_limit() { return $this->pro() ? 20 : 5; }
    public function get_settings() { $s = $this->settings; $s['watch_urls'] = array_values( array_unique( array_filter( array_map( array( $this, 'clean_public_url' ), array_slice( (array) $s['watch_urls'], 0, $this->page_limit() ) ) ) ) ); return $s; }
    const UPGRADE_URL = 'https://secherit.dk/product/secherit-sitepilot/';

    public function admin_tabs() {
        $tabs = array(
            'overview' => array( 'dashicons-chart-area', 'Overview' ),
            'optimize' => array( 'dashicons-performance', 'Optimize' ),
            'pages' => array( 'dashicons-admin-links', 'Page checks' ),
            'forms' => array( 'dashicons-feedback', 'Forms & buttons' ),
            'events' => array( 'dashicons-warning', 'Error activity' ),
            'reports' => array( 'dashicons-media-spreadsheet', 'Reports' ),
            'settings' => array( 'dashicons-admin-generic', 'Settings' ),
            'maintenance' => array( 'dashicons-admin-tools', 'Maintenance' ),
            'smartfix' => array( 'dashicons-admin-tools', 'Smart Fix' ),
            'license' => array( 'dashicons-awards', 'Plans & license' ),
            'issues' => array( 'dashicons-flag', 'Action center' ),
            'repairs' => array( 'dashicons-admin-tools', 'Link repairs' ),
            'monitors' => array( 'dashicons-search', 'Important elements' ),
            'updates' => array( 'dashicons-update', 'Update protection' ),
            'visual' => array( 'dashicons-visibility', 'Visual tests' ),
            'advanced' => array( 'dashicons-dashboard', 'Advanced monitors' ),
        );
        if ( $this->has_pro_addon() && ! method_exists( $this, 'render_smart_fix' ) ) { unset( $tabs['smartfix'] ); }
        return $tabs;
    }

    public function navigation_groups() {
        $tabs = $this->admin_tabs();
        $groups = array(
            'overview' => array( 'Overview', 'dashicons-dashboard', array( 'overview', 'optimize', 'issues' ) ),
            'monitoring' => array( 'Monitoring', 'dashicons-chart-area', array( 'pages', 'forms', 'monitors', 'advanced', 'visual' ) ),
            'protection' => array( 'Protection', 'dashicons-shield-alt', array( 'updates', 'repairs', 'smartfix', 'maintenance' ) ),
            'reports' => array( 'Reports', 'dashicons-media-spreadsheet', array( 'reports', 'events' ) ),
            'settings' => array( 'Settings', 'dashicons-admin-generic', array( 'settings' ) ),
            'license' => array( 'Plans & license', 'dashicons-awards', array( 'license' ) ),
        );
        if ( ! $this->has_pro_addon() ) {
            // Free shows read-only previews; keep every route registered but list them in one place.
            $previews = array( 'issues', 'monitors', 'advanced', 'visual', 'updates', 'repairs', 'smartfix' );
            foreach ( $groups as $key => $group ) { $groups[$key][2] = array_values( array_diff( $group[2], $previews ) ); }
            $license = $groups['license'];
            unset( $groups['license'] );
            $groups['premium'] = array( __( 'Premium', 'secherit-site-health-monitor' ), 'dashicons-star-filled', $previews );
            $groups['license'] = $license;
        }
        foreach ( $groups as $key => $group ) {
            $groups[$key][2] = array_values( array_intersect( $group[2], array_keys( $tabs ) ) );
        }
        return $groups;
    }
    public function navigation_url( $slug ) {
        return admin_url( 'admin.php?page=sitepilot' . ( 'overview' === $slug ? '' : '-' . $slug ) );
    }
    public function render_navigation( $current ) {
        $groups = $this->navigation_groups();
        $tabs = $this->admin_tabs();
        $active = 'overview';
        foreach ( $groups as $key => $group ) {
            if ( in_array( $current, $group[2], true ) ) { $active = $key; break; }
        }
        require SITEPILOT_DIR . 'includes/navigation-view.php';
    }
    public function grouped_submenu( $submenu ) {
        foreach ( $this->navigation_groups() as $group ) {
            foreach ( $group[2] as $slug ) {
                $page = 'overview' === $slug ? 'sitepilot' : 'sitepilot-' . $slug;
                if ( $submenu === $page ) { return 'overview' === $group[2][0] ? 'sitepilot' : 'sitepilot-' . $group[2][0]; }
            }
        }
        return $submenu;
    }

    public function menu() {
        $this->admin_screens[] = add_menu_page( 'Secherit Site Health Monitor', 'Site Health Monitor', 'manage_options', 'sitepilot', array( $this, 'admin' ), 'dashicons-shield-alt', 58 );
        $primary = array();
        foreach ( $this->navigation_groups() as $group ) { $primary[ $group[2][0] ] = $group[0]; }
        foreach ( $this->admin_tabs() as $slug => $tab ) {
            $menu_slug = 'overview' === $slug ? 'sitepilot' : 'sitepilot-' . $slug;
            $this->admin_screens[] = add_submenu_page( 'sitepilot', 'Site Health Monitor · ' . $tab[1], $primary[$slug] ?? $tab[1], 'manage_options', $menu_slug, array( $this, 'admin' ) );
        }
        // Keep every route registered for WordPress permission checks. Compact the
        // visible menu only when menu-header.php renders it, after admin routing.
        add_filter( 'parent_file', array( $this, 'compact_sidebar' ), 99 );
        add_filter( 'submenu_file', array( $this, 'grouped_submenu' ) );
    }

    public function compact_sidebar( $parent ) {
        global $submenu, $plugin_page, $submenu_file;
        if ( empty( $submenu['sitepilot'] ) ) { return $parent; }
        $primary = array();
        foreach ( $this->navigation_groups() as $group ) {
            $slug = $group[2][0];
            $primary[] = 'overview' === $slug ? 'sitepilot' : 'sitepilot-' . $slug;
        }
        $visible = array();
        foreach ( $primary as $route ) {
            foreach ( $submenu['sitepilot'] as $item ) {
                if ( isset( $item[2] ) && $route === $item[2] ) { $visible[] = $item; break; }
            }
        }
        // Preserve the original menu if another plugin has altered the registrations.
        if ( count( $visible ) !== count( $primary ) ) { return $parent; }
        if ( is_string( $plugin_page ) && ( 'sitepilot' === $plugin_page || ( 0 === strpos( $plugin_page, 'sitepilot-' ) && isset( $this->admin_tabs()[ substr( $plugin_page, 10 ) ] ) ) ) ) {
            $parent = 'sitepilot';
            $submenu_file = $this->grouped_submenu( $plugin_page );
            // Older links use sitepilot&tab=... rather than a dedicated route.
            if ( 'sitepilot' === $plugin_page ) {
                // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only menu highlighting.
                $tab = sanitize_key( wp_unslash( $_GET['tab'] ?? 'overview' ) );
                if ( isset( $this->admin_tabs()[ $tab ] ) ) { $submenu_file = $this->grouped_submenu( 'overview' === $tab ? 'sitepilot' : 'sitepilot-' . $tab ); }
            }
        }
        $submenu['sitepilot'] = $visible;
        return $parent;
    }

    public function menu_assets() {
        if ( current_user_can( 'manage_options' ) ) {
            wp_enqueue_style( 'sitepilot-menu', SITEPILOT_URL . 'assets/admin-menu.css', array(), SITEPILOT_VERSION );
        }
    }

    public function assets( $hook ) {
        if ( ! in_array( $hook, $this->admin_screens, true ) ) { return; }
        wp_enqueue_style( 'sitepilot-menu', SITEPILOT_URL . 'assets/admin-menu.css', array(), SITEPILOT_VERSION );
        wp_enqueue_style( 'sitepilot-admin', SITEPILOT_URL . 'assets/admin.css', array(), SITEPILOT_VERSION . '.' . (int) filemtime( SITEPILOT_DIR . 'assets/admin.css' ) );
        wp_enqueue_style( 'sitepilot-optimize', SITEPILOT_URL . 'assets/optimize.css', array( 'sitepilot-admin' ), SITEPILOT_VERSION . '.' . (int) filemtime( SITEPILOT_DIR . 'assets/optimize.css' ) );
        wp_enqueue_script( 'sitepilot-admin', apply_filters( 'sitepilot_admin_script_url', SITEPILOT_URL . 'assets/admin.js' ), array(), apply_filters( 'sitepilot_admin_script_version', SITEPILOT_VERSION ), true );
        wp_enqueue_script( 'sitepilot-settings', SITEPILOT_URL . 'assets/settings.js', array(), SITEPILOT_VERSION . '.' . (int) filemtime( SITEPILOT_DIR . 'assets/settings.js' ), true );
        wp_localize_script( 'sitepilot-admin', 'SitePilotAdmin', array( 'root' => esc_url_raw( rest_url( 'sitepilot/v1/' ) ), 'nonce' => wp_create_nonce( 'wp_rest' ), 'running' => __( 'Running checks…', 'secherit-site-health-monitor' ) ) );
    }
    public function admin() {
        if ( ! current_user_can( 'manage_options' ) ) { wp_die( esc_html__( 'Permission denied', 'secherit-site-health-monitor' ) ); }
        require SITEPILOT_DIR . 'includes/admin-view.php';
    }
    public function routes() {
        register_rest_route( 'sitepilot/v1', '/scan', array( 'methods' => 'POST', 'callback' => array( $this, 'rest_scan' ), 'permission_callback' => array( $this, 'admin_permission' ) ) );
    }
    /** Premium overrides this to enable one-click optimizations. */
    public function can_optimize() { return false; }
    public function admin_permission() { return current_user_can( 'manage_options' ); }
    public function rest_scan() {
        $result = $this->run_scan();
        return is_wp_error( $result ) ? $result : rest_ensure_response( array( 'ok' => true, 'result' => $result ) );
    }

    protected function run_scan( $watch = null ) {
        $lease = self::acquire_monitor_lock( 'scan' );
        if ( ! $lease ) { return new WP_Error( 'running', 'Scan already running or the scan lock is unavailable.', array( 'status' => 429 ) ); }
        try {
            if ( ! self::tables_exist() && ! self::ensure_schema( true ) ) { throw new RuntimeException( 'Scan history tables are unavailable.' ); }
            if ( null !== $watch ) {
                $saved = (array) get_option( 'sitepilot_settings', array() );
                $saved['watch_urls'] = $watch;
                if ( ! update_option( 'sitepilot_settings', $saved, false ) && $saved !== get_option( 'sitepilot_settings' ) ) {
                    throw new RuntimeException( 'Could not save monitoring pages.' );
                }
                $this->settings['watch_urls'] = $watch;
            }
            $this->scan_writes_failed = false;
            $result = $this->scan();
            if ( is_wp_error( $result ) ) { update_option( 'sitepilot_scan_error', $result->get_error_message(), false ); }
            else { delete_option( 'sitepilot_scan_error' ); }
            return $result;
        } catch ( Throwable $e ) {
            $message = 'Scan could not finish. Check database permissions and the WordPress error log, then try again.';
            update_option( 'sitepilot_scan_error', $message, false );
            return new WP_Error( 'sitepilot_scan_failed', $message, array( 'status' => 500 ) );
        } finally { self::release_monitor_lock( 'scan', $lease ); }
    }

    /** Pages suggested for the first scan: home, plus contact and checkout when they exist. */
    public function suggested_watch() {
        $watch = $this->get_settings()['watch_urls'];
        if ( $watch === array( $this->clean_public_url( home_url( '/' ) ) ) ) {
            foreach ( array( 'contact', 'contact-us', 'kontakt' ) as $slug ) {
                $page = get_page_by_path( $slug, OBJECT, 'page' );
                if ( $page && 'publish' === $page->post_status && ! $page->post_password ) {
                    $watch[] = get_permalink( $page );
                    break;
                }
            }
            $checkout_id = function_exists( 'wc_get_page_id' ) ? wc_get_page_id( 'checkout' ) : 0;
            $checkout = $checkout_id > 0 ? get_post( $checkout_id ) : null;
            if ( $checkout && 'publish' === $checkout->post_status && ! $checkout->post_password ) {
                $watch[] = get_permalink( $checkout );
            }
            $watch = $this->parse_urls( implode( "\n", $watch ), $this->page_limit() );
        }
        return $watch;
    }

    /** Pages on this site worth monitoring, as label => URL, for the settings screen. */
    public function suggested_pages() {
        $out = array( __( 'Home page', 'secherit-site-health-monitor' ) => home_url( '/' ) );
        $groups = array(
            __( 'Contact', 'secherit-site-health-monitor' ) => array( 'contact', 'contact-us', 'kontakt' ),
            __( 'Pricing', 'secherit-site-health-monitor' ) => array( 'pricing', 'prices', 'priser' ),
            __( 'About', 'secherit-site-health-monitor' ) => array( 'about', 'about-us', 'om-os', 'om' ),
        );
        foreach ( $groups as $label => $slugs ) {
            foreach ( $slugs as $slug ) {
                $page = get_page_by_path( $slug, OBJECT, 'page' );
                if ( $page && 'publish' === $page->post_status && ! $page->post_password ) { $out[ $label ] = get_permalink( $page ); break; }
            }
        }
        if ( function_exists( 'wc_get_page_id' ) ) {
            foreach ( array( 'shop' => __( 'Shop', 'secherit-site-health-monitor' ), 'cart' => __( 'Cart', 'secherit-site-health-monitor' ), 'checkout' => __( 'Checkout', 'secherit-site-health-monitor' ) ) as $key => $label ) {
                $id = wc_get_page_id( $key );
                $page = $id > 0 ? get_post( $id ) : null;
                if ( $page && 'publish' === $page->post_status && ! $page->post_password ) { $out[ $label ] = get_permalink( $page ); }
            }
        }
        $posts_page = (int) get_option( 'page_for_posts' );
        if ( $posts_page && 'publish' === get_post_status( $posts_page ) ) { $out[ __( 'Blog', 'secherit-site-health-monitor' ) ] = get_permalink( $posts_page ); }
        return array_filter( array_map( array( $this, 'clean_public_url' ), $out ) );
    }

    /** Runs a scan from outside the dashboard (first-run and after-update checks). */
    public function run_background_scan( $watch = null ) {
        return $this->run_scan( $watch );
    }

    public function render_first_scan() {
        $watch = $this->suggested_watch();
        require SITEPILOT_DIR . 'includes/first-scan-view.php';
    }

    public function first_scan() {
        if ( ! current_user_can( 'manage_options' ) ) { wp_die( 'Not permitted.', '', array( 'response' => 403 ) ); }
        check_admin_referer( 'sitepilot_first_scan' );
        $input = isset( $_POST['watch_urls'] ) && is_string( $_POST['watch_urls'] ) ? sanitize_textarea_field( wp_unslash( $_POST['watch_urls'] ) ) : '';
        $watch = $this->parse_urls( $input, $this->page_limit() );
        if ( ! $watch ) {
            $this->redirect( 'overview', 'first_scan_invalid' );
        }
        $result = $this->run_scan( $watch );
        $this->redirect( 'overview', is_wp_error( $result ) ? 'first_scan_failed' : 'first_scan_complete' );
    }

    public function save_settings() {
        if ( ! current_user_can( 'manage_options' ) ) { wp_die( 'Not permitted.', '', array( 'response' => 403 ) ); }
        check_admin_referer( 'sitepilot_settings' );
        $watch = $this->parse_urls( sanitize_textarea_field( wp_unslash( $_POST['watch_urls'] ?? '' ) ), $this->page_limit() );
        $this->settings['watch_urls'] = $watch ?: array( home_url( '/' ) );
        $this->settings = apply_filters( 'sitepilot_save_monitoring_settings', $this->settings );
        update_option( 'sitepilot_settings', $this->settings, false );
        if ( isset( $_POST['sitepilot_uninstall_field'] ) ) {
            update_option( 'sitepilot_delete_data_on_uninstall', isset( $_POST['sitepilot_delete_data'] ) ? '1' : '0', false );
        }
        $this->event( 'info', 'settings', 'Monitoring settings updated.' );
        $this->redirect( 'settings', 'saved' );
    }
    protected function parse_urls( $input, $max ) {
        $out = array();
        foreach ( array_slice( preg_split( '/\r\n|\r|\n/', (string) $input ), 0, 60 ) as $line ) {
            $line = trim( $line );
            if ( isset( $line[0] ) && '/' === $line[0] && 0 !== strpos( $line, '//' ) ) { $line = home_url( $line ); }
            $url = $this->clean_public_url( $line );
            if ( $url && ! in_array( $url, $out, true ) ) { $out[] = $url; }
            if ( count( $out ) >= $max ) { break; }
        }
        return $out;
    }
    protected function require_admin_post( $action ) {
        if ( ! current_user_can( 'manage_options' ) ) { wp_die( 'Not permitted.', '', array( 'response' => 403 ) ); }
        check_admin_referer( $action );
    }
    protected function redirect( $tab, $status ) {
        wp_safe_redirect( add_query_arg( array( 'page' => 'sitepilot', 'tab' => $tab, 'notice' => $status ), admin_url( 'admin.php' ) ) );
        exit;
    }
    public function log_check( $kind, $target, $status, $summary, $details = array(), $metric = null ) {
        global $wpdb;
        $data = array(
            'kind' => sanitize_key( $kind ), 'target' => substr( esc_url_raw( $target ), 0, 255 ),
            'status' => sanitize_key( $status ), 'summary' => sanitize_text_field( $summary ),
            'details' => wp_json_encode( $details ), 'metric' => $metric,
            'created_at' => current_time( 'mysql', true ),
        );
        $formats = array( '%s', '%s', '%s', '%s', '%s', '%f', '%s' );
        $written = $wpdb->insert( $wpdb->prefix . 'sitepilot_checks', $data, $formats );
        if ( false === $written && self::ensure_schema( true ) ) { $written = $wpdb->insert( $wpdb->prefix . 'sitepilot_checks', $data, $formats ); }
        if ( false === $written ) {
            $this->scan_writes_failed = true;
            update_option( 'sitepilot_history_error', 'Check results could not be saved. Check database permissions and run checks again.', false );
            return false;
        }
        if ( 'fail' === $status ) { do_action( 'sitepilot_check_failed', $kind, $target, $summary ); }
        return true;
    }
    public function event( $severity, $source, $message, $context = array() ) {
        global $wpdb;
        $data = array(
            'severity' => sanitize_key( $severity ), 'source' => sanitize_key( $source ),
            'message' => sanitize_text_field( $message ), 'context' => wp_json_encode( $context ),
            'created_at' => current_time( 'mysql', true ),
        );
        $formats = array( '%s', '%s', '%s', '%s', '%s' );
        $written = $wpdb->insert( $wpdb->prefix . 'sitepilot_events', $data, $formats );
        if ( false === $written && self::ensure_schema( true ) ) { $written = $wpdb->insert( $wpdb->prefix . 'sitepilot_events', $data, $formats ); }
        if ( false === $written ) { update_option( 'sitepilot_event_error', 'Activity could not be saved. Check database permissions.', false ); return false; }
        delete_option( 'sitepilot_event_error' );
        return true;
    }
    private function get_url( $url, $timeout = 6 ) {
        $deadline = microtime( true ) + $timeout;
        for ( $i = 0; $i <= 3; $i++ ) {
            $remaining = $deadline - microtime( true );
            if ( $remaining <= 0 ) { break; }
            $response = wp_safe_remote_get( $url, array( 'timeout' => max( 1, $remaining ), 'redirection' => 0, 'limit_response_size' => 1024 * 1024,
                'headers' => array( 'User-Agent' => 'SitePilot/' . SITEPILOT_VERSION . ' (+site-monitor)', 'Cache-Control' => 'no-cache' ), 'cookies' => array() ) );
            if ( is_wp_error( $response ) ) { return $response; }
            if ( ! in_array( (int) wp_remote_retrieve_response_code( $response ), array( 301, 302, 303, 307, 308 ), true ) ) { $response['sitepilot_final_url'] = $url; $response['sitepilot_hops'] = $i; return $response; }
            $location = wp_remote_retrieve_header( $response, 'location' );
            $next = is_string( $location ) && '' !== $location ? $this->clean_public_url( $this->resolve_link( $url, $location ) ) : '';
            if ( ! $next || $next === $url ) { return new WP_Error( 'sitepilot_redirect', 'Redirect leaves the supported public monitoring scope.' ); }
            $url = $next;
        }
        return new WP_Error( 'sitepilot_redirect', 'Redirect limit or request deadline exceeded.' );
    }
    private function describe_response( $response, $kind ) {
        if ( is_wp_error( $response ) ) {
            return array( 'warning', 'Could not verify: ' . self::request_error_reason( $response ) );
        }
        $code = (int) wp_remote_retrieve_response_code( $response );
        if ( $code >= 200 && $code < 300 ) { return array( 'pass', 'HTTP ' . $code ); }
        if ( in_array( $code, array( 404, 410 ), true ) ) { return array( 'fail', 'Not found (HTTP ' . $code . ').' ); }
        if ( 'page' === $kind && $code >= 500 ) { return array( 'fail', 'Server error (HTTP ' . $code . ').' ); }
        $reasons = array(
            401 => 'the address is password protected (HTTP 401).',
            403 => 'access was denied (HTTP 403). A firewall or security plugin probably blocked the scanner.',
            405 => 'the server refused the request method (HTTP 405).',
            429 => 'the server is rate limiting requests (HTTP 429).',
            503 => 'the server is temporarily unavailable (HTTP 503).',
        );
        if ( isset( $reasons[ $code ] ) ) { return array( 'warning', 'Could not verify: ' . $reasons[ $code ] ); }
        if ( $code >= 300 && $code < 400 ) { return array( 'warning', 'Could not verify: the address redirects (HTTP ' . $code . ').' ); }
        if ( $code >= 500 ) { return array( 'warning', 'Could not verify: the linked server returned an error (HTTP ' . $code . ').' ); }
        return array( 'warning', 'Could not verify: unexpected response (HTTP ' . $code . ').' );
    }
    /** Plain-language reason for a failed HTTP request. */
    public static function request_error_reason( $error ) {
        $msg = is_wp_error( $error ) ? $error->get_error_message() : (string) $error;
        if ( is_wp_error( $error ) && 'sitepilot_redirect' === $error->get_error_code() ) { return rtrim( $msg, '.' ) . '.'; }
        $map = array(
            'timed out' => 'the address took too long to answer (timed out).',
            'cURL error 28' => 'the address took too long to answer (timed out).',
            'resolve host' => 'the domain name could not be found (DNS).',
            'cURL error 6:' => 'the domain name could not be found (DNS).',
            'refused' => 'the server refused the connection.',
            'cURL error 7:' => 'the server could not be reached.',
            'SSL' => 'there is a problem with the SSL certificate.',
            'certificate' => 'there is a problem with the SSL certificate.',
            'A valid URL was not provided' => 'the address is not a valid public URL.',
        );
        foreach ( $map as $needle => $reason ) {
            if ( false !== stripos( $msg, $needle ) ) { return $reason; }
        }
        $msg = trim( wp_strip_all_tags( $msg ) );
        return $msg ? 'the request failed (' . mb_substr( $msg, 0, 120 ) . ').' : 'the request failed or timed out.';
    }
    /** Plain-language explanations of health checks: what, why, fix. */
    public static function health_explanations() {
        return array(
            'file_editor' => array(
                'what' => 'Anyone who logs in as an administrator can edit your theme and plugin code directly from the WordPress dashboard (Appearance > Theme File Editor).',
                'why' => 'If a hacker gets hold of an admin password, they can use this editor to insert malicious code. One typo can also take the whole site down. Most sites never need it.',
                'fix' => 'Turn the editor off by adding define( \'DISALLOW_FILE_EDIT\', true ); to wp-config.php, or ask your host or developer to do it. Nothing else on the site changes.',
            ),
            'debug_display' => array(
                'what' => 'WordPress shows technical error messages directly on your website.',
                'why' => 'Visitors can see ugly error text, and hackers can learn file paths and details about your setup.',
                'fix' => 'Set WP_DEBUG_DISPLAY to false in wp-config.php, or ask your host. Errors can still be saved to a private log file.',
            ),
            'https' => array(
                'what' => 'Your website does not use a secure https address.',
                'why' => 'Browsers mark the site as "Not secure", Google ranks it lower, and data sent through forms can be read by others.',
                'fix' => 'Ask your host to install a free SSL certificate (Let\'s Encrypt), then change the site address to https:// under Settings > General.',
            ),
            'cron' => array(
                'what' => 'The automatic schedule that runs Site Health Monitor scans is missing.',
                'why' => 'Without it, your site is not checked automatically and you will not get alerts.',
                'fix' => 'Deactivate and reactivate the plugin, or use the repair button. If it keeps disappearing, ask your host whether WordPress Cron is disabled.',
            ),
            'search_visibility' => array(
                'what' => 'The setting "Discourage search engines from indexing this site" is turned on, so Google is asked to leave your whole site out of search results.',
                'why' => 'Nobody can find you on Google. This setting is often left on by mistake after a site was built or moved.',
                'fix' => 'Go to Settings > Reading, untick "Discourage search engines from indexing this site" and save. Then ask Google to index your home page in Search Console.',
            ),
            'page_noindex' => array(
                'what' => 'This page contains a "noindex" instruction, so Google will not show it in search results.',
                'why' => 'If this is one of your important pages, people cannot find it on Google.',
                'fix' => 'In your SEO plugin, open the page and allow it in search results (in Yoast: Advanced > Allow search engines to show this page). If the instruction comes from your host or a security plugin, remove it there. Ignore this if the page should be private.',
            ),
            'mixed_content' => array(
                'what' => 'Some images, scripts or styles on this secure https page are still loaded over insecure http.',
                'why' => 'Browsers may block these files or show "Not secure", which can break the layout and scare visitors.',
                'fix' => 'Change the addresses to https:// in the page or theme settings. A search-and-replace plugin can update old http:// addresses in the database. Back up first.',
            ),
            'seo_basics' => array(
                'what' => 'This page has no title or no meta description for search results.',
                'why' => 'Google then writes its own text, which is often less clear, and fewer people click your result.',
                'fix' => 'Add a page title and a short description (about 150 characters) in your SEO plugin, for example in the Yoast box below the page editor.',
            ),
            'redirect_chain' => array(
                'what' => 'Some links on this page go through two or more redirects before they reach the right page.',
                'why' => 'Every redirect makes the page slower to open, and search engines may stop following long chains.',
                'fix' => 'Edit the links so they point straight to the final address. You can see the final address by opening the link in your browser.',
            ),
            'php_dom' => array(
                'what' => 'Your server is missing a standard PHP component (DOM) that is needed to read page content.',
                'why' => 'Without it, links, forms and buttons on your pages cannot be checked.',
                'fix' => 'Ask your host to enable the PHP DOM extension. It is free and takes them a few minutes.',
            ),
        );
    }
    /**
     * Explains a warning or problem row: what it means and what to do.
     * Shared by the Free and Premium dashboards.
     *
     * @return array{message:string,url:string,label:string}
     */
    public static function issue_help( $row ) {
        $details = (array) json_decode( $row->details ?? '', true );
        $code = (int) ( $details['code'] ?? 0 );
        $summary = (string) ( $row->summary ?? '' );
        $out = array( 'message' => '', 'url' => '', 'label' => '' );
        if ( in_array( $row->kind, array( 'page', 'link' ), true ) ) {
            $where = '';
            if ( 'link' === $row->kind && ! empty( $details['source_url'] ) ) { $where = ' The link is on: ' . ( wp_parse_url( $details['source_url'], PHP_URL_PATH ) ?: '/' ) . '.'; }
            if ( 401 === $code ) {
                $out['message'] = 'The address asks for a login, so the scanner cannot see it. That is fine for private pages. If visitors should see it, remove the password protection.' . $where;
            } elseif ( in_array( $code, array( 403, 429 ), true ) ) {
                $out['message'] = 'The page probably works for visitors, but the server blocked the automatic check. If it opens normally in a private browser window, allow the user agent "SitePilot" in your firewall or security plugin (Wordfence, Cloudflare and similar), or ignore this if the link points to another website.' . $where;
            } elseif ( $code >= 300 && $code < 400 ) {
                $out['message'] = 'The address redirects somewhere the scanner does not follow (for example to another domain). Update the link to point straight to the final address.' . $where;
            } elseif ( $code >= 500 ) {
                $out['message'] = 'The server returned an error. If it is another website, it may be temporarily down; scan again later. If it keeps failing, replace or remove the link.' . $where;
            } elseif ( 0 === $code && false !== stripos( $summary, 'timed out' ) ) {
                $out['message'] = 'The address answered too slowly. Open it in a browser: if it is slow there too, check your hosting or caching. If it is fast, scan again; a single slow answer is not a problem.' . $where;
            } elseif ( 0 === $code && false !== stripos( $summary, 'DNS' ) ) {
                $out['message'] = 'The domain does not exist or does not resolve. Check the address for typos, or remove the link if the website has closed.' . $where;
            } elseif ( 0 === $code && false !== stripos( $summary, 'SSL' ) ) {
                $out['message'] = 'Browsers will show a security warning for this address. Renew or fix the SSL certificate, or link to a working https address.' . $where;
            } else {
                $out['message'] = 'Open the address in a private browser window. If it works there, the check was probably blocked or interrupted; scan again. If it does not work, fix or remove it.' . $where;
            }
        } elseif ( in_array( $row->kind, array( 'form', 'button' ), true ) && 'warning' === $row->status ) {
            $out['message'] = 'Forms and buttons are only checked when the page itself loads. Fix the page problem shown for the same address first, then scan again.';
        } elseif ( 'health' === $row->kind && isset( self::health_explanations()[ $details['check'] ?? '' ] ) && 'plugin_updates' !== ( $details['check'] ?? '' ) ) {
            $e = self::health_explanations()[ $details['check'] ];
            $examples = array_map( 'esc_url_raw', array_slice( (array) ( $details['examples'] ?? array() ), 0, 3 ) );
            if ( $examples ) { $e['what'] .= ' ' . __( 'For example:', 'secherit-site-health-monitor' ) . ' ' . implode( ', ', $examples ) . '.'; }
            $out = array_merge( $out, $e, array( 'message' => $e['what'] . ' ' . $e['why'] . ' ' . $e['fix'] ) );
        } elseif ( 'health' === $row->kind && 'plugin_updates' === ( $details['check'] ?? '' ) ) {
            $names = (array) ( $details['plugins'] ?? array() );
            $out['message'] = ( $names ? 'Waiting for updates: ' . implode( ', ', array_slice( $names, 0, 10 ) ) . ( count( $names ) > 10 ? ' and ' . ( count( $names ) - 10 ) . ' more' : '' ) . '. ' : '' ) . 'Outdated plugins are the most common way sites get hacked. Back up your site, then update.';
            $out['url'] = admin_url( 'plugins.php?plugin_status=upgrade' );
            $out['label'] = 'Show plugins with updates';
        } elseif ( in_array( $row->status, array( 'warning', 'fail', 'critical' ), true ) ) {
            $out['message'] = 'Site Health Monitor could not confirm that this check is healthy: ' . rtrim( $summary, '.' ) . '. Run another scan after making changes to confirm the fix.';
        }
        return $out;
    }

    public function scan() {
        global $wpdb;
        $start = microtime( true );
        $targets = array_values( array_unique( array_filter( array_map( array( $this, 'clean_public_url' ), array_slice( (array) $this->settings['watch_urls'], 0, $this->page_limit() ) ) ) ) );
        $cursor = (int) get_option( 'sitepilot_scan_cursor', 0 );
        if ( $targets ) {
            $offset = $cursor % count( $targets );
            $targets = array_merge( array_slice( $targets, $offset ), array_slice( $targets, 0, $offset ) );
        }
        $results = array(
            'pages' => 0, 'target_pages' => count( $targets ), 'unverified_pages' => 0,
            'broken' => 0, 'forms' => 0, 'buttons' => 0,
            'checked_links' => 0, 'discovered_links' => 0, 'unverified_links' => 0,
        );
        // Keep the most recent complete link inventory per monitored page. This
        // gives link rotation a stable pool even when the page batch changes.
        $inventory = array_intersect_key( (array) get_option( 'sitepilot_link_inventory', array() ), array_fill_keys( $targets, true ) );
        $link_queue = array();
        foreach ( $targets as $url ) {
            if ( $results['pages'] >= 6 || ( $results['pages'] > 0 && microtime( true ) - $start > 14 ) ) { break; }
            $url = $this->clean_public_url( $url );
            if ( ! $url ) { continue; }
            $begin = microtime( true );
            $response = $this->get_url( $url, 5 );
            $ms = round( ( microtime( true ) - $begin ) * 1000 );
            $code = is_wp_error( $response ) ? 0 : wp_remote_retrieve_response_code( $response );
            list( $status, $message ) = $this->describe_response( $response, 'page' );
            $this->log_check( 'page', $url, $status, 'pass' === $status ? $message . ' · ' . $ms . ' ms' : $message, array( 'code' => $code, 'latency_ms' => $ms, 'error' => is_wp_error( $response ) ? mb_substr( $response->get_error_message(), 0, 200 ) : '' ), $ms );
            $results['pages']++;
            if ( 'warning' === $status ) { $results['unverified_pages']++; }
            if ( 'pass' !== $status ) {
                $this->record_unverified_elements( $url );
                continue;
            }
            $body = wp_remote_retrieve_body( $response );
            $type = (string) wp_remote_retrieve_header( $response, 'content-type' );
            if ( '' === trim( $body ) || ( $type && false === stripos( $type, 'html' ) ) || strlen( $body ) >= 1024 * 1024 ) {
                $this->record_unverified_elements( $url );
                continue;
            }
            $dom = class_exists( 'DOMDocument' ) ? new DOMDocument() : null;
            if ( ! $dom ) { $this->log_check( 'health', $url, 'warning', 'PHP DOM extension missing; form and link parsing unavailable.', array( 'check' => 'php_dom' ) ); $this->record_unverified_elements( $url ); continue; }
            $old = libxml_use_internal_errors( true );
            $parsed = $dom->loadHTML( '<?xml encoding="UTF-8">' . $body, LIBXML_NONET | LIBXML_NOWARNING | LIBXML_NOERROR );
            libxml_clear_errors();
            libxml_use_internal_errors( $old );
            if ( ! $parsed ) { $this->record_unverified_elements( $url ); continue; }
            $this->log_check( 'health', $url, 'info', 'HTML parsing available.', array( 'check' => 'php_dom' ) );
            $this->page_quality_checks( $url, $response, $dom );
            $forms = $dom->getElementsByTagName( 'form' );
            $buttons = $dom->getElementsByTagName( 'button' );
            $form_count = $forms->length;
            $button_count = $buttons->length;
            $results['forms'] += $form_count;
            $results['buttons'] += $button_count;
            $this->log_check( 'form', $url, $form_count ? 'pass' : 'info', $form_count ? "$form_count rendered form(s) detected; submission not tested." : 'No rendered forms detected.', array( 'count' => $form_count, 'scope' => 'render_presence_only' ), $form_count );
            $this->log_check( 'button', $url, 'info', "$button_count HTML button(s) detected; interactions not simulated.", array( 'count' => $button_count ), $button_count );
            $page_links = array();
            $complete = true;
            foreach ( $dom->getElementsByTagName( 'a' ) as $link ) {
                $href = trim( $link->getAttribute( 'href' ) );
                if ( '' === $href || '#' === $href || preg_match( '#^(mailto:|tel:|javascript:|data:)#i', $href ) ) { continue; }
                $absolute = $this->resolve_link( $response['sitepilot_final_url'] ?? $url, $href );
                $safe = $this->clean_public_url( $absolute );
                if ( $safe && $safe !== $url ) {
                    if ( count( $page_links ) >= 500 && ! isset( $page_links[ $safe ] ) ) { $complete = false; continue; }
                    $page_links[ $safe ] = true;
                }
            }
            $inventory[ $url ] = array( 'at' => time(), 'complete' => $complete, 'links' => array_keys( $page_links ) );
        }
        // Build a deterministic pool from the last successful discovery of each page.
        foreach ( $inventory as $source => $entry ) {
            foreach ( (array) ( $entry['links'] ?? array() ) as $link ) {
                if ( ! isset( $link_queue[ $link ] ) ) { $link_queue[ $link ] = $source; }
            }
        }
        ksort( $link_queue, SORT_STRING );
        $results['discovered_links'] = count( $link_queue );
        $links = array_keys( $link_queue );
        $link_cursor = (int) get_option( 'sitepilot_link_scan_cursor', 0 );
        if ( $links ) {
            $offset = $link_cursor % count( $links );
            $links = array_merge( array_slice( $links, $offset ), array_slice( $links, 0, $offset ) );
        }
        $links = array_slice( $links, 0, 60 );
        $chains = array();
        $chain_checked = array();
        foreach ( $links as $link ) {
            if ( microtime( true ) - $start > 22 ) { break; }
            $r = $this->get_url( $link, 3 );
            $code = is_wp_error( $r ) ? 0 : wp_remote_retrieve_response_code( $r );
            list( $status, $message ) = $this->describe_response( $r, 'link' );
            $results['checked_links']++;
            if ( 'fail' === $status ) { $results['broken']++; }
            if ( 'warning' === $status ) { $results['unverified_links']++; }
            if ( 'pass' === $status ) {
                $chain_checked[ $link_queue[ $link ] ] = true;
                if ( (int) ( $r['sitepilot_hops'] ?? 0 ) >= 2 ) { $chains[ $link_queue[ $link ] ][] = $link; }
            }
            $this->log_check( 'link', $link, $status, $message, array( 'code' => $code, 'source_url' => $link_queue[ $link ], 'error' => is_wp_error( $r ) ? mb_substr( $r->get_error_message(), 0, 200 ) : '' ) );
        }
        foreach ( array_keys( $chain_checked ) as $source ) {
            $found = $chains[ $source ] ?? array();
            $n = count( $found );
            $this->log_check( 'health', $source, $n ? 'warning' : 'pass',
                $n ? sprintf( /* translators: %d: number of links. */ _n( '%d link on this page goes through several redirects.', '%d links on this page go through several redirects.', $n, 'secherit-site-health-monitor' ), $n ) : __( 'Checked links reach their page without redirect chains.', 'secherit-site-health-monitor' ),
                array( 'check' => 'redirect_chain', 'count' => $n, 'examples' => array_slice( $found, 0, 5 ) ), $n );
        }
        $this->health_checks();
        if ( $this->scan_writes_failed || ! $results['pages'] ) {
            return new WP_Error( 'sitepilot_scan_incomplete', 'Scan incomplete: results could not be saved or no valid page was checked. Review monitoring settings and database permissions, then retry.', array( 'status' => 500 ) );
        }
        if ( $targets ) { update_option( 'sitepilot_scan_cursor', $cursor + $results['pages'], false ); }
        if ( $results['checked_links'] ) { update_option( 'sitepilot_link_scan_cursor', $link_cursor + $results['checked_links'], false ); }
        update_option( 'sitepilot_link_inventory', $inventory, false );
        delete_option( 'sitepilot_history_error' );
        if ( class_exists( 'Secherit_SitePilot_Growth', false ) ) { Secherit_SitePilot_Growth::record_scan(); }
        update_option( 'sitepilot_last_scan', array( 'at' => time(), 'duration' => round( microtime( true ) - $start, 2 ), 'results' => $results ), false );
        $this->event( 'info', 'scanner', 'Website scan finished.', $results );
        $wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE created_at < %s", $wpdb->prefix . 'sitepilot_checks', gmdate( 'Y-m-d H:i:s', time() - 90 * DAY_IN_SECONDS ) ) );
        $wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE created_at < %s", $wpdb->prefix . 'sitepilot_events', gmdate( 'Y-m-d H:i:s', time() - 90 * DAY_IN_SECONDS ) ) );
        return $results;
    }
    /** Free checks on a loaded page: hidden from Google, mixed content and missing title or description. */
    private function page_quality_checks( $url, $response, DOMDocument $dom ) {
        $robots = '';
        foreach ( $dom->getElementsByTagName( 'meta' ) as $meta ) {
            $name = strtolower( trim( $meta->getAttribute( 'name' ) ) );
            if ( in_array( $name, array( 'robots', 'googlebot' ), true ) ) { $robots .= ' ' . strtolower( $meta->getAttribute( 'content' ) ); }
        }
        $header = wp_remote_retrieve_header( $response, 'x-robots-tag' );
        $header = strtolower( is_array( $header ) ? implode( ' ', $header ) : (string) $header );
        $noindex = false !== strpos( $robots, 'noindex' ) || preg_match( '/(^|[\s,])none([\s,]|$)/', trim( $robots ) ) || false !== strpos( $header, 'noindex' );
        // WooCommerce hides cart, checkout and account pages from Google on purpose.
        $private = $this->is_private_shop_page( $url );
        $this->log_check( 'health', $url, $noindex ? ( $private ? 'info' : 'fail' ) : 'pass',
            $noindex ? ( $private ? __( 'Hidden from Google on purpose. WooCommerce does this for cart, checkout and account pages, and that is normal.', 'secherit-site-health-monitor' ) : __( 'This page tells Google not to show it in search results (noindex).', 'secherit-site-health-monitor' ) ) : __( 'Search engines are allowed to show this page.', 'secherit-site-health-monitor' ),
            array( 'check' => 'page_noindex', 'source' => false !== strpos( $header, 'noindex' ) ? 'header' : ( $noindex ? 'meta' : '' ) ) );

        if ( 'https' === wp_parse_url( $url, PHP_URL_SCHEME ) ) {
            $insecure = array();
            $attrs = array( 'img' => array( 'src' ), 'script' => array( 'src' ), 'iframe' => array( 'src' ), 'source' => array( 'src' ), 'video' => array( 'src', 'poster' ), 'audio' => array( 'src' ), 'embed' => array( 'src' ), 'link' => array( 'href' ) );
            foreach ( $attrs as $tag => $names ) {
                foreach ( $dom->getElementsByTagName( $tag ) as $el ) {
                    if ( 'link' === $tag && ! in_array( strtolower( $el->getAttribute( 'rel' ) ), array( 'stylesheet', 'icon', 'preload' ), true ) ) { continue; }
                    foreach ( $names as $attr ) {
                        $value = trim( $el->getAttribute( $attr ) );
                        if ( 0 === stripos( $value, 'http://' ) ) { $insecure[ $value ] = true; }
                    }
                }
            }
            $n = count( $insecure );
            $this->log_check( 'health', $url, $n ? 'warning' : 'pass',
                $n ? sprintf( /* translators: %d: number of files. */ _n( '%d file on this secure page is loaded over insecure http.', '%d files on this secure page are loaded over insecure http.', $n, 'secherit-site-health-monitor' ), $n ) : __( 'All images, scripts and styles load over https.', 'secherit-site-health-monitor' ),
                array( 'check' => 'mixed_content', 'count' => $n, 'examples' => array_slice( array_keys( $insecure ), 0, 5 ) ), $n );
        }

        $titles = $dom->getElementsByTagName( 'title' );
        $title = $titles->length ? trim( $titles->item( 0 )->textContent ) : '';
        $description = '';
        foreach ( $dom->getElementsByTagName( 'meta' ) as $meta ) {
            if ( 'description' === strtolower( trim( $meta->getAttribute( 'name' ) ) ) ) { $description = trim( $meta->getAttribute( 'content' ) ); break; }
        }
        if ( $private ) { // Search results text does not matter for pages Google never shows.
            $this->log_check( 'health', $url, 'info', __( 'Not needed: this page is not shown in search results.', 'secherit-site-health-monitor' ), array( 'check' => 'seo_basics', 'missing' => array() ) );
            return;
        }
        $missing = array();
        if ( '' === $title ) { $missing[] = __( 'page title', 'secherit-site-health-monitor' ); }
        if ( '' === $description ) { $missing[] = __( 'meta description', 'secherit-site-health-monitor' ); }
        $this->log_check( 'health', $url, $missing ? 'warning' : 'pass',
            /* translators: %s: missing items, such as "meta description". */
            $missing ? sprintf( __( 'Missing for search results: %s.', 'secherit-site-health-monitor' ), implode( ', ', $missing ) ) : __( 'Page title and meta description are set.', 'secherit-site-health-monitor' ),
            array( 'check' => 'seo_basics', 'title' => mb_substr( $title, 0, 120 ), 'missing' => $missing ) );
    }
    /** Cart, checkout and account pages are meant to stay out of search results. */
    private function is_private_shop_page( $url ) {
        if ( ! function_exists( 'wc_get_page_id' ) ) { return false; }
        foreach ( array( 'cart', 'checkout', 'myaccount' ) as $key ) {
            $id = wc_get_page_id( $key );
            if ( $id > 0 && $this->clean_public_url( get_permalink( $id ) ) === $this->clean_public_url( $url ) ) { return true; }
        }
        return false;
    }
    private function record_unverified_elements( $url ) {
        foreach ( array( 'form', 'button' ) as $kind ) {
            $this->log_check( $kind, $url, 'warning', 'Not checked: the page did not load, so forms and buttons could not be inspected.', array( 'scope' => 'render_presence_only' ) );
        }
    }
    private function resolve_link( $base, $href ) {
        if ( preg_match( '~^[a-z][a-z0-9+.-]*:~i', $href ) && ! preg_match( '~^https?://~i', $href ) ) { return ''; }
        // WordPress resolves relative paths, query references and trailing slashes.
        return WP_Http::make_absolute_url( $href, $base );
    }
    protected function health_checks() {
        $hidden = '0' === (string) get_option( 'blog_public', '1' );
        $this->log_check( 'health', home_url(), $hidden ? 'fail' : 'pass', $hidden ? __( 'The whole site asks search engines not to index it (Settings > Reading).', 'secherit-site-health-monitor' ) : __( 'Search engines are allowed to index the site.', 'secherit-site-health-monitor' ), array( 'check' => 'search_visibility' ) );
        $ssl = is_ssl() || 'https' === wp_parse_url( home_url(), PHP_URL_SCHEME );
        $this->log_check( 'health', home_url(), $ssl ? 'pass' : 'fail', $ssl ? 'HTTPS is configured.' : 'HTTPS is not configured.', array( 'check' => 'https' ) );
        $debug_visible = defined( 'WP_DEBUG' ) && WP_DEBUG && defined( 'WP_DEBUG_DISPLAY' ) && WP_DEBUG_DISPLAY;
        $this->log_check( 'health', home_url(), $debug_visible ? 'fail' : 'pass', $debug_visible ? 'WP_DEBUG_DISPLAY is enabled with WP_DEBUG.' : 'WordPress debug output is not enabled.', array( 'check' => 'debug_display' ) );
        $this->log_check( 'health', home_url(), version_compare( PHP_VERSION, '8.1', '>=' ) ? 'pass' : 'info', 'PHP ' . PHP_VERSION . ' installed.', array( 'check' => 'php_version' ) );
        $updates = get_site_transient( 'update_plugins' );
        $pending = isset( $updates->response ) && is_array( $updates->response ) ? $updates->response : array();
        $count = count( $pending );
        $names = array();
        if ( $count ) {
            if ( ! function_exists( 'get_plugins' ) ) { require_once ABSPATH . 'wp-admin/includes/plugin.php'; }
            $installed = get_plugins();
            foreach ( array_keys( $pending ) as $file ) {
                $names[] = sanitize_text_field( $installed[ $file ]['Name'] ?? dirname( $file ) );
            }
        }
        $list = $names ? ': ' . implode( ', ', array_slice( $names, 0, 3 ) ) . ( $count > 3 ? ' +' . ( $count - 3 ) . ' more' : '' ) : '';
        $this->log_check( 'health', home_url(), $count ? 'warning' : 'pass', $count ? sprintf( /* translators: %s, %d and numbered placeholders are counts, sizes or milliseconds. */ _n( '%d plugin update available', '%d plugin updates available', $count, 'secherit-site-health-monitor' ), $count ) . $list . '.' : 'No known plugin updates pending.', array( 'check' => 'plugin_updates', 'count' => $count, 'plugins' => $names ), $count );
    }
    public function export_csv() {
        if ( ! current_user_can( 'manage_options' ) ) { wp_die( 'Not permitted.', '', array( 'response' => 403 ) ); }
        check_admin_referer( 'sitepilot_export' );
        global $wpdb;
        $rows = $wpdb->get_results( $wpdb->prepare( 'SELECT kind,target,status,summary,metric,created_at FROM %i ORDER BY id DESC LIMIT 5000', $wpdb->prefix . 'sitepilot_checks' ), ARRAY_A );
        nocache_headers();
        header( 'Content-Type: text/csv; charset=utf-8' );
        header( 'Content-Disposition: attachment; filename="site-health-monitor-report-' . gmdate( 'Y-m-d' ) . '.csv"' );
        $output = fopen( 'php://output', 'w' );
        fputcsv( $output, array( 'Kind', 'Target', 'Status', 'Summary', 'Metric', 'Timestamp (UTC)' ), ',', '"', '' );
        foreach ( $rows as $row ) {
            // Prefix spreadsheet formula characters to avoid CSV formula injection.
            foreach ( $row as &$value ) { if ( is_string( $value ) && preg_match( '/^(?:[\t\r\n]|[\x00-\x20]*[=+@-])/', $value ) ) { $value = "'" . $value; } }
            unset( $value );
            fputcsv( $output, array_values( $row ), ',', '"', '' );
        }
        exit;
    }
    public function safe_repair() {
        if ( ! current_user_can( 'manage_options' ) ) { wp_die( 'Not permitted.', '', array( 'response' => 403 ) ); }
        check_admin_referer( 'sitepilot_repair' );
        $repair = sanitize_key( (string) wp_unslash( $_POST['repair'] ?? '' ) );
        if ( 'permalinks' === $repair ) { flush_rewrite_rules( false ); $msg = 'Rewrite rules refreshed.'; }
        else { wp_die( 'Invalid repair.', '', array( 'response' => 400 ) ); }
        $this->event( 'info', 'repair', $msg );
        $this->redirect( 'settings', 'repaired' );
    }
    public function recent_checks( $limit = 30, $kind = '' ) {
        global $wpdb;
        $table = $wpdb->prefix . 'sitepilot_checks';
        $limit = max( 1, min( 200, (int) $limit ) );
        if ( $kind ) { return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE kind = %s ORDER BY id DESC LIMIT %d", $table, $kind, $limit ) ); }
        return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i ORDER BY id DESC LIMIT %d", $table, $limit ) );
    }
    /** Stable identity: distinct configuration checks, monitor rules and devices must not overwrite one another. */
    public static function check_identity( $row ) {
        $details = (array) json_decode( $row->details ?? '', true );
        $kind = (string) $row->kind;
        $qualifier = array();
        if ( 'health' === $kind ) {
            $qualifier[] = $details['check'] ?? ( 0 === strpos( $row->summary, 'PHP ' ) ? 'php_version' : $row->summary );
        } elseif ( 'element' === $kind ) {
            $qualifier[] = $details['rule_id'] ?? $row->summary;
        } elseif ( in_array( $kind, array( 'visual', 'performance' ), true ) ) {
            $qualifier[] = $details['device'] ?? '';
            $qualifier[] = $details['scope'] ?? '';
        }
        return serialize( array( $kind, (string) $row->target, $qualifier ) );
    }
    /** Rows are ordered newest first. Keep the latest observation, never rewrite history. */
    public static function latest_observations( $rows ) {
        $latest = array();
        foreach ( (array) $rows as $row ) {
            $key = self::check_identity( $row );
            if ( ! isset( $latest[ $key ] ) ) { $latest[ $key ] = $row; }
        }
        return array_values( $latest );
    }
    protected function current_scope( $rows ) {
        $pages = array_values( array_filter( array_map( array( $this, 'clean_public_url' ), (array) $this->get_settings()['watch_urls'] ) ) );
        $inventory = (array) get_option( 'sitepilot_link_inventory', array() );
        $referenced = array();
        $complete_since = $pages ? PHP_INT_MAX : 0;
        foreach ( $pages as $page ) {
            $entry = $inventory[ $page ] ?? array();
            $complete_since = min( $complete_since, ! empty( $entry['complete'] ) ? (int) ( $entry['at'] ?? 0 ) : 0 );
            foreach ( (array) ( $entry['links'] ?? array() ) as $link ) { $referenced[ $link ] = true; }
        }
        $premium = $this->pro();
        $rules = $premium ? (array) get_option( 'sitepilot_element_rules', array() ) : array();
        $visual = $premium ? (array) ( $this->get_settings()['visual_urls'] ?? array() ) : array();
        return array_values( array_filter( $rows, static function ( $row ) use ( $pages, $premium, $rules, $visual, $referenced, $complete_since ) {
            $details = (array) json_decode( $row->details ?? '', true );
            if ( in_array( $row->kind, array( 'page', 'form', 'button', 'advanced_images', 'advanced_performance' ), true ) && ! in_array( $row->target, $pages, true ) ) { return false; }
            if ( 'link' === $row->kind ) {
                // Do not call a removed link Healthy. Hide it from current issues only
                // when every monitored page has been inventoried after the old check
                // and the link is absent; otherwise preserve the previous observation.
                $observed = strtotime( $row->created_at . ' UTC' );
                if ( $observed && ! isset( $referenced[ $row->target ] ) && $complete_since >= $observed ) { return false; }
            }
            if ( 'health' === $row->kind && in_array( $details['check'] ?? '', array( 'php_dom', 'page_noindex', 'mixed_content', 'seo_basics', 'redirect_chain' ), true ) && ! in_array( $row->target, $pages, true ) ) { return false; }
            if ( 'element' === $row->kind && ! isset( $rules[ $details['rule_id'] ?? '' ] ) ) { return false; }
            if ( in_array( $row->kind, array( 'visual', 'performance' ), true ) && ! in_array( $row->target, $visual, true ) ) { return false; }
            if ( ! $premium && ( 0 === strpos( $row->kind, 'advanced_' ) || 'backup_update' === $row->kind || ( 'health' === $row->kind && in_array( $details['check'] ?? '', array( 'cron', 'file_editor' ), true ) ) ) ) { return false; }
            return true;
        } ) );
    }
    public function current_checks( $limit = 30, $kind = '' ) {
        global $wpdb;
        $table = $wpdb->prefix . 'sitepilot_checks';
        // Bound the read on busy sites. The UI states this observation window.
        $since = gmdate( 'Y-m-d H:i:s', time() - 7 * DAY_IN_SECONDS );
        if ( $kind ) {
            $rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE kind = %s AND created_at >= %s ORDER BY id DESC LIMIT 5000', $table, $kind, $since ) );
        } else {
            $rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE created_at >= %s ORDER BY id DESC LIMIT 5000', $table, $since ) );
        }
        return array_slice( self::apply_ignored( $this->current_scope( self::latest_observations( $rows ) ) ), 0, max( 1, min( 5000, (int) $limit ) ) );
    }
    /** Marks checks the user chose to ignore. They return if the problem changes or gets worse. */
    public static function apply_ignored( $rows ) {
        $ignored = (array) get_option( 'sitepilot_ignored', array() );
        if ( ! $ignored ) { return $rows; }
        foreach ( $rows as $row ) {
            $id = md5( self::check_identity( $row ) );
            if ( isset( $ignored[ $id ] ) && $ignored[ $id ]['status'] === $row->status ) {
                $row->ignored_status = $row->status;
                $row->status = 'ignored';
            }
        }
        return $rows;
    }
    public function ignore_check() {
        if ( ! current_user_can( 'manage_options' ) ) { wp_die( 'Not allowed.' ); }
        check_admin_referer( 'sitepilot_ignore' );
        $id = sanitize_key( wp_unslash( $_POST['check'] ?? '' ) );
        $ignored = (array) get_option( 'sitepilot_ignored', array() );
        if ( ! empty( $_POST['undo'] ) ) {
            unset( $ignored[ $id ] );
        } elseif ( $id ) {
            $ignored[ $id ] = array(
                'status' => sanitize_key( wp_unslash( $_POST['status'] ?? 'warning' ) ),
                'label' => sanitize_text_field( wp_unslash( $_POST['label'] ?? '' ) ),
                'at' => time(),
            );
        }
        update_option( 'sitepilot_ignored', array_slice( $ignored, -500, null, true ), false );
        wp_safe_redirect( wp_get_referer() ?: admin_url( 'admin.php?page=sitepilot' ) );
        exit;
    }
    /** Ignore / Show again button for a result row. */
    public static function ignore_button( $row ) {
        $ignored = 'ignored' === $row->status;
        if ( ! $ignored && ! in_array( $row->status, array( 'warning', 'fail', 'critical' ), true ) ) { return ''; }
        $html = '<form class="sp-ignore" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">'
            . '<input type="hidden" name="action" value="sitepilot_ignore">'
            . '<input type="hidden" name="check" value="' . esc_attr( md5( self::check_identity( $row ) ) ) . '">'
            . '<input type="hidden" name="status" value="' . esc_attr( $ignored ? $row->ignored_status : $row->status ) . '">'
            . '<input type="hidden" name="label" value="' . esc_attr( $row->summary ) . '">'
            . wp_nonce_field( 'sitepilot_ignore', '_wpnonce', true, false );
        if ( $ignored ) {
            $html .= '<input type="hidden" name="undo" value="1"><button type="submit" class="sp-ignore__btn">' . esc_html__( 'Show again', 'secherit-site-health-monitor' ) . '</button>';
        } else {
            $html .= '<button type="submit" class="sp-ignore__btn" title="' . esc_attr__( 'Hide this result. It comes back if the problem changes or gets worse.', 'secherit-site-health-monitor' ) . '">' . esc_html__( 'Ignore', 'secherit-site-health-monitor' ) . '</button>';
        }
        return $html . '</form>';
    }
    public static function observation_counts( $rows ) {
        $out = array( 'passing' => 0, 'issues' => 0, 'warnings' => 0, 'score' => null );
        $weights = self::score_weights();
        $good = 0.0;
        $all = 0.0;
        $page_down = false;
        foreach ( (array) $rows as $row ) {
            $kind = isset( $row->kind ) ? (string) $row->kind : '';
            $weight = (float) ( $weights[ $kind ] ?? $weights['default'] );
            if ( 'pass' === $row->status ) {
                $out['passing']++;
                $good += $weight;
                $all += $weight;
            } elseif ( in_array( $row->status, array( 'fail', 'critical' ), true ) ) {
                $out['issues']++;
                $all += $weight;
                if ( 'page' === $kind ) { $page_down = true; }
                // A site or key page hidden from Google is as serious as a page that is down.
                if ( 'health' === $kind && in_array( (string) ( json_decode( $row->details ?? '', true )['check'] ?? '' ), array( 'search_visibility', 'page_noindex' ), true ) ) { $page_down = true; }
            } elseif ( 'warning' === $row->status ) { $out['warnings']++; }
        }
        if ( $all > 0 ) {
            $out['score'] = (int) round( 100 * $good / $all );
            // A monitored page that fails is never "mostly healthy", however many links pass.
            if ( $page_down ) { $out['score'] = min( $out['score'], 60 ); }
        }
        return $out;
    }
    /** How much each kind of check counts in the health score. Filterable. */
    public static function score_weights() {
        return (array) apply_filters( 'sitepilot_score_weights', array( 'page' => 10, 'form' => 6, 'element' => 6, 'button' => 3, 'health' => 4, 'link' => 1, 'default' => 3 ) );
    }
    public function current_stats() {
        return self::observation_counts( $this->current_checks( 5000 ) );
    }
    public function recent_events( $limit = 30 ) {
        global $wpdb;
        $limit = max( 1, min( 200, (int) $limit ) );
        return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY id DESC LIMIT %d', $wpdb->prefix . 'sitepilot_events', $limit ) );
    }
    public function stats() {
        global $wpdb;
        $table = $wpdb->prefix . 'sitepilot_checks';
        $since = gmdate( 'Y-m-d H:i:s', time() - 7 * DAY_IN_SECONDS );
        $out = array( 'checks' => 0, 'passing' => 0, 'issues' => 0, 'latency' => null );
        $counts = $wpdb->get_results( $wpdb->prepare( "SELECT status,COUNT(*) n FROM %i WHERE created_at >= %s GROUP BY status", $table, $since ) );
        foreach ( (array) $counts as $r ) {
            $out['checks'] += (int) $r->n;
            if ( 'pass' === $r->status ) { $out['passing'] += (int) $r->n; }
            if ( 'fail' === $r->status ) { $out['issues'] += (int) $r->n; }
        }
        $out['latency'] = $wpdb->get_var( $wpdb->prepare( "SELECT ROUND(AVG(metric)) FROM %i WHERE kind='page' AND status='pass' AND created_at >= %s", $table, $since ) );
        $out['score'] = ( $out['passing'] + $out['issues'] ) ? round( 100 * $out['passing'] / ( $out['passing'] + $out['issues'] ) ) : null;
        return $out;
    }
}

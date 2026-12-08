<?php
/**
 * Plugin Name:  Norvis Backup
 * Description:  Complete WordPress backup solution — database and files, one-click restore, and scheduled backups.
 * Version:      1.1.0
 * Author:       Norvis Gabriel
 * Author URI:   https://profiles.wordpress.org/norvisgabriel
 * License:      GPL-2.0+
 * License URI:  https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:  norvis-backup
 * Domain Path:  /languages
 */

if ( ! defined( 'ABSPATH' ) ) exit;

// ── Constants ─────────────────────────────────────────────────────────────────
define( 'NORVIS_VERSION',     '1.1.0' );
define( 'NORVIS_FILE',        __FILE__ );
define( 'NORVIS_DIR',         plugin_dir_path( __FILE__ ) );
define( 'NORVIS_URL',         plugin_dir_url( __FILE__ ) );
// Store backups in uploads as required by WP.org guidelines
$norvis_upload_dir = wp_upload_dir();
define( 'NORVIS_BACKUP_DIR',  trailingslashit( $norvis_upload_dir['basedir'] ) . 'norvis-backup/' );
define( 'NORVIS_BACKUP_URL',  trailingslashit( $norvis_upload_dir['baseurl'] ) . 'norvis-backup/' );
define( 'NORVIS_STORAGE_DIR', trailingslashit( $norvis_upload_dir['basedir'] ) . 'norvis-tmp/' );
unset( $norvis_upload_dir );
define( 'NORVIS_STATUS_KEY',  'norvis_backup_status' );


// ── Load classes ──────────────────────────────────────────────────────────────
foreach ( array(
    'class-norvis-helpers',
    'class-norvis-log',
    'class-norvis-status',
    'class-norvis-db',
    'class-norvis-files',
    'class-norvis-restore',
    'class-norvis-scheduler',
    'class-norvis-ajax',
) as $norvis_class ) {
    require_once NORVIS_DIR . "includes/{$norvis_class}.php";
}

// ── Main plugin class ─────────────────────────────────────────────────────────
class Norvis_Backup {

    private static $instance = null;

    public static function instance() {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        register_activation_hook( NORVIS_FILE,   array( $this, 'activate' ) );
        register_deactivation_hook( NORVIS_FILE, array( $this, 'deactivate' ) );
        add_action( 'plugins_loaded',            array( $this, 'boot' ) );
    }

    // ── Activation / Deactivation ─────────────────────────────────────────────

    public function activate() {
        // Create protected directories
        foreach ( array( NORVIS_BACKUP_DIR, NORVIS_STORAGE_DIR ) as $dir ) {
            if ( ! file_exists( $dir ) ) {
                wp_mkdir_p( $dir );
            }
            // Block directory listing only (not downloads — those go through PHP)
            file_put_contents( $dir . '.htaccess', "Options -Indexes\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions
            if ( ! file_exists( $dir . 'index.php' ) ) {
                file_put_contents( $dir . 'index.php', '<?php // Silence is golden' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
            }
        }

        // Default options
        $defaults = array(
            'retention_days' => 30,
            'max_backups'    => 5,
            'email_notify'   => false,
            'notify_email'   => get_option( 'admin_email' ),
            'exclude_paths'  => array(),
            'sched_enabled'  => false,
            'sched_type'     => 'daily',
            'sched_time'     => '03:00',
            'sched_what'     => 'full',
        );
        foreach ( $defaults as $k => $v ) {
            if ( false === get_option( "norvis_{$k}" ) ) {
                update_option( "norvis_{$k}", $v );
            }
        }
        // Migrate old default values to 5
        $current_max = (int) get_option( 'norvis_max_backups', 5 );
        if ( in_array( $current_max, array( 3, 15 ), true ) ) {
            update_option( 'norvis_max_backups', 5 );
        }

        if ( ! wp_next_scheduled( 'norvis_cleanup' ) ) {
            wp_schedule_event( time(), 'daily', 'norvis_cleanup' );
        }
    }

    public function deactivate() {
        wp_clear_scheduled_hook( 'norvis_scheduled_backup' );
        wp_clear_scheduled_hook( 'norvis_cleanup' );
    }

    // ── Boot ──────────────────────────────────────────────────────────────────

    public function boot() {
        add_action( 'admin_menu',            array( $this, 'menu' ) );
        add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
        add_action( 'admin_init',            array( $this, 'handle_download' ) );
        add_action( 'admin_init',            array( $this, 'repair_htaccess' ) );
        Norvis_Ajax::init();
        Norvis_Scheduler::init();
        add_action( 'norvis_cleanup', array( 'Norvis_Helpers', 'cleanup_old_backups' ) );
    }

    // ── Repair htaccess ───────────────────────────────────────────────────────

    public function repair_htaccess() {
        if ( get_transient( 'norvis_htaccess_ok' ) ) return;
        foreach ( array( NORVIS_BACKUP_DIR, NORVIS_STORAGE_DIR ) as $dir ) {
            $ht = $dir . '.htaccess';
            if ( file_exists( $ht ) ) {
                $content = file_get_contents( $ht ); // phpcs:ignore WordPress.WP.AlternativeFunctions
                if ( false !== strpos( $content, 'Deny from all' ) ) {
                    file_put_contents( $ht, "Options -Indexes\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions
                }
            }
        }
        set_transient( 'norvis_htaccess_ok', 1, DAY_IN_SECONDS );
    }

    // ── Secure download endpoint ──────────────────────────────────────────────

    public function handle_download() {
        if ( ! isset( $_GET['norvis_download'] ) ) return; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- nonce verified via check_admin_referer() below

        if ( ! current_user_can( 'manage_options' ) ) wp_die( 'Access denied.', 403 );
        if ( ! check_admin_referer( 'norvis_download' ) )  wp_die( 'Invalid nonce.', 403 );

        $filename  = sanitize_file_name( wp_unslash( $_GET['norvis_download'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- nonce already checked via check_admin_referer() above; value sanitized via sanitize_file_name()
        $is_backup = ( strpos( $filename, 'norvis-' ) === 0 );
        $is_log    = ( $filename === Norvis_Log::FILE || $filename === Norvis_Log::FILE . '.old' );

        if ( ! $filename || ( ! $is_backup && ! $is_log ) ) wp_die( 'Invalid file.', 403 );

        $filepath = NORVIS_BACKUP_DIR . $filename;
        if ( ! file_exists( $filepath ) || ! is_file( $filepath ) ) wp_die( 'File not found.', 404 );

        $ext = strtolower( pathinfo( $filename, PATHINFO_EXTENSION ) );
        switch ( $ext ) {
            case 'sql': $mime = 'application/sql';          break;
            case 'zip': $mime = 'application/zip';          break;
            case 'log': $mime = 'text/plain';               break;
            default:    $mime = 'application/octet-stream'; break;
        }

        while ( ob_get_level() ) ob_end_clean();

        header( 'Content-Type: '        . $mime );
        header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
        header( 'Content-Length: '      . filesize( $filepath ) );
        header( 'Cache-Control: no-cache, must-revalidate' );
        header( 'Pragma: no-cache' );
        header( 'Expires: 0' );

        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile
        readfile( $filepath ); // Binary file output — readfile() is correct here, no escaping possible on binary data
        exit;
    }

    // ── Admin menu ────────────────────────────────────────────────────────────

    public function menu() {
        add_menu_page(
            'Norvis Backup', 'Norvis Backup', 'manage_options',
            'norvis-backup', array( $this, 'page_dashboard' ),
            'dashicons-backup', 81
        );
        add_submenu_page( 'norvis-backup', 'Dashboard',  'Dashboard',  'manage_options', 'norvis-backup',          array( $this, 'page_dashboard' ) );
        add_submenu_page( 'norvis-backup', 'New Backup', 'New Backup', 'manage_options', 'norvis-backup-create',   array( $this, 'page_create' ) );
        add_submenu_page( 'norvis-backup', 'My Backups', 'My Backups', 'manage_options', 'norvis-backup-list',     array( $this, 'page_list' ) );
        add_submenu_page( 'norvis-backup', 'Restore',    'Restore',    'manage_options', 'norvis-backup-restore',  array( $this, 'page_restore' ) );

        add_submenu_page( 'norvis-backup', 'Schedule', 'Schedule', 'manage_options', 'norvis-backup-schedule', array( $this, 'page_schedule' ) );

        add_submenu_page( 'norvis-backup', 'Settings',   'Settings',   'manage_options', 'norvis-backup-settings', array( $this, 'page_settings' ) );
        add_submenu_page( 'norvis-backup', 'Log',        '🪵 Log',     'manage_options', 'norvis-backup-log',      array( $this, 'page_log' ) );

        // Allow add-ons to register their own submenu pages
        // Usage: add_filter( 'norvis_admin_submenu', function( $items ) { ... } );
        $addon_items = apply_filters( 'norvis_admin_submenu', array() );
        foreach ( $addon_items as $norvis_slug => $norvis_item ) {
            add_submenu_page(
                'norvis-backup',
                $norvis_item['title'],
                $norvis_item['title'],
                'manage_options',
                $norvis_slug,
                $norvis_item['callback']
            );
        }

        add_submenu_page( 'norvis-backup', 'Add-ons', '⭐ Add-ons', 'manage_options', 'norvis-backup-addons', array( $this, 'page_addons' ) );
    }

    // ── Assets ────────────────────────────────────────────────────────────────

    public function assets( $hook ) {
        if ( false === strpos( $hook, 'norvis-backup' ) ) return;

        wp_enqueue_style(  'norvis-backup', NORVIS_URL . 'admin/assets/norvis.css', array(), NORVIS_VERSION );
        wp_enqueue_script( 'norvis-backup', NORVIS_URL . 'admin/assets/norvis.js',  array( 'jquery' ), NORVIS_VERSION, true );
        wp_localize_script( 'norvis-backup', 'NorvisBackup', array(
            'ajax_url'  => admin_url( 'admin-ajax.php' ),
            'nonce'     => wp_create_nonce( 'norvis_nonce' ),
            'admin_url' => admin_url( 'admin.php' ),
        ) );
    }

    // ── Page renderers ────────────────────────────────────────────────────────

    private function render( $tpl ) {
        include NORVIS_DIR . "admin/page-{$tpl}.php";
    }

    public function page_dashboard() { $this->render( 'dashboard' ); }
    public function page_create()    { $this->render( 'create' ); }
    public function page_list()      { $this->render( 'list' ); }
    public function page_restore()   { $this->render( 'restore' ); }
    public function page_settings()  { $this->render( 'settings' ); }
    public function page_log()       { $this->render( 'log' ); }

    public function page_schedule() {
        $this->render( 'schedule' );
    }

    public function page_addons() {
        $this->render( 'addons' );
    }

}

Norvis_Backup::instance();

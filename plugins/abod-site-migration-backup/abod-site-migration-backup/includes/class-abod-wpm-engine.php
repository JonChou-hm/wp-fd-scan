<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

final class Abod_WPM_Engine {
    private static $instance = null;
    private $root;

    public static function instance() {
        if ( null === self::$instance ) { self::$instance = new self(); }
        return self::$instance;
    }

    private function __construct() {
        $uploads = wp_upload_dir();
        $this->root = trailingslashit( $uploads['basedir'] ) . 'abod-site-migration-backup';
        $this->secure_storage();
        add_action( 'admin_menu', array( $this, 'menu' ) );
        add_filter( 'map_meta_cap', array( $this, 'map_plugin_capabilities' ), 9999, 4 );
        add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
        add_action( 'wp_ajax_abod_wpm_start_export', array( $this, 'ajax_start_export' ) );
        add_action( 'wp_ajax_abod_wpm_export_step', array( $this, 'ajax_export_step' ) );
        add_action( 'wp_ajax_abod_wpm_upload_chunk', array( $this, 'ajax_upload_chunk' ) );
        add_action( 'wp_ajax_abod_wpm_start_import', array( $this, 'ajax_start_import' ) );
        add_action( 'wp_ajax_abod_wpm_import_step', array( $this, 'ajax_import_step' ) );
        // Import continuation must survive restoration of wp_users/wp_usermeta,
        // which can invalidate the initiating administrator's WordPress session.
        add_action( 'wp_ajax_nopriv_abod_wpm_import_step', array( $this, 'ajax_import_step' ) );
        // admin-post.php does not reliably fire admin_menu; register both handlers
        // during plugin initialization so backup actions always have callbacks.
        add_action( 'admin_post_abod_wpm_download', array( $this, 'download' ) );
        add_action( 'admin_post_abod_wpm_delete_backup', array( $this, 'delete_backup' ) );
    }

    private function secure_storage() {
        if ( ! wp_mkdir_p( $this->root ) ) { return; }
        $files = array( '.htaccess' => "Deny from all\n", 'index.php' => "<?php\n// Silence is golden.\n", 'web.config' => '<configuration><system.webServer><authorization><deny users="*" /></authorization></system.webServer></configuration>' );
        foreach ( $files as $name => $contents ) {
            $path = trailingslashit( $this->root ) . $name;
            if ( ! file_exists( $path ) ) { $filesystem = $this->filesystem(); if ( $filesystem ) { $filesystem->put_contents( $path, $contents, FS_CHMOD_FILE ); } }
        }
    }

    /**
     * Initialize WordPress' filesystem abstraction for migration file operations.
     * The direct method is suitable for local filesystem-backed WordPress installs.
     */
    private function filesystem() {
        global $wp_filesystem;
        if ( ! $wp_filesystem ) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
            WP_Filesystem();
        }
        return $wp_filesystem;
    }

    /**
     * Map migration capabilities to WordPress administrator capabilities.
     * This mirrors WordPress' standard meta-capability pattern used by
     * established migration plugins, while keeping import/export permissions
     * separately expressible in menus and future role integrations.
     */
    public function map_plugin_capabilities( $caps, $cap, $user_id, $args ) {
        if ( 'abod_wpm_export_site' === $cap || 'abod_wpm_import_site' === $cap ) {
            return array( 'manage_options' );
        }
        return $caps;
    }

    public function menu() {
        add_menu_page( __( 'Abod Site Migration & Backup', 'abod-site-migration-backup' ), __( 'Abod Migration', 'abod-site-migration-backup' ), 'abod_wpm_export_site', 'abod-site-migration-backup', array( $this, 'page' ), 'dashicons-database-export', 58 );
        add_submenu_page( 'abod-site-migration-backup', __( 'Overview', 'abod-site-migration-backup' ), __( 'Overview', 'abod-site-migration-backup' ), 'abod_wpm_export_site', 'abod-site-migration-backup', array( $this, 'page' ) );
        add_submenu_page( 'abod-site-migration-backup', __( 'Export', 'abod-site-migration-backup' ), __( 'Export', 'abod-site-migration-backup' ), 'abod_wpm_export_site', 'abod-wpm-export', array( $this, 'page_export' ) );
        add_submenu_page( 'abod-site-migration-backup', __( 'Import', 'abod-site-migration-backup' ), __( 'Import', 'abod-site-migration-backup' ), 'abod_wpm_import_site', 'abod-wpm-import', array( $this, 'page_import' ) );
        add_submenu_page( 'abod-site-migration-backup', __( 'Backups', 'abod-site-migration-backup' ), __( 'Backups', 'abod-site-migration-backup' ), 'abod_wpm_import_site', 'abod-wpm-backups', array( $this, 'page_backups' ) );
    }

    public function assets( $hook ) {
        // WordPress gives submenu pages their own hook suffixes. Load assets on
        // every Abod Migration page, not only the top-level Overview screen.
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin page routing; no state is changed.
        $page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
        if ( 'abod-site-migration-backup' !== $page && 0 !== strpos( $page, 'abod-wpm-' ) ) { return; }
        wp_enqueue_style( 'abod-wpm-admin', plugins_url( '../assets/admin.css', __FILE__ ), array(), ABOD_WPM_VERSION );
        wp_enqueue_script( 'abod-wpm-admin', plugins_url( '../assets/admin.js', __FILE__ ), array(), ABOD_WPM_VERSION, true );
        wp_localize_script( 'abod-wpm-admin', 'AbodWPM', array(
            'ajax' => admin_url( 'admin-ajax.php' ), 'nonce' => wp_create_nonce( 'abod_wpm' ),
            'chunkSize' => 2 * 1024 * 1024, 'strings' => array(
                'working' => __( 'Working…', 'abod-site-migration-backup' ), 'done' => __( 'Completed.', 'abod-site-migration-backup' ),
                'failed' => __( 'The operation failed. Check the message below.', 'abod-site-migration-backup' ),
                'select' => __( 'Select an Abod .abod backup first.', 'abod-site-migration-backup' )
            )
        ) );
    }

    public function page() {
        if ( ! current_user_can( 'abod_wpm_export_site' ) ) { return; }
        ?>
        <div class="wrap abod-wpm">
            <h1><?php esc_html_e( 'Abod Site Migration & Backup', 'abod-site-migration-backup' ); ?></h1>
            <p><?php esc_html_e( 'Free, standalone WordPress backup and migration.', 'abod-site-migration-backup' ); ?></p>
            <div class="abod-wpm-grid">
                <a class="abod-wpm-navcard" href="<?php echo esc_url( admin_url( 'admin.php?page=abod-wpm-export' ) ); ?>"><span class="dashicons dashicons-download"></span><strong><?php esc_html_e( 'Export', 'abod-site-migration-backup' ); ?></strong><small><?php esc_html_e( 'Create a downloadable website backup.', 'abod-site-migration-backup' ); ?></small></a>
                <a class="abod-wpm-navcard" href="<?php echo esc_url( admin_url( 'admin.php?page=abod-wpm-import' ) ); ?>"><span class="dashicons dashicons-upload"></span><strong><?php esc_html_e( 'Import', 'abod-site-migration-backup' ); ?></strong><small><?php esc_html_e( 'Restore an Abod migration archive.', 'abod-site-migration-backup' ); ?></small></a>
                <a class="abod-wpm-navcard" href="<?php echo esc_url( admin_url( 'admin.php?page=abod-wpm-backups' ) ); ?>"><span class="dashicons dashicons-archive"></span><strong><?php esc_html_e( 'Backups', 'abod-site-migration-backup' ); ?></strong><small><?php esc_html_e( 'View and manage saved backups.', 'abod-site-migration-backup' ); ?></small></a>
            </div>
            <p class="description"><?php esc_html_e( 'Export and import jobs are processed in batches. Keep an independent backup and test migrations on staging.', 'abod-site-migration-backup' ); ?></p>
        </div>
        <?php
    }

    public function page_export() {
        if ( ! current_user_can( 'abod_wpm_export_site' ) ) { return; }
        ?>
        <div class="wrap abod-wpm">
            <h1><?php esc_html_e( 'Export website', 'abod-site-migration-backup' ); ?></h1>
            <div class="abod-wpm-card">
                <p><?php esc_html_e( 'Create a full database and wp-content backup. Database rows and files are processed in batches, with job checkpoints saved between requests.', 'abod-site-migration-backup' ); ?></p>
                <button class="button button-primary" id="abod-wpm-export"><?php esc_html_e( 'Start export', 'abod-site-migration-backup' ); ?></button>
            </div>
            <?php $this->progress_panel(); ?>
        </div>
        <?php
    }

    public function page_import() {
        if ( ! current_user_can( 'abod_wpm_import_site' ) ) { return; }
        ?>
        <div class="wrap abod-wpm">
            <h1><?php esc_html_e( 'Import website', 'abod-site-migration-backup' ); ?></h1>
            <div class="abod-wpm-card">
                <p class="abod-wpm-warning"><?php esc_html_e( 'Before importing, compare the PHP version used to create the backup with the PHP version on this destination. Use the same PHP version where possible; a lower or different version may cause restored themes or plugins to fail or crash.', 'abod-site-migration-backup' ); ?></p>
                <input type="file" id="abod-wpm-file" accept=".abod,.zip,application/vnd.abod-wpm.backup,application/zip">
                <button class="button button-primary" id="abod-wpm-import"><?php esc_html_e( 'Upload and import', 'abod-site-migration-backup' ); ?></button>
            </div>
            <?php $this->progress_panel(); ?>
        </div>
        <?php
    }

    private function progress_panel() {
        ?>
        <div class="abod-wpm-modal" id="abod-wpm-modal" aria-hidden="true">
            <div class="abod-wpm-modal-backdrop"></div>
            <section class="abod-wpm-modal-dialog" role="dialog" aria-modal="true" aria-labelledby="abod-wpm-status">
                <button type="button" class="abod-wpm-modal-close" id="abod-wpm-modal-close" aria-label="<?php esc_attr_e( 'Close progress window', 'abod-site-migration-backup' ); ?>">&times;</button>
                <div class="abod-wpm-modal-icon"><span class="dashicons dashicons-database-export"></span></div>
                <h2 id="abod-wpm-status"><?php esc_html_e( 'Ready', 'abod-site-migration-backup' ); ?></h2>
                <p class="abod-wpm-modal-caption"><?php esc_html_e( 'Your website backup is being prepared. Please keep this window open.', 'abod-site-migration-backup' ); ?></p>
                <div class="abod-wpm-progress-numbers"><strong id="abod-wpm-detail">0%</strong><span><?php esc_html_e( 'Complete', 'abod-site-migration-backup' ); ?></span></div>
                <div class="abod-wpm-track"><span id="abod-wpm-bar"></span></div>
                <div id="abod-wpm-result"></div>
            </section>
        </div>
        <?php
    }

    public function page_backups() {
        if ( ! current_user_can( 'abod_wpm_import_site' ) ) { return; }
        $backups = array();
        foreach ( glob( trailingslashit( $this->root ) . '*/job.json' ) ?: array() as $job_file ) {
            $job = json_decode( file_get_contents( $job_file ), true );
            if ( is_array( $job ) && 'export' === ( $job['type'] ?? '' ) && 'completed' === ( $job['status'] ?? '' ) ) {
                $id = $job['id'] ?? '';
                $archive = trailingslashit( dirname( $job_file ) ) . 'backup.abod';
                if ( ! is_file( $archive ) ) { $archive = trailingslashit( dirname( $job_file ) ) . 'backup.zip'; } // Keep backups created by 0.2.6 visible.
                if ( preg_match( '/^[a-f0-9]{32}$/', $id ) && is_file( $archive ) ) {
                    $backups[] = array( 'id' => $id, 'file' => $archive, 'time' => (int) ( $job['completed'] ?? filemtime( $archive ) ), 'size' => filesize( $archive ) );
                }
            }
        }
        usort( $backups, function( $a, $b ) { return $b['time'] <=> $a['time']; } );
        ?>
        <div class="wrap abod-wpm">
            <h1><?php esc_html_e( 'Saved backups', 'abod-site-migration-backup' ); ?></h1>
            <?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only success notice after the nonce-protected delete handler.
            if ( isset( $_GET['deleted'] ) && '1' === sanitize_text_field( wp_unslash( $_GET['deleted'] ) ) ) : ?><div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Backup deleted successfully.', 'abod-site-migration-backup' ); ?></p></div><?php endif; ?>
            <p><?php esc_html_e( 'Completed exports are kept here until you delete them. Backup files are stored in the protected Abod migration storage folder.', 'abod-site-migration-backup' ); ?></p>
            <table class="widefat striped">
                <thead><tr><th><?php esc_html_e( 'Backup', 'abod-site-migration-backup' ); ?></th><th><?php esc_html_e( 'Created', 'abod-site-migration-backup' ); ?></th><th><?php esc_html_e( 'Size', 'abod-site-migration-backup' ); ?></th><th><?php esc_html_e( 'Actions', 'abod-site-migration-backup' ); ?></th></tr></thead>
                <tbody>
                <?php if ( empty( $backups ) ) : ?>
                    <tr><td colspan="4"><?php esc_html_e( 'No completed backups yet. Create one from Export.', 'abod-site-migration-backup' ); ?></td></tr>
                <?php else : foreach ( $backups as $backup ) : ?>
                    <tr>
                        <td><strong><?php echo esc_html( 'Abod backup ' . gmdate( 'Y-m-d H:i:s', $backup['time'] ) ); ?></strong></td>
                        <td><?php echo esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $backup['time'] ) ); ?></td>
                        <td><?php echo esc_html( size_format( $backup['size'] ) ); ?></td>
                        <td>
                            <a class="button button-secondary" href="<?php echo esc_url( wp_nonce_url( set_url_scheme( admin_url( 'admin-post.php?action=abod_wpm_download&job=' . rawurlencode( $backup['id'] ) ), is_ssl() ? 'https' : 'http' ), 'abod_wpm_download_' . $backup['id'] ) ); ?>"><?php esc_html_e( 'Download', 'abod-site-migration-backup' ); ?></a>
                            <a class="button button-link-delete" onclick="return confirm('<?php echo esc_js( __( 'Delete this backup permanently?', 'abod-site-migration-backup' ) ); ?>')" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=abod_wpm_delete_backup&job=' . rawurlencode( $backup['id'] ) ), 'abod_wpm_delete_' . $backup['id'] ) ); ?>"><?php esc_html_e( 'Delete', 'abod-site-migration-backup' ); ?></a>
                        </td>
                    </tr>
                <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
        <?php
    }

    public function delete_backup() {
        if ( ! current_user_can( 'abod_wpm_export_site' ) ) { wp_die( esc_html__( 'Permission denied.', 'abod-site-migration-backup' ), '', array( 'response' => 403 ) ); }
        $id = sanitize_text_field( wp_unslash( $_GET['job'] ?? '' ) );
        if ( ! preg_match( '/^[a-f0-9]{32}$/', $id ) ) { wp_die( esc_html__( 'Invalid backup identifier.', 'abod-site-migration-backup' ), '', array( 'response' => 400 ) ); }
        check_admin_referer( 'abod_wpm_delete_' . $id );
        $job = $this->read_job( $id );
        if ( 'export' !== ( $job['type'] ?? '' ) || 'completed' !== ( $job['status'] ?? '' ) ) { wp_die( esc_html__( 'Only completed export backups can be deleted here.', 'abod-site-migration-backup' ) ); }
        $this->remove_tree( $this->job_path( $id ) );
        wp_safe_redirect( add_query_arg( 'deleted', '1', admin_url( 'admin.php?page=abod-wpm-backups' ) ) );
        exit;
    }

    private function remove_tree( $dir ) {
        if ( ! is_dir( $dir ) ) { return; }
        $filesystem = $this->filesystem();
        if ( ! $filesystem ) { return; }
        $filesystem->delete( $dir, true, 'd' );
    }

    private function send_error( $message, $status = 400 ) {
        wp_send_json_error( array( 'message' => $message ), $status );
    }

    private function authorize_ajax() {
        if ( ! current_user_can( 'manage_options' ) ) { $this->send_error( __( 'Insufficient permissions.', 'abod-site-migration-backup' ), 403 ); }
        check_ajax_referer( 'abod_wpm', 'nonce' );
        if ( ! class_exists( 'ZipArchive' ) ) { $this->send_error( __( 'PHP ZipArchive is required.', 'abod-site-migration-backup' ) ); }
    }

    /**
     * Authorize a single running import independently of the WP login session.
     *
     * Restoring users/usermeta can invalidate the browser's current session or
     * change the current user's role. A high-entropy, per-job token allows only
     * the already-authorized import to continue; it does not grant wp-admin access.
     */
    private function authorize_import_job( $id, $token ) {
        if ( ! class_exists( 'ZipArchive' ) ) { $this->send_error( __( 'PHP ZipArchive is required.', 'abod-site-migration-backup' ) ); }
        if ( ! preg_match( '/^[a-f0-9]{32}$/', (string) $id ) || ! preg_match( '/^[a-f0-9]{64}$/', (string) $token ) ) {
            $this->send_error( __( 'Import authorization is missing or invalid.', 'abod-site-migration-backup' ), 403 );
        }
        $job = $this->read_job( $id );
        $expected = (string) ( $job['import_token_hash'] ?? '' );
        if ( '' === $expected || ! hash_equals( $expected, hash( 'sha256', $token ) ) ) {
            $this->send_error( __( 'Import authorization failed. Start the import again from the destination site.', 'abod-site-migration-backup' ), 403 );
        }
        if ( 'import' !== ( $job['type'] ?? '' ) ) {
            $this->send_error( __( 'This token is not valid for an import job.', 'abod-site-migration-backup' ), 403 );
        }
        return $job;
    }

    private function job_path( $id ) {
        if ( ! preg_match( '/^[a-f0-9]{32}$/', (string) $id ) ) { $this->send_error( __( 'Invalid job identifier.', 'abod-site-migration-backup' ) ); }
        return trailingslashit( $this->root ) . $id;
    }

    /**
     * Resolve a path stored relative to the source site's wp-content directory.
     * WordPress installations may move plugins, themes, or uploads outside the
     * default wp-content subdirectories, so restore each managed directory to
     * its registered destination rather than assuming a fixed layout.
     */
    private function content_restore_target( $relative ) {
        $relative = str_replace( '\\', '/', ltrim( (string) $relative, '/\\' ) );
        $segments = explode( '/', $relative );
        if ( empty( $segments[0] ) || in_array( '..', $segments, true ) || in_array( '.', $segments, true ) ) {
            return false;
        }

        $archive_root = array_shift( $segments );
        if ( 'wp-content' === $archive_root ) {
            // Older archives store all content below wp-content/.
            $archive_root = array_shift( $segments );
            $is_wp_content_path = true;
        } else {
            $is_wp_content_path = false;
        }

        $tail = implode( DIRECTORY_SEPARATOR, $segments );
        if ( 'plugins' === $archive_root ) {
            $base = untrailingslashit( WP_PLUGIN_DIR );
        } elseif ( 'mu-plugins' === $archive_root ) {
            $base = untrailingslashit( WPMU_PLUGIN_DIR );
        } elseif ( 'themes' === $archive_root ) {
            $base = untrailingslashit( get_theme_root() );
        } elseif ( 'uploads' === $archive_root ) {
            $uploads = wp_upload_dir();
            if ( ! empty( $uploads['error'] ) || empty( $uploads['basedir'] ) ) {
                return false;
            }
            $base = untrailingslashit( $uploads['basedir'] );
        } elseif ( $is_wp_content_path ) {
            $base = untrailingslashit( WP_CONTENT_DIR );
            $tail = implode( DIRECTORY_SEPARATOR, array_merge( array( $archive_root ), $segments ) );
        } else {
            return false;
        }

        return '' === $tail ? $base : $base . DIRECTORY_SEPARATOR . $tail;
    }

    /**
     * Resolve a prefixed archive path to its source directory on this site.
     */
    private function export_file_source( $relative ) {
        $relative = str_replace( '\\', '/', ltrim( (string) $relative, '/\\' ) );
        $segments = explode( '/', $relative );
        if ( count( $segments ) < 2 || in_array( '..', $segments, true ) || in_array( '.', $segments, true ) ) {
            return false;
        }

        $archive_root = array_shift( $segments );
        if ( 'wp-content' === $archive_root && in_array( $segments[0] ?? '', array( 'plugins', 'mu-plugins', 'themes', 'uploads' ), true ) ) {
            $archive_root = array_shift( $segments );
        }
        $tail = implode( DIRECTORY_SEPARATOR, $segments );
        if ( 'wp-content' === $archive_root ) {
            $base = untrailingslashit( WP_CONTENT_DIR );
        } elseif ( 'plugins' === $archive_root ) {
            $base = untrailingslashit( WP_PLUGIN_DIR );
        } elseif ( 'mu-plugins' === $archive_root ) {
            $base = untrailingslashit( WPMU_PLUGIN_DIR );
        } elseif ( 'themes' === $archive_root ) {
            $base = untrailingslashit( get_theme_root() );
        } elseif ( 'uploads' === $archive_root ) {
            $uploads = wp_upload_dir();
            if ( ! empty( $uploads['error'] ) || empty( $uploads['basedir'] ) ) {
                return false;
            }
            $base = untrailingslashit( $uploads['basedir'] );
        } else {
            return false;
        }

        return $base . DIRECTORY_SEPARATOR . $tail;
    }

    private function read_job( $id ) {
        $dir = $this->job_path( $id );
        $file = trailingslashit( $dir ) . 'job.json';
        if ( ! is_readable( $file ) ) { $this->send_error( __( 'Migration job not found.', 'abod-site-migration-backup' ), 404 ); }
        $job = json_decode( file_get_contents( $file ), true );
        if ( ! is_array( $job ) ) { $this->send_error( __( 'Migration job state is invalid.', 'abod-site-migration-backup' ) ); }
        return $job;
    }

    private function save_job( $id, $job ) {
        $path = trailingslashit( $this->job_path( $id ) ) . 'job.json';
        $tmp = $path . '.tmp';
        $filesystem = $this->filesystem();
        $encoded = wp_json_encode( $job );
        if ( false === $encoded || ! $filesystem || ! $filesystem->put_contents( $tmp, $encoded, FS_CHMOD_FILE ) || ! $filesystem->move( $tmp, $path, true ) ) {
            if ( $filesystem && $filesystem->exists( $tmp ) ) {
                $filesystem->delete( $tmp );
            }
            $this->send_error( __( 'Could not save migration job state.', 'abod-site-migration-backup' ), 500 );
        }
    }

    public function ajax_start_export() {
        $this->authorize_ajax();
        global $wpdb;
        $id = bin2hex( random_bytes( 16 ) );
        $dir = $this->job_path( $id );
        wp_mkdir_p( $dir );
        wp_mkdir_p( trailingslashit( $dir ) . 'tables' );
        wp_mkdir_p( trailingslashit( $dir ) . 'files' );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Enumerate every table for a complete migration backup.
        $tables = $wpdb->get_col( 'SHOW TABLES' );
        $files = $this->list_content_files();
        $job = array(
            'id' => $id, 'type' => 'export', 'status' => 'running', 'phase' => 'database',
            'tables' => array_values( $tables ), 'table_index' => 0, 'row_offset' => 0,
            'files' => $files, 'file_index' => 0, 'created' => time(),
            'manifest' => array( 'format' => 'abod-site-migration-backup', 'format_version' => 3, 'format_signature' => 'ABOD-WP-MIGRATION-ARCHIVE', 'container' => 'zip-compatible', 'plugin_version' => ABOD_WPM_VERSION, 'created_gmt' => gmdate( 'c' ), 'home_url' => home_url(), 'site_url' => site_url(), 'table_prefix' => $wpdb->prefix, 'wp_version' => get_bloginfo( 'version' ), 'php_version' => PHP_VERSION, 'active_plugins' => get_option( 'active_plugins', array() ), 'stylesheet' => get_option( 'stylesheet' ), 'template' => get_option( 'template' ), 'site_type' => 'single' )
        );
        $this->save_job( $id, $job );
        wp_send_json_success( array( 'job' => $id, 'message' => __( 'Export job created.', 'abod-site-migration-backup' ) ) );
    }

    private function list_content_files() {
        $content_directory = untrailingslashit( WP_CONTENT_DIR );
        $root = realpath( $content_directory );
        $files = array();
        if ( ! $root ) { return $files; }

        $storage_root = realpath( $this->root );
        $migration_plugin_root = realpath( ABOD_WPM_DIR );
        $excluded = array_filter( array( $storage_root, $migration_plugin_root ) );
        $add_tree = function ( $directory, $archive_prefix ) use ( &$files, $excluded ) {
            $real_root = realpath( $directory );
            if ( ! $real_root || ! is_dir( $real_root ) ) { return; }
            $real_root = untrailingslashit( $real_root );
            $iterator = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $real_root, FilesystemIterator::SKIP_DOTS ) );
            foreach ( $iterator as $item ) {
                if ( ! $item->isFile() || ! is_readable( $item->getPathname() ) ) { continue; }
                $absolute = $item->getRealPath();
                if ( false === $absolute ) { continue; }
                $skip = false;
                foreach ( $excluded as $excluded_root ) {
                    if ( $absolute === $excluded_root || 0 === strpos( $absolute, trailingslashit( $excluded_root ) ) ) { $skip = true; break; }
                }
                if ( $skip ) { continue; }
                $relative = ltrim( substr( $absolute, strlen( $real_root ) ), DIRECTORY_SEPARATOR );
                if ( '' !== $relative ) {
                    $files[] = ( '' === $archive_prefix ? '' : trailingslashit( $archive_prefix ) ) . str_replace( DIRECTORY_SEPARATOR, '/', $relative );
                }
            }
        };

        // Preserve the established wp-content-relative paths for normal installs.
        $add_tree( $root, 'wp-content' );

        // Also include configured directories that live outside wp-content. Their
        // archive prefixes are stable and are mapped to destination roots on import.
        $external_roots = array(
            'plugins'    => WP_PLUGIN_DIR,
            'mu-plugins' => WPMU_PLUGIN_DIR,
            'themes'     => get_theme_root(),
        );
        $uploads = wp_upload_dir();
        if ( empty( $uploads['error'] ) && ! empty( $uploads['basedir'] ) ) {
            $external_roots['uploads'] = $uploads['basedir'];
        }
        foreach ( $external_roots as $archive_prefix => $directory ) {
            $real_directory = realpath( $directory );
            if ( ! $real_directory ) { continue; }
            $real_directory = untrailingslashit( $real_directory );
            if ( $real_directory === $root || 0 === strpos( $real_directory, trailingslashit( $root ) ) ) { continue; }
            $add_tree( $real_directory, $archive_prefix );
        }

        $files = array_values( array_unique( $files ) );
        sort( $files, SORT_STRING );
        return $files;
    }

    public function ajax_export_step() {
        $this->authorize_ajax();
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- authorize_ajax() verifies the action nonce and capability before this value is read.
        $id = sanitize_text_field( wp_unslash( $_POST['job'] ?? '' ) );
        $job = $this->read_job( $id );
        if ( 'export' !== $job['type'] || 'running' !== $job['status'] ) { $this->send_error( __( 'This export is not running.', 'abod-site-migration-backup' ) ); }
        $dir = $this->job_path( $id );
        global $wpdb;

        if ( 'database' === $job['phase'] ) {
            // Process several database batches in one request, but yield before
            // the typical shared-hosting execution limit.
            $deadline = microtime( true ) + 2.0;
            $batch_size = 1000;
            $last_table = '';
            while ( $job['table_index'] < count( $job['tables'] ) && microtime( true ) < $deadline ) {
                $table = $job['tables'][ $job['table_index'] ];
                $last_table = $table;
                $safe = preg_replace( '/[^A-Za-z0-9_\\-$]/', '_', $table );
                $table_dir = trailingslashit( $dir ) . 'tables';
                $schema_path = trailingslashit( $table_dir ) . $safe . '.schema.sql';
                $rows_path = trailingslashit( $table_dir ) . $safe . '.rows.jsonl';
                if ( 0 === $job['row_offset'] ) {
                    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- SHOW CREATE TABLE is a read-only metadata query required to capture the source table schema.
                    $create = $wpdb->get_row( $wpdb->prepare( 'SHOW CREATE TABLE %i', $table ), ARRAY_N );
                    if ( empty( $create[1] ) ) {
                        $job['table_index']++;
                        continue;
                    }
                    file_put_contents( $schema_path, $create[1] . ";\n" );
                    file_put_contents( $rows_path, '' );
                }
                // Keep export pagination deterministic. OFFSET without ORDER BY can
                // return overlapping or skipped rows when MySQL changes its query plan.
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Inspect the source table's primary key for stable pagination.
                $primary_keys = $wpdb->get_results( $wpdb->prepare( "SHOW KEYS FROM %i WHERE Key_name = 'PRIMARY'", $table ), ARRAY_A );
                $order_columns = array();
                if ( is_array( $primary_keys ) && ! empty( $primary_keys ) ) {
                    usort( $primary_keys, function ( $a, $b ) { return (int) $a['Seq_in_index'] <=> (int) $b['Seq_in_index']; } );
                    foreach ( $primary_keys as $primary_key ) {
                        if ( ! empty( $primary_key['Column_name'] ) ) {
                            $order_columns[] = $primary_key['Column_name'];
                        }
                    }
                }
                // Tables without a primary key use their first declared column.
                if ( empty( $order_columns ) ) {
                    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Inspect columns to select a fallback pagination column.
                    $table_columns = $wpdb->get_results( $wpdb->prepare( 'SHOW COLUMNS FROM %i', $table ), ARRAY_A );
                    if ( ! empty( $table_columns[0]['Field'] ) ) {
                        $order_columns[] = $table_columns[0]['Field'];
                    }
                }
                // Use a prepared identifier for deterministic batch ordering.
                // The first primary-key column is preferred; tables without a
                // primary key use their first declared column.
                $order_column = ! empty( $order_columns ) ? reset( $order_columns ) : '';
                if ( '' !== $order_column ) {
                    $prepared_query = $wpdb->prepare(
                        'SELECT * FROM %i ORDER BY %i LIMIT %d OFFSET %d',
                        $table,
                        $order_column,
                        $batch_size,
                        $job['row_offset']
                    );
                } else {
                    $prepared_query = $wpdb->prepare(
                        'SELECT * FROM %i LIMIT %d OFFSET %d',
                        $table,
                        $batch_size,
                        $job['row_offset']
                    );
                }
                // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $prepared_query is produced by wpdb::prepare() immediately above; stream source rows in bounded batches.
                $rows = $wpdb->get_results( $prepared_query, ARRAY_A );
                if ( ! is_array( $rows ) ) {
                    $this->send_error( sprintf(
                        /* translators: 1: database table name, 2: database error message. */
                        __( 'Database export failed for table %1$s: %2$s', 'abod-site-migration-backup' ),
                        $table,
                        $wpdb->last_error
                    ) );
                }
                if ( ! empty( $rows ) ) {
                    $handle = fopen( $rows_path, 'ab' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Append-only JSONL streaming avoids loading large database exports into memory.
                    if ( false === $handle ) { $this->send_error( __( 'Could not write database export data.', 'abod-site-migration-backup' ), 500 ); }
                    foreach ( $rows as $row ) {
                        $encoded = array();
                        foreach ( $row as $key => $value ) {
                            $encoded[ $key ] = null === $value ? null : base64_encode( (string) $value );
                        }
                        fwrite( $handle, wp_json_encode( $encoded ) . "\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Stream database rows incrementally to bound memory use.
                    }
                    fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close bounded-memory file stream.
                }
                $count = count( $rows );
                $job['row_offset'] += $count;
                if ( $count < $batch_size ) {
                    $job['table_index']++;
                    $job['row_offset'] = 0;
                }
            }
            if ( $job['table_index'] >= count( $job['tables'] ) ) {
                $job['phase'] = 'files';
                $message = __( 'Database complete. Preparing website files…', 'abod-site-migration-backup' );
            } else {
                /* translators: 1: database table name, 2: number of rows processed. */
                $message = sprintf( __( 'Database: %1$s (%2$d rows processed)', 'abod-site-migration-backup' ), $last_table, $job['row_offset'] );
            }
            $this->save_job( $id, $job );
            wp_send_json_success( $this->progress_payload( $job, $message ) );
        }

        if ( 'files' === $job['phase'] ) {
            $zip_path = trailingslashit( $dir ) . 'backup.abod';
            $zip = new ZipArchive();
            $flags = file_exists( $zip_path ) ? 0 : ZipArchive::CREATE;
            if ( true !== $zip->open( $zip_path, $flags ) ) {
                $this->send_error( __( 'Could not open the backup archive.', 'abod-site-migration-backup' ) );
            }

            // Add database artifacts once, then keep this archive handle open
            // while processing as many files as fit in this request's time budget.
            if ( empty( $job['database_added'] ) ) {
                $zip->addFromString( 'manifest.json', wp_json_encode( $job['manifest'], JSON_PRETTY_PRINT ) );
                foreach ( glob( trailingslashit( $dir ) . 'tables/*' ) as $table_file ) {
                    $zip->addFile( $table_file, 'database/' . basename( $table_file ) );
                }
                $job['database_added'] = true;
            }

            $deadline = microtime( true ) + 2.0;
            $processed = 0;
            $max_files_per_request = 500;
            while ( $job['file_index'] < count( $job['files'] ) && $processed < $max_files_per_request && microtime( true ) < $deadline ) {
                $relative = $job['files'][ $job['file_index'] ];
                $source = $this->export_file_source( $relative );
                if ( false !== $source && is_file( $source ) && is_readable( $source ) ) {
                    $archive_name = str_replace( DIRECTORY_SEPARATOR, '/', $relative );
                    if ( $zip->addFile( $source, $archive_name ) ) {
                        // Avoid spending CPU recompressing formats that are already compressed.
                        $extension = strtolower( pathinfo( $source, PATHINFO_EXTENSION ) );
                        $store_extensions = array( 'jpg', 'jpeg', 'png', 'gif', 'webp', 'avif', 'mp4', 'mov', 'mp3', 'm4a', 'pdf', 'zip', 'gz', 'woff', 'woff2', '7z', 'rar' );
                        if ( in_array( $extension, $store_extensions, true ) ) {
                            $zip->setCompressionName( $archive_name, ZipArchive::CM_STORE );
                        }
                    }
                }
                $job['file_index']++;
                $processed++;
            }
            $zip->close();

            if ( $job['file_index'] >= count( $job['files'] ) ) {
                $job['phase'] = 'finalize';
            }
            $this->save_job( $id, $job );
            /* translators: 1: number of files processed, 2: total number of files. */
            $message = sprintf( __( 'Files: %1$d / %2$d', 'abod-site-migration-backup' ), $job['file_index'], count( $job['files'] ) );
            wp_send_json_success( $this->progress_payload( $job, $message ) );
        }

        if ( 'finalize' === $job['phase'] ) {
            $zip_path = trailingslashit( $dir ) . 'backup.abod';
            if ( ! is_file( $zip_path ) ) { $this->send_error( __( 'Backup archive was not created.', 'abod-site-migration-backup' ) ); }
            $job['status'] = 'completed'; $job['completed'] = time(); $job['download'] = basename( $zip_path );
            $this->save_job( $id, $job );
            // Send users to the canonical Saved Backups screen. Its Download
            // action uses the same validated job record as every stored backup,
            // avoiding a second, transient download URL from the progress modal.
            $backups_url = admin_url( 'admin.php?page=abod-wpm-backups' );
            wp_send_json_success( array( 'done' => true, 'percent' => 100, 'message' => __( 'Export completed.', 'abod-site-migration-backup' ), 'backups_url' => $backups_url ) );
        }
        $this->send_error( __( 'Unknown export phase.', 'abod-site-migration-backup' ) );
    }

    private function progress_payload( $job, $message ) {
        $db_total = max( 1, count( $job['tables'] ) );
        $file_total = max( 1, count( $job['files'] ) );
        if ( 'database' === $job['phase'] ) { $percent = 5 + ( 45 * $job['table_index'] / $db_total ); }
        elseif ( 'files' === $job['phase'] ) { $percent = 50 + ( 45 * $job['file_index'] / $file_total ); }
        else { $percent = 98; }
        return array( 'done' => false, 'percent' => min( 99, (int) $percent ), 'message' => $message, 'phase' => $job['phase'] );
    }

    public function download() {
        if ( ! current_user_can( 'abod_wpm_export_site' ) ) { wp_die( esc_html__( 'Permission denied.', 'abod-site-migration-backup' ), '', array( 'response' => 403 ) ); }
        $id = sanitize_text_field( wp_unslash( $_GET['job'] ?? '' ) );
        if ( ! preg_match( '/^[a-f0-9]{32}$/', $id ) ) { wp_die( esc_html__( 'Invalid backup identifier.', 'abod-site-migration-backup' ), '', array( 'response' => 400 ) ); }
        check_admin_referer( 'abod_wpm_download_' . $id );
        $job = $this->read_job( $id );
        $file = trailingslashit( $this->job_path( $id ) ) . 'backup.abod';
        if ( ! is_file( $file ) ) { $file = trailingslashit( $this->job_path( $id ) ) . 'backup.zip'; } // Legacy 0.2.6 backup.
        if ( 'export' !== ( $job['type'] ?? '' ) || 'completed' !== ( $job['status'] ?? '' ) || ! is_readable( $file ) ) {
            wp_die( esc_html__( 'This backup is not available for download. Check the Saved Backups page.', 'abod-site-migration-backup' ), '', array( 'response' => 404 ) );
        }
        if ( headers_sent() ) { wp_die( esc_html__( 'The download could not start because the server sent output before the backup headers.', 'abod-site-migration-backup' ) ); }
        // Prevent admin HTML, notices, or compression buffers from corrupting the archive.
        while ( ob_get_level() ) { ob_end_clean(); }
        if ( function_exists( 'session_write_close' ) ) { session_write_close(); }
        nocache_headers();
        header( 'Content-Type: application/octet-stream' );
        header( 'X-Content-Type-Options: nosniff' );
        header( 'Content-Transfer-Encoding: binary' );
        $site_name = sanitize_file_name( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
        if ( '' === $site_name ) { $site_name = 'wordpress-site'; }
        $download_name = $site_name . '-' . wp_date( 'Ymd-His', (int) ( $job['completed'] ?? time() ) ) . '-' . substr( $id, 0, 12 ) . '.abod';
        header( 'Content-Disposition: attachment; filename="' . $download_name . '"' );
        $size = filesize( $file );
        if ( false !== $size ) { header( 'Content-Length: ' . (string) $size ); }
        header( 'Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0' );
        @set_time_limit( 0 ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- Streaming a user-requested large backup download must not be cut off by the default execution limit.
        $handle = fopen( $file, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Stream the backup download without reading the complete archive into memory.
        if ( false === $handle ) { wp_die( esc_html__( 'The backup file could not be opened.', 'abod-site-migration-backup' ), '', array( 'response' => 500 ) ); }
        while ( ! feof( $handle ) ) {
            $chunk = fread( $handle, 1024 * 1024 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread -- Read a bounded 1 MB download chunk.
            if ( false === $chunk ) { break; }
            echo $chunk; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- binary archive stream.
            if ( function_exists( 'flush' ) ) { flush(); }
        }
        fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close bounded-memory file stream.
        exit;
    }

    public function ajax_upload_chunk() {
        $this->authorize_ajax();
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- authorize_ajax() verifies the action nonce and capability before this value is read.
        $id = sanitize_text_field( wp_unslash( $_POST['upload_id'] ?? '' ) );
        if ( ! preg_match( '/^[a-f0-9]{32}$/', $id ) ) { $this->send_error( __( 'Invalid upload identifier.', 'abod-site-migration-backup' ) ); }
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- authorize_ajax() verifies the action nonce and capability before these values are read.
        $index = absint( $_POST['index'] ?? 0 );
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- authorize_ajax() verifies the action nonce and capability before these values are read.
        $total = absint( $_POST['total'] ?? 0 );
        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- authorize_ajax() verifies the request; the PHP upload structure is validated field-by-field below, and tmp_name must remain an actual temporary-file path for is_uploaded_file().
        $upload = isset( $_FILES['chunk'] ) && is_array( $_FILES['chunk'] ) ? $_FILES['chunk'] : array();
        $upload_error = isset( $upload['error'] ) ? absint( $upload['error'] ) : UPLOAD_ERR_NO_FILE;
        $chunk_tmp = isset( $upload['tmp_name'] ) ? wp_unslash( $upload['tmp_name'] ) : '';
        if ( $total < 1 || $total > 100000 || $index >= $total || UPLOAD_ERR_OK !== $upload_error || ! is_string( $chunk_tmp ) || '' === $chunk_tmp ) {
            $this->send_error( __( 'Invalid upload chunk.', 'abod-site-migration-backup' ) );
        }
        if ( ! is_uploaded_file( $chunk_tmp ) ) {
            $this->send_error( __( 'The uploaded chunk is invalid.', 'abod-site-migration-backup' ) );
        }
        $dir = trailingslashit( $this->root ) . 'upload-' . $id;
        if ( ! wp_mkdir_p( $dir ) && ! is_dir( $dir ) ) { $this->send_error( __( 'Could not create the upload directory.', 'abod-site-migration-backup' ), 500 ); }
        $destination = trailingslashit( $dir ) . sprintf( '%06d.part', $index );
        $filesystem = $this->filesystem();
        if ( ! $filesystem || ! $filesystem->move( $chunk_tmp, $destination, true ) ) { $this->send_error( __( 'Could not store upload chunk.', 'abod-site-migration-backup' ) ); }
        $metadata_path = trailingslashit( $dir ) . 'upload.json';
        $metadata = wp_json_encode( array( 'total' => $total, 'updated' => time() ) );
        if ( false === $metadata ) { $this->send_error( __( 'Could not encode upload metadata.', 'abod-site-migration-backup' ), 500 ); }
        if ( ! $filesystem->put_contents( $metadata_path, $metadata, FS_CHMOD_FILE ) ) {
            $this->send_error( __( 'The upload chunk was received, but its metadata could not be saved. Please retry the chunk.', 'abod-site-migration-backup' ), 500 );
        }
        wp_send_json_success( array( 'index' => $index, 'total' => $total ) );
    }

    public function ajax_start_import() {
        $this->authorize_ajax();
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- authorize_ajax() verifies the action nonce and capability before this value is read.
        $upload_id = sanitize_text_field( wp_unslash( $_POST['upload_id'] ?? '' ) );
        if ( ! preg_match( '/^[a-f0-9]{32}$/', $upload_id ) ) { $this->send_error( __( 'Invalid upload identifier.', 'abod-site-migration-backup' ) ); }
        $upload_dir = trailingslashit( $this->root ) . 'upload-' . $upload_id;
        $meta_file = trailingslashit( $upload_dir ) . 'upload.json';
        $meta = is_readable( $meta_file ) ? json_decode( file_get_contents( $meta_file ), true ) : null;
        if ( ! is_array( $meta ) || empty( $meta['total'] ) ) { $this->send_error( __( 'Upload session not found.', 'abod-site-migration-backup' ) ); }
        $assembled = trailingslashit( $upload_dir ) . 'uploaded.abod';
        $out = fopen( $assembled, 'wb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Assemble large browser uploads as a stream to avoid memory exhaustion.
        if ( false === $out ) { $this->send_error( __( 'Could not create the uploaded archive.', 'abod-site-migration-backup' ), 500 ); }
        for ( $i = 0; $i < (int) $meta['total']; $i++ ) {
            $part = trailingslashit( $upload_dir ) . sprintf( '%06d.part', $i );
            if ( ! is_readable( $part ) ) { fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close assembled archive stream.
                $this->send_error( __( 'An upload chunk is missing.', 'abod-site-migration-backup' ) ); }
            $in = fopen( $part, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Stream each upload chunk into the assembled archive.
            if ( false === $in || false === stream_copy_to_stream( $in, $out ) ) {
                if ( is_resource( $in ) ) { fclose( $in ); } // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close upload chunk stream after a failed copy.
                fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close assembled archive stream.
                $this->send_error( __( 'Could not assemble an upload chunk.', 'abod-site-migration-backup' ), 500 );
            }
            fclose( $in ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close upload chunk stream after copying.
        }
        fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close assembled archive stream.
        $zip = new ZipArchive();
        if ( true !== $zip->open( $assembled ) ) { $this->send_error( __( 'Uploaded file is not a valid Abod backup archive.', 'abod-site-migration-backup' ) ); }
        $manifest_raw = $zip->getFromName( 'manifest.json' );
        $manifest = json_decode( (string) $manifest_raw, true );
        if ( ! is_array( $manifest ) || 'abod-site-migration-backup' !== ( $manifest['format'] ?? '' ) || ! in_array( (int) ( $manifest['format_version'] ?? 0 ), array( 2, 3 ), true ) || 'single' !== ( $manifest['site_type'] ?? '' ) || ( 3 === (int) $manifest['format_version'] && 'ABOD-WP-MIGRATION-ARCHIVE' !== ( $manifest['format_signature'] ?? '' ) ) ) {
            $zip->close(); $this->send_error( __( 'Unsupported backup. Select a valid Abod Migration backup from a single-site installation.', 'abod-site-migration-backup' ) );
        }
        $id = bin2hex( random_bytes( 16 ) );
        $dir = $this->job_path( $id ); wp_mkdir_p( $dir ); wp_mkdir_p( trailingslashit( $dir ) . 'extract' );
        $filesystem = $this->filesystem();
        if ( ! $filesystem || ! $filesystem->move( $assembled, trailingslashit( $dir ) . 'source.abod', true ) ) { $zip->close(); $this->send_error( __( 'Could not prepare the uploaded archive for import.', 'abod-site-migration-backup' ), 500 ); }
        $zip->close();
        $import_token = bin2hex( random_bytes( 32 ) );
        $job = array( 'id' => $id, 'type' => 'import', 'status' => 'running', 'phase' => 'extract', 'entry_index' => 0, 'entries' => array(), 'db_tables' => array(), 'db_table_index' => 0, 'db_line_offset' => 0, 'file_index' => 0, 'manifest' => $manifest, 'destination_home_url' => home_url(), 'destination_site_url' => site_url(), 'import_token_hash' => hash( 'sha256', $import_token ), 'created' => time() );
        $zip = new ZipArchive(); $zip->open( trailingslashit( $dir ) . 'source.abod' );
        for ( $i = 0; $i < $zip->numFiles; $i++ ) {
            $name = $zip->getNameIndex( $i );
            if ( false === $name || 0 === strpos( $name, '/' ) || preg_match( '#(^|/)\.\.(/|$)#', str_replace( '\\', '/', $name ) ) || false !== strpos( $name, "\0" ) ) {
                $zip->close(); $this->send_error( __( 'Archive contains an unsafe path.', 'abod-site-migration-backup' ) );
            }
            if ( 'manifest.json' === $name ) { continue; }
            $job['entries'][] = $name;
            if ( preg_match( '#^database/([A-Za-z0-9_\-$]+)\.schema\.sql$#', $name, $m ) ) { $job['db_tables'][ $m[1] ] = true; }
        }
        $job['db_tables'] = array_keys( $job['db_tables'] );
        $zip->close();
        $this->save_job( $id, $job );
        $source_php = (string) ( $manifest['php_version'] ?? 'Unknown (backup created by an older Abod version)' );
        $destination_php = PHP_VERSION;
        $wp_content_themes = trailingslashit( WP_CONTENT_DIR ) . 'themes/';
        wp_send_json_success( array(
            'job' => $id,
            'token' => $import_token,
            'source_php' => $source_php,
            'destination_php' => $destination_php,
            'php_matches' => ( 'Unknown (backup created by an older Abod version)' === $source_php || version_compare( $destination_php, $source_php, '>=' ) ),
            'message' => __( 'Upload received. Import job created.', 'abod-site-migration-backup' )
        ) );
    }

    /**
     * Remove foreign-key clauses from a CREATE TABLE statement.
     *
     * Restored tables may not be available in dependency order. Omitting
     * foreign-key clauses allows all tables and rows to be restored first.
     */
    private function remove_foreign_key_constraints( $schema ) {
        $patterns = array(
            '/,\s*CONSTRAINT\s+`?[^`\s]+`?\s+FOREIGN\s+KEY\s*\([^)]*\)\s+REFERENCES\s+`?[^`\s]+`?\s*\([^)]*\)(?:\s+ON\s+(?:DELETE|UPDATE)\s+(?:CASCADE|RESTRICT|SET\s+NULL|NO\s+ACTION|SET\s+DEFAULT))?(?:\s+ON\s+(?:DELETE|UPDATE)\s+(?:CASCADE|RESTRICT|SET\s+NULL|NO\s+ACTION|SET\s+DEFAULT))?/i',
            '/,\s*FOREIGN\s+KEY\s*\([^)]*\)\s+REFERENCES\s+`?[^`\s]+`?\s*\([^)]*\)(?:\s+ON\s+(?:DELETE|UPDATE)\s+(?:CASCADE|RESTRICT|SET\s+NULL|NO\s+ACTION|SET\s+DEFAULT))?(?:\s+ON\s+(?:DELETE|UPDATE)\s+(?:CASCADE|RESTRICT|SET\s+NULL|NO\s+ACTION|SET\s+DEFAULT))?/i',
        );

        foreach ( $patterns as $pattern ) {
            $schema = preg_replace( $pattern, '', $schema );
        }

        return $schema;
    }


    /**
     * Build source-to-destination URL mappings, including common escaped forms.
     * Longer values are replaced first to avoid partial matches.
     */
    private function migration_url_map( $manifest, $destination_home, $destination_site ) {
        $pairs = array(
            (string) ( $manifest['home_url'] ?? '' ) => (string) $destination_home,
            (string) ( $manifest['site_url'] ?? '' ) => (string) $destination_site,
        );
        $map = array();
        foreach ( $pairs as $source => $destination ) {
            if ( '' === $source || '' === $destination || $source === $destination ) { continue; }
            $source_forms = array(
                $source,
                untrailingslashit( $source ),
                trailingslashit( $source ),
                str_replace( '/', '\\/', $source ),
                rawurlencode( $source ),
                urlencode( $source ),
            );
            $destination_forms = array(
                $destination,
                untrailingslashit( $destination ),
                trailingslashit( $destination ),
                str_replace( '/', '\\/', $destination ),
                rawurlencode( $destination ),
                urlencode( $destination ),
            );
            foreach ( $source_forms as $index => $form ) {
                if ( '' !== $form && isset( $destination_forms[ $index ] ) ) {
                    $map[ $form ] = $destination_forms[ $index ];
                }
            }
        }
        uksort( $map, static function ( $a, $b ) { return strlen( $b ) - strlen( $a ); } );
        return $map;
    }

    /**
     * Replace URLs in ordinary strings and serialized arrays without damaging
     * PHP serialization lengths. Serialized objects are left intact for safety.
     */
    private function replace_migration_urls( $value, $map ) {
        if ( null === $value || ! is_string( $value ) || empty( $map ) ) { return $value; }

        if ( function_exists( 'is_serialized' ) && is_serialized( $value ) ) {
            $decoded = @unserialize( trim( $value ), array( 'allowed_classes' => false ) );
            if ( is_array( $decoded ) ) {
                $decoded = $this->replace_urls_recursive( $decoded, $map );
                return serialize( $decoded );
            }
            if ( is_string( $decoded ) ) {
                $updated = str_replace( array_keys( $map ), array_values( $map ), $decoded );
                return serialize( $updated );
            }
            // Do not rewrite raw serialized objects: doing so can invalidate
            // serialized byte lengths and object metadata.
            return $value;
        }

        return str_replace( array_keys( $map ), array_values( $map ), $value );
    }

    private function replace_urls_recursive( $value, $map ) {
        foreach ( $value as $key => $item ) {
            if ( is_array( $item ) ) {
                $value[ $key ] = $this->replace_urls_recursive( $item, $map );
            } elseif ( is_string( $item ) ) {
                $value[ $key ] = $this->replace_migration_urls( $item, $map );
            }
        }
        return $value;
    }

    public function ajax_import_step() {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- This public continuation endpoint is authorized by the per-job 256-bit token below; WP nonces/sessions can be invalidated while users are restored.
        $id = sanitize_text_field( wp_unslash( $_POST['job'] ?? '' ) );
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Same per-job token authorization; do not depend on the WP login session during restore.
        $token = sanitize_text_field( wp_unslash( $_POST['token'] ?? '' ) );
        $job = $this->authorize_import_job( $id, $token );
        if ( 'running' !== $job['status'] ) { $this->send_error( __( 'This import is not running.', 'abod-site-migration-backup' ) ); }
        $dir = $this->job_path( $id );
        $zip_path = trailingslashit( $dir ) . 'source.abod';

        // Prepare a tiny recovery theme before any database or theme files are
        // replaced. WordPress loads the active theme on subsequent requests;
        // leaving Motta (or another source theme) active during batched copying
        // can execute its functions.php while its dependencies are still absent.
        if ( empty( $job['restore_prepared'] ) ) {
            $job['destination_active_plugins'] = get_option( 'active_plugins', array() );
            $job['destination_stylesheet'] = get_option( 'stylesheet' );
            $job['destination_template'] = get_option( 'template' );
            $recovery_theme = trailingslashit( get_theme_root() ) . 'abod-wpm-recovery';
            if ( ! is_dir( $recovery_theme ) && ! wp_mkdir_p( $recovery_theme ) ) {
                $this->send_error( 'Could not create the temporary recovery theme.' );
            }
            $filesystem = $this->filesystem();
            if ( ! $filesystem || ! $filesystem->put_contents( trailingslashit( $recovery_theme ) . 'style.css', "/*\nTheme Name: Abod Migration Recovery\nVersion: 1.0\n*/\n", FS_CHMOD_FILE ) || ! $filesystem->put_contents( trailingslashit( $recovery_theme ) . 'index.php', "<?php // Temporary migration recovery theme.\n", FS_CHMOD_FILE ) ) {
                $this->send_error( __( 'Could not prepare the temporary recovery theme.', 'abod-site-migration-backup' ), 500 );
            }
            update_option( 'active_plugins', array( ABOD_WPM_PLUGIN_BASENAME ), false );
            update_option( 'stylesheet', 'abod-wpm-recovery', false );
            update_option( 'template', 'abod-wpm-recovery', false );
            $job['restore_prepared'] = true;
            $this->save_job( $id, $job );
            wp_cache_flush();
        }

        if ( 'extract' === $job['phase'] ) {
            $zip = new ZipArchive(); $zip->open( $zip_path );
            $end = min( count( $job['entries'] ), $job['entry_index'] + 10 );
            for ( ; $job['entry_index'] < $end; $job['entry_index']++ ) {
                $name = $job['entries'][ $job['entry_index'] ];
                $is_database_entry = 0 === strpos( $name, 'database/' );
                $is_content_entry = (bool) preg_match( '#^(?:wp-content|plugins|mu-plugins|themes|uploads)/#', $name );
                if ( ! $is_database_entry && ! $is_content_entry ) { continue; }
                $stream = $zip->getStream( $name );
                if ( ! $stream ) { $zip->close(); $this->send_error( __( 'Could not read archive entry.', 'abod-site-migration-backup' ) ); }
                $target = trailingslashit( $dir ) . 'extract/' . $name;
                wp_mkdir_p( dirname( $target ) );
                $out = fopen( $target, 'wb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Stream archive entries to disk without buffering large media files.
                if ( false === $out || false === stream_copy_to_stream( $stream, $out ) ) {
                    if ( is_resource( $out ) ) {
                        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- PHP stream handles must be closed directly after a failed bounded-memory copy.
                        fclose( $out );
                    }
                    // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- ZipArchive::getStream() returns a PHP stream resource that must be closed directly.
                    fclose( $stream );
                    $zip->close();
                    $this->send_error( __( 'Could not extract an archive entry.', 'abod-site-migration-backup' ), 500 );
                }
                fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close extracted file stream.
                fclose( $stream ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close ZipArchive entry stream.
            }
            $zip->close();
            if ( $job['entry_index'] >= count( $job['entries'] ) ) { $job['phase'] = 'database'; }
            $this->save_job( $id, $job );
            wp_send_json_success( $this->import_progress( $job, 'Extracting archive entries…' ) );
        }

        if ( 'database' === $job['phase'] ) {
            global $wpdb;
            if ( $job['db_table_index'] >= count( $job['db_tables'] ) ) {
                // Keep Abod as the only active plugin throughout the restore.
                // Source plugins remain installed as files but are not executed
                // automatically on the destination after migration.
                update_option( 'active_plugins', array( ABOD_WPM_PLUGIN_BASENAME ), false );
                $job['phase'] = 'files';
                $this->save_job( $id, $job );
                wp_send_json_success( $this->import_progress( $job, 'Preparing file restore…' ) );
            }
            $key = $job['db_tables'][ $job['db_table_index'] ];
            $extract = trailingslashit( $dir ) . 'extract/database/';
            $schema_file = trailingslashit( $extract ) . $key . '.schema.sql';
            $rows_file = trailingslashit( $extract ) . $key . '.rows.jsonl';
            $source_prefix = preg_replace( '/[^A-Za-z0-9_]/', '', (string) ( $job['manifest']['table_prefix'] ?? 'wp_' ) );
            $url_map = $this->migration_url_map( $job['manifest'], $job['destination_home_url'] ?? home_url(), $job['destination_site_url'] ?? site_url() );
            // Archive table keys already contain the complete source table name.
            // Do not prepend the source prefix a second time (e.g. wp_wp_posts).
            $source_table = $key;
            $table_suffix = ( '' !== $source_prefix && 0 === strpos( $source_table, $source_prefix ) )
                ? substr( $source_table, strlen( $source_prefix ) )
                : $source_table;
            $target_table = $wpdb->prefix . $table_suffix;
            $quoted_target = '`' . str_replace( '`', '``', $target_table ) . '`';
            if ( 0 === $job['db_line_offset'] ) {
                if ( ! is_readable( $schema_file ) || ! is_readable( $rows_file ) ) { $this->send_error( __( 'Database table files are missing from the archive.', 'abod-site-migration-backup' ) ); }
                $schema = file_get_contents( $schema_file );
                $schema_pattern = '/^\s*CREATE\s+TABLE\s+`?' . preg_quote( $source_table, '/' ) . '`?\s*\(/i';
                if ( ! is_string( $schema ) || ! preg_match( $schema_pattern, $schema ) ) {
                    $this->send_error( __( 'The backup contains an invalid database table schema.', 'abod-site-migration-backup' ) );
                }
                $schema = $this->remove_foreign_key_constraints( $schema );
                // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Archive DDL is validated against the exact source table identifier and its CREATE TABLE target is rewritten to a safely quoted destination identifier.
                $schema = preg_replace_callback(
                    $schema_pattern,
                    function () use ( $quoted_target ) {
                        return 'CREATE TABLE ' . $quoted_target . ' (';
                    },
                    $schema,
                    1
                );
                if ( ! is_string( $schema ) ) {
                    $this->send_error( __( 'Could not prepare the database table schema for restoration.', 'abod-site-migration-backup' ), 500 );
                }
                // A full restore replaces destination tables. Disable FK checks on
                // this connection while removing the old table, and verify that the
                // table is actually gone before issuing CREATE TABLE.
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Temporarily disable FK checks while replacing a complete archived table.
                $wpdb->query( 'SET FOREIGN_KEY_CHECKS=0' );
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange -- A restore intentionally replaces the destination table with the archived table.
                $drop_result = $wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $target_table ) );
                $drop_error = $wpdb->last_error;
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Restore the connection's normal FK behavior after table replacement.
                $wpdb->query( 'SET FOREIGN_KEY_CHECKS=1' );
                if ( false === $drop_result ) {
                    $this->send_error( 'Could not replace existing table ' . $target_table . ': ' . $drop_error );
                }
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Verify the destination table was removed before recreating it.
                $still_exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $target_table ) ) );
                if ( $still_exists ) {
                    $this->send_error( 'Could not replace existing table ' . $target_table . ': the table still exists after DROP TABLE.' );
                }
                // Execute the single CREATE TABLE statement from the backup. Its
                // identifier is rewritten and quoted above; it is not a value.
                // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Execute the validated, identifier-rewritten CREATE TABLE statement from the backup; DDL cannot be represented as a value placeholder.
                $create_result = $wpdb->query( $schema );
                if ( false === $create_result ) {
                    $this->send_error( 'Could not create table ' . $target_table . ': ' . $wpdb->last_error );
                }
                // The options table is recreated during import. Seed the recovery
                // configuration immediately so the next WordPress request still
                // loads Abod and the temporary theme while row batches continue.
                if ( 'options' === $table_suffix ) {
                    wp_cache_delete( 'active_plugins', 'options' );
                    wp_cache_delete( 'stylesheet', 'options' );
                    wp_cache_delete( 'template', 'options' );
                    update_option( 'active_plugins', array( ABOD_WPM_PLUGIN_BASENAME ), false );
                    update_option( 'stylesheet', 'abod-wpm-recovery', false );
                    update_option( 'template', 'abod-wpm-recovery', false );
                }
            }
            $handle = fopen( $rows_file, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Read database JSONL incrementally to bound memory use.
            if ( false === $handle ) { $this->send_error( __( 'Could not read database row data.', 'abod-site-migration-backup' ), 500 ); }
            $line_no = 0; $processed = 0; $batch = 100;
            while ( $line_no < $job['db_line_offset'] && false !== fgets( $handle ) ) { $line_no++; }
            while ( $processed < $batch && false !== ( $line = fgets( $handle ) ) ) {
                $encoded = json_decode( trim( $line ), true );
                if ( ! is_array( $encoded ) ) {
                    fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close bounded-memory file stream.
                    $this->send_error( __( 'Database row data is corrupt.', 'abod-site-migration-backup' ) );
                }
                $row = array();
                foreach ( $encoded as $column => $value ) {
                    $decoded_value = null === $value ? null : base64_decode( $value, true );
                    $row[ $column ] = $this->replace_migration_urls( $decoded_value, $url_map );
                }
                // Never allow imported wp_options rows to switch the destination
                // site's canonical URLs mid-import. A changed siteurl can redirect
                // the next admin-ajax.php request to the source domain and strand
                // the restore job.
                if ( 'options' === $table_suffix && isset( $row['option_name'] ) && 'home' === $row['option_name'] ) {
                    $row['option_value'] = $job['destination_home_url'];
                } elseif ( 'options' === $table_suffix && isset( $row['option_name'] ) && 'siteurl' === $row['option_name'] ) {
                    $row['option_value'] = $job['destination_site_url'];
                } elseif ( 'options' === $table_suffix && isset( $row['option_name'] ) && in_array( $row['option_name'], array( 'active_plugins', 'stylesheet', 'template' ), true ) ) {
                    // Preserve the source configuration for final activation,
                    // but keep only Abod and the recovery theme active until every
                    // archived file has been copied successfully.
                    if ( 'active_plugins' === $row['option_name'] ) {
                        $job['source_active_plugins'] = maybe_unserialize( $row['option_value'] );
                        $row['option_value'] = maybe_serialize( array( ABOD_WPM_PLUGIN_BASENAME ) );
                    } elseif ( 'stylesheet' === $row['option_name'] ) {
                        $job['source_stylesheet'] = $row['option_value'];
                        $row['option_value'] = 'abod-wpm-recovery';
                    } else {
                        $job['source_template'] = $row['option_value'];
                        $row['option_value'] = 'abod-wpm-recovery';
                    }
                }
                // Make each row write idempotent. If PHP times out after MySQL
                // commits a batch but before job.json records its new offset, the
                // browser may submit that same batch again. REPLACE safely applies
                // the archived row over the existing unique-key row instead of
                // aborting the entire migration with a duplicate-key error.
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- wpdb::replace() is the WordPress API used for idempotent row restoration.
                if ( false === $wpdb->replace( $target_table, $row ) ) {
                    fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close bounded-memory file stream.
                    $this->send_error( 'Could not restore a database row in ' . $target_table . ': ' . $wpdb->last_error );
                }
                $processed++; $line_no++;
            }
            $has_more = false !== fgets( $handle ); fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close bounded-memory file stream.
            $job['db_line_offset'] = $line_no;
            if ( ! $has_more ) { $job['db_table_index']++; $job['db_line_offset'] = 0; }
            $this->save_job( $id, $job );
            wp_send_json_success( $this->import_progress( $job, 'Restoring database table ' . $target_table ) );
        }

        if ( 'files' === $job['phase'] ) {
            $root = trailingslashit( $dir ) . 'extract/';
            $all = $this->list_extracted_content_files( $root );
            $end = min( count( $all ), $job['file_index'] + 20 );
            for ( ; $job['file_index'] < $end; $job['file_index']++ ) {
                $relative = $all[ $job['file_index'] ];
                $source = $root . $relative;
                $target = $this->content_restore_target( $relative );
                if ( false === $target ) { $this->send_error( __( 'Could not resolve the destination path for an archived file.', 'abod-site-migration-backup' ), 500 ); }
                if ( ! wp_mkdir_p( dirname( $target ) ) && ! is_dir( dirname( $target ) ) ) { $this->send_error( __( 'Could not create the destination directory for: ', 'abod-site-migration-backup' ) . $relative, 500 ); }
                $filesystem = $this->filesystem();
                if ( ! $filesystem || ! $filesystem->copy( $source, $target, true, FS_CHMOD_FILE ) ) { $this->send_error( 'Could not restore file: ' . $relative ); }
            }
            if ( $job['file_index'] >= count( $all ) ) { $job['phase'] = 'finalize'; }
            $this->save_job( $id, $job );
            wp_send_json_success( $this->import_progress( $job, 'Restoring files: ' . $job['file_index'] . ' / ' . count( $all ) ) );
        }

        if ( 'finalize' === $job['phase'] ) {
            // Final defensive write: preserve the destination URLs even if an
            // unusual options-table layout or duplicate row bypassed row handling.
            update_option( 'home', $job['destination_home_url'], false );
            update_option( 'siteurl', $job['destination_site_url'], false );
            update_option( 'abod_wpm_last_import', array( 'source_url' => esc_url_raw( $job['manifest']['home_url'] ?? '' ), 'completed' => time() ), false );
            // All archived files now exist, so it is finally safe to activate
            // the source site's theme and plugins. The next WordPress request
            // loads them only after their complete directory trees are present.
            $stylesheet = sanitize_key( (string) ( $job['source_stylesheet'] ?? $job['manifest']['stylesheet'] ?? '' ) );
            $template = sanitize_key( (string) ( $job['source_template'] ?? $job['manifest']['template'] ?? $stylesheet ) );
            if ( '' !== $stylesheet && is_file( trailingslashit( get_theme_root( $stylesheet ) ) . $stylesheet . '/style.css' ) ) {
                update_option( 'stylesheet', $stylesheet, false );
            }
            if ( '' !== $template && is_file( trailingslashit( get_theme_root( $template ) ) . $template . '/style.css' ) ) {
                update_option( 'template', $template, false );
            }
            $source_plugins = $job['source_active_plugins'] ?? $job['manifest']['active_plugins'] ?? array();
            if ( ! is_array( $source_plugins ) ) { $source_plugins = array(); }
            $source_plugins = array_values( array_filter( $source_plugins, 'is_string' ) );
            // Older backups identify this plugin by its former slug and main file.
            // Replace that legacy entry with the currently installed plugin basename.
            $legacy_plugin_files = array(
                'abod-wp-migration/abod-wp-migration.php',
                'abod-wp-migration/abod-site-migration-backup.php',
            );
            if ( array_intersect( $legacy_plugin_files, $source_plugins ) ) {
                $source_plugins = array_values( array_diff( $source_plugins, $legacy_plugin_files ) );
                $source_plugins[] = ABOD_WPM_PLUGIN_BASENAME;
            }
            update_option( 'active_plugins', array_values( array_unique( $source_plugins ) ), false );
            wp_cache_flush();
            flush_rewrite_rules( false );
            $job['status'] = 'completed'; $job['completed'] = time(); $this->save_job( $id, $job );
            wp_send_json_success( array( 'done' => true, 'percent' => 100, 'message' => __( 'Import completed. Sign in using the accounts restored from the backup.', 'abod-site-migration-backup' ), 'login_url' => wp_login_url( admin_url() ) ) );
        }
        $this->send_error( __( 'Unknown import phase.', 'abod-site-migration-backup' ) );
    }

    private function list_extracted_content_files( $root ) {
        $files = array();
        if ( ! is_dir( $root ) ) {
            return $files;
        }

        foreach ( array( 'wp-content', 'plugins', 'mu-plugins', 'themes', 'uploads' ) as $archive_root ) {
            $directory = trailingslashit( $root ) . $archive_root;
            if ( ! is_dir( $directory ) ) {
                continue;
            }
            $real_root = realpath( $directory );
            if ( false === $real_root ) {
                continue;
            }
            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator( $real_root, FilesystemIterator::SKIP_DOTS )
            );
            foreach ( $iterator as $item ) {
                if ( ! $item->isFile() ) {
                    continue;
                }
                $relative = ltrim( substr( $item->getPathname(), strlen( $real_root ) ), DIRECTORY_SEPARATOR );
                if ( '' !== $relative ) {
                    $files[] = $archive_root . '/' . str_replace( DIRECTORY_SEPARATOR, '/', $relative );
                }
            }
        }

        sort( $files, SORT_STRING );
        return $files;
    }

    private function import_progress( $job, $message ) {
        $phase_percent = array( 'extract' => 10, 'database' => 55, 'files' => 85, 'finalize' => 98 );
        $percent = $phase_percent[ $job['phase'] ] ?? 50;
        return array( 'done' => false, 'percent' => $percent, 'message' => $message, 'phase' => $job['phase'] );
    }
}

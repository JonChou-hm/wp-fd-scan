<?php
/**
 * Plugin Name:       UserElements Member Export for Ultimate Member
 * Plugin URI:        https://www.userelements.com/ultimate-member-export
 * Description:       Export and import Ultimate Member users via CSV with role & status filters, column mapping, preview, and saved presets.
 * Version:           1.0.10
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Requires Plugins: ultimate-member
 * Author:            userelements
 * License:           GPL v2 or later
 * Text Domain:       userelements-member-export-for-ultimate-member
 * Domain Path:       /languages
 */

if ( ! defined( 'ABSPATH' ) ) exit;

if ( ! defined( 'UMEF_VERSION' ) ) {
    define( 'UMEF_VERSION', '1.0.10' );
}
if ( ! defined( 'UMEF_PLUGIN_FILE' ) ) {
    define( 'UMEF_PLUGIN_FILE', __FILE__ );
}
if ( ! defined( 'UMEF_DIR' ) ) {
    define( 'UMEF_DIR', plugin_dir_path( __FILE__ ) );
}
if ( ! defined( 'UMEF_URL' ) ) {
    define( 'UMEF_URL', plugin_dir_url( __FILE__ ) );
}
if ( ! defined( 'UMEF_UPGRADE_URL' ) ) {
    define( 'UMEF_UPGRADE_URL', 'https://www.userelements.com/ultimate-member-export' );
}
/** Free-tier cap: saved export presets. */
if ( ! defined( 'UMEF_MAX_PRESETS' ) ) {
    define( 'UMEF_MAX_PRESETS', 3 );
}
/** Free-tier cap: members per CSV export. */
if ( ! defined( 'UMEF_MAX_EXPORT_ROWS' ) ) {
    define( 'UMEF_MAX_EXPORT_ROWS', 2000 );
}

register_activation_hook( __FILE__, function() {
    update_option( 'umef_version', UMEF_VERSION );
} );

add_action( 'plugins_loaded', 'umef_boot', 20 );

/**
 * Bootstrap plugin when Ultimate Member is active and Pro is not.
 *
 * @return void
 */
function umef_boot() {
    if ( ! function_exists( 'UM' ) ) {
        add_action( 'admin_notices', 'umef_notice_missing_um' );
        return;
    }

    require_once UMEF_DIR . 'core/FieldMapper.php';
    require_once UMEF_DIR . 'core/UserImporter.php';
    require_once UMEF_DIR . 'admin/ExportPage.php';
    require_once UMEF_DIR . 'admin/ImportPage.php';
    require_once UMEF_DIR . 'admin/StoragePage.php';
    require_once UMEF_DIR . 'exporters/CsvExporter.php';
    require_once UMEF_DIR . 'importers/CsvReader.php';
    require_once UMEF_DIR . 'storage/class-umef-storage-provider.php';
    require_once UMEF_DIR . 'storage/class-umef-s3-client.php';
    require_once UMEF_DIR . 'storage/class-umef-local-storage-provider.php';
    require_once UMEF_DIR . 'storage/class-umef-s3-storage-provider.php';
    require_once UMEF_DIR . 'storage/class-umef-storage-manager.php';

    if ( umef_pro_is_active() ) {
        add_action( 'admin_notices', 'umef_notice_pro_active' );
        return;
    }

    umef_maybe_force_local_storage();

    add_action( 'admin_menu',                   'umef_register_admin_menu' );
    add_action( 'admin_enqueue_scripts',        'umef_enqueue_assets' );
    add_action( 'admin_post_umef_export_csv',   'umef_handle_export_csv' );
    add_action( 'admin_post_umef_apply_suggested', 'umef_handle_apply_suggested' );
    add_action( 'admin_post_umef_save_storage', 'umef_handle_save_storage' );
    add_action( 'admin_post_umef_test_storage', 'umef_handle_test_storage' );
    add_action( 'wp_ajax_umef_download_secure', 'umef_handle_secure_download' );
    add_action( 'wp_ajax_nopriv_umef_download_secure', 'umef_handle_secure_download' );
    add_action( 'wp_ajax_umef_preview',         'umef_handle_ajax_preview' );
    add_action( 'wp_ajax_umef_get_user_count',  'umef_handle_ajax_user_count' );
    add_action( 'wp_ajax_umef_save_preset',     'umef_handle_ajax_save_preset' );
    add_action( 'wp_ajax_umef_delete_preset',   'umef_handle_ajax_delete_preset' );
    add_action( 'wp_ajax_umef_clear_cache',     'umef_handle_ajax_clear_cache' );
    add_action( 'admin_post_umef_import_upload',  'umef_handle_import_upload' );
    add_action( 'admin_post_umef_import_mapping', 'umef_handle_import_mapping' );
    add_action( 'admin_post_umef_import_run',     'umef_handle_import_run' );
    add_action( 'wp_ajax_umef_import_preview',    'umef_handle_ajax_import_preview' );
}

/**
 * Admin notice when Ultimate Member is missing.
 *
 * @return void
 */
function umef_notice_missing_um() {
    echo '<div class="notice notice-error"><p>' . esc_html__( 'Export Users for Ultimate Member requires the Ultimate Member plugin.', 'userelements-member-export-for-ultimate-member' ) . '</p></div>';
}

/**
 * Admin notice when Pro plugin is active.
 *
 * @return void
 */
function umef_notice_pro_active() {
    echo '<div class="notice notice-info is-dismissible"><p>' . sprintf(
        /* translators: %s: Link to the Pro export page */
        esc_html__( 'Export Users (Free) is disabled because the Pro plugin is active. Manage exports from the %s.', 'userelements-member-export-for-ultimate-member' ),
        '<a href="' . esc_url( admin_url( 'admin.php?page=um-export' ) ) . '">' . esc_html__( 'Pro export page', 'userelements-member-export-for-ultimate-member' ) . '</a>'
    ) . '</p></div>';
}

/**
 * Determine whether Pro plugin is active.
 *
 * @return bool
 */
function umef_pro_is_active() {
    if ( defined( 'UM_EXPORT_PRO_VERSION' ) ) {
        return true;
    }
    if ( function_exists( 'uep_fs' ) ) {
        return true;
    }
    if ( ! function_exists( 'is_plugin_active' ) ) {
        include_once ABSPATH . 'wp-admin/includes/plugin.php';
    }
    foreach ( [
        'um-export-pro-premium/um-export.php',
        'um-export/um-export.php',
        'um-export-pro/um-export.php',
    ] as $plugin_basename ) {
        if ( is_plugin_active( $plugin_basename ) ) {
            return true;
        }
    }
    return false;
}

/**
 * Whether the free export feature is available.
 *
 * @return bool
 */
function umef_is_export_available() {
    return function_exists( 'UM' ) && ! umef_pro_is_active();
}

/**
 * Amazon S3 is a Pro feature. Free always uses local disk.
 *
 * @return bool
 */
function umef_s3_is_available() {
    return false;
}

/**
 * @return int
 */
function umef_preset_count() {
    $presets = get_option( 'umef_templates', [] );
    return is_array( $presets ) ? count( $presets ) : 0;
}

/**
 * Whether a new preset name can be saved under the free cap.
 * Overwriting an existing name is always allowed.
 *
 * @param string $name Preset name being saved.
 * @return bool
 */
function umef_can_save_preset( $name = '' ) {
    $presets = get_option( 'umef_templates', [] );
    if ( ! is_array( $presets ) ) {
        $presets = [];
    }
    $name = (string) $name;
    if ( $name !== '' && isset( $presets[ $name ] ) ) {
        return true;
    }
    return count( $presets ) < (int) UMEF_MAX_PRESETS;
}

/**
 * Force stored provider to local (S3 moved to Pro). One-time admin notice when migrating.
 *
 * @return void
 */
function umef_maybe_force_local_storage() {
    if ( ! class_exists( 'UMEF_Storage_Manager' ) ) {
        return;
    }
    $stored = get_option( UMEF_Storage_Manager::OPTION_KEY, [] );
    if ( ! is_array( $stored ) ) {
        $stored = [];
    }
    if ( ( $stored['provider'] ?? 'local' ) === 's3' ) {
        $stored['provider'] = 'local';
        update_option( UMEF_Storage_Manager::OPTION_KEY, $stored, false );
        set_transient( 'umef_s3_moved_to_pro_notice', 1, WEEK_IN_SECONDS );
    }
    if ( get_transient( 'umef_s3_moved_to_pro_notice' ) ) {
        add_action( 'admin_notices', 'umef_notice_s3_moved_to_pro' );
    }
}

/**
 * Notice after migrating Free sites off Amazon S3.
 *
 * @return void
 */
function umef_notice_s3_moved_to_pro() {
    if ( ! get_transient( 'umef_s3_moved_to_pro_notice' ) ) {
        return;
    }
    delete_transient( 'umef_s3_moved_to_pro_notice' );
    echo '<div class="notice notice-info is-dismissible"><p>' . wp_kses_post( sprintf(
        /* translators: %s: upgrade URL */
        __( 'Amazon S3 storage is now part of <a href="%s" target="_blank" rel="noopener noreferrer">UM Export Pro</a>. This free plugin stores export downloads on the local disk.', 'userelements-member-export-for-ultimate-member' ),
        esc_url( UMEF_UPGRADE_URL )
    ) ) . '</p></div>';
}

/**
 * Register free export submenu page.
 *
 * @return void
 */
function umef_register_admin_menu() {
    if ( ! umef_is_export_available() ) {
        return;
    }

    add_submenu_page(
        'ultimatemember',
        __( 'Export Users', 'userelements-member-export-for-ultimate-member' ),
        __( 'Export', 'userelements-member-export-for-ultimate-member' ),
        'manage_options',
        'userelements-member-export-for-ultimate-member',
        function() { UMEF_ExportPage::render(); }
    );

    add_submenu_page(
        'ultimatemember',
        __( 'Import Users', 'userelements-member-export-for-ultimate-member' ),
        __( 'Import', 'userelements-member-export-for-ultimate-member' ),
        'manage_options',
        'userelements-member-import',
        function() { UMEF_ImportPage::render(); }
    );

    add_submenu_page(
        'ultimatemember',
        __( 'Export Storage', 'userelements-member-export-for-ultimate-member' ),
        __( 'Export Storage', 'userelements-member-export-for-ultimate-member' ),
        'manage_options',
        'umef-export-storage',
        function() { UMEF_Storage_Page::render(); }
    );
}

/**
 * Enqueue admin assets for free export page.
 *
 * @param string $hook Current admin page hook.
 * @return void
 */
function umef_enqueue_assets( $hook ) {
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin screen slug; not form data.
    $page = empty( $_GET['page'] ) ? '' : sanitize_key( wp_unslash( $_GET['page'] ) );
    if ( ! in_array( $page, [ 'userelements-member-export-for-ultimate-member', 'userelements-member-import', 'umef-export-storage' ], true ) ) {
        return;
    }
    wp_enqueue_style( 'umef-admin-css', UMEF_URL . 'assets/css/admin-export.css', [], UMEF_VERSION );

    if ( $page !== 'userelements-member-export-for-ultimate-member' ) {
        return;
    }

    wp_enqueue_script( 'umef-sortable', UMEF_URL . 'assets/js/Sortable.min.js', [], '1.15.7', true );
    wp_enqueue_script( 'umef-admin-js', UMEF_URL . 'assets/js/admin-export.js', ['jquery', 'umef-sortable'], UMEF_VERSION, true );

    $presets = get_option( 'umef_templates', [] );
    if ( ! is_array( $presets ) ) {
        $presets = [];
    }

    wp_localize_script( 'umef-admin-js', 'umefExportAdminL10n', [
        'ajaxUrl'        => admin_url( 'admin-ajax.php' ),
        'pageUrl'        => admin_url( 'admin.php?page=userelements-member-export-for-ultimate-member' ),
        'upgradeUrl'     => UMEF_UPGRADE_URL,
        'nonce'          => wp_create_nonce( 'umef_ajax_nonce' ),
        'presetNames'    => array_keys( $presets ),
        'maxPresets'     => (int) UMEF_MAX_PRESETS,
        'maxExportRows'  => (int) UMEF_MAX_EXPORT_ROWS,
        'i18n'           => [
            'enterPresetName'  => __( 'Please enter a preset name.', 'userelements-member-export-for-ultimate-member' ),
            'errorSaving'      => __( 'Error saving preset.', 'userelements-member-export-for-ultimate-member' ),
            'errorDeleting'    => __( 'Error deleting preset.', 'userelements-member-export-for-ultimate-member' ),
            'confirmDelete'    => __( 'Are you sure you want to delete this preset?', 'userelements-member-export-for-ultimate-member' ),
            'confirmOverwrite' => __( 'A preset with this name already exists. Overwrite it?', 'userelements-member-export-for-ultimate-member' ),
            /* translators: %d: maximum number of free presets */
            'presetLimit'      => sprintf( __( 'Free saves up to %d presets. Delete one or upgrade to Pro for unlimited presets.', 'userelements-member-export-for-ultimate-member' ), (int) UMEF_MAX_PRESETS ),
            'previewBtn'       => __( 'Preview first 25 rows', 'userelements-member-export-for-ultimate-member' ),
            'loadingBtn'       => __( 'Loading...', 'userelements-member-export-for-ultimate-member' ),
            'previewFailed'    => __( 'Preview failed. Please try again.', 'userelements-member-export-for-ultimate-member' ),
            'noColumns'        => __( 'Please select at least one column before exporting.', 'userelements-member-export-for-ultimate-member' ),
            'noMembers'        => __( 'No members match these filters. Adjust filters before downloading.', 'userelements-member-export-for-ultimate-member' ),
            /* translators: %d: free export row limit */
            'exportRowLimit'   => sprintf( __( 'Free exports up to %d members. Narrow your filters or upgrade to Pro for unlimited exports.', 'userelements-member-export-for-ultimate-member' ), (int) UMEF_MAX_EXPORT_ROWS ),
            'noMatches'        => __( 'No fields match your search.', 'userelements-member-export-for-ultimate-member' ),
            'countFailed'      => __( 'Could not calculate user count.', 'userelements-member-export-for-ultimate-member' ),
            /* translators: 1: number of members, 2: the word "member" or "members" */
            'membersMatch'     => __( '%1$d %2$s match your filters', 'userelements-member-export-for-ultimate-member' ),
            'summaryAllRoles'  => __( 'All roles', 'userelements-member-export-for-ultimate-member' ),
            'summaryAllStatuses' => __( 'All statuses', 'userelements-member-export-for-ultimate-member' ),
            'summaryAnyTime'   => __( 'Any time', 'userelements-member-export-for-ultimate-member' ),
            'summaryCustomDates' => __( 'Custom dates', 'userelements-member-export-for-ultimate-member' ),
            'summaryNoColumns' => __( 'No columns selected', 'userelements-member-export-for-ultimate-member' ),
            'preparingDownload'=> __( 'Preparing download…', 'userelements-member-export-for-ultimate-member' ),
            /* translators: %s: formatted member count */
            'preparingCount'   => __( 'Preparing download for %s members…', 'userelements-member-export-for-ultimate-member' ),
            /* translators: %d: number of selected columns */
            'columnCountOne'   => __( '%d column', 'userelements-member-export-for-ultimate-member' ),
            /* translators: %d: number of selected columns */
            'columnCountMany'  => __( '%d columns', 'userelements-member-export-for-ultimate-member' ),
        ],
    ] );
}

/**
 * Allowed export column keys (core fields + cached meta keys).
 *
 * @return string[]
 */
function umef_get_exportable_column_keys() {
    static $keys = null;
    if ( $keys === null ) {
        $mapper = new UMEF_FieldMapper();
        $keys   = $mapper->get_exportable_columns();
    }
    return $keys;
}

/**
 * Sanitize a Y-m-d date string.
 *
 * @param string $date Raw date value.
 * @return string
 */
function umef_sanitize_date( $date ) {
    $date = sanitize_text_field( $date );
    return preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ? $date : '';
}

/**
 * Parse export configuration from request variables.
 *
 * @return array<string,mixed>
 */
function umef_parse_export_config() {
    // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended
    $src = array_merge( $_GET, $_POST );

    $raw_columns = isset( $src['columns'] ) && is_array( $src['columns'] )
        ? array_map( 'sanitize_text_field', $src['columns'] )
        : [];

    $allowed_columns = array_flip( umef_get_exportable_column_keys() );
    $columns         = [];
    foreach ( $raw_columns as $col ) {
        if ( isset( $allowed_columns[ $col ] ) ) {
            $columns[] = $col;
        }
    }

    $role       = sanitize_text_field( $src['role'] ?? '' );
    $status     = sanitize_key( $src['status'] ?? '' );
    $date_range = sanitize_text_field( $src['date_range'] ?? 'all' );
    $date_from  = umef_sanitize_date( $src['date_from'] ?? '' );
    $date_to    = umef_sanitize_date( $src['date_to'] ?? '' );

    if ( $role !== '' && ! array_key_exists( $role, wp_roles()->roles ) ) {
        $role = '';
    }

    // Align with Ultimate Member account_status meta values (and Pro export UI).
    $status_aliases = [
        'pending'   => 'awaiting_admin_review',
        'checkmail' => 'awaiting_email_confirmation',
    ];
    if ( isset( $status_aliases[ $status ] ) ) {
        $status = $status_aliases[ $status ];
    }

    $allowed_statuses = [
        'approved',
        'awaiting_admin_review',
        'awaiting_email_confirmation',
        'rejected',
        'inactive',
    ];
    if ( function_exists( 'UM' ) && UM() && method_exists( UM()->common(), 'users' ) && method_exists( UM()->common()->users(), 'statuses_list' ) ) {
        $um_statuses = UM()->common()->users()->statuses_list();
        if ( is_array( $um_statuses ) && $um_statuses !== [] ) {
            $allowed_statuses = array_map( 'strval', array_keys( $um_statuses ) );
        }
    }
    if ( $status !== '' && ! in_array( $status, $allowed_statuses, true ) ) {
        $status = '';
    }

    $allowed_ranges = [ 'all', 'last_7', 'last_30', 'last_90', 'custom' ];
    if ( ! in_array( $date_range, $allowed_ranges, true ) ) {
        $date_range = 'all';
    }

    if ( $date_range !== 'custom' ) {
        $date_from = '';
        $date_to   = '';
    }

    return [
        'role'       => $role,
        'status'     => $status,
        'date_range' => $date_range,
        'date_from'  => $date_from,
        'date_to'    => $date_to,
        'columns'    => $columns,
    ];
}

/**
 * Build WP_User_Query args for export filters.
 *
 * @param array<string,mixed> $config Parsed export config.
 * @return array<string,mixed>
 */
function umef_build_user_query_args( $config ) {
    $args = [ 'orderby' => 'registered', 'order' => 'DESC' ];
    if ( ! empty( $config['role'] ) )   $args['role'] = $config['role'];
    if ( ! empty( $config['status'] ) ) {
        $args['meta_query'][] = [ 'key' => 'account_status', 'value' => $config['status'], 'compare' => '=' ];
    }
    $dr  = $config['date_range'] ?? 'all';
    $now = current_time( 'timestamp' );
    if ( $dr === 'last_7' )  $args['date_query'] = [ [ 'after' => wp_date( 'Y-m-d', strtotime( '-7 days',  $now ) ) ] ];
    if ( $dr === 'last_30' ) $args['date_query'] = [ [ 'after' => wp_date( 'Y-m-d', strtotime( '-30 days', $now ) ) ] ];
    if ( $dr === 'last_90' ) $args['date_query'] = [ [ 'after' => wp_date( 'Y-m-d', strtotime( '-90 days', $now ) ) ] ];
    if ( $dr === 'custom' ) {
        $dq = [];
        if ( ! empty( $config['date_from'] ) ) $dq['after']  = $config['date_from'];
        if ( ! empty( $config['date_to'] ) )   $dq['before'] = $config['date_to'] . ' 23:59:59';
        if ( ! empty( $dq ) ) $args['date_query'] = [ $dq ];
    }
    return $args;
}

/**
 * Abort when the free export feature is unavailable.
 *
 * @param bool $json When true, respond with JSON error instead of wp_die.
 * @return void
 */
function umef_abort_if_unavailable( $json = false ) {
    if ( umef_is_export_available() ) {
        return;
    }
    $message = __( 'Export is unavailable.', 'userelements-member-export-for-ultimate-member' );
    if ( $json ) {
        wp_send_json_error( $message );
    }
    wp_die( esc_html( $message ) );
}

/**
 * Count users matching export filters.
 *
 * @param array<string,mixed> $config Parsed export config.
 * @return int
 */
function umef_count_export_users( $config ) {
    $args = umef_build_user_query_args( $config );
    $args['number']      = 1;
    $args['count_total'] = true;
    $q = new WP_User_Query( $args );
    return (int) $q->get_total();
}

/**
 * Handle direct CSV export action.
 *
 * @return void
 */
function umef_handle_export_csv() {
    umef_abort_if_unavailable();
    if ( ! current_user_can( 'manage_options' ) ) wp_die( esc_html__( 'Unauthorized', 'userelements-member-export-for-ultimate-member' ) );
    check_admin_referer( 'umef_export_csv' );
    $config  = umef_parse_export_config();
    $mapper  = new UMEF_FieldMapper();
    $columns = $config['columns'] ?: [];
    $headers = [];
    foreach ( $columns as $col ) $headers[ $col ] = $mapper->get_label( $col );

    if ( empty( $columns ) ) {
        wp_safe_redirect( add_query_arg(
            [
                'page'        => 'userelements-member-export-for-ultimate-member',
                'umef_notice' => 'error_no_columns',
            ],
            admin_url( 'admin.php' )
        ) );
        exit;
    }

    $match_count = umef_count_export_users( $config );
    if ( $match_count > (int) UMEF_MAX_EXPORT_ROWS ) {
        wp_safe_redirect( add_query_arg(
            [
                'page'        => 'userelements-member-export-for-ultimate-member',
                'umef_notice' => 'export_row_limit',
            ],
            admin_url( 'admin.php' )
        ) );
        exit;
    }

    // Free: local browser download only. Amazon S3 is Pro.
    umef_log_export_activity( [
        'type'   => 'download',
        'rows'   => (int) $match_count,
        'format' => 'csv',
        'status' => 'ok',
        'delivery' => [
            'download' => [ 'status' => 'ok', 'message' => '' ],
        ],
    ] );
    umef_stream_csv( $config, $columns, $headers );
    exit;
}

/**
 * Append a Free export activity entry (recent downloads).
 *
 * @param array<string, mixed> $entry
 * @return void
 */
function umef_log_export_activity( array $entry ) {
    $log = get_option( 'umef_export_activity_log', [] );
    if ( ! is_array( $log ) ) {
        $log = [];
    }
    $row = [
        'at'       => time(),
        'type'     => sanitize_key( (string) ( $entry['type'] ?? 'download' ) ),
        'rows'     => (int) ( $entry['rows'] ?? 0 ),
        'format'   => sanitize_key( (string) ( $entry['format'] ?? 'csv' ) ),
        'status'   => sanitize_key( (string) ( $entry['status'] ?? 'ok' ) ),
        'delivery' => is_array( $entry['delivery'] ?? null ) ? $entry['delivery'] : [],
        'user_id'  => get_current_user_id(),
    ];
    array_unshift( $log, $row );
    $log = array_slice( $log, 0, 30 );
    update_option( 'umef_export_activity_log', $log, false );
}

/**
 * @param int $limit
 * @return array<int, array<string, mixed>>
 */
function umef_get_export_activity_log( $limit = 12 ) {
    $log = get_option( 'umef_export_activity_log', [] );
    if ( ! is_array( $log ) ) {
        return [];
    }
    return array_slice( $log, 0, max( 1, (int) $limit ) );
}

/**
 * Prepare a writable directory for export artifacts.
 *
 * @return string
 */
function umef_get_storage_directory() {
    static $cached = null;
    if ( is_string( $cached ) ) {
        return $cached;
    }
    $upload = wp_upload_dir();
    $directory = trailingslashit( $upload['basedir'] ) . 'umef-export';
    if ( ! is_dir( $directory ) ) {
        wp_mkdir_p( $directory );
    }
    $index = trailingslashit( $directory ) . 'index.php';
    if ( ! file_exists( $index ) ) {
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
        file_put_contents( $index, "<?php\n// Silence is golden.\n" );
    }
    $htaccess = trailingslashit( $directory ) . '.htaccess';
    if ( ! file_exists( $htaccess ) ) {
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
        file_put_contents( $htaccess, "Deny from all\n" );
    }
    $cached = untrailingslashit( $directory );
    return $cached;
}

/**
 * @param string $file_path
 * @return bool
 */
function umef_is_file_in_storage_directory( $file_path ) {
    $file_path = wp_normalize_path( (string) $file_path );
    if ( $file_path === '' ) {
        return false;
    }
    $storage = wp_normalize_path( untrailingslashit( umef_get_storage_directory() ) );
    $real_file = wp_normalize_path( (string) realpath( $file_path ) );
    $real_storage = wp_normalize_path( (string) realpath( $storage ) );
    if ( $real_file === '' || $real_storage === '' ) {
        return false;
    }
    return strpos( $real_file, trailingslashit( $real_storage ) ) === 0;
}

/**
 * Token-based download for local or S3 artifacts.
 *
 * @return void
 */
function umef_handle_secure_download() {
    $token = isset( $_GET['token'] ) ? sanitize_text_field( wp_unslash( $_GET['token'] ) ) : '';
    if ( $token === '' ) {
        wp_die( esc_html__( 'Invalid token.', 'userelements-member-export-for-ultimate-member' ), '', 403 );
    }
    $payload = get_transient( 'umef_token_' . $token );
    if ( ! $payload ) {
        wp_die( esc_html__( 'Link expired or file not found.', 'userelements-member-export-for-ultimate-member' ), '', 404 );
    }
    if ( is_string( $payload ) ) {
        $payload = array(
            'provider'   => 'local',
            'local_path' => $payload,
        );
    }
    if ( ! is_array( $payload ) ) {
        wp_die( esc_html__( 'Link expired or file not found.', 'userelements-member-export-for-ultimate-member' ), '', 404 );
    }
    $provider_slug = isset( $payload['provider'] ) ? sanitize_key( (string) $payload['provider'] ) : 'local';
    if ( $provider_slug === 's3' ) {
        wp_die(
            esc_html__( 'Amazon S3 downloads require UM Export Pro. Please run the export again with local storage.', 'userelements-member-export-for-ultimate-member' ),
            '',
            403
        );
    }
    $file_path = isset( $payload['local_path'] ) ? (string) $payload['local_path'] : '';
    if ( $file_path === '' || ! file_exists( $file_path ) || ! umef_is_file_in_storage_directory( $file_path ) ) {
        wp_die( esc_html__( 'Link expired or file not found.', 'userelements-member-export-for-ultimate-member' ), '', 404 );
    }
    while ( ob_get_level() ) {
        ob_end_clean();
    }
    header( 'Content-Type: text/csv; charset=UTF-8' );
    header( 'Content-Disposition: attachment; filename="' . basename( $file_path ) . '"' );
    header( 'Content-Length: ' . filesize( $file_path ) );
    readfile( $file_path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile
    exit;
}

/**
 * @return void
 */
function umef_handle_save_storage() {
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( esc_html__( 'Unauthorized', 'userelements-member-export-for-ultimate-member' ) );
    }
    check_admin_referer( 'umef_save_storage' );
    // Free: always persist local provider. S3 is Pro-only.
    $input = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
    if ( ! is_array( $input ) ) {
        $input = [];
    }
    $input['provider'] = 'local';
    UMEF_Storage_Manager::save_settings( $input );
    wp_safe_redirect( add_query_arg(
        array(
            'page'        => 'umef-export-storage',
            'umef_notice' => 'storage_saved',
        ),
        admin_url( 'admin.php' )
    ) );
    exit;
}

/**
 * @return void
 */
function umef_handle_test_storage() {
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( esc_html__( 'Unauthorized', 'userelements-member-export-for-ultimate-member' ) );
    }
    check_admin_referer( 'umef_test_storage' );
    // Free has no remote provider to test.
    wp_safe_redirect( add_query_arg(
        array(
            'page'        => 'umef-export-storage',
            'umef_notice' => 'storage_s3_pro',
        ),
        admin_url( 'admin.php' )
    ) );
    exit;
}

/**
 * Handle preview AJAX request.
 *
 * @return void
 */
function umef_handle_ajax_preview() {
    umef_abort_if_unavailable( true );
    if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error( __( 'Unauthorized', 'userelements-member-export-for-ultimate-member' ) );
    check_ajax_referer( 'umef_ajax_nonce', 'nonce' );
    $config  = umef_parse_export_config();
    $columns = $config['columns'] ?: [];
    if ( empty( $columns ) ) {
        wp_send_json_error( __( 'Please select at least one column before exporting.', 'userelements-member-export-for-ultimate-member' ) );
    }
    $mapper  = new UMEF_FieldMapper();
    $args    = umef_build_user_query_args( $config );
    $args['number'] = 25;
    $args['offset'] = 0;
    $users = get_users( $args );
    $rows  = [];
    foreach ( $users as $user ) {
        $row = $mapper->map( $user->ID, $columns );
        $filtered = [];
        foreach ( $columns as $col ) $filtered[ $col ] = $row[ $col ] ?? '';
        $rows[] = $filtered;
    }
    $headers = [];
    foreach ( $columns as $col ) $headers[ $col ] = $mapper->get_label( $col );
    wp_send_json_success( [ 'headers' => $headers, 'rows' => $rows ] );
}

/**
 * Handle AJAX request for total matched users.
 *
 * @return void
 */
function umef_handle_ajax_user_count() {
    umef_abort_if_unavailable( true );
    if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error( __( 'Unauthorized', 'userelements-member-export-for-ultimate-member' ) );
    check_ajax_referer( 'umef_ajax_nonce', 'nonce' );
    $config = umef_parse_export_config();
    $args   = umef_build_user_query_args( $config );
    $args['number']      = 1;
    $args['count_total'] = true;
    $q = new WP_User_Query( $args );
    wp_send_json_success( [ 'count' => $q->get_total() ] );
}

/**
 * Suggested first-run presets for Free.
 *
 * @param string $key all_members|approved_members
 * @return array{name:string,config:array<string,mixed>}|null
 */
function umef_get_suggested_preset( $key ) {
    $key = sanitize_key( (string) $key );
    $core = [ 'id', 'user_login', 'user_email', 'first_name', 'last_name', 'role', 'account_status', 'user_registered' ];
    $exportable = umef_get_exportable_column_keys();
    $columns = array_values( array_intersect( $core, $exportable ) );
    if ( empty( $columns ) ) {
        $columns = [ 'id', 'user_login', 'user_email' ];
    }

    $base = [
        'role'       => '',
        'status'     => '',
        'date_range' => 'all',
        'date_from'  => '',
        'date_to'    => '',
        'columns'    => $columns,
    ];

    if ( $key === 'all_members' ) {
        return [
            'name'   => __( 'All members', 'userelements-member-export-for-ultimate-member' ),
            'config' => $base,
        ];
    }

    if ( $key === 'approved_members' ) {
        return [
            'name'   => __( 'Approved members', 'userelements-member-export-for-ultimate-member' ),
            'config' => array_merge( $base, [ 'status' => 'approved' ] ),
        ];
    }

    return null;
}

/**
 * Apply a suggested preset and redirect to load it.
 *
 * @return void
 */
function umef_handle_apply_suggested() {
    umef_abort_if_unavailable();
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( esc_html__( 'Unauthorized', 'userelements-member-export-for-ultimate-member' ) );
    }
    check_admin_referer( 'umef_apply_suggested' );
    $key = isset( $_POST['suggested_key'] ) ? sanitize_key( wp_unslash( $_POST['suggested_key'] ) ) : '';
    $suggested = umef_get_suggested_preset( $key );
    if ( ! is_array( $suggested ) ) {
        wp_safe_redirect( admin_url( 'admin.php?page=userelements-member-export-for-ultimate-member' ) );
        exit;
    }

    $presets = (array) get_option( 'umef_templates', [] );
    $name = (string) $suggested['name'];
    $base = $name;
    $index = 2;
    while ( isset( $presets[ $name ] ) ) {
        $name = $base . ' (' . $index . ')';
        $index++;
    }

    if ( ! umef_can_save_preset( $name ) ) {
        wp_safe_redirect( add_query_arg(
            [
                'page'        => 'userelements-member-export-for-ultimate-member',
                'umef_notice' => 'preset_limit',
            ],
            admin_url( 'admin.php' )
        ) );
        exit;
    }

    $presets[ $name ] = [
        'name'   => $name,
        'config' => $suggested['config'],
        'saved'  => current_time( 'mysql' ),
    ];
    update_option( 'umef_templates', $presets, false );

    wp_safe_redirect( add_query_arg(
        [
            'page'        => 'userelements-member-export-for-ultimate-member',
            'template'    => $name,
            'umef_notice' => 'preset_saved',
        ],
        admin_url( 'admin.php' )
    ) );
    exit;
}

/**
 * Handle AJAX request to save export preset.
 *
 * @return void
 */
function umef_handle_ajax_save_preset() {
    umef_abort_if_unavailable( true );
    if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error( __( 'Unauthorized', 'userelements-member-export-for-ultimate-member' ) );
    check_ajax_referer( 'umef_ajax_nonce', 'nonce' );
    $name = sanitize_text_field( wp_unslash( $_POST['preset_name'] ?? '' ) );
    if ( $name === '' ) wp_send_json_error( __( 'Preset name is required.', 'userelements-member-export-for-ultimate-member' ) );

    $config = umef_parse_export_config();
    if ( empty( $config['columns'] ) ) {
        wp_send_json_error( __( 'Please select at least one column before saving a preset.', 'userelements-member-export-for-ultimate-member' ) );
    }

    $presets   = (array) get_option( 'umef_templates', [] );
    $overwrite = ! empty( $_POST['overwrite'] );
    if ( isset( $presets[ $name ] ) && ! $overwrite ) {
        wp_send_json_error( __( 'A preset with this name already exists.', 'userelements-member-export-for-ultimate-member' ) );
    }

    if ( ! isset( $presets[ $name ] ) && ! umef_can_save_preset( $name ) ) {
        wp_send_json_error( [
            'message'     => sprintf(
                /* translators: %d: maximum number of free presets */
                __( 'Free saves up to %d presets. Delete one or upgrade to Pro for unlimited presets.', 'userelements-member-export-for-ultimate-member' ),
                (int) UMEF_MAX_PRESETS
            ),
            'upgrade_url' => UMEF_UPGRADE_URL,
            'code'        => 'preset_limit',
        ] );
    }

    $presets[ $name ] = [ 'name' => $name, 'config' => $config, 'saved' => current_time( 'mysql' ) ];
    update_option( 'umef_templates', $presets, false );
    /* translators: %s: Preset name */
    wp_send_json_success( [ 'presets' => array_keys( $presets ), 'message' => sprintf( __( 'Preset "%s" saved.', 'userelements-member-export-for-ultimate-member' ), esc_html( $name ) ) ] );
}

/**
 * Handle AJAX request to delete export preset.
 *
 * @return void
 */
function umef_handle_ajax_delete_preset() {
    umef_abort_if_unavailable( true );
    if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error( __( 'Unauthorized', 'userelements-member-export-for-ultimate-member' ) );
    check_ajax_referer( 'umef_ajax_nonce', 'nonce' );
    $name    = sanitize_text_field( wp_unslash( $_POST['preset_name'] ?? '' ) );
    $presets = (array) get_option( 'umef_templates', [] );
    unset( $presets[ $name ] );
    update_option( 'umef_templates', $presets, false );
    /* translators: %s: Preset name */
    wp_send_json_success( [ 'presets' => array_keys( $presets ), 'message' => sprintf( __( 'Preset "%s" deleted.', 'userelements-member-export-for-ultimate-member' ), esc_html( $name ) ) ] );
}

/**
 * Handle AJAX request to clear cached meta keys.
 *
 * @return void
 */
function umef_handle_ajax_clear_cache() {
    umef_abort_if_unavailable( true );
    if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error( __( 'Unauthorized', 'userelements-member-export-for-ultimate-member' ) );
    check_ajax_referer( 'umef_ajax_nonce', 'nonce' );
    UMEF_FieldMapper::clear_meta_keys_cache();
    wp_send_json_success( [ 'message' => __( 'Field cache cleared.', 'userelements-member-export-for-ultimate-member' ) ] );
}

/**
 * Import storage directory under uploads.
 *
 * @return string
 */
function umef_import_get_storage_subdirectory() {
    $upload = wp_upload_dir();
    $directory = trailingslashit( $upload['basedir'] ) . 'umef-import';
    if ( ! file_exists( $directory ) ) {
        wp_mkdir_p( $directory );
        file_put_contents( trailingslashit( $directory ) . 'index.php', "<?php\n// Silence is golden.\n" );
        file_put_contents( trailingslashit( $directory ) . '.htaccess', "Deny from all\n" );
    }
    return $directory;
}

/**
 * @param string $session_id
 * @return string
 */
function umef_import_session_transient_key( $session_id ) {
    return 'umef_import_session_' . sanitize_key( (string) $session_id );
}

/**
 * @param string $session_id
 * @return array<string, mixed>|null
 */
function umef_import_get_session( $session_id ) {
    $session_id = sanitize_key( (string) $session_id );
    if ( $session_id === '' ) {
        return null;
    }
    $session = get_transient( umef_import_session_transient_key( $session_id ) );
    if ( ! is_array( $session ) ) {
        return null;
    }
    if ( (int) ( $session['user_id'] ?? 0 ) !== get_current_user_id() ) {
        return null;
    }
    return $session;
}

/**
 * @param string               $session_id
 * @param array<string, mixed> $session
 */
function umef_import_save_session( $session_id, array $session ) {
    $session_id = sanitize_key( (string) $session_id );
    if ( $session_id === '' ) {
        return;
    }
    $session['user_id'] = get_current_user_id();
    set_transient( umef_import_session_transient_key( $session_id ), $session, 2 * HOUR_IN_SECONDS );
}

/**
 * @param string $file_path
 * @return bool
 */
function umef_import_is_file_in_storage( $file_path ) {
    $file_path = wp_normalize_path( (string) $file_path );
    $storage   = wp_normalize_path( untrailingslashit( umef_import_get_storage_subdirectory() ) );
    if ( $file_path === '' || $storage === '' ) {
        return false;
    }
    $real_file    = wp_normalize_path( (string) realpath( $file_path ) );
    $real_storage = wp_normalize_path( (string) realpath( $storage ) );
    if ( $real_file === '' || $real_storage === '' ) {
        return false;
    }
    return strpos( $real_file, trailingslashit( $real_storage ) ) === 0;
}

/**
 * @param string               $match_key
 * @param array<string,string> $column_map
 * @return bool
 */
function umef_import_validate_match_column_mapped( $match_key, array $column_map ) {
    $values = array_values( array_filter( $column_map ) );
    if ( $match_key === 'user_login' ) {
        return in_array( 'user_login', $values, true );
    }
    return in_array( 'user_email', $values, true ) || in_array( 'email', $values, true );
}

/**
 * @param array<string,string> $column_map
 * @return array<string,string>
 */
function umef_import_sanitize_column_map( array $column_map ) {
    $mapper  = new UMEF_FieldMapper();
    $allowed = array_flip( $mapper->get_importable_columns() );

    $sanitized = [];
    foreach ( $column_map as $header => $field ) {
        $header = UMEF_UserImporter::normalize_header_static( (string) $header );
        if ( $header === '' ) {
            continue;
        }
        $field = trim( (string) $field );
        $field = preg_replace( '/[^a-zA-Z0-9_\-]/', '', $field );
        if ( $field === '' ) {
            $sanitized[ $header ] = '';
            continue;
        }
        if ( isset( $allowed[ $field ] ) ) {
            $sanitized[ $header ] = $field;
        }
    }

    return $sanitized;
}

/**
 * @param string $notice
 * @param string $session_id
 * @param int    $step
 */
function umef_import_redirect( $notice = '', $session_id = '', $step = 1 ) {
    $args = [
        'page' => 'userelements-member-import',
        'step' => max( 1, (int) $step ),
    ];
    $session_id = sanitize_key( (string) $session_id );
    if ( $session_id !== '' ) {
        $args['session'] = $session_id;
    }
    if ( $notice !== '' ) {
        $args['umef_import_notice'] = sanitize_key( $notice );
    }
    wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php' ) ) );
    exit;
}

/**
 * Handle CSV upload for import.
 *
 * @return void
 */
function umef_handle_import_upload() {
    umef_abort_if_unavailable();
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( esc_html__( 'Unauthorized', 'userelements-member-export-for-ultimate-member' ), '', 403 );
    }
    check_admin_referer( 'umef_import_upload', 'umef_import_nonce' );

    if ( empty( $_FILES['import_csv_file']['tmp_name'] ) ) {
        umef_import_redirect( 'invalid_file' );
    }

    $original_name = sanitize_file_name( wp_unslash( (string) $_FILES['import_csv_file']['name'] ) );
    $extension     = strtolower( pathinfo( $original_name, PATHINFO_EXTENSION ) );
    if ( $extension !== 'csv' ) {
        umef_import_redirect( 'invalid_file' );
    }

    $import_dir  = umef_import_get_storage_subdirectory();
    $stored_name = 'import-' . gmdate( 'Ymd-His' ) . '-' . wp_generate_password( 8, false ) . '.csv';
    $dest_path   = trailingslashit( $import_dir ) . $stored_name;

    if ( ! is_uploaded_file( $_FILES['import_csv_file']['tmp_name'] ) || ! move_uploaded_file( $_FILES['import_csv_file']['tmp_name'], $dest_path ) ) {
        umef_import_redirect( 'upload_failed' );
    }

    $preview = UMEF_UserImporter::read_csv_preview( $dest_path );
    if ( is_wp_error( $preview ) ) {
        @unlink( $dest_path );
        umef_import_redirect( 'invalid_file' );
    }

    $session_id = wp_generate_password( 16, false, false );
    $total_rows = (int) $preview['total_rows'];

    if ( $total_rows > UMEF_UserImporter::MAX_ROWS ) {
        $session = [
            'id'         => $session_id,
            'total_rows' => $total_rows,
            'file_name'  => $original_name,
        ];
        umef_import_save_session( $session_id, $session );
        @unlink( $dest_path );
        umef_import_redirect( 'too_many_rows', $session_id, 1 );
    }

    $mode = isset( $_POST['import_mode'] ) ? sanitize_key( wp_unslash( $_POST['import_mode'] ) ) : 'upsert';
    if ( ! in_array( $mode, [ 'create', 'upsert' ], true ) ) {
        $mode = 'upsert';
    }

    $match_key = isset( $_POST['import_match_key'] ) ? sanitize_key( wp_unslash( $_POST['import_match_key'] ) ) : 'user_email';
    if ( ! in_array( $match_key, [ 'user_email', 'user_login' ], true ) ) {
        $match_key = 'user_email';
    }

    $session = [
        'id'            => $session_id,
        'file_path'     => $dest_path,
        'file_name'     => $original_name,
        'headers'       => $preview['headers'],
        'raw_headers'   => $preview['raw_headers'],
        'sample_values' => $preview['sample_values'],
        'total_rows'    => $total_rows,
        'mode'          => $mode,
        'match_key'     => $match_key,
        'column_map'    => UMEF_UserImporter::auto_map_columns( $preview['headers'] ),
        'import_options'=> [],
    ];

    umef_import_save_session( $session_id, $session );
    umef_import_redirect( '', $session_id, 2 );
}

/**
 * Handle column mapping step.
 *
 * @return void
 */
function umef_handle_import_mapping() {
    umef_abort_if_unavailable();
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( esc_html__( 'Unauthorized', 'userelements-member-export-for-ultimate-member' ), '', 403 );
    }
    check_admin_referer( 'umef_import_mapping', 'umef_import_nonce' );

    $session_id = isset( $_POST['session_id'] ) ? sanitize_key( wp_unslash( $_POST['session_id'] ) ) : '';
    $session    = umef_import_get_session( $session_id );
    if ( ! is_array( $session ) ) {
        umef_import_redirect( 'invalid_file' );
    }

    $raw_map    = isset( $_POST['column_map'] ) && is_array( $_POST['column_map'] ) ? wp_unslash( $_POST['column_map'] ) : [];
    $column_map = umef_import_sanitize_column_map( $raw_map );

    if ( empty( array_filter( $column_map ) ) ) {
        umef_import_redirect( 'mapping_required', $session_id, 2 );
    }

    $match_key = (string) ( $session['match_key'] ?? 'user_email' );
    if ( ! umef_import_validate_match_column_mapped( $match_key, $column_map ) ) {
        umef_import_redirect( 'match_key_required', $session_id, 2 );
    }

    $session['column_map'] = $column_map;
    umef_import_save_session( $session_id, $session );
    umef_import_redirect( '', $session_id, 3 );
}

/**
 * Handle sync import run.
 *
 * @return void
 */
function umef_handle_import_run() {
    umef_abort_if_unavailable();
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( esc_html__( 'Unauthorized', 'userelements-member-export-for-ultimate-member' ), '', 403 );
    }
    check_admin_referer( 'umef_import_run', 'umef_import_nonce' );

    $session_id = isset( $_POST['session_id'] ) ? sanitize_key( wp_unslash( $_POST['session_id'] ) ) : '';
    $session    = umef_import_get_session( $session_id );
    if ( ! is_array( $session ) ) {
        umef_import_redirect( 'invalid_file' );
    }

    $file_path = (string) ( $session['file_path'] ?? '' );
    if ( $file_path === '' || ! umef_import_is_file_in_storage( $file_path ) ) {
        umef_import_redirect( 'invalid_file', $session_id, 1 );
    }

    $skip_blank = ! empty( $_POST['skip_blank_updates'] );
    $session['import_options'] = [ 'skip_blank_updates' => $skip_blank ];

    $config = [
        'mode'               => (string) ( $session['mode'] ?? 'upsert' ),
        'match_key'          => (string) ( $session['match_key'] ?? 'user_email' ),
        'column_map'         => is_array( $session['column_map'] ?? null ) ? $session['column_map'] : [],
        'skip_blank_updates' => $skip_blank,
    ];

    $importer = new UMEF_UserImporter( $config, false );
    $result   = $importer->import_file( $file_path, [ 'max_rows' => UMEF_UserImporter::MAX_ROWS ] );

    $session['last_result'] = $result;
    umef_import_save_session( $session_id, $session );
    umef_import_redirect( 'complete', $session_id, 3 );
}

/**
 * AJAX dry-run preview for Free import.
 *
 * @return void
 */
function umef_handle_ajax_import_preview() {
    umef_abort_if_unavailable( true );
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_send_json_error( __( 'Unauthorized', 'userelements-member-export-for-ultimate-member' ) );
    }
    check_ajax_referer( 'umef_import_ajax', 'nonce' );

    $session_id = isset( $_POST['session_id'] ) ? sanitize_key( wp_unslash( $_POST['session_id'] ) ) : '';
    $session    = umef_import_get_session( $session_id );
    if ( ! is_array( $session ) ) {
        wp_send_json_error( __( 'Import session expired. Please upload again.', 'userelements-member-export-for-ultimate-member' ) );
    }

    $file_path = (string) ( $session['file_path'] ?? '' );
    if ( $file_path === '' || ! umef_import_is_file_in_storage( $file_path ) ) {
        wp_send_json_error( __( 'Import file not found.', 'userelements-member-export-for-ultimate-member' ) );
    }

    $options = is_array( $session['import_options'] ?? null ) ? $session['import_options'] : [];
    $config  = [
        'mode'               => (string) ( $session['mode'] ?? 'upsert' ),
        'match_key'          => (string) ( $session['match_key'] ?? 'user_email' ),
        'column_map'         => is_array( $session['column_map'] ?? null ) ? $session['column_map'] : [],
        'skip_blank_updates' => ! isset( $options['skip_blank_updates'] ) || ! empty( $options['skip_blank_updates'] ),
    ];

    $importer = new UMEF_UserImporter( $config, true );
    $result   = $importer->import_file( $file_path, [ 'max_rows' => 25 ] );

    $html  = '<div class="umef-import-results-summary">';
    $html .= '<div class="umef-import-stat"><strong>' . esc_html( (string) ( $result['created'] ?? 0 ) ) . '</strong>' . esc_html__( 'Would create', 'userelements-member-export-for-ultimate-member' ) . '</div>';
    $html .= '<div class="umef-import-stat"><strong>' . esc_html( (string) ( $result['updated'] ?? 0 ) ) . '</strong>' . esc_html__( 'Would update', 'userelements-member-export-for-ultimate-member' ) . '</div>';
    $html .= '<div class="umef-import-stat"><strong>' . esc_html( (string) ( $result['skipped'] ?? 0 ) ) . '</strong>' . esc_html__( 'Would skip / errors', 'userelements-member-export-for-ultimate-member' ) . '</div>';
    $html .= '</div>';

    if ( ! empty( $result['log'] ) && is_array( $result['log'] ) ) {
        $html .= '<ul class="umef-import-log-list">';
        foreach ( array_slice( $result['log'], 0, 25 ) as $entry ) {
            $html .= '<li>' . esc_html( sprintf(
                __( 'Row %1$d [%2$s]: %3$s', 'userelements-member-export-for-ultimate-member' ),
                (int) ( $entry['row'] ?? 0 ),
                (string) ( $entry['action'] ?? '' ),
                (string) ( $entry['message'] ?? '' )
            ) ) . '</li>';
        }
        $html .= '</ul>';
    }

    if ( ! empty( $result['errors'] ) && is_array( $result['errors'] ) ) {
        $html .= '<ul class="umef-import-error-list">';
        foreach ( array_slice( $result['errors'], 0, 25 ) as $error ) {
            $html .= '<li>' . esc_html( sprintf(
                __( 'Row %1$d: %2$s', 'userelements-member-export-for-ultimate-member' ),
                (int) ( $error['row'] ?? 0 ),
                (string) ( $error['message'] ?? '' )
            ) ) . '</li>';
        }
        $html .= '</ul>';
    }

    wp_send_json_success( [ 'html' => $html ] );
}

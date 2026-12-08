<?php

// define()s run at the point execution reaches them, unlike function
// declarations (which are hoisted and available throughout the file
// regardless of position). This constant is used by the dispatch switch
// below, which runs BEFORE the helper-functions section further down the
// file where it used to live - so it must be defined here, before
// anything that could reference it, not further down.
define('WPCAC_BACKUP_JOB_OPTION', 'wpcac_backup_job');

// Consecutive zero-progress files-phase steps tolerated before a batched
// backup job is aborted as stalled - see _WPCAC_backup_stall_check().
define('WPCAC_BACKUP_STALL_CEILING', 5);

// WPCAC_TESTING lets the test suite load this file's pure helper functions
// (defined below) without running the request-handling code above them,
// which reads $_POST and calls exit(). Never defined outside tests.
if ( ! defined( 'WPCAC_TESTING' ) ) :

$plugin_version = '2.3.8';

// Check the API Key
if ( ! get_option( 'wpcac_api_key' ) ) {

    echo json_encode( 'blank-api-key' );
    exit;

} elseif ( ! isset( $_POST['wpcac_api_key'] ) || ! hash_equals( (string) get_option( 'wpcac_api_key' ), (string) urldecode( $_POST['wpcac_api_key'] ) ) || ! isset( $_POST['actions'] ) ) {

    echo json_encode( 'bad-api-key' );
    exit;

} else {
    
    // Check for time-limited IP verification bypass
    $skip_ip_verification = false;
    if (defined('WPCAC_SKIP_IP_VERIFICATION') && is_numeric(WPCAC_SKIP_IP_VERIFICATION)) {
        if (WPCAC_SKIP_IP_VERIFICATION > time()) {
            $skip_ip_verification = true;
            
            // Warn if expiring soon (< 10 minutes)
            if (WPCAC_SKIP_IP_VERIFICATION - time() < 600 && defined('WP_DEBUG') && WP_DEBUG) {
                error_log('WPCAC: IP verification bypass expires in ' . 
                         round((WPCAC_SKIP_IP_VERIFICATION - time()) / 60) . ' minutes');
            }
        } else {
            // Log expired attempts for security awareness
            if (defined('WP_DEBUG') && WP_DEBUG) {
                error_log('WPCAC: Expired IP verification bypass attempted (expired ' . 
                         round((time() - WPCAC_SKIP_IP_VERIFICATION) / 60) . ' minutes ago)');
            }
        }
    }

    // wpcac_verify (HMAC of the full request payload) is always required —
    // WPCAC_SKIP_IP_VERIFICATION only skips the outbound call to
    // wpcommandcontrol.com below, it must never skip this check.
    if ( ! isset( $_POST['wpcac_verify'] ) ) {
        echo json_encode( 'bad-hash' );
        exit;
    }

    $verify = $_POST['wpcac_verify'];
    unset( $_POST['wpcac_verify'] );

    $hash = _WPCAC_generate_hashes( $_POST );

    if ( ! _WPCAC_hash_matches( $hash, $verify ) ) {
        echo json_encode( 'bad-verify-key' );
        exit;
    }

    if ( ! $skip_ip_verification ) {

        $all_ips = array();
        if (!empty($_SERVER['REMOTE_ADDR'])) {
            $all_ips[] = $_SERVER['REMOTE_ADDR'];
        }
        $proxy_headers = array(
            'HTTP_CF_CONNECTING_IP',     // Cloudflare original IP
            'HTTP_X_FORWARDED_FOR',      // Standard proxy chain
            'HTTP_X_REAL_IP',            // Nginx proxy
            'HTTP_CLIENT_IP'             // Some proxies
        );
        foreach ($proxy_headers as $header) {
            if (!empty($_SERVER[$header])) {
                $header_ips = array_map('trim', explode(',', $_SERVER[$header]));
                foreach ($header_ips as $ip) {
                    if (filter_var($ip, FILTER_VALIDATE_IP) && !in_array($ip, $all_ips)) {
                        $all_ips[] = $ip;
                    }
                }
            }
        }
        $req_ip = implode(',', $all_ips);

        $response = wp_remote_post( 'https://wpcommandcontrol.com/client/api/verify_request', [
            'method'      => 'POST',
            'timeout'     => 45,
            'httpversion' => '1.0',
            'blocking'    => true,
            'body'        => [
                'action' => 'verify_ips',
                'verify' => $verify,
                'req_ip' => $req_ip,
            ],
        ]);

        if ( is_wp_error( $response ) ) {
            echo json_encode( 'invalid-request' );
            exit;
        } else {
            if($response['body'] != 'success'){
                echo json_encode( 'invalid-request' );
                exit;
            };
        };

    }

    /*
    if ( (int) $_POST['timestamp'] > time() + 360 || (int) $_POST['timestamp'] < time() - 360 ) {
        echo json_encode( 'bad-timstamp' );
        exit;
    }
    */

};

$actions = explode( ',', sanitize_text_field( $_POST['actions'] ) );
$actions = array_flip( $actions );

// Disable error_reporting so they don't break the json request
if ( ! defined( 'WP_DEBUG' ) || ! WP_DEBUG )
    error_reporting( 0 );

// Log in as admin
$admins = get_users('role=administrator');

foreach($admins as $admin){
    wp_set_current_user( $admin->ID );
};

// Every action below is an administrative operation and none of them check
// capabilities individually — they rely on this single gate. It exists as a
// safety net for the case above silently doing nothing (e.g. a site with no
// administrator-role users), which would otherwise leave the dispatcher
// running with whatever the ambient current user is instead of failing loudly.
if ( ! current_user_can( 'manage_options' ) ) {
    echo json_encode( 'insufficient-permissions' );
    exit;
}

// get_backup_archive streams the finished batched-backup-job zip
// (wpcommand-plugin#5) as a raw response body, not JSON - staying on the
// same HMAC-authenticated request-response flow as every other action
// rather than the legacy do_backup/get_backup pattern of a plain URL with a
// secret query key. That means it can't be bundled into the normal
// multi-action JSON accumulation loop below: it must be requested alone and
// short-circuits the response entirely.
if ( isset( $actions['get_backup_archive'] ) ) {
    $archive_filepath = _WPCAC_backup_job_completed_archive();

    if ( $archive_filepath === null ) {
        echo json_encode( array( 'get_backup_archive' => array( 'status' => 'not_found' ) ) );
        exit;
    }

    header( 'Content-Type: application/zip' );
    header( 'Content-Length: ' . filesize( $archive_filepath ) );
    header( 'Content-Disposition: attachment; filename="backup.zip"' );
    readfile( $archive_filepath );
    exit;
}

foreach( $actions as $action => $value ) {

    // TODO Instead should just fire actions which we hook into.
    // TODO should namespace api methods?
    switch( $action ) {

    case 'get_plugin_version' :
        $actions[$action] = $plugin_version;
        break;

    /*
    case 'get_filesystem_method' :
        $actions[$action] = get_filesystem_method();
        break;
    */
    case 'get_supported_filesystem_methods' :
        $actions[$action] = array();
        if ( extension_loaded( 'ftp' ) || extension_loaded( 'sockets' ) || function_exists( 'fsockopen' ) )
            $actions[$action][] = 'ftp';
        if ( extension_loaded( 'ftp' ) )
            $actions[$action][] = 'ftps';
        if ( extension_loaded( 'ssh2' ) && function_exists( 'stream_get_contents' ) )
            $actions[$action][] = 'ssh';
        break;

    case 'get_wp_version' :
        global $wp_version;
        $actions[$action] = get_bloginfo('version');
        break;

    case 'upgrade_core' :
        $actions[$action] = _wpcac_upgrade_core();
        break;

    case 'get_plugins' :
        $actions[$action] = _wpcac_supports_plugin_upgrade() ? _wpcac_get_plugins() : 'not-implemented';
        break;

    case 'upgrade_plugin' :
        $actions[$action] = _wpcac_upgrade_plugin( (string) sanitize_text_field( $_POST['plugin'] ) );
        break;

    case 'activate_plugin' :
        $actions[$action] = _wpcac_activate_plugin( (string) sanitize_text_field( $_POST['plugin'] ) );
        break;

    case 'deactivate_plugin' :
        $actions[$action] = _wpcac_deactivate_plugin( (string) sanitize_text_field( $_POST['plugin'] ) );
        break;

    case 'install_plugin' :
        $api_args = array(
            'version'      => sanitize_text_field( (string) sanitize_text_field( $_POST['version'] ) ),
        );
        $actions[$action] = _wpcac_install_plugin( (string) sanitize_text_field( $_POST['plugin'] ), $api_args );
        break;

    case 'uninstall_plugin' :
        $actions[$action] = _wpcac_uninstall_plugin( (string) sanitize_text_field( $_POST['plugin'] ) );
        break;

    case 'get_themes' :
        $actions[$action] = _wpcac_supports_theme_upgrade() ? _wpcac_get_themes() : 'not-implemented';
        break;

    case 'upgrade_theme' :
        $actions[$action] = _wpcac_upgrade_theme( (string) sanitize_text_field( $_POST['theme'] ) );
        break;

    case 'get_files' :
        // path_prefix/cursor deliberately do NOT use sanitize_text_field()
        // here: real WordPress's sanitize_text_field() strips %[a-f0-9]{2}
        // sequences, which are legal bytes in real directory/file names
        // (e.g. some vendor package directories) - that would silently
        // mangle a legitimate path or a resumption cursor into one that
        // can never match a file during the walk. The actual security
        // boundary for these values is _WPCAC_resolve_within_abspath()'s
        // realpath() containment check downstream in _WPCAC_walk_files();
        // here we only need to strip null bytes/control characters.
        $path_prefix = isset($_POST['path_prefix']) ? _WPCAC_sanitize_path_param($_POST['path_prefix']) : '';
        $cursor = isset($_POST['cursor']) && $_POST['cursor'] !== '' ? _WPCAC_sanitize_path_param($_POST['cursor']) : null;
        $limit = isset($_POST['limit']) ? max(1, min(2000, (int) $_POST['limit'])) : 500;
        $actions[$action] = _wpcac_get_files($path_prefix, $cursor, $limit);
        break;

    case 'flush_rewrite' :
        $actions[$action] = _wpcac_flush_rewrite_rules();
        break;

    case 'get_php_file' :
        $actions[$action] = _wpcac_get_php_file(sanitize_text_field( $_POST['file'] ) );
        break;

    case 'do_backup' :
    case 'do_sql_backup' :
    case 'delete_backup' :
    case 'supports_backups' :
    case 'get_backup' :
        $actions[$action] = _wpcac_backups_api_call( $action );
        break;

    case 'start_backup_job' :
        // Starting a new job must not orphan the previous one's partial
        // archive: an abandoned job's zip can already contain database.sql
        // (password hashes, PII) and would otherwise sit in the temp dir
        // forever, since only _WPCAC_backup_step()'s own error paths ever
        // called _WPCAC_backup_discard_archive().
        $prior_job = _WPCAC_backup_job_load();
        if ( $prior_job !== null && !empty( $prior_job['archive_filepath'] ) ) {
            _WPCAC_backup_discard_archive( $prior_job['archive_filepath'] );
        }
        _WPCAC_backup_job_clear();
        $actions[$action] = array('status' => 'started');
        break;

    case 'do_backup_step' :
        $batch_size = isset($_POST['file_batch_size']) ? max(1, min(2000, (int) $_POST['file_batch_size'])) : 200;
        $actions[$action] = _WPCAC_backup_step($batch_size);
        break;

    case 'delete_backup_archive' :
        $actions[$action] = _WPCAC_backup_delete_archive();
        break;

    case 'get_site_info' :
        $actions[$action] = _WPCAC_get_enhanced_site_info();
        break;

    case 'get_content_size' :
        $actions[$action] = _WPCAC_get_content_size();
        break;

    case 'get_option_value' :
        $actions[$action] = array(
            sanitize_text_field( $_POST['option_name']) => get_option((string) sanitize_text_field( $_POST['option_name'] ))
        );
        break;

    case 'set_option_value' :
        $actions[$action] = _wpcac_set_option(
            sanitize_text_field($_POST['option_name']),
            sanitize_text_field($_POST['option_value'])
        );
        break;

    case 'get_core_autoupdate_status' :
        $actions[$action] = _WPCAC_get_core_autoupdate_status();
        break;

    case 'set_core_autoupdate_minor' :
        $enabled = isset($_POST['enabled']) ? (bool) sanitize_text_field($_POST['enabled']) : false;
        $use_confirmation = isset($_POST['use_confirmation']) ? (bool) sanitize_text_field($_POST['use_confirmation']) : true;
        
        if ($use_confirmation) {
            $actions[$action] = _WPCAC_set_core_autoupdate_minor_with_confirmation($enabled, $_POST);
        } else {
            $actions[$action] = _WPCAC_set_core_autoupdate_minor($enabled);
        }
        break;

    case 'set_core_autoupdate_major' :
        $enabled = isset($_POST['enabled']) ? (bool) sanitize_text_field($_POST['enabled']) : false;
        $use_confirmation = isset($_POST['use_confirmation']) ? (bool) sanitize_text_field($_POST['use_confirmation']) : true;
        
        if ($use_confirmation) {
            $actions[$action] = _WPCAC_set_core_autoupdate_major_with_confirmation($enabled, $_POST);
        } else {
            $actions[$action] = _WPCAC_set_core_autoupdate_major($enabled);
        }
        break;

    case 'set_theme_autoupdate' :
        $enabled = isset($_POST['enabled']) ? (bool) sanitize_text_field($_POST['enabled']) : false;
        $use_confirmation = isset($_POST['use_confirmation']) ? (bool) sanitize_text_field($_POST['use_confirmation']) : true;
        
        if ($use_confirmation) {
            $actions[$action] = _WPCAC_set_theme_autoupdate_with_confirmation($enabled, $_POST);
        } else {
            $actions[$action] = _WPCAC_set_theme_autoupdate($enabled);
        }
        break;

    case 'set_plugin_autoupdate' :
        $plugin_slug = isset($_POST['plugin_slug']) ? sanitize_text_field($_POST['plugin_slug']) : '';
        $enabled = isset($_POST['enabled']) ? (bool) sanitize_text_field($_POST['enabled']) : false;
        $use_confirmation = isset($_POST['use_confirmation']) ? (bool) sanitize_text_field($_POST['use_confirmation']) : true;
        
        if ($use_confirmation) {
            $actions[$action] = _WPCAC_set_plugin_autoupdate_with_confirmation($plugin_slug, $enabled, $_POST);
        } else {
            $actions[$action] = _WPCAC_set_plugin_autoupdate($plugin_slug, $enabled);
        }
        break;

    case 'get_all_autoupdate_settings' :
        $actions[$action] = _WPCAC_get_all_autoupdate_settings();
        break;

    case 'clear_autoupdate_settings' :
        $actions[$action] = array(
            'status' => _WPCAC_clear_autoupdate_settings() ? 'success' : 'error',
            'message' => _WPCAC_clear_autoupdate_settings() ? 'All auto-update settings cleared' : 'Failed to clear some settings'
        );
        break;

    case 'send_autoupdate_status_report' :
        $additional_data = array('report_trigger' => 'manual_api_call');
        if (isset($_POST['additional_data']) && is_array($_POST['additional_data'])) {
            $additional_data = array_merge($additional_data, $_POST['additional_data']);
        }
        $actions[$action] = _WPCAC_generate_autoupdate_status_report($additional_data);
        break;

    case 'check_wordpress_compatibility' :
        $actions[$action] = _WPCAC_check_wordpress_compatibility();
        break;

    case 'get_enhanced_autoupdate_status' :
        $actions[$action] = _WPCAC_get_enhanced_autoupdate_status();
        break;

    case 'validate_input' :
        $input_type = isset($_POST['input_type']) ? sanitize_text_field($_POST['input_type']) : '';
        $test_value = isset($_POST['test_value']) ? $_POST['test_value'] : '';
        
        if (empty($input_type)) {
            $actions[$action] = array('status' => 'error', 'message' => 'input_type parameter required');
        } else {
            $actions[$action] = _WPCAC_validate_input($input_type, $test_value);
        }
        break;

    default :
        $actions[$action] = 'not-implemented';
        break;

    }

}

foreach ( $actions as $key => $action ) {

    if ( is_wp_error( $action ) ) {

        $actions[$key] = (object) array(
            'errors' => $action->errors
        );
    }
}

echo json_encode( $actions );

exit;

endif;

// WPCAC_BACKUP_JOB_OPTION is defined at the top of the file - see the
// comment there for why it can't live here.

function _WPCAC_backup_job_load() {
    $job = get_option(WPCAC_BACKUP_JOB_OPTION, null);
    return is_array($job) ? $job : null;
}

function _WPCAC_backup_job_save($job) {
    $job['updated_at'] = time();
    // $autoload = false: job state is only ever read by do_backup_step, so
    // it has no business being loaded on every front-end page request for
    // the life of the job.
    update_option(WPCAC_BACKUP_JOB_OPTION, $job, false);
}

function _WPCAC_backup_job_clear() {
    delete_option(WPCAC_BACKUP_JOB_OPTION);
}

function _WPCAC_backup_job_start() {
    $now = time();
    $job = array(
        'job_id' => uniqid('wpcac_backup_', true),
        'phase' => 'db',
        'file_cursor' => null,
        'archive_filepath' => '',
        'files_processed' => 0,
        'files_skipped' => 0,
        'stalled_steps' => 0,
        'started_at' => $now,
        'updated_at' => $now,
    );

    _WPCAC_backup_job_save($job);

    return $job;
}

// Detects a files-phase loop making no progress: _WPCAC_walk_files()'s skip
// phase can repeatedly time out before reaching new ground on an extremely
// large tree, returning has_more:true with zero files and an unchanged
// cursor forever. next_cursor is null on any has_more:false (genuinely
// complete) page, so that case never matches $job['file_cursor'] and can't
// be mistaken for a stall. Ceiling is deliberately small (see
// WPCAC_BACKUP_STALL_CEILING) - a job that can't make progress in this many
// consecutive steps isn't going to on the next one either.
function _WPCAC_backup_stall_check($job, $batch) {
    $stalled_steps = $job['stalled_steps'] ?? 0;

    if (!empty($batch['files'])) {
        $stalled_steps = 0;
    } elseif ($batch['next_cursor'] === $job['file_cursor']) {
        $stalled_steps++;
    }

    $job['stalled_steps'] = $stalled_steps;

    return array(
        'job' => $job,
        'stalled' => $stalled_steps > WPCAC_BACKUP_STALL_CEILING,
    );
}

// Returns the finished archive's filepath if a completed job's archive is
// actually present on disk, null otherwise. Backs the get_backup_archive
// API action (wpcommand-plugin#5) - see the completion-persistence comment
// in _WPCAC_backup_step() for why job state survives past 'complete'.
function _WPCAC_backup_job_completed_archive() {
    $job = _WPCAC_backup_job_load();

    if ($job === null || $job['phase'] !== 'complete' || empty($job['archive_filepath'])) {
        return null;
    }

    if (!file_exists($job['archive_filepath'])) {
        return null;
    }

    return $job['archive_filepath'];
}

// Removes a completed job's archive and clears its job state. Backs the
// delete_backup_archive API action - the caller (the wpcommand service)
// calls this once it has confirmed the archive was retrieved successfully,
// same lifecycle as the legacy delete_backup action.
function _WPCAC_backup_delete_archive() {
    $archive_filepath = _WPCAC_backup_job_completed_archive();

    if ($archive_filepath === null) {
        return array('status' => 'not_found');
    }

    @unlink($archive_filepath);
    _WPCAC_backup_job_clear();

    return array('status' => 'deleted');
}

function _WPCAC_backup_completed_result($job) {
    return array(
        'status' => 'complete',
        'phase' => 'complete',
        'files_processed' => $job['files_processed'],
        'files_skipped' => $job['files_skipped'] ?? 0,
        'archive_filepath' => $job['archive_filepath'],
        'error' => null,
    );
}

function _WPCAC_backup_step($file_batch_size = 200) {
    $job = _WPCAC_backup_job_load();

    if ($job === null) {
        $job = _WPCAC_backup_job_start();
        $job['archive_filepath'] = trailingslashit(sys_get_temp_dir()) . 'wpcac-backup-' . $job['job_id'] . '.zip';
        _WPCAC_backup_job_save($job);
        return array(
            'status' => 'in_progress',
            'phase' => $job['phase'],
            'files_processed' => 0,
            'error' => null,
        );
    }

    if ($job['phase'] === 'complete') {
        // A poll that arrives after completion (the caller missed the one
        // response that reported it, or polled again out of habit) must be
        // idempotent - it must not restart or discard a job that's already
        // done and waiting for get_backup_archive/delete_backup_archive.
        return _WPCAC_backup_completed_result($job);
    }

    if ($job['phase'] === 'db') {
        $dump_result = _WPCAC_backup_dump_database($job['archive_filepath']);

        if ($dump_result !== true) {
            _WPCAC_backup_discard_archive($job['archive_filepath']);
            _WPCAC_backup_job_clear();
            return array('status' => 'error', 'phase' => 'db', 'files_processed' => 0, 'error' => $dump_result);
        }

        $job['phase'] = 'files';
        _WPCAC_backup_job_save($job);

        return array('status' => 'in_progress', 'phase' => 'files', 'files_processed' => 0, 'error' => null);
    }

    if ($job['phase'] === 'files') {
        $batch = _WPCAC_walk_files('', $job['file_cursor'], $file_batch_size);

        if ($batch['status'] !== 'success') {
            _WPCAC_backup_discard_archive($job['archive_filepath']);
            _WPCAC_backup_job_clear();
            return array('status' => 'error', 'phase' => 'files', 'files_processed' => $job['files_processed'], 'error' => $batch['error']);
        }

        $stall = _WPCAC_backup_stall_check($job, $batch);
        $job = $stall['job'];

        if ($stall['stalled']) {
            _WPCAC_backup_discard_archive($job['archive_filepath']);
            _WPCAC_backup_job_clear();
            return array('status' => 'error', 'phase' => 'files', 'files_processed' => $job['files_processed'], 'error' => 'no_progress');
        }

        $zip_result = _WPCAC_backup_append_to_zip($job['archive_filepath'], $batch['files']);

        if ($zip_result['status'] !== true) {
            _WPCAC_backup_discard_archive($job['archive_filepath']);
            _WPCAC_backup_job_clear();
            return array('status' => 'error', 'phase' => 'files', 'files_processed' => $job['files_processed'], 'error' => $zip_result['status']);
        }

        $job['files_processed'] += count($batch['files']);
        $job['files_skipped'] = ($job['files_skipped'] ?? 0) + $zip_result['skipped'];
        $job['file_cursor'] = $batch['next_cursor'];

        if (!$batch['has_more']) {
            $job['phase'] = 'complete';
            // The job state is deliberately kept, not cleared, on
            // completion (wpcommand-plugin#5): the archive lives outside
            // ABSPATH in sys_get_temp_dir(), so it can't be served by a
            // plain URL the way the legacy BackUpWordPress path can -
            // get_backup_archive/delete_backup_archive need this record to
            // find it after this response. It's only cleared once
            // delete_backup_archive confirms the archive has been removed.
            _WPCAC_backup_job_save($job);

            return _WPCAC_backup_completed_result($job);
        }

        _WPCAC_backup_job_save($job);

        return array('status' => 'in_progress', 'phase' => 'files', 'files_processed' => $job['files_processed'], 'files_skipped' => $job['files_skipped'] ?? 0, 'error' => null);
    }

    // Shouldn't be reachable, but fail loudly rather than looping forever
    // if job state is ever corrupted.
    _WPCAC_backup_discard_archive($job['archive_filepath']);
    _WPCAC_backup_job_clear();
    return array('status' => 'error', 'phase' => $job['phase'], 'files_processed' => $job['files_processed'], 'error' => 'unknown_phase');
}

// Removes a partial/abandoned backup archive (and its sibling .sql dump, if
// one is still sitting alongside it) from disk. Called on every error path
// in _WPCAC_backup_step() so a failed/aborted job doesn't leave permanent
// clutter in sys_get_temp_dir() - only the successful-completion path keeps
// the archive around, since that's the file the caller needs to retrieve.
function _WPCAC_backup_discard_archive($archive_filepath) {
    if ($archive_filepath === '' || $archive_filepath === null) {
        return;
    }

    if (file_exists($archive_filepath)) {
        @unlink($archive_filepath);
    }

    $sql_filepath = preg_replace('/\.zip$/', '.sql', $archive_filepath);
    if ($sql_filepath !== null && file_exists($sql_filepath)) {
        @unlink($sql_filepath);
    }
}

// Dumps the DB via mysqldump if available (same shell command shape as
// WPCAC_HM_Backup::mysqldump(), see wpcac.hm.backup.php) directly into the
// archive's sibling .sql file. Returns true on success, an error string on
// failure. No PHP-side fallback here (unlike the legacy path's
// mysql_pconnect()-based fallback, which is dead code on PHP 7+ anyway -
// see the ext/mysql removal note) - if mysqldump isn't available this
// phase fails and the job aborts rather than silently producing a partial
// backup.
function _WPCAC_backup_dump_database($archive_filepath) {
    // Checked before anything else (in particular before the dump itself):
    // ext-zip is optional, and the constrained hosts this whole batched
    // feature exists for are exactly the ones that might not have it.
    // Unguarded, `new ZipArchive()` is a fatal Error, which emits an HTML
    // fatal page in the middle of a JSON API response - a failure mode this
    // codebase has been bitten by before. Failing early also avoids dumping
    // the database to disk for an archive that could never be written.
    if (!class_exists('ZipArchive')) {
        return 'zip_unavailable';
    }

    $sql_filepath = preg_replace('/\.zip$/', '.sql', $archive_filepath);

    if (defined('WPCAC_TESTING')) {
        // No real DB/mysqldump binary available in the unit test
        // environment, and DB_USER/DB_PASSWORD/DB_HOST/DB_NAME aren't
        // defined there either (those are wp-config.php constants).
        // Simulate a successful dump so the job state machine
        // (start -> db -> files -> complete) is testable without a live
        // DB. The real shell_exec()/mysqldump path below is only
        // exercised via the integration suite against a real WP install.
        $old_umask = umask(0077); // new files created 0600 (owner rw only) by default
        file_put_contents($sql_filepath, "-- WPCAC_TESTING placeholder dump\n");
        umask($old_umask);
        @chmod($sql_filepath, 0600); // belt-and-suspenders: fixes perms if the file already existed from a prior run
    } else {
        // exec(), not shell_exec(): shell_exec() throws away the child's
        // exit status, and for a backup a silently-truncated dump reported
        // as success is worse than an outright failure.
        $disabled_functions = array_map('trim', explode(',', strtolower((string) ini_get('disable_functions'))));
        if (!function_exists('exec') || in_array('exec', $disabled_functions, true)) {
            return 'mysqldump_unavailable';
        }

        // Credentials go in a --defaults-extra-file rather than on the
        // command line: a -p<password> argument is visible to any other
        // local user via `ps aux` / /proc/<pid>/cmdline for the duration
        // of the mysqldump process, which leaks the DB password on shared
        // hosting. chmod 0600 before use so only this process's user can
        // read it, and it's deleted right after mysqldump exits either way.
        // MySQL option-file value quoting: wrapping in double quotes and
        // escaping any literal '"' handles the values that matter here
        // (a password containing '#', ';', or similar would otherwise
        // corrupt the file - '#'/';' start a comment, unquoted whitespace
        // ends a value). Not a full INI parser, but sufficient for
        // DB_USER/DB_PASSWORD.
        $ini_quote = function ($value) {
            return '"' . str_replace('"', '\\"', (string) $value) . '"';
        };

        $creds_filepath = $sql_filepath . '.cnf';

        // The restrictive umask must stay in effect for the WHOLE window in
        // which sensitive files can appear on disk here - not just for the
        // credentials-file write. mysqldump is forked by shell_exec() and
        // inherits this process's umask at fork time, and it is mysqldump
        // (via -r), not PHP, that creates the .sql dump containing the real
        // database contents (password hashes, PII). Restoring the original
        // (typically 0022) umask before the shell-out would leave that dump
        // world-readable for however long mysqldump runs - seconds to
        // minutes on a large site - with only the post-hoc chmod below to
        // close it. So: set 0077 once here and restore it in the finally,
        // after mysqldump has finished and the chmod fallback has run.
        //
        // The finally also guarantees the credentials file (real DB
        // password) is removed even if something in between throws or
        // returns early - it must not survive a killed or timed-out
        // request. (Neither covers a true PHP fatal error like OOM/segfault
        // - that would need register_shutdown_function() based cleanup, out
        // of scope here.)
        $old_umask = umask(0077); // new files created 0600 (owner rw only) by default
        try {
            file_put_contents(
                $creds_filepath,
                "[client]\nuser=" . $ini_quote(DB_USER) . "\npassword=" . $ini_quote(DB_PASSWORD) . "\n"
            );
            chmod($creds_filepath, 0600); // belt-and-suspenders: fixes perms if the file already existed from a prior run

            // --defaults-extra-file must be the FIRST option on the command
            // line or MySQL silently ignores it (same rule as
            // --defaults-file) - since -u/-p were dropped in favor of this
            // file, an ignored defaults-extra-file means no credential source
            // at all.
            $cmd = 'mysqldump'
                . ' --defaults-extra-file=' . escapeshellarg($creds_filepath)
                . ' --no-create-db --hex-blob'
                . ' -h ' . escapeshellarg(DB_HOST)
                . ' -r ' . escapeshellarg($sql_filepath)
                . ' ' . escapeshellarg(DB_NAME)
                . ' 2>&1';

            // 2>&1 above folds mysqldump's stderr into $output_lines, so a
            // failure message ("Access denied", "Got a packet bigger than
            // max_allowed_packet", disk-full errors, ...) is reportable.
            $output_lines = array();
            $exit_code = 0;
            exec($cmd, $output_lines, $exit_code);
            $stderr = trim(implode("\n", $output_lines));

            // A non-zero exit means the dump is incomplete even if the .sql
            // file exists - mysqldump writes as it goes and can die partway
            // through (permissions, disk full, max_allowed_packet). Delete
            // the truncated file so nothing downstream can zip it.
            if ($exit_code !== 0) {
                @unlink($sql_filepath);
                return $stderr !== '' ? 'mysqldump_failed: ' . $stderr : 'mysqldump_failed';
            }

            clearstatcache(true, $sql_filepath);
            if (!file_exists($sql_filepath) || filesize($sql_filepath) === 0) {
                @unlink($sql_filepath);
                return $stderr !== '' ? $stderr : 'mysqldump_produced_no_output';
            }

            @chmod($sql_filepath, 0600);
        } finally {
            @unlink($creds_filepath);
            umask($old_umask);
        }
    }

    $old_umask = umask(0077); // new files created 0600 (owner rw only) by default
    $zip = new ZipArchive();
    if ($zip->open($archive_filepath, ZipArchive::CREATE) !== true) {
        umask($old_umask);
        return 'zip_open_failed';
    }
    if ($zip->addFile($sql_filepath, 'database.sql') !== true) {
        @$zip->close();
        umask($old_umask);
        return 'zip_add_failed';
    }
    // close() is what actually writes the archive: its return value is the
    // only confirmation the entry really landed on disk. Ignoring it means
    // reporting success for an archive that was never written.
    if ($zip->close() !== true) {
        umask($old_umask);
        return 'zip_close_failed';
    }
    umask($old_umask);
    @chmod($archive_filepath, 0600); // belt-and-suspenders: fixes perms if the file already existed from a prior run

    @unlink($sql_filepath);

    return true;
}

function _WPCAC_backup_append_to_zip($archive_filepath, $files) {
    // See the same guard in _WPCAC_backup_dump_database(): an unguarded
    // `new ZipArchive()` on a host without ext-zip is a fatal Error, which
    // contaminates the JSON response with an HTML fatal page.
    if (!class_exists('ZipArchive')) {
        return 'zip_unavailable';
    }

    $zip = new ZipArchive();
    $open_mode = file_exists($archive_filepath) ? ZipArchive::CREATE : (ZipArchive::CREATE | ZipArchive::OVERWRITE);

    // umask covers the whole open/addFile/close sequence, not just a chmod
    // afterward, since close() is what actually (re)writes the archive to
    // disk - matters for the OVERWRITE branch where the archive doesn't
    // exist yet and close() creates it fresh.
    $old_umask = umask(0077); // new files created 0600 (owner rw only) by default

    if ($zip->open($archive_filepath, $open_mode) !== true) {
        umask($old_umask);
        return array('status' => 'zip_open_failed', 'skipped' => 0);
    }

    $skipped = 0;

    foreach ($files as $relative_path => $meta) {
        $absolute = _WPCAC_resolve_within_abspath($relative_path);
        if ($absolute === false) {
            continue; // shouldn't happen - _WPCAC_walk_files() only returns contained paths
        }
        // A file that vanished between the walk and this append (caches,
        // sessions, temp files churn constantly on a live site) is expected
        // and skipped - it isn't a backup failure. Likewise a file that's
        // present but unreadable (root-owned, restricted mode, a restricted
        // mount - routine on shared hosting): ZipArchive::addFile() only
        // registers the source path, the file is actually opened and read
        // at close(), so an unreadable file would otherwise pass every
        // check here and only fail at close() with no filename attached,
        // hard-failing the whole job on a file that can never become
        // readable. An addFile() failure on a file that IS readable is a
        // real problem: the batch would silently go missing from the
        // archive while the job reported success, so abort and let the
        // caller discard the archive.
        if (!file_exists($absolute) || !is_readable($absolute)) {
            $skipped++;
            continue;
        }
        if ($zip->addFile($absolute, $relative_path) !== true) {
            @$zip->close();
            umask($old_umask);
            return array('status' => 'zip_add_failed', 'skipped' => $skipped);
        }
    }

    // close() is the call that actually writes the archive out; without
    // checking it, a failed write is reported to the caller as success and
    // the whole batch silently disappears from the final backup.
    if ($zip->close() !== true) {
        umask($old_umask);
        return array('status' => 'zip_close_failed', 'skipped' => $skipped);
    }

    umask($old_umask);
    @chmod($archive_filepath, 0600); // belt-and-suspenders: fixes perms if the file already existed from a prior run

    return array('status' => true, 'skipped' => $skipped);
}

// Constant-time check of a candidate hash against a list of acceptable
// hashes. Used for both the wpcac_verify check above and covered directly
// by AuthTest.php.
function _WPCAC_hash_matches( $acceptable_hashes, $provided ) {
    foreach ( (array) $acceptable_hashes as $candidate ) {
        if ( hash_equals( (string) $candidate, (string) $provided ) ) {
            return true;
        }
    }
    return false;
}

// Options this API is not allowed to set even with a valid request,
// because they're privilege-escalation or lockout primitives rather than
// ordinary site/plugin configuration:
//  - default_role + users_can_register: together let anyone self-register
//    an Administrator account via wp-login.php?action=register, a
//    persistent backdoor independent of the API key entirely.
//  - wpcac_api_key: this endpoint must never be able to rotate its own
//    auth secret out from under the legitimate service.
//  - siteurl / home: full site hijack/redirect.
//
// Deliberately a denylist, not an allowlist — the service needs to toggle
// arbitrary plugin settings and WP options remotely, so only these
// specific escalation primitives are blocked.
function _WPCAC_get_option_write_denylist() {
    return array(
        'default_role',
        'users_can_register',
        'wpcac_api_key',
        'siteurl',
        'home',
    );
}

function _wpcac_set_option( $option_name, $option_value ) {
    if ( in_array( $option_name, _WPCAC_get_option_write_denylist(), true ) ) {
        return array( 'status' => 'error', 'error' => 'option_not_allowed' );
    }

    update_option( $option_name, $option_value );
    return "success";
}

// Minimal sanitizer for path-like POST params (path_prefix/cursor for
// get_files) where sanitize_text_field() is unsuitable: real WordPress's
// sanitize_text_field() strips %[a-f0-9]{2}-style sequences, which are
// legal bytes in real file/directory names and would silently mangle a
// legitimate path or resumption cursor. This only strips null bytes and
// other control characters and de-slashes WP's magic-quote escaping -
// the actual security boundary is _WPCAC_resolve_within_abspath()'s
// realpath() containment check, not input sanitization.
function _WPCAC_sanitize_path_param($value) {
    $value = (string) (function_exists('wp_unslash') ? wp_unslash($value) : $value);
    return preg_replace('/[\x00-\x1F\x7F]/', '', $value);
}

// Resolves $relative_path against ABSPATH and returns the real, absolute
// path only if it stays inside ABSPATH (blocks '../' traversal AND
// symlink escapes, since realpath() resolves both). Returns false for
// anything that resolves outside, or doesn't exist. Shared by
// _wpcac_get_php_file() and _WPCAC_walk_files().
function _WPCAC_resolve_within_abspath($relative_path) {
    $abspath_real = realpath(ABSPATH);
    if ($abspath_real === false) {
        return false;
    }

    $target_real = realpath(rtrim(ABSPATH, '/\\') . DIRECTORY_SEPARATOR . ltrim($relative_path, '/\\'));

    if ($target_real === false) {
        return false;
    }

    if ($target_real === $abspath_real) {
        return $target_real;
    }

    if (strpos($target_real, $abspath_real . DIRECTORY_SEPARATOR) !== 0) {
        return false;
    }

    return $target_real;
}

// Helper functions for enhanced data collection
function _WPCAC_safe_get_php_version() {
    try {
        return phpversion();
    } catch (Exception $e) {
        return 'unknown';
    }
}

function _WPCAC_safe_get_mysql_version() {
    try {
        global $wpdb;
        return $wpdb->db_version();
    } catch (Exception $e) {
        return 'unknown';
    }
}

function _WPCAC_safe_get_server_software() {
    try {
        return isset($_SERVER['SERVER_SOFTWARE']) ? $_SERVER['SERVER_SOFTWARE'] : 'unknown';
    } catch (Exception $e) {
        return 'unknown';
    }
}

function _WPCAC_safe_get_ini_value($setting, $default = 'unknown') {
    try {
        $value = ini_get($setting);
        return $value !== false ? $value : $default;
    } catch (Exception $e) {
        return $default;
    }
}

function _WPCAC_check_core_updates_available() {
    try {
        // get_core_updates() is defined in wp-admin/includes/update.php,
        // which WordPress only autoloads in wp-admin context. This API
        // endpoint runs on 'init' for a normal front-end-style request, so
        // the function is undefined here unless explicitly required first.
        if ( ! function_exists( 'get_core_updates' ) ) {
            require_once ABSPATH . 'wp-admin/includes/update.php';
        }
        $updates = get_core_updates();
        return !empty($updates) && isset($updates[0]) && $updates[0]->response !== 'latest';
    } catch (Throwable $e) {
        return false;
    }
}

function _WPCAC_get_database_size() {
    try {
        global $wpdb;
        $result = $wpdb->get_var($wpdb->prepare("
            SELECT SUM(data_length + index_length) as size 
            FROM information_schema.TABLES 
            WHERE table_schema = %s
        ", $wpdb->dbname));
        return intval($result);
    } catch (Exception $e) {
        return 0;
    }
}

function _WPCAC_get_directory_size($path, $timeout_seconds = 10) {
    try {
        $size = 0;
        $start_time = time();
        
        if (!is_dir($path) || !is_readable($path)) {
            return 0;
        }
        
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($path, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::LEAVES_ONLY
        );
        
        foreach ($iterator as $file) {
            // Check timeout every 100 files to reduce overhead
            if ($size % 100 === 0 && (time() - $start_time) > $timeout_seconds) {
                return -1; // Return -1 to indicate timeout
            }
            
            if ($file->isFile() && $file->isReadable()) {
                $size += $file->getSize();
            }
        }
        
        return $size;
    } catch (Exception $e) {
        return 0;
    }
}

function _WPCAC_get_enhanced_site_info() {
    // Safely get abspath - fallback to ABSPATH if backup class not available
    $abspath = ABSPATH;
    if (class_exists('WPCAC_HM_Backup')) {
        try {
            $abspath = WPCAC_HM_Backup::get_home_path();
        } catch (Exception $e) {
            // Fallback to WordPress ABSPATH constant
            $abspath = ABSPATH;
        }
    }
    
    // Safely get backups info - fallback to empty array if function not available
    $backups_info = array();
    if (function_exists('_wpcac_get_backups_info')) {
        try {
            $backups_info = _wpcac_get_backups_info();
        } catch (Exception $e) {
            $backups_info = array('status' => 'backup functionality unavailable');
        }
    } else {
        $backups_info = array('status' => 'backup functionality not loaded');
    }

    $site_info = array(
        'site_url'	=> get_site_url(),
        'home_url'	=> get_home_url(),
        'admin_url'	=> get_admin_url(),
        'site_title' => get_bloginfo('name'),
        'abspath' => $abspath,
        'backups'	=> $backups_info,
        
        // Required fields
        'php_version' => _WPCAC_safe_get_php_version(),
        'mysql_version' => _WPCAC_safe_get_mysql_version(),
        'is_multisite' => is_multisite(),
        'site_language' => get_locale(),
        'admin_email' => get_option('admin_email'),
        
        // Optional enhanced environment info
        'server_software' => _WPCAC_safe_get_server_software(),
        'php_memory_limit' => _WPCAC_safe_get_ini_value('memory_limit'),
        'php_upload_max_filesize' => _WPCAC_safe_get_ini_value('upload_max_filesize'),
        'php_post_max_size' => _WPCAC_safe_get_ini_value('post_max_size'),
        'php_max_execution_time' => _WPCAC_safe_get_ini_value('max_execution_time'),
        'wordpress_debug_mode' => defined('WP_DEBUG') && WP_DEBUG,
        'wordpress_debug_log' => defined('WP_DEBUG_LOG') && WP_DEBUG_LOG,
        'site_timezone' => get_option('timezone_string') ?: 'UTC',
        'wordpress_core_update_available' => _WPCAC_check_core_updates_available()
    );
    
    return $site_info;
}

function _WPCAC_get_content_size() {
    $uploads_dir = wp_upload_dir();
    
    // Use shorter timeouts for potentially large directories
    $database_size = _WPCAC_get_database_size();
    $uploads_size = _WPCAC_get_directory_size($uploads_dir['basedir'], 5); // 5 sec timeout for uploads
    $themes_size = _WPCAC_get_directory_size(get_theme_root(), 3); // 3 sec timeout for themes
    $plugins_size = _WPCAC_get_directory_size(WP_PLUGIN_DIR, 3); // 3 sec timeout for plugins
    $core_size = _WPCAC_get_directory_size(ABSPATH, 8); // 8 sec timeout for core (larger)
    
    $sizes = array(
        'database_size' => $database_size,
        'uploads_size' => $uploads_size === -1 ? 'timeout' : $uploads_size,
        'themes_size' => $themes_size === -1 ? 'timeout' : $themes_size,
        'plugins_size' => $plugins_size === -1 ? 'timeout' : $plugins_size,
        'core_size' => $core_size === -1 ? 'timeout' : $core_size
    );
    
    // Calculate total size only if no timeouts occurred.
    // core_size (an ABSPATH walk) already contains wp-content, and therefore
    // already contains uploads_size/themes_size/plugins_size — those three
    // are exposed separately purely as a breakdown. Summing them into the
    // total on top of core_size would double-count them, so total_size is
    // just database_size + core_size.
    $has_timeout = in_array('timeout', $sizes);
    if (!$has_timeout) {
        $sizes['total_size'] = $database_size + $core_size;
    } else {
        $sizes['total_size'] = 'partial_timeout';
    }
    
    return $sizes;
}

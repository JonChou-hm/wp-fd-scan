<?php
/**
 * Admin UI + AJAX for SBA Site Backup.
 * Every handler checks manage_options + a nonce. No exceptions.
 */

if (!defined('ABSPATH')) {
    exit;
}

class AIOB_Admin {

    public static function init() {
        add_action('admin_menu', array(__CLASS__, 'menu'));
        add_action('admin_enqueue_scripts', array(__CLASS__, 'assets'));
        add_action('admin_init', array(__CLASS__, 'save_settings'));
        add_action('admin_post_aiob_download', array(__CLASS__, 'download'));

        $ajax = array(
            'aiob_export_start', 'aiob_export_step', 'aiob_export_cancel',
            'aiob_upload_chunk', 'aiob_import_start', 'aiob_import_step',
            'aiob_import_cancel', 'aiob_import_token', 'aiob_delete_backup', 'aiob_drive_upload',
            'aiob_drive_disconnect', 'aiob_repair_tokens', 'aiob_fix_domain',
        );
        foreach ($ajax as $action) {
            add_action('wp_ajax_' . $action, array(__CLASS__, 'ajax'));
        }
    }

    public static function menu() {
        add_menu_page(
            __('SBA Site Backup', 'sba-site-backup'),
            __('SBA Site Backup', 'sba-site-backup'),
            'manage_options',
            'aiob-backup',
            array(__CLASS__, 'page_backup'),
            'dashicons-backup',
            80
        );
        add_submenu_page('aiob-backup', __('Export', 'sba-site-backup'), __('Export', 'sba-site-backup'), 'manage_options', 'aiob-backup', array(__CLASS__, 'page_backup'));
        add_submenu_page('aiob-backup', __('Import', 'sba-site-backup'), __('Import', 'sba-site-backup'), 'manage_options', 'aiob-import', array(__CLASS__, 'page_import'));
        add_submenu_page('aiob-backup', __('Backup', 'sba-site-backup'), __('Backup', 'sba-site-backup'), 'manage_options', 'aiob-backups', array(__CLASS__, 'page_backups'));
        add_submenu_page('aiob-backup', __('Settings', 'sba-site-backup'), __('Settings', 'sba-site-backup'), 'manage_options', 'aiob-settings', array(__CLASS__, 'page_settings'));
    }

    public static function assets($hook) {
        if (strpos($hook, 'aiob-') === false) {
            return;
        }
        wp_enqueue_script('aiob-admin', AIOB_PLUGIN_URL . 'assets/admin.js', array(), AIOB_VERSION, true);
        wp_localize_script('aiob-admin', 'AIOB', array(
            'ajax'  => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('aiob_nonce'),
            'i18n'  => array(
                'failed'   => __('Request failed. Please try again.', 'sba-site-backup'),
                'confirm_restore' => __('This will OVERWRITE the current site with the backup. Continue?', 'sba-site-backup'),
                'confirm_delete'  => __('Delete this backup permanently?', 'sba-site-backup'),
            ),
        ));
        wp_enqueue_style('aiob-admin', AIOB_PLUGIN_URL . 'assets/admin.css', array(), AIOB_VERSION);
    }

    // ---------- pages ----------

    public static function page_backup() {
        $export_state = get_option(AIOB_Export::STATE_OPTION);
        $exporting = (bool) $export_state;
        $skip = get_option('aiob_last_skip');
        ?>
        <div class="wrap aiob-wrap">
            <h1><?php esc_html_e('Export', 'sba-site-backup'); ?></h1>
            <?php if ($skip): ?>
                <div class="notice notice-warning"><p>
                    <?php
                    /* translators: %s: reason the scheduled backup was skipped */
                    printf(esc_html__('Last scheduled backup was skipped: %s', 'sba-site-backup'), esc_html($skip['reason']));
                    ?>
                </p></div>
            <?php endif; ?>
            <?php if ($exporting): ?>
                <div class="notice notice-warning"><p>
                    <?php
                    if (is_array($export_state) && !empty($export_state['started'])) {
                        /* translators: %s: date and time the unfinished backup run was started */
                        printf(esc_html__('A previous backup run did not finish (started %s). Resume it to pick up where it stopped, or cancel it to start fresh.', 'sba-site-backup'), esc_html(date_i18n(get_option('date_format') . ' ' . get_option('time_format'), (int) $export_state['started'])));
                    } else {
                        esc_html_e('A previous backup run did not finish. Resume it to pick up where it stopped, or cancel it to start fresh.', 'sba-site-backup');
                    }
                    ?>
                </p></div>
            <?php endif; ?>
            <div class="card aiob-card">
                <h2><?php esc_html_e('Create a backup', 'sba-site-backup'); ?></h2>
                <p><?php esc_html_e('Backs up the database and all files (pages, posts, products, images, themes, plugins) into one downloadable file.', 'sba-site-backup'); ?></p>
                <p>
                    <button id="aiob-start" class="button button-primary button-hero" <?php disabled($exporting); ?>>
                        <?php esc_html_e('Create Backup', 'sba-site-backup'); ?>
                    </button>
                    <?php if ($exporting): ?>
                    <button id="aiob-resume" class="button button-primary button-hero"><?php esc_html_e('Resume', 'sba-site-backup'); ?></button>
                    <?php endif; ?>
                    <button id="aiob-cancel" class="button"<?php echo $exporting ? '' : ' style="display:none"'; ?>><?php esc_html_e('Cancel', 'sba-site-backup'); ?></button>
                </p>
                <div id="aiob-progress" style="display:none">
                    <div class="aiob-bar"><div class="aiob-bar-fill"></div></div>
                    <p class="aiob-status"></p>
                </div>
                <div id="aiob-result"></div>
            </div>
        </div>
        <?php
    }

    public static function page_backups() {
        $backups = AIOB_Export::list_backups();
        $bdir = aiob_backup_dir();
        $bdir_files = is_dir($bdir) ? glob($bdir . '/*') : false;
        $bdir_seen = is_array($bdir_files) ? count($bdir_files) : -1;
        ?>
        <div class="wrap">
            <h1><?php esc_html_e('Backup', 'sba-site-backup'); ?></h1>
            <table class="widefat striped">
                <thead><tr>
                    <th><?php esc_html_e('File', 'sba-site-backup'); ?></th>
                    <th><?php esc_html_e('Date', 'sba-site-backup'); ?></th>
                    <th><?php esc_html_e('Size', 'sba-site-backup'); ?></th>
                    <th><?php esc_html_e('Actions', 'sba-site-backup'); ?></th>
                </tr></thead>
                <tbody>
                <?php if (empty($backups)): ?>
                    <tr><td colspan="4"><?php esc_html_e('No backups yet.', 'sba-site-backup'); ?></td></tr>
                <?php endif; ?>
                <?php foreach ($backups as $b): ?>
                    <tr data-file="<?php echo esc_attr($b['file']); ?>">
                        <td><code><?php echo esc_html($b['file']); ?></code>
                            <?php if (!empty($b['parts'])): ?>
                                <br><span class="description"><?php
                                /* translators: %d: number of parts */
                                printf(esc_html__('Multi-part set: %d parts', 'sba-site-backup'), (int) $b['parts']);
                                if (empty($b['parts_complete'])) {
                                    echo ' - ' . esc_html__('INCOMPLETE SET', 'sba-site-backup');
                                }
                                ?></span>
                            <?php endif; ?>
                        </td>
                        <td><?php echo esc_html(date_i18n(get_option('date_format') . ' ' . get_option('time_format'), $b['mtime'])); ?></td>
                        <td><?php echo esc_html(size_format($b['size'])); ?></td>
                        <td>
                            <?php if (!empty($b['parts_list'])): ?>
                                <?php foreach ($b['parts_list'] as $pi => $pname): ?>
                                    <a class="button button-small" href="<?php echo esc_url(wp_nonce_url(admin_url('admin-post.php?action=aiob_download&file=' . rawurlencode($pname)), 'aiob_download_' . $pname)); ?>"><?php
                                    /* translators: %d: part number */
                                    printf(esc_html__('Part %d', 'sba-site-backup'), $pi + 1);
                                    ?></a>
                                <?php endforeach; ?>
                                <a class="button button-small" href="<?php echo esc_url(wp_nonce_url(admin_url('admin-post.php?action=aiob_download&file=' . rawurlencode($b['file'] . '.parts.json')), 'aiob_download_' . $b['file'] . '.parts.json')); ?>"><?php esc_html_e('Set manifest', 'sba-site-backup'); ?></a>
                            <?php else: ?>
                            <a class="button button-small" href="<?php echo esc_url(wp_nonce_url(admin_url('admin-post.php?action=aiob_download&file=' . rawurlencode($b['file'])), 'aiob_download_' . $b['file'])); ?>"><?php esc_html_e('Download', 'sba-site-backup'); ?></a>
                            <?php endif; ?>
                            <button class="button button-small aiob-restore" data-file="<?php echo esc_attr($b['file']); ?>"><?php esc_html_e('Restore', 'sba-site-backup'); ?></button>
                            <button class="button button-small aiob-delete"><?php esc_html_e('Delete', 'sba-site-backup'); ?></button>
                            <?php if (AIOB_Drive::is_connected()): ?>
                                <button class="button button-small aiob-todrive"><?php esc_html_e('Send to Drive', 'sba-site-backup'); ?></button>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <div class="aiob-maintenance" style="margin-top:24px">
                <h2><?php esc_html_e('Maintenance', 'sba-site-backup'); ?></h2>
                <p class="description"><?php esc_html_e('If pages look broken after a restore with an older version of this plugin (for example layout widths or percentages missing), run this repair. It finds corrupted percent signs in the database and fixes them.', 'sba-site-backup'); ?></p>
                <button class="button" id="aiob-repair-tokens"><?php esc_html_e('Repair percent signs', 'sba-site-backup'); ?></button>
                <span id="aiob-repair-status" style="margin-left:8px"></span>
                <p class="description" style="margin-top:16px"><?php esc_html_e('If links anywhere on this site still point to the old domain after a migration (common in page-builder footers and menus), enter the old domain and replace them with this site\'s domain. Covers plain, http, and builder-escaped link formats.', 'sba-site-backup'); ?></p>
                <input type="text" id="aiob-old-domain" placeholder="old-domain.com" style="min-width:220px">
                <button class="button" id="aiob-fix-domain"><?php esc_html_e('Replace old-domain links', 'sba-site-backup'); ?></button>
                <span id="aiob-fixdomain-status" style="margin-left:8px"></span>
            </div>
            <div id="aiob-import-progress" style="display:none">
                <h2><?php esc_html_e('Restoring...', 'sba-site-backup'); ?></h2>
                <div class="aiob-bar"><div class="aiob-bar-fill"></div></div>
                <p class="aiob-status"></p>
            </div>
            <div id="aiob-result"></div>
            <p class="description"><?php
            /* translators: %s: backup folder path */
            printf(esc_html__('Tip: you can also upload backup files manually via FTP into %s - .aiob files made by this plugin, or .wpress files exported by All-in-One WP Migration.', 'sba-site-backup'), '<code>' . esc_html((strpos(aiob_backup_dir(), ABSPATH) === 0 ? ltrim(substr(aiob_backup_dir(), strlen(ABSPATH)), '/') . '/' : aiob_backup_dir())) . '</code>');
            ?></p>
            <p class="description"><?php
                if ($bdir_seen >= 0) {
                    /* translators: %1$d: number of files PHP can see in the folder, %2$s: backup folder path */
                    printf(esc_html__('Diagnostic: PHP sees %1$d file(s) in %2$s', 'sba-site-backup'), absint($bdir_seen), '<code>' . esc_html($bdir) . '</code>');
                } else {
                    esc_html_e('Diagnostic: PHP cannot read the backup folder.', 'sba-site-backup');
                }
            ?></p>
        </div>
        <?php
    }

    public static function page_import() {
        ?>
        <div class="wrap">
            <h1><?php esc_html_e('Import', 'sba-site-backup'); ?></h1>
            <div class="card aiob-card">
                <h2><?php esc_html_e('Upload a backup file', 'sba-site-backup'); ?></h2>
                <p class="description"><?php esc_html_e('Uploads in small chunks, so even multi-GB files get through. The archive is verified before anything is restored.', 'sba-site-backup'); ?></p>
                <p><input type="file" id="aiob-file" accept=".aiob,.wpress,.json"></p>
                <p class="description"><?php esc_html_e('Upload a .aiob backup made by this plugin, or a .wpress file exported by All-in-One WP Migration. Multi-part sets: upload the .parts.json file and every numbered part the same way, then restore from the Backup screen.', 'sba-site-backup'); ?></p>
                <div class="notice notice-warning inline"><p><?php esc_html_e('Restoring replaces this site\'s database, including user accounts: afterwards, sign in with the SOURCE site\'s admin username and password. The admin account you are using now is preserved automatically (same login and password) and the restore report confirms it.', 'sba-site-backup'); ?></p></div>
                <p><button id="aiob-upload" class="button button-primary"><?php esc_html_e('Upload and Restore', 'sba-site-backup'); ?></button></p>
                <div id="aiob-progress" style="display:none">
                    <div class="aiob-bar"><div class="aiob-bar-fill"></div></div>
                    <p class="aiob-status"></p>
                </div>
                <div id="aiob-result"></div>
            </div>
        </div>
        <?php
    }

    public static function page_settings() {
        $sched = get_option('aiob_schedule', 'off');
        $retention = (int) get_option('aiob_retention', 5);
        $drive_auto = (bool) get_option('aiob_drive_auto', false);
        $drive_connected = AIOB_Drive::is_connected();
        if (isset($_GET['aiob_drive']) && sanitize_text_field(wp_unslash($_GET['aiob_drive'])) === 'connected') {
            echo '<div class="notice notice-success"><p>' . esc_html__('Google Drive connected.', 'sba-site-backup') . '</p></div>';
        }
        ?>
        <div class="wrap">
            <h1><?php esc_html_e('Settings', 'sba-site-backup'); ?></h1>
            <form method="post" action="">
                <?php wp_nonce_field('aiob_settings'); ?>
                <h2><?php esc_html_e('Version', 'sba-site-backup'); ?></h2>
                <table class="form-table">
                    <tr>
                        <th><?php esc_html_e('Version', 'sba-site-backup'); ?></th>
                        <td>
                            <p class="description"><?php
                            /* translators: %s: plugin version number */
                            printf(esc_html__('SBA Site Backup %s - free and unlimited: backups and restores of any size, every feature included, no paid version.', 'sba-site-backup'), esc_html(AIOB_VERSION));
                            ?></p>
                        </td>
                    </tr>
                </table>

                <h2><?php esc_html_e('Scheduled backups', 'sba-site-backup'); ?></h2>
                <table class="form-table">
                    <tr>
                        <th><label for="aiob_schedule"><?php esc_html_e('Frequency', 'sba-site-backup'); ?></label></th>
                        <td>
                            <select id="aiob_schedule" name="aiob_schedule">
                                <?php foreach (array('off' => __('Off', 'sba-site-backup'), 'daily' => __('Daily', 'sba-site-backup'), 'aiob_weekly' => __('Weekly', 'sba-site-backup'), 'aiob_monthly' => __('Monthly', 'sba-site-backup')) as $v => $l): ?>
                                    <option value="<?php echo esc_attr($v); ?>" <?php selected($sched, $v); ?>><?php echo esc_html($l); ?></option>
                                <?php endforeach; ?>
                            </select>
                            <?php if (AIOB_Scheduler::is_scheduled()): ?>
                                <p class="description"><?php esc_html_e('Next run:', 'sba-site-backup'); ?> <?php echo esc_html(date_i18n(get_option('date_format') . ' ' . get_option('time_format'), wp_next_scheduled(AIOB_Scheduler::HOOK))); ?></p>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <tr>
                        <th><label for="aiob_retention"><?php esc_html_e('Keep', 'sba-site-backup'); ?></label></th>
                        <td><input type="number" id="aiob_retention" name="aiob_retention" min="1" max="50" value="<?php echo esc_attr($retention); ?>"> <?php esc_html_e('newest backups (older ones are deleted)', 'sba-site-backup'); ?></td>
                    </tr>
                </table>

                <h2><?php esc_html_e('Google Drive', 'sba-site-backup'); ?></h2>
                <table class="form-table">
                    <tr>
                        <th><label for="aiob_drive_client_id"><?php esc_html_e('Client ID', 'sba-site-backup'); ?></label></th>
                        <td><input type="text" id="aiob_drive_client_id" name="aiob_drive_client_id" class="regular-text" value="<?php echo esc_attr(get_option('aiob_drive_client_id')); ?>"></td>
                    </tr>
                    <tr>
                        <th><label for="aiob_drive_client_secret"><?php esc_html_e('Client secret', 'sba-site-backup'); ?></label></th>
                        <td><input type="password" id="aiob_drive_client_secret" name="aiob_drive_client_secret" class="regular-text" value="<?php echo esc_attr(get_option('aiob_drive_client_secret')); ?>">
                        <p class="description"><?php esc_html_e('From Google Cloud Console (OAuth client, Web application). Add this page URL as an authorized redirect URI.', 'sba-site-backup'); ?></p></td>
                    </tr>
                    <tr>
                        <th><?php esc_html_e('Connection', 'sba-site-backup'); ?></th>
                        <td>
                            <?php if ($drive_connected): ?>
                                <p style="color:green"><?php esc_html_e('Connected.', 'sba-site-backup'); ?></p>
                                <button type="submit" name="aiob_drive_disconnect" value="1" class="button"><?php esc_html_e('Disconnect', 'sba-site-backup'); ?></button>
                                <p><label><input type="checkbox" name="aiob_drive_auto" value="1" <?php checked($drive_auto); ?>> <?php esc_html_e('Upload every backup to Drive automatically', 'sba-site-backup'); ?></label></p>
                            <?php elseif (AIOB_Drive::is_configured()): ?>
                                <a class="button" href="<?php echo esc_url(AIOB_Drive::auth_url()); ?>"><?php esc_html_e('Connect Google Drive', 'sba-site-backup'); ?></a>
                            <?php else: ?>
                                <p class="description"><?php esc_html_e('Enter a Client ID and secret first, then save.', 'sba-site-backup'); ?></p>
                            <?php endif; ?>
                        </td>
                    </tr>
                </table>

                <?php submit_button(__('Save Settings', 'sba-site-backup'), 'primary', 'aiob_settings_save'); ?>
            </form>
        </div>
        <?php
    }

    // ---------- settings save ----------

    public static function save_settings() {
        if (empty($_POST['aiob_settings_save']) && empty($_POST['aiob_drive_disconnect'])) {
            return;
        }
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Permission denied.', 'sba-site-backup'));
        }
        check_admin_referer('aiob_settings');

        if (!empty($_POST['aiob_drive_disconnect'])) {
            AIOB_Drive::disconnect();
            wp_safe_redirect(add_query_arg('aiob_drive', 'disconnected', AIOB_Drive::redirect_uri()));
            exit;
        }

        $sched = isset($_POST['aiob_schedule']) ? sanitize_key(wp_unslash($_POST['aiob_schedule'])) : 'off';
        if (!in_array($sched, array('off', 'daily', 'aiob_weekly', 'aiob_monthly'), true)) {
            $sched = 'off';
        }
        update_option('aiob_schedule', $sched, false);
        AIOB_Scheduler::schedule($sched);
        update_option('aiob_retention', max(1, min(50, (int) $_POST['aiob_retention'])), false);
        update_option('aiob_drive_auto', !empty($_POST['aiob_drive_auto']), false);
        update_option('aiob_drive_client_id', sanitize_text_field(wp_unslash($_POST['aiob_drive_client_id'])), false);
        if (!empty($_POST['aiob_drive_client_secret'])) {
            update_option('aiob_drive_client_secret', sanitize_text_field(wp_unslash($_POST['aiob_drive_client_secret'])), false);
        }

        add_settings_error('aiob', 'saved', __('Settings saved.', 'sba-site-backup'), 'success');
    }

    // ---------- download ----------

    public static function download() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Permission denied.', 'sba-site-backup'));
        }
        $file = isset($_GET['file']) ? aiob_clean_backup_name(wp_unslash($_GET['file'])) : '';
        check_admin_referer('aiob_download_' . $file);
        $path = aiob_backup_dir() . '/' . $file;
        $ok_ext = (substr($file, -5) === '.aiob') || (preg_match('/\.aiob\.\d{3}$/', $file) === 1)
            || (preg_match('/^backup-[A-Za-z0-9-]+\.aiob\.parts\.json$/', $file) === 1);
        if (!is_file($path) || !$ok_ext) {
            wp_die(esc_html__('File not found.', 'sba-site-backup'));
        }
        self::serve_file($path, $file);
        exit;
    }

    /**
     * Stream a backup file to the browser from this authenticated
     * handler (the caller has already verified the capability and the
     * per-file nonce). Backup files are never staged in a publicly
     * reachable directory: the file is read from the deny-protected
     * backups folder and streamed here, with HTTP Range support so a
     * dropped download resumes instead of restarting. Output buffers
     * are cleaned first so nothing corrupts the stream.
     */
    public static function serve_file($path, $name) {
        $size = filesize($path);
        while (ob_get_level() > 0) { ob_end_clean(); }
        nocache_headers();
        header('Content-Type: application/octet-stream');
        header('Content-Disposition: attachment; filename="' . $name . '"');
        header('Accept-Ranges: bytes');
        $start = 0;
        $end = $size - 1;
        $range = isset($_SERVER['HTTP_RANGE']) ? sanitize_text_field(wp_unslash($_SERVER['HTTP_RANGE'])) : '';
        if ($range !== '' && preg_match('/^bytes=(\d*)-(\d*)$/', $range, $m)) {
            if ($m[1] === '' && $m[2] !== '') {
                $start = max(0, $size - (int) $m[2]);
            } elseif ($m[1] !== '') {
                $start = (int) $m[1];
                if ($m[2] !== '') { $end = min($size - 1, (int) $m[2]); }
            }
            if ($start > $end || $start >= $size) {
                header('HTTP/1.1 416 Range Not Satisfiable');
                header('Content-Range: bytes */' . $size);
                return;
            }
            header('HTTP/1.1 206 Partial Content');
            header('Content-Range: bytes ' . $start . '-' . $end . '/' . $size);
        }
        header('Content-Length: ' . ($end - $start + 1));
        if (function_exists('set_time_limit')) { @set_time_limit(0); }
        $fh = fopen($path, 'rb'); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.
        if ($start > 0) { fseek($fh, $start); }
        $left = $end - $start + 1;
        while ($left > 0 && !feof($fh)) {
            $d = fread($fh, min(1048576, $left)); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.
            if ($d === false || $d === '') { break; }
            echo $d; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Output is either raw file bytes streamed for download or HTML fully escaped at construction.
            flush();
            $left -= strlen($d);
        }
        fclose($fh); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.
    }

    // ---------- AJAX ----------

    public static function ajax() {
        $action = str_replace('wp_ajax_', '', current_action());
        // The restore's DB step wipes the admin session, invalidating the
        // nonce. Step/cancel accept the restore token (a server-side secret
        // that survives the DB wipe) instead.
        $token_actions = array('aiob_import_step', 'aiob_import_cancel');
        if (in_array($action, $token_actions, true)) {
            $token = isset($_POST['restore_token']) ? wp_unslash($_POST['restore_token']) : '';
            if (!AIOB_Import::verify_token($token)) {
                // Fall back to nonce (works before the DB is touched).
                check_ajax_referer('aiob_nonce');
            }
        } else {
            check_ajax_referer('aiob_nonce');
        }
        if (!current_user_can('manage_options')) {
            // After the DB swap the session is gone; the token is the auth.
            if (!(in_array($action, $token_actions, true)
                && AIOB_Import::verify_token(isset($_POST['restore_token']) ? wp_unslash($_POST['restore_token']) : ''))) {
                wp_send_json_error(array('message' => __('Permission denied.', 'sba-site-backup')));
            }
        }
        switch ($action) {
            case 'aiob_export_start':
                $r = AIOB_Export::start(isset($_POST['label']) ? sanitize_text_field(wp_unslash($_POST['label'])) : '');
                break;
            case 'aiob_export_step':
                $r = AIOB_Export::step();
                break;
            case 'aiob_export_cancel':
                AIOB_Export::cancel();
                $r = array('cancelled' => true);
                break;
            case 'aiob_upload_chunk':
                $r = AIOB_Import::receive_chunk(
                    isset($_POST['backup_id']) ? sanitize_text_field(wp_unslash($_POST['backup_id'])) : '',
                    isset($_POST['index']) ? (int) $_POST['index'] : 0,
                    isset($_POST['total']) ? (int) $_POST['total'] : 0,
                    isset($_POST['filename']) ? aiob_clean_backup_name(wp_unslash($_POST['filename'])) : ''
                );
                break;
            case 'aiob_import_start':
                $src_in = isset($_POST['source']) ? wp_unslash($_POST['source']) : 'upload';
                $r = AIOB_Import::start($src_in === 'upload' ? 'upload' : aiob_clean_backup_name($src_in));
                break;
            case 'aiob_import_step':
                $r = AIOB_Import::step();
                break;
            case 'aiob_import_cancel':
                AIOB_Import::cancel();
                $r = array('cancelled' => true);
                break;
            case 'aiob_import_token':
                $r = array('token' => AIOB_Import::get_restore_token());
                break;
            case 'aiob_repair_tokens':
                $state = get_option('aiob_repair_state');
                if (!is_array($state) || !empty($_POST['reset'])) {
                    $state = array('table_idx' => 0, 'offset' => 0, 'fixed' => 0);
                }
                $done = AIOB_DB::repair_tokens_step($state, 15);
                if ($done === true) {
                    delete_option('aiob_repair_state');
                    $r = array('done' => true, 'fixed' => isset($state['fixed']) ? $state['fixed'] : 0);
                } else {
                    update_option('aiob_repair_state', $state, false);
                    $r = array('done' => false, 'fixed' => isset($state['fixed']) ? $state['fixed'] : 0);
                }
                break;
            case 'aiob_fix_domain':
                $fd = get_option('aiob_fixdomain_state');
                if (!is_array($fd) || !empty($_POST['reset'])) {
                    $old_domain = isset($_POST['old_domain']) ? sanitize_text_field(wp_unslash($_POST['old_domain'])) : '';
                    $old_domain = preg_replace('#^https?://#', '', $old_domain);
                    $old_domain = rtrim($old_domain, '/');
                    if ($old_domain === '' || strpos($old_domain, '.') === false) {
                        $r = new WP_Error('aiob_domain', __('Please enter the old domain, for example old-domain.com', 'sba-site-backup'));
                        break;
                    }
                    $fd = array(
                        'pairs' => AIOB_DB::url_variant_pairs('https://' . $old_domain, get_option('siteurl')),
                        'pair' => 0, 'table_idx' => 0, 'offset' => 0,
                    );
                }
                $pairs = $fd['pairs'];
                if ($fd['pair'] >= count($pairs)) {
                    delete_option('aiob_fixdomain_state');
                    $r = array('done' => true);
                    break;
                }
                list($search, $replace) = $pairs[$fd['pair']];
                $sub = array('table_idx' => $fd['table_idx'], 'offset' => $fd['offset']);
                $res = AIOB_DB::replace_urls_step($search, $replace, $sub, 15);
                if (is_array($res)) {
                    $fd['table_idx'] = $sub['table_idx'];
                    $fd['offset'] = $sub['offset'];
                    update_option('aiob_fixdomain_state', $fd, false);
                    $r = array('done' => false);
                } else {
                    $fd['pair']++;
                    $fd['table_idx'] = 0;
                    $fd['offset'] = 0;
                    if ($fd['pair'] >= count($pairs)) {
                        delete_option('aiob_fixdomain_state');
                        $r = array('done' => true);
                    } else {
                        update_option('aiob_fixdomain_state', $fd, false);
                        $r = array('done' => false);
                    }
                }
                break;
            case 'aiob_delete_backup':
                $file = isset($_POST['file']) ? aiob_clean_backup_name(wp_unslash($_POST['file'])) : '';
                $path = aiob_backup_dir() . '/' . $file;
                $ok_ext = (substr($file, -5) === '.aiob') || (preg_match('/\.wpress$/i', $file) === 1);
                $done_del = false;
                if ($ok_ext && is_file($path)) {
                    $done_del = unlink($path); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.
                }
                // Multi-part set: remove every part + the sidecar too.
                // Only for a name that passed the extension check above.
                $sc = aiob_backup_dir() . '/' . $file . '.parts.json';
                if ($ok_ext && is_file($sc)) {
                    $data = json_decode(file_get_contents($sc), true);
                    if (is_array($data) && !empty($data['parts'])) {
                        foreach ($data['parts'] as $pp) {
                            @unlink(aiob_backup_dir() . '/' . aiob_clean_backup_name($pp['name'])); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.
                        }
                    }
                    @unlink($sc); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.
                    $done_del = true;
                }
                $r = $done_del
                    ? array('deleted' => true)
                    : new WP_Error('aiob_del', __('Could not delete.', 'sba-site-backup'));
                break;
            case 'aiob_drive_upload':
                $file = isset($_POST['file']) ? aiob_clean_backup_name(wp_unslash($_POST['file'])) : '';
                $r = is_file(aiob_backup_dir() . '/' . $file)
                    ? AIOB_Drive::upload_file(aiob_backup_dir() . '/' . $file)
                    : new WP_Error('aiob_nofile', __('Backup file not found.', 'sba-site-backup'));
                if (!($r instanceof WP_Error)) {
                    $r = array('uploaded' => true, 'id' => $r);
                }
                break;
            case 'aiob_drive_disconnect':
                AIOB_Drive::disconnect();
                $r = array('disconnected' => true);
                break;
            default:
                $r = new WP_Error('aiob_action', __('Unknown action.', 'sba-site-backup'));
        }
        if ($r instanceof WP_Error) {
            wp_send_json_error(array('message' => $r->get_error_message(), 'code' => $r->get_error_code()));
        }
        wp_send_json_success($r);
    }
}

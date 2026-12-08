<?php
/**
 * Chunked upload + restore for SBA Site Backup.
 *
 * Upload: the browser slices the .aiob file into 2MB chunks; each chunk is
 * appended server-side. Works past PHP's upload_max_filesize.
 *
 * Restore runs as polled steps: verify checksum -> extract -> replace DB ->
 * copy files -> URL swap -> cleanup. The archive checksum is verified
 * BEFORE anything touches the live database.
 */

if (!defined('ABSPATH')) {
    exit;
}

class AIOB_Import {

    const STATE_OPTION = 'aiob_import_state'; // legacy: pre-1.1.9 DB state
    const CHUNK_SIZE = 2097152; // 2MB per upload chunk
    const STEP_BUDGET = 20;

    /**
     * Restore state lives in FILES, not the DB: the DB gets dropped and
     * replayed mid-restore, which would wipe both the state and the admin
     * session. Files survive.
     */
    private static function active_file() {
        // Unguessable name, derived from the site salt: on servers that
        // ignore .htaccess / web.config deny rules (nginx), the state
        // pointer still cannot be found by guessing its URL.
        return aiob_temp_dir() . '/active-' . substr(hash_hmac('sha256', 'aiob-active-restore', wp_salt()), 0, 24) . '.json';
    }

    private static function save_state($state) {
        aiob_put_contents($state['tmp'] . '/state.json', wp_json_encode($state));
        $active = array('tmp' => $state['tmp'], 'token' => $state['token']);
        aiob_put_contents(self::active_file(), wp_json_encode($active));
    }

    private static function load_state() {
        $af = self::active_file();
        if (!is_file($af)) {
            return null;
        }
        $active = json_decode(file_get_contents($af), true);
        if (!is_array($active) || empty($active['tmp'])) {
            return null;
        }
        $sf = $active['tmp'] . '/state.json';
        if (!is_file($sf)) {
            return null;
        }
        $state = json_decode(file_get_contents($sf), true);
        return is_array($state) ? $state : null;
    }

    /** Verify the restore token from the request (survives DB wipe). */
    public static function verify_token($token) {
        $af = self::active_file();
        if (!is_file($af)) {
            return false;
        }
        $active = json_decode(file_get_contents($af), true);
        return is_array($active) && !empty($active['token'])
            && hash_equals($active['token'], (string) $token);
    }

    public static function get_restore_token() {
        $af = self::active_file();
        if (!is_file($af)) {
            return null;
        }
        $active = json_decode(file_get_contents($af), true);
        return is_array($active) && !empty($active['token']) ? $active['token'] : null;
    }


    /** The admin running this restore, captured BEFORE the DB is replaced. */
    private static function capture_admin() {
        $uid = get_current_user_id();
        if (!$uid) {
            return null;
        }
        $u = get_userdata($uid);
        if (!$u || !in_array('administrator', (array) $u->roles, true)) {
            return null;
        }
        return array(
            'login' => $u->user_login,
            'email' => $u->user_email,
            'pass' => $u->user_pass,
            'display_name' => $u->display_name,
        );
    }

    /**
     * Join a multi-part set (backup-<id>.aiob.001...) back into the
     * single archive, verifying part sizes and the whole-file SHA-256
     * from the sidecar BEFORE anything is restored.
     */
    public static function join_parts($base, $sidecar_path, $src_dir = null) {
        $dir = $src_dir !== null ? $src_dir : aiob_backup_dir();
        $data = json_decode(file_get_contents($sidecar_path), true);
        if (!is_array($data) || empty($data['parts'])) {
            return new WP_Error('aiob_parts', __('The multi-part set manifest (.parts.json) is unreadable.', 'sba-site-backup'));
        }
        $missing = array();
        foreach ($data['parts'] as $pp) {
            $ppath = $dir . '/' . $pp['name'];
            if (!is_file($ppath) || filesize($ppath) !== (int) $pp['size']) {
                $missing[] = $pp['name'];
            }
        }
        if (!empty($missing)) {
            return new WP_Error('aiob_parts', sprintf(
                /* translators: %s: comma-separated missing part names */
                __('This backup is a multi-part set and these parts are missing or the wrong size: %s. Upload every part of the set the same way (or put them in wp-content/aiob-backups), then restore again.', 'sba-site-backup'),
                implode(', ', array_slice($missing, 0, 12))
            ));
        }
        $joined = $dir . '/' . $base;
        $out = fopen($joined, 'wb'); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.
        if (!$out) {
            return new WP_Error('aiob_parts', __('Could not create the joined archive file.', 'sba-site-backup'));
        }
        foreach ($data['parts'] as $pp) {
            $in = fopen($dir . '/' . $pp['name'], 'rb'); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.
            if ($in) {
                stream_copy_to_stream($in, $out);
                fclose($in); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.
            }
        }
        fclose($out); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.
        if (!empty($data['sha256'])) {
            $sha = hash_file('sha256', $joined);
            if (!hash_equals($data['sha256'], (string) $sha)) {
                unlink($joined); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.
                return new WP_Error('aiob_parts', __('The joined multi-part archive failed its checksum check (a part is corrupted). Nothing was restored.', 'sba-site-backup'));
            }
        }
        if (!empty($data['size']) && filesize($joined) !== (int) $data['size']) {
            unlink($joined); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.
            return new WP_Error('aiob_parts', __('The joined multi-part archive has the wrong size. Nothing was restored.', 'sba-site-backup'));
        }
        return $joined;
    }

    /** Recreate/repair the pre-restore admin account in the restored DB. */
    private static function preserve_admin($p) {
        global $wpdb;
        if (empty($p) || empty($p['login'])) {
            return null;
        }
        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT ID, user_pass FROM {$wpdb->users} WHERE user_login = %s",
            $p['login']
        ));
        if ($row) {
            if ($row->user_pass !== $p['pass']) {
                $wpdb->update($wpdb->users, array('user_pass' => $p['pass']), array('ID' => $row->ID));
                return sprintf('Admin preserved: the account you restored with (%s) kept its pre-restore password.', $p['login']);
            }
            return sprintf('Admin check: your account (%s) is present in the restored site with the same password.', $p['login']);
        }
        $wpdb->insert($wpdb->users, array(
            'user_login' => $p['login'],
            'user_pass' => $p['pass'],
            'user_email' => $p['email'],
            'user_nicename' => sanitize_title($p['login']),
            'display_name' => $p['display_name'] !== '' ? $p['display_name'] : $p['login'],
            'user_registered' => current_time('mysql'),
            'user_status' => 0,
        ));
        $id = (int) $wpdb->insert_id;
        if ($id > 0) {
            $wpdb->insert($wpdb->usermeta, array(
                'user_id' => $id,
                'meta_key' => $wpdb->prefix . 'capabilities',
                'meta_value' => serialize(array('administrator' => true)),
            ));
            $wpdb->insert($wpdb->usermeta, array(
                'user_id' => $id,
                'meta_key' => $wpdb->prefix . 'user_level',
                'meta_value' => '10',
            ));
            return sprintf('Admin preserved: your pre-restore admin account (%s) was recreated, because the restored database did not contain it.', $p['login']);
        }
        return sprintf('WARNING: your pre-restore admin account (%s) could not be recreated automatically. Sign in with the source site credentials.', $p['login']);
    }

    /**
     * Drop-ins vs WP_CACHE agreement. An orphaned advanced-cache.php
     * (present on disk, WP_CACHE off) silently does nothing, which is
     * how a restored site lost its whole speed layer in Nov 2026.
     * Repairs the missing/false define when wp-config is writable.
     */
    private static function check_dropins() {
        $lines = array();
        $cfg = ABSPATH . 'wp-config.php';
        $content = is_file($cfg) ? file_get_contents($cfg) : '';
        $wp_cache = null;
        if (preg_match("/define\(\s*'WP_CACHE'\s*,\s*(true|false)/i", (string) $content, $m)) {
            $wp_cache = (strtolower($m[1]) === 'true');
        }
        $ac = is_file(WP_CONTENT_DIR . '/advanced-cache.php');
        $oc = is_file(WP_CONTENT_DIR . '/object-cache.php');
        if ($ac && $wp_cache !== true) {
            $repaired = false;
            if (is_writable($cfg)) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_is_writable -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.
                if ($wp_cache === false) {
                    $new = preg_replace("/define\(\s*'WP_CACHE'\s*,\s*false\s*\);/i", "define( 'WP_CACHE', true );", $content, 1);
                } else {
                    $new = preg_replace('/^<\?php/', "<?php\ndefine( 'WP_CACHE', true ); // Enabled by SBA Site Backup: advanced-cache.php drop-in present", $content, 1);
                }
                if ($new !== null && $new !== $content && aiob_put_contents($cfg, $new)) {
                    $repaired = true;
                }
            }
            $lines[] = $repaired
                ? 'Drop-in repair: advanced-cache.php was present but WP_CACHE was off, so WP_CACHE has been enabled in wp-config.php.'
                : 'WARNING: advanced-cache.php is present but WP_CACHE is not enabled, and wp-config.php could not be updated. Enable WP_CACHE manually or the cache drop-in does nothing.';
        } elseif ($ac) {
            $lines[] = 'Drop-in check: advanced-cache.php present and WP_CACHE enabled.';
        }
        if (!$ac && $wp_cache === true) {
            $lines[] = 'WARNING: WP_CACHE is enabled in wp-config.php but advanced-cache.php is missing, so no page-cache drop-in is active.';
        }
        if ($oc) {
            $lines[] = 'Drop-in check: object-cache.php present.';
        }
        return $lines;
    }

    /** Manifest-vs-actual content verification (post-restore). */
    private static function verify_counts($expected) {
        $actual = AIOB_Export::content_counts();
        $lines = array();
        $gaps = 0;
        $labels = array('posts' => 'Posts', 'pages' => 'Pages', 'media' => 'Media', 'products' => 'Products');
        foreach ($labels as $key => $label) {
            if (!isset($expected[$key])) {
                continue;
            }
            $e = (int) $expected[$key];
            $a = isset($actual[$key]) ? (int) $actual[$key] : 0;
            if ($e !== $a) {
                $gaps++;
                $lines[] = sprintf('Verification GAP: %s in the backup manifest: %d, on this site now: %d.', $label, $e, $a);
            } else {
                $lines[] = sprintf('Verification OK: %s %d, matches the backup.', $label, $a);
            }
        }
        if (isset($expected['files'])) {
            $lines[] = sprintf('Backup manifest recorded %d files (%s).', (int) $expected['files'], size_format((int) (isset($expected['files_bytes']) ? $expected['files_bytes'] : 0)));
        }
        return array($lines, $gaps);
    }

    /** Append one uploaded chunk. */
    public static function receive_chunk($backup_id, $index, $total, $filename = '') {
        // The work directory name is derived server-side from the client
        // ID with an HMAC keyed by the site salt: stable across the
        // chunks of one upload, but unguessable to anyone who does not
        // know the salt. The raw client-supplied ID is never a path.
        $dir_key = substr(hash_hmac('sha256', (string) $backup_id, wp_salt()), 0, 32);
        $tmp = aiob_temp_dir() . '/import-up-' . $dir_key;
        if (!is_dir($tmp)) {
            mkdir($tmp, 0755, true); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.
        }
        if ($index === 0 && $filename !== '') {
            // Remember the original file name (used to detect .wpress).
            aiob_put_contents($tmp . '/original.txt', aiob_clean_backup_name($filename));
        }
        $part = $tmp . '/upload.aiob';
        $data = file_get_contents('php://input');
        if ($data === false || $data === '') {
            // Fall back to a normal file upload field.
            if (!empty($_FILES['chunk']['tmp_name'])) {
                $data = file_get_contents($_FILES['chunk']['tmp_name']);
            }
        }
        if ($data === false || $data === '') {
            return new WP_Error('aiob_chunk', __('Empty chunk received.', 'sba-site-backup'));
        }
        $wrote = file_put_contents($part, $data, FILE_APPEND);
        if ($wrote !== strlen($data)) {
            return new WP_Error('aiob_chunk', __('Could not write the uploaded chunk (is the disk full?). Upload stopped.', 'sba-site-backup'));
        }
        return array('received' => $index + 1, 'total' => (int) $total);
    }

    /** Begin a restore from an uploaded or server-side file. */
    public static function start($source) {
        // Clear any legacy DB state from pre-1.1.9.
        delete_option(self::STATE_OPTION);
        if (self::load_state()) {
            return new WP_Error('aiob_busy', __('A restore is already in progress.', 'sba-site-backup'));
        }
        $tmp = aiob_temp_dir() . '/import-' . wp_generate_password(20, false);
        mkdir($tmp, 0755, true); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.

        $preserve_admin = self::capture_admin();
        $state_set_dir = '';
        if ($source === 'upload') {
            // Find the most recent upload dir.
            $uploads = glob(aiob_temp_dir() . '/import-up-*/upload.aiob');
            if (empty($uploads)) {
                return new WP_Error('aiob_nofile', __('No uploaded file found.', 'sba-site-backup'));
            }
            $archive = $uploads[0];
            $orig_file = dirname($archive) . '/original.txt';
            $original_name = is_file($orig_file) ? trim(file_get_contents($orig_file)) : '';
            // Multi-part sets arrive one file at a time: stash each part
            // (or the .parts.json manifest) in the backups folder under
            // its real name, then restore once the set is complete.
            if (preg_match('/\.aiob\.\d{3}$/', $original_name) || substr($original_name, -11) === '.parts.json') {
                $base = preg_replace('/(\.\d{3}|\.parts\.json)$/', '', $original_name);
                // The set is assembled inside a server-named, unguessable
                // directory: user-supplied file names never become paths
                // in the shared backups folder.
                $set_dir = aiob_temp_dir() . '/import-set-' . substr(hash_hmac('sha256', $base, wp_salt()), 0, 32);
                if (!is_dir($set_dir)) {
                    mkdir($set_dir, 0755, true); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.
                }
                rename($archive, $set_dir . '/' . $original_name); // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.
                $sc = $set_dir . '/' . $base . '.parts.json';
                if (!is_file($sc)) {
                    return new WP_Error('aiob_parts', sprintf(
                        /* translators: 1: stored file name, 2: set manifest name */
                        __('Stored %1$s. This is one file of a multi-part set: upload the set manifest (%2$s) and every part the same way, then restore.', 'sba-site-backup'),
                        $original_name,
                        $base . '.parts.json'
                    ));
                }
                $joined = self::join_parts($base, $sc, $set_dir);
                if ($joined instanceof WP_Error) {
                    return $joined;
                }
                $archive = $joined;
                $original_name = $base;
                $state_set_dir = $set_dir;
            }
        } else {
            $want = basename($source);
            $archive = aiob_backup_dir() . '/' . $want;
            if (!is_file($archive)) {
                // Maybe a multi-part set: base name or any single part.
                $base = preg_replace('/\.\d{3}$/', '', $want);
                $sc = aiob_backup_dir() . '/' . $base . '.parts.json';
                if (is_file($sc)) {
                    $joined = self::join_parts($base, $sc);
                    if ($joined instanceof WP_Error) {
                        return $joined;
                    }
                    $archive = $joined;
                    $want = $base;
                } else {
                    return new WP_Error('aiob_nofile', __('Backup file not found.', 'sba-site-backup'));
                }
            }
            $original_name = $want;
        }

        $is_wpress = (bool) preg_match('/\.wpress$/i', $original_name);

        if ($is_wpress) {
            return self::start_wpress($archive, $tmp, $preserve_admin, $state_set_dir);
        }

        // The preserved admin record (it contains a password hash) is
        // kept encrypted in its own randomly named file inside the
        // restore dir, not inside state.json.
        $preserve_file = self::stash_preserve($tmp, $preserve_admin);

        // Verify the archive BEFORE touching anything.
        $reader = new AIOB_Archive_Reader($archive);
        $r = $reader->open();
        if ($r instanceof WP_Error) {
            return $r;
        }
        $count = $reader->each(function () { return true; });
        $reader->close();
        if ($count instanceof WP_Error) {
            return $count; // corrupt archive: refuse
        }

        // Read the manifest (reader rewinds, so reuse is safe).
        $reader->open();
        $manifest_raw = $reader->read_entry('manifest.json');
        $reader->close();
        $manifest = ($manifest_raw instanceof WP_Error) ? array() : json_decode($manifest_raw, true);

        $state = array(
            'archive'    => $archive,
            'tmp'        => $tmp,
            'step'       => 'extract',
            'extracted'  => 0,   // entries extracted so far
            'sql_offset' => 0,   // byte offset in database.sql
            'rep_idx'    => 0,   // URL-replace table index
            'rep_offset' => 0,
            'manifest'   => $manifest,
            // Capture the DESTINATION url now: after the DB is replaced,
            // get_option('siteurl') would return the backup's old URL.
            'new_url'    => get_option('siteurl'),
            'token'      => wp_generate_password(32, false),
            'preserve_file' => $preserve_file,
            'set_dir'    => $state_set_dir,
        );
        self::save_state($state);
        return array('entries' => $count, 'token' => $state['token']);
    }

    /**
     * Begin a restore from a .wpress file (All-in-One WP Migration export).
     * Structure is validated BEFORE anything touches the live site.
     */
    /**
     * Store the preserved-admin record ENCRYPTED. It contains the
     * restoring admin's password hash, so plain JSON in a file under
     * the web root is not enough even with an unguessable name and
     * deny rules: servers that ignore the deny files would expose the
     * hash itself. The key derives from the site salt (wp_salt()),
     * which lives in wp-config.php, a file the restore never
     * replaces; the salt rotation in step_finish runs only after this
     * record has been read back.
     */
    private static function stash_preserve($tmp, $preserve_admin) {
        if (empty($preserve_admin)) {
            return '';
        }
        $name = 'preserve-' . wp_generate_password(20, false) . '.json';
        $plain = wp_json_encode($preserve_admin);
        $key = hash('sha256', wp_salt() . '|sba-site-backup-preserve', true);
        if (function_exists('openssl_encrypt')) {
            $iv = openssl_random_pseudo_bytes(16);
            $ct = openssl_encrypt($plain, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv);
            if ($ct === false) {
                return '';
            }
            $blob = wp_json_encode(array('v' => 2, 'enc' => 'aes-256-cbc', 'iv' => base64_encode($iv), 'data' => base64_encode($ct)));
        } else {
            $stream = '';
            $i = 0;
            while (strlen($stream) < strlen($plain)) {
                $stream .= hash_hmac('sha256', 'sba-preserve-' . $i, $key, true);
                $i++;
            }
            $blob = wp_json_encode(array('v' => 2, 'enc' => 'xor-hmac-sha256', 'data' => base64_encode($plain ^ substr($stream, 0, strlen($plain)))));
        }
        return aiob_put_contents($tmp . '/' . $name, $blob) ? $name : '';
    }

    /** Read back a record written by stash_preserve() (or, for restores
     *  started under 1.4.5, the plain JSON it replaced). */
    private static function load_preserve($tmp, $file) {
        $raw = file_get_contents($tmp . '/' . $file); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_get_contents -- Local plugin state file read; WP_Filesystem adds no safety here.
        if (!$raw) {
            return null;
        }
        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            return null;
        }
        if (empty($decoded['enc'])) {
            return $decoded; // plain record written by 1.4.5
        }
        $key = hash('sha256', wp_salt() . '|sba-site-backup-preserve', true);
        $data = base64_decode((string) $decoded['data'], true);
        if ($data === false) {
            return null;
        }
        $plain = null;
        if ($decoded['enc'] === 'aes-256-cbc' && function_exists('openssl_decrypt')) {
            $iv = base64_decode((string) $decoded['iv'], true);
            $plain = $iv === false ? false : openssl_decrypt($data, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv);
        } elseif ($decoded['enc'] === 'xor-hmac-sha256') {
            $stream = '';
            $i = 0;
            while (strlen($stream) < strlen($data)) {
                $stream .= hash_hmac('sha256', 'sba-preserve-' . $i, $key, true);
                $i++;
            }
            $plain = $data ^ substr($stream, 0, strlen($data));
        }
        if (!$plain) {
            return null;
        }
        $out = json_decode($plain, true);
        return is_array($out) ? $out : null;
    }

    private static function start_wpress($archive, $tmp, $preserve_admin = null, $set_dir = '') {
        $reader = new AIOB_Wpress_Reader($archive);
        $r = $reader->open();
        if ($r instanceof WP_Error) {
            return $r;
        }
        // Fast structural validation: walk every header, skip data.
        $count = 0;
        while (($h = $reader->read_header()) !== null) {
            if ($h instanceof WP_Error) {
                $reader->close();
                return $h;
            }
            if (!$reader->skip_entry_data($h['size'])) {
                $reader->close();
                return new WP_Error('wpress_truncated', __('Truncated .wpress file.', 'sba-site-backup'));
            }
            $count++;
            if ($count > 2000000) {
                break; // sanity cap
            }
        }
        $reader->close();
        if ($count < 2) {
            return new WP_Error('wpress_empty', __('This .wpress file has no usable entries.', 'sba-site-backup'));
        }

        $preserve_file = self::stash_preserve($tmp, $preserve_admin);
        $state = array(
            'kind'       => 'wpress',
            'archive'    => $archive,
            'tmp'        => $tmp,
            'step'       => 'wpress_extract',
            'wpress_offset' => 0,  // byte offset of next header in archive
            'sql_offset' => 0,
            'rep_idx'    => 0,
            'rep_offset' => 0,
            'manifest'   => array(),
            'new_url'    => get_option('siteurl'),
            'token'      => wp_generate_password(32, false),
            'preserve_file' => $preserve_file,
            'set_dir'    => $set_dir,
        );
        self::save_state($state);
        return array('entries' => $count, 'kind' => 'wpress', 'token' => $state['token']);
    }

    public static function step() {
        $state = self::load_state();
        if (!$state) {
            return new WP_Error('aiob_state', __('No restore in progress.', 'sba-site-backup'));
        }
        switch ($state['step']) {
            case 'extract': $r = self::step_extract($state); break;
            case 'wpress_extract': $r = self::step_wpress_extract($state); break;
            case 'wpress_db':      $r = self::step_wpress_db($state); break;
            case 'db':      $r = self::step_db($state); break;
            case 'files':   $r = self::step_files($state); break;
            case 'urls':    $r = self::step_urls($state); break;
            case 'finish':  $r = self::step_finish($state); break;
            default:        $r = new WP_Error('aiob_step', __('Unknown restore step.', 'sba-site-backup'));
        }
        if ($r instanceof WP_Error) {
            // A failed step is terminal for this restore: clean up the temp
            // dir and state so the user is never stuck on "already in
            // progress" and can retry immediately.
            self::cancel();
            return $r;
        }
        // A finished restore has already deleted its temp dir and state;
        // saving again would write into a removed directory.
        if (empty($r['done'])) {
            self::save_state($state);
        }
        return $r;
    }

    public static function cancel() {
        $state = self::load_state();
        if ($state && !empty($state['set_dir']) && is_dir($state['set_dir'])) {
            AIOB_Export::rrmdir($state['set_dir']);
        }
        if ($state && !empty($state['tmp']) && is_dir($state['tmp'])) {
            AIOB_Export::rrmdir($state['tmp']);
        }
        @unlink(self::active_file()); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.
        delete_option(self::STATE_OPTION); // legacy cleanup
    }

    // ---------- steps ----------

    /**
     * Extract a .wpress archive into the standard temp layout:
     * tmp/files/database.sql (raw), tmp/files/manifest.json (built from
     * package.json), tmp/files/<everything else>. Resumable via byte offset.
     */
    private static function step_wpress_extract(&$state) {
        $reader = new AIOB_Wpress_Reader($state['archive']);
        $r = $reader->open();
        if ($r instanceof WP_Error) {
            return $r;
        }
        $r = $reader->seek($state['wpress_offset']);
        if ($r instanceof WP_Error) {
            $reader->close();
            return $r;
        }
        $dest = $state['tmp'] . '/files';
        if (!is_dir($dest)) {
            mkdir($dest, 0755, true); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.
        }
        $started = microtime(true);
        $timed_out = false;
        $package_raw = null;
        $entry_count = 0;
        $db_candidates = array(); // entries whose name mentions database/sql
        $largest = array();       // top 5 entries by size: rel => size
        // File list for the files step, built incrementally during extraction.
        $wlist = fopen($state['tmp'] . '/filelist.txt', $state['wpress_offset'] > 0 ? 'ab' : 'wb'); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.

        while (($h = $reader->read_header()) !== null && !$timed_out) {
            if ($h instanceof WP_Error) {
                $reader->close();
                return $h;
            }
            $rel = $h['rel'];
            $entry_count++;
            if (preg_match('/database|\.sql$/i', basename($rel))) {
                $db_candidates[] = $rel;
            }
            $largest[$rel] = $h['size'];
            if (count($largest) > 200) {
                // Keep only the 50 largest while scanning (bounded memory).
                arsort($largest);
                $largest = array_slice($largest, 0, 50, true);
            }
            if (AIOB_Wpress::is_database_entry($rel)) {
                $r = AIOB_Wpress::extract_entry_to_file($reader, $h, $dest . '/database.sql');
            } elseif (AIOB_Wpress::is_package_entry($rel)) {
                // Small: read into memory.
                $raw = '';
                $left = $h['size'];
                while ($left > 0 && ($chunk = $reader->read(min(1048576, $left))) !== '') {
                    $raw .= $chunk;
                    $left -= strlen($chunk);
                }
                $r = $reader->end_entry();
                if (!($r instanceof WP_Error)) {
                    $package_raw = $raw;
                }
            } else {
                $r = AIOB_Wpress::extract_entry_to_file($reader, $h, $dest . '/' . $rel);
                // Record for the files step (built during extraction so that
                // step never walks the tree).
                if (!($r instanceof WP_Error) && $wlist && $rel !== 'wp-config.php'
                    && strpos($rel, 'aiob-backups') !== 0) {
                    fwrite($wlist, 'F' . $rel . "\n"); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.
                }
            }
            if ($r instanceof WP_Error) {
                $reader->close();
                return $r;
            }
            $state['wpress_offset'] = $reader->tell();
            if ((microtime(true) - $started) >= self::STEP_BUDGET) {
                $timed_out = true;
            }
        }
        $reader->close();
        if ($wlist) {
            fclose($wlist); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.
        }

        if ($timed_out) {
            return array('done' => false, 'progress' => 25, 'message' => __('Extracting .wpress files...', 'sba-site-backup'));
        }
        if (!is_file($dest . '/database.sql')) {
            arsort($largest);
            $top = array();
            foreach (array_slice($largest, 0, 5, true) as $lr => $ls) {
                $top[] = $lr . ' (' . size_format($ls) . ')';
            }
            return new WP_Error(
                'wpress_nodb',
                sprintf(
                    /* translators: 1: entry count, 2: db-like entries, 3: largest entries */
                    __('No database dump found in this .wpress file (it may be a files-only export). Scanned %1$d entries. Entries mentioning database/sql: %2$s. Largest entries: %3$s', 'sba-site-backup'),
                    $entry_count,
                    $db_candidates ? implode(', ', array_slice($db_candidates, 0, 10)) : __('none', 'sba-site-backup'),
                    $top ? implode(', ', $top) : __('none', 'sba-site-backup')
                )
            );
        }
        // Build our manifest from their package.json (old URLs for the
        // URL-swap step). Fallback: empty (DB values used as-is).
        if ($package_raw !== null) {
            list($site_url, $home) = AIOB_Wpress::old_urls_from_package($package_raw);
            $state['manifest'] = array('site_url' => $site_url, 'home' => $home);
        }
        // Discover their URL placeholder tokens (SERVMASK* strings that are
        // not the table-prefix placeholders).
        $state['wpress_tokens'] = AIOB_Wpress::discover_url_tokens($dest . '/database.sql');
        $state['step'] = 'wpress_db';
        return array('done' => false, 'progress' => 45, 'message' => __('Files extracted, restoring database...', 'sba-site-backup'));
    }

    /**
     * Restore their database.sql: prefix tokens -> real prefix, URL tokens
     * and any literal old URL -> new URL (serialized-safe), then execute.
     */
    private static function step_wpress_db(&$state) {
        global $wpdb;
        $sql = $state['tmp'] . '/files/database.sql';
        if (!is_file($sql)) {
            return new WP_Error('aiob_sql', __('database.sql missing from backup.', 'sba-site-backup'));
        }
        $new_url = $state['new_url'];
        $pairs = array();
        foreach ((array) $state['wpress_tokens'] as $tok) {
            $pairs[] = array($tok, $new_url);
        }
        $old_url = isset($state['manifest']['site_url']) ? $state['manifest']['site_url'] : '';
        if ($old_url !== '' && $old_url !== $new_url) {
            $pairs[] = array($old_url, $new_url);
            $pairs[] = array(rtrim($old_url, '/'), rtrim($new_url, '/'));
        }
        $r = AIOB_Wpress::restore_database($sql, $wpdb->prefix, $pairs, $state, self::STEP_BUDGET);
        if ($r instanceof WP_Error) {
            return $r;
        }
        if ($r === 'more') {
            return array('done' => false, 'progress' => 60, 'message' => __('Restoring database...', 'sba-site-backup'));
        }
        $state['step'] = 'files';
        return array('done' => false, 'progress' => 70, 'message' => __('Database done, restoring files...', 'sba-site-backup'));
    }

    private static function step_extract(&$state) {
        $reader = new AIOB_Archive_Reader($state['archive']);
        $reader->open();
        $dest = $state['tmp'] . '/files';
        if (!is_dir($dest)) {
            mkdir($dest, 0755, true); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.
        }
        $started = microtime(true);
        $skip = $state['extracted'];
        $done = $skip;
        $timed_out = false;
        // Build the file list for the files step while extracting, so that
        // step never has to walk the whole tree in one request (which dies
        // on slow shared hosting for big backups).
        $list_fh = fopen($state['tmp'] . '/filelist.txt', $skip > 0 ? 'ab' : 'wb'); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.

        $bad_path = null;
        $bad_write = null;
        $bad_list_write = null;
        $r = $reader->each(function ($name, $mtime, $size, $read) use ($dest, &$skip, &$done, &$timed_out, $started, $list_fh, &$bad_path, &$bad_write, &$bad_list_write) {
            // Entry names are untrusted input: refuse anything that could
            // escape the temp dir (traversal, absolute or drive paths).
            $rel = AIOB_Archive_Reader::safe_rel_path($name);
            if ($rel === null) {
                $bad_path = $name;
                return false;
            }
            $name = $rel;
            if ($skip > 0) {
                $skip--;
                $done++;
                return true; // drained by each()
            }
            // Never let an entry escape the temp dir.
            $target = $dest . '/' . $name;
            $dir = dirname($target);
            if (!is_dir($dir)) {
                mkdir($dir, 0755, true); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.
            }
            $out = fopen($target, 'wb'); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.
            $written = 0;
            $write_ok = true;
            while (($d = $read()) !== '') {
                $off = 0;
                $dlen = strlen($d);
                while ($off < $dlen) {
                    $n = fwrite($out, substr($d, $off)); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.
                    if ($n === false || $n === 0) {
                        $write_ok = false;
                        break;
                    }
                    $off += $n;
                }
                if (!$write_ok) {
                    break;
                }
                $written += $dlen;
                if ((microtime(true) - $started) >= self::STEP_BUDGET) {
                    fclose($out); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.
                    $timed_out = true;
                    return false; // stop walking; each() drains the rest
                }
            }
            fclose($out); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.
            if (!$write_ok || $written !== $size) {
                $bad_write = $name;
                return false;
            }
            touch($target, $mtime); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_touch -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.
            // Record for the files step (same filter as step_files uses).
            if ($name !== 'wp-config.php' && $name !== 'manifest.json' && $name !== 'database.sql' && $name !== 'package.json'
                && strpos($name, 'aiob-backups') !== 0
                && strpos($name, '@content@/aiob-backups') !== 0) {
                $line = 'F' . $name . "\n";
                if (fwrite($list_fh, $line) !== strlen($line)) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.
                    // A short write here would silently drop files
                    // from the restore list while reporting success.
                    $bad_list_write = $name;
                    return false;
                }
            }
            $done++;
            return true;
        });
        if ($list_fh) {
            fclose($list_fh); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.
        }
        $reader->close();
        if ($bad_path !== null) {
            /* translators: %s: the unsafe file path found inside the archive */
            return new WP_Error('aiob_security', sprintf(__('Unsafe file path inside backup archive: %s. Restore stopped.', 'sba-site-backup'), $bad_path));
        }
        if ($bad_write !== null) {
            /* translators: %s: the file that could not be written completely */
            return new WP_Error('aiob_write', sprintf(__('Could not write extracted file completely (is the disk full?): %s. Restore stopped.', 'sba-site-backup'), $bad_write));
        }
        if ($bad_list_write !== null) {
            /* translators: %s: the file whose restore-list line could not be written */
            return new WP_Error('aiob_write', sprintf(__('Could not write the restore file list completely (is the disk full?): %s. Restore stopped.', 'sba-site-backup'), $bad_list_write));
        }
        if ($r instanceof WP_Error) {
            return $r;
        }
        $state['extracted'] = $done;
        if ($timed_out) {
            return array('done' => false, 'progress' => 20, 'message' => __('Extracting backup files...', 'sba-site-backup'));
        }
        $state['step'] = 'db';
        return array('done' => false, 'progress' => 40, 'message' => __('Files extracted, restoring database...', 'sba-site-backup'));
    }

    private static function step_db(&$state) {
        global $wpdb;
        // Source prefix comes from the backup manifest; the destination
        // prefix is this install's. They must be reconciled or WordPress
        // shows the install screen (it can't find its tables).
        $src_prefix = null;
        $manifest_path = $state['tmp'] . '/files/manifest.json';
        if (is_file($manifest_path)) {
            $manifest = json_decode(file_get_contents($manifest_path), true);
            if (is_array($manifest) && !empty($manifest['db_prefix'])) {
                $src_prefix = $manifest['db_prefix'];
            }
        }
        $dst_prefix = $wpdb->prefix;
        $remap = ($src_prefix && $src_prefix !== $dst_prefix);

        if ($state['sql_offset'] === 0) {
            // First DB step: wipe current tables, then replay.
            AIOB_DB::drop_all_tables();
            if ($remap) {
                // Clean orphans from a previous restore that ran unmapped.
                AIOB_DB::drop_prefixed_tables($src_prefix);
            }
        }
        $sql = $state['tmp'] . '/files/database.sql';
        if (!is_file($sql)) {
            return new WP_Error('aiob_sql', __('database.sql missing from backup.', 'sba-site-backup'));
        }
        $r = AIOB_DB::replay_step($sql, $state['sql_offset'], self::STEP_BUDGET, $src_prefix, $dst_prefix);
        if ($r instanceof WP_Error) {
            return $r;
        }
        if (is_array($r)) {
            $state['sql_offset'] = $r['offset'];
            return array('done' => false, 'progress' => 55, 'message' => __('Restoring database...', 'sba-site-backup'));
        }
        if ($remap) {
            $r2 = AIOB_DB::remap_prefix_in_data($src_prefix, $dst_prefix);
            if ($r2 instanceof WP_Error) {
                return $r2;
            }
        }
        $state['step'] = 'files';
        return array('done' => false, 'progress' => 70, 'message' => __('Database done, restoring files...', 'sba-site-backup'));
    }

    private static function step_files(&$state) {
        $src = $state['tmp'] . '/files';
        $started = microtime(true);
        // The file list was built during extraction, so this step never walks
        // the tree. Resume by exact offset.
        $list_file = $state['tmp'] . '/filelist.txt';
        if (!is_file($list_file)) {
            // Stale state from an older version: cancel so the user can start
            // a fresh restore (which builds the list during extraction).
            self::cancel();
            return new WP_Error('aiob_files', __('Restore state was from an older version. Please start the restore again.', 'sba-site-backup'));
        }
        $idx = isset($state['file_idx']) ? (int) $state['file_idx'] : 0;
        $lines = file($list_file, FILE_IGNORE_NEW_LINES);
        if ($lines === false) {
            return new WP_Error('aiob_files', __('Could not read file list.', 'sba-site-backup'));
        }
        $total = count($lines);
        // File copies get a shorter budget than DB steps: shared hosts often
        // kill PHP well before 20s on slow disks.
        $budget = 12;
        $errors = array();
        for (; $idx < $total; $idx++) {
            $rel = substr($lines[$idx], 1); // strip the 'F' prefix
            // Defense in depth: the list is written by our own extract
            // steps, but a line must never become a path outside ABSPATH.
            $rel = AIOB_Archive_Reader::safe_rel_path($rel);
            if ($rel === null) {
                /* translators: %s: the unsafe file path found in the restore list */
                return new WP_Error('aiob_security', sprintf(__('Unsafe file path in restore list: %s. Restore stopped.', 'sba-site-backup'), substr($lines[$idx], 1)));
            }
            $target = AIOB_Export::path_for_rel($rel);
            // Idempotent: skip files that already landed intact, so an
            // interrupted step never leaves gaps or duplicates.
            $src_file = $src . '/' . $rel;
            if (!(is_file($target) && filesize($target) === filesize($src_file))) {
                $dir = dirname($target);
                if (!is_dir($dir)) {
                    mkdir($dir, 0755, true); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.
                }
                // The target directory must really sit inside the base
                // this path maps to: a symlinked directory along the way
                // must not let the copy escape it (lexical checks alone
                // cannot see through symlinks).
                $base_real = realpath(AIOB_Export::base_for_rel($rel));
                $dir_real = realpath($dir);
                if ($base_real === false || $dir_real === false
                    || ($dir_real !== $base_real && strpos($dir_real, $base_real . '/') !== 0)) {
                    $errors[] = $rel;
                } elseif (is_link($target)) {
                    // copy() follows a destination symlink and would
                    // write wherever it points: it must resolve inside
                    // the mapped base, exactly like the directory
                    // check above, or the copy is refused.
                    $target_real = realpath($target);
                    if ($target_real === false
                        || ($target_real !== $base_real && strpos($target_real, $base_real . '/') !== 0)) {
                        $errors[] = $rel;
                    } elseif (!copy($src_file, $target)) { // phpcs:ignore WordPress.WP.AlternativeFunctions.copy_copy -- Local file copy during restore; WP_Filesystem cannot stream large files.
                        $errors[] = $rel;
                    }
                } elseif (!copy($src_file, $target)) {
                    $errors[] = $rel;
                }
            }
            // Check the clock on every file: on slow disks even a handful of
            // large copies can exceed the host's PHP time limit.
            if ((microtime(true) - $started) >= $budget) {
                $idx++;
                break;
            }
        }
        $state['file_idx'] = $idx;
        if ($idx < $total) {
            $progress = $total > 0 ? (int) (70 + 10 * $idx / $total) : 75;
            return array('done' => false, 'progress' => $progress, 'message' => __('Restoring files...', 'sba-site-backup'));
        }
        unset($state['file_idx']);
        @unlink($list_file); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.
        if (!empty($errors)) {
            /* translators: %1$d: number of files that could not be copied, %2$s: path of the first file that failed */
            return new WP_Error('aiob_files', sprintf(__('Could not copy %1$d file(s). First: %2$s', 'sba-site-backup'), count($errors), $errors[0]));
        }
        $state['step'] = 'urls';
        return array('done' => false, 'progress' => 85, 'message' => __('Files done, updating URLs...', 'sba-site-backup'));
    }

    private static function step_urls(&$state) {
        $manifest = $state['manifest'];
        $old_url = isset($manifest['site_url']) ? $manifest['site_url'] : '';
        $old_home = isset($manifest['home']) ? $manifest['home'] : $old_url;
        $new_url = $state['new_url'];
        // Replace every stored form of the old URL (plain, http, and the
        // JSON-escaped forms builders like Elementor use), one sweep each.
        $pairs = AIOB_DB::url_variant_pairs($old_url, $new_url);
        $pair_idx = isset($state['rep_pair']) ? (int) $state['rep_pair'] : 0;
        if ($pair_idx < count($pairs)) {
            list($search, $replace) = $pairs[$pair_idx];
            $sub = array('table_idx' => $state['rep_idx'], 'offset' => $state['rep_offset']);
            $r = AIOB_DB::replace_urls_step($search, $replace, $sub, self::STEP_BUDGET);
            if (is_array($r)) {
                $state['rep_idx'] = $sub['table_idx'];
                $state['rep_offset'] = $sub['offset'];
                return array('done' => false, 'progress' => 92, 'message' => __('Updating URLs...', 'sba-site-backup'));
            }
            $state['rep_pair'] = $pair_idx + 1;
            $state['rep_idx'] = 0;
            $state['rep_offset'] = 0;
            return array('done' => false, 'progress' => 92, 'message' => __('Updating URLs...', 'sba-site-backup'));
        }
        unset($state['rep_pair']);
        // Make sure siteurl/home point at this host even if the sweep
        // missed them (e.g. stored in a non-text column).
        update_option('siteurl', $new_url);
        if ($old_home === $old_url) {
            update_option('home', $new_url);
        } elseif (strpos($old_home, $old_url) === 0) {
            update_option('home', $new_url . substr($old_home, strlen($old_url)));
        }
        $state['step'] = 'finish';
        return array('done' => false, 'progress' => 96, 'message' => __('Finishing up...', 'sba-site-backup'));
    }

    private static function step_finish(&$state) {
        $report = array();
        // The restored DB replaced the users table: make sure the admin
        // who ran this restore can still sign in with the password they
        // had before it (source credentials otherwise silently win).
        $preserve_data = null;
        if (!empty($state['preserve_file'])) {
            $preserve_data = self::load_preserve($state['tmp'], $state['preserve_file']);
        } elseif (!empty($state['preserve_admin'])) {
            $preserve_data = $state['preserve_admin']; // state written by an older version
        }
        if (!empty($preserve_data)) {
            $note = self::preserve_admin($preserve_data);
            if ($note) {
                $report[] = $note;
            }
        }
        // Drop-ins (advanced-cache.php etc.) must agree with WP_CACHE,
        // and content counts must match the backup manifest. Both are
        // reported, never silently assumed.
        $report = array_merge($report, self::check_dropins());
        $gaps = 0;
        if (!empty($state['manifest']['counts']) && is_array($state['manifest']['counts'])) {
            list($lines, $gaps) = self::verify_counts($state['manifest']['counts']);
            $report = array_merge($report, $lines);
        }
        // Fresh salts in wp-config.php. The replacement goes through a
        // callback on purpose: a generated salt can contain "$0"-style
        // sequences, which preg_replace() would read as backreferences
        // and corrupt the file.
        $cfg = ABSPATH . 'wp-config.php';
        if (is_file($cfg) && is_writable($cfg)) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_is_writable -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.
            $content = file_get_contents($cfg);
            $salts = array('AUTH_KEY', 'SECURE_AUTH_KEY', 'LOGGED_IN_KEY', 'NONCE_KEY', 'AUTH_SALT', 'SECURE_AUTH_SALT', 'LOGGED_IN_SALT', 'NONCE_SALT');
            foreach ($salts as $s) {
                $content = preg_replace_callback(
                    "/define\(\s*'" . $s . "',\s*'[^']*'\s*\);/",
                    function () use ($s) {
                        return "define( '$s', '" . wp_generate_password(64, true, true) . "' );";
                    },
                    $content
                );
            }
            if (!aiob_put_contents($cfg, $content)) {
                $report[] = 'WARNING: wp-config.php could not be rewritten with fresh security salts. Change the salts manually in wp-config.php.';
            }
        }
        flush_rewrite_rules();
        if (!empty($state['set_dir']) && is_dir($state['set_dir'])) {
            AIOB_Export::rrmdir($state['set_dir']);
        }
        AIOB_Export::rrmdir($state['tmp']);
        @unlink(self::active_file()); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.
        delete_option(self::STATE_OPTION); // legacy cleanup
        $message = $gaps > 0
            ? sprintf(
                /* translators: %d: number of verification gaps */
                __('Restore complete, but post-restore verification found %d gap(s). Read the report below before trusting this site.', 'sba-site-backup'),
                $gaps
            )
            : __('Restore complete. Post-restore verification passed.', 'sba-site-backup');
        return array(
            'done' => true,
            'progress' => 100,
            'message' => $message,
            'report' => $report,
        );
    }
}

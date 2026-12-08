<?php
if (!defined('ABSPATH')) exit;

if (!class_exists('WP_Filesystem_Base')) {
    require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-base.php';
}

class WPMM_File_Guard {

    const OPTION_ENABLED_TIER2 = 'wpmm_file_guard_tier2_enabled';
    const OPTION_BLOCKED_LOG = 'wpmm_file_guard_blocked_writes';

public static function is_sensitive_path($path) {
        $normalized = wp_normalize_path($path);
        $abspath = wp_normalize_path(ABSPATH);

if (defined('WPMM_PLUGIN_DIR') && strpos($normalized, wp_normalize_path(WPMM_PLUGIN_DIR)) === 0) {
            return 'Write to this security plugin\'s own files - blocked to prevent malware from disabling or tampering with its own detection';
        }

if (preg_match('#/wp-content/uploads/.*\.(php\d?|phtml|phar)$#i', $normalized)) {
            return 'PHP file in uploads/ - uploads should only ever contain media';
        }

if (basename($normalized) === 'wp-config.php') {
            return 'Direct write to wp-config.php';
        }

if ($normalized === $abspath . 'index.php') {
            return 'Direct write to the site\'s root index.php';
        }

if ($normalized === $abspath . '.htaccess') {
            return 'Direct write to the site\'s root .htaccess';
        }
        return false;
    }

public static function is_legitimate_update_context() {
        if (defined('WP_INSTALLING') && WP_INSTALLING) return true;
        if (function_exists('get_current_screen')) {
            $screen = get_current_screen();
            if ($screen && in_array($screen->id, ['update', 'update-core', 'plugins', 'themes'], true)) return true;
        }

if (function_exists('current_action') && in_array(current_action(), ['wp_maybe_auto_update', 'automatic_updates_complete'], true)) return true;
        return (bool) apply_filters('wpmm_file_guard_allow_write', false);
    }

    public static function record_and_respond($path, $reason, $blocked) {
        $entry = [
            'path'      => $path,
            'reason'    => $reason,
            'blocked'   => $blocked,
            'time'      => current_time('mysql', true),
            'backtrace' => self::summarize_caller(),
        ];
        $log = get_option(self::OPTION_BLOCKED_LOG, []);
        array_unshift($log, $entry);
        update_option(self::OPTION_BLOCKED_LOG, array_slice($log, 0, 100));

        if (class_exists('WPMM_Activity_Log')) {
            WPMM_Activity_Log::log($blocked ? 'file_write_blocked' : 'file_write_flagged', $path, $reason . ' (caller: ' . $entry['backtrace'] . ')');
        }
        if ($blocked && class_exists('WPMM_Notifications')) {
            WPMM_Notifications::notify('malware_detected', "Blocked a suspicious file write to $path - $reason", 'critical');
        }
    }

protected static function summarize_caller() {
        $trace = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 20);
        $wp_content = defined('WP_CONTENT_DIR') ? wp_normalize_path(WP_CONTENT_DIR) : '';

        foreach ($trace as $frame) {
            if (empty($frame['file'])) continue;
            $file = wp_normalize_path($frame['file']);

if (strpos($file, wp_normalize_path(WPMM_PLUGIN_DIR)) === 0) continue;

            $relative = str_replace(wp_normalize_path(ABSPATH), '', $file);
            $line = isset($frame['line']) ? ':' . $frame['line'] : '';
            $location = $relative . $line;

            if ($wp_content && strpos($file, $wp_content . '/plugins/') === 0) {
                return 'Plugin (' . explode('/', str_replace($wp_content . '/plugins/', '', $file))[0] . '): ' . $location;
            }
            if ($wp_content && strpos($file, $wp_content . '/mu-plugins/') === 0) {
                return 'Must-Use Plugin: ' . $location;
            }
            if ($wp_content && strpos($file, $wp_content . '/themes/') === 0) {
                return 'Theme (' . explode('/', str_replace($wp_content . '/themes/', '', $file))[0] . '): ' . $location;
            }
            return 'WordPress Core file: ' . $location;
        }
        return 'Unknown (no calling file could be identified)';
    }

    public static function get_recent_blocks($limit = 50) {
        return array_slice(get_option(self::OPTION_BLOCKED_LOG, []), 0, $limit);
    }

    public static function is_tier2_enabled() {
        return (bool) get_option(self::OPTION_ENABLED_TIER2, false);
    }

    public static function init() {
        add_action('admin_post_wpmm_toggle_file_guard_tier2', [__CLASS__, 'handle_toggle_tier2']);

add_filter('upgrader_pre_install', function ($response, $extra = []) {
            self::maybe_wrap_wp_filesystem();
            return $response;
        }, 10, 2);
        add_action('admin_init', [__CLASS__, 'maybe_wrap_wp_filesystem'], 1);

if (self::is_tier2_enabled()) {
            self::register_stream_wrapper();
        }
    }

public static function maybe_wrap_wp_filesystem() {
        global $wp_filesystem;
        if ($wp_filesystem instanceof WP_Filesystem_Base && !($wp_filesystem instanceof WPMM_Filesystem_Guard)) {
            $wp_filesystem = new WPMM_Filesystem_Guard($wp_filesystem);
        }
    }

    protected static function register_stream_wrapper() {
        if (in_array('file', stream_get_wrappers(), true)) {
            stream_wrapper_unregister('file');
        }
        stream_wrapper_register('file', 'WPMM_Stream_Guard');
    }

    public static function handle_toggle_tier2() {
        if (!current_user_can('manage_options')) wp_die('You do not have permission to do this.');
        check_admin_referer('wpmm_toggle_file_guard_tier2');
        update_option(self::OPTION_ENABLED_TIER2, isset($_POST['enabled']));
        wp_safe_redirect(admin_url('admin.php?page=wpmm-security-hub&tab=configuration&saved=1'));
        exit;
    }
}

class WPMM_Filesystem_Guard {
    protected $real;
    public $method;
    public $errors;

    public function __construct($real_filesystem) {
        $this->real = $real_filesystem;
        $this->method = $real_filesystem->method ?? 'guard';
        $this->errors = $real_filesystem->errors ?? new WP_Error();
    }

    public function put_contents($file, $contents, $mode = false) {
        $sensitive_reason = WPMM_File_Guard::is_sensitive_path($file);
        if ($sensitive_reason && !WPMM_File_Guard::is_legitimate_update_context()) {
            WPMM_File_Guard::record_and_respond($file, $sensitive_reason, true);
            return false;
        }
        return $this->real->put_contents($file, $contents, $mode);
    }

public function __call($name, $args) {
        return call_user_func_array([$this->real, $name], $args);
    }
    public function __get($name) { return $this->real->$name; }
    public function __set($name, $value) { $this->real->$name = $value; }
    public function __isset($name) { return isset($this->real->$name); }
}

// phpcs:disable WordPress.WP.AlternativeFunctions -- This is a PHP stream wrapper: it must call the native file functions it wraps; WP_Filesystem cannot be used here.
class WPMM_Stream_Guard {
    public $context;
    protected $handle;
    protected $dir_handle;

    protected function strip_protocol($path) {
        return preg_replace('#^file://#i', '', $path);
    }

    protected function restore() {
        stream_wrapper_restore('file');
    }
    protected function reguard() {
        stream_wrapper_unregister('file');
        stream_wrapper_register('file', 'WPMM_Stream_Guard');
    }

    public function stream_open($path, $mode, $options, &$opened_path) {
        $real_path = $this->strip_protocol($path);
        $is_write_mode = strpbrk($mode, 'wax+c') !== false;

        if ($is_write_mode) {
            $reason = WPMM_File_Guard::is_sensitive_path($real_path);
            if ($reason && !WPMM_File_Guard::is_legitimate_update_context()) {
                WPMM_File_Guard::record_and_respond($real_path, $reason, true);
                return false;
            }
        }

        $this->restore();
        $use_path = (bool) ($options & STREAM_USE_PATH);
        $this->handle = ($options & STREAM_REPORT_ERRORS) ? fopen($real_path, $mode, $use_path) : @fopen($real_path, $mode, $use_path);
        $this->reguard();

        return $this->handle !== false;
    }

    public function stream_read($count) { return fread($this->handle, $count); }
    public function stream_write($data) { return fwrite($this->handle, $data); }
    public function stream_eof() { return feof($this->handle); }
    public function stream_flush() { return fflush($this->handle); }
    public function stream_seek($offset, $whence = SEEK_SET) { return fseek($this->handle, $offset, $whence) === 0; }
    public function stream_tell() { return ftell($this->handle); }
    public function stream_stat() { return fstat($this->handle); }
    public function stream_lock($operation) { return $operation ? flock($this->handle, $operation) : true; }
    public function stream_truncate($new_size) { return ftruncate($this->handle, $new_size); }
    public function stream_set_option($option, $arg1, $arg2) { return false; }
    public function stream_close() { fclose($this->handle); }

    public function url_stat($path, $flags) {
        $real_path = $this->strip_protocol($path);
        $this->restore();
        $result = ($flags & STREAM_URL_STAT_LINK) ? @lstat($real_path) : @stat($real_path);
        $this->reguard();
        return $result;
    }

    public function unlink($path) {
        $real_path = $this->strip_protocol($path);
        $this->restore();
        $result = unlink($real_path);
        $this->reguard();
        return $result;
    }

    public function rename($from, $to) {
        $real_to = $this->strip_protocol($to);
        $reason = WPMM_File_Guard::is_sensitive_path($real_to);
        if ($reason && !WPMM_File_Guard::is_legitimate_update_context()) {
            WPMM_File_Guard::record_and_respond($real_to, "Renamed/moved into a sensitive path ($reason)", true);
            return false;
        }
        $this->restore();
        $result = rename($this->strip_protocol($from), $real_to);
        $this->reguard();
        return $result;
    }

    public function mkdir($path, $mode, $options) {
        $this->restore();
        $result = mkdir($this->strip_protocol($path), $mode, (bool) ($options & STREAM_MKDIR_RECURSIVE));
        $this->reguard();
        return $result;
    }

    public function rmdir($path, $options) {
        $this->restore();
        $result = rmdir($this->strip_protocol($path));
        $this->reguard();
        return $result;
    }

    public function dir_opendir($path, $options) {
        $this->restore();
        $this->dir_handle = opendir($this->strip_protocol($path));
        $this->reguard();
        return $this->dir_handle !== false;
    }
    public function dir_readdir() {
        $this->restore();
        $result = readdir($this->dir_handle);
        $this->reguard();
        return $result;
    }
    public function dir_rewinddir() {
        $this->restore();
        rewinddir($this->dir_handle);
        $this->reguard();
        return true;
    }
    public function dir_closedir() {
        $this->restore();
        closedir($this->dir_handle);
        $this->reguard();
        return true;
    }
}
// phpcs:enable WordPress.WP.AlternativeFunctions

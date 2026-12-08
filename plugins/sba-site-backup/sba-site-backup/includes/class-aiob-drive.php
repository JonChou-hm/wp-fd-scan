<?php
/**
 * Optional Google Drive destination for SBA Site Backup.
 *
 * The site owner connects their own Google account (OAuth 2.0) on the
 * Settings page. Finished backups are uploaded with the resumable upload
 * protocol in 8MB chunks, so multi-GB archives work. Tokens are stored
 * encrypted in the options table.
 */

if (!defined('ABSPATH')) {
    exit;
}

class AIOB_Drive {

    const TOKEN_OPTION = 'aiob_drive_tokens';
    const CHUNK = 8388608; // 8MB

    public static function is_configured() {
        return (bool) (get_option('aiob_drive_client_id') && get_option('aiob_drive_client_secret'));
    }

    public static function is_connected() {
        $t = self::get_tokens();
        return !empty($t['refresh_token']);
    }

    public static function redirect_uri() {
        return admin_url('admin.php?page=aiob-settings');
    }

    public static function auth_url() {
        $params = array(
            'client_id'     => get_option('aiob_drive_client_id'),
            'redirect_uri'  => self::redirect_uri(),
            'response_type' => 'code',
            'scope'         => 'https://www.googleapis.com/auth/drive.file',
            'access_type'   => 'offline',
            'prompt'        => 'consent',
            'state'         => wp_create_nonce('aiob_drive_oauth'),
        );
        return 'https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query($params);
    }

    /**
     * Handle the OAuth callback: Google redirects to our settings page with
     * ?code=...&state=... The state carries our nonce (CSRF protection).
     */
    public static function maybe_handle_oauth_callback() {
        if (!is_admin() || empty($_GET['page']) || $_GET['page'] !== 'aiob-settings') {
            return;
        }
        if (empty($_GET['code']) || empty($_GET['state'])) {
            return;
        }
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Permission denied.', 'sba-site-backup'));
        }
        if (!wp_verify_nonce(sanitize_text_field(wp_unslash($_GET['state'])), 'aiob_drive_oauth')) {
            wp_die(esc_html__('Invalid OAuth state.', 'sba-site-backup'));
        }
        $code = sanitize_text_field(wp_unslash($_GET['code']));
        $resp = wp_remote_post('https://oauth2.googleapis.com/token', array(
            'timeout' => 30,
            'body'    => array(
                'code'          => $code,
                'client_id'     => get_option('aiob_drive_client_id'),
                'client_secret' => get_option('aiob_drive_client_secret'),
                'redirect_uri'  => self::redirect_uri(),
                'grant_type'    => 'authorization_code',
            ),
        ));
        if (is_wp_error($resp)) {
            add_settings_error('aiob', 'drive', __('Google connection failed.', 'sba-site-backup'));
            return;
        }
        $data = json_decode(wp_remote_retrieve_body($resp), true);
        if (empty($data['refresh_token'])) {
            add_settings_error('aiob', 'drive', __('Google did not return a refresh token. Try disconnecting the app at myaccount.google.com first.', 'sba-site-backup'));
            return;
        }
        self::save_tokens($data);
        wp_safe_redirect(add_query_arg('aiob_drive', 'connected', self::redirect_uri()));
        exit;
    }

    // ---------- tokens ----------

    private static function enc_key() {
        return defined('AUTH_KEY') ? AUTH_KEY : 'aiob-fallback-key';
    }

    private static function save_tokens($data) {
        $raw = wp_json_encode($data);
        $iv = random_bytes(16);
        $enc = openssl_encrypt($raw, 'AES-256-CBC', self::enc_key(), OPENSSL_RAW_DATA, $iv);
        update_option(self::TOKEN_OPTION, array(
            'iv'   => base64_encode($iv),
            'data' => base64_encode($enc),
        ), false);
    }

    private static function get_tokens() {
        $t = get_option(self::TOKEN_OPTION);
        if (empty($t['iv']) || empty($t['data'])) {
            return array();
        }
        $raw = openssl_decrypt(
            base64_decode($t['data']), 'AES-256-CBC', self::enc_key(), OPENSSL_RAW_DATA,
            base64_decode($t['iv'])
        );
        $data = json_decode($raw, true);
        return is_array($data) ? $data : array();
    }

    public static function disconnect() {
        delete_option(self::TOKEN_OPTION);
    }

    private static function access_token() {
        $t = self::get_tokens();
        if (empty($t['refresh_token'])) {
            return new WP_Error('aiob_drive', __('Google Drive is not connected.', 'sba-site-backup'));
        }
        // Refresh proactively; access tokens live ~1 hour.
        $resp = wp_remote_post('https://oauth2.googleapis.com/token', array(
            'timeout' => 30,
            'body'    => array(
                'client_id'     => get_option('aiob_drive_client_id'),
                'client_secret' => get_option('aiob_drive_client_secret'),
                'refresh_token' => $t['refresh_token'],
                'grant_type'    => 'refresh_token',
            ),
        ));
        if (is_wp_error($resp)) {
            return $resp;
        }
        $data = json_decode(wp_remote_retrieve_body($resp), true);
        if (empty($data['access_token'])) {
            return new WP_Error('aiob_drive', __('Could not refresh the Google access token.', 'sba-site-backup'));
        }
        $t['access_token'] = $data['access_token'];
        self::save_tokens($t);
        return $t['access_token'];
    }

    // ---------- upload ----------

    /**
     * Upload a finished backup file to Google Drive (resumable, chunked).
     * Returns the Drive file ID or WP_Error.
     */
    public static function upload_file($path) {
        $token = self::access_token();
        if ($token instanceof WP_Error) {
            return $token;
        }
        $size = filesize($path);
        $name = basename($path);

        // 1. Start a resumable session.
        $resp = wp_remote_post('https://www.googleapis.com/upload/drive/v3/files?uploadType=resumable', array(
            'timeout' => 30,
            'headers' => array(
                'Authorization'           => 'Bearer ' . $token,
                'Content-Type'            => 'application/json; charset=UTF-8',
                'X-Upload-Content-Type'   => 'application/octet-stream',
                'X-Upload-Content-Length' => (string) $size,
            ),
            'body'    => wp_json_encode(array('name' => $name)),
        ));
        if (is_wp_error($resp)) {
            return $resp;
        }
        $session = wp_remote_retrieve_header($resp, 'location');
        if (!$session) {
            return new WP_Error('aiob_drive', __('Could not start the Drive upload session.', 'sba-site-backup'));
        }

        // 2. PUT chunks with Content-Range.
        $fh = fopen($path, 'rb'); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.
        $offset = 0;
        while ($offset < $size) {
            $data = fread($fh, self::CHUNK); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.
            $len = strlen($data);
            $last = $offset + $len - 1;
            $put = wp_remote_request($session, array(
                'method'  => 'PUT',
                'timeout' => 120,
                'headers' => array(
                    'Authorization'  => 'Bearer ' . $token,
                    'Content-Length' => (string) $len,
                    'Content-Range'  => "bytes $offset-$last/$size",
                ),
                'body'    => $data,
            ));
            if (is_wp_error($put)) {
                fclose($fh); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.
                return $put;
            }
            $code = wp_remote_retrieve_response_code($put);
            if ($code === 308) {
                // Incomplete: resume from the Range header.
                $range = wp_remote_retrieve_header($put, 'range');
                if (preg_match('/bytes=0-(\d+)/', (string) $range, $m)) {
                    $offset = (int) $m[1] + 1;
                    fseek($fh, $offset);
                    continue;
                }
                $offset = $last + 1;
            } elseif ($code >= 200 && $code < 300) {
                $body = json_decode(wp_remote_retrieve_body($put), true);
                fclose($fh); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.
                return isset($body['id']) ? $body['id'] : true;
            } else {
                fclose($fh); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.
                /* translators: %d: HTTP status code returned by Google Drive */
                return new WP_Error('aiob_drive', sprintf(__('Drive upload failed (HTTP %d).', 'sba-site-backup'), $code));
            }
        }
        fclose($fh); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.
        return new WP_Error('aiob_drive', __('Drive upload ended unexpectedly.', 'sba-site-backup'));
    }
}

<?php
if (!defined('ABSPATH')) exit;

class WPMM_License {

    const OPTION_STATE = 'wpmm_license_state';
    const OPTION_PENDING_EMAIL = 'wpmm_license_pending_email';
const API_BASE = 'https://silenthreads.com/api/v1';
    const REVALIDATE_INTERVAL = 12 * HOUR_IN_SECONDS;
    const OFFLINE_GRACE_PERIOD = 5 * DAY_IN_SECONDS;

const SIGNING_SECRET = '';
    const SIGNING_PUBLIC_KEY = 'gf9MywTyYFBxxvBrK6lSpgUOxzEieQpeYY6XGjA8WOM=';

    public static function init() {
        add_action('wpmm_license_revalidate_event', [__CLASS__, 'revalidate']);
        add_action('rest_api_init', [__CLASS__, 'register_activation_proof_route']);
        if (!wp_next_scheduled('wpmm_license_revalidate_event')) {
            wp_schedule_event(time() + HOUR_IN_SECONDS, 'wpmm_daily', 'wpmm_license_revalidate_event');
        }
    }

const OPTION_SITE_SECRET = 'wpmm_site_secret';
const TRANSIENT_ACTIVATION_PROOF = 'wpmm_activation_proof';

    // Activation verification: while an activation is in flight, the licensing server fetches
    // /?rest_route=/wpmm/v1/activation-proof and expects the SHA-256 of the one-time value this site just sent,
    // proving the request came from this domain. Only that hash is returned (never a key or secret); it is
    // empty when no activation is pending, and the value expires after 5 minutes.
    public static function register_activation_proof_route() {
        register_rest_route('wpmm/v1', '/activation-proof', [
            'methods'             => 'GET',
            'callback'            => [__CLASS__, 'activation_proof_response'],
            'permission_callback' => [__CLASS__, 'activation_proof_is_public'],
        ]);
    }

    public static function activation_proof_is_public() {
        return true;
    }

    public static function activation_proof_response() {
        $hash = get_transient(self::TRANSIENT_ACTIVATION_PROOF);
        $response = new WP_REST_Response(['proof_hash' => is_string($hash) ? $hash : '']);
        $response->header('Cache-Control', 'no-store');
        return $response;
    }

    protected static function post($path, array $payload, $timeout = 15) {
        $api_base = self::api_base();
        if ($api_base === false) return new WP_Error('insecure_api_base', 'The licensing server address is not configured over HTTPS - refusing to send any data until this is fixed.');
        $body = wp_json_encode($payload);
        $headers = ['Content-Type' => 'application/json'];
        $secret = base64_decode((string) get_option(self::OPTION_SITE_SECRET, ''), true);
        if ($secret !== false && strlen($secret) >= 32) {
            $ts = (string) time();
            $nonce = bin2hex(random_bytes(16));
            $url_path = (string) wp_parse_url($api_base . $path, PHP_URL_PATH);
            $canonical = implode("\n", ['POST', $url_path, $ts, $nonce, hash('sha256', $body)]);
            $headers['X-WPMM-Auth-Version'] = '1';
            $headers['X-WPMM-Timestamp'] = $ts;
            $headers['X-WPMM-Nonce'] = $nonce;
            $headers['X-WPMM-Signature'] = base64_encode(hash_hmac('sha256', $canonical, $secret, true));
        }
        return wp_remote_post($api_base . $path, ['timeout' => $timeout, 'body' => $body, 'headers' => $headers, 'redirection' => 0]);
    }

    protected static function store_site_secret_from($body) {
        if (empty($body['site_secret'])) return;
        $raw = base64_decode((string) $body['site_secret'], true);
        if ($raw !== false && strlen($raw) >= 32) update_option(self::OPTION_SITE_SECRET, base64_encode($raw), false);
    }

    protected static function api_base() {
        $base = apply_filters('wpmm_license_api_base', self::API_BASE);
        $host = wp_parse_url($base, PHP_URL_HOST);
        $is_genuinely_local_host = in_array($host, ['localhost', '127.0.0.1', '::1', '[::1]', 'host.docker.internal'], true);

        if (stripos($base, 'https://') !== 0 && !($is_genuinely_local_host && stripos($base, 'http://') === 0)) {
            return false;
        }
        return $base;
    }

    protected static function site_url() {
        return home_url('/');
    }

    protected static function get_state() {
        $state = get_option(self::OPTION_STATE, null);
        return is_array($state) ? $state : null;
    }

    protected static function save_state($state) {
        update_option(self::OPTION_STATE, $state, false);
    }

public static function request_activation_code($email) {
        $email = sanitize_email($email);
        if (!is_email($email)) {
            return new WP_Error('invalid_email', 'That does not look like a valid email address.');
        }

        $api_base = self::api_base();
        if ($api_base === false) {
            return new WP_Error('insecure_api_base', 'The licensing server address is not configured over HTTPS - refusing to send any data until this is fixed.');
        }

        $response = self::post('/register', ['email' => $email, 'site_url' => self::site_url()], 15);

        if (is_wp_error($response)) {
            return new WP_Error('request_failed', 'Could not reach the licensing server: ' . $response->get_error_message());
        }

        $code = wp_remote_retrieve_response_code($response);
        if ($code !== 200) {
            return new WP_Error('server_error', 'The licensing server declined this request (HTTP ' . $code . ').');
        }

        update_option(self::OPTION_PENDING_EMAIL, $email, false);
        return true;
    }

public static function verify_activation_code($code) {
        $email = get_option(self::OPTION_PENDING_EMAIL, '');
        if (!$email) {
            return new WP_Error('no_pending_request', 'Please request an activation code first.');
        }

        $api_base = self::api_base();
        if ($api_base === false) {
            return new WP_Error('insecure_api_base', 'The licensing server address is not configured over HTTPS - refusing to send any data until this is fixed.');
        }

        $response = self::post('/verify', ['email' => $email, 'code' => sanitize_text_field($code), 'site_url' => self::site_url()], 15);

        if (is_wp_error($response)) {
            return new WP_Error('request_failed', 'Could not reach the licensing server: ' . $response->get_error_message());
        }

        $body = json_decode(wp_remote_retrieve_body($response), true);
        if (wp_remote_retrieve_response_code($response) !== 200 || empty($body['ok']) || empty($body['license_key'])) {
            return new WP_Error('invalid_code', !empty($body['reason']) ? $body['reason'] : 'That code was not accepted - it may be wrong, expired, or already used.');
        }

        return sanitize_text_field($body['license_key']);
    }

public static function activate($license_key) {
        $license_key = sanitize_text_field($license_key);
        if (!$license_key) {
            return new WP_Error('missing_key', 'A genuine license key is required.');
        }

        $result = self::call_server('/activate', $license_key);
        if (is_wp_error($result)) return $result;

        $validated = self::call_server('/validate', $license_key);
        if (is_wp_error($validated)) return $validated;
        $result = $validated;

        self::save_state($result);
        delete_option(self::OPTION_PENDING_EMAIL);
        if (class_exists('WPMM_Pro_Updater')) WPMM_Pro_Updater::flush();

        if (class_exists('WPMM_Activity_Log')) {
            WPMM_Activity_Log::log('license_activated', $license_key, 'License activated against the central licensing server.');
        }

        return true;
    }

    protected static function call_server($path, $license_key) {
        $api_base = self::api_base();
        if ($api_base === false) {
            return new WP_Error('insecure_api_base', 'The licensing server address is not configured over HTTPS - refusing to send any data until this is fixed.');
        }

        $payload = [
                'license_key'    => $license_key,
                'site_url'       => self::site_url(),
                'plugin_version' => defined('WPMM_VERSION') ? WPMM_VERSION : '0.0.0',
                'wp_version'     => get_bloginfo('version'),
                'php_version'    => PHP_VERSION,
            ];
        if ($path === '/activate') {
            // One-time value for the server's domain check (see register_activation_proof_route).
            $proof = wp_generate_password(48, false, false);
            set_transient(self::TRANSIENT_ACTIVATION_PROOF, hash('sha256', $proof), 5 * MINUTE_IN_SECONDS);
            $payload['proof'] = $proof;
            $payload['proof_version'] = 1;
        }
        $response = self::post($path, $payload, 20);
        if ($path === '/activate') delete_transient(self::TRANSIENT_ACTIVATION_PROOF);

        if (is_wp_error($response)) {
            return new WP_Error('request_failed', 'Could not reach the licensing server (' . $response->get_error_message() . '). Check this server\'s internet connection and try again; your key has been kept.');
        }

        $body = json_decode(wp_remote_retrieve_body($response), true);
        if (wp_remote_retrieve_response_code($response) !== 200 || empty($body['ok'])) {
            $reason = !empty($body['reason']) ? (string) $body['reason'] : '';
            $friendly = [
                'unknown_license_key'       => 'That license key was not found. Check that it was copied completely (it is in the email we sent you), or get a free license below.',
                'invalid_input'             => 'That does not look like a Silent Threads license key. Paste the whole key from your email.',
                'invalid_license'           => 'That license key was not found. Check that it was copied completely.',
                'site_limit_reached'        => 'This license is already used on as many websites as its plan allows. Remove a website in My account on silenthreads.com, or upgrade the plan, then try again.',
                'license_expired'           => 'This license has expired. Renew it in My account on silenthreads.com to turn paid protection back on.',
                'payment_past_due'          => 'The payment for this license is overdue. Renew it in My account on silenthreads.com.',
                'license_suspended'         => 'This license is suspended. Please contact Silent Threads support.',
                'license_revoked'           => 'This license has been revoked and cannot be activated. Get a new license on silenthreads.com.',
                'license_not_active'        => 'This license is not active yet. Confirm your email address using the link we sent, then try again.',
                'rate_limited'              => 'Too many attempts from this website. Please wait a few minutes and try again.',
                'internal_error'            => 'The licensing server had a problem. Nothing was changed; please try again in a few minutes.',
                'activation_proof_failed'   => 'The licensing server could not confirm that this request came from this website. Make sure ' . home_url('/?rest_route=/wpmm/v1/activation-proof') . ' is reachable from the internet (not blocked by a firewall, password protection or maintenance mode), then try again.',
                'activation_proof_required' => 'This website is already activated with a different connection. Update the plugin, or remove the website in My account on silenthreads.com, then activate again.',
            ];
            return new WP_Error('license_rejected', $friendly[$reason] ?? ($reason !== '' ? $reason : 'The licensing server rejected this license.'));
        }

        $plan = $body['plan'] ?? 'trial';

$trial_ends_at = null;
        if ($plan === 'trial' && !empty($body['trial_ends_at'])) {
            $parsed = strtotime($body['trial_ends_at']);
            $trial_ends_at = $parsed !== false ? $parsed : null;
        }

        if ($path === '/activate') self::store_site_secret_from($body);
        self::store_addon_download_url($body);

        return [
            'license_key'          => $license_key,
            'status'               => $body['status'] ?? 'active',
            'plan'                 => $plan,
            'trial_ends_at'        => $trial_ends_at,
            'raw_trial_ends_at'    => $body['trial_ends_at'] ?? '',
            'signed_token'         => $body['signed_token'] ?? null,
            'signature'            => isset($body['signature']) ? (string) $body['signature'] : null,
            'valid_until'          => isset($body['valid_until']) ? (int) $body['valid_until'] : null,
            'last_validated_at'    => time(),
        ];
    }

// The license server may send the account page where the Pro add-on is downloaded.
    protected static function store_addon_download_url($body) {
        $url = isset($body['addon_download_url']) ? esc_url_raw((string) $body['addon_download_url']) : '';
        if ($url === '') return;
        $host = (string) wp_parse_url($url, PHP_URL_HOST);
        $api_host = (string) wp_parse_url((string) self::api_base(), PHP_URL_HOST);
        $base = implode('.', array_slice(explode('.', $api_host), -2));
        $same_site = $host !== '' && $base !== '' && ($host === $base || substr($host, -strlen('.' . $base)) === '.' . $base);
        if (wp_parse_url($url, PHP_URL_SCHEME) === 'https' && $same_site) update_option('wpmm_addon_download_url', $url, false);
    }

public static function revalidate() {
        $state = self::get_state();
        if (!$state || empty($state['license_key'])) return;

        $result = self::call_server('/validate', $state['license_key']);
        if (is_wp_error($result)) {
            return;
        }

        self::maybe_warn_trial_ending($result);
        self::save_state($result);
    }

    public static function maybe_warn_trial_ending($state) {
        if (($state['status'] ?? '') !== 'trial' || empty($state['trial_ends_at'])) return;

        $days_left = ceil(((int) $state['trial_ends_at'] - time()) / DAY_IN_SECONDS);
        if ($days_left > 7 || $days_left < 0) return;

        $last_warned_day = get_option('wpmm_license_trial_warning_day', '');
        $today = gmdate('Y-m-d');
        if ($last_warned_day === $today) return;

        update_option('wpmm_license_trial_warning_day', $today, false);

        if (class_exists('WPMM_Notifications')) {
            $message = $days_left <= 0
                ? 'Your Silent Threads Security trial has ended. Activate a paid plan to keep protection running.'
                : "Your Silent Threads Security trial ends in {$days_left} day(s). Activate a paid plan to avoid a gap in protection.";
            WPMM_Notifications::notify('security_score_dropped', $message, $days_left <= 2 ? 'high' : 'medium');
        }
    }

public static function is_valid() {
        $state = self::get_state();
        if (!is_array($state)) return false;
        if (empty($state['license_key']) || empty($state['status']) || empty($state['last_validated_at'])) return false;

        if (!in_array($state['status'], ['active', 'trial'], true)) return false;

        if ($state['status'] === 'trial' && !empty($state['trial_ends_at'])) {
            if (time() > (int) $state['trial_ends_at']) return false;
        }

        $age = time() - (int) $state['last_validated_at'];
        if ($age > self::REVALIDATE_INTERVAL + self::OFFLINE_GRACE_PERIOD) return false;

        if (self::public_key_configured()) {
            if (!class_exists('WPMM_Integrity') || WPMM_Integrity::is_tampered()) return false;
            if (!self::ed25519_signature_is_valid($state)) {
                if (!self::try_signature_heal()) return false;
                $state = self::get_state();
                if (!is_array($state) || !self::ed25519_signature_is_valid($state)) return false;
            }
        } elseif (self::signing_secret_configured() && !self::signed_token_is_genuinely_valid($state)) {
            return false;
        }

        return true;
    }


    protected static function try_signature_heal() {
        static $tried = false;
        if ($tried) return false;
        $tried = true;
        if (get_transient('wpmm_sig_heal')) return false;
        set_transient('wpmm_sig_heal', 1, 10 * MINUTE_IN_SECONDS);
        self::revalidate();
        return true;
    }

    public static function public_key_configured() {
        return self::SIGNING_PUBLIC_KEY !== '';
    }

    protected static function ed25519_signature_is_valid($state) {
        if (!function_exists('sodium_crypto_sign_verify_detached')) return false;
        if (empty($state['signature']) || empty($state['valid_until'])) return false;
        if ((int) $state['valid_until'] < time()) return false;

        // is_valid() runs many times per page. Without ext-sodium, WordPress falls back to the
        // pure-PHP sodium_compat library, where each verify is slow enough to add tens of seconds
        // to a page. Remember the result for this request only (never stored), keyed by every
        // signed field plus the site URL and key, so any change to the state is verified afresh.
        static $memo = [];
        $memo_key = hash('sha256', serialize([
            self::SIGNING_PUBLIC_KEY, self::site_url(), (string) $state['signature'],
            $state['license_key'] ?? '', $state['status'] ?? '', $state['plan'] ?? '',
            $state['raw_trial_ends_at'] ?? '', (string) (int) $state['valid_until'],
        ]));
        if (!array_key_exists($memo_key, $memo)) {
            $memo[$memo_key] = self::ed25519_verify_state($state);
        }
        return $memo[$memo_key];
    }

    protected static function ed25519_verify_state($state) {
        $public_key = base64_decode(self::SIGNING_PUBLIC_KEY, true);
        $signature  = base64_decode((string) $state['signature'], true);
        if ($public_key === false || strlen($public_key) !== 32 || $signature === false || strlen($signature) !== 64) return false;

        $home = self::site_url();
        foreach (array_unique([$home, untrailingslashit($home), trailingslashit($home)]) as $site_url_variant) {
            $payload = implode('|', [
                $state['license_key'] ?? '',
                $site_url_variant,
                $state['status'] ?? '',
                $state['plan'] ?? '',
                $state['raw_trial_ends_at'] ?? '',
                (string) (int) $state['valid_until'],
            ]);
            try {
                if (sodium_crypto_sign_verify_detached($signature, $payload, $public_key)) return true;
            } catch (\Throwable $e) {
                return false;
            }
        }
        return false;
    }

public static function signing_secret_configured() {
        $secret = self::SIGNING_SECRET;
        return is_string($secret) && $secret !== '';
    }

    protected static function signed_token_is_genuinely_valid($state) {
        $secret = self::SIGNING_SECRET;
        if ($secret === '') return false;
        if (empty($state['signed_token'])) return false;

        $home = self::site_url();
        $candidates = array_unique([$home, untrailingslashit($home), trailingslashit($home)]);
        foreach ($candidates as $site_url_variant) {
            $payload = implode('|', [
                $state['license_key'] ?? '',
                $site_url_variant,
                $state['status'] ?? '',
                $state['plan'] ?? '',
                $state['raw_trial_ends_at'] ?? '',
            ]);
            if (hash_equals(hash_hmac('sha256', $payload, $secret), (string) $state['signed_token'])) return true;
        }
        return false;
    }

    public static function get_status_summary() {
        $state = self::get_state();
        if (!is_array($state)) {
            return ['licensed' => false, 'status' => 'not_activated'];
        }
        return [
            'licensed'      => self::is_valid(),
            'status'        => $state['status'] ?? 'unknown',
            'plan'          => $state['plan'] ?? 'unknown',
            'trial_ends_at' => $state['trial_ends_at'] ?? null,
            'key_masked'    => !empty($state['license_key']) ? substr((string) $state['license_key'], 0, 6) . str_repeat('•', 10) . substr((string) $state['license_key'], -4) : '',
            'site_url'      => self::site_url(),
            'last_checked'  => (int) ($state['last_validated_at'] ?? 0),
            'valid_until'   => (int) ($state['valid_until'] ?? 0),
            'signed'        => self::public_key_configured() && !empty($state['signature']),
        ];
    }

public static function is_premium() {
        if (!self::is_valid()) return false;
        $state = self::get_state();
        $plan = $state['plan'] ?? '';
        
        return false; // the free plugin has no paid tiers
        return in_array($plan, ['trial', 'pro', 'agency', 'complimentary'], true);
    }

/** The Silent Threads website (scheme and host of the licensing server), or '' when not securely configured. */
    public static function site_origin() {
        $api_base = self::api_base();
        if ($api_base === false) return '';
        $parts = wp_parse_url($api_base);
        if (empty($parts['scheme']) || empty($parts['host'])) return '';
        return $parts['scheme'] . '://' . $parts['host'] . (!empty($parts['port']) ? ':' . $parts['port'] : '');
    }

public static function pricing_url() {
        $api_base = self::api_base();
        if ($api_base === false) return '';
        $parts = wp_parse_url($api_base);
        if (empty($parts['scheme']) || empty($parts['host'])) return '';
        $origin = $parts['scheme'] . '://' . $parts['host'] . (!empty($parts['port']) ? ':' . $parts['port'] : '');
        $args = [
            'site_url'       => rawurlencode(self::site_url()),
            // Licensed sites have no separate activation page; the license lives on the dashboard.
            'return_url'     => rawurlencode(admin_url(self::is_valid() ? 'admin.php?page=wpmm-dashboard&view=license&wpmm_after_purchase=1' : 'admin.php?page=wpmm-license&wpmm_after_purchase=1')),
            'plugin_version' => rawurlencode(defined('WPMM_VERSION') ? WPMM_VERSION : ''),
        ];
        // Lets the website upgrade THIS license instead of issuing a new key. Only a
        // SHA-256 fingerprint is sent; the key itself never appears in the URL.
        $state = self::get_state();
        if (!empty($state['license_key'])) {
            $args['license_fingerprint'] = hash('sha256', (string) $state['license_key']);
            $args['current_plan'] = rawurlencode((string) ($state['plan'] ?? ''));
        }
        return add_query_arg($args, $origin . '/pricing');
    }

    public static function fetch_update_info() {
        $state = self::get_state();
        if (!self::is_valid() || empty($state['license_key'])) return null;
        $api_base = self::api_base();
        if ($api_base === false) return null;

        $response = self::post('/update-check', [
                'license_key'    => $state['license_key'],
                'site_url'       => self::site_url(),
                'plugin_version' => defined('WPMM_VERSION') ? WPMM_VERSION : '0.0.0',
                'wp_version'     => get_bloginfo('version'),
                'php_version'    => PHP_VERSION,
            ], 15);
        if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200) return null;
        $body = json_decode(wp_remote_retrieve_body($response), true);
        return (is_array($body) && !empty($body['ok'])) ? $body : null;
    }

    public static function is_allowed_download_host($url) {
        $api_base = self::api_base();
        if ($api_base === false) return false;
        $api_host = wp_parse_url($api_base, PHP_URL_HOST);
        $host = wp_parse_url($url, PHP_URL_HOST);
        $scheme = wp_parse_url($url, PHP_URL_SCHEME);
        if (!$host || strcasecmp($host, (string) $api_host) !== 0) return false;
        return $scheme === 'https' || in_array($host, ['localhost', '127.0.0.1', '::1', '[::1]', 'host.docker.internal'], true);
    }

    public static function verify_release_signature($message, $signature_b64) {
        if (!self::public_key_configured() || !function_exists('sodium_crypto_sign_verify_detached')) return false;
        $public_key = base64_decode(self::SIGNING_PUBLIC_KEY, true);
        $signature  = base64_decode((string) $signature_b64, true);
        if ($public_key === false || strlen($public_key) !== 32 || $signature === false || strlen($signature) !== 64) return false;
        try { return sodium_crypto_sign_verify_detached($signature, (string) $message, $public_key); } catch (\Throwable $e) { return false; }
    }

    public static function verify_update_signature($version, $sha256, $signature_b64) {
        if (!self::public_key_configured() || !function_exists('sodium_crypto_sign_verify_detached')) return false;
        $public_key = base64_decode(self::SIGNING_PUBLIC_KEY, true);
        $signature  = base64_decode((string) $signature_b64, true);
        if ($public_key === false || strlen($public_key) !== 32 || $signature === false || strlen($signature) !== 64) return false;
        try {
            return sodium_crypto_sign_verify_detached($signature, 'wpmm-update|' . $version . '|' . strtolower($sha256), $public_key);
        } catch (\Throwable $e) {
            return false;
        }
    }

public static function api_request($path, array $extra = [], $timeout = 15) {
        $state = self::get_state();
        if (!self::is_valid() || empty($state['license_key'])) return new WP_Error('not_licensed', 'An active license is required.');
        $api_base = self::api_base();
        if ($api_base === false) return new WP_Error('insecure_api_base', 'The licensing server address is not configured over HTTPS.');

        $payload = array_merge($extra, ['license_key' => $state['license_key'], 'site_url' => self::site_url()]);
        $response = self::post($path, $payload, max(2, min(30, (int) $timeout)));
        if (is_wp_error($response)) return new WP_Error('request_failed', 'Could not reach the support server: ' . $response->get_error_message());

        $code = wp_remote_retrieve_response_code($response);
        $body = json_decode(wp_remote_retrieve_body($response), true);
        if ($code !== 200 || !is_array($body) || empty($body['ok'])) {
            $reason = is_array($body) && !empty($body['reason']) ? (string) $body['reason'] : 'request_failed';
            $messages = [
                'plan_not_eligible' => 'Your current plan does not include this. Upgrade to use it.',
                'ticket_not_found'  => 'That ticket could not be found.',
                'rate_limited'      => 'Too many requests - please wait a minute and try again.',
                'invalid_input'     => 'Please check what you entered and try again.',
            ];
            return new WP_Error($reason, $messages[$reason] ?? 'The support server returned an error (HTTP ' . (int) $code . ').');
        }
        return $body;
    }

    public static function deactivate() {
        $state = self::get_state();
        if ($state && !empty($state['license_key'])) {
            $api_base = self::api_base();
            if ($api_base !== false) {
                self::post('/deactivate', ['license_key' => $state['license_key'], 'site_url' => self::site_url()], 10);
            }

            if (class_exists('WPMM_Activity_Log')) {
                WPMM_Activity_Log::log('license_deactivated', $state['license_key'], 'License deactivated on this site - the seat has been released on the licensing server.');
            }
        }

        self::deactivate_local();
    }

    public static function deactivate_local() {
        delete_option(self::OPTION_STATE);
        delete_option(self::OPTION_SITE_SECRET);
        if (class_exists('WPMM_Pro_Updater')) WPMM_Pro_Updater::flush();
    }
}

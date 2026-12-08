<?php
namespace StreamerLoft\Core\Connection;
if (!defined('ABSPATH')) { exit; }
function encrypt(string $value): string {
    $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
    return base64_encode($nonce . sodium_crypto_secretbox($value, $nonce, hash('sha256', wp_salt('auth'), true)));
}
function decrypt(string $value): string {
    $raw = base64_decode($value, true);
    if (!$raw || strlen($raw) < SODIUM_CRYPTO_SECRETBOX_NONCEBYTES + SODIUM_CRYPTO_SECRETBOX_MACBYTES) { return ''; }
    return sodium_crypto_secretbox_open(substr($raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), substr($raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), hash('sha256', wp_salt('auth'), true)) ?: '';
}
function credentials(): array {
    $saved = (array) get_option('streamerloft_twitch_credentials', []);
    return ['client_id' => $saved['client_id'] ?? '', 'secret' => isset($saved['secret']) && function_exists('sodium_crypto_secretbox_open') ? decrypt($saved['secret']) : ''];
}
function fingerprint(): string {
    $credentials = credentials();
    return substr(hash('sha256', $credentials['client_id'] . ':' . $credentials['secret']), 0, 20);
}
function key(string $kind, array $config = []): string { return 'streamerloft_' . $kind . '_' . substr(hash('sha256', fingerprint() . ':' . ($config['channel'] ?? '') . ':' . ($kind === 'clips' ? 'v3:' . implode(',', $config['featured'] ?? []) : '')), 0, 24); }
function failure(string $code = 'unavailable'): \WP_Error {
    return new \WP_Error($code, match ($code) { 'credentials' => __('Add a valid Twitch Client ID and Secret.', 'streamerloft-core'), 'channel' => __('The Twitch channel could not be found.', 'streamerloft-core'), 'rate_limit' => __('Twitch rate limit reached. StreamerLoft will retry later.', 'streamerloft-core'), 'busy' => __('A refresh is already in progress.', 'streamerloft-core'), default => __('Twitch is temporarily unavailable. Please try again later.', 'streamerloft-core') });
}
function request(string $url, array $args): array|\WP_Error {
    $response = wp_remote_request($url, array_replace(['timeout' => 5, 'redirection' => 0, 'limit_response_size' => 1048576], $args));
    if (is_wp_error($response)) { return failure(); }
    $code = wp_remote_retrieve_response_code($response);
    if ($code === 429) {
        $retry = max(60, min(900, (int) wp_remote_retrieve_header($response, 'Retry-After')));
        $reset = (int) wp_remote_retrieve_header($response, 'Ratelimit-Reset') - time();
        set_transient(key('backoff'), true, max($retry, min(900, $reset)));
        return failure('rate_limit');
    }
    if ($code === 401 || $code === 403) { return failure('credentials'); }
    if ($code !== 200) { return failure(); }
    $body = json_decode(wp_remote_retrieve_body($response), true);
    return is_array($body) ? $body : failure();
}
function token(bool $refresh = false): string|\WP_Error {
    $creds = credentials();
    if (!$creds['client_id'] || !$creds['secret']) { return failure('credentials'); }
    if (!$refresh && ($cached = get_transient(key('token')))) { return decrypt($cached) ?: failure('credentials'); }
    if (get_transient(key('backoff'))) { return failure('rate_limit'); }
    $result = request('https://id.twitch.tv/oauth2/token', ['method' => 'POST', 'body' => ['client_id' => $creds['client_id'], 'client_secret' => $creds['secret'], 'grant_type' => 'client_credentials']]);
    if (is_wp_error($result)) { return $result; }
    if (!is_string($result['access_token'] ?? null) || empty($result['expires_in']) || (int) $result['expires_in'] <= 60) { return failure(); }
    set_transient(key('token'), encrypt($result['access_token']), min(86400, (int) $result['expires_in'] - 60));
    return $result['access_token'];
}
function helix(string $endpoint, array $params): array|\WP_Error {
    if (!in_array($endpoint, ['users', 'streams', 'clips', 'games'], true)) { return failure(); }
    if (get_transient(key('backoff'))) { return failure('rate_limit'); }
    $token = token(); if (is_wp_error($token)) { return $token; }
    // Twitch accepts repeated id parameters, not PHP's id[0] array encoding.
    $query = [];
    foreach ($params as $name => $values) { foreach ((array) $values as $value) { $query[] = rawurlencode($name) . '=' . rawurlencode((string) $value); } }
    $url = 'https://api.twitch.tv/helix/' . $endpoint . '?' . implode('&', $query);
    $args = ['method' => 'GET', 'headers' => ['Client-ID' => credentials()['client_id'], 'Authorization' => 'Bearer ' . $token]];
    $result = request($url, $args);
    if (is_wp_error($result) && $result->get_error_code() === 'credentials') {
        delete_transient(key('token')); $token = token(true);
        if (is_wp_error($token)) { return $token; }
        $args['headers']['Authorization'] = 'Bearer ' . $token;
        $result = request($url, $args);
    }
    if (is_wp_error($result)) { return $result; }
    return isset($result['data']) && is_array($result['data']) && array_is_list($result['data']) ? $result['data'] : failure();
}
function user_profile(array $config): array|\WP_Error {
    if (empty($config['channel']) || !preg_match('/^[a-z0-9_]{1,25}$/D', $config['channel'])) { return failure('channel'); }
    return cached('profile', $config, HOUR_IN_SECONDS, function () use ($config) {
        $data = helix('users', ['login' => $config['channel']]);
        if (is_wp_error($data)) { return $data; }
        $user = $data[0] ?? [];
        if (!is_string($user['id'] ?? null) || !ctype_digit($user['id']) || !is_string($user['login'] ?? null) || strtolower($user['login']) !== $config['channel']) { return failure('channel'); }
        return ['id' => $user['id'], 'avatar' => $user['profile_image_url'] ?? '', 'hero' => $user['offline_image_url'] ?? ''];
    });
}
function user_id(array $config): string|\WP_Error {
    $profile = user_profile($config);
    return is_wp_error($profile) ? $profile : $profile['id'];
}
function acquire(string $key): bool {
    $name = $key . '_lock';
    if (add_option($name, time(), '', false)) { return true; }
    $old = (int) get_option($name);
    if ($old < time() - 60) {
        // Compare-and-delete preserves a lock that another worker just renewed.
        global $wpdb;
        $deleted = $wpdb->delete($wpdb->options, ['option_name' => $name, 'option_value' => (string) $old]);
        wp_cache_delete($name, 'options');
        return $deleted && add_option($name, time(), '', false);
    }
    return false;
}
function cached(string $kind, array $config, int $ttl, callable $fetch): array|\WP_Error {
    $key = key($kind, $config);
    $cached = get_transient($key);
    if ($cached !== false) { return $cached; }
    if (!acquire($key)) { return failure('busy'); }
    try { $data = $fetch(); set_transient($key, $data, is_wp_error($data) ? 60 : $ttl); return $data; }
    finally { delete_option($key . '_lock'); }
}

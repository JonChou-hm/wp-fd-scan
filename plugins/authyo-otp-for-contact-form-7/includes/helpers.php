<?php
if (!defined('ABSPATH'))
	exit;

function authyo_cf7_get_settings(): array
{
	$defaults = [
		'app_id' => '',
		'client_id' => '',
		'client_secret' => '',
		'channels' => ['email' => 1, 'sms' => 0, 'whatsapp' => 0, 'voicecall' => 0],
		'defaults' => [
			'otp_length' => 6,
			'expiry_minutes' => 5,
			'resend_cooldown' => 30,
			'max_resends' => 3,
			'primary_phone_method' => 'sms',
			'fallback_timer' => 30,
			'allow_visitor_method_choice' => 0,
		],
		'forms' => [],
		'country_config' => [
			'display_mode' => 'all', // 'all', 'selected', 'single'
			'selected_countries' => [], // Array of country codes
			'single_country' => '', // Country code for single country mode
		],
		'skip_verification' => [
			'email' => 0,
			'phone' => 0,
		],
		'advanced_phone_validation' => 0,
		'google_sheets' => [
			'enabled' => 0,
			'webapp_url' => '',
			'forms' => [],
			'mappings' => [],
			'sheet_names' => [],
		],
	];

	$opt = get_option('authyo_cf7_settings', null);
	if ($opt === null) {
		$opt = get_option('cf7_authyo_settings', []);
	}

	if (isset($opt['client_id']))
		$opt['client_id'] = CF7_Authyo_Security::decrypt($opt['client_id']);
	if (isset($opt['client_secret']))
		$opt['client_secret'] = CF7_Authyo_Security::decrypt($opt['client_secret']);
	if (isset($opt['app_id']))
		$opt['app_id'] = CF7_Authyo_Security::decrypt($opt['app_id']);

	// Merge dedicated options if present
	$enabled_channels = get_option('authyo_enabled_channels', null);
	if (is_array($enabled_channels)) {
		$opt['channels'] = wp_parse_args($enabled_channels, $opt['channels'] ?? []);
	}
	$form_settings = get_option('authyo_cf7_form_settings', null);
	if (is_array($form_settings)) {
		$opt['forms'] = $form_settings;
	}

	// Normalize channel keys/values (voice -> voicecall)
	if (isset($opt['channels']) && is_array($opt['channels'])) {
		if (isset($opt['channels']['voice']) && !isset($opt['channels']['voicecall'])) {
			$opt['channels']['voicecall'] = $opt['channels']['voice'];
			unset($opt['channels']['voice']);
		}
		foreach (['email', 'sms', 'whatsapp', 'voicecall'] as $k) {
			if (!isset($opt['channels'][$k]))
				$opt['channels'][$k] = 0;
		}
	}
	if (isset($opt['forms']) && is_array($opt['forms'])) {
		foreach ($opt['forms'] as $fid => $cfg) {
			if (isset($cfg['channel']) && $cfg['channel'] === 'voice') {
				$opt['forms'][$fid]['channel'] = 'voicecall';
			}
		}
	}

	$final = wp_parse_args(is_array($opt) ? $opt : [], $defaults);

	// Ensure nested google_sheets defaults are present (wp_parse_args is shallow)
	if (isset($final['google_sheets']) && is_array($final['google_sheets'])) {
		$final['google_sheets'] = wp_parse_args($final['google_sheets'], $defaults['google_sheets']);
	}

	return $final;
}

function cf7_authyo_get_settings(): array
{
	return authyo_cf7_get_settings();
}

/**
 * Safely fetch and validate the client IP from server params.
 *
 * Returns the client's IPv4/IPv6 when valid; otherwise '0.0.0.0'.
 */
function authyo_cf7_get_remote_ip(): string
{
	// Preferred path: no direct superglobal access.
	$ip = filter_input(
		INPUT_SERVER,
		'REMOTE_ADDR',
		FILTER_VALIDATE_IP,
		['flags' => FILTER_FLAG_IPV4 | FILTER_FLAG_IPV6]
	);

	if ($ip) {
		return $ip;
	}

	// Fallback path: handle cases where filter_input() returns null.
	// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- filter_input() may be unavailable; value is unslashed and validated immediately.
	$raw = isset($_SERVER['REMOTE_ADDR']) ? wp_unslash($_SERVER['REMOTE_ADDR']) : '';

	$validated = filter_var($raw, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_IPV6);
	return $validated ?: '0.0.0.0';
}



function authyo_cf7_rate_key(string $kind, string $form_id, string $target): string
{
	$ip = authyo_cf7_get_remote_ip();
	return "authyo_cf7_{$kind}:" . md5("{$ip}|{$form_id}|{$target}");
}

function authyo_cf7_rate_check(string $key, int $limit, int $window_sec): bool
{
	$now = time();
	$bucket = get_transient($key);
	if (!is_array($bucket)) {
		$bucket = ['count' => 0, 'until' => $now + $window_sec];
	}
	if ($bucket['until'] < $now) {
		$bucket = ['count' => 0, 'until' => $now + $window_sec];
	}
	$bucket['count']++;
	set_transient($key, $bucket, $window_sec);
	return $bucket['count'] <= $limit;
}

function cf7_authyo_rate_key(string $kind, string $form_id, string $target): string
{
	return authyo_cf7_rate_key($kind, $form_id, $target);
}
function cf7_authyo_rate_check(string $key, int $limit, int $window_sec): bool
{
	return authyo_cf7_rate_check($key, $limit, $window_sec);
}

function authyo_cf7_session_token($form_id): string
{
	static $tokens = [];

	if (isset($tokens[$form_id])) {
		return $tokens[$form_id];
	}

	$seed = (is_user_logged_in() ? 'u:' . get_current_user_id() : 'g:' . authyo_cf7_get_remote_ip());
	$tokens[$form_id] = wp_hash($seed . '|' . $form_id . '|' . uniqid('authyo', true));

	return $tokens[$form_id];
}

function authyo_cf7_set_mask(string $token, string $form_id, string $maskId, int $ttl_seconds): void
{
	set_transient("authyo_cf7_mask:{$token}:{$form_id}", $maskId, $ttl_seconds);
}

function authyo_cf7_get_mask(string $token, string $form_id): ?string
{
	$m = get_transient("authyo_cf7_mask:{$token}:{$form_id}");
	if ($m)
		return (string) $m;

	$m_old = get_transient("cf7_authyo_mask:{$token}:{$form_id}");
	return $m_old ? (string) $m_old : null;
}

function authyo_cf7_clear_mask(string $token, string $form_id): void
{
	delete_transient("authyo_cf7_mask:{$token}:{$form_id}");
	delete_transient("cf7_authyo_mask:{$token}:{$form_id}");
}

function authyo_cf7_set_verified(string $token, string $form_id): void
{
	set_transient("authyo_cf7_verified:{$token}:{$form_id}", 1, 10 * MINUTE_IN_SECONDS);
}

function authyo_cf7_is_verified(string $token, string $form_id): bool
{
	$v = get_transient("authyo_cf7_verified:{$token}:{$form_id}");
	if ($v)
		return (bool) $v;
	return (bool) get_transient("cf7_authyo_verified:{$token}:{$form_id}");
}

function authyo_cf7_clear_verified(string $token, string $form_id): void
{
	delete_transient("authyo_cf7_verified:{$token}:{$form_id}");
	delete_transient("cf7_authyo_verified:{$token}:{$form_id}");
}

function cf7_authyo_session_token($form_id): string
{
	return authyo_cf7_session_token($form_id);
}
function cf7_authyo_set_mask(string $token, string $form_id, string $maskId, int $ttl_seconds): void
{
	authyo_cf7_set_mask($token, $form_id, $maskId, $ttl_seconds);
}
function cf7_authyo_get_mask(string $token, string $form_id): ?string
{
	return authyo_cf7_get_mask($token, $form_id);
}
function cf7_authyo_clear_mask(string $token, string $form_id): void
{
	authyo_cf7_clear_mask($token, $form_id);
}
function cf7_authyo_set_verified(string $token, string $form_id): void
{
	authyo_cf7_set_verified($token, $form_id);
}
function cf7_authyo_is_verified(string $token, string $form_id): bool
{
	return authyo_cf7_is_verified($token, $form_id);
}
function cf7_authyo_clear_verified(string $token, string $form_id): void
{
	authyo_cf7_clear_verified($token, $form_id);
}

/**
 * Country Cache Management Functions
 */

/**
 * Get cached country list with automatic fetch on cache miss
 */
function authyo_cf7_get_country_list(): array
{
	// Try to get from cache first
	$cached = get_transient('authyo_cf7_country_list');
	if (is_array($cached) && !empty($cached)) {
		return $cached;
	}

	// Fetch from API if cache is empty or expired
	$api = new CF7_Authyo_API();
	$resp = $api->get_country_list();

	if (is_wp_error($resp)) {
		// Return empty array on error, cache for 5 minutes to avoid repeated API calls
		set_transient('authyo_cf7_country_list', [], 5 * MINUTE_IN_SECONDS);
		// Track last refresh time
		update_option('authyo_cf7_country_cache_time', current_time('timestamp'));
		return [];
	}

	$countries = $resp['data'] ?? [];

	// Sort countries alphabetically by name
	if (!empty($countries)) {
		usort($countries, function ($a, $b) {
			return strcmp($a['name'] ?? '', $b['name'] ?? '');
		});
	}

	// Cache for 7 days
	set_transient('authyo_cf7_country_list', $countries, 7 * DAY_IN_SECONDS);
	// Track last refresh time
	update_option('authyo_cf7_country_cache_time', current_time('timestamp'));

	return $countries;
}

/**
 * Clear country list cache
 */
function authyo_cf7_clear_country_cache(): bool
{
	$deleted = delete_transient('authyo_cf7_country_list');
	delete_option('authyo_cf7_country_cache_time');
	return (bool) $deleted;
}

/**
 * Get cached country list last update time
 */
function authyo_cf7_get_country_cache_time(): ?int
{
	// Prefer explicit stored timestamp (set when transient is updated)
	$stored = get_option('authyo_cf7_country_cache_time', 0);
	if ($stored) {
		return (int) $stored;
	}
	// Fallback: derive from transient timeout without direct DB queries
	$timeout = (int) get_option('_transient_timeout_authyo_cf7_country_list', 0);
	if ($timeout) {
		return (int) ($timeout - (7 * DAY_IN_SECONDS));
	}
	return null;
}

/**
 * Prevent page caching on pages that contain OTP forms.
 *
 * Uses the WordPress-standard DONOTCACHEPAGE constant respected by
 * all major caching plugins (WP Super Cache, W3 Total Cache, WP Rocket,
 * LiteSpeed Cache, etc.). This ensures every visitor receives a fresh
 * REST-API nonce so that "Send OTP" works reliably.
 *
 * @since 1.0.26
 */
function authyo_cf7_set_nocache(): void
{
	if ( ! defined( 'DONOTCACHEPAGE' ) ) {
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- DONOTCACHEPAGE is a WordPress core standard constant.
		define( 'DONOTCACHEPAGE', true );
	}
}

// Backward compatibility aliases
function cf7_authyo_get_country_list(): array
{
	return authyo_cf7_get_country_list();
}
function cf7_authyo_clear_country_cache(): bool
{
	return authyo_cf7_clear_country_cache();
}
function cf7_authyo_get_country_cache_time(): ?int
{
	return authyo_cf7_get_country_cache_time();
}
<?php

/* ======================================================
 # Web357 Mail Connect for Microsoft Outlook 365 for WordPress - v1.0.4 (free version)
 # -------------------------------------------------------
 # Author: Web357
 # Copyright © 2014-2026 Web357. All rights reserved.
 # License: GNU/GPLv3, http://www.gnu.org/licenses/gpl-3.0.html
 # Website: https://www.web357.com/microsoft-outlook-365-mail-connect-wordpress-plugin
 # Demo: 
 # Support: https://www.web357.com/support
 # Last modified: Monday 07 December 2026, 09:29:01 PM
 ========================================================= */

declare(strict_types=1);

namespace Web357\WP\MicrosoftOutlook365MailConnect\Services;

defined('ABSPATH') || exit;

use Web357\WP\MicrosoftOutlook365MailConnect\MO365MCEngine;

class OAuthService
{
    private const TOKEN_URL      = 'https://login.microsoftonline.com/%s/oauth2/v2.0/token';
    private const AUTH_URL       = 'https://login.microsoftonline.com/%s/oauth2/v2.0/authorize';
    private const ME_URL         = 'https://graph.microsoft.com/v1.0/me';
    private const SCOPES         = 'Mail.Send Mail.Send.Shared User.Read offline_access';
    private const STATE_KEY      = 'web357_mail365_oauth_state';
    private const REFRESH_BUFFER = 300;
    private const HTTP_TIMEOUT   = 15;
    private const REFRESH_LOCK     = 'web357_mail365_refresh_lock';
    private const REFRESH_LOCK_TTL = 60;

    /** Why the last token refresh failed (Microsoft's reason), empty when it did not fail. */
    private string $lastError = '';

    public function isConfigured(): bool
    {
        $s = MO365MCEngine::$pluginSettings->settings;
        return !empty($s['oauth_application_id'])
            && !empty($s['oauth_client_secret']);
    }

    private function getTenantId(): string
    {
        $s = MO365MCEngine::$pluginSettings->settings;
        return !empty($s['oauth_tenant_id']) ? $s['oauth_tenant_id'] : 'common';
    }

    public function isAuthorized(): bool
    {
        $s = MO365MCEngine::$pluginSettings->settings;
        return !empty($s['oauth_access_token']) && !empty($s['oauth_refresh_token']);
    }

    /**
     * Builds the Microsoft sign-in URL and remembers the flow server side.
     *
     * Each flow gets its own single-use state, tied to the browser session that
     * started it, and a PKCE code verifier (RFC 7636) sent only with the token request.
     */
    public function getAuthorizationUrl(): string
    {
        $s        = MO365MCEngine::$pluginSettings->settings;
        $state    = wp_generate_password(32, false);
        $verifier = wp_generate_password(64, false);

        set_transient(self::STATE_KEY . '_' . md5($state), [
            'user_id'  => get_current_user_id(),
            'session'  => wp_hash(wp_get_session_token()),
            'verifier' => $verifier,
        ], 10 * MINUTE_IN_SECONDS);

        return sprintf(self::AUTH_URL, rawurlencode($this->getTenantId())) . '?' . http_build_query([
            'client_id'             => $s['oauth_application_id'],
            'response_type'         => 'code',
            'redirect_uri'          => $this->getRedirectUri(),
            'scope'                 => self::SCOPES,
            'response_mode'         => 'query',
            'state'                 => $state,
            'code_challenge'        => self::pkceChallenge($verifier),
            'code_challenge_method' => 'S256',
        ]);
    }

    /**
     * S256 PKCE challenge: base64url(sha256(verifier)) without padding.
     */
    private static function pkceChallenge(string $verifier): string
    {
        return rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
    }

    public function getRedirectUri(): string
    {
        return rest_url('web357/mail365/v1/oauth/callback');
    }

    /**
     * Checks the OAuth state on the callback and consumes it (single use).
     *
     * The callback must come from the same browser session that started the flow:
     * the WordPress logged-in cookie has to belong to the user who started it and
     * carry the same session token. A leaked state is useless anywhere else.
     *
     * @return array{user_id: int, verifier: string}|null Null when the state is unknown, expired or not bound to this browser.
     */
    public function consumeState(string $state): ?array
    {
        if ($state === '') {
            return null;
        }

        $key    = self::STATE_KEY . '_' . md5($state);
        $stored = get_transient($key);
        if (!is_array($stored)) {
            return null;
        }
        delete_transient($key);

        $userId = (int) ($stored['user_id'] ?? 0);
        if ($userId <= 0 || (int) wp_validate_auth_cookie('', 'logged_in') !== $userId) {
            return null;
        }

        $cookie = wp_parse_auth_cookie('', 'logged_in');
        $token  = is_array($cookie) ? (string) ($cookie['token'] ?? '') : '';
        if ($token === '' || !hash_equals((string) ($stored['session'] ?? ''), wp_hash($token))) {
            return null;
        }

        return ['user_id' => $userId, 'verifier' => (string) ($stored['verifier'] ?? '')];
    }

    /**
     * @param string $code         Authorization code from the callback.
     * @param string $codeVerifier PKCE verifier of the flow (sent when not empty).
     */
    public function exchangeCode(string $code, string $codeVerifier = ''): bool
    {
        $s    = MO365MCEngine::$pluginSettings->settings;
        $body = [
            'client_id'     => $s['oauth_application_id'],
            'client_secret' => $s['oauth_client_secret'],
            'code'          => $code,
            'redirect_uri'  => $this->getRedirectUri(),
            'grant_type'    => 'authorization_code',
            'scope'         => self::SCOPES,
        ];
        if ($codeVerifier !== '') {
            $body['code_verifier'] = $codeVerifier;
        }
        $response = wp_remote_post(sprintf(self::TOKEN_URL, rawurlencode($this->getTenantId())), [
            'body'    => $body,
            'timeout' => self::HTTP_TIMEOUT,
        ]);

        if (is_wp_error($response)) {
            return false;
        }

        $body       = json_decode(wp_remote_retrieve_body($response), true);
        $statusCode = wp_remote_retrieve_response_code($response);

        if ($statusCode !== 200 || empty($body['access_token'])) {
            return false;
        }

        $this->storeTokens($body);
        $this->fetchAndStoreConnectedEmail($body['access_token']);
        return true;
    }

    public function refreshToken(): bool
    {
        $s        = MO365MCEngine::$pluginSettings->settings;
        $response = wp_remote_post(sprintf(self::TOKEN_URL, rawurlencode($this->getTenantId())), [
            'body' => [
                'client_id'     => $s['oauth_application_id'],
                'client_secret' => $s['oauth_client_secret'],
                'refresh_token' => $s['oauth_refresh_token'],
                'grant_type'    => 'refresh_token',
                'scope'         => self::SCOPES,
            ],
            'timeout' => self::HTTP_TIMEOUT,
        ]);

        $this->lastError = '';

        if (is_wp_error($response)) {
            $this->lastError = $this->cleanError($response->get_error_message());
            return false;
        }

        $body       = json_decode(wp_remote_retrieve_body($response), true);
        $statusCode = wp_remote_retrieve_response_code($response);

        if ($statusCode !== 200 || empty($body['access_token'])) {
            $reason = is_array($body) ? (string) ($body['error_description'] ?? $body['error'] ?? '') : '';
            $this->lastError = $this->cleanError($reason);
            return false;
        }

        $this->storeTokens($body);
        return true;
    }

    /**
     * The reason for the last failed token refresh, or an empty string. Common Microsoft
     * errors are translated; any other error keeps Microsoft's own (English) text.
     */
    public function getLastError(): string
    {
        if ($this->lastError === '') {
            return '';
        }

        if (preg_match('/AADSTS(\d+)/', $this->lastError, $m)) {
            $friendly = self::friendlyErrors()[$m[1]] ?? '';
            if ($friendly !== '') {
                return 'AADSTS' . $m[1] . ': ' . $friendly;
            }
        }

        return $this->lastError;
    }

    /**
     * Adds the reason of the last failed refresh in parentheses, e.g. "Could not ... (AADSTS70000: ...)".
     */
    public function appendLastError(string $message): string
    {
        $reason = $this->getLastError();
        if ($reason === '') {
            return $message;
        }

        return sprintf(
            /* translators: 1: error message, 2: the reason Microsoft gave, shown in parentheses */
            __('%1$s (%2$s)', 'web357-mail-connect-for-microsoft-outlook-365'),
            $message,
            $reason
        );
    }

    /**
     * @return array<string, string> Translated text for common Microsoft sign-in error codes.
     */
    private static function friendlyErrors(): array
    {
        $domain = 'web357-mail-connect-for-microsoft-outlook-365';

        return [
            '70000'   => __('Microsoft has restricted this account (service abuse mode).', $domain),
            '70008'   => __('The Microsoft sign-in has expired.', $domain),
            '700082'  => __('The Microsoft sign-in expired after a long period of inactivity.', $domain),
            '50173'   => __('The Microsoft sign-in was revoked, for example after a password change.', $domain),
            '53003'   => __('Access was blocked by a Microsoft conditional access policy.', $domain),
            '7000215' => __('The client secret is not valid.', $domain),
            '7000222' => __('The client secret has expired.', $domain),
        ];
    }

    /**
     * Keeps the readable part of a Microsoft error: drops the Trace ID, Correlation ID
     * and Timestamp lines and caps the length.
     */
    private function cleanError(string $message): string
    {
        $message = (string) preg_split('/\s*Trace ID:/i', $message)[0];
        $message = trim(sanitize_text_field($message));
        if (mb_strlen($message) > 200) {
            $message = rtrim(mb_substr($message, 0, 200)) . '...';
        }
        return $message;
    }

    /**
     * @return string The active access token, or empty string if none is available.
     */
    public function getActiveAccessToken(): string
    {
        $s       = MO365MCEngine::$pluginSettings->settings;
        $expires = (int) ($s['oauth_token_expires'] ?? 0);

        if ($expires > 0 && $expires - self::REFRESH_BUFFER < time()) {
            $hasLock = $this->acquireRefreshLock();
            if (!$hasLock && $expires > time() && !empty($s['oauth_access_token'])) {
                // Another request is refreshing right now. Keep using the current
                // token while it is still valid instead of refreshing in parallel.
                return (string) $s['oauth_access_token'];
            }
            try {
                $refreshed = $this->refreshToken();
            } finally {
                if ($hasLock) {
                    $this->releaseRefreshLock();
                }
            }
            if (!$refreshed) {
                return '';
            }
            $s = MO365MCEngine::$pluginSettings->settings;
        }

        return $s['oauth_access_token'] ?? '';
    }

    /**
     * Takes the token refresh lock (same approach as WP_Upgrader::create_lock()).
     * INSERT IGNORE is atomic, so only one request wins; a lock older than
     * REFRESH_LOCK_TTL seconds is treated as left over from a crashed request.
     */
    private function acquireRefreshLock(): bool
    {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- atomic lock row, must bypass the options cache.
        $created = $wpdb->query($wpdb->prepare(
            "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')",
            self::REFRESH_LOCK,
            (string) time()
        ));
        if ($created) {
            wp_cache_delete(self::REFRESH_LOCK, 'options');
            return true;
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- read the live lock row.
        $lockedAt = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s",
            self::REFRESH_LOCK
        ));
        if ($lockedAt > time() - self::REFRESH_LOCK_TTL) {
            return false;
        }

        // Stale lock: take it over.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- lock row update.
        $wpdb->update($wpdb->options, ['option_value' => (string) time()], ['option_name' => self::REFRESH_LOCK]);
        wp_cache_delete(self::REFRESH_LOCK, 'options');
        return true;
    }

    private function releaseRefreshLock(): void
    {
        delete_option(self::REFRESH_LOCK);
    }

    public function revokeToken(): void
    {
        MO365MCEngine::$pluginSettings->updateSettings([
            'oauth_access_token'    => '',
            'oauth_refresh_token'   => '',
            'oauth_token_expires'   => '',
            'oauth_connected_email' => '',
        ]);
    }

    private function storeTokens(array $body): void
    {
        MO365MCEngine::$pluginSettings->updateSettings([
            'oauth_access_token'  => $body['access_token'],
            // Microsoft may omit a new refresh token on sliding-window refresh grants; keep the existing one.
            'oauth_refresh_token' => $body['refresh_token'] ?? MO365MCEngine::$pluginSettings->settings['oauth_refresh_token'],
            'oauth_token_expires' => (string) (time() + (int) ($body['expires_in'] ?? 3600)),
        ]);
    }

    private function fetchAndStoreConnectedEmail(string $accessToken): void
    {
        $response = wp_remote_get(self::ME_URL, [
            'headers' => ['Authorization' => 'Bearer ' . $accessToken],
            'timeout' => self::HTTP_TIMEOUT,
        ]);

        if (is_wp_error($response)) {
            return;
        }

        $body  = json_decode(wp_remote_retrieve_body($response), true);
        $email = is_array($body) ? ($body['mail'] ?? $body['userPrincipalName'] ?? '') : '';
        $email = is_string($email) ? sanitize_email($email) : '';

        if ($email !== '' && is_email($email)) {
            MO365MCEngine::$pluginSettings->updateSettings(['oauth_connected_email' => $email]);
        }
    }
}

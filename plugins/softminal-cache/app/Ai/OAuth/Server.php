<?php

namespace SoftminalCache\App\Ai\OAuth;

use SoftminalCache\App\Ai\Access;
use SoftminalCache\App\Ai\Tokens;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * The OAuth 2.1 authorization server behind "paste the address only" (MCP authorization, 2025-06-18):
 * dynamic client registration (RFC 7591), the authorization request check (PKCE S256 required,
 * exact redirect URI, RFC 8707 resource), one-time codes, the token endpoint (authorization_code and
 * rotating refresh_token grants), revocation (RFC 7009) and the access token check the MCP endpoint
 * uses through Gate.
 *
 * Plain codes and tokens are returned once and never stored: only Tokens::hash() of them (the same
 * keyed HMAC as connection tokens). Lifetimes: code 5 minutes, access token 1 hour, refresh token 90
 * days from its last use, never beyond the end the owner chose on the consent page.
 *
 * @phpstan-import-type Client from Store
 * @phpstan-import-type Grant from Store
 * @phpstan-import-type Token from \SoftminalCache\App\Ai\Access
 * @phpstan-type Reply array{status: int, body: array<string, mixed>}
 * @phpstan-type Request array{client_id: string, client_name: string, redirect_uri: string, redirect_given: bool, state: string, code_challenge: string, resource: string, scope: string}
 * @phpstan-type Check array{ok: bool, request?: Request, client?: Client, error?: string, description?: string, redirect?: string}
 * @phpstan-type Shown array{id: string, kind: string, name: string, level: string, created: int, last_used: int, user_id: int, user: string, expires: int, expired: bool, via: string}
 */
final class Server
{
    const CODE_PREFIX    = 'smcc_';
    const ACCESS_PREFIX  = 'smca_';
    const REFRESH_PREFIX = 'smcr_';
    const CLIENT_PREFIX  = 'smcapp_';
    const ID_PREFIX      = 'oauth-';

    const CODE_TTL    = 300;
    const ACCESS_TTL  = HOUR_IN_SECONDS;
    const REFRESH_TTL = 90 * DAY_IN_SECONDS;

    /** Connection ends the owner can choose on the consent page, in days; 0 = until revoked. */
    const END_DAYS = [0, 7, 30, 90, 365];

    /** Connected apps at once (sign-in); tokens have their own cap. */
    const MAX_CONNECTIONS = 20;

    /** Registered apps kept at once; the oldest that never connected makes room. */
    const MAX_CLIENTS = 100;

    /** A full app list only makes room by removing an unused app registered at least this long ago. */
    const EVICT_AFTER = HOUR_IN_SECONDS;

    /**
     * While AI access is off, registration stays open (the consent page is where the owner turns it on),
     * but far fewer apps are kept and an unused one makes room after minutes, not an hour. A flood on a
     * site that never turned AI on adds at most this many rows and blocks a real app only briefly.
     */
    const MAX_CLIENTS_WHILE_OFF = 10;
    const EVICT_AFTER_WHILE_OFF = 10 * MINUTE_IN_SECONDS;

    /** Registered apps that never connected are removed after a week. */
    const UNUSED_CLIENT = 7 * DAY_IN_SECONDS;

    /** Apps with no connection left are removed 90 days after their last use. */
    const IDLE_CLIENT = 90 * DAY_IN_SECONDS;

    const MAX_REDIRECT_URIS = 5;
    const MAX_URI_LENGTH    = 500;
    const MAX_STATE_LENGTH  = 1000;

    const GRANT_TYPES = ['authorization_code', 'refresh_token'];

    /** Only code_verifier/challenge characters (RFC 7636 section 4.1), 43 to 128 of them. */
    const PKCE_PATTERN = '/^[A-Za-z0-9\-._~]{43,128}$/';

    private static ?self $instance = null;

    private Store $store;

    /** @var callable(): int */
    private $clock;

    /**
     * @param callable|null $clock Returns the time (tests pass their own).
     */
    public function __construct(Store $store, ?callable $clock = null)
    {
        $this->store = $store;
        $this->clock = $clock ?? 'time';
    }

    public static function instance(): self
    {
        if (self::$instance === null) {
            self::$instance = new self(new DbStore());
        }

        return self::$instance;
    }

    /** Tests put their own server (with an in-memory store) in place; null puts the real one back. */
    public static function swap(?self $server): void
    {
        self::$instance = $server;
    }

    private function now(): int
    {
        return (int) ($this->clock)();
    }

    // ------------------------------------------------------------------ registration (RFC 7591)

    /**
     * Register an app. Open registration, as MCP clients expect; the owner still has to click Allow.
     *
     * @param mixed $meta The JSON body.
     * @return Reply
     */
    public function register($meta): array
    {
        if (!is_array($meta) || ($meta !== [] && array_keys($meta) === range(0, count($meta) - 1))) {
            return self::fail(400, 'invalid_client_metadata', 'Send the client metadata as a JSON object.');
        }

        $uris = $meta['redirect_uris'] ?? null;
        if (!is_array($uris) || $uris === [] || count($uris) > self::MAX_REDIRECT_URIS) {
            return self::fail(400, 'invalid_redirect_uri', 'redirect_uris must list 1 to ' . self::MAX_REDIRECT_URIS . ' addresses.');
        }
        $clean = [];
        foreach ($uris as $uri) {
            if (!is_string($uri) || !self::validRedirectUri($uri)) {
                return self::fail(400, 'invalid_redirect_uri', 'Each redirect URI must use https, or http on localhost or 127.0.0.1, with no fragment.');
            }
            $clean[] = $uri;
        }

        $grantTypes = $meta['grant_types'] ?? self::GRANT_TYPES;
        if (!is_array($grantTypes) || $grantTypes === [] || array_diff($grantTypes, self::GRANT_TYPES) !== [] || !in_array('authorization_code', $grantTypes, true)) {
            return self::fail(400, 'invalid_client_metadata', 'grant_types may only be authorization_code and refresh_token.');
        }
        $responseTypes = $meta['response_types'] ?? ['code'];
        if (!is_array($responseTypes) || $responseTypes !== ['code']) {
            return self::fail(400, 'invalid_client_metadata', 'response_types may only be code.');
        }

        // Public clients (PKCE, no secret) are what MCP apps use. A client that asks for a secret gets
        // one, sent in the body (client_secret_post); Basic auth would collide with WordPress's own
        // application-password check on the Authorization header.
        $asked  = $meta['token_endpoint_auth_method'] ?? 'none';
        $method = $asked === 'none' ? 'none' : (in_array($asked, ['client_secret_post', 'client_secret_basic'], true) ? 'client_secret_post' : '');
        if ($method === '') {
            return self::fail(400, 'invalid_client_metadata', 'token_endpoint_auth_method must be none or client_secret_post.');
        }

        $now = $this->now();
        $this->prune();
        $off        = !Access::enabled();
        $cap        = $off ? self::MAX_CLIENTS_WHILE_OFF : self::MAX_CLIENTS;
        $evictAfter = $off ? self::EVICT_AFTER_WHILE_OFF : self::EVICT_AFTER;
        if ($this->store->countClients() >= $cap) {
            // Never an app registered in the last hour (minutes while AI is off) or one in the middle of
            // signing in (a grant, even a pending one): a flood must not push out an app being connected.
            $oldest = $this->store->oldestUnusedClient($now - $evictAfter);
            if ($oldest === null) {
                return self::fail(429, 'too_many_clients', $off
                    ? 'Too many apps are registered on this site right now. Try again in a few minutes.'
                    : 'Too many apps are registered on this site right now. Try again in an hour, or ask the owner to disconnect an app in Softminal Cache → AI.');
            }
            $this->store->deleteClient($oldest);
        }

        $name   = isset($meta['client_name']) && is_string($meta['client_name']) ? self::cleanName($meta['client_name']) : '';
        $secret = $method === 'client_secret_post' ? bin2hex(random_bytes(32)) : '';
        $client = [
            'client_id'     => self::CLIENT_PREFIX . bin2hex(random_bytes(16)),
            'secret_hash'   => $secret !== '' ? Tokens::hash($secret) : '',
            'name'          => $name,
            'redirect_uris' => $clean,
            'auth_method'   => $method,
            'created'       => $now,
            'last_used'     => 0,
        ];
        $this->store->addClient($client);

        $body = [
            'client_id'                  => $client['client_id'],
            'client_id_issued_at'        => $now,
            'client_name'                => $name,
            'redirect_uris'              => $clean,
            'grant_types'                => array_values(array_unique(array_merge(['authorization_code'], array_values(array_filter($grantTypes, 'is_string'))))),
            'response_types'             => ['code'],
            'token_endpoint_auth_method' => $method,
        ];
        if ($secret !== '') {
            $body['client_secret']            = $secret;
            $body['client_secret_expires_at'] = 0;
        }

        return ['status' => 201, 'body' => $body];
    }

    /** A redirect URI apps may register: https anywhere, or http on this computer (RFC 8252 loopback). */
    public static function validRedirectUri(string $uri): bool
    {
        if ($uri === '' || strlen($uri) > self::MAX_URI_LENGTH || preg_match('/[\x00-\x20\x7F"<>\\\\`{}|^]/', $uri) === 1) {
            return false;
        }
        $parts = wp_parse_url($uri);
        if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host']) || isset($parts['fragment']) || isset($parts['user']) || isset($parts['pass'])) {
            return false;
        }
        $scheme = strtolower((string) $parts['scheme']);
        if ($scheme === 'https') {
            return true;
        }

        return $scheme === 'http' && self::loopback((string) $parts['host']);
    }

    private static function loopback(string $host): bool
    {
        return in_array(strtolower(trim($host, '[]')), ['localhost', '127.0.0.1', '::1'], true);
    }

    /**
     * The registered redirect URI this one matches, or null. Exact string match only, except that a
     * loopback http address may use any port (RFC 8252 section 7.3: native apps such as Claude Code
     * pick a free port each time).
     *
     * @param list<string> $registered
     */
    public static function matchRedirect(array $registered, string $given): ?string
    {
        foreach ($registered as $uri) {
            if (hash_equals($uri, $given)) {
                return $uri;
            }
        }
        $port = static function (string $uri): ?string {
            $parts = wp_parse_url($uri);
            if (!is_array($parts) || strtolower((string) ($parts['scheme'] ?? '')) !== 'http' || !self::loopback((string) ($parts['host'] ?? ''))) {
                return null;
            }

            return (string) preg_replace('#^(http://(?:\[[^\]]+\]|[^/:?\#]+)):\d+#i', '$1', $uri);
        };
        $plain = $port($given);
        if ($plain === null || !self::validRedirectUri($given)) {
            return null;
        }
        foreach ($registered as $uri) {
            $registeredPlain = $port($uri);
            if ($registeredPlain !== null && hash_equals($registeredPlain, $plain)) {
                return $given;
            }
        }

        return null;
    }

    // ------------------------------------------------------------------ authorization request

    /**
     * Check an authorization request. When the client or the redirect URI is wrong, the browser must
     * not be sent anywhere (no `redirect` in the result): the page shows the error. Other problems go
     * back to the app as an error on its own redirect URI.
     *
     * @param array<string, mixed> $params
     * @return Check
     */
    public function checkAuthorize(array $params): array
    {
        $clientId = self::param($params, 'client_id');
        $client   = $clientId !== '' && strlen($clientId) <= 64 ? $this->store->client($clientId) : null;
        if ($client === null) {
            return ['ok' => false, 'error' => 'invalid_client', 'description' => 'This app is not registered on this site, or its registration expired. Start connecting again in the app.'];
        }

        $given = self::param($params, 'redirect_uri');
        if ($given === '') {
            if (count($client['redirect_uris']) !== 1) {
                return ['ok' => false, 'error' => 'invalid_request', 'description' => 'The app did not say where to return.'];
            }
            $redirect = $client['redirect_uris'][0];
        } else {
            $redirect = self::matchRedirect($client['redirect_uris'], $given);
            if ($redirect === null) {
                return ['ok' => false, 'error' => 'invalid_request', 'description' => 'The return address does not match the one the app registered.'];
            }
        }

        $state = self::param($params, 'state');
        $back  = static fn(string $error, string $description): array => [
            'ok'          => false,
            'error'       => $error,
            'description' => $description,
            'redirect'    => self::errorRedirect($redirect, $error, $description, $state),
        ];

        if (strlen($state) > self::MAX_STATE_LENGTH) {
            return ['ok' => false, 'error' => 'invalid_request', 'description' => 'The state value is too long.'];
        }
        if (self::param($params, 'response_type') !== 'code') {
            return $back('unsupported_response_type', 'Only response_type=code is supported.');
        }
        $challenge = self::param($params, 'code_challenge');
        $method    = self::param($params, 'code_challenge_method');
        if ($challenge === '' || $method !== 'S256' || preg_match(self::PKCE_PATTERN, $challenge) !== 1) {
            return $back('invalid_request', 'PKCE is required: send code_challenge with code_challenge_method=S256.');
        }

        $resource = self::param($params, 'resource');
        if ($resource !== '' && Urls::canonical($resource) !== Urls::canonical(Urls::resource())) {
            return $back('invalid_target', 'The resource must be this site\'s MCP address: ' . Urls::resource());
        }

        return [
            'ok'      => true,
            'client'  => $client,
            'request' => [
                'client_id'      => $client['client_id'],
                'client_name'    => $client['name'],
                'redirect_uri'   => $redirect,
                'redirect_given' => $given !== '',
                'state'          => $state,
                'code_challenge' => $challenge,
                'resource'       => Urls::resource(),
                'scope'          => mb_substr(self::param($params, 'scope'), 0, 200),
            ],
        ];
    }

    /** True while another connection fits. */
    public function roomForConnection(): bool
    {
        return count($this->store->activeGrants()) < self::MAX_CONNECTIONS;
    }

    /**
     * The owner clicked Allow: make the one-time code. The browser then goes to the returned address.
     *
     * @param Request $request A request checkAuthorize() accepted.
     * @return string|null The address to send the browser to, or null when there are too many connections.
     */
    public function approve(array $request, int $userId, string $level, int $days): ?string
    {
        $this->prune();
        if (!$this->roomForConnection()) {
            return null;
        }
        $now  = $this->now();
        $code = self::CODE_PREFIX . bin2hex(random_bytes(32));
        $this->store->addGrant([
            'grant_id'        => bin2hex(random_bytes(8)),
            'client_id'       => $request['client_id'],
            'user_id'         => $userId,
            'level'           => $level === Tokens::CHANGE ? Tokens::CHANGE : Tokens::READ,
            'status'          => 'pending',
            'resource'        => $request['resource'],
            'redirect_uri'    => $request['redirect_uri'],
            'redirect_given'  => $request['redirect_given'],
            'code_challenge'  => $request['code_challenge'],
            'code_hash'       => Tokens::hash($code),
            'code_expires'    => $now + self::CODE_TTL,
            'access_hash'     => '',
            'access_expires'  => 0,
            'refresh_hash'    => '',
            'refresh_expires' => 0,
            'old_refresh'     => [],
            'ends'            => in_array($days, self::END_DAYS, true) && $days > 0 ? $now + $days * DAY_IN_SECONDS : 0,
            'created'         => $now,
            'last_used'       => 0,
        ]);

        return self::withQuery($request['redirect_uri'], ['code' => $code, 'state' => $request['state'], 'iss' => Urls::issuer()]);
    }

    /**
     * The owner clicked Deny (RFC 6749 section 4.1.2.1).
     *
     * @param Request $request
     */
    public static function deny(array $request): string
    {
        return self::errorRedirect($request['redirect_uri'], 'access_denied', 'The site owner did not allow access.', $request['state']);
    }

    private static function errorRedirect(string $redirect, string $error, string $description, string $state): string
    {
        return self::withQuery($redirect, ['error' => $error, 'error_description' => $description, 'state' => $state, 'iss' => Urls::issuer()]);
    }

    /**
     * @param array<string, string> $query Empty values are left out.
     */
    private static function withQuery(string $url, array $query): string
    {
        $query = array_filter($query, static fn(string $value): bool => $value !== '');

        return $url . (strpos($url, '?') === false ? '?' : '&') . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
    }

    // ------------------------------------------------------------------ token endpoint

    /**
     * The token endpoint (form fields of the POST body).
     *
     * @param array<string, mixed> $params
     * @return Reply
     */
    public function token(array $params): array
    {
        $type = self::param($params, 'grant_type');
        if ($type === '') {
            return self::fail(400, 'invalid_request', 'grant_type is missing.');
        }
        if (!in_array($type, self::GRANT_TYPES, true)) {
            return self::fail(400, 'unsupported_grant_type', 'Only authorization_code and refresh_token are supported.');
        }

        $client = $this->authenticateClient($params);
        if ($client === null) {
            return self::fail(401, 'invalid_client', 'Unknown client, or the client secret is wrong.');
        }

        return $type === 'authorization_code' ? $this->exchangeCode($client, $params) : $this->refresh($client, $params);
    }

    /**
     * @param array<string, mixed> $params
     * @return Client|null
     */
    private function authenticateClient(array $params): ?array
    {
        $clientId = self::param($params, 'client_id');
        $client   = $clientId !== '' && strlen($clientId) <= 64 ? $this->store->client($clientId) : null;
        if ($client === null) {
            return null;
        }
        if ($client['auth_method'] === 'client_secret_post') {
            $secret = self::param($params, 'client_secret');
            if ($secret === '' || !hash_equals($client['secret_hash'], Tokens::hash($secret))) {
                return null;
            }
        }

        return $client;
    }

    /**
     * @param Client               $client
     * @param array<string, mixed> $params
     * @return Reply
     */
    private function exchangeCode(array $client, array $params): array
    {
        $code     = self::param($params, 'code');
        $verifier = self::param($params, 'code_verifier');
        if ($code === '' || $verifier === '') {
            return self::fail(400, 'invalid_request', 'code and code_verifier are required.');
        }
        if (strpos($code, self::CODE_PREFIX) !== 0) {
            return self::fail(400, 'invalid_grant', 'The code is not valid.');
        }

        $grant = $this->store->grantBy('code_hash', Tokens::hash($code));
        if ($grant === null) {
            return self::fail(400, 'invalid_grant', 'The code is not valid, was already used, or has expired.');
        }
        if ($grant['status'] !== 'pending') {
            // A code used twice: someone may have copied it. The connection made with it ends (OAuth 2.1 section 4.1.3).
            $this->store->deleteGrant($grant['grant_id']);

            return self::fail(400, 'invalid_grant', 'The code was already used. The connection made with it has been ended.');
        }

        $now     = $this->now();
        $problem = '';
        if ($grant['code_expires'] < $now) {
            $problem = 'The code has expired. Start connecting again.';
        } elseif (!hash_equals($grant['client_id'], $client['client_id'])) {
            $problem = 'The code was made for another app.';
        } elseif (!self::sameRedirect($grant, self::param($params, 'redirect_uri'))) {
            $problem = 'redirect_uri does not match the authorization request.';
        } elseif (preg_match(self::PKCE_PATTERN, $verifier) !== 1 || !hash_equals($grant['code_challenge'], self::challenge($verifier))) {
            $problem = 'The code_verifier does not match the code_challenge.';
        } elseif (!self::sameResource($grant, self::param($params, 'resource'))) {
            return $this->burn($grant, 'invalid_target', 'The resource must be this site\'s MCP address.');
        } elseif (!$this->ownerStillAllowed($grant['user_id'])) {
            $problem = 'The administrator who allowed this can no longer manage Softminal Cache.';
        }
        if ($problem !== '') {
            // One wrong try and the code is gone: it cannot be guessed at.
            return $this->burn($grant, 'invalid_grant', $problem);
        }

        $tokens = $this->newTokens($grant, $now);
        $done   = $this->store->updateGrant($grant['grant_id'], ['status' => 'active', 'last_used' => $now] + $tokens['fields'], ['status' => 'pending']);
        if (!$done) {
            // Another request used the code at the same moment.
            $this->store->deleteGrant($grant['grant_id']);

            return self::fail(400, 'invalid_grant', 'The code was already used.');
        }
        $this->store->touchClient($client['client_id'], $now);

        return ['status' => 200, 'body' => $tokens['body']];
    }

    /**
     * @param Client               $client
     * @param array<string, mixed> $params
     * @return Reply
     */
    private function refresh(array $client, array $params): array
    {
        $refresh = self::param($params, 'refresh_token');
        if ($refresh === '') {
            return self::fail(400, 'invalid_request', 'refresh_token is required.');
        }
        if (strpos($refresh, self::REFRESH_PREFIX) !== 0) {
            return self::fail(400, 'invalid_grant', 'The refresh token is not valid.');
        }

        $hash  = Tokens::hash($refresh);
        $grant = $this->store->grantBy('refresh_hash', $hash);
        if ($grant === null) {
            $old = $this->store->grantWithOldRefresh($hash);
            if ($old !== null) {
                // A refresh token that was already replaced came back: it may have been stolen. End the connection.
                $this->store->deleteGrant($old['grant_id']);

                return self::fail(400, 'invalid_grant', 'This refresh token was already used. The connection has been ended; connect again.');
            }

            return self::fail(400, 'invalid_grant', 'The refresh token is not valid. It may have been revoked or have expired.');
        }

        $now = $this->now();
        if ($grant['status'] !== 'active' || !hash_equals($grant['client_id'], $client['client_id'])) {
            return self::fail(400, 'invalid_grant', 'The refresh token is not valid.');
        }
        if ($grant['refresh_expires'] < $now || ($grant['ends'] > 0 && $grant['ends'] <= $now)) {
            $this->store->deleteGrant($grant['grant_id']);

            return self::fail(400, 'invalid_grant', 'The connection has expired. Connect again.');
        }
        if (!self::sameResource($grant, self::param($params, 'resource'))) {
            return self::fail(400, 'invalid_target', 'The resource must be this site\'s MCP address.');
        }
        if (!$this->ownerStillAllowed($grant['user_id'])) {
            return self::fail(400, 'invalid_grant', 'The administrator who allowed this can no longer manage Softminal Cache.');
        }

        $tokens = $this->newTokens($grant, $now);
        $old    = $grant['old_refresh'];
        $old[]  = $grant['refresh_hash'];
        $done   = $this->store->updateGrant($grant['grant_id'], ['old_refresh' => $old] + $tokens['fields'], ['status' => 'active', 'refresh_hash' => $grant['refresh_hash']]);
        if (!$done) {
            return self::fail(400, 'invalid_grant', 'This refresh token was just used by another request.');
        }

        return ['status' => 200, 'body' => $tokens['body']];
    }

    /**
     * A new access token and refresh token for a grant.
     *
     * @param Grant $grant
     * @return array{fields: array{access_hash: string, access_expires: int, refresh_hash: string, refresh_expires: int}, body: array<string, mixed>}
     */
    private function newTokens(array $grant, int $now): array
    {
        $access  = self::ACCESS_PREFIX . bin2hex(random_bytes(32));
        $refresh = self::REFRESH_PREFIX . bin2hex(random_bytes(32));
        $until   = $now + self::REFRESH_TTL;
        if ($grant['ends'] > 0) {
            $until = min($until, $grant['ends']);
        }
        $accessUntil = min($now + self::ACCESS_TTL, $until);

        return [
            'fields' => [
                'access_hash'     => Tokens::hash($access),
                'access_expires'  => $accessUntil,
                'refresh_hash'    => Tokens::hash($refresh),
                'refresh_expires' => $until,
            ],
            'body'   => [
                'access_token'  => $access,
                'token_type'    => 'Bearer',
                'expires_in'    => max(1, $accessUntil - $now),
                'refresh_token' => $refresh,
                'scope'         => $grant['level'] === Tokens::CHANGE ? 'read change' : 'read',
            ],
        ];
    }

    /**
     * @param Grant $grant
     * @return Reply
     */
    private function burn(array $grant, string $error, string $description): array
    {
        $this->store->deleteGrant($grant['grant_id']);

        return self::fail(400, $error, $description);
    }

    /**
     * @param Grant $grant
     */
    private static function sameRedirect(array $grant, string $given): bool
    {
        if ($given === '') {
            return !$grant['redirect_given'];
        }

        return hash_equals($grant['redirect_uri'], $given);
    }

    /**
     * @param Grant $grant
     */
    private static function sameResource(array $grant, string $given): bool
    {
        return $given === '' || Urls::canonical($given) === Urls::canonical($grant['resource']);
    }

    private function ownerStillAllowed(int $userId): bool
    {
        $user = get_userdata($userId);

        return $user instanceof \WP_User && user_can($user, 'manage_options');
    }

    /** The S256 code challenge of a verifier (RFC 7636 section 4.2). */
    public static function challenge(string $verifier): string
    {
        // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- base64url of a SHA-256 digest, as RFC 7636 defines it
        return rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
    }

    // ------------------------------------------------------------------ revocation (RFC 7009)

    /**
     * Revoke by token, as the app asks. Always "ok" (RFC 7009 section 2.2), whatever was sent.
     *
     * @param array<string, mixed> $params
     * @return Reply
     */
    public function revokeToken(array $params): array
    {
        $client = $this->authenticateClient($params);
        if ($client === null) {
            return self::fail(401, 'invalid_client', 'Unknown client, or the client secret is wrong.');
        }
        $token = self::param($params, 'token');
        $hash  = $token !== '' ? Tokens::hash($token) : '';
        $grant = null;
        if (strpos($token, self::ACCESS_PREFIX) === 0) {
            $grant = $this->store->grantBy('access_hash', $hash);
        } elseif (strpos($token, self::REFRESH_PREFIX) === 0) {
            $grant = $this->store->grantBy('refresh_hash', $hash);
        }
        if ($grant !== null && hash_equals($grant['client_id'], $client['client_id'])) {
            $this->store->deleteGrant($grant['grant_id']);
        }

        return ['status' => 200, 'body' => []];
    }

    // ------------------------------------------------------------------ the MCP endpoint and the screen

    /** True when the text has the shape of one of our access tokens. */
    public static function looksLikeAccess(string $text): bool
    {
        return preg_match('/^' . self::ACCESS_PREFIX . '[a-f0-9]{64}$/', $text) === 1;
    }

    /**
     * The connection an access token belongs to, shaped like a connection token for Gate and the
     * endpoint, while it is valid: active, not expired, issued for this MCP endpoint.
     *
     * @return Token|null
     */
    public function verifyAccess(string $plain): ?array
    {
        if (!self::looksLikeAccess($plain)) {
            return null;
        }
        $grant = $this->store->grantBy('access_hash', Tokens::hash($plain));
        $now   = $this->now();
        if ($grant === null || $grant['status'] !== 'active' || $grant['access_expires'] <= $now || ($grant['ends'] > 0 && $grant['ends'] <= $now)) {
            return null;
        }
        // Audience: a token made for another resource (or before the site moved) is not for us.
        if (Urls::canonical($grant['resource']) !== Urls::canonical(Urls::resource())) {
            return null;
        }
        $client = $this->store->client($grant['client_id']);

        return [
            'id'        => self::ID_PREFIX . $grant['grant_id'],
            'name'      => $client !== null && $client['name'] !== '' ? $client['name'] : __('AI app', 'softminal-cache'),
            'level'     => $grant['level'] === Tokens::CHANGE ? Tokens::CHANGE : Tokens::READ,
            'hash'      => '',
            'created'   => $grant['created'],
            'last_used' => $grant['last_used'],
            'user_id'   => $grant['user_id'],
            'expires'   => $grant['ends'],
        ];
    }

    /** Record that a connection was used (at most once a minute). */
    public function touch(string $id): void
    {
        $grantId = self::grantId($id);
        $now     = $this->now();
        foreach ($this->store->activeGrants() as $grant) {
            if ($grant['grant_id'] === $grantId && $grant['last_used'] < $now - Tokens::TOUCH_EVERY) {
                $this->store->updateGrant($grantId, ['last_used' => $now]);
            }
        }
    }

    /**
     * Revoke a connection from the screen: its access and refresh tokens stop at once.
     *
     * @param string $id "oauth-…" as the screen shows it.
     */
    public function revoke(string $id): bool
    {
        $grantId = self::grantId($id);

        return $grantId !== '' && $this->store->deleteGrant($grantId);
    }

    public static function isConnectionId(string $id): bool
    {
        return strpos($id, self::ID_PREFIX) === 0;
    }

    private static function grantId(string $id): string
    {
        return self::isConnectionId($id) ? substr($id, strlen(self::ID_PREFIX)) : '';
    }

    /**
     * Connections for the Connected apps list.
     *
     * @return list<Shown>
     */
    public function connections(): array
    {
        $now  = $this->now();
        $list = [];
        foreach ($this->store->activeGrants() as $grant) {
            $client = $this->store->client($grant['client_id']);
            $user   = get_userdata($grant['user_id']);
            $list[] = [
                'id'        => self::ID_PREFIX . $grant['grant_id'],
                'kind'      => 'oauth',
                'name'      => $client !== null && $client['name'] !== '' ? $client['name'] : __('AI app', 'softminal-cache'),
                'level'     => $grant['level'] === Tokens::CHANGE ? Tokens::CHANGE : Tokens::READ,
                'created'   => $grant['created'],
                'last_used' => $grant['last_used'],
                'user_id'   => $grant['user_id'],
                'user'      => $user instanceof \WP_User ? (string) $user->display_name : '',
                'expires'   => $grant['ends'],
                'expired'   => ($grant['ends'] > 0 && $grant['ends'] <= $now) || $grant['refresh_expires'] < $now,
                'via'       => strtolower((string) wp_parse_url($grant['redirect_uri'], PHP_URL_HOST)),
            ];
        }

        return $list;
    }

    /** Remove codes, connections and apps that can never be used again. */
    public function prune(): void
    {
        $this->store->prune($this->now(), self::UNUSED_CLIENT, self::IDLE_CLIENT);
    }

    // ------------------------------------------------------------------ helpers

    /** An app name for the screen: printable text, at most 60 characters ('' when none was sent). */
    public static function cleanName(string $name): string
    {
        $name = trim((string) preg_replace('/[\x00-\x1F\x7F]+/', ' ', wp_strip_all_tags($name)));

        return mb_substr($name, 0, 60);
    }

    /**
     * One request parameter as a string ('' when missing or not a string).
     *
     * @param array<string, mixed> $params
     */
    private static function param(array $params, string $name): string
    {
        return isset($params[$name]) && is_string($params[$name]) ? $params[$name] : '';
    }

    /**
     * An OAuth error reply (RFC 6749 section 5.2).
     *
     * @return Reply
     */
    public static function fail(int $status, string $error, string $description): array
    {
        return ['status' => $status, 'body' => ['error' => $error, 'error_description' => $description]];
    }
}

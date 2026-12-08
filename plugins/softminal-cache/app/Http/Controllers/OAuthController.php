<?php

namespace SoftminalCache\App\Http\Controllers;

use SoftminalCache\App\Ai\Access;
use SoftminalCache\App\Ai\Gate;
use SoftminalCache\App\Ai\OAuth\Metadata;
use SoftminalCache\App\Ai\OAuth\Server;
use SoftminalCache\App\Ai\OAuth\Urls;
use SoftminalCache\Framework\Http\Controller;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * The sign-in ("paste the address only") endpoints under /oauth: discovery documents, client
 * registration, the authorization redirect into wp-admin, the token endpoint and revocation.
 *
 * All are in the 'public' route group: apps call them without a WordPress login, and the login cookie
 * is never used here. The owner's decision happens on the consent page in wp-admin (OAuth\Consent).
 * The kill switch, plain http and plain permalinks close them all (OAuth\Urls::closed()).
 */
class OAuthController extends Controller
{
    /** Registrations per address per hour (an app registers once per new connection). */
    const REGISTER_PER_HOUR = 30;

    /** Authorization redirects per address per minute. */
    const AUTHORIZE_PER_MINUTE = 60;

    public function resourceMetadata(\WP_REST_Request $request): \WP_REST_Response
    {
        $closed = Urls::closed();

        return $closed !== '' ? $this->oauthError(404, 'not_found', $closed) : $this->json(200, Metadata::protectedResource(), true);
    }

    public function serverMetadata(\WP_REST_Request $request): \WP_REST_Response
    {
        $closed = Urls::closed();

        return $closed !== '' ? $this->oauthError(404, 'not_found', $closed) : $this->json(200, Metadata::authorizationServer(), true);
    }

    public function openIdMetadata(\WP_REST_Request $request): \WP_REST_Response
    {
        $closed = Urls::closed();

        return $closed !== '' ? $this->oauthError(404, 'not_found', $closed) : $this->json(200, Metadata::authorizationServer(true), true);
    }

    /** An empty key set: no ID tokens or signed tokens are issued (see Metadata). */
    public function jwks(\WP_REST_Request $request): \WP_REST_Response
    {
        return $this->json(200, ['keys' => []], true);
    }

    /** Dynamic client registration (RFC 7591): JSON body in, 201 with the client_id out. */
    public function register(\WP_REST_Request $request): \WP_REST_Response
    {
        $closed = Urls::closed();
        if ($closed !== '') {
            return $this->oauthError(404, 'not_found', $closed);
        }
        if (!Gate::hit('oauth_register', self::ip(), self::REGISTER_PER_HOUR, HOUR_IN_SECONDS)) {
            return $this->oauthError(429, 'invalid_client_metadata', 'Too many registrations from this address. Try again later.', HOUR_IN_SECONDS);
        }
        $reply = Server::instance()->register($request->get_json_params());

        return $this->json($reply['status'], $reply['body']);
    }

    /**
     * The authorization endpoint. It only sends the browser on to the consent page in wp-admin
     * (which logs the owner in first when needed and checks everything); it has no query of its own,
     * so every client can add its parameters to it.
     */
    public function authorize(\WP_REST_Request $request): \WP_REST_Response
    {
        $closed = Urls::closed();
        if ($closed !== '') {
            return $this->oauthError(404, 'not_found', $closed);
        }
        if (!Gate::hit('oauth_authorize', self::ip(), self::AUTHORIZE_PER_MINUTE, MINUTE_IN_SECONDS)) {
            return $this->oauthError(429, 'temporarily_unavailable', 'Too many requests. Wait a minute, then try again.', MINUTE_IN_SECONDS);
        }

        $pass = [];
        foreach (['response_type', 'client_id', 'redirect_uri', 'state', 'code_challenge', 'code_challenge_method', 'resource', 'scope'] as $name) {
            $value = $request->get_query_params()[$name] ?? null;
            if (is_string($value) && $value !== '' && strlen($value) <= 2000) {
                $pass[$name] = $value;
            }
        }
        $response = new \WP_REST_Response(null, 302);
        $response->header('Location', Urls::consent() . '&' . http_build_query($pass, '', '&', PHP_QUERY_RFC3986));
        $response->header('Cache-Control', 'no-store');
        $response->header('Referrer-Policy', 'no-referrer');

        return $response;
    }

    /** The token endpoint: form fields in the body (never the query), JSON out, never cached. */
    public function token(\WP_REST_Request $request): \WP_REST_Response
    {
        $closed = Urls::closed();
        if ($closed !== '') {
            return $this->oauthError(404, 'not_found', $closed);
        }
        if (!Access::enabled()) {
            return $this->oauthError(400, 'invalid_grant', 'AI access is off. The site owner can turn it on in Softminal Cache → AI, then connect again.');
        }

        $ip    = self::ip();
        $reply = Server::instance()->token($request->get_body_params());
        if ($reply['status'] === 200) {
            // A working code or refresh token always passes, even from a locked-out address.
            return $this->json(200, $reply['body']);
        }
        if (in_array($reply['body']['error'] ?? '', ['invalid_grant', 'invalid_client'], true)) {
            if (Gate::lockedOut($ip)) {
                return $this->oauthError(429, 'invalid_grant', 'Too many wrong codes or tokens from this address. Try again in 15 minutes.', Gate::LOCK_SECONDS);
            }
            Gate::failed($ip);
        }

        return $this->json($reply['status'], $reply['body']);
    }

    /** Token revocation (RFC 7009): the app ends its own connection. */
    public function revoke(\WP_REST_Request $request): \WP_REST_Response
    {
        $closed = Urls::closed();
        if ($closed !== '') {
            return $this->oauthError(404, 'not_found', $closed);
        }
        $reply = Server::instance()->revokeToken($request->get_body_params());

        return $this->json($reply['status'], $reply['body']);
    }

    private function oauthError(int $status, string $error, string $description, int $retry = 0): \WP_REST_Response
    {
        $response = $this->json($status, ['error' => $error, 'error_description' => $description]);
        if ($retry > 0) {
            $response->header('Retry-After', (string) $retry);
        }

        return $response;
    }

    /**
     * @param array<string, mixed> $body
     */
    private function json(int $status, array $body, bool $cacheable = false): \WP_REST_Response
    {
        $response = new \WP_REST_Response($body === [] ? new \stdClass() : $body, $status);
        if ($cacheable) {
            $response->header('Cache-Control', 'public, max-age=300');
        } else {
            $response->header('Cache-Control', 'no-store');
            $response->header('Pragma', 'no-cache');
        }

        return $response;
    }

    private static function ip(): string
    {
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Only used as a rate-limit key after FILTER_VALIDATE_IP
        return isset($_SERVER['REMOTE_ADDR']) ? (string) filter_var(wp_unslash($_SERVER['REMOTE_ADDR']), FILTER_VALIDATE_IP) : '';
    }
}

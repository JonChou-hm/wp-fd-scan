<?php

namespace SoftminalCache\App\Http\Controllers;

use SoftminalCache\App\Ai\Access;
use SoftminalCache\App\Ai\Endpoint;
use SoftminalCache\App\Ai\Gate;
use SoftminalCache\App\Ai\OAuth\Urls;
use SoftminalCache\Framework\Http\Controller;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * POST /mcp: the built-in MCP endpoint for AI apps. The route is in the 'public' group because it never
 * uses the WordPress login cookie: this controller checks the Bearer token itself (Gate: a connection
 * token or a sign-in access token), then runs the call as the admin who made the token or allowed
 * the sign-in.
 */
class McpController extends Controller
{
    public function handle(\WP_REST_Request $request): \WP_REST_Response
    {
        if (Access::killed()) {
            return $this->refuse(403, 'AI access is turned off in wp-config.php (SOFTMINAL_CACHE_AI_DISABLED).');
        }
        if (!Gate::secureEnough(is_ssl(), (string) wp_parse_url(home_url('/'), PHP_URL_HOST))) {
            return $this->refuse(403, 'AI access needs https, so the token is not sent in plain text.');
        }
        if (!Gate::originAllowed((string) $request->get_header('origin'), home_url('/'))) {
            return $this->refuse(403, 'Requests from other websites are not allowed.');
        }

        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Only used as a lockout key after FILTER_VALIDATE_IP
        $ip = isset($_SERVER['REMOTE_ADDR']) ? (string) filter_var(wp_unslash($_SERVER['REMOTE_ADDR']), FILTER_VALIDATE_IP) : '';
        $headers = [];
        foreach ($request->get_headers() as $name => $values) {
            $headers[(string) $name] = is_array($values) ? (string) reset($values) : (string) $values;
        }
        $plain = Gate::tokenFrom($headers, $_SERVER);
        // Without a token the app is told where to sign in (401 + resource_metadata), even while AI
        // access is off: the sign-in page then offers the owner to switch it on.
        if ($plain !== '' && !Access::enabled()) {
            return $this->refuse(403, 'AI access is off. The site owner can turn it on in Softminal Cache → AI.');
        }
        $token = Gate::authenticate($plain, $ip);
        if (Gate::refused($token)) {
            return $this->refuse($token['status'], $token['message'], $token['retry'] ?? 0, !empty($token['invalid']));
        }

        // From here the call runs as the token's owner, with the admin screen's capability check.
        wp_set_current_user($token['user_id']);
        if (!current_user_can(Gate::CAPABILITY)) {
            return $this->refuse(403, 'The administrator who made this token can no longer manage Softminal Cache.');
        }
        if (!Gate::withinRate($token['id'])) {
            return $this->refuse(429, 'Too many calls. Wait a minute, then try again.', 60);
        }
        Gate::touch($token['id']);

        $version = (string) $request->get_header('mcp_protocol_version');
        if ($version !== '' && !in_array($version, Endpoint::VERSIONS, true)) {
            return $this->reply(400, Endpoint::error(null, Endpoint::INVALID_REQUEST, 'Unsupported MCP-Protocol-Version. Supported: ' . implode(', ', Endpoint::VERSIONS) . '.'));
        }

        $reply = (new Endpoint($token))->handle($request->get_body());

        return $this->reply($reply['status'], $reply['body']);
    }

    /** GET (a server-sent event stream) and DELETE (ending a session) are not offered. */
    public function notAllowed(\WP_REST_Request $request): \WP_REST_Response
    {
        $response = $this->reply(405, Endpoint::error(null, Endpoint::INVALID_REQUEST, 'Method not allowed. Send JSON-RPC messages with POST.'));
        $response->header('Allow', 'POST');

        return $response;
    }

    private function refuse(int $status, string $message, int $retry = 0, bool $invalidToken = false): \WP_REST_Response
    {
        $response = $this->reply($status, Endpoint::error(null, -32001, $message));
        if ($status === 401) {
            $response->header('WWW-Authenticate', self::challenge($invalidToken));
        }
        if ($retry > 0) {
            $response->header('Retry-After', (string) $retry);
        }

        return $response;
    }

    /**
     * The Bearer challenge (RFC 6750 section 3, RFC 9728 section 5.1): where the protected resource
     * metadata is, so an app that only has the address can find the sign-in. error="invalid_token"
     * only when a token was sent and was wrong.
     */
    public static function challenge(bool $invalidToken): string
    {
        $parts = ['realm="softminal-cache"'];
        if (Urls::available()) {
            $parts[] = 'resource_metadata="' . Urls::resourceMetadata() . '"';
        }
        if ($invalidToken) {
            $parts[] = 'error="invalid_token"';
        }

        return 'Bearer ' . implode(', ', $parts);
    }

    /**
     * @param array<string, mixed>|null $body Null for "accepted, nothing to say" (sent with no body).
     */
    private function reply(int $status, ?array $body): \WP_REST_Response
    {
        $response = new \WP_REST_Response($body, $status);
        $response->header('Cache-Control', 'no-store');
        if ($body === null) {
            add_filter('rest_pre_serve_request', [self::class, 'emptyBody'], 10, 2);
        }

        return $response;
    }

    /**
     * A 202 for a notification carries no body (WordPress would otherwise print "null").
     *
     * @param bool  $served
     * @param mixed $result
     */
    public static function emptyBody($served, $result): bool
    {
        if ($result instanceof \WP_REST_Response && $result->get_status() === 202 && $result->get_data() === null) {
            return true;
        }

        return (bool) $served;
    }
}

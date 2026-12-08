<?php

namespace SoftminalCache\App\Http\Controllers;

use SoftminalCache\App\Ai\Abilities;
use SoftminalCache\App\Ai\Access;
use SoftminalCache\App\Ai\ActivityLog;
use SoftminalCache\App\Ai\Approvals;
use SoftminalCache\App\Ai\Gate;
use SoftminalCache\App\Ai\OAuth\Server;
use SoftminalCache\App\Ai\OAuth\Urls;
use SoftminalCache\App\Ai\Tokens;
use SoftminalCache\Framework\Http\Controller;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * The AI screen: the switch, connection tokens, sign-in connections, approvals and the activity list.
 * Admin screen only (manage_options, routes.php); AI apps themselves can never reach these routes with
 * their token. Approve and Deny also need the owner's browser session (see ownerSession()).
 *
 * @phpstan-import-type Request from \SoftminalCache\App\Ai\ApprovalStore
 */
class AiController extends Controller
{
    public function state(\WP_REST_Request $request): \WP_REST_Response
    {
        return $this->success($this->payload());
    }

    public function settings(\WP_REST_Request $request): \WP_REST_Response
    {
        if (Access::killed()) {
            return $this->error(__('AI access is turned off in wp-config.php.', 'softminal-cache'), 409);
        }
        $data = $this->validated($request, ['enabled' => 'sometimes|boolean', 'notify' => 'sometimes|boolean']);
        if (array_key_exists('notify', $data)) {
            $notify = (bool) filter_var($data['notify'], FILTER_VALIDATE_BOOLEAN);
            Access::setNotify($notify);
            if (!array_key_exists('enabled', $data)) {
                return $this->success($this->payload(), $notify ? __('You get an email when an AI app asks.', 'softminal-cache') : __('No emails about AI requests.', 'softminal-cache'));
            }
        }
        if (!array_key_exists('enabled', $data)) {
            return $this->error(__('Nothing to change.', 'softminal-cache'), 422);
        }
        $on = (bool) filter_var($data['enabled'], FILTER_VALIDATE_BOOLEAN);
        Access::setEnabled($on);

        return $this->success($this->payload(), $on ? __('AI access is on.', 'softminal-cache') : __('AI access is off.', 'softminal-cache'));
    }

    /** The owner's Approve: the app may now make that exact call once, within 1 hour. */
    public function approve(\WP_REST_Request $request): \WP_REST_Response
    {
        return $this->decide($request, true);
    }

    /** The owner's Deny. */
    public function deny(\WP_REST_Request $request): \WP_REST_Response
    {
        return $this->decide($request, false);
    }

    /**
     * A decision may only come from the owner's own browser: a logged-in session with the REST nonce of
     * this screen. An application password (used by apps and the WordPress abilities) or an AI token can
     * never approve, so an app cannot say yes to its own request.
     */
    public static function ownerSession(\WP_REST_Request $request): bool
    {
        if (function_exists('rest_get_authenticated_app_password') && rest_get_authenticated_app_password() !== null) {
            return false;
        }
        $nonce = (string) $request->get_header('x_wp_nonce');

        return is_user_logged_in() && $nonce !== '' && wp_verify_nonce($nonce, 'wp_rest') !== false;
    }

    private function decide(\WP_REST_Request $request, bool $approve): \WP_REST_Response
    {
        if (Access::killed()) {
            return $this->error(__('AI access is turned off in wp-config.php.', 'softminal-cache'), 409);
        }
        if (!self::ownerSession($request)) {
            return $this->error(__('Approve and Deny only work on the Softminal Cache screen in wp-admin.', 'softminal-cache'), 403);
        }
        $data   = $this->validated($request, ['id' => 'required|integer|min:1']);
        $userId = get_current_user_id();
        $done   = $approve ? Approvals::instance()->approve((int) $data['id'], $userId) : Approvals::instance()->deny((int) $data['id'], $userId);
        if ($done === null) {
            return $this->error(__('That request is no longer waiting. It may have run out or been decided already.', 'softminal-cache'), 409);
        }

        $user = wp_get_current_user();
        $by   = $user->display_name !== '' ? $user->display_name : $user->user_login;
        $summary = $approve
            /* translators: 1: name of the person who approved, 2: what the AI app asked to do */
            ? sprintf(__('Approved by %1$s: %2$s', 'softminal-cache'), $by, $done['summary'])
            /* translators: 1: name of the person who denied, 2: what the AI app asked to do */
            : sprintf(__('Denied by %1$s: %2$s', 'softminal-cache'), $by, $done['summary']);
        ActivityLog::add(['id' => $done['token_id'], 'name' => $done['token_name'], 'user_id' => $userId], $done['tool'], [], $approve, $summary, null, $done['status'], $done['id']);

        return $this->success(
            $this->payload(),
            $approve ? __('Approved. The app can now do this once, within 1 hour.', 'softminal-cache') : __('Denied. The app may not do this.', 'softminal-cache')
        );
    }

    /** Make a token. It is in this reply once and never again. */
    public function create(\WP_REST_Request $request): \WP_REST_Response
    {
        if (Access::killed()) {
            return $this->error(__('AI access is turned off in wp-config.php.', 'softminal-cache'), 409);
        }
        $data = $this->validated($request, [
            'name'    => 'required|string|max:60',
            'level'   => 'required|in:' . implode(',', Tokens::LEVELS),
            'expires' => 'sometimes|integer|in:' . implode(',', Tokens::EXPIRY_DAYS),
        ]);
        $made = Tokens::create((string) $data['name'], (string) $data['level'], get_current_user_id(), (int) ($data['expires'] ?? 0));
        if ($made === null) {
            return $this->error(__('There are too many connected apps. Revoke one first.', 'softminal-cache'), 409);
        }

        return $this->success(['token' => $made['token'], 'item' => $made['item']] + $this->payload(), __('Token created. Copy it now: it is shown only once.', 'softminal-cache'));
    }

    public function revoke(\WP_REST_Request $request): \WP_REST_Response
    {
        $data = $this->validated($request, ['id' => 'required|string|max:40']);
        $id   = (string) $data['id'];
        // Sign-in connections ("oauth-…"): the access and refresh tokens stop at once.
        $done = Server::isConnectionId($id) ? Server::instance()->revoke($id) : Tokens::revoke($id);
        if (!$done) {
            return $this->error(__('That app is not connected any more.', 'softminal-cache'), 404);
        }

        return $this->success($this->payload(), __('Access revoked. The app can no longer connect.', 'softminal-cache'));
    }

    /** @return array<string, mixed> */
    private function payload(): array
    {
        $activity = [];
        foreach (ActivityLog::recent(20) as $entry) {
            unset($entry['input']);
            $activity[] = $entry;
        }

        return [
            'enabled'  => Access::data()['enabled'],
            'killed'   => Access::killed(),
            'endpoint' => rest_url(SOFTMINAL_CACHE_API_NAMESPACE . '/mcp'),
            'secure'   => Gate::secureEnough(is_ssl(), (string) wp_parse_url(home_url('/'), PHP_URL_HOST)),
            'tokens'   => array_merge(
                array_map(static fn(array $token): array => $token + ['kind' => 'token', 'via' => ''], Tokens::all()),
                Server::instance()->connections()
            ),
            // "Paste the address only": offered with pretty permalinks; on a local address apps on the internet cannot reach the site.
            'oauth'    => [
                'available' => Urls::available(),
                'local'     => Urls::isLocalHost((string) wp_parse_url(home_url('/'), PHP_URL_HOST)),
            ],
            'activity' => $activity,
            'expiry'   => Tokens::EXPIRY_DAYS,
            'now'      => time(),
            'notify'   => Access::notify(),
            'approvals' => [
                'waiting' => array_map([self::class, 'shownRequest'], Approvals::instance()->waiting()),
                'recent'  => array_map([self::class, 'shownRequest'], Approvals::instance()->recent(15)),
            ],
            // The second way in for developers (WordPress abilities, MCP Adapter server).
            'developer' => [
                'abilities' => function_exists('wp_register_ability'),
                'adapter'   => Abilities::adapterActive(),
                'command'   => Abilities::adapterCommand(),
            ],
        ];
    }

    /**
     * A request for the screen (no hash, no raw input).
     *
     * @param Request $request
     * @return array<string, mixed>
     */
    private static function shownRequest(array $request): array
    {
        $by = $request['decided_by'] > 0 ? get_userdata($request['decided_by']) : false;

        return [
            'id'      => $request['id'],
            'app'     => $request['token_name'],
            'tool'    => $request['tool'],
            'summary' => $request['summary'],
            'details' => $request['details'],
            'status'  => $request['status'],
            'created' => $request['created'],
            'expires' => $request['expires'],
            'decided' => $request['decided'],
            'by'      => $by instanceof \WP_User ? (string) $by->display_name : '',
            'used'    => $request['used'],
            'result'  => $request['result'],
        ];
    }
}

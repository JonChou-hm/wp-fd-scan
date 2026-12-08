<?php

namespace SoftminalCache\App\Http\Controllers;

use SoftminalCache\App\ObjectCache\ObjectCache;
use SoftminalCache\Framework\Http\Controller;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * The Redis object cache: connection settings, test, on, off and clear. Every reply carries
 * ObjectCache::status(), which never includes the password.
 */
class ObjectCacheController extends Controller
{
    const RULES = [
        'scheme'         => 'sometimes|string|max:3',
        'host'           => 'sometimes|string|max:253',
        'port'           => 'sometimes|integer',
        'socket'         => 'sometimes|string|max:200',
        'database'       => 'sometimes|integer',
        'prefix'         => 'sometimes|string|max:40',
        'password'       => 'sometimes|string|max:500',
        'clear_password' => 'sometimes|boolean',
    ];

    public function save(\WP_REST_Request $request): \WP_REST_Response
    {
        $reply = ObjectCache::save($this->validated($request, self::RULES));
        if (!$reply['ok']) {
            return $this->error((string) ($reply['error'] ?? ''), ObjectCache::mayManage() ? 422 : 403);
        }

        return $this->success(ObjectCache::status(), __('Settings saved.', 'softminal-cache'));
    }

    public function enable(\WP_REST_Request $request): \WP_REST_Response
    {
        $reply = ObjectCache::enable();
        if (!$reply['ok']) {
            return $this->error((string) ($reply['error'] ?? ''), ObjectCache::mayManage() ? 422 : 403);
        }

        return $this->success(ObjectCache::status(), __('Object cache is on.', 'softminal-cache'));
    }

    public function disable(\WP_REST_Request $request): \WP_REST_Response
    {
        $reply = ObjectCache::disable();
        if (!$reply['ok']) {
            return $this->error((string) ($reply['error'] ?? ''), 403);
        }

        return $this->success(ObjectCache::status(), __('Object cache is off.', 'softminal-cache'));
    }

    /** Test the settings as typed (not saved yet), or the saved ones. */
    public function test(\WP_REST_Request $request): \WP_REST_Response
    {
        if (!ObjectCache::mayManage()) {
            return $this->error(ObjectCache::networkOnly(), 403);
        }
        $data = $this->validated($request, self::RULES);
        // A password typed for the test is used as typed, never stored.
        $typed = isset($data['password']) && $data['password'] !== '' ? (string) $data['password'] : null;
        unset($data['password'], $data['clear_password']);
        $stored   = ObjectCache::settings();
        $settings = ObjectCache::sanitize($data, $stored);
        // The saved password is only ever sent to the server it was saved for.
        if ($typed === null && !ObjectCache::sameServer($stored, $settings)) {
            $typed = '';
        }
        $result = ObjectCache::test($settings, $typed);

        return $this->success(['test' => $result] + ObjectCache::status());
    }

    public function flush(\WP_REST_Request $request): \WP_REST_Response
    {
        $reply = ObjectCache::flush();
        if (!$reply['ok']) {
            return $this->error((string) ($reply['error'] ?? ''), ObjectCache::mayManage() ? 422 : 403);
        }

        return $this->success(ObjectCache::status(), __('Object cache cleared.', 'softminal-cache'));
    }
}

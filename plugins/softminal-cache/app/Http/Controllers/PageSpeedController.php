<?php

namespace SoftminalCache\App\Http\Controllers;

use SoftminalCache\App\PageSpeed\PageSpeed;
use SoftminalCache\Framework\Http\Controller;

if (!defined('ABSPATH')) {
    exit;
}

/** "Check with Google": the stored results, one check, and the API key. Replies never include the key. */
class PageSpeedController extends Controller
{
    public function state(\WP_REST_Request $request): \WP_REST_Response
    {
        return $this->success(PageSpeed::status());
    }

    /** One page, one device; the screen calls this once for the phone and once for the desktop. */
    public function run(\WP_REST_Request $request): \WP_REST_Response
    {
        $data  = $this->validated($request, ['url' => 'required|string|max:2000', 'strategy' => 'required|string|in:mobile,desktop']);
        $reply = PageSpeed::run((string) $data['url'], (string) $data['strategy']);
        if (!$reply['ok']) {
            // needsKey tells the screen to open the key field.
            return $this->response(['success' => false, 'message' => (string) ($reply['error'] ?? ''), 'data' => ['needsKey' => !empty($reply['needsKey'])]], 422);
        }

        return $this->success(PageSpeed::status());
    }

    /** Save the key, or forget it with an empty one. */
    public function key(\WP_REST_Request $request): \WP_REST_Response
    {
        $data  = $this->validated($request, ['key' => 'present|string|max:100']);
        $reply = PageSpeed::saveKey((string) $data['key']);
        if (!$reply['ok']) {
            return $this->error((string) ($reply['error'] ?? ''), 422);
        }

        return $this->success(PageSpeed::status(), (string) $data['key'] === '' ? __('Key removed.', 'softminal-cache') : __('Key saved.', 'softminal-cache'));
    }
}

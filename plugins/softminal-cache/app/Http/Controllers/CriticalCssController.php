<?php

namespace SoftminalCache\App\Http\Controllers;

use SoftminalCache\App\Cache\Config;
use SoftminalCache\App\Cache\Purger;
use SoftminalCache\App\CriticalCss\CriticalCss;
use SoftminalCache\Framework\Http\Controller;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * The in-browser CSS generator: start (token and pages), save one kind of page, finish (pages are
 * emptied so the new CSS is used), clear everything.
 */
class CriticalCssController extends Controller
{
    public function start(\WP_REST_Request $request): \WP_REST_Response
    {
        if (!CriticalCss::mayGenerate()) {
            return $this->error(self::notAllowed(), 403);
        }
        $css = Config::get()['modules']['css'] ?? [];

        return $this->success(CriticalCss::start() + ['safelist' => array_values((array) ($css['safelist'] ?? []))]);
    }

    public function save(\WP_REST_Request $request): \WP_REST_Response
    {
        if (!CriticalCss::mayGenerate()) {
            return $this->error(self::notAllowed(), 403);
        }
        $data = $this->validated($request, [
            'key'      => 'required|string|max:60',
            'urls'     => 'sometimes|array',
            'critical' => 'sometimes|string',
            'sheets'   => 'sometimes|array',
            'skipped'  => 'sometimes|array',
        ]);
        $reply = CriticalCss::save((string) $data['key'], $data);
        if (!$reply['ok']) {
            return $this->error((string) ($reply['error'] ?? ''), 422);
        }

        return $this->success(CriticalCss::status());
    }

    public function finish(\WP_REST_Request $request): \WP_REST_Response
    {
        CriticalCss::finish();
        Purger::all();

        return $this->success(CriticalCss::status(), __('CSS generated. Pages will use it from now on.', 'softminal-cache'));
    }

    private static function notAllowed(): string
    {
        return __('Generated CSS goes into every page, so on a network it needs the right to add unfiltered HTML.', 'softminal-cache');
    }

    public function clear(\WP_REST_Request $request): \WP_REST_Response
    {
        CriticalCss::clear();
        Purger::all();

        return $this->success(CriticalCss::status(), __('Generated CSS deleted.', 'softminal-cache'));
    }
}

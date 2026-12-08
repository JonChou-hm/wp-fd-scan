<?php

namespace SoftminalCache\App\Http\Controllers;

use SoftminalCache\App\Admin\DeactivationSurvey;
use SoftminalCache\Framework\Http\Controller;

if (!defined('ABSPATH')) {
    exit;
}

/** The deactivation survey's "Send": passes the answer on to softminal.com (see DeactivationSurvey). */
final class FeedbackController extends Controller
{
    public function deactivation(\WP_REST_Request $request): \WP_REST_Response
    {
        // Null at run time when the body is not JSON, whatever the stubs say.
        $payload = DeactivationSurvey::payload($request->get_json_params() ?: [], [
            'site'   => home_url(),
            'plugin' => SOFTMINAL_CACHE_VERSION,
            'wp'     => (string) get_bloginfo('version'),
            'php'    => PHP_VERSION,
        ]);
        if ($payload === null) {
            return $this->error(__('Unknown reason.', 'softminal-cache'), 422);
        }

        return $this->success(['sent' => DeactivationSurvey::send($payload)]);
    }
}

<?php

namespace SoftminalCache\App\Http\Controllers;

use SoftminalCache\App\Audit\Runner;
use SoftminalCache\Framework\Http\Controller;

if (!defined('ABSPATH')) {
    exit;
}

/** The Dashboard's audit: pages to measure, storing a run, and the state the screen shows. */
class AuditController extends Controller
{
    public function state(\WP_REST_Request $request): \WP_REST_Response
    {
        return $this->success(Runner::state());
    }

    /** The pages the screen should load in hidden frames. */
    public function start(\WP_REST_Request $request): \WP_REST_Response
    {
        return $this->success(['pages' => Runner::pages()]);
    }

    /** Measurements from the browser; the server adds its own, scores the run and stores it. */
    public function finish(\WP_REST_Request $request): \WP_REST_Response
    {
        $data = $this->validated($request, ['pages' => 'required|array', 'signals' => 'present|array']);
        Runner::finish(is_array($data['pages']) ? array_values($data['pages']) : [], is_array($data['signals']) ? $data['signals'] : []);

        return $this->success(Runner::state(), __('Audit finished.', 'softminal-cache'));
    }

    public function dismiss(\WP_REST_Request $request): \WP_REST_Response
    {
        Runner::dismissIntro();

        return $this->success(Runner::state());
    }
}

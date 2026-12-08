<?php

namespace SoftminalCache\App\Http\Controllers;

use SoftminalCache\App\Database\Insights;
use SoftminalCache\Framework\Http\Controller;

if (!defined('ABSPATH')) {
    exit;
}

/** The right-hand cards of the Database tab: sizes, autoloaded options, stuck scheduled tasks. */
class DatabaseInsightsController extends Controller
{
    public function insights(\WP_REST_Request $request): \WP_REST_Response
    {
        return $this->success($this->payload());
    }

    /** Stop loading one option (or one group such as `_transient_feed_*`) on every page. */
    public function stopAutoload(\WP_REST_Request $request): \WP_REST_Response
    {
        $data    = $this->validated($request, ['name' => 'required|string|max:191']);
        $changed = Insights::stopAutoload((string) $data['name']);
        if ($changed === 0) {
            return $this->error(__('That option can’t be changed here.', 'softminal-cache'), 422);
        }

        return $this->success($this->payload(), __('It is no longer loaded on every page.', 'softminal-cache'));
    }

    /** Run one stuck scheduled task now. */
    public function runTask(\WP_REST_Request $request): \WP_REST_Response
    {
        $data = $this->validated($request, [
            'hook'      => 'required|string|max:191',
            'timestamp' => 'required|integer',
            'sig'       => 'required|string|max:64',
        ]);
        $result = Insights::runTask((string) $data['hook'], (int) $data['timestamp'], (string) $data['sig']);
        if ($result['status'] === 'refused') {
            return $this->error(__('That task can’t be run from here.', 'softminal-cache'), 422);
        }
        if ($result['status'] === 'failed') {
            $message = $result['next'] === null
                ? __('The task ran but stopped with an error.', 'softminal-cache')
                /* translators: %s: date and time of the next try */
                : sprintf(__('The task ran but stopped with an error. WordPress will try it again on %s.', 'softminal-cache'), wp_date((string) get_option('date_format') . ' ' . (string) get_option('time_format'), $result['next']));

            return $this->error($message, 422);
        }

        return $this->success($this->payload(), __('The task was run.', 'softminal-cache'));
    }

    /** @return array<string, mixed> */
    private function payload(): array
    {
        return [
            'size'     => Insights::sizes(),
            'autoload' => Insights::autoload(),
            'tasks'    => Insights::stuckTasks(),
        ];
    }
}

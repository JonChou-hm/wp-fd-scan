<?php

namespace SoftminalCache\App\Http\Controllers;

use SoftminalCache\App\Database\Cleaner;
use SoftminalCache\App\Database\Schedule;
use SoftminalCache\App\Database\Settings;
use SoftminalCache\App\Database\Tables;
use SoftminalCache\Framework\Http\Controller;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * REST API for the Database tab's clean-up and table upkeep. Every route requires manage_options
 * (routes.php). Anything that deletes or changes data also needs `confirm: true` in the request.
 */
class DatabaseCleanupController extends Controller
{
    /** What the clean-up card and the schedule card show. */
    public function state(\WP_REST_Request $request): \WP_REST_Response
    {
        return $this->success($this->payload());
    }

    /** Save how many revisions to keep, which kinds to clean, and how often. */
    public function settings(\WP_REST_Request $request): \WP_REST_Response
    {
        $data = $this->validated($request, [
            'keep'     => 'sometimes|integer|in:' . implode(',', Settings::KEEP),
            'schedule' => 'sometimes|in:' . implode(',', Settings::SCHEDULES),
            'types'    => 'sometimes|array',
        ]);
        Settings::save($data);

        return $this->success($this->payload(), __('Settings saved.', 'softminal-cache'));
    }

    /** Remove the chosen kinds for a limited time; the card calls again while `done` is false. */
    public function run(\WP_REST_Request $request): \WP_REST_Response
    {
        $data = $this->validated($request, [
            'types'   => 'required|array',
            'keep'    => 'sometimes|integer|in:' . implode(',', Settings::KEEP),
            'confirm' => 'required|boolean',
        ]);
        if ($data['confirm'] !== true) {
            return $this->error(__('Please confirm before anything is deleted.', 'softminal-cache'), 422);
        }

        $keep   = isset($data['keep']) ? (int) $data['keep'] : Settings::get()['keep'];
        $types  = Cleaner::cleanTypes($data['types']);
        $result = Cleaner::run($types, $keep, 12.0);

        return $this->success(['deleted' => $result['deleted'], 'rows' => array_sum($result['deleted']), 'done' => $result['done']]);
    }

    /** Dry run, or a confirmed run, of table optimising and the MyISAM to InnoDB conversion. */
    public function tables(\WP_REST_Request $request): \WP_REST_Response
    {
        // Changing table engines or locking tables on a network is a network administrator's call.
        if (is_multisite() && !current_user_can('manage_network_options')) {
            return $this->error(__('Only a network administrator can change tables on a network.', 'softminal-cache'), 403);
        }
        $data = $this->validated($request, [
            'action'  => 'required|in:' . implode(',', Tables::OPS),
            'dry'     => 'sometimes|boolean',
            'confirm' => 'sometimes|boolean',
            'after'   => 'sometimes|string|max:200',
        ]);

        $action = $data['action'] === 'innodb' ? 'innodb' : 'optimise';
        if (filter_var($data['dry'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            return $this->success(Tables::dryRun($action));
        }
        if (!isset($data['confirm']) || $data['confirm'] !== true) {
            return $this->error(__('Run a dry run first, then confirm.', 'softminal-cache'), 422);
        }

        return $this->success(Tables::run($action, isset($data['after']) ? (string) $data['after'] : ''));
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(): array
    {
        $next     = Schedule::status()['next'];
        $settings = Settings::get();
        $items    = Cleaner::summary($settings['keep']);
        $selected = array_flip($settings['types']);
        $rows     = 0;
        $bytes    = 0;
        foreach ($items as $item) {
            if (isset($selected[$item['id']])) {
                $rows  += $item['rows'];
                $bytes += $item['bytes'];
            }
        }

        return [
            'settings'  => $settings,
            'items'     => $items,
            'total'     => ['rows' => $rows, 'bytes' => $bytes],
            'keepList'  => Settings::KEEP,
            'schedules' => Settings::SCHEDULES,
            'next'      => $next,
            'nextLabel' => $next === null ? '' : (string) wp_date('l H:i', $next),
            'myisam'    => count(Tables::plan('innodb', Tables::status())),
            'now'       => time(),
        ];
    }
}

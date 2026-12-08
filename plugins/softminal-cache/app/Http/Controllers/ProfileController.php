<?php

namespace SoftminalCache\App\Http\Controllers;

use SoftminalCache\App\Cache\ConfigFile;
use SoftminalCache\App\Cache\SettingsService;
use SoftminalCache\App\Profiles\Service;
use SoftminalCache\Framework\Http\Controller;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Profiles: the Dashboard row, the compare table and the Optimize selector. The admin screen applies a
 * switch through the normal settings save (so the self-check follows); `switch` is the same thing for
 * callers that are not the screen.
 */
class ProfileController extends Controller
{
    public function index(\WP_REST_Request $request): \WP_REST_Response
    {
        return $this->success(Service::payload());
    }

    /** Switch to a profile. Needs `confirm: true`; the change is one history entry and can be undone. */
    public function switchProfile(\WP_REST_Request $request): \WP_REST_Response
    {
        if (ConfigFile::isManaged()) {
            return $this->error(__('These settings are managed by a config file, so they can’t be changed here.', 'softminal-cache'), 409);
        }

        $data = $this->validated($request, ['id' => 'required|string|max:20', 'confirm' => 'required|boolean']);
        if (!filter_var($data['confirm'], FILTER_VALIDATE_BOOLEAN)) {
            return $this->error(__('Please confirm the switch.', 'softminal-cache'), 422);
        }

        if (SettingsService::switchProfile((string) $data['id']) === null) {
            return $this->error(__('That profile does not exist.', 'softminal-cache'), 404);
        }

        return $this->success(Service::payload(), __('Profile switched.', 'softminal-cache'));
    }

    /** The current setup as a profile file. */
    public function export(\WP_REST_Request $request): \WP_REST_Response
    {
        return $this->success(['filename' => Service::filename(), 'document' => Service::export()]);
    }

    /** Check a profile file and say what it would change. It is applied by the screen through a normal save. */
    public function import(\WP_REST_Request $request): \WP_REST_Response
    {
        // An empty or oversized file gets the same plain message as any other wrong file.
        $json    = $request->get_param('json');
        $preview = is_string($json) && $json !== '' && strlen($json) <= 60000 ? Service::preview($json) : null;
        if ($preview === null) {
            return $this->error(__('That file is not a Softminal Cache profile file.', 'softminal-cache'), 422);
        }

        return $this->success($preview);
    }
}

<?php

namespace SoftminalCache\App\Http\Controllers;

use SoftminalCache\App\Cache\Purger;
use SoftminalCache\App\Import\Importer;
use SoftminalCache\Framework\Http\Controller;

if (!defined('ABSPATH')) {
    exit;
}

/** Bringing settings over from other cache and optimisation plugins (Tools tab). */
class ImportController extends Controller
{
    /** Which plugins' settings were found, and what would come over from each. */
    public function sources(\WP_REST_Request $request): \WP_REST_Response
    {
        return $this->success(['sources' => Importer::detect()]);
    }

    /** Bring one plugin's settings over. Needs `confirm: true`. */
    public function run(\WP_REST_Request $request): \WP_REST_Response
    {
        $data = $this->validated($request, [
            'source'  => 'required|in:' . implode(',', Importer::ids()),
            'confirm' => 'required|boolean',
        ]);
        if (!filter_var($data['confirm'], FILTER_VALIDATE_BOOLEAN)) {
            return $this->error(__('Please confirm the import.', 'softminal-cache'), 422);
        }

        $result = Importer::run((string) $data['source']);
        if ($result === null) {
            return $this->error(__('No settings from that plugin were found.', 'softminal-cache'), 404);
        }

        // The pages in the cache were built with the old settings.
        Purger::all();

        return $this->success(['sources' => Importer::detect(), 'result' => $result], __('Settings imported.', 'softminal-cache'));
    }

    /** Hide the banner for one plugin. */
    public function dismiss(\WP_REST_Request $request): \WP_REST_Response
    {
        $data = $this->validated($request, ['source' => 'required|in:' . implode(',', Importer::ids())]);
        Importer::dismiss((string) $data['source']);

        return $this->success(['sources' => Importer::detect()]);
    }
}

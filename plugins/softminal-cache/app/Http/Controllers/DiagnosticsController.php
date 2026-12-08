<?php

namespace SoftminalCache\App\Http\Controllers;

use SoftminalCache\App\Debug\Log;
use SoftminalCache\Framework\Http\Controller;

if (!defined('ABSPATH')) {
    exit;
}

/** Tools → Debug log: what the cache did, the on/off switch and the download. */
class DiagnosticsController extends Controller
{
    public function log(\WP_REST_Request $request): \WP_REST_Response
    {
        return $this->success(Log::view());
    }

    public function logSwitch(\WP_REST_Request $request): \WP_REST_Response
    {
        $data = $this->validated($request, ['on' => 'required|boolean']);
        Log::setEnabled((bool) filter_var($data['on'], FILTER_VALIDATE_BOOLEAN));

        return $this->success(Log::view());
    }

    /** The log as plain text. The file name is fixed; nothing from the request picks a file. */
    public function logDownload(\WP_REST_Request $request): \WP_REST_Response
    {
        return $this->success(['filename' => 'softminal-cache-debug-log.txt', 'text' => Log::download()]);
    }
}

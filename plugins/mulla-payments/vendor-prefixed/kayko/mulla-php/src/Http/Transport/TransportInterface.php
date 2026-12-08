<?php

declare(strict_types=1);

namespace MullaPayments\Vendor\Mulla\Http\Transport;

use MullaPayments\Vendor\Mulla\Exceptions\ConnectionException;
use MullaPayments\Vendor\Mulla\Http\Request;
use MullaPayments\Vendor\Mulla\Http\Response;

/**
 * Adapter target: anything that can send an HTTP request.
 *
 * Implement this to plug Mulla into your own HTTP stack
 * (e.g. WordPress `wp_remote_request`). Error statuses must be returned
 * as a Response, not thrown; only network failures throw.
 */
interface TransportInterface
{
    /**
     * @throws ConnectionException when no HTTP response could be obtained
     */
    public function send(Request $request): Response;
}

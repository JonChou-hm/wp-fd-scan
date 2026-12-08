<?php

namespace OneGoghPay\Core;

/**
 * The one HTTP seam: each platform plugs in its own client (wp_remote_request, cURL).
 */
interface HttpTransport
{
    /**
     * @param string $method
     * @param string $url
     * @param array<string, string> $headers
     * @param string $body
     * @return array{status: int, body: string}
     *
     * @throws ApiException when no answer was received
     */
    public function send(string $method, string $url, array $headers, string $body): array;
}

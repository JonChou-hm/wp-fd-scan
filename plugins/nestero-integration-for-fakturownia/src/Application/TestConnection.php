<?php

/**
 * Test connection use case.
 *
 * @package Nestero\Fakturownia\Application
 */

declare(strict_types=1);

namespace Nestero\Fakturownia\Application;

use Exception;
use Nestero\Fakturownia\Integrations\Fakturownia\FakturowniaProvider;

/**
 * Validates that configured credentials work with the Fakturownia API.
 */
final class TestConnection
{
    public function __construct(
        private readonly FakturowniaProvider $provider
    ) {
    }

    /**
     * Run the connection test.
     *
     * @return array<string, mixed>
     * @throws Exception
     */
    public function execute(): array
    {
        $body = $this->provider->testConnection();

        return array(
            'success' => true,
            'data'    => $body,
        );
    }
}

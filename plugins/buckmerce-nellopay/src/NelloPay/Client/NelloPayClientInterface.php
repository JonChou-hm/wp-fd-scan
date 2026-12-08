<?php

declare(strict_types=1);

namespace Buckmerce\NelloPay\NelloPay\Client;

use Buckmerce\NelloPay\NelloPay\NelloPayEnvironment;

interface NelloPayClientInterface
{
    /**
     * @param array<string, mixed> $body Request fields excluding credentials. Amounts are wrapped with ExactJson::number().
     * @throws \Buckmerce\NelloPay\NelloPay\Exception\NelloPayException
     * @throws \Buckmerce\NelloPay\Exception\ConfigurationException
     */
    public function post(string $path, array $body): NelloPayResponse;

    /**
     * @throws \Buckmerce\NelloPay\NelloPay\Exception\NelloPayException
     * @throws \Buckmerce\NelloPay\Exception\ConfigurationException
     */
    public function get(string $path): NelloPayResponse;

    public function environment(): NelloPayEnvironment;
}

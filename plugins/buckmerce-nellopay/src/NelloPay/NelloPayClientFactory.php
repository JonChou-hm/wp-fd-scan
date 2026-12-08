<?php

declare(strict_types=1);

namespace Buckmerce\NelloPay\NelloPay;

use Buckmerce\NelloPay\Exception\ConfigurationException;
use Buckmerce\NelloPay\Logging\Logger;
use Buckmerce\NelloPay\NelloPay\Client\NelloPayClient;
use Buckmerce\NelloPay\NelloPay\Client\NelloPayClientInterface;
use Buckmerce\NelloPay\Settings\Settings;

final class NelloPayClientFactory
{
    /** @throws ConfigurationException */
    public function create(Settings $settings): NelloPayClientInterface
    {
        if (! $settings->environment_is_valid()) {
            throw new ConfigurationException('The Nello Pay environment setting is invalid.');
        }
        if (! $settings->has_api_key()) {
            throw new ConfigurationException('The Nello Pay API key is required.');
        }
        return new NelloPayClient($settings->environment(), $settings->api_key(), null, new Logger());
    }
}

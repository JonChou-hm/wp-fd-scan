<?php

declare(strict_types=1);

namespace Buckmerce\NelloPay\NelloPay\Checkout;

use Buckmerce\NelloPay\NelloPay\Client\NelloPayClient;
use Buckmerce\NelloPay\NelloPay\Client\NelloPayClientInterface;
use Buckmerce\NelloPay\NelloPay\DTO\CheckoutSession;
use Buckmerce\NelloPay\NelloPay\Exception\NelloPayMalformedResponseException;

/** Nello Pay checkout endpoints used by the plugin. */
final class CheckoutService
{
    public function __construct(private readonly NelloPayClientInterface $client)
    {
    }

    /**
     * Creates a checkout request. Nello Pay offers no idempotency key: after an unknown outcome
     * the caller must treat the request as possibly created and never hand out its address.
     *
     * @param array<string, mixed> $request Built by CheckoutRequest::build().
     * @throws \Buckmerce\NelloPay\NelloPay\Exception\NelloPayException
     * @throws \Buckmerce\NelloPay\Exception\ConfigurationException
     */
    public function create(array $request): CheckoutSession
    {
        return CheckoutSession::from_response($this->client->post(NelloPayClient::CHECKOUT_REQUESTS_PATH, $request));
    }

    /**
     * Banks Nello Pay offers in a country. Read-only: used to prove that the API key works.
     *
     * @return list<array{bank_id:string, name:string}>
     * @throws \Buckmerce\NelloPay\NelloPay\Exception\NelloPayException
     * @throws \Buckmerce\NelloPay\Exception\ConfigurationException
     */
    public function banks(string $country): array
    {
        $country = strtoupper($country);
        if (1 !== preg_match('/^[A-Z]{2}$/', $country)) {
            throw new NelloPayMalformedResponseException('The country must be a two-letter code.');
        }
        $response = $this->client->get(NelloPayClient::CHECKOUT_BANKS_PATH . $country);
        $banks = array();
        foreach ($response->data as $bank) {
            if (! is_array($bank) || ! is_string($bank['bankId'] ?? null)) {
                continue;
            }
            $name = is_string($bank['bankDisplayName'] ?? null) ? $bank['bankDisplayName'] : (is_string($bank['bankOfficialName'] ?? null) ? $bank['bankOfficialName'] : '');
            $banks[] = array(
                'bank_id' => substr(preg_replace('/[^A-Za-z0-9+\/=_\-]/', '', $bank['bankId']) ?? '', 0, 128),
                'name' => trim(substr(preg_replace('/[\x00-\x1F\x7F<>]+/u', ' ', wp_strip_all_tags($name)) ?? '', 0, 100)),
            );
        }
        return $banks;
    }
}

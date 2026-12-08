<?php

namespace OneGoghPay\Core;

/**
 * Reads the identifiers out of a webhook body. Only identifiers: the status is always re-read
 * from the API, so a forged body can at most trigger a harmless lookup.
 */
class WebhookEvent
{
    /** Invoice ids, order ids and event types are short tokens; anything else is not a 1GOGH event. */
    const TOKEN_PATTERN = '/^[A-Za-z0-9._:-]{1,100}$/';

    /** @var string */
    public $invoiceId;

    /** @var string */
    public $externalId;

    /** @var string */
    public $type;

    /**
     * @param string $rawBody
     * @return self|null null when the body is not an invoice event
     */
    public static function parse(string $rawBody)
    {
        $payload = json_decode($rawBody, true);
        $invoiceId = is_array($payload) ? self::token($payload['data']['invoice']['id'] ?? null) : '';
        if ($invoiceId === '') {
            return null;
        }

        $event = new self();
        $event->invoiceId = $invoiceId;
        $event->externalId = self::token($payload['data']['invoice']['external_id'] ?? null);
        $event->type = self::token($payload['event']['type'] ?? null);

        return $event;
    }

    /**
     * @param mixed $value
     * @return string the value when it is a well-formed token, '' otherwise
     */
    private static function token($value): string
    {
        if (!is_string($value) && !is_int($value)) {
            return '';
        }

        $value = (string) $value;

        return preg_match(self::TOKEN_PATTERN, $value) ? $value : '';
    }
}

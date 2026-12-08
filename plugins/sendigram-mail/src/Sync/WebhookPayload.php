<?php
/**
 * @package SendigramMail
 */

declare(strict_types=1);

namespace SendigramMail\Sync;

/**
 * Pure validator/sanitiser for the EMS import-completion webhook body.
 * No WordPress dependencies so it can be unit-tested standalone.
 */
class WebhookPayload
{
    /** @var int Maximum number of per-row errors retained from a callback. */
    public const MAX_ERRORS = 100;

    /**
     * Validates and normalises a decoded webhook body.
     *
     * @param array<string,mixed> $body
     * @return array{import_id:string,created:int,updated:int,skipped:int,failed:int,errors:string}|null
     *         null when import_id is missing or not a UUID.
     */
    public static function fromArray(array $body): ?array
    {
        $importId = isset($body['import_id']) ? (string) $body['import_id'] : '';
        if (!self::isUuid($importId)) {
            return null;
        }

        $errors = $body['errors'] ?? [];
        if (!is_array($errors)) {
            $errors = [];
        }
        $errors = array_slice(array_values($errors), 0, self::MAX_ERRORS);

        return [
            'import_id' => $importId,
            'created'   => self::nonNegativeInt($body['created'] ?? 0),
            'updated'   => self::nonNegativeInt($body['updated'] ?? 0),
            'skipped'   => self::nonNegativeInt($body['skipped'] ?? 0),
            'failed'    => self::nonNegativeInt($body['failed'] ?? 0),
            'errors'    => (string) json_encode($errors),
        ];
    }

    public static function isUuid(string $value): bool
    {
        return (bool) preg_match(
            '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i',
            $value
        );
    }

    /** @param mixed $value */
    private static function nonNegativeInt($value): int
    {
        return max(0, (int) $value);
    }
}

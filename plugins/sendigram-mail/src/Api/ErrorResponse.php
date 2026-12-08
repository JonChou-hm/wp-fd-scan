<?php
/**
 * @package SendigramMail
 */

declare(strict_types=1);

namespace SendigramMail\Api;

/**
 * Extracts the human-readable part of a failed Sendigram API response.
 *
 * A rejected request carries the reason in its body — a validation failure
 * (HTTP 422) lists every offending attribute under `errors`, while other
 * failures carry a single `message`. Without that detail a caller can only
 * report the status code, which tells the user nothing about what to fix.
 */
class ErrorResponse
{
    /**
     * Laravel keys batch validation messages per row (`contacts.7.first_name`)
     * and repeats the path inside the message text. The row index is noise here:
     * it refers to a position within the batch, not to anything the user can see.
     *
     * @var string
     */
    private const ROW_PREFIX = '/\bcontacts\.\d+\./';

    /**
     * Reads the reasons a request was rejected, most useful first.
     *
     * Row prefixes are stripped and duplicates collapsed, so a single bad field
     * mapping is reported once however many contacts the batch held. Returns an
     * empty list when the body carries nothing usable (non-JSON error pages,
     * empty responses), leaving the caller's own wording as the only message.
     *
     * @return array<int,string>
     */
    public static function messages(string $body): array
    {
        $data = json_decode($body, true);
        if (!is_array($data)) {
            return [];
        }

        $errors = $data['errors'] ?? null;
        if (is_array($errors) && $errors !== []) {
            $flat = [];

            foreach ($errors as $perAttribute) {
                // The documented shape is a list of messages per attribute; a
                // bare string is accepted too rather than dropped silently.
                foreach (is_array($perAttribute) ? $perAttribute : [$perAttribute] as $message) {
                    if (!is_string($message)) {
                        continue;
                    }

                    $message = trim((string) preg_replace(self::ROW_PREFIX, '', $message));
                    if ($message !== '') {
                        $flat[] = $message;
                    }
                }
            }

            if ($flat !== []) {
                return array_values(array_unique($flat));
            }
        }

        // Every other failure (401, 403, 404, 500) states its reason here.
        $message = $data['message'] ?? null;
        if (is_string($message) && trim($message) !== '') {
            return [trim($message)];
        }

        return [];
    }
}

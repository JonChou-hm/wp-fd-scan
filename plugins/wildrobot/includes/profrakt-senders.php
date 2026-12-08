<?php

/**
 * Profrakt senders (managerships).
 *
 * Profrakt's profile endpoint returns, for every managership, the account's
 * API key (`keyId`) and the account owner's contact details. The plugin only
 * needs the sender's id, company name and address to let the merchant pick a
 * sender, so everything else is dropped before the list is stored, returned
 * by REST or embedded in an admin page.
 *
 * @link       https://wildrobot.no
 * @since      1.4.3
 *
 * @package    Wildrobot
 * @subpackage Wildrobot/includes
 */

if (!defined("ABSPATH")) {
    exit();
}

/**
 * Reduces Profrakt managerships to the fields the admin UI shows.
 *
 * @package    Wildrobot
 * @subpackage Wildrobot/includes
 */
class Wildrobot_Profrakt_Senders
{
    /**
     * Fields kept per sender, besides `id`.
     *
     * @var string[]
     */
    const DISPLAY_FIELDS = ["name", "address1", "postalCode", "city", "country"];

    /**
     * Keep only the display fields of each sender.
     *
     * Entries without an id are dropped. The id keeps its numeric type so the
     * admin UI can match it against the selected sender.
     *
     * @param mixed $managerships Raw managership list (from Profrakt, the client or the stored option).
     * @return array Sanitized list.
     */
    public static function sanitize($managerships): array
    {
        if (!is_array($managerships)) {
            return [];
        }

        $clean = [];
        foreach ($managerships as $managership) {
            if (!is_array($managership) || !isset($managership["id"]) || !is_scalar($managership["id"])) {
                continue;
            }

            $entry = [
                "id" => is_numeric($managership["id"])
                    ? (int) $managership["id"]
                    : sanitize_text_field((string) $managership["id"]),
            ];
            foreach (self::DISPLAY_FIELDS as $field) {
                $entry[$field] =
                    isset($managership[$field]) && is_scalar($managership[$field])
                        ? sanitize_text_field((string) $managership[$field])
                        : "";
            }
            $clean[] = $entry;
        }

        return $clean;
    }

    /**
     * Rewrite the stored sender list without the fields older versions kept.
     *
     * Runs on admin_init; only writes when the stored list actually changes,
     * so it is a no-op after the first admin request following the upgrade.
     */
    public function scrub_stored()
    {
        $stored = wildrobot_get_option("profrakt_managerships", []);
        if (!is_array($stored) || empty($stored)) {
            return;
        }

        $clean = self::sanitize($stored);
        if ($clean === $stored) {
            return;
        }

        wildrobot_update_option("profrakt_managerships", $clean);

        wc_get_logger()->info("Removed Profrakt account details from the stored sender list", [
            "source" => "wildrobot-api",
            "sender_count" => count($clean),
        ]);
    }
}

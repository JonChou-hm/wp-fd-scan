<?php

/**
 * Throttle for manual invoice e-mails.
 *
 * @package Nestero\Fakturownia\Application
 */

declare(strict_types=1);

namespace Nestero\Fakturownia\Application;

/**
 * One manual send per document per minute, wherever the click comes from.
 *
 * Metabox zamówienia miał ten limit, lista Dokumentów nie — kilka kliknięć
 * tam wysyłało klientowi kilka maili z tą samą fakturą.
 */
final class EmailThrottle
{
    private const WINDOW_SECONDS = 60;

    /**
     * Reserve a send for the document; false when one was requested a moment ago.
     */
    public static function acquire( int $record_id ): bool
    {
        $key = 'nestero_fakt_email_throttle_' . $record_id;

        if ( get_transient( $key ) !== false ) {
            return false;
        }

        set_transient( $key, 1, self::WINDOW_SECONDS );

        return true;
    }
}

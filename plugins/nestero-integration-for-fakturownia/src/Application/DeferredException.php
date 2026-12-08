<?php

/**
 * A document cannot be built yet, but will be later.
 *
 * @package Nestero\Fakturownia\Application
 */

declare(strict_types=1);

namespace Nestero\Fakturownia\Application;

use Exception;

/**
 * Puts the job back in the queue without spending an attempt.
 *
 * Korekta czekająca na starszą korektę albo dokument rozszerzenia, które
 * chwilowo nie działa (wygasła licencja), to nie są błędy. Liczone jako próby
 * wyczerpywały limit ponowień i kończyły się „błędem" dokumentu, który za
 * godzinę dałoby się wystawić bez kłopotu.
 */
final class DeferredException extends Exception
{
    /**
     * Longest a document may wait before it is reported as failed.
     */
    public const MAX_AGE = 259200;

    /**
     * @param int $delay Sekundy do następnej próby.
     */
    public function __construct( string $message, private readonly int $delay = 300 )
    {
        parent::__construct( $message );
    }

    public function delay(): int
    {
        return max( 60, $this->delay );
    }
}

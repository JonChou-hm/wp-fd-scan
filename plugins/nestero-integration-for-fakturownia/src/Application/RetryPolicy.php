<?php

/**
 * Retry schedule for background jobs.
 *
 * @package Nestero\Fakturownia\Application
 */

declare(strict_types=1);

namespace Nestero\Fakturownia\Application;

/**
 * Decides when (and whether) a failed job runs again.
 *
 * Czysta logika bez WordPressa poza jednym filtrem — dzięki temu harmonogram
 * ponowień da się sprawdzić testem, a nie dopiero na produkcji.
 */
final class RetryPolicy
{
    /**
     * Default delays between invoice creation attempts, in seconds.
     *
     * 5 min → 15 min → 1 h → 6 h → 24 h.
     */
    public const CREATE_DELAYS = array( 300, 900, 3600, 21600, 86400 );

    /**
     * Delays between e-mail delivery attempts, in seconds.
     *
     * Wysyłka nie ma własnego licznika w bazie, więc numer próby jedzie w
     * argumentach akcji. Po wyczerpaniu listy wtyczka przestaje próbować —
     * zamówienie bez poprawnego adresu nie może wracać do kolejki co 5 minut.
     */
    public const EMAIL_DELAYS = array( 300, 1800, 7200 );

    /**
     * Delay before the next invoice creation attempt.
     *
     * @param int      $attempts    Number of attempts already made.
     * @param int      $max         Maximum number of attempts from the settings.
     * @param int|null $retry_after Delay imposed by the API (Retry-After header).
     * @return int|null Seconds to wait, or null when no retry should happen.
     */
    public static function createDelay( int $attempts, int $max, ?int $retry_after = null ): ?int
    {
        if ( $attempts >= $max ) {
            return null;
        }

        /**
         * Odstępy między kolejnymi próbami (w sekundach).
         *
         * @param array<int, int> $delays   Domyślnie 5 min → 15 min → 1 h → 6 h → 24 h.
         * @param int             $attempts Numer nieudanej próby.
         */
        $delays = (array) apply_filters( 'nestero_fakt_retry_delays', self::CREATE_DELAYS, $attempts );
        $delay  = max( 1, (int) ( $delays[ $attempts ] ?? 86400 ) );

        // Retry-After z API ma pierwszeństwo — nasz backoff nie może dobijać się
        // do bramki wcześniej, niż ona sama na to pozwala.
        if ( $retry_after !== null && $retry_after > 0 ) {
            $delay = max( $delay, min( $retry_after, 86400 ) );
        }

        return $delay;
    }

    /**
     * Delay before the next e-mail delivery attempt.
     *
     * @param int $attempt Number of the attempt that has just failed, from 0.
     * @return int|null Seconds to wait, or null when the plugin should give up.
     */
    public static function emailDelay( int $attempt ): ?int
    {
        return self::EMAIL_DELAYS[ $attempt ] ?? null;
    }
}

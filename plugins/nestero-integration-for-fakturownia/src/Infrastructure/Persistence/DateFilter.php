<?php

/**
 * Date range filters for queries on UTC timestamps.
 *
 * @package Nestero\Fakturownia\Infrastructure\Persistence
 */

declare(strict_types=1);

namespace Nestero\Fakturownia\Infrastructure\Persistence;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Turns a day picked in the admin into a UTC boundary for `created_at`.
 *
 * Dwie rzeczy naraz. Wartość z filtra szła do zapytania jak leci, więc
 * „abc" dawało po cichu pusty albo przypadkowy wynik (także w eksporcie CSV).
 * A `created_at` zapisujemy w UTC, dzień z kalendarza jest w strefie sklepu —
 * raport za wrzesień w Polsce gubił dokumenty z pierwszych dwóch godzin
 * 1 września i łapał dwie ostatnie godziny sierpnia.
 */
final class DateFilter
{
    /**
     * UTC timestamp of the start or the end of a local day, or null for an invalid date.
     *
     * @param string            $date     Dzień w formacie RRRR-MM-DD.
     * @param bool              $end_of_day Koniec dnia zamiast początku.
     * @param DateTimeZone|null $timezone Strefa sklepu (domyślnie z ustawień WordPressa).
     */
    public static function utcBoundary( string $date, bool $end_of_day, ?DateTimeZone $timezone = null ): ?string
    {
        $date = trim( $date );

        if ( preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $date, $parts ) !== 1 ) {
            return null;
        }

        if ( ! checkdate( (int) $parts[2], (int) $parts[3], (int) $parts[1] ) ) {
            return null;
        }

        $timezone = $timezone ?? ( function_exists( 'wp_timezone' ) ? wp_timezone() : new DateTimeZone( 'UTC' ) );
        $local    = new DateTimeImmutable( $date . ( $end_of_day ? ' 23:59:59' : ' 00:00:00' ), $timezone );

        return $local->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );
    }
}

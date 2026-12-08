<?php

/**
 * Dates stored in UTC, shown in the store's time zone and format.
 *
 * @package Nestero\Fakturownia\Admin
 */

declare(strict_types=1);

namespace Nestero\Fakturownia\Admin;

use DateTimeImmutable;
use DateTimeZone;
use Exception;

/**
 * Turns `created_at` from the database into a date the shop owner recognises.
 *
 * Tabele wtyczki zapisują czas w UTC (`gmdate`), a panel pokazywał go wprost
 * jako „2026-09-14 10:00:00" — w Polsce o godzinę albo dwie wcześniej, niż
 * dokument faktycznie powstał. Operator porównujący to z godziną zamówienia
 * dochodził do wniosku, że faktura wyszła przed zakupem.
 */
final class AdminDate
{
    /**
     * A UTC database value in the store time zone and date/time format.
     *
     * @param string|null $utc Wartość `Y-m-d H:i:s` w UTC.
     */
    public static function format( ?string $utc ): string
    {
        $timestamp = self::timestamp( $utc );

        if ( $timestamp === null ) {
            return '—';
        }

        $format = trim( get_option( 'date_format', 'Y-m-d' ) . ' ' . get_option( 'time_format', 'H:i' ) );

        // `wp_date()` odmienia nazwy miesięcy w języku panelu, czego sam
        // DateTime nie zrobi.
        return (string) wp_date( $format, $timestamp );
    }

    /**
     * `<time>` element with a machine-readable value, already escaped.
     *
     * @param string|null $utc Wartość `Y-m-d H:i:s` w UTC.
     */
    public static function html( ?string $utc ): string
    {
        $timestamp = self::timestamp( $utc );

        if ( $timestamp === null ) {
            return '<span aria-hidden="true">—</span>';
        }

        return '<time datetime="' . esc_attr( gmdate( 'c', $timestamp ) ) . '">' . esc_html( self::format( $utc ) ) . '</time>';
    }

    /**
     * Convert a UTC value to a given zone and format, without WordPress.
     *
     * Rdzeń konwersji wydzielony, żeby dało się go sprawdzić testem bez
     * ładowania WordPressa — to w nim był błąd, nie w formatowaniu.
     */
    public static function convert( ?string $utc, string $format, DateTimeZone $timezone ): ?string
    {
        $timestamp = self::timestamp( $utc );

        if ( $timestamp === null ) {
            return null;
        }

        return ( new DateTimeImmutable( '@' . $timestamp ) )->setTimezone( $timezone )->format( $format );
    }

    /**
     * Unix timestamp of a UTC database value, or null when there is no date.
     */
    private static function timestamp( ?string $utc ): ?int
    {
        $utc = trim( (string) $utc );

        if ( $utc === '' || str_starts_with( $utc, '0000-00-00' ) ) {
            return null;
        }

        try {
            return ( new DateTimeImmutable( $utc, new DateTimeZone( 'UTC' ) ) )->getTimestamp();
        } catch ( Exception $e ) {
            return null;
        }
    }
}

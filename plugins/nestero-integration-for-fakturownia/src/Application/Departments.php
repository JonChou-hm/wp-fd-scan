<?php

/**
 * Departments of the connected Fakturownia account.
 *
 * @package Nestero\Fakturownia\Application
 */

declare(strict_types=1);

namespace Nestero\Fakturownia\Application;

use Exception;
use Nestero\Fakturownia\Integrations\Fakturownia\FakturowniaProvider;

/**
 * Names instead of numbers in the department fields.
 *
 * Pole „ID działu" wymagało odszukania liczby w adresie strony w panelu
 * Fakturowni. Lista działów przychodzi z API, ale ekran ustawień nie może na nią
 * czekać — dlatego pobiera ją skrypt po wyrenderowaniu strony, a wynik leży
 * w transiencie. Bez odpowiedzi pole zostaje zwykłym polem liczbowym.
 */
final class Departments
{
    private const TRANSIENT_NAME = 'nestero_fakt_departments';

    public function __construct(
        private readonly FakturowniaProvider $provider
    ) {
    }

    /**
     * Departments by ID, from cache or from the API.
     *
     * @return array<int, string>
     * @throws Exception Gdy Fakturownia nie odpowiedziała — wołający zostawia pole liczbowe.
     */
    public function all(): array
    {
        $cached = get_transient( self::TRANSIENT_NAME );

        if ( is_array( $cached ) ) {
            return $cached;
        }

        $departments = self::normalize( $this->provider->listDepartments() );

        set_transient( self::TRANSIENT_NAME, $departments, HOUR_IN_SECONDS );

        return $departments;
    }

    /**
     * Forget the cached list (the connection changed).
     */
    public function clear(): void
    {
        delete_transient( self::TRANSIENT_NAME );
    }

    /**
     * Readable name for every department in the API answer.
     *
     * Dział bez nazwy dostaje skrót, a bez skrótu numer — pusta pozycja na
     * liście wyboru byłaby nie do rozpoznania.
     *
     * @param array<int|string, mixed> $rows Surowa odpowiedź `/departments.json`.
     * @return array<int, string>
     */
    public static function normalize( array $rows ): array
    {
        $departments = array();

        foreach ( $rows as $row ) {
            if ( ! is_array( $row ) || ! isset( $row['id'] ) || (int) $row['id'] <= 0 ) {
                continue;
            }

            $id   = (int) $row['id'];
            $name = '';

            foreach ( array( 'name', 'shortcut' ) as $key ) {
                if ( isset( $row[ $key ] ) && is_scalar( $row[ $key ] ) && trim( (string) $row[ $key ] ) !== '' ) {
                    $name = trim( (string) $row[ $key ] );
                    break;
                }
            }

            $departments[ $id ] = sanitize_text_field( $name !== '' ? $name : '#' . $id );
        }

        return $departments;
    }
}

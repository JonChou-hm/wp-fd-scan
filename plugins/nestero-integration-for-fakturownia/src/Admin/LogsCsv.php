<?php

/**
 * Streamed CSV export of the operation log.
 *
 * @package Nestero\Fakturownia\Admin
 */

declare(strict_types=1);

namespace Nestero\Fakturownia\Admin;

use Nestero\Fakturownia\Container;

/**
 * Sends the filtered log to the browser row by row.
 *
 * Ekran logów pokazuje dwadzieścia wpisów na stronę — do przejrzenia jednego
 * zamówienia wystarcza, do analizy tygodnia problemów z wysyłką już nie.
 * Eksport bierze te same filtry co ekran, więc „to, co widzę" i „to, co
 * pobieram" nie rozjeżdżają się.
 */
final class LogsCsv
{
    /**
     * Columns that hold numbers and must stay numbers in the spreadsheet.
     */
    private const NUMERIC_COLUMNS = array( 'order_id', 'invoice_row_id', 'remote_id', 'http_code', 'duration_ms', 'attempt' );

    /**
     * Columns, database key => header.
     *
     * `operation_label` nie jest kolumną bazy — to opis operacji z ekranu logów.
     * Obok zostaje surowy kod, bo po nim filtruje się w arkuszu.
     *
     * @return array<string, string>
     */
    public static function columns(): array
    {
        return array(
            'created_at'      => __( 'Date (UTC)', 'nestero-integration-for-fakturownia' ),
            'level'           => __( 'Level', 'nestero-integration-for-fakturownia' ),
            'operation_label' => __( 'Operation', 'nestero-integration-for-fakturownia' ),
            'operation'       => __( 'Operation code', 'nestero-integration-for-fakturownia' ),
            'order_id'        => __( 'Order', 'nestero-integration-for-fakturownia' ),
            'invoice_row_id'  => __( 'Document record', 'nestero-integration-for-fakturownia' ),
            'remote_id'       => __( 'Fakturownia ID', 'nestero-integration-for-fakturownia' ),
            'state'           => __( 'State', 'nestero-integration-for-fakturownia' ),
            'http_code'       => __( 'HTTP code', 'nestero-integration-for-fakturownia' ),
            'duration_ms'     => __( 'Duration (ms)', 'nestero-integration-for-fakturownia' ),
            'attempt'         => __( 'Attempt', 'nestero-integration-for-fakturownia' ),
            'error_code'      => __( 'Error code', 'nestero-integration-for-fakturownia' ),
            'message'         => __( 'Message', 'nestero-integration-for-fakturownia' ),
            'context'         => __( 'Context', 'nestero-integration-for-fakturownia' ),
        );
    }

    /**
     * One log entry, ready for `fputcsv`.
     *
     * @param array<string, mixed> $entry Wiersz tabeli logów.
     * @return array<int, string>
     */
    public static function row( array $entry ): array
    {
        $entry['operation_label'] = OperationLabels::describe( $entry );

        $row = array();

        foreach ( array_keys( self::columns() ) as $key ) {
            $value = $entry[ $key ] ?? '';
            $cell  = is_scalar( $value ) ? (string) $value : '';
            $row[] = in_array( $key, self::NUMERIC_COLUMNS, true ) ? $cell : self::neutralise( $cell );
        }

        return $row;
    }

    /**
     * Stop a text cell from being read as a spreadsheet formula.
     *
     * Treść błędu przychodzi z API Fakturowni albo z serwera poczty — nie jest
     * pod kontrolą sklepu. Komórkę zaczynającą się od `=`, `+`, `-`, `@` albo
     * tabulatora Excel wykonuje jako formułę; apostrof każe czytać ją jako tekst.
     */
    public static function neutralise( string $cell ): string
    {
        if ( $cell !== '' && strpbrk( $cell[0], "=+-@\t\r" ) !== false ) {
            return "'" . $cell;
        }

        return $cell;
    }

    /**
     * Write the header and every entry to an open stream.
     *
     * @param resource                        $handle  Strumień do zapisu.
     * @param iterable<array<string, mixed>> $entries Wpisy logu.
     * @return int Liczba zapisanych wpisów.
     */
    public static function write( $handle, iterable $entries ): int
    {
        // BOM: bez niego Excel na Windowsie pokazuje polskie znaki jako krzaczki.
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- php://output, not a file on disk.
        fwrite( $handle, "\xEF\xBB\xBF" );

        fputcsv( $handle, array_values( self::columns() ), ';', '"', '\\' );

        $count = 0;

        foreach ( $entries as $entry ) {
            fputcsv( $handle, self::row( $entry ), ';', '"', '\\' );
            ++$count;
        }

        return $count;
    }

    /**
     * Stream the export to the browser and stop the request.
     *
     * @param array<string, mixed> $filters Filtry ekranu logów.
     */
    public static function send( array $filters ): void
    {
        $name = sanitize_file_name( _x( 'fakturownia-logs', 'CSV file name prefix', 'nestero-integration-for-fakturownia' ) ) . '-' . gmdate( 'Y-m-d-His' ) . '.csv';

        nocache_headers();
        header( 'Content-Type: text/csv; charset=utf-8' );
        header( 'Content-Disposition: attachment; filename=' . $name );

        // Zapis idzie do `php://output`, nie do pliku — WP_Filesystem nie ma
        // czym takiego strumienia obsłużyć.
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
        $handle = fopen( 'php://output', 'w' );

        if ( $handle === false ) {
            return;
        }

        self::write( $handle, Container::getInstance()->logger()->each( $filters ) );

        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
        fclose( $handle );
        exit;
    }
}

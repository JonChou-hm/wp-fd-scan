<?php

/**
 * Atomic order-level lock for invoice operations.
 *
 * @package Nestero\Fakturownia\Infrastructure\Locking
 */

declare(strict_types=1);

namespace Nestero\Fakturownia\Infrastructure\Locking;

/**
 * Prevents concurrent invoice creation for the same order.
 *
 * Blokada żyje we własnym wierszu tabeli opcji, zakładanym przez
 * `INSERT IGNORE` — to jedyna operacja, która w MySQL rozstrzyga wyścig
 * dwóch procesów w jednym kroku. Wcześniej blokadą było meta zamówienia:
 * `add_post_meta()` robi SELECT, a potem INSERT (więc nie jest niepodzielne),
 * a przy HPOS zamówienia nie żyją już w tabeli wpisów, więc zapis trafiał
 * w próżnię.
 *
 * Wartość to `{czas}|{token właściciela}`. Bez tokenu proces, któremu blokadę
 * odebrano po TTL (bo był wolny, nie martwy), zwalniał przy końcu blokadę
 * nowego właściciela — i trzeci proces wchodził równolegle z drugim.
 */
final class OrderInvoiceLock
{
    /**
     * Default TTL in seconds.
     *
     * Jedno zadanie robi do czterech wywołań API (szukanie po oid, klient,
     * założenie klienta, dokument), każde z limitem do 120 s. Blokada musi
     * przeżyć je wszystkie, inaczej żywy proces traci ją w trakcie rozmowy.
     */
    public const TTL_SECONDS = 600;

    /**
     * Prefix of the option holding a single lock.
     */
    private const OPTION_PREFIX = 'nestero_fakt_lock_';

    /**
     * Values written by this instance, by option name.
     *
     * @var array<string, string>
     */
    private array $held = array();

    /**
     * Acquire a lock for the given order/document/refund tuple.
     *
     * Returns true if the lock was acquired (or an expired lock was stolen),
     * false if another process is actively holding it.
     *
     * @param int    $order_id      WooCommerce order id.
     * @param string $document_kind Document kind, e.g. 'vat'.
     * @param int    $refund_id     Refund id for corrections, 0 otherwise.
     * @param int    $ttl_seconds   Lock TTL in seconds.
     */
    public function acquire( int $order_id, string $document_kind = 'vat', int $refund_id = 0, int $ttl_seconds = self::TTL_SECONDS ): bool
    {
        global $wpdb;

        $key   = $this->key( $order_id, $document_kind, $refund_id );
        $now   = time();
        $value = $now . '|' . bin2hex( random_bytes( 8 ) );

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $inserted = $wpdb->query(
            $wpdb->prepare(
                "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'off')",
                $key,
                $value
            )
        );

        if ( $inserted === 1 ) {
            wp_cache_delete( $key, 'options' );
            $this->held[ $key ] = $value;

            return true;
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $current    = (string) $wpdb->get_var(
            $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $key )
        );
        $held_since = (int) strtok( $current, '|' );

        if ( $held_since > 0 && ( $now - $held_since ) <= $ttl_seconds ) {
            return false;
        }

        // Przejęcie porzuconej blokady też musi być rozstrzygnięciem jednego
        // zapytania — warunek na starej wartości gwarantuje, że wygra dokładnie
        // jeden proces, nawet gdy kilka zauważy wygaśnięcie w tej samej chwili.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $stolen = $wpdb->query(
            $wpdb->prepare(
                "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s",
                $value,
                $key,
                $current
            )
        );

        wp_cache_delete( $key, 'options' );

        if ( $stolen !== 1 ) {
            return false;
        }

        $this->held[ $key ] = $value;

        return true;
    }

    /**
     * Release the lock — only if this instance still owns it.
     *
     * @param int    $order_id      WooCommerce order id.
     * @param string $document_kind Document kind.
     * @param int    $refund_id     Refund id for corrections, 0 otherwise.
     */
    public function release( int $order_id, string $document_kind = 'vat', int $refund_id = 0 ): void
    {
        global $wpdb;

        $key = $this->key( $order_id, $document_kind, $refund_id );

        if ( ! isset( $this->held[ $key ] ) ) {
            return;
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $wpdb->query(
            $wpdb->prepare(
                "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s",
                $key,
                $this->held[ $key ]
            )
        );

        unset( $this->held[ $key ] );
        wp_cache_delete( $key, 'options' );
    }

    /**
     * Build the option name for a document tuple.
     */
    private function key( int $order_id, string $document_kind, int $refund_id ): string
    {
        $suffix = $refund_id > 0 ? '_refund_' . $refund_id : '';

        return self::OPTION_PREFIX . $order_id . '_' . sanitize_key( $document_kind ) . $suffix;
    }
}

<?php

/**
 * External order identifier sent as `oid`.
 *
 * @package Nestero\Fakturownia\Integrations\Fakturownia
 */

declare(strict_types=1);

namespace Nestero\Fakturownia\Integrations\Fakturownia;

/**
 * Builds the `oid` a document carries in Fakturownia.
 *
 * `oid` z samym numerem zamówienia kolidował między sklepami na jednym koncie:
 * wtyczka szukała po nim dokumentu, znajdowała fakturę innego sklepu, podpinała
 * ją jako „zewnętrzną" i wysyłała obcemu klientowi. Identyfikator instalacji na
 * końcu odróżnia zamówienie #1234 tego sklepu od #1234 każdego innego.
 */
final class OrderOid
{
    /**
     * Identifier of a sales document for the order.
     */
    public static function build( string $order_number, string $site_id ): string
    {
        $oid = $site_id !== '' ? $order_number . '-' . $site_id : $order_number;

        /**
         * `oid` dokumentu wysyłanego do Fakturowni.
         *
         * Musi być stały dla zamówienia i unikalny na koncie — po nim wtyczka
         * odnajduje dokument po zerwanym połączeniu.
         *
         * @param string $oid          Domyślnie `{numer zamówienia}-{id instalacji}`.
         * @param string $order_number Numer zamówienia WooCommerce.
         * @param string $site_id      Identyfikator instalacji.
         */
        return (string) apply_filters( 'nestero_fakt_order_oid', $oid, $order_number, $site_id );
    }

    /**
     * Identifier the plugin used before 0.9.0 — the bare order number.
     */
    public static function legacy( string $order_number ): string
    {
        return $order_number;
    }
}

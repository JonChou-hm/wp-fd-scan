<?php

/**
 * Helpers for working with WooCommerce order statuses.
 *
 * @package Nestero\Fakturownia\Integrations\WooCommerce
 */

declare(strict_types=1);

namespace Nestero\Fakturownia\Integrations\WooCommerce;

/**
 * Provides normalized order status lists.
 */
final class OrderStatusHelper
{
    /**
     * Statuses after which no sales document should be issued automatically.
     *
     * Zamówienie anulowane minutę po płatności (BLIK, pomyłka klienta) i tak
     * dostawało fakturę: decyzja zapadała przy zakolejkowaniu, a zadanie nie
     * patrzyło już na status.
     */
    public const NON_INVOICEABLE = array( 'cancelled', 'failed', 'refunded', 'trash', 'checkout-draft', 'draft', 'auto-draft' );

    /**
     * Statuses that never make sense as an invoice trigger.
     */
    public const NOT_TRIGGERS = array( 'cancelled', 'failed', 'refunded', 'trash', 'checkout-draft', 'draft' );

    /**
     * Statuses that are allowed as triggers but deserve a warning.
     */
    public const RISKY_TRIGGERS = array( 'pending', 'on-hold' );

    /**
     * Whether an order in this status may still get a sales document automatically.
     */
    public static function isInvoiceable( string $status ): bool
    {
        return ! in_array( $status, self::NON_INVOICEABLE, true );
    }

    /**
     * Statuses offered as invoice triggers, keyed by slug without the "wc-" prefix.
     *
     * @return array<string, string>
     */
    public static function triggerChoices(): array
    {
        return array_diff_key( self::getStatuses(), array_flip( self::NOT_TRIGGERS ) );
    }

    /**
     * Return WooCommerce order statuses keyed by slug without the "wc-" prefix.
     *
     * @return array<string, string>
     */
    public static function getStatuses(): array
    {
        if ( ! function_exists( 'wc_get_order_statuses' ) ) {
            return array(
                'processing' => __( 'Processing', 'nestero-integration-for-fakturownia' ),
                'completed'  => __( 'Completed', 'nestero-integration-for-fakturownia' ),
                'on-hold'    => __( 'On hold', 'nestero-integration-for-fakturownia' ),
            );
        }

        $statuses = wc_get_order_statuses();
        $result   = array();

        foreach ( $statuses as $key => $label ) {
            $slug = is_string( $key ) && strpos( $key, 'wc-' ) === 0 ? substr( $key, 3 ) : $key;

            $result[ $slug ] = $label;
        }

        return $result;
    }
}

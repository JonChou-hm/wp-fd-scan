<?php

/**
 * Capability helpers.
 *
 * @package Nestero\Fakturownia\Security
 */

declare(strict_types=1);

namespace Nestero\Fakturownia\Security;

/**
 * Centralizes capability checks.
 */
final class Capabilities
{
    /**
     * Check if current user can manage plugin settings.
     */
    public static function canManageSettings(): bool
    {
        return current_user_can( 'manage_woocommerce' ) || current_user_can( 'manage_options' );
    }

    /**
     * Check if current user can manage invoices for orders.
     */
    public static function canManageInvoices(): bool
    {
        return current_user_can( 'manage_woocommerce' ) || current_user_can( 'manage_options' );
    }

    /**
     * Check if current user can edit an order.
     */
    public static function canEditOrder( int $order_id ): bool
    {
        if ( current_user_can( 'manage_woocommerce' ) ) {
            return true;
        }

        return current_user_can( 'edit_shop_order', $order_id );
    }

    /**
     * Check if current user can view logs.
     */
    public static function canViewLogs(): bool
    {
        return self::canManageSettings();
    }
}

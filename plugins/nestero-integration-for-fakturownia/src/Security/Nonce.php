<?php

/**
 * Nonce constants and helpers.
 *
 * @package Nestero\Fakturownia\Security
 */

declare(strict_types=1);

namespace Nestero\Fakturownia\Security;

/**
 * Centralized nonce definitions.
 */
final class Nonce
{
    public const ACTION_SAVE_CONNECTION = 'nestero_fakt_save_connection';
    public const FIELD_SAVE_CONNECTION  = 'nestero_fakt_connection_nonce';

    /**
     * Osobna akcja dla rozłączenia konta: nonce z formularza ustawień (ważny do
     * 24 h, obecny w każdym widoku zakładek) nie może autoryzować operacji,
     * która kasuje token.
     */
    public const ACTION_DISCONNECT = 'nestero_fakt_disconnect';
    public const FIELD_DISCONNECT  = 'nestero_fakt_disconnect_nonce';

    public const ACTION_ORDER_ACTION = 'nestero_fakt_order_action';
    public const FIELD_ORDER_ACTION  = 'nestero_fakt_order_action_nonce';

    public const ACTION_WIZARD = 'nestero_fakt_wizard';
    public const FIELD_WIZARD  = 'nestero_fakt_wizard_nonce';

    /**
     * Generate a nonce field name for REST/AJAX actions.
     */
    public static function fieldName( string $action ): string
    {
        return 'nestero_fakt_' . $action . '_nonce';
    }

    /**
     * Create a REST nonce.
     */
    public static function createRestNonce(): string
    {
        return wp_create_nonce( 'wp_rest' );
    }
}

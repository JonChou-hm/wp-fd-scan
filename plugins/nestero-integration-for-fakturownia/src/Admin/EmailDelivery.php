<?php

/**
 * One question about invoice e-mails instead of two overlapping switches.
 *
 * @package Nestero\Fakturownia\Admin
 */

declare(strict_types=1);

namespace Nestero\Fakturownia\Admin;

/**
 * Maps "when to send the invoice" onto the two settings the plugin already reads.
 *
 * Ustawienia miały checkbox „Automatyczna wysyłka" i kanał z opcją „Wyłączone".
 * Dwa sterowania tą samą rzeczą: przy wyłączonym kanale checkbox dalej był
 * zaznaczony, a przycisk „Wyślij e-mail" na zamówieniu obiecywał wysyłkę, która
 * po cichu się nie odbywała. Panel pyta teraz raz, a zapis trafia do tych samych
 * kluczy (`emails.auto_send`, `emails.channel`), więc kolejka i szablony nic
 * o tej zmianie nie wiedzą.
 */
final class EmailDelivery
{
    public const WHEN_AUTO   = 'auto';
    public const WHEN_MANUAL = 'manual';
    public const WHEN_NEVER  = 'never';

    public const CHANNEL_WOOCOMMERCE = 'woocommerce';
    public const CHANNEL_FAKTUROWNIA = 'fakturownia';
    public const CHANNEL_DISABLED    = 'disabled';

    /**
     * The answer to "when to send" that matches the stored settings.
     */
    public static function when( bool $auto_send, string $channel ): string
    {
        if ( $channel === self::CHANNEL_DISABLED ) {
            return self::WHEN_NEVER;
        }

        return $auto_send ? self::WHEN_AUTO : self::WHEN_MANUAL;
    }

    /**
     * The channel to preselect in the form; "off" is not a channel.
     */
    public static function channelChoice( string $channel ): string
    {
        return $channel === self::CHANNEL_FAKTUROWNIA ? self::CHANNEL_FAKTUROWNIA : self::CHANNEL_WOOCOMMERCE;
    }

    /**
     * Stored values for the submitted answers.
     *
     * @return array{auto_send: bool, channel: string}
     */
    public static function toSettings( string $when, string $channel ): array
    {
        $channel = self::channelChoice( $channel );

        return match ( $when ) {
            self::WHEN_NEVER  => array(
                'auto_send' => false,
                'channel'   => self::CHANNEL_DISABLED,
            ),
            self::WHEN_MANUAL => array(
                'auto_send' => false,
                'channel'   => $channel,
            ),
            default           => array(
                'auto_send' => true,
                'channel'   => $channel,
            ),
        };
    }

    /**
     * Whether a "send e-mail" button can keep its promise.
     */
    public static function canSend( string $channel ): bool
    {
        return $channel !== self::CHANNEL_DISABLED;
    }
}

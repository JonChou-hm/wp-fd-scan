<?php

/**
 * Customer-level storage of the tax number.
 *
 * @package Nestero\Fakturownia\Integrations\WooCommerce
 */

declare(strict_types=1);

namespace Nestero\Fakturownia\Integrations\WooCommerce;

use Nestero\Fakturownia\Domain\Validation\NipValidator;
use WC_Customer;
use WC_Data;
use WC_Order;

/**
 * Keeps the NIP on the customer profile so the checkout can prefill it.
 *
 * Zamawianie klasyczne i blokowe trzymają tę samą wartość pod dwoma różnymi
 * kluczami meta użytkownika:
 *
 *   - klasyka i „Moje konto → Adres"  → `billing_nip`
 *   - Store API (pole dodatkowe WooCommerce) → `_wc_billing/{id pola}`
 *
 * Klient, który wpisał NIP w jednym z nich, w drugim widział puste pole.
 * Ta klasa utrzymuje oba klucze w zgodzie: zapis w którąkolwiek stronę
 * dubluje się na drugi klucz, a odczyt ma awaryjne przejście na klucz obcy.
 */
final class CustomerNip
{
    /**
     * Klucz klasycznego checkoutu i formularza adresu w Moim koncie.
     */
    public const LEGACY_META = 'billing_nip';

    /**
     * Klucz, pod którym WooCommerce trzyma nasze pole dodatkowe.
     */
    public const BLOCKS_META = '_wc_billing/' . CheckoutBlocks::NIP_FIELD_ID;

    /**
     * Register the two-way bridge between both meta keys.
     */
    public static function register(): void
    {
        // Zapis przez Store API / formularz adresu z polami dodatkowymi.
        add_action( 'woocommerce_set_additional_field_value', array( self::class, 'mirrorFromBlocks' ), 10, 4 );

        // Odczyt pola blokowego, gdy klient ma NIP tylko pod starym kluczem.
        add_filter(
            'woocommerce_get_default_value_for_' . CheckoutBlocks::NIP_FIELD_ID,
            array( self::class, 'defaultForBlocks' ),
            10,
            3
        );

        // Zapis „Moje konto → Adres" bez pól dodatkowych (starsze WooCommerce).
        add_action( 'woocommerce_customer_save_address', array( self::class, 'mirrorFromAccount' ), 20, 2 );
    }

    /**
     * Persist the tax number on both customer meta keys.
     *
     * Pusty NIP czyści oba klucze — inaczej „usuń NIP" w jednym formularzu
     * cofałoby się przy następnym odczycie z drugiego.
     */
    public static function persist( int $user_id, string $nip ): void
    {
        if ( $user_id <= 0 ) {
            return;
        }

        $nip = NipValidator::format( sanitize_text_field( $nip ) );

        foreach ( array( self::LEGACY_META, self::BLOCKS_META ) as $key ) {
            if ( $nip === '' ) {
                delete_user_meta( $user_id, $key );
                continue;
            }

            update_user_meta( $user_id, $key, $nip );
        }
    }

    /**
     * Tax number stored on the customer profile, in canonical form.
     */
    public static function read( int $user_id ): string
    {
        if ( $user_id <= 0 ) {
            return '';
        }

        foreach ( array( self::LEGACY_META, self::BLOCKS_META ) as $key ) {
            $value = trim( (string) get_user_meta( $user_id, $key, true ) );

            if ( $value !== '' ) {
                return NipValidator::format( $value );
            }
        }

        return '';
    }

    /**
     * Copy a Store API write onto the legacy key.
     *
     * WooCommerce zapisuje obiekt zaraz po tej akcji, więc dokładamy się do
     * tego samego zapisu zamiast wywoływać własny.
     *
     * @param string  $key       Field id.
     * @param mixed   $value     Field value.
     * @param string  $group     billing|shipping|other.
     * @param WC_Data $wc_object Customer or order the value belongs to.
     */
    public static function mirrorFromBlocks( $key, $value, $group, $wc_object ): void
    {
        if ( $key !== CheckoutBlocks::NIP_FIELD_ID || $group !== 'billing' ) {
            return;
        }

        if ( ! $wc_object instanceof WC_Customer ) {
            return;
        }

        $nip = NipValidator::format( sanitize_text_field( (string) $value ) );

        $wc_object->update_meta_data( self::LEGACY_META, $nip );
    }

    /**
     * Fall back to the legacy key when the additional field has no value.
     *
     * Dzięki temu klient z NIP-em zapisanym przez klasyczny checkout widzi go
     * w checkoucie blokowym od razu, bez ponownego wpisywania.
     *
     * @param mixed   $value     Always null when WooCommerce asks.
     * @param string  $group     billing|shipping|other.
     * @param WC_Data $wc_object Customer or order the value belongs to.
     * @return mixed
     */
    public static function defaultForBlocks( $value, $group, $wc_object )
    {
        if ( $group !== 'billing' || ! $wc_object instanceof WC_Data ) {
            return $value;
        }

        // Na zamówieniu stary klucz jest prywatny (`_billing_nip`), na kliencie
        // publiczny (`billing_nip`) — to ta sama wartość pod dwiema nazwami.
        $legacy_key = $wc_object instanceof WC_Order ? OrderFields::NIP_META : self::LEGACY_META;

        $legacy = trim( (string) $wc_object->get_meta( $legacy_key, true ) );

        return $legacy === '' ? $value : NipValidator::format( $legacy );
    }

    /**
     * Mirror the My Account address form onto the Store API key.
     *
     * Dotyczy wyłącznie instalacji bez pól dodatkowych — tam formularz zapisuje
     * `billing_nip` sam z siebie i nikt nie odświeża drugiego klucza.
     *
     * @param int    $user_id      Customer.
     * @param string $address_type billing|shipping.
     */
    public static function mirrorFromAccount( $user_id, $address_type = 'billing' ): void
    {
        if ( $address_type !== 'billing' || CheckoutBlocks::registersNipField() ) {
            return;
        }

        $nip = trim( (string) get_user_meta( (int) $user_id, self::LEGACY_META, true ) );

        self::persist( (int) $user_id, $nip );
    }
}

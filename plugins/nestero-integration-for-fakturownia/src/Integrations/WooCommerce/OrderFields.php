<?php

/**
 * Single source of truth for the plugin's own order fields.
 *
 * @package Nestero\Fakturownia\Integrations\WooCommerce
 */

declare(strict_types=1);

namespace Nestero\Fakturownia\Integrations\WooCommerce;

use Nestero\Fakturownia\Domain\Validation\NipValidator;
use Nestero\Fakturownia\Infrastructure\Settings\Settings;
use WC_Order;

/**
 * Reads NIP and the „chcę fakturę" flag regardless of how zamówienie powstało.
 *
 * Zamawianie klasyczne zapisuje je pod kluczami wtyczki, natomiast zamawianie
 * blokowe przechodzi przez Store API, gdzie WooCommerce sam utrwala pola
 * dodatkowe pod własnymi kluczami (`_wc_{lokalizacja}/{id pola}`). Czytanie
 * wyłącznie własnych kluczy sprawiało, że zamówienia z bloków wyglądały jak
 * pozbawione NIP-u i zgody — i były pomijane przez automatyzację.
 */
final class OrderFields
{
    public const NIP_META       = '_billing_nip';
    public const REQUESTED_META = '_fakturownia_invoice_requested';

    /**
     * Klucze, pod którymi WooCommerce trzyma nasze pola z checkoutu blokowego.
     * Kolejność ma znaczenie — pierwsza niepusta wartość wygrywa.
     *
     * @var array<int, string>
     */
    private const BLOCK_NIP_KEYS = array(
        '_wc_order/' . CheckoutBlocks::NIP_FIELD_ID,
        '_wc_billing/' . CheckoutBlocks::NIP_FIELD_ID,
    );

    /**
     * Klucze NIP-u zapisywanego przez inne wtyczki pól zamówienia.
     *
     * Sklep z polem NIP z Flexible Checkout Fields (`_billing_tax_no` — tego
     * klucza oczekuje też moduł WooCommerce Fakturowni) dostawał fakturę bez
     * NIP-u: wtyczka czytała tylko własne klucze, więc firma wyglądała jak
     * konsument. Własne pola wtyczki zawsze mają pierwszeństwo.
     *
     * @var array<int, string>
     */
    public const EXTERNAL_NIP_KEYS = array(
        '_billing_tax_no',
        '_billing_vat_number',
        '_vat_number',
        '_billing_vat_id',
    );

    /**
     * Klucze nazwy firmy zapisywanej przez inne wtyczki pól zamówienia.
     *
     * `_billing_company_name` to klucz, którego moduł WooCommerce Fakturowni
     * oczekuje od pól dodanych np. przez Flexible Checkout Fields. Pole firmy
     * WooCommerce (`billing_company`) zawsze ma pierwszeństwo.
     *
     * @var array<int, string>
     */
    public const EXTERNAL_COMPANY_KEYS = array(
        '_billing_company_name',
    );

    /**
     * Wartości, które klienci wpisują w pole firmy, gdy firmy nie mają.
     *
     * @var array<int, string>
     */
    private const NO_COMPANY = array( 'brak', 'nie dotyczy', 'nd', 'n/d', 'n/a', 'na', 'none', 'no', 'nie', 'osoba prywatna', 'prywatna', 'prywatny', 'prywatnie', 'konsument' );

    /**
     * Whether the buyer is a business.
     *
     * NIP rozstrzyga. Nazwa firmy bez NIP-u liczy się tylko wtedy, gdy sklep
     * tak wybrał — inaczej konsument z nazwiskiem w polu „Firma" dostawał
     * fakturę firmową.
     *
     * @param bool $company_name_counts Ustawienie „traktuj nazwę firmy jako B2B".
     */
    public static function isBusiness( WC_Order $order, bool $company_name_counts = false ): bool
    {
        if ( self::nip( $order ) !== '' ) {
            return true;
        }

        return $company_name_counts && self::company( $order ) !== '';
    }

    /**
     * Company name the customer entered, or an empty string.
     *
     * Pole firmy WooCommerce → klucz wskazany w ustawieniach → znane klucze
     * innych wtyczek. Myślnik, „brak", „osoba prywatna" i podobne wpisy nie są
     * nazwą firmy — na fakturze zostaje wtedy imię i nazwisko.
     */
    public static function company( WC_Order $order ): string
    {
        $value = trim( sanitize_text_field( (string) $order->get_billing_company() ) );

        if ( $value === '' ) {
            $value = self::firstNonEmpty( $order, self::companyKeys() );
        }

        return self::isCompanyName( $value ) ? $value : '';
    }

    /**
     * Order meta keys searched for the company name after the WooCommerce field.
     *
     * @return array<int, string>
     */
    public static function companyKeys(): array
    {
        $keys   = array();
        $custom = self::sanitizeMetaKey( (string) ( new Settings() )->get( 'customers', 'company_meta_key', '' ) );

        if ( $custom !== '' ) {
            $keys[] = $custom;
        }

        /**
         * Order meta keys that may hold the buyer's company name.
         *
         * @param array<int, string> $keys Znane klucze innych wtyczek pól zamówienia.
         */
        $external = apply_filters( 'nestero_fakt_company_meta_keys', self::EXTERNAL_COMPANY_KEYS );

        foreach ( is_array( $external ) ? $external : array() as $key ) {
            $key = self::sanitizeMetaKey( (string) $key );

            if ( $key !== '' ) {
                $keys[] = $key;
            }
        }

        return array_values( array_unique( $keys ) );
    }

    /**
     * Whether a value typed into a company field is an actual name.
     */
    private static function isCompanyName( string $value ): bool
    {
        // Same znaki („-", „.", „x") albo wpis w stylu „brak".
        if ( preg_match( '/[\p{L}\p{N}]{2,}/u', $value ) !== 1 ) {
            return false;
        }

        return ! in_array( mb_strtolower( trim( $value, " \t.-" ) ), self::NO_COMPANY, true );
    }

    /**
     * @var array<int, string>
     */
    private const BLOCK_REQUESTED_KEYS = array(
        '_wc_order/' . CheckoutBlocks::INVOICE_REQUEST_FIELD_ID,
        '_wc_billing/' . CheckoutBlocks::INVOICE_REQUEST_FIELD_ID,
        '_wc_shipping/' . CheckoutBlocks::INVOICE_REQUEST_FIELD_ID,
    );

    /**
     * Address of the order edit screen for the active storage backend.
     *
     * Przy włączonym HPOS zamówienia nie żyją w tabeli wpisów, więc adres
     * `post.php?post=ID` prowadzi donikąd.
     */
    public static function editUrl( int $order_id ): string
    {
        $util = '\\Automattic\\WooCommerce\\Utilities\\OrderUtil';

        if ( class_exists( $util ) ) {
            return $util::get_order_admin_edit_url( $order_id );
        }

        return admin_url( 'post.php?post=' . $order_id . '&action=edit' );
    }

    /**
     * Address of the orders list for the active storage backend.
     */
    public static function listUrl(): string
    {
        $util = '\\Automattic\\WooCommerce\\Utilities\\OrderUtil';

        if ( class_exists( $util ) && $util::custom_orders_table_usage_is_enabled() ) {
            return admin_url( 'admin.php?page=wc-orders' );
        }

        return admin_url( 'edit.php?post_type=shop_order' );
    }

    /**
     * Customer tax number in canonical form, or an empty string.
     */
    public static function nip( WC_Order $order ): string
    {
        $value = self::firstNonEmpty( $order, self::nipKeys() );

        return $value === '' ? '' : NipValidator::format( $value );
    }

    /**
     * Order meta keys searched for the tax number, in order of precedence.
     *
     * Własne klucze wtyczki → klucz wskazany w ustawieniach → znane klucze
     * innych wtyczek.
     *
     * @return array<int, string>
     */
    public static function nipKeys(): array
    {
        $keys   = array_merge( array( self::NIP_META ), self::BLOCK_NIP_KEYS );
        $custom = self::sanitizeMetaKey( (string) ( new Settings() )->get( 'customers', 'nip_meta_key', '' ) );

        if ( $custom !== '' ) {
            $keys[] = $custom;
        }

        /**
         * Order meta keys that may hold the buyer's tax number (NIP).
         *
         * @param array<int, string> $keys Znane klucze innych wtyczek pól zamówienia.
         */
        $external = apply_filters( 'nestero_fakt_nip_meta_keys', self::EXTERNAL_NIP_KEYS );

        foreach ( is_array( $external ) ? $external : array() as $key ) {
            $key = self::sanitizeMetaKey( (string) $key );

            if ( $key !== '' ) {
                $keys[] = $key;
            }
        }

        return array_values( array_unique( $keys ) );
    }

    /**
     * Meta key typed by the shop owner, reduced to characters meta keys use.
     */
    public static function sanitizeMetaKey( string $key ): string
    {
        return substr( (string) preg_replace( '/[^A-Za-z0-9_\-\/]/', '', trim( $key ) ), 0, 191 );
    }

    /**
     * Whether the customer asked for an invoice at checkout.
     */
    public static function invoiceRequested( WC_Order $order ): bool
    {
        $value = self::firstNonEmpty( $order, array_merge( array( self::REQUESTED_META ), self::BLOCK_REQUESTED_KEYS ) );

        // Store API zapisuje pole wyboru jako "1", klasyczny checkout tak samo,
        // ale WooCommerce potrafi też zwrócić wartość logiczną.
        return in_array( strtolower( $value ), array( '1', 'true', 'yes' ), true );
    }

    /**
     * Whether the classic checkout form carried a ticked "I want a VAT invoice" box.
     *
     * `WC_Checkout::get_posted_data()` wpisuje KAŻDE zarejestrowane pole — dla
     * niezaznaczonego pola wyboru jako pusty ciąg. Samo `isset()` uznawało więc
     * każde zamówienie za prośbę o fakturę i w trybie „na życzenie" wystawiało
     * dokumenty (z danymi klienta) także tym, którzy o nie nie prosili.
     *
     * @param array<string, mixed> $posted_data Dane z checkoutu po przetworzeniu przez WooCommerce.
     */
    public static function requestedInPostedData( array $posted_data ): bool
    {
        $value = $posted_data['fakturownia_invoice_requested'] ?? '';

        if ( is_bool( $value ) ) {
            return $value;
        }

        return in_array( strtolower( trim( (string) $value ) ), array( '1', 'true', 'yes', 'on' ), true );
    }

    /**
     * Copy the values into the plugin's own keys.
     *
     * Dzięki temu reszta wtyczki, panel administratora i eksporty widzą jedną,
     * przewidywalną parę kluczy — niezależnie od tego, którym checkoutem
     * przyszło zamówienie. Nie zapisuje, gdy nie ma czego zapisać.
     */
    public static function normalize( WC_Order $order ): void
    {
        $changed = false;

        $nip = self::nip( $order );

        if ( $nip !== '' && (string) $order->get_meta( self::NIP_META, true ) !== $nip ) {
            $order->update_meta_data( self::NIP_META, $nip );
            $changed = true;
        }

        if ( self::invoiceRequested( $order ) && (string) $order->get_meta( self::REQUESTED_META, true ) !== '1' ) {
            $order->update_meta_data( self::REQUESTED_META, '1' );
            $changed = true;
        }

        if ( $changed ) {
            $order->save();
        }
    }

    /**
     * First non-empty meta value from the given keys.
     *
     * @param array<int, string> $keys
     */
    private static function firstNonEmpty( WC_Order $order, array $keys ): string
    {
        foreach ( $keys as $key ) {
            $value = $order->get_meta( $key, true );

            if ( is_bool( $value ) ) {
                $value = $value ? '1' : '';
            }

            $value = trim( sanitize_text_field( (string) $value ) );

            if ( $value !== '' ) {
                return $value;
            }
        }

        return '';
    }
}

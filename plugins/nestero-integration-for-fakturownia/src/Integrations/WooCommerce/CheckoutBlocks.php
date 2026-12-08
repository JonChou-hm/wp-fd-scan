<?php

/**
 * WooCommerce Blocks checkout integration.
 *
 * Adds the NIP field and invoice request checkbox to the block-based checkout
 * and persists them as order meta.
 *
 * @package Nestero\Fakturownia\Integrations\WooCommerce
 */

declare(strict_types=1);

namespace Nestero\Fakturownia\Integrations\WooCommerce;

use Nestero\Fakturownia\Container;
use Nestero\Fakturownia\Domain\Validation\B2bCheckoutRules;
use Nestero\Fakturownia\Domain\Validation\NipValidator;
use WP_Error;

/**
 * Registers additional fields in the WooCommerce Blocks checkout.
 */
final class CheckoutBlocks
{
    public const NIP_FIELD_ID             = 'nestero-fakturownia/billing-nip';
    public const INVOICE_REQUEST_FIELD_ID = 'nestero-fakturownia/invoice-requested';

    /**
     * Czy pole NIP trafiło do rejestru pól dodatkowych WooCommerce.
     *
     * Gdy tak, WooCommerce samo dokłada je do formularza adresu w Moim koncie —
     * własne pole wtyczki byłoby tam drugim, konkurencyjnym „NIP-em".
     */
    private static bool $nip_field_registered = false;

    /**
     * Whether the additional NIP field is registered with WooCommerce.
     */
    public static function registersNipField(): bool
    {
        return self::$nip_field_registered;
    }

    /**
     * Register block checkout hooks.
     */
    public function register(): void
    {
        add_action( 'woocommerce_init', array( $this, 'registerFields' ) );

        // Zamawianie blokowe idzie przez Store API — `woocommerce_checkout_create_order`
        // tam nie niesie pól dodatkowych. WooCommerce utrwala je sam pod własnymi
        // kluczami, więc po utworzeniu zamówienia przepisujemy je na klucze wtyczki.
        add_action( 'woocommerce_store_api_checkout_order_processed', array( $this, 'normalizeOrder' ), 10, 1 );

        // Reguła „firma musi podać NIP" wisiała wyłącznie na
        // `woocommerce_checkout_process`, który w zamawianiu blokowym nie
        // strzela — zamówienie firmowe bez NIP-u przechodziło bez słowa.
        // Ta akcja biegnie już po `persist_additional_fields_for_order()`,
        // więc NIP jest na zamówieniu, a wyjątek zatrzymuje płatność.
        add_action( 'woocommerce_store_api_checkout_update_order_from_request', array( $this, 'validateOrder' ), 20, 1 );
    }

    /**
     * Enforce the B2B rules in the block checkout.
     *
     * @param \WC_Order $order Order built from the request.
     * @throws \Automattic\WooCommerce\StoreApi\Exceptions\RouteException When the order breaks a hard rule.
     */
    public function validateOrder( $order ): void
    {
        if ( ! $order instanceof \WC_Order ) {
            return;
        }

        $exception = '\\Automattic\\WooCommerce\\StoreApi\\Exceptions\\RouteException';

        // Bez klasy wyjątku nie da się przerwać zamawiania w sposób, który
        // WooCommerce pokaże klientowi — lepiej przepuścić niż wywalić sklep.
        if ( ! class_exists( $exception ) ) {
            return;
        }

        $settings = Container::getInstance()->settings();

        $verdict = B2bCheckoutRules::check(
            OrderFields::nip( $order ),
            (string) $order->get_billing_company(),
            (bool) $settings->get( 'customers', 'nip_required_b2b', false ),
            (bool) $settings->get( 'customers', 'validate_nip', true ),
            $settings->blocksNipOnInvalid()
        );

        // Ostrzeżenie miękkie nie ma jak dotrzeć do klienta przez Store API,
        // a z definicji nie blokuje sprzedaży — błędny NIP zobaczysz na karcie
        // zamówienia.
        if ( $verdict === null || ! B2bCheckoutRules::blocks( $verdict ) ) {
            return;
        }

        throw new $exception(
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- $verdict is one of the class constants, not user input.
            'nestero_fakt_' . $verdict,
            esc_html( B2bCheckoutRules::message( $verdict ) ),
            400
        );
    }

    /**
     * Register the additional checkout fields when enabled.
     */
    public function registerFields(): void
    {
        if ( ! function_exists( 'woocommerce_register_additional_checkout_field' ) ) {
            return;
        }

        $settings = Container::getInstance()->settings();

        $automation_mode = $settings->automationMode();

        if ( $automation_mode === 'auto_when_requested' ) {
            woocommerce_register_additional_checkout_field(
                array(
                    'id'       => self::INVOICE_REQUEST_FIELD_ID,
                    'label'    => __( 'I want a VAT invoice', 'nestero-integration-for-fakturownia' ),
                    // `address` renderuje pole w OBU formularzach adresu — przy
                    // wysyłce na inny adres klient widział dwa takie same checkboksy.
                    'location' => 'order',
                    'type'     => 'checkbox',
                    'required' => false,
                )
            );
        }

        if ( ! (bool) $settings->get( 'customers', 'add_nip_field', true ) ) {
            return;
        }

        woocommerce_register_additional_checkout_field(
            array(
                'id'                => self::NIP_FIELD_ID,
                'label'             => __( 'Tax number (NIP)', 'nestero-integration-for-fakturownia' ),
                'location'          => 'address',
                'type'              => 'text',
                'required'          => false,
                'sanitize_callback' => static function ( $value ) {
                    return NipValidator::format( sanitize_text_field( (string) $value ) );
                },
                'validate_callback' => array( $this, 'validateNipField' ),
            )
        );

        self::$nip_field_registered = true;
    }

    /**
     * Validate the NIP field when the setting is enabled.
     *
     * @param mixed $value
     * @return WP_Error|null
     */
    public function validateNipField( $value ): ?WP_Error
    {
        $settings = Container::getInstance()->settings();

        if ( ! (bool) $settings->get( 'customers', 'validate_nip', true ) ) {
            return null;
        }

        // Store API zna tylko „błąd" (blokada) — miękkiego ostrzeżenia nie ma.
        // Przy domyślnej, miękkiej walidacji nie blokujemy więc zakupu; błędny
        // NIP zobaczy administrator w metaboksie zamówienia (FR-B-03, FR-B-07).
        if ( ! $settings->blocksNipOnInvalid() ) {
            return null;
        }

        $nip = NipValidator::normalize( (string) $value );

        if ( $nip === '' ) {
            return null;
        }

        if ( ! NipValidator::isValid( $nip ) ) {
            return new WP_Error(
                'invalid_nip',
                __( 'The tax number (NIP) you entered is not valid.', 'nestero-integration-for-fakturownia' )
            );
        }

        return null;
    }

    /**
     * Copy the Store API field values onto the plugin's own meta keys.
     *
     * @param mixed $order Zamówienie przekazane przez Store API.
     */
    public function normalizeOrder( $order ): void
    {
        if ( ! $order instanceof \WC_Order ) {
            return;
        }

        OrderFields::normalize( $order );

        // Zamówienie blokowe utrwala pola dodatkowe na kliencie samo, ale tylko
        // pod własnym kluczem. Bez tego klasyczny checkout i „Moje konto"
        // pokazywały pusty NIP mimo świeżo złożonego zamówienia firmowego.
        //
        // Tylko gdy nasze pole było w formularzu. Przy wyłączonym polu pusty NIP
        // zamówienia kasował `billing_nip` klienta — klucz, którego używają też
        // inne wtyczki z polem NIP.
        if ( ! self::registersNipField() || ! $order->meta_exists( '_wc_billing/' . self::NIP_FIELD_ID ) ) {
            return;
        }

        CustomerNip::persist( (int) $order->get_customer_id(), OrderFields::nip( $order ) );
    }
}

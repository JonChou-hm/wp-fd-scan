<?php

/**
 * WooCommerce integration hooks.
 *
 * @package Nestero\Fakturownia\Integrations\WooCommerce
 */

declare(strict_types=1);

namespace Nestero\Fakturownia\Integrations\WooCommerce;

use Nestero\Fakturownia\Application\CreateInvoiceForOrder;
use Nestero\Fakturownia\Application\InvoiceActionHandler;
use Nestero\Fakturownia\Container;
use Nestero\Fakturownia\Domain\Validation\B2bCheckoutRules;
use Nestero\Fakturownia\Domain\Validation\NipValidator;
use Nestero\Fakturownia\Infrastructure\Persistence\InvoiceRepository;
use WC_Order;

/**
 * Registers WooCommerce-specific hooks.
 */
final class Hooks
{
    /**
     * Register all WooCommerce hooks.
     */
    public function register(): void
    {
        // Order status changes trigger invoice creation logic.
        add_action( 'woocommerce_order_status_changed', array( $this, 'onOrderStatusChanged' ), 10, 4 );
        add_action( 'woocommerce_order_status_completed', array( $this, 'onOrderCompleted' ), 10, 1 );

        // Korekty po zwrotach są funkcją wersji Pro — to ona podpina się pod
        // `woocommerce_order_refunded` i sama kolejkuje dokument korygujący.
        // Wtyczka bezpłatna zostawia tylko ślad, gdy nikt korekty nie wystawi.
        add_action( 'woocommerce_order_refunded', array( $this, 'onOrderRefunded' ), 20, 2 );

        // Dokument wystawiony, a zamówienie potem zmienione albo anulowane —
        // faktura już nie opisuje sprzedaży. Wcześniej nic tego nie zgłaszało.
        add_action( 'woocommerce_update_order', array( $this, 'onOrderUpdated' ), 20, 2 );
        add_action( 'woocommerce_order_status_changed', array( $this, 'onOrderVoided' ), 30, 4 );

        // Admin order actions.
        add_filter( 'woocommerce_order_actions', array( $this, 'addOrderActions' ) );
        add_action( 'woocommerce_order_action_nestero_fakt_create_invoice', array( $this, 'onManualCreateInvoice' ) );

        // Checkout fields (classic).
        add_filter( 'woocommerce_checkout_fields', array( $this, 'addCheckoutFields' ) );
        add_filter( 'woocommerce_checkout_posted_data', array( $this, 'normalizeCheckoutData' ) );
        add_action( 'woocommerce_checkout_process', array( $this, 'validateCheckout' ) );
        add_action( 'woocommerce_checkout_update_order_meta', array( $this, 'saveCheckoutFields' ), 10, 2 );

        // Pole NIP także w Moje konto → Adres rozliczeniowy (FR-B-09).
        // woocommerce_billing_fields obejmuje edycję adresu w Moim koncie;
        // w checkoucie pole dodaje addCheckoutFields (klasyka) / CheckoutBlocks.
        add_filter( 'woocommerce_billing_fields', array( $this, 'addAccountNipField' ), 10, 2 );

        // Pole NIP w danych rozliczeniowych na karcie zamówienia (admin).
        add_filter( 'woocommerce_admin_billing_fields', array( $this, 'addAdminNipField' ) );

        // Checkout fields (blocks).
        ( new CheckoutBlocks() )->register();

        // NIP na profilu klienta — jedna wartość, oba klucze meta.
        CustomerNip::register();

        // PDF w mailach transakcyjnych Woo (FR-E-04).
        ( new EmailAttachments() )->register();

        // Action Scheduler callbacks.
        ( new InvoiceActionHandler() )->register();
    }

    /**
     * Fires when order status changes.
     */
    public function onOrderStatusChanged( int $order_id, string $from, string $to, WC_Order $order ): void
    {
        // Import historycznych zamówień (importer WooCommerce, migracja sklepu)
        // przechodzi przez te same statusy — każde dostałoby świeżą fakturę.
        if ( defined( 'WP_IMPORTING' ) && WP_IMPORTING ) {
            return;
        }

        // Zamówienia z checkoutu blokowego trzymają nasze pola pod kluczami
        // WooCommerce. Przepisujemy je na własne, zanim cokolwiek zdecydujemy —
        // to naprawia też zamówienia złożone przed wprowadzeniem tej ścieżki.
        OrderFields::normalize( $order );

        $container = Container::getInstance();
        $settings  = $container->settings();

        if ( ! $settings->isAutomationEnabled() ) {
            return;
        }

        $trigger_statuses = $settings->triggerStatuses();

        if ( ! in_array( $to, $trigger_statuses, true ) ) {
            return;
        }

        $decision = $settings->invoiceDecision( $order );

        if ( ! $decision['allowed'] ) {
            // Każde pominięcie z powodem w logu — „czemu faktura się nie
            // wystawiła?" to najczęstsze pytanie do supportu.
            $container->logger()->log(
                'invoice_skipped',
                array(
                    'reason' => $decision['reason'],
                    'status' => $to,
                ),
                $order_id,
                null,
                null,
                'skipped',
                null,
                null,
                1,
                null,
                null
            );

            return;
        }

        /**
         * Rodzaj dokumentu wystawianego automatycznie dla tego zamówienia.
         *
         * Wtyczka bezpłatna zna jeden: fakturę VAT. Rozszerzenie może zwrócić
         * inny (paragon dla zamówienia bez NIP-u, proforma przed zapłatą) albo
         * pusty ciąg, żeby wstrzymać wystawienie na tym przejściu statusu.
         *
         * @param string   $document_kind Rodzaj dokumentu.
         * @param WC_Order $order         Zamówienie.
         * @param string   $trigger       Status, który uruchomił wystawienie.
         */
        $document_kind = (string) apply_filters( 'nestero_fakt_document_kind_for_order', 'vat', $order, $to );
        $document_kind = sanitize_key( $document_kind );

        if ( $document_kind === '' ) {
            return;
        }

        $container->createInvoiceForOrder()->enqueue( $order_id, false, $document_kind );
    }

    /**
     * Add the NIP field to billing fields on My Account address edit.
     *
     * @param array<string, mixed> $fields
     * @param string|null          $country
     * @return array<string, mixed>
     */
    public function addAccountNipField( array $fields, $country = null ): array
    {
        if ( ! (bool) Container::getInstance()->settings()->get( 'customers', 'add_nip_field', true ) ) {
            return $fields;
        }

        // W checkoucie pole dodają dedykowane ścieżki (klasyka/bloki).
        if ( function_exists( 'is_checkout' ) && is_checkout() ) {
            return $fields;
        }

        // Gdy pole jest zarejestrowane jako pole dodatkowe, WooCommerce samo
        // wstawia je do formularza adresu (`woocommerce_address_to_edit`).
        // Dokładanie własnego dawało dwa pola „NIP" obok siebie, zapisywane pod
        // różnymi kluczami — klient wypełniał jedno, checkout czytał drugie.
        if ( CheckoutBlocks::registersNipField() ) {
            return $fields;
        }

        $fields['billing_nip'] = array(
            'label'    => __( 'Tax number (NIP)', 'nestero-integration-for-fakturownia' ),
            'required' => false,
            'class'    => array( 'form-row-wide' ),
            'clear'    => true,
            'priority' => 35,
        );

        return $fields;
    }

    /**
     * Show and allow editing of the NIP in the admin order billing panel.
     *
     * @param array<string, mixed> $fields
     * @return array<string, mixed>
     */
    public function addAdminNipField( array $fields ): array
    {
        $fields['nip'] = array(
            'label'           => __( 'Tax number (NIP)', 'nestero-integration-for-fakturownia' ),
            'show'            => true,
            // WooCommerce zapisałoby pole przez samo `wc_clean()`. NIP wpisany na
            // karcie zamówienia ma wyglądać tak samo jak ten z checkoutu.
            'update_callback' => static function ( $key, $value, $order ): void {
                if ( $order instanceof WC_Order ) {
                    $order->update_meta_data( (string) $key, NipValidator::format( sanitize_text_field( (string) $value ) ) );
                }
            },
        );

        return $fields;
    }

    /**
     * Fires when an order reaches the Completed status.
     */
    public function onOrderCompleted( int $order_id ): void
    {
        $settings = Container::getInstance()->settings();

        if ( ! (bool) $settings->get( 'payments', 'mark_paid', true ) ) {
            return;
        }

        // Bez dokumentu nie ma czego oznaczać — a każde ukończone zamówienie
        // zostawiało w kolejce puste zadanie. Faktura wystawiana dopiero po tym
        // przejściu statusu sama zleca oznaczenie, gdy powstanie.
        if ( self::issuedSalesDocument( $order_id ) === null ) {
            return;
        }

        // Delay briefly so the invoice has a chance to be created first.
        Container::getInstance()->queue()->scheduleLater(
            'nestero_fakt_mark_paid',
            60,
            array( $order_id )
        );
    }

    /**
     * The order's sales document that exists in Fakturownia, if any.
     *
     * @return array<string, mixed>|null
     */
    private static function issuedSalesDocument( int $order_id ): ?array
    {
        $repository = Container::getInstance()->invoiceRepository();

        foreach ( CreateInvoiceForOrder::salesKinds() as $kind ) {
            $record = $repository->findByOrder( $order_id, $kind, 0 );

            if ( $record !== null && ! empty( $record['remote_id'] ) && in_array( (string) $record['state'], CreateInvoiceForOrder::ISSUED_STATES, true ) ) {
                return $record;
            }
        }

        return null;
    }

    /**
     * Leave a trace of a refund that nothing will correct.
     *
     * Bez Pro (albo przy wygasłej licencji) zwrot do zafakturowanego zamówienia
     * nie zostawiał nigdzie śladu — księgowa dowiadywała się o brakującej
     * korekcie przy uzgadnianiu miesiąca.
     *
     * @param mixed $order_id  Zamówienie.
     * @param mixed $refund_id Zwrot.
     */
    public function onOrderRefunded( $order_id, $refund_id ): void
    {
        $order_id  = (int) $order_id;
        $refund_id = (int) $refund_id;

        /**
         * Whether an extension issues correction invoices for refunds right now.
         *
         * @param bool $active Domyślnie false.
         */
        if ( (bool) apply_filters( 'nestero_fakt_corrections_active', false ) ) {
            return;
        }

        $document = self::issuedSalesDocument( $order_id );

        if ( $document === null ) {
            return;
        }

        $message = sprintf(
            /* translators: 1: refund ID, 2: document number */
            __( 'Refund #%1$d was recorded on an order with document %2$s. No correction is issued automatically — issue it in Fakturownia.', 'nestero-integration-for-fakturownia' ),
            $refund_id,
            (string) ( $document['document_number'] ?? '' )
        );

        Container::getInstance()->logger()->warning( 'refund_without_correction', array( 'refund_id' => $refund_id ), $order_id, (int) $document['id'], $message );

        $order = wc_get_order( $order_id );

        if ( $order instanceof WC_Order ) {
            $order->add_order_note( $message );
        }
    }

    /**
     * Flag an issued document when the order total no longer matches it.
     *
     * @param mixed $order_id Zamówienie.
     * @param mixed $order    Zamówienie (WooCommerce 8+ podaje obiekt).
     */
    public function onOrderUpdated( $order_id, $order = null ): void
    {
        $order_id = (int) $order_id;
        $order    = $order instanceof WC_Order ? $order : wc_get_order( $order_id );

        if ( ! $order instanceof WC_Order ) {
            return;
        }

        $record = Container::getInstance()->invoiceRepository()->findByOrder( $order_id, 'vat', 0 );

        if ( $record === null || empty( $record['remote_id'] ) || ! isset( $record['total_gross'] ) || ! in_array( (string) $record['state'], CreateInvoiceForOrder::ISSUED_STATES, true ) ) {
            return;
        }

        $tolerance = max( 0.01, (float) Container::getInstance()->settings()->get( 'vat', 'tolerance', '0.02' ) );
        $diff      = round( abs( (float) $order->get_total() - (float) $record['total_gross'] ), 2 );
        $current   = (string) ( $record['review_code'] ?? '' );

        if ( $diff <= $tolerance ) {
            // Zamówienie wróciło do kwoty z dokumentu — uwaga przestała być aktualna.
            if ( $current === 'order_changed' ) {
                Container::getInstance()->invoiceRepository()->update(
                    (int) $record['id'],
                    array(
                        'review_code' => null,
                        'review_note' => null,
                    )
                );
            }

            return;
        }

        if ( $current === 'order_changed' || $current === 'totals_mismatch' ) {
            return;
        }

        $note = sprintf(
            /* translators: 1: document number, 2: document total, 3: order total */
            __( 'The order was changed after invoice %1$s was issued: the invoice is for %2$s and the order now for %3$s. Issue a correction if the sale really changed.', 'nestero-integration-for-fakturownia' ),
            (string) ( $record['document_number'] ?? '' ),
            number_format_i18n( (float) $record['total_gross'], 2 ),
            number_format_i18n( (float) $order->get_total(), 2 )
        );

        Container::getInstance()->invoiceRepository()->update(
            (int) $record['id'],
            array(
                'review_code' => 'order_changed',
                'review_note' => sanitize_text_field( $note ),
            )
        );

        Container::getInstance()->logger()->warning( 'order_changed_after_invoice', array( 'diff' => $diff ), $order_id, (int) $record['id'], $note );
    }

    /**
     * Flag an issued document when its order is cancelled or failed.
     *
     * Wtyczka nie anuluje faktury sama: po doręczeniu klientowi, a tym bardziej
     * po KSeF, odwrotem jest korekta — decyzja księgowa, nie automatu.
     */
    public function onOrderVoided( int $order_id, string $from, string $to, WC_Order $order ): void
    {
        if ( ! in_array( $to, array( 'cancelled', 'failed' ), true ) ) {
            return;
        }

        $record = self::issuedSalesDocument( $order_id );

        if ( $record === null ) {
            return;
        }

        $note = sprintf(
            /* translators: 1: document number, 2: new order status */
            __( 'The order was marked "%2$s" after document %1$s was issued. The document was not changed — issue a correction (down to zero) if the sale did not happen.', 'nestero-integration-for-fakturownia' ),
            (string) ( $record['document_number'] ?? '' ),
            wc_get_order_status_name( $to )
        );

        Container::getInstance()->invoiceRepository()->update(
            (int) $record['id'],
            array(
                'review_code' => 'order_cancelled',
                'review_note' => sanitize_text_field( $note ),
            )
        );

        Container::getInstance()->logger()->warning( 'order_cancelled_after_invoice', array( 'status' => $to ), $order_id, (int) $record['id'], $note );
        $order->add_order_note( $note );
    }

    /**
     * Add custom actions to the order actions dropdown.
     *
     * @param array<string, string> $actions Existing actions.
     * @return array<string, string>
     */
    public function addOrderActions( array $actions ): array
    {
        $actions['nestero_fakt_create_invoice'] = __( 'Issue an invoice in Fakturownia', 'nestero-integration-for-fakturownia' );
        return $actions;
    }

    /**
     * Handle manual invoice creation from order actions.
     */
    public function onManualCreateInvoice( WC_Order $order ): void
    {
        Container::getInstance()->createInvoiceForOrder()->enqueue( $order->get_id(), true );
    }

    /**
     * Add NIP and invoice request fields to checkout (classic).
     *
     * @param array<string, mixed> $fields Checkout fields.
     * @return array<string, mixed>
     */
    public function addCheckoutFields( array $fields ): array
    {
        $settings = Container::getInstance()->settings();

        $automation_mode = $settings->automationMode();

        if ( $automation_mode === 'auto_when_requested' ) {
            $fields['billing']['fakturownia_invoice_requested'] = array(
                'label'       => __( 'I want a VAT invoice', 'nestero-integration-for-fakturownia' ),
                'placeholder' => '',
                'required'    => false,
                'class'       => array( 'form-row-wide' ),
                'clear'       => true,
                'priority'    => 28,
                'type'        => 'checkbox',
            );
        }

        if ( ! (bool) $settings->get( 'customers', 'add_nip_field', true ) ) {
            return $fields;
        }

        $fields['billing']['billing_nip'] = array(
            'label'       => __( 'Tax number (NIP)', 'nestero-integration-for-fakturownia' ),
            'placeholder' => _x( 'enter a tax number', 'placeholder', 'nestero-integration-for-fakturownia' ),
            'required'    => false,
            'class'       => array( 'form-row-wide' ),
            'clear'       => true,
            'priority'    => 35,
        );

        return $fields;
    }

    /**
     * Save NIP and "want invoice" checkbox from checkout.
     *
     * @param array<string, mixed> $posted_data
     */
    public function saveCheckoutFields( int $order_id, array $posted_data ): void
    {
        $order = wc_get_order( $order_id );

        if ( ! $order instanceof WC_Order ) {
            return;
        }

        if ( OrderFields::requestedInPostedData( $posted_data ) ) {
            $order->update_meta_data( OrderFields::REQUESTED_META, '1' );
        }

        if ( isset( $posted_data['billing_nip'] ) ) {
            $nip = NipValidator::format( sanitize_text_field( (string) $posted_data['billing_nip'] ) );

            if ( $nip !== '' ) {
                $order->update_meta_data( OrderFields::NIP_META, $nip );
            }

            // NIP wpisany w checkoucie zostawał tylko na zamówieniu, więc przy
            // kolejnym zakupie pole było znowu puste — `WC_Checkout::get_value()`
            // czyta profil klienta, nie historię zamówień.
            CustomerNip::persist( (int) $order->get_customer_id(), $nip );
        }

        $order->save();
    }

    /**
     * Normalize checkout data.
     *
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function normalizeCheckoutData( array $data ): array
    {
        if ( ! empty( $data['billing_nip'] ) ) {
            $data['billing_nip'] = NipValidator::format( sanitize_text_field( $data['billing_nip'] ) );
        }

        return $data;
    }

    /**
     * Validate checkout fields.
     */
    public function validateCheckout(): void
    {
        $settings = Container::getInstance()->settings();

        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce checkout nonce is verified by WC core.
        $nip = isset( $_POST['billing_nip'] ) ? sanitize_text_field( wp_unslash( $_POST['billing_nip'] ) ) : '';
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce checkout nonce is verified by WC core.
        $company = isset( $_POST['billing_company'] ) ? sanitize_text_field( wp_unslash( $_POST['billing_company'] ) ) : '';

        $verdict = B2bCheckoutRules::check(
            $nip,
            $company,
            (bool) $settings->get( 'customers', 'nip_required_b2b', false ),
            (bool) $settings->get( 'customers', 'validate_nip', true ),
            $settings->blocksNipOnInvalid()
        );

        if ( $verdict === null ) {
            return;
        }

        wc_add_notice(
            esc_html( B2bCheckoutRules::message( $verdict ) ),
            B2bCheckoutRules::blocks( $verdict ) ? 'error' : 'notice'
        );
    }
}

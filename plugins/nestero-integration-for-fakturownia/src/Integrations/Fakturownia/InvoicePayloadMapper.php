<?php

/**
 * Maps WooCommerce order data to Fakturownia invoice payload.
 *
 * @package Nestero\Fakturownia\Integrations\Fakturownia
 */

declare(strict_types=1);

namespace Nestero\Fakturownia\Integrations\Fakturownia;

use DateTimeImmutable;
use DateTimeZone;
use Nestero\Fakturownia\Domain\Validation\NipValidator;
use Nestero\Fakturownia\Infrastructure\Settings\SiteIdentity;
use Nestero\Fakturownia\Integrations\WooCommerce\OrderFields;
use WC_Order;
use WC_Order_Item_Fee;
use WC_Order_Item_Product;
use WC_Order_Item_Shipping;
use WC_Product;

/**
 * Builds the invoice payload for a WooCommerce order.
 */
final class InvoicePayloadMapper
{
    /**
     * Values of `np_tax_kind` Fakturownia documents for KSeF.
     */
    public const NP_TAX_KINDS = array( 'export_service', 'export_service_eu' );

    /**
     * Choices for lines WooCommerce charged no VAT on (`vat.untaxed_code`).
     */
    public const UNTAXED_CHOICES = array( 'auto', '0', 'zw', 'np' );

    /**
     * Placeholder rate of a line without VAT, resolved once all positions are known.
     */
    private const UNTAXED = '__untaxed';

    /**
     * Rate tolerance when matching the tax on a line against a VAT rate.
     *
     * Podatek pozycji bywa zaokrąglony do grosza. Grosz plus margines na zapis
     * dziesiętny to dokładnie tyle, ile zaokrąglenie może przesunąć kwotę.
     */
    private const TAX_AMOUNT_TOLERANCE = 0.0101;

    /**
     * Gross sum of the negative fees of the order being mapped, spread over the products afterwards.
     */
    private float $negativeFeesGross = 0.0;

    /**
     * @param array<string, mixed> $settings
     * @param string               $site_id  Identyfikator instalacji w `oid`; pusty = bieżący.
     */
    public function __construct(
        private readonly array $settings,
        private readonly string $site_id = ''
    ) {
    }

    /**
     * External order identifier of the sales document for an order.
     */
    public function oid( WC_Order $order ): string
    {
        return OrderOid::build( (string) $order->get_order_number(), $this->site_id !== '' ? $this->site_id : SiteIdentity::id() );
    }

    /**
     * Build the full invoice payload.
     *
     * @return array<string, mixed>
     */
    public function map( WC_Order $order ): array
    {
        $is_b2b     = $this->isB2b( $order );
        $issue_date = new DateTimeImmutable( 'now', new DateTimeZone( wp_timezone_string() ) );
        $sell_date  = $this->resolveSellDate( $order, $issue_date );

        $this->negativeFeesGross = 0.0;

        $products = $this->mapProducts( $order );
        $fees     = $this->mapFees( $order );
        $products = $this->spreadNegativeFees( $products );

        $payload = array(
            'kind'               => 'vat',
            'oid'                => $this->oid( $order ),
            'oid_unique'         => 'yes',
            'issue_date'         => $issue_date->format( 'Y-m-d' ),
            'sell_date'          => $sell_date->format( 'Y-m-d' ),
            'place'              => sanitize_text_field( $this->settings['invoices']['place'] ?? '' ),
            'payment_type'       => $this->mapPaymentMethod( $order ),
            'payment_to_kind'    => (int) ( $this->settings['invoices']['payment_days'] ?? 7 ),
            'currency'           => $order->get_currency(),
            'lang'               => sanitize_text_field( $this->settings['invoices']['language'] ?? 'pl' ),
            'description_footer' => sanitize_textarea_field( $this->settings['invoices']['description_footer'] ?? '' ),
            'positions'          => $this->resolveUntaxed( array_merge( $products, $fees, $this->mapShipping( $order ) ), count( $products ) ),
        );

        $this->applyPayment( $payload, $order );

        // Rabat na pozycjach podajemy kwotowo — procent nie odtworzyłby wiernie
        // rabatów koszykowych rozdzielonych przez WooCommerce na pozycje.
        // `show_discount` jest wymagane: bez tej flagi Fakturownia przyjmuje
        // dokument, ale wycina z niego rabat bez żadnego błędu.
        foreach ( $payload['positions'] as $position ) {
            if ( isset( $position['discount'] ) ) {
                $payload['discount_kind'] = 'amount';
                $payload['show_discount'] = true;
                break;
            }
        }

        // Podstawa zwolnienia („zw") i podstawa „np" trafiają na dokument tylko
        // wtedy, gdy faktycznie jest taka pozycja — inaczej zaśmiecałyby zwykłe
        // faktury. Pola dokumentu `exempt_tax_kind` / `np_tax_kind` czyta KSeF
        // (bez nich odrzuca fakturę); konto testowe je zapisuje, choć domyślna
        // odpowiedź API ich nie pokazuje. Fakturownia sama drukuje
        // `exempt_tax_kind` w uwagach — kopia w `description` dawała na
        // wydruku tę samą podstawę dwa razy.
        $taxes = array_map( static fn( $position ): string => (string) ( $position['tax'] ?? '' ), $payload['positions'] );
        $basis = $this->exemptLegalBasis();

        if ( $basis !== '' && in_array( 'zw', $taxes, true ) ) {
            $payload['exempt_tax_kind'] = $basis;
        }

        $np_kind = $this->notSubjectKind();

        if ( $np_kind !== '' && in_array( 'np', $taxes, true ) ) {
            $payload['np_tax_kind'] = $np_kind;
        }

        // Dodatkowa kolumna jest po stronie Fakturowni domyślnie wyłączona, więc
        // bez tej flagi wartość zapisywała się w dokumencie, ale nie pojawiała
        // na wydruku. Nagłówek nazywa to, co w kolumnie faktycznie stoi —
        // przy jednych pozycjach będzie to PKWiU, przy innych kod produktu.
        $has_pkwiu = false;
        $has_code  = false;

        foreach ( $payload['positions'] as $position ) {
            if ( ! isset( $position['additional_info'] ) ) {
                continue;
            }

            if ( isset( $position['code'] ) && $position['additional_info'] === $position['code'] ) {
                $has_code = true;
            } else {
                $has_pkwiu = true;
            }
        }

        if ( $has_pkwiu || $has_code ) {
            $payload['additional_info'] = true;

            if ( $has_pkwiu && $has_code ) {
                $payload['additional_info_desc'] = __( 'PKWiU / code', 'nestero-integration-for-fakturownia' );
            } elseif ( $has_pkwiu ) {
                $payload['additional_info_desc'] = __( 'PKWiU', 'nestero-integration-for-fakturownia' );
            } else {
                $payload['additional_info_desc'] = __( 'Code', 'nestero-integration-for-fakturownia' );
            }
        }

        if ( ! empty( $this->settings['connection']['department_id'] ) ) {
            $payload['department_id'] = (int) $this->settings['connection']['department_id'];
        }

        // Notatka wewnętrzna wiążąca dokument z zamówieniem — księgowa widzi
        // w Fakturowni, skąd wzięła się faktura (domyślnie włączona).
        if ( (bool) ( $this->settings['invoices']['internal_note'] ?? true ) ) {
            $payload['internal_note'] = sanitize_text_field(
                sprintf(
                    /* translators: %s = WooCommerce order number */
                    __( 'WooCommerce order #%s', 'nestero-integration-for-fakturownia' ),
                    (string) $order->get_order_number()
                )
            );
        }

        // Uwagi klienta z checkoutu na dokumencie (domyślnie wyłączone —
        // bywają tam prośby kurierskie, nie treści księgowe). Limit KSeF: 256.
        if ( (bool) ( $this->settings['invoices']['customer_note'] ?? false ) ) {
            $note = trim( (string) $order->get_customer_note() );

            if ( $note !== '' ) {
                $payload['buyer_note'] = sanitize_textarea_field( mb_substr( $note, 0, 256 ) );
            }
        }

        // Sklepy z cenami brutto: pozycje idą w brutto (`price_gross` +
        // `total_price_gross`) i to one wymuszają liczenie netto wstecz.
        //
        // NIE wysyłamy pola `calculating_strategy` — mimo że opisuje je
        // dokumentacja, API odpowiada na nie błędem 500 („Something went
        // wrong...") zarówno w wariancie tekstowym, jak i obiektowym; dokument
        // bywa przy tym tworzony, a odpowiedź i tak jest błędem. Zgodność sum
        // pilnuje weryfikacja total po utworzeniu (CreateInvoiceForOrder).
        // Kto potrzebuje tego pola, doda je filtrem `nestero_fakt_invoice_payload`.

        if ( $order->get_currency() !== 'PLN' ) {
            $payload['exchange_kind']     = 'nbp';
            $payload['exchange_currency'] = 'PLN';
        }

        $payload = array_merge( $payload, $this->mapSeller(), $this->mapBuyer( $order, $is_b2b ) );

        return $payload;
    }

    /**
     * Resolve the sale date (FR mapping: data zamówienia albo data płatności).
     */
    private function resolveSellDate( WC_Order $order, DateTimeImmutable $fallback ): DateTimeImmutable
    {
        $source = ( $this->settings['invoices']['sell_date_source'] ?? 'order_date' ) === 'paid_date'
            ? 'paid_date'
            : 'order_date';

        $date = $source === 'paid_date'
            ? ( $order->get_date_paid() ?? $order->get_date_created() )
            : $order->get_date_created();

        if ( $date === null ) {
            return $fallback;
        }

        // Daty liczymy w strefie sklepu — inaczej zamówienie z 23:59 trafiałoby
        // na fakturę z następnego dnia (a bywa, że i z następnego miesiąca).
        return ( new DateTimeImmutable( '@' . $date->getTimestamp() ) )
            ->setTimezone( new DateTimeZone( wp_timezone_string() ) );
    }

    /**
     * Map seller data from plugin settings.
     *
     * Fakturownia bierze sprzedawcę z konta lub departamentu, ale gdy nie da się
     * go rozstrzygnąć, odrzuca dokument błędem „seller_name: nie może być puste".
     * Wysyłamy wyłącznie pola faktycznie uzupełnione — pusty ciąg nadpisałby
     * poprawne dane z konta.
     *
     * @return array<string, mixed>
     */
    private function mapSeller(): array
    {
        $map = array(
            'seller_name'      => 'seller_name',
            'seller_tax_no'    => 'seller_tax_no',
            'seller_street'    => 'seller_street',
            'seller_post_code' => 'seller_post_code',
            'seller_city'      => 'seller_city',
        );

        $seller = array();

        foreach ( $map as $payload_key => $settings_key ) {
            $value = trim( (string) ( $this->settings['invoices'][ $settings_key ] ?? '' ) );

            if ( $value !== '' ) {
                $seller[ $payload_key ] = sanitize_text_field( $value );
            }
        }

        return $seller;
    }

    /**
     * Determine if order is B2B.
     */
    private function isB2b( WC_Order $order ): bool
    {
        return OrderFields::isBusiness( $order, (bool) ( $this->settings['customers']['company_name_means_b2b'] ?? false ) );
    }

    /**
     * Record the payment on the document when the order is already paid.
     *
     * Faktura za zamówienie opłacone kartą czy BLIK-iem szła jako „do zapłaty
     * w 7 dni", a „opłacona" robiła się dopiero po „Zrealizowane" — z datą
     * zmiany statusu zamiast daty płatności. Raport należności w Fakturowni
     * pokazywał więc długi, których nie było.
     *
     * @param array<string, mixed> $payload
     */
    private function applyPayment( array &$payload, WC_Order $order ): void
    {
        if ( ! (bool) ( $this->settings['payments']['mark_paid_on_issue'] ?? true ) ) {
            return;
        }

        $paid_at = $order->get_date_paid();

        if ( $paid_at === null ) {
            return;
        }

        /**
         * Metody płatności, przy których zamówienie „W realizacji" nie jest opłacone.
         *
         * @param array<int, string> $methods Domyślnie `cod`.
         */
        $unpaid_methods = array_map( 'strval', (array) apply_filters( 'nestero_fakt_unpaid_on_processing_methods', array( 'cod' ) ) );

        if ( in_array( (string) $order->get_payment_method(), $unpaid_methods, true ) ) {
            return;
        }

        $date = ( new DateTimeImmutable( '@' . $paid_at->getTimestamp() ) )
            ->setTimezone( new DateTimeZone( wp_timezone_string() ) )
            ->format( 'Y-m-d' );

        $payload['status']          = 'paid';
        $payload['paid']            = number_format( (float) $order->get_total(), 2, '.', '' );
        $payload['paid_date']       = $date;
        $payload['payment_to_kind'] = 'other_date';
        $payload['payment_to']      = $date;
    }

    /**
     * Return configured price kind.
     */
    private function priceKind(): string
    {
        $kind = $this->settings['vat']['price_kind'] ?? 'gross';

        return in_array( $kind, array( 'gross', 'net' ), true ) ? $kind : 'gross';
    }

    /**
     * Whether net pricing should be used.
     */
    private function isNetPricing(): bool
    {
        return $this->priceKind() === 'net';
    }

    /**
     * Map buyer data.
     *
     * @return array<string, mixed>
     */
    public function mapBuyer( WC_Order $order, bool $is_b2b ): array
    {
        $buyer = array(
            'buyer_name'      => $this->buyerName( $order ),
            'buyer_country'   => $order->get_billing_country() !== '' ? $order->get_billing_country() : 'PL',
            'buyer_city'      => sanitize_text_field( $order->get_billing_city() ),
            'buyer_street'    => sanitize_text_field( $this->formatStreet( $order ) ),
            'buyer_post_code' => sanitize_text_field( $order->get_billing_postcode() ),
            'buyer_email'     => sanitize_email( $order->get_billing_email() ),
            'buyer_phone'     => sanitize_text_field( $order->get_billing_phone() ),
        );

        if ( $is_b2b ) {
            // `buyer_company` to w API flaga („czy klient jest firmą"), nie nazwa.
            // Po niej Fakturownia kwalifikuje dokument do KSeF i pilnuje, żeby
            // korekta nie zmieniła nabywcy — nazwa firmy jedzie w `buyer_name`.
            $buyer['buyer_company'] = '1';

            [ $tax_no, $tax_no_kind ] = NipValidator::forBuyer( OrderFields::nip( $order ), (string) $buyer['buyer_country'] );

            if ( $tax_no !== '' ) {
                $buyer['buyer_tax_no'] = sanitize_text_field( $tax_no );

                if ( $tax_no_kind !== '' ) {
                    $buyer['buyer_tax_no_kind'] = $tax_no_kind;
                }
            } else {
                $buyer['buyer_tax_no_kind'] = 'empty';
            }
        } else {
            // Imię i nazwisko Fakturownia składa w `buyer_name`, nadpisując
            // wysłaną nazwę (konto testowe, 2026-10-18). Klient bez NIP-u,
            // który wpisał firmę, dostaje ją na fakturze — więc bez tych pól.
            if ( OrderFields::company( $order ) === '' ) {
                $buyer['buyer_first_name'] = sanitize_text_field( $order->get_billing_first_name() );
                $buyer['buyer_last_name']  = sanitize_text_field( $order->get_billing_last_name() );
            }

            $buyer['buyer_company']     = '0';
            $buyer['buyer_tax_no_kind'] = 'empty';
        }

        return $buyer;
    }

    /**
     * Build buyer display name.
     *
     * Wpisana nazwa firmy idzie na fakturę zawsze — także bez NIP-u. O tym, czy
     * dokument jest firmowy (KSeF, `buyer_company`), decyduje NIP, nie nazwa.
     */
    private function buyerName( WC_Order $order ): string
    {
        $company = OrderFields::company( $order );

        if ( $company !== '' ) {
            return $company;
        }

        return sanitize_text_field( trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() ) );
    }

    /**
     * Format street address.
     */
    private function formatStreet( WC_Order $order ): string
    {
        $parts = array_filter(
            array(
				$order->get_billing_address_1(),
				$order->get_billing_address_2(),
            )
        );

        return implode( ', ', $parts );
    }

    /**
     * Map order products to positions.
     *
     * @return array<int, array<string, mixed>>
     */
    private function mapProducts( WC_Order $order ): array
    {
        $positions = array();
        $items     = $order->get_items();

        foreach ( $items as $item ) {
            if ( ! $item instanceof WC_Order_Item_Product ) {
                continue;
            }

            $product       = $item->get_product();
            $name          = $item->get_name();
            $sku           = $product instanceof WC_Product ? $product->get_sku() : '';
            $quantity_unit = $product instanceof WC_Product ? $this->productMeta( $product, '_nestero_fakt_quantity_unit', 'szt' ) : 'szt';
            $pkwiu         = $product instanceof WC_Product ? $this->productMeta( $product, '_nestero_fakt_pkwiu' ) : '';
            $gtu_code      = $product instanceof WC_Product ? $this->productMeta( $product, '_nestero_fakt_gtu_code' ) : '';
            $quantity      = (float) $item->get_quantity();

            if ( $quantity <= 0 ) {
                continue;
            }

            // WooCommerce trzyma dwie kwoty: subtotal to cena katalogowa, total to
            // kwota po rabatach (kupony, promocje, rabaty wtyczek). Wysyłanie samego
            // total dawało poprawną sumę, ale rabat znikał z faktury — klient widział
            // obniżoną cenę jednostkową bez śladu po promocji.
            $subtotal_net   = (float) $item->get_subtotal();
            $subtotal_tax   = (float) $item->get_subtotal_tax();
            $subtotal_gross = $subtotal_net + $subtotal_tax;
            $total_net      = (float) $item->get_total();
            $total_tax      = (float) $item->get_total_tax();
            $total_gross    = $total_net + $total_tax;
            $tax_rate       = $this->resolveTaxRate( $item, $subtotal_net, $subtotal_tax );

            $position = array(
                'name'          => sanitize_text_field( $name ),
                'quantity'      => $quantity,
                'quantity_unit' => sanitize_text_field( $quantity_unit ),
                'tax'           => $tax_rate,
            );

            // `code` to SKU. Brak SKU zostawiamy pusty — wstawianie tam ID
            // produktu dawało na fakturze przypadkowy numer udający symbol.
            //
            // `code` trafia do bazy Fakturowni, ale NIE na wydruk. Dodatkową
            // kolumnę na dokumencie wypełnia `additional_info` pozycji.
            if ( $sku !== '' ) {
                $position['code'] = sanitize_text_field( $sku );
            }

            // W Fakturowni PKWiU I kod produktu dzielą to samo pole:
            // `additional_info` (potwierdzone na kartotece — symbol wpisany
            // ręcznie w pole „PKWiU" wraca z API właśnie pod tym kluczem;
            // osobnego atrybutu `pkwiu` model nie ma, choć przyjmuje go bez
            // błędu i wyrzuca). Jedna kolumna, więc PKWiU ma pierwszeństwo —
            // jest wymagane przepisami, kod produktu bywa wygodą.
            if ( $this->showsProductCode() ) {
                if ( $pkwiu !== '' ) {
                    $position['additional_info'] = sanitize_text_field( $pkwiu );
                } elseif ( $sku !== '' ) {
                    $position['additional_info'] = sanitize_text_field( $sku );
                }
            }

            if ( $gtu_code !== '' ) {
                $position['gtu_code'] = sanitize_text_field( $gtu_code );
            }

            // `total_price_gross` jest wymagane zawsze, także przy cenach netto
            // (konto testowe: bez niego API odrzuca KAŻDĄ pozycję 422
            // „total_price_gross: pole nie może być puste").
            if ( $this->isNetPricing() ) {
                // Ceny netto: kwoty PO rabacie, bez pola `discount`. `discount` API
                // odejmuje od brutto i liczy netto pozycji jako netto − round(rabat
                // / (1 + stawka)) — rozjazd z WooCommerce o grosz (konto testowe,
                // 0,99 × 7 z kuponem 12,5%: 6,08 zamiast 6,07). Netto i brutto
                // podane wprost zostają co do grosza; rabat jest wtedy zawarty
                // w cenie netto, co art. 106e ust. 1 pkt 10 ustawy o VAT dopuszcza.
                $discount                      = 0.0;
                $position['price_net']         = round( $total_net / $quantity, 2 );
                $position['total_price_net']   = round( $total_net, 2 );
                $position['total_price_gross'] = round( round( $total_net, 2 ) + round( $total_tax, 2 ), 2 );
            } else {
                // Ceny brutto: Fakturownia sama odejmuje rabat od sumy pozycji, więc
                // `total_price_gross` musi być kwotą KATALOGOWĄ (przed rabatem).
                // Wysyłanie tam kwoty po rabacie kończyło się tym, że API kasowało
                // pole `discount` i cofało cenę jednostkową do wartości po obniżce —
                // rabat znikał z faktury, choć suma dokumentu się zgadzała.
                $discount                      = round( $subtotal_gross - $total_gross, 2 );
                $position['price_gross']       = round( $subtotal_gross / $quantity, 2 );
                $position['total_price_gross'] = round( $discount > 0 ? $subtotal_gross : $total_gross, 2 );
            }

            if ( $discount > 0 ) {
                $position['discount'] = $discount;
            }

            $positions[] = $this->applyExemptTaxKind( $position );
        }

        return $positions;
    }

    /**
     * Add exempt tax kind when position uses "zw" rate.
     *
     * @param array<string, mixed> $position
     * @return array<string, mixed>
     */
    private function applyExemptTaxKind( array $position ): array
    {
        // Pole `exempt_tax_kind` w pozycji jest przez API odrzucane błędem
        // „Nieprawidłowy atrybut" (HTTP 422) — czyli KAŻDA faktura z pozycją
        // zwolnioną kończyła się niepowodzeniem. Podstawa zwolnienia (art. 106e
        // ust. 1 pkt 19 ustawy o VAT) idzie na poziomie dokumentu — patrz map().
        return $position;
    }

    /**
     * Legal basis for the VAT exemption, printed on the document.
     */
    private function exemptLegalBasis(): string
    {
        $basis = sanitize_text_field( (string) ( $this->settings['vat']['exempt_tax_kind'] ?? '' ) );

        // Stara wartość była enumem Fakturowni („goods"/„services"), nie tekstem
        // dla klienta — nie ma sensu drukować jej na fakturze.
        if ( in_array( strtolower( $basis ), array( '', 'goods', 'services' ), true ) ) {
            return '';
        }

        return $basis;
    }

    /**
     * Basis for the "np" (not subject to VAT) rate, as Fakturownia names it.
     */
    private function notSubjectKind(): string
    {
        $kind = (string) ( $this->settings['vat']['np_tax_kind'] ?? '' );

        return in_array( $kind, self::NP_TAX_KINDS, true ) ? $kind : '';
    }

    /**
     * Read product meta with parent fallback for variations.
     *
     * @param string $fallback Default value when meta is empty.
     */
    private function productMeta( WC_Product $product, string $key, string $fallback = '' ): string
    {
        $value = (string) $product->get_meta( $key, true );

        if ( $value !== '' ) {
            return $value;
        }

        if ( $product->is_type( 'variation' ) ) {
            $parent_id = (int) $product->get_parent_id();

            if ( $parent_id > 0 ) {
                $value = (string) get_post_meta( $parent_id, $key, true );
            }
        }

        return $value !== '' ? $value : $fallback;
    }

    /**
     * Whether the product code column should appear on the printout.
     *
     * Sklepy z długimi kodami wewnętrznymi bywają wolą czysty wydruk — filtr
     * pozwala wyłączyć kolumnę bez rezygnacji z zapisu SKU w Fakturowni.
     */
    private function showsProductCode(): bool
    {
        return (bool) apply_filters( 'nestero_fakt_show_product_code', true );
    }

    /**
     * Unit of measure for service positions (shipping, fees).

     * „szt." opisuje towar. Wysyłka i opłaty dodatkowe to usługi, a ustawa o VAT
     * (art. 106e ust. 1 pkt 8) mówi w ich przypadku o zakresie usługi, nie o
     * liczbie sztuk. Filtr zostawia furtkę księgowym, którzy wolą jedną
     * jednostkę na całym dokumencie.
     */
    private function serviceUnit(): string
    {
        $unit = apply_filters( 'nestero_fakt_service_quantity_unit', 'usł.' );

        return sanitize_text_field( (string) $unit );
    }

    /**
     * Map order fees to positions.
     *
     * Opłaty dodatkowe (pakowanie, płatność za pobraniem) i ujemne opłaty, którymi
     * część wtyczek realizuje rabat koszykowy, były dotąd pomijane — suma faktury
     * nie zgadzała się wtedy z kwotą zamówienia.
     *
     * @return array<int, array<string, mixed>>
     */
    private function mapFees( WC_Order $order ): array
    {
        $positions = array();

        foreach ( $order->get_items( 'fee' ) as $item ) {
            if ( ! $item instanceof WC_Order_Item_Fee ) {
                continue;
            }

            $total_net   = (float) $item->get_total();
            $total_tax   = (float) $item->get_total_tax();
            $total_gross = $total_net + $total_tax;

            if ( abs( $total_gross ) < 0.01 ) {
                continue;
            }

            // Ujemna opłata to rabat dołożony przez inną wtyczkę. Pozycja z ujemną
            // ceną nie przechodzi walidacji dokumentu, więc trafia do rabatu
            // pozycji towarowych — suma dokumentu zostaje taka jak zamówienia.
            if ( $total_gross < 0 ) {
                $this->negativeFeesGross += $total_gross;

                continue;
            }

            $name = trim( (string) $item->get_name() );

            $position = array(
                'name'          => sanitize_text_field( $name !== '' ? $name : __( 'Additional fee', 'nestero-integration-for-fakturownia' ) ),
                'quantity'      => 1,
                'quantity_unit' => $this->serviceUnit(),
                'tax'           => $this->resolveFeeTaxRate( $item, $total_net, $total_tax ),
            );

            // Brutto zawsze — API go wymaga, także przy cenach netto.
            $position['total_price_gross'] = round( round( $total_net, 2 ) + round( $total_tax, 2 ), 2 );

            if ( $this->isNetPricing() ) {
                $position['price_net']       = round( $total_net, 2 );
                $position['total_price_net'] = round( $total_net, 2 );
            } else {
                $position['price_gross'] = round( $total_gross, 2 );
            }

            $positions[] = $this->applyExemptTaxKind( $position );
        }

        return $positions;
    }

    /**
     * Resolve tax rate for a fee item.
     */
    private function resolveFeeTaxRate( WC_Order_Item_Fee $item, float $net, float $tax ): string
    {
        if ( $this->isUntaxed( $item, 'total', (string) $item->get_tax_class(), $net, $tax ) ) {
            return self::UNTAXED;
        }

        return $this->mapTaxRate(
            $this->rateFromAmounts( $net, $tax, $this->ratePercentFromItem( $item, 'total' ), (string) $item->get_name() ),
            $this->appliedTaxClass( $item ),
            $net
        );
    }

    /**
     * Whether WooCommerce charged no VAT at all on a line.
     *
     * Zero podatku, żadna naliczona stawka i klasa standardowa (albo `inherit`
     * dostawy): opłata lub dostawa „bez podatku", produkt ze statusem podatku
     * „brak" albo sklep z wyłączonymi podatkami. Wcześniej szło to jako „0%",
     * czyli zgadywanie — 0%, zwolnienie i „nie podlega" to różne tytuły.
     * Klasa z własnym mapowaniem (np. „zwolnione → zw") rozstrzyga sama.
     */
    private function isUntaxed( WC_Order_Item_Product|WC_Order_Item_Shipping|WC_Order_Item_Fee $item, string $key, string $tax_class, float $net, float $tax ): bool
    {
        if ( abs( $tax ) >= 0.005 || abs( $net ) < 0.005 || ! in_array( sanitize_key( $tax_class ), array( '', 'inherit' ), true ) ) {
            return false;
        }

        $taxes = $item->get_taxes();

        return ! isset( $taxes[ $key ] ) || ! is_array( $taxes[ $key ] ) || count( $taxes[ $key ] ) === 0;
    }

    /**
     * Give lines without VAT their code once the whole order is mapped.
     *
     * Ustawienie „Pozycje bez VAT": 0, zw albo np — albo automatycznie. Automat
     * daje dostawie i opłatom kod towarów zamówienia, gdy wszystkie mają jedną
     * stawkę zerową (świadczenie pomocnicze dzieli los świadczenia głównego,
     * art. 29a ust. 6 pkt 2 ustawy o VAT). W każdym innym wypadku dokument
     * czeka na decyzję zamiast zgadywać.
     *
     * @param array<int, array<string, mixed>> $positions
     * @return array<int, array<string, mixed>>
     * @throws MappingException Gdy kodu nie da się ustalić.
     */
    private function resolveUntaxed( array $positions, int $product_count ): array
    {
        $untaxed = array_keys( array_filter( $positions, static fn( $position ): bool => ( $position['tax'] ?? '' ) === self::UNTAXED ) );

        if ( count( $untaxed ) === 0 ) {
            return $positions;
        }

        $code = $this->untaxedChoice();

        if ( $code === 'auto' ) {
            $main = array_values(
                array_unique(
                    array_diff(
                        array_map( static fn( $position ): string => (string) ( $position['tax'] ?? '' ), array_slice( $positions, 0, $product_count ) ),
                        array( self::UNTAXED )
                    )
                )
            );

            if ( count( $main ) !== 1 || ! in_array( $main[0], array( '0', 'zw', 'np', 'oo' ), true ) ) {
                throw new MappingException(
                    esc_html(
                        count( $main ) === 0
                            ? __( 'WooCommerce charged no VAT on this order (taxes may be switched off), and the plugin cannot tell whether that means 0%, exempt (zw) or not subject to VAT (np). Choose it under "Items without VAT" in Settings → Taxes and seller.', 'nestero-integration-for-fakturownia' )
                            : sprintf(
                                /* translators: %s = order line name, e.g. shipping method */
                                __( 'WooCommerce charged no VAT on "%s", while the products of the order are taxed differently. Set a tax for it in WooCommerce, or choose under "Items without VAT" in Settings → Taxes and seller how such lines appear on invoices.', 'nestero-integration-for-fakturownia' ),
                                (string) ( $positions[ $untaxed[0] ]['name'] ?? '' )
                            )
                    )
                );
            }

            $code = $main[0];
        }

        foreach ( $untaxed as $index ) {
            $positions[ $index ]['tax'] = $code;
        }

        return $positions;
    }

    /**
     * Configured code for lines without VAT, or `auto`.
     */
    private function untaxedChoice(): string
    {
        $choice = (string) ( $this->settings['vat']['untaxed_code'] ?? 'auto' );

        return in_array( $choice, self::UNTAXED_CHOICES, true ) ? $choice : 'auto';
    }

    /**
     * Tax class of the rate WooCommerce actually applied to a shipping or fee line.
     *
     * Dostawa przy ustawieniu „stawka wg produktów w koszyku" ma klasę
     * `inherit` — prawdziwą klasę (np. „zwolnione") niesie tylko ID stawki
     * w `taxes`. Bez tego koszyk z samymi towarami „zw" i dostawą stawał na
     * błędzie „klasa inherit ma 0%" (konto testowe, scenariusz V03).
     */
    private function appliedTaxClass( WC_Order_Item_Shipping|WC_Order_Item_Fee $item ): string
    {
        $class    = (string) $item->get_tax_class();
        $taxes    = $item->get_taxes();
        $rate_ids = isset( $taxes['total'] ) && is_array( $taxes['total'] ) ? array_keys( $taxes['total'] ) : array();

        if ( count( $rate_ids ) === 1 && class_exists( 'WC_Tax' ) ) {
            $rate = \WC_Tax::_get_tax_rate( (int) $rate_ids[0] );

            if ( is_array( $rate ) && isset( $rate['tax_rate_class'] ) ) {
                return (string) $rate['tax_rate_class'];
            }
        }

        return $class === 'inherit' ? '' : $class;
    }

    /**
     * Rate of the tax WooCommerce applied to the item, when it applied exactly one.
     *
     * Dzielenie podatku przez kwotę zaokrągla: pozycja za 0,10 zł z podatkiem
     * 0,02 zł wygląda na 20%, a taka stawka nie ma mapowania i blokuje dokument.
     * WooCommerce pamięta, którą stawkę naliczył — pytamy o nią, a arytmetyka
     * zostaje na wypadek pozycji bez zapisanych stawek (import, ręczna edycja).
     *
     * @param string $key `subtotal` (produkt) albo `total` (dostawa, opłata).
     */
    private function ratePercentFromItem( WC_Order_Item_Product|WC_Order_Item_Shipping|WC_Order_Item_Fee $item, string $key ): ?float
    {
        $taxes    = $item->get_taxes();
        $rate_ids = isset( $taxes[ $key ] ) && is_array( $taxes[ $key ] ) ? array_keys( $taxes[ $key ] ) : array();

        if ( count( $rate_ids ) !== 1 || ! class_exists( 'WC_Tax' ) ) {
            return null;
        }

        $percent = (float) \WC_Tax::get_rate_percent_value( (int) $rate_ids[0] );

        // Zero oznacza też stawkę usuniętą z konfiguracji — wtedy liczymy z kwot.
        return $percent > 0.0 ? round( $percent, 4 ) : null;
    }

    /**
     * VAT rate the order was actually charged at.
     *
     * Procent bierzemy ze stawki zapisanej przy pozycji, ale tylko wtedy, gdy
     * kwoty zamówienia się z nim zgadzają. Stawka to bowiem wpis w konfiguracji
     * WooCommerce — zmieniony po złożeniu zamówienia (poprawka 23 → 8) dawał
     * fakturę z nową stawką przy kwotach policzonych według starej.
     *
     * @param float|null $configured Procent zapisanej stawki, gdy jest dokładnie jedna.
     * @throws MappingException Gdy kwoty nie pasują do żadnej znanej stawki.
     */
    private function rateFromAmounts( float $net, float $tax, ?float $configured, string $item_name ): float
    {
        // Pozycja bez kwoty nie niesie podatku, więc nic nie podważa zapisu.
        if ( abs( $net ) < 0.005 ) {
            return $configured ?? 0.0;
        }

        if ( $configured !== null && self::amountsMatchRate( $net, $tax, $configured ) ) {
            return $configured;
        }

        foreach ( $this->knownRates( $configured ) as $candidate ) {
            if ( self::amountsMatchRate( $net, $tax, $candidate ) ) {
                return $candidate;
            }
        }

        // Pozycja bez zapisanej stawki (import, ręczna edycja): procent wprost
        // z kwot. Brak mapowania dla niego zatrzyma dokument niżej, w mapowaniu.
        if ( $configured === null ) {
            return round( $tax / $net * 100, 2 );
        }

        throw new MappingException(
            esc_html(
                sprintf(
                    /* translators: 1: item name, 2: VAT rate computed from the order amounts */
                    __( 'The VAT charged on "%1$s" (%2$s%%) matches no configured VAT rate — the tax settings were probably changed after the order was placed. Check the order taxes, or map this rate in Settings → Taxes and seller.', 'nestero-integration-for-fakturownia' ),
                    $item_name,
                    self::formatRate( round( $tax / $net * 100, 2 ) )
                )
            )
        );
    }

    /**
     * Whether the tax on a line is what the rate gives for its net amount.
     */
    private static function amountsMatchRate( float $net, float $tax, float $rate ): bool
    {
        return abs( $tax - $net * $rate / 100 ) <= self::TAX_AMOUNT_TOLERANCE;
    }

    /**
     * Rates worth trying when the configured one does not match the amounts.
     *
     * @return array<int, float>
     */
    private function knownRates( ?float $configured ): array
    {
        $rates   = array( 23.0, 8.0, 5.0, 0.0 );
        $mapping = $this->settings['vat']['rate_mapping'] ?? array();

        foreach ( is_array( $mapping ) ? $mapping : array() as $key => $code ) {
            foreach ( array( (string) $key, (string) $code ) as $value ) {
                if ( is_numeric( $value ) ) {
                    $rates[] = (float) $value;
                }
            }
        }

        $rates = array_values( array_unique( array_map( static fn ( float $rate ): string => (string) round( $rate, 4 ), $rates ) ) );
        $rates = array_map( 'floatval', $rates );

        // Najpierw stawki dodatnie od największej: przy groszowych kwotach kilka
        // stawek mieści się w tolerancji, a zero pasuje do wszystkiego, co małe.
        usort( $rates, static fn ( float $a, float $b ): int => $b <=> $a );

        return array_values( array_filter( $rates, static fn ( float $rate ): bool => $configured === null || abs( $rate - $configured ) > 0.0001 ) );
    }

    /**
     * Rate written the way Fakturownia and the settings expect it ("23", "5.5").
     */
    public static function formatRate( float $rate ): string
    {
        $formatted = rtrim( rtrim( number_format( $rate, 2, '.', '' ), '0' ), '.' );

        return $formatted === '' || $formatted === '-0' ? '0' : $formatted;
    }

    /**
     * Spread the negative fees over the product positions as an extra discount.
     *
     * Proporcjonalnie do wartości pozycji po rabacie — tak samo rozkłada ujemną
     * opłatę WooCommerce, licząc podatek. Reszta groszowa trafia na największą
     * pozycję, żeby suma dokumentu zgadzała się co do grosza.
     *
     * @param array<int, array<string, mixed>> $positions
     * @return array<int, array<string, mixed>>
     * @throws MappingException Gdy rabatu nie ma z czego odjąć.
     */
    private function spreadNegativeFees( array $positions ): array
    {
        // Rabat pozycji jest w Fakturowni kwotą brutto — także przy cenach netto.
        $amount = round( -$this->negativeFeesGross, 2 );

        if ( $amount < 0.01 ) {
            return $positions;
        }

        $values = array();

        foreach ( $positions as $index => $position ) {
            $values[ $index ] = max( 0.0, (float) ( $position['total_price_gross'] ?? 0 ) - (float) ( $position['discount'] ?? 0 ) );
        }

        $base = array_sum( $values );

        if ( $base + 0.005 < $amount ) {
            throw new MappingException(
                esc_html__( 'The order has a negative fee larger than the value of its products, so it cannot be turned into a discount on the invoice. Issue this invoice by hand in Fakturownia.', 'nestero-integration-for-fakturownia' )
            );
        }

        $left    = $amount;
        $largest = array_keys( $values, max( $values ), true )[0] ?? null;

        foreach ( $values as $index => $value ) {
            if ( $index === $largest ) {
                continue;
            }

            $share                           = round( $amount * $value / $base, 2 );
            $positions[ $index ]['discount'] = round( (float) ( $positions[ $index ]['discount'] ?? 0 ) + $share, 2 );
            $left                           -= $share;
        }

        if ( $largest !== null ) {
            $positions[ $largest ]['discount'] = round( (float) ( $positions[ $largest ]['discount'] ?? 0 ) + $left, 2 );
        }

        return $positions;
    }

    /**
     * Map shipping to a position.
     *
     * @return array<int, array<string, mixed>>
     */
    private function mapShipping( WC_Order $order ): array
    {
        $positions = array();

        foreach ( $order->get_items( 'shipping' ) as $item ) {
            if ( ! $item instanceof WC_Order_Item_Shipping ) {
                continue;
            }

            $total_net   = (float) $item->get_total();
            $total_tax   = (float) $item->get_total_tax();
            $total_gross = $total_net + $total_tax;

            if ( $total_gross <= 0 ) {
                continue;
            }

            $tax_rate = $this->resolveShippingTaxRate( $item, $total_net, $total_tax );

            $position = array(
                'name'          => sanitize_text_field( $item->get_name() ),
                'quantity'      => 1,
                'quantity_unit' => $this->serviceUnit(),
                'tax'           => $tax_rate,
            );

            // Brutto zawsze — API go wymaga, także przy cenach netto.
            $position['total_price_gross'] = round( round( $total_net, 2 ) + round( $total_tax, 2 ), 2 );

            if ( $this->isNetPricing() ) {
                $position['price_net']       = round( $total_net, 2 );
                $position['total_price_net'] = round( $total_net, 2 );
            } else {
                $position['price_gross'] = round( $total_gross, 2 );
            }

            $positions[] = $this->applyExemptTaxKind( $position );
        }

        return $positions;
    }

    /**
     * Resolve tax rate for a product item.
     */
    private function resolveTaxRate( WC_Order_Item_Product $item, float $subtotal, float $subtotal_tax ): string
    {
        if ( $this->isUntaxed( $item, 'subtotal', (string) $item->get_tax_class(), $subtotal, $subtotal_tax ) ) {
            return self::UNTAXED;
        }

        return $this->mapTaxRate(
            $this->rateFromAmounts( $subtotal, $subtotal_tax, $this->ratePercentFromItem( $item, 'subtotal' ), (string) $item->get_name() ),
            (string) $item->get_tax_class(),
            $subtotal
        );
    }

    /**
     * Resolve tax rate for shipping.
     */
    private function resolveShippingTaxRate( WC_Order_Item_Shipping $item, float $total, float $tax ): string
    {
        if ( $this->isUntaxed( $item, 'total', (string) $item->get_tax_class(), $total, $tax ) ) {
            return self::UNTAXED;
        }

        return $this->mapTaxRate(
            $this->rateFromAmounts( $total, $tax, $this->ratePercentFromItem( $item, 'total' ), (string) $item->get_name() ),
            $this->appliedTaxClass( $item ),
            $total
        );
    }

    /**
     * Map WooCommerce tax rate to Fakturownia code.
     *
     * @throws MappingException When the rate has no mapping — nigdy nie
     *                          zgadujemy stawki VAT na dokumencie księgowym.
     */
    /**
     * Mapping key for a WooCommerce tax class.
     *
     * Klasa standardowa ma w WooCommerce pusty slug, więc dostaje nazwę własną —
     * pusty klucz w tablicy ustawień byłby nieczytelny i trudny do zapisania.
     */
    public static function classKey( string $tax_class ): string
    {
        $slug = sanitize_key( $tax_class );

        return 'class:' . ( $slug === '' ? 'standard' : $slug );
    }

    private function mapTaxRate( float $rate, string $tax_class = '', float $net = 1.0 ): string
    {
        $mapping = $this->settings['vat']['rate_mapping'] ?? array();
        $mapping = is_array( $mapping ) ? $mapping : array();

        // Klasa podatkowa rozstrzyga przed procentem, bo sam procent nie odróżnia
        // stawki 0% od zwolnienia — w Polsce to dwa różne tytuły: 0% (np. WDT,
        // eksport) daje prawo do odliczenia i idzie inaczej w JPK_V7 niż „zw"
        // (art. 43 / art. 113). Arytmetyka `podatek / netto` daje w obu wypadkach
        // zero, więc bez klasy te przypadki są nie do rozróżnienia.
        $class_key  = self::classKey( $tax_class );
        $class_code = isset( $mapping[ $class_key ] ) ? sanitize_text_field( (string) $mapping[ $class_key ] ) : '';

        if ( $class_code !== '' ) {
            // Kod opisowy (zw, np, oo) — klasa mówi wszystko.
            if ( ! is_numeric( $class_code ) ) {
                return $class_code;
            }

            // Kod liczbowy obowiązuje, póki zgadza się z tym, co naliczono.
            // „Standardowa → 23" nie może przerobić niemieckich 19% na 23%.
            if ( abs( (float) $class_code - $rate ) < 0.01 ) {
                return $class_code;
            }
        }

        $formatted = self::formatRate( $rate );

        foreach ( array_unique( array( $formatted, (string) (int) round( $rate ), number_format( $rate / 100.0, 2, '.', '' ) ) ) as $key ) {
            if ( abs( (float) $key - $rate ) >= 0.01 && abs( (float) $key * 100 - $rate ) >= 0.01 ) {
                continue;
            }

            if ( isset( $mapping[ $key ] ) && $mapping[ $key ] !== '' ) {
                $code = sanitize_text_field( (string) $mapping[ $key ] );

                // Zero w klasie innej niż standardowa to 0%, „zw" albo „np" — bez
                // przypisania klasy nie wiadomo które. Domyślne „0 → 0" nie jest
                // odpowiedzią, tylko jej brakiem; świadome „0 → zw" już tak.
                if ( abs( $rate ) < 0.01 && $code === '0' && sanitize_key( $tax_class ) !== '' && abs( $net ) >= 0.005 ) {
                    break;
                }

                return $code;
            }
        }

        if ( abs( $rate ) < 0.01 ) {
            if ( sanitize_key( $tax_class ) === '' || abs( $net ) < 0.005 ) {
                return '0';
            }

            throw new MappingException(
                esc_html(
                    sprintf(
                        /* translators: %s = WooCommerce tax class slug */
                        __( 'The tax class "%s" has a 0%% rate. Tell the plugin whether that means 0%%, an exemption (zw) or not subject to VAT (np) — set it in Settings → Taxes and seller.', 'nestero-integration-for-fakturownia' ),
                        sanitize_key( $tax_class )
                    )
                )
            );
        }

        $by_decimal = array(
            '23' => '23',
            '8'  => '8',
            '5'  => '5',
        );

        if ( isset( $by_decimal[ $formatted ] ) ) {
            return $by_decimal[ $formatted ];
        }

        throw new MappingException(
            esc_html(
                sprintf(
                    /* translators: %s = VAT rate percentage, e.g. 5.5 */
                    __( 'VAT rate %s%% is not mapped to any Fakturownia rate. Set the mapping in Settings → Taxes and seller.', 'nestero-integration-for-fakturownia' ),
                    $formatted
                )
            )
        );
    }

    /**
     * Map WooCommerce payment method to Fakturownia payment type.
     */
    private function mapPaymentMethod( WC_Order $order ): string
    {
        $map = $this->settings['payments']['map'] ?? array();

        return self::paymentType(
            (string) $order->get_payment_method(),
            (string) $order->get_payment_method_title(),
            is_array( $map ) ? $map : array()
        );
    }

    /**
     * Fakturownia payment type for a WooCommerce gateway.
     *
     * Fakturownia przyjmuje kod (`transfer`, `card`, `cash_on_delivery`…) albo
     * dowolny tekst. Bramki spoza mapy — Tpay, PayU GPO, Przelewy24 — dostawały
     * „transfer", więc BLIK i karta drukowały się jako przelew (zamówienie 29550:
     * nasza faktura „Przelew", obok faktura modułu Fakturowni „Płatność Blikiem").
     * Bez wpisu w mapie bierzemy nazwę metody, którą klient wybrał w sklepie.
     *
     * @param array<string, mixed> $map Gateway id => Fakturownia payment type.
     */
    public static function paymentType( string $method, string $title, array $map ): string
    {
        if ( isset( $map[ $method ] ) && is_string( $map[ $method ] ) && trim( $map[ $method ] ) !== '' ) {
            return sanitize_text_field( $map[ $method ] );
        }

        $title = trim( sanitize_text_field( $title ) );

        if ( $title !== '' ) {
            return mb_substr( $title, 0, 100 );
        }

        return 'transfer';
    }
}

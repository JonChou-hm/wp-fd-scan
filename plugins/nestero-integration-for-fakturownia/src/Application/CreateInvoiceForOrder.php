<?php

/**
 * Creates an invoice for a WooCommerce order.
 *
 * @package Nestero\Fakturownia\Application
 */

declare(strict_types=1);

namespace Nestero\Fakturownia\Application;

use DateTimeImmutable;
use Exception;
use RuntimeException;
use Nestero\Fakturownia\Domain\Validation\KsefInvoiceValidator;
use Nestero\Fakturownia\Infrastructure\Logging\Logger;
use Nestero\Fakturownia\Infrastructure\Locking\OrderInvoiceLock;
use Nestero\Fakturownia\Infrastructure\Persistence\InvoiceRepository;
use Nestero\Fakturownia\Infrastructure\Queue\QueueInterface;
use Nestero\Fakturownia\Infrastructure\Settings\Settings;
use Nestero\Fakturownia\Integrations\Fakturownia\AuthException;
use Nestero\Fakturownia\Integrations\Fakturownia\FakturowniaProvider;
use Nestero\Fakturownia\Integrations\Fakturownia\InvoicePayloadMapper;
use Nestero\Fakturownia\Integrations\Fakturownia\OrderOid;
use Nestero\Fakturownia\Integrations\Fakturownia\SiteMovedException;
use Nestero\Fakturownia\Integrations\Fakturownia\ValidationException;
use Nestero\Fakturownia\Integrations\WooCommerce\OrderFields;
use Nestero\Fakturownia\Integrations\WooCommerce\OrderStatusHelper;
use WC_Order;

/**
 * Orchestrates invoice creation for a single order.
 */
final class CreateInvoiceForOrder
{
    /**
     * States of a document that exists in Fakturownia.
     */
    public const ISSUED_STATES = array( 'created', 'sent', 'paid' );

    /**
     * Order meta that lets an admin issue a new invoice despite a legacy `oid` conflict.
     */
    public const SKIP_LEGACY_META = '_nestero_fakt_skip_legacy_oid';

    public function __construct(
        private readonly FakturowniaProvider $provider,
        private readonly InvoiceRepository $repository,
        private readonly QueueInterface $queue,
        private readonly Settings $settings,
        private readonly Logger $logger,
        private readonly OrderInvoiceLock $lock = new OrderInvoiceLock()
    ) {
    }

    /**
     * Document kinds that are sales documents (invoice, receipt, bill).
     *
     * @return array<int, string>
     */
    public static function salesKinds(): array
    {
        /**
         * Rodzaje dokumentów sprzedaży — tych, które zamówienie dostaje raz.
         *
         * Rozszerzenie dokładające paragony i rachunki dopisuje je tutaj, żeby
         * oznaczanie „opłacona", załączniki e-maili i reguła „jeden dokument
         * sprzedaży na zamówienie" obejmowały także je.
         *
         * @param array<int, string> $kinds Domyślnie `vat`.
         */
        return array_values( array_unique( array_map( 'strval', (array) apply_filters( 'nestero_fakt_sales_document_kinds', array( 'vat' ) ) ) ) );
    }

    /**
     * Enqueue document creation job.
     *
     * @param string $document_kind Rodzaj dokumentu; `vat` to faktura wtyczki bezpłatnej.
     * @param int    $refund_id     Zwrot WooCommerce, gdy dokument go dotyczy.
     */
    public function enqueue(
        int $order_id,
        bool $forced = false,
        string $document_kind = 'vat',
        int $refund_id = 0
    ): void {
        // Rekordu szukamy po (zamówienie, rodzaj, zwrot) — to ta sama trójka,
        // na której stoi UNIQUE w bazie. Wyszukiwanie po kluczu idempotencji
        // potrafiło go nie znaleźć i wywalić insert na tym właśnie UNIQUE.
        $record = $this->repository->findByOrder( $order_id, $document_kind, $refund_id );

        if ( $record !== null && in_array( $record['state'], self::ISSUED_STATES, true ) ) {
            return;
        }

        // Dokument „do sprawdzenia" czeka na decyzję człowieka. Kolejne zmiany
        // statusu nie mogą go za nią przepchnąć.
        if ( $record !== null && $record['state'] === 'needs_review' && ! $forced ) {
            return;
        }

        if ( $record === null ) {
            try {
                $this->repository->insert(
                    array(
                        'order_id'        => $order_id,
                        'refund_id'       => $refund_id,
                        'document_kind'   => $document_kind,
                        'idempotency_key' => InvoiceRepository::makeIdempotencyKey( $order_id, $document_kind, $refund_id ),
                        'state'           => 'queued',
                        'forced'          => $forced ? 1 : 0,
                    )
                );
            } catch ( RuntimeException $e ) {
                // Dwa przejścia statusu naraz (IPN bramki + ręczna zmiana): drugi
                // insert trafia w UNIQUE. Wiersz już jest — WooCommerce nie ma
                // czego wpisywać w notatkę „błąd przy zmianie statusu".
                if ( $this->repository->findByOrder( $order_id, $document_kind, $refund_id ) === null ) {
                    throw $e;
                }
            }
        } elseif ( $forced && empty( $record['forced'] ) ) {
            // Zlecenie administratora zostaje zapamiętane przy dokumencie — po
            // awarii procesu wznowienie musi wiedzieć, że reguły nie obowiązują.
            $this->repository->update( (int) $record['id'], array( 'forced' => 1 ) );
        }

        $this->queue->schedule(
            'nestero_fakt_create_invoice',
            array( $order_id, $document_kind, $refund_id, $forced )
        );
    }

    /**
     * Execute invoice creation.
     *
     * @param bool $forced Żądanie administratora — pomija reguły automatyzacji.
     * @throws Exception
     */
    public function execute( int $order_id, string $document_kind = 'vat', int $refund_id = 0, bool $forced = false ): void
    {
        $lock_acquired = false;

        try {
            $order = wc_get_order( $order_id );

            if ( ! $order instanceof WC_Order ) {
                throw new Exception( esc_html__( 'The order does not exist.', 'nestero-integration-for-fakturownia' ) );
            }

            if ( ! $this->lock->acquire( $order_id, $document_kind, $refund_id ) ) {
                $this->logger->log(
                    'invoice_lock_busy',
                    array(
                        'document_kind' => $document_kind,
                        'refund_id'     => $refund_id,
                    ),
                    $order_id,
                    null,
                    null,
                    'queued',
                    null,
                    null,
                    1,
                    'lock_busy',
                    __( 'Another process is already issuing an invoice for this order.', 'nestero-integration-for-fakturownia' )
                );

                // Proces trzymający blokadę mógł paść w połowie (fatal, timeout).
                // Wracamy po wygaśnięciu blokady: jeśli tamten skończył, zadanie
                // zobaczy gotowy dokument i nic nie zrobi; jeśli nie — przejmie
                // porzuconą blokadę. Bez unikalności, bo ta akcja właśnie trwa.
                $this->queue->scheduleLater(
                    'nestero_fakt_create_invoice',
                    OrderInvoiceLock::TTL_SECONDS + 60,
                    array( $order_id, $document_kind, $refund_id, $forced ),
                    false
                );

                return;
            }

            $lock_acquired = true;

            $record = $this->repository->findByOrder( $order_id, $document_kind, $refund_id );

            if ( $record !== null && in_array( $record['state'], self::ISSUED_STATES, true ) ) {
                return;
            }

            if ( $record !== null && $record['state'] === 'needs_review' && ! $forced ) {
                return;
            }

            // Kopia sklepu (staging) albo serwer poza produkcją: nic nie idzie do
            // Fakturowni. Sprawdzamy przed wszystkim innym, żeby dokument dostał
            // czytelny powód, a nie przypadkowy błąd z połowy drogi.
            $this->provider->assertMaySend();

            // Decyzja z chwili zakolejkowania nie wystarcza: zamówienie anulowane
            // minutę po płatności i tak dostawało fakturę, a wyłączenie
            // automatyzacji nie zatrzymywało zadań, które już czekały.
            $skip = $forced ? $this->forcedSkipReason( $order, $refund_id ) : $this->automaticSkipReason( $order );

            if ( $skip !== '' ) {
                $this->logger->log(
                    'invoice_skipped',
                    array(
                        'reason'        => $skip,
                        'status'        => $order->get_status(),
                        'document_kind' => $document_kind,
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

                $this->discardQueuedRecord( $order_id, $document_kind, $refund_id );

                return;
            }

            if ( $record === null ) {
                $record_id = $this->repository->insert(
                    array(
                        'order_id'        => $order_id,
                        'refund_id'       => $refund_id,
                        'document_kind'   => $document_kind,
                        'idempotency_key' => InvoiceRepository::makeIdempotencyKey( $order_id, $document_kind, $refund_id ),
                        'state'           => 'creating',
                        'forced'          => $forced ? 1 : 0,
                        'attempts'        => 1,
                        'last_attempt_at' => gmdate( 'Y-m-d H:i:s' ),
                    )
                );
                $record    = $this->repository->findById( $record_id );
            } else {
                $this->repository->update(
                    (int) $record['id'],
                    array(
                        'state'           => 'creating',
                        'attempts'        => ( (int) $record['attempts'] ) + 1,
                        'last_attempt_at' => gmdate( 'Y-m-d H:i:s' ),
                    )
                );
            }

            if ( $record === null ) {
                throw new Exception( esc_html__( 'Could not save the invoice to the database.', 'nestero-integration-for-fakturownia' ) );
            }

            $mapper = new InvoicePayloadMapper( $this->settings->all() );

            // Faktura VAT: najpierw sprawdzamy, czy dokument już jest w Fakturowni
            // (ponowienie po zerwanym połączeniu, faktura wystawiona ręcznie albo
            // przez inną integrację). Szukanie przed zbudowaniem payloadu oszczędza
            // zakładania kart klientów dla zamówień, które są już zafakturowane.
            if ( $document_kind === 'vat' && $this->reconcileSalesDocument( $order, $record, $mapper ) ) {
                return;
            }

            // Dane nabywcy zawsze z zamówienia, bez `client_id`. Z `client_id`
            // Fakturownia bierze nabywcę z karty klienta i pomija przesłane pola
            // (konto testowe, 2026-10-18): klient, którego kartę założyło pierwsze,
            // prywatne zamówienie, dostawał potem faktury bez firmy i bez NIP-u,
            // ze starym adresem. Bez `client_id` dokument ma dane z zamówienia,
            // a Fakturownia sama łączy go z klientem po NIP-ie, e-mailu i nazwie.
            $payload = $mapper->map( $order );

            /**
             * Payload dokumentu tuż przed walidacją i wysyłką do API.
             *
             * @param array<string, mixed> $payload Payload Fakturowni.
             * @param WC_Order             $order   Zamówienie.
             */
            $payload = (array) apply_filters( 'nestero_fakt_invoice_payload', $payload, $order );

            /**
             * Payload dokumentu wraz z kontekstem, w jakim powstaje.
             *
             * Starszy `nestero_fakt_invoice_payload` nie wie, jaki dokument jest
             * wystawiany — a bez rodzaju i identyfikatora zwrotu nie da się z
             * niego zbudować korekty ani proformy. Zostaje dla zgodności,
             * wołany krok wcześniej.
             *
             * @param array<string, mixed> $payload Payload Fakturowni.
             * @param WC_Order             $order   Zamówienie.
             * @param array<string, mixed> $context `kind`, `refund_id`, `record_id`.
             */
            $payload = (array) apply_filters(
                'nestero_fakt_document_payload',
                $payload,
                $order,
                array(
                    'kind'      => $document_kind,
                    'refund_id' => $refund_id,
                    'record_id' => (int) $record['id'],
                )
            );

            // Rodzaj dokumentu inny niż faktura VAT wprowadza rozszerzenie i to ono
            // buduje payload. Gdyby go nie zbudowało — bo rozszerzenie wyłączono,
            // wygasła licencja albo ktoś ponowił stary wiersz — payload jest nadal
            // fakturą VAT i poszedłby do Fakturowni jako DRUGA faktura do tego
            // samego zamówienia. Nie wysyłamy go, ale też nie skreślamy dokumentu
            // na zawsze: licencja wraca, a zwrot nadal potrzebuje korekty.
            if ( $document_kind !== 'vat' && (string) ( $payload['kind'] ?? 'vat' ) !== $document_kind ) {
                throw new DeferredException(
                    esc_html(
                        sprintf(
                            /* translators: %s = document kind slug */
                            __( 'Waiting: nothing on this site can build a "%s" document right now. It is probably an extension that is inactive or unlicensed — the document is retried every hour for three days.', 'nestero-integration-for-fakturownia' ),
                            $document_kind
                        )
                    ),
                    HOUR_IN_SECONDS
                );
            }

            // Dokument rozszerzenia (korekta, paragon, proforma) ma własny `oid`.
            // Po zerwanym połączeniu ponowienie musi go znaleźć, zanim wyśle drugi.
            if ( $document_kind !== 'vat' ) {
                $existing = $this->provider->findInvoiceByOid( (string) ( $payload['oid'] ?? '' ), (string) $payload['kind'] );

                if ( is_array( $existing ) && ! empty( $existing['id'] ) ) {
                    $this->linkRemote( $order, $record, $existing, 'plugin', 'invoice_recovered' );

                    return;
                }

                // Paragon czy rachunek to też dokument sprzedaży: dokument z samym
                // numerem zamówienia blokuje go tak samo jak fakturę VAT.
                if ( in_array( $document_kind, self::salesKinds(), true ) && $order->get_meta( self::SKIP_LEGACY_META, true ) !== '1' && $this->guardLegacySalesDocument( $order, $record, $document_kind ) ) {
                    return;
                }
            }

            ( new KsefInvoiceValidator() )->validate( $payload );

            $created = $this->createWithRecovery( $payload, $order, (int) $record['id'] );

            $this->updateRecordFromRemote( $record, $created, 'plugin' );

            // Kwota korekty czy proformy z założenia nie równa się wartości
            // zamówienia — porównanie miałoby sens tylko dla faktury VAT.
            if ( $document_kind === 'vat' ) {
                $this->verifyTotals( $order, $created, (int) $record['id'] );
            }

            $this->warnAboutLateIssue( $payload, $order, (int) $record['id'] );

            $this->logger->log(
                'invoice_created',
                array(
                    'remote_id' => $created['id'] ?? null,
                    'number'    => $created['number'] ?? null,
                ),
                $order_id,
                (int) $record['id'],
                isset( $created['id'] ) ? (int) $created['id'] : null,
                'created',
                201,
                null,
                1,
                null,
                null
            );

            // Druga integracja mogła wystawić dokument w tej samej sekundzie —
            // przed wysyłką jeszcze go nie było. Oznaczenie wstrzymuje e-mail.
            if ( in_array( $document_kind, self::salesKinds(), true ) ) {
                ( new DuplicateGuard( $this->provider, $this->repository, $this->logger ) )->check( $order, (int) $record['id'], (int) ( $created['id'] ?? 0 ) );
            }

            $this->afterIssued( $order, (int) $record['id'], $created, 'plugin', $document_kind );
        } finally {
            if ( $lock_acquired ) {
                $this->lock->release( $order_id, $document_kind, $refund_id );
            }
        }
    }

    /**
     * Why an automatic job must not issue anything now, or an empty string.
     */
    private function automaticSkipReason( WC_Order $order ): string
    {
        if ( ! $this->settings->isAutomationEnabled() ) {
            return 'automation_off';
        }

        if ( ! OrderStatusHelper::isInvoiceable( (string) $order->get_status() ) ) {
            return 'status_changed';
        }

        $decision = $this->settings->invoiceDecision( $order );

        /**
         * Ostatnie słowo o tym, czy wystawiać fakturę automatycznie.
         *
         * @param bool     $allowed Wynik reguł wtyczki.
         * @param WC_Order $order   Zamówienie.
         */
        $allowed = (bool) apply_filters( 'nestero_fakt_should_create_invoice', $decision['allowed'], $order );

        if ( ! $allowed ) {
            return $decision['reason'] !== '' ? $decision['reason'] : 'filtered';
        }

        return '';
    }

    /**
     * Why even an admin request must not issue anything, or an empty string.
     *
     * Polecenie administratora pomija reguły automatyzacji, ale zamówienie
     * w koszu albo szkic koszyka to nie jest sprzedaż — także „na rozkaz".
     * Zwroty (korekty) przechodzą zawsze: dotyczą zamówień zwróconych.
     */
    private function forcedSkipReason( WC_Order $order, int $refund_id ): string
    {
        if ( $refund_id > 0 ) {
            return '';
        }

        return in_array( (string) $order->get_status(), array( 'trash', 'checkout-draft', 'draft', 'auto-draft' ), true ) ? 'status_changed' : '';
    }

    /**
     * Link an already existing VAT invoice instead of issuing a second one.
     *
     * Dwa sposoby, w jakie faktura mogła już powstać:
     *
     *   1. z `oid` tej instalacji — to nasz dokument (ponowienie po zerwanym
     *      połączeniu albo kopia sklepu), podpinamy go bez pytań;
     *   2. z samym numerem zamówienia — dokumenty sprzed 0.9.0, ręczne wpisy
     *      i inne integracje. Podpinamy wyłącznie dokument zgodny z zamówieniem;
     *      każdy inny zostawiamy człowiekowi i nie wystawiamy drugiego — jedna
     *      faktura na zamówienie (patrz guardLegacySalesDocument()).
     *
     * @param array<string, mixed> $record
     * @return bool Czy dokument został podpięty.
     * @throws NeedsReviewException Gdy dopasowanie jest niepewne.
     */
    private function reconcileSalesDocument( WC_Order $order, array $record, InvoicePayloadMapper $mapper ): bool
    {
        $existing = $this->provider->findInvoiceByOid( $mapper->oid( $order ), 'vat' );

        if ( is_array( $existing ) && ! empty( $existing['id'] ) ) {
            $ours = ! empty( $record['remote_id'] ) && (int) $record['remote_id'] === (int) $existing['id'];

            $this->linkRemote( $order, $record, $existing, 'plugin', $ours ? 'invoice_already_created' : 'invoice_recovered' );

            return true;
        }

        if ( $order->get_meta( self::SKIP_LEGACY_META, true ) === '1' ) {
            return false;
        }

        return $this->guardLegacySalesDocument( $order, $record, 'vat' );
    }

    /**
     * One sales document per order: a document under the bare order number blocks issuing.
     *
     * `oid` z samym numerem zamówienia mają dokumenty sprzed 0.9.0, ręczne wpisy
     * i inne integracje. Wcześniej dokument „innego nabywcy" uznawaliśmy za
     * cudzy i wystawialiśmy własny — tak powstała podwójna faktura, gdy druga
     * integracja wysłała inny e-mail nabywcy. Teraz zamówienie dostaje drugi
     * dokument tylko na wyraźne polecenie (przycisk „Mimo to wystaw nową").
     *
     * @param array<string, mixed> $record
     * @return bool Czy dokument został podpięty.
     * @throws NeedsReviewException Gdy dokument jest, ale nie wiadomo, czy to ta sprzedaż.
     */
    private function guardLegacySalesDocument( WC_Order $order, array $record, string $document_kind ): bool
    {
        $found = $this->provider->findSalesDocumentsByOid( OrderOid::legacy( (string) $order->get_order_number() ), self::salesKinds() );

        if ( count( $found ) === 0 ) {
            return false;
        }

        $legacy = $found[0];

        if ( ! empty( $record['remote_id'] ) && (int) $record['remote_id'] === (int) $legacy['id'] ) {
            $this->linkRemote( $order, $record, $legacy, 'plugin', 'invoice_already_created' );

            return true;
        }

        $match = $this->matchesOrder( $legacy, $order );

        if ( count( $found ) === 1 && $match === 'match' && (string) ( $legacy['kind'] ?? '' ) === $document_kind ) {
            $this->linkRemote( $order, $record, $legacy, 'external', 'invoice_reconciled' );

            return true;
        }

        $number = sanitize_text_field( (string) ( $legacy['number'] ?? '#' . $legacy['id'] ) );

        throw new NeedsReviewException(
            esc_html(
                $match === 'same_buyer'
                    ? sprintf(
                        /* translators: 1: document number, 2: document total, 3: order total */
                        __( 'Fakturownia already has invoice %1$s for this order number and this customer, but for %2$s instead of %3$s. Check it: link it if it is this order, or issue a new invoice.', 'nestero-integration-for-fakturownia' ),
                        $number,
                        number_format_i18n( (float) ( $legacy['price_gross'] ?? 0 ), 2 ),
                        number_format_i18n( (float) $order->get_total(), 2 )
                    )
                    : sprintf(
                        /* translators: 1: document number, 2: order number */
                        __( 'Fakturownia already has document %1$s with order number %2$s, issued outside this plugin (an older version, another integration or by hand). To keep one invoice per order, nothing new was issued. Link it if it is this order; issue a new invoice only if it belongs to a different sale.', 'nestero-integration-for-fakturownia' ),
                        $number,
                        (string) $order->get_order_number()
                    )
            ),
            'oid_conflict',
            (int) $legacy['id']
        );
    }

    /**
     * Compare a document found by the bare order number with the order.
     *
     * @param array<string, mixed> $remote
     * @return string `match`, `same_buyer` (ten klient, inna kwota/waluta) albo `different`.
     */
    private function matchesOrder( array $remote, WC_Order $order ): string
    {
        $email       = strtolower( trim( (string) $order->get_billing_email() ) );
        $remote_mail = strtolower( trim( (string) ( $remote['buyer_email'] ?? '' ) ) );
        // NIP z każdego pola, które zna wtyczka — także z kasy blokowej.
        $nip        = (string) preg_replace( '/^PL/', '', preg_replace( '/[^0-9A-Z]/', '', strtoupper( OrderFields::nip( $order ) ) ) ?? '' );
        $remote_nip = (string) preg_replace( '/^PL/', '', preg_replace( '/[^0-9A-Z]/', '', strtoupper( (string) ( $remote['buyer_tax_no'] ?? '' ) ) ) ?? '' );

        $same_buyer = ( $email !== '' && $email === $remote_mail ) || ( $nip !== '' && $nip === $remote_nip );

        if ( ! $same_buyer ) {
            return 'different';
        }

        $tolerance     = max( 0.01, (float) $this->settings->get( 'vat', 'tolerance', '0.02' ) );
        $same_currency = ! isset( $remote['currency'] ) || strtoupper( (string) $remote['currency'] ) === strtoupper( (string) $order->get_currency() );
        $same_amount   = isset( $remote['price_gross'] ) && abs( (float) $remote['price_gross'] - (float) $order->get_total() ) <= $tolerance;

        return $same_currency && $same_amount ? 'match' : 'same_buyer';
    }

    /**
     * Link a document that already exists in Fakturownia to the local record.
     *
     * @param array<string, mixed> $record
     * @param array<string, mixed> $remote
     * @param string               $operation Nazwa operacji w logu.
     */
    private function linkRemote( WC_Order $order, array $record, array $remote, string $source, string $operation ): void
    {
        $this->updateRecordFromRemote( $record, $remote, $source );

        $this->logger->log(
            $operation,
            array(
                'remote_id' => $remote['id'],
                'number'    => $remote['number'] ?? null,
            ),
            $order->get_id(),
            (int) $record['id'],
            (int) $remote['id'],
            'created',
            200,
            null,
            1,
            null,
            null
        );

        $this->afterIssued( $order, (int) $record['id'], $remote, $source, (string) $record['document_kind'] );
    }

    /**
     * What happens after a document exists: hooks, e-mail, payment.
     *
     * @param array<string, mixed> $remote
     */
    private function afterIssued( WC_Order $order, int $record_id, array $remote, string $source, string $document_kind ): void
    {
        /**
         * Faktura utworzona w Fakturowni (albo odnaleziona i podpięta).
         *
         * @param int $order_id       Zamówienie.
         * @param int $invoice_row_id Lokalny rekord.
         * @param int $remote_id      Id dokumentu w Fakturowni.
         */
        do_action( 'nestero_fakt_invoice_created', (int) $order->get_id(), $record_id, (int) ( $remote['id'] ?? 0 ) );

        // Dokument spoza wtyczki mógł już trafić do klienta drogą, którą go
        // wystawiono — drugi mail z tą samą fakturą to szum, nie obsługa.
        if ( $source !== 'external' && (bool) $this->settings->get( 'emails', 'auto_send', true ) ) {
            $fresh = $this->repository->findById( $record_id );

            if ( $fresh === null || ( empty( $fresh['emailed_at'] ) && (string) ( $fresh['review_code'] ?? '' ) !== DuplicateGuard::REVIEW_CODE ) ) {
                // Z opóźnieniem: kontrola duplikatu przed mailem musi zobaczyć
                // dokument, który druga integracja wystawia chwilę po naszym.
                $this->queue->scheduleLater( 'nestero_fakt_send_email', DuplicateGuard::emailDelay(), array( $record_id, 0, 'auto' ) );
            }
        }

        if ( in_array( $document_kind, self::salesKinds(), true ) && (string) ( $remote['status'] ?? '' ) !== 'paid' ) {
            $this->scheduleMarkPaidIfCompleted( $order );
        }
    }

    /**
     * Drop the placeholder row for an order that will not be invoiced.
     *
     * `enqueue()` zakłada wiersz „w kolejce", żeby panel od razu potwierdził
     * przyjęcie zlecenia. Gdy zadanie ostatecznie pomija zamówienie, wiersz bez
     * tego zostawał na zawsze — a metabox w nieskończoność obiecywał fakturę
     * „w ciągu kilku minut". Dokumentów już wystawionych nie ruszamy.
     */
    private function discardQueuedRecord( int $order_id, string $document_kind, int $refund_id ): void
    {
        $record = $this->repository->findByOrder( $order_id, $document_kind, $refund_id );

        if ( $record === null || ! empty( $record['remote_id'] ) ) {
            return;
        }

        if ( ! in_array( (string) $record['state'], array( 'queued', 'creating' ), true ) ) {
            return;
        }

        $this->repository->delete( (int) $record['id'] );
    }

    /**
     * Update local record from remote document data.
     *
     * @param array<string, mixed> $record
     * @param array<string, mixed> $remote
     */
    private function updateRecordFromRemote( array $record, array $remote, string $source = 'plugin' ): void
    {
        $remote_id = isset( $remote['id'] ) ? absint( $remote['id'] ) : 0;

        if ( $remote_id <= 0 ) {
            throw new Exception( esc_html__( 'Fakturownia returned a document without a valid ID. The local record was not marked as issued.', 'nestero-integration-for-fakturownia' ) );
        }

        $remote_status = isset( $remote['status'] ) ? sanitize_text_field( (string) $remote['status'] ) : 'issued';
        $issue_date    = isset( $remote['issue_date'] ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $remote['issue_date'] ) === 1 ? (string) $remote['issue_date'] : gmdate( 'Y-m-d' );

        $this->repository->update(
            (int) $record['id'],
            array(
                'remote_id'           => $remote_id,
                'document_number'     => isset( $remote['number'] ) ? sanitize_text_field( (string) $remote['number'] ) : null,
                'state'               => $remote_status === 'paid' ? 'paid' : 'created',
                'source'              => sanitize_text_field( $source ),
                'remote_status'       => $remote_status,
                'gov_status'          => isset( $remote['gov_status'] ) ? sanitize_text_field( (string) $remote['gov_status'] ) : null,
                'gov_id'              => isset( $remote['gov_id'] ) ? sanitize_text_field( (string) $remote['gov_id'] ) : null,
                'pdf_token'           => isset( $remote['token'] ) ? sanitize_text_field( (string) $remote['token'] ) : null,
                'currency'            => isset( $remote['currency'] ) ? sanitize_text_field( (string) $remote['currency'] ) : null,
                'total_gross'         => isset( $remote['price_gross'] ) ? (float) $remote['price_gross'] : null,
                'issue_date'          => $issue_date,
                'candidate_remote_id' => null,
                'last_error_code'     => null,
                'last_error_message'  => null,
            )
        );
    }

    /**
     * Create the document, recovering from responses that failed *after* the
     * document was actually created (Edge Case #5).
     *
     * Fakturownia potrafi zwrócić 5xx / zerwać połączenie już po zapisaniu
     * dokumentu. Ślepe potraktowanie tego jako porażki dawało retry, a retry
     * przy `oid_unique` kolejny błąd — i fakturę „widmo", której wtyczka nie
     * widziała. Po nieudanym POST sprawdzamy więc po `oid`, czy dokument
     * jednak nie powstał.
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     * @throws Exception Gdy dokument faktycznie nie powstał.
     */
    private function createWithRecovery( array $payload, WC_Order $order, int $invoice_row_id ): array
    {
        $created      = null;
        $create_error = null;

        try {
            $created = $this->provider->createDocument( $payload );
        } catch ( AuthException | SiteMovedException $e ) {
            // Błąd autoryzacji i bramka kopii sklepu nigdy nie tworzą dokumentu.
            throw $e;
        } catch ( Exception $e ) {
            $create_error = $e;
        }

        if ( is_array( $created ) && isset( $created['id'] ) && absint( $created['id'] ) > 0 ) {
            return $created;
        }

        // Brak ID w odpowiedzi 200 także może oznaczać, że API zapisało
        // dokument. Najpierw sprawdzamy jego OID, żeby nie zostawić duplikatu
        // przy ponowieniu zadania.
        $existing = null;
        $oid      = isset( $payload['oid'] ) ? (string) $payload['oid'] : (string) $order->get_order_number();

        try {
            $existing = $this->provider->findInvoiceByOid( $oid, (string) ( $payload['kind'] ?? '' ) );
        } catch ( Exception $lookup_error ) {
            $existing = null;
        }

        if ( is_array( $existing ) && isset( $existing['id'] ) && absint( $existing['id'] ) > 0 ) {
            $message       = $create_error !== null
                ? $create_error->getMessage()
                : __( 'Fakturownia returned a response without a document ID.', 'nestero-integration-for-fakturownia' );
            $recovery_note = $create_error !== null
                ? sprintf(
                    /* translators: %s = original API error */
                    __( 'Fakturownia reported an error (%s), but the document was created anyway. The plugin linked the existing invoice instead of issuing a second one.', 'nestero-integration-for-fakturownia' ),
                    $message
                )
                : __( 'Fakturownia omitted the document ID, but the document was found by its unique order ID. The plugin linked it instead of issuing a second one.', 'nestero-integration-for-fakturownia' );

            $this->logger->log(
                'invoice_recovered',
                array(
                    'remote_id' => $existing['id'],
                    'number'    => $existing['number'] ?? null,
                    'error'     => $message,
                ),
                $order->get_id(),
                $invoice_row_id,
                (int) $existing['id'],
                'created',
                null,
                null,
                1,
                null,
                sanitize_text_field( $recovery_note )
            );

            return $existing;
        }

        // Fakturownia mówi „ten oid już jest", a wyszukiwanie go nie zwraca.
        // Kolejne ponowienia dałyby ten sam wynik w kółko — dokument istnieje
        // i trzeba go odnaleźć ręcznie.
        if ( $create_error instanceof ValidationException && $create_error->hasField( 'oid' ) ) {
            throw new NeedsReviewException(
                esc_html(
                    sprintf(
                        /* translators: %s = order ID sent to Fakturownia */
                        __( 'Fakturownia already has a document with order ID "%s", but the plugin could not find it. Find it in Fakturownia and link it, or remove it and issue the document again.', 'nestero-integration-for-fakturownia' ),
                        $oid
                    )
                ),
                'oid_exists'
            );
        }

        if ( $create_error !== null ) {
            throw $create_error;
        }

        throw new Exception( esc_html__( 'Fakturownia returned a response without a valid document ID, and no document could be recovered.', 'nestero-integration-for-fakturownia' ) );
    }

    /**
     * Compare document totals with the order (FR-V-08).
     *
     * Brutto, ale też VAT i netto: przy zaokrąglaniu podatku na sumie (opcja
     * WooCommerce) brutto się zgadza, a VAT na fakturze różni się o grosze od
     * tego w zamówieniu — i w JPK. Różnica powyżej tolerancji zostaje przy
     * dokumencie jako uwaga do sprawdzenia, nie tylko w logu.
     *
     * @param array<string, mixed> $created
     */
    private function verifyTotals( WC_Order $order, array $created, int $invoice_row_id ): void
    {
        if ( ! isset( $created['price_gross'] ) ) {
            return;
        }

        // Bez tolerancji: grosz różnicy netto/VAT/brutto to już dokument do
        // sprawdzenia. Konto testowe pokazało, że realne rozjazdy (zaokrąglanie
        // VAT na sumie w WooCommerce, mieszany tryb cen) to często 0,01 —
        // tolerancja 0,02 przepuszczała je bez śladu.
        $checks = array(
            'gross' => array( (float) $order->get_total(), (float) $created['price_gross'] ),
        );

        if ( isset( $created['price_tax'] ) && is_numeric( $created['price_tax'] ) ) {
            $checks['tax'] = array( (float) $order->get_total_tax(), (float) $created['price_tax'] );
        }

        if ( isset( $created['price_net'] ) && is_numeric( $created['price_net'] ) ) {
            $checks['net'] = array( (float) $order->get_total() - (float) $order->get_total_tax(), (float) $created['price_net'] );
        }

        $worst = null;

        foreach ( $checks as $what => $pair ) {
            $diff = round( abs( $pair[0] - $pair[1] ), 2 );

            if ( $diff <= 0.0 ) {
                continue;
            }

            if ( $worst === null || $diff > $worst['diff'] ) {
                $worst = array(
                    'what'     => $what,
                    'diff'     => $diff,
                    'order'    => $pair[0],
                    'document' => $pair[1],
                );
            }
        }

        if ( $worst === null ) {
            return;
        }

        $over    = $worst['diff'] >= 0.01;
        $message = null;

        if ( $over ) {
            if ( $worst['what'] === 'tax' ) {
                $message = sprintf(
                    /* translators: 1: VAT on the order, 2: VAT on the invoice */
                    __( 'The VAT on the invoice (%2$s) differs from the VAT on the order (%1$s). WooCommerce probably rounds tax at subtotal level while Fakturownia rounds each line — check it with your accountant.', 'nestero-integration-for-fakturownia' ),
                    number_format_i18n( $worst['order'], 2 ),
                    number_format_i18n( $worst['document'], 2 )
                );
            } elseif ( $worst['diff'] < 0.1 ) {
                $message = sprintf(
                    /* translators: 1: what differs (net/gross), 2: order amount, 3: invoice amount */
                    __( 'The invoice differs from the order by a rounding amount (%1$s: order %2$s, invoice %3$s). WooCommerce and Fakturownia round differently — for example when WooCommerce rounds tax at subtotal level. Confirm the invoice with your accountant.', 'nestero-integration-for-fakturownia' ),
                    $worst['what'] === 'net' ? __( 'net', 'nestero-integration-for-fakturownia' ) : __( 'gross', 'nestero-integration-for-fakturownia' ),
                    number_format_i18n( $worst['order'], 2 ),
                    number_format_i18n( $worst['document'], 2 )
                );
            } else {
                $message = sprintf(
                    /* translators: 1: order total, 2: document total */
                    __( 'The invoice is for %2$s and the order for %1$s. Check whether the store and the invoice price the same way — gross or net.', 'nestero-integration-for-fakturownia' ),
                    number_format_i18n( $worst['order'], 2 ),
                    number_format_i18n( $worst['document'], 2 )
                );
            }

            $this->repository->update(
                $invoice_row_id,
                array(
                    'review_code' => 'totals_mismatch',
                    'review_note' => sanitize_text_field( $message ),
                )
            );
        }

        $this->logger->log(
            'totals_mismatch',
            array(
                'compared'       => $worst['what'],
                'order_total'    => $worst['order'],
                'document_total' => $worst['document'],
                'diff'           => $worst['diff'],
            ),
            $order->get_id(),
            $invoice_row_id,
            isset( $created['id'] ) ? (int) $created['id'] : null,
            'created',
            null,
            null,
            1,
            $over ? 'totals_mismatch' : null,
            $message
        );
    }

    /**
     * Warn when an invoice is issued after the statutory deadline.
     *
     * Art. 106i ustawy o VAT: fakturę wystawia się najpóźniej 15. dnia miesiąca
     * następującego po miesiącu dostawy. Ponowienia po długiej awarii potrafią
     * ten termin przekroczyć — właściciel sklepu powinien to wiedzieć.
     *
     * @param array<string, mixed> $payload
     */
    private function warnAboutLateIssue( array $payload, WC_Order $order, int $invoice_row_id ): void
    {
        $sell  = isset( $payload['sell_date'] ) ? DateTimeImmutable::createFromFormat( '!Y-m-d', (string) $payload['sell_date'] ) : false;
        $issue = isset( $payload['issue_date'] ) ? DateTimeImmutable::createFromFormat( '!Y-m-d', (string) $payload['issue_date'] ) : false;

        if ( ! $sell instanceof DateTimeImmutable || ! $issue instanceof DateTimeImmutable ) {
            return;
        }

        $deadline = $sell->modify( 'first day of next month' )->modify( '+14 days' );

        if ( $issue <= $deadline ) {
            return;
        }

        $this->logger->warning(
            'late_issue',
            array(
                'sell_date'  => $payload['sell_date'],
                'issue_date' => $payload['issue_date'],
            ),
            $order->get_id(),
            $invoice_row_id,
            sprintf(
                /* translators: 1: sale date, 2: issue date */
                __( 'The invoice was issued on %2$s for a sale on %1$s — after the 15th of the following month. Check with your accountant whether this needs any action.', 'nestero-integration-for-fakturownia' ),
                (string) $payload['sell_date'],
                (string) $payload['issue_date']
            )
        );
    }

    /**
     * Schedule marking the invoice as paid when the order is already completed.
     */
    private function scheduleMarkPaidIfCompleted( WC_Order $order ): void
    {
        if ( $order->get_status() !== 'completed' ) {
            return;
        }

        if ( ! (bool) $this->settings->get( 'payments', 'mark_paid', true ) ) {
            return;
        }

        $this->queue->scheduleLater(
            'nestero_fakt_mark_paid',
            60,
            array( (int) $order->get_id() )
        );
    }
}

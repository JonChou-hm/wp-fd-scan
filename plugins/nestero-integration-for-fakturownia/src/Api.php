<?php

/**
 * Public contract for extensions.
 *
 * @package Nestero\Fakturownia
 */

declare(strict_types=1);

namespace Nestero\Fakturownia;

use Nestero\Fakturownia\Admin\FlashNotice;
use Nestero\Fakturownia\Application\CreateInvoiceForOrder;
use Nestero\Fakturownia\Application\DeferredException;
use Nestero\Fakturownia\Api\DocumentsGateway;
use Nestero\Fakturownia\Infrastructure\Logging\Logger;
use Nestero\Fakturownia\Integrations\Fakturownia\FakturowniaProvider;
use Nestero\Fakturownia\Integrations\Fakturownia\InvoicePayloadMapper;
use Nestero\Fakturownia\Integrations\Fakturownia\MappingException;
use Nestero\Fakturownia\Integrations\WooCommerce\OrderFields;
use Nestero\Fakturownia\Integrations\WooCommerce\OrderStatusHelper;
use Nestero\Fakturownia\Security\Nonce;
use WC_Order;

/**
 * The only surface a paid extension is allowed to touch.
 *
 * Wtyczka bezpłatna aktualizuje się u klienta sama, z wordpress.org. Gdyby
 * rozszerzenie wołało `Container`, `InvoiceRepository` czy mapper wprost, każdy
 * refaktor środka wyłączałby korekty w cudzym sklepie — bez ostrzeżenia i bez
 * winy właściciela. Dlatego kontrakt jest jeden, wąski i wersjonowany osobno od
 * wersji wtyczki: `CONTRACT_VERSION` rośnie tylko przy zmianie łamiącej.
 *
 * Klasa nie ma własnej logiki. Każda metoda to opakowanie na to, co i tak już
 * robi wtyczka — po to, żeby sygnatura była obietnicą, a nie przypadkiem.
 */
final class Api
{
    /**
     * Contract version, independent of the plugin version.
     *
     * MAJOR rośnie, gdy zmiana psuje istniejące wywołania. MINOR — gdy dochodzi
     * metoda, opcjonalny argument albo zachowanie, na które rozszerzenie liczy.
     *
     * 1.3: walidacja przed wysyłką rozumie pozycje dokumentu korygującego
     * (`correction_before_attributes` / `correction_after_attributes`);
     * `noticeArgs()` zastępuje przekazywanie treści komunikatu w adresie;
     * stałe z nazwami ekranów, nonce'a i uchwytu stylów.
     *
     * 1.4: filtr `nestero_fakt_operation_label` — rozszerzenie nazywa własne
     * operacje w logu. Rozszerzenie pisane pod 1.3 działa bez zmian; bez filtra
     * jego wpisy mają tylko nazwę zbudowaną z kodu operacji.
     * 1.5: `findAfterCursor()` pozwala rozszerzeniom czytać duże historie bez
     * kosztownego OFFSET-u i bez pomijania wierszy przy równych datach.
     * 1.6: slugi ekranów Dokumenty, Logi i Ustawienia — rozszerzenie linkuje
     * do nich bez przepisywania nazw.
     * 1.7: `deferDocument()` (czekanie bez zużywania prób), `isBusinessOrder()`,
     * `skipDecision()`, `isInvoiceableStatus()`, `salesKinds()`, stan
     * dokumentu `needs_review`, filtry `nestero_fakt_sales_document_kinds`
     * i `nestero_fakt_corrections_active`, filtry dat wystawienia
     * (`issue_date_from` / `issue_date_to`) i grupa stanów `issued`.
     */
    public const CONTRACT_VERSION = '1.7';

    /**
     * Admin names an extension hooks into, promised by the contract.
     *
     * Rozszerzenie dokłada zakładkę do ustawień, podstronę do menu i styl do
     * ekranów wtyczki. Te nazwy były dotąd przepisane w nim ręcznie — zmiana
     * sluga po tej stronie cicho odcinałaby zakładkę Pro. Od 1.3 są częścią
     * kontraktu i zmieniają się tylko z MAJOR-em.
     */
    public const ADMIN_MENU_SLUG       = 'nestero-fakturownia-dashboard';
    public const DOCUMENTS_PAGE_SLUG   = 'nestero-fakturownia-documents';
    public const LOGS_PAGE_SLUG        = 'nestero-fakturownia-logs';
    public const SETTINGS_PAGE_SLUG    = 'nestero-fakturownia-settings';
    public const SETTINGS_PAGE_HOOK    = 'fakturownia_page_nestero-fakturownia-settings';
    public const SETTINGS_TAB_FIELD    = 'nestero_fakt_tab';
    public const SETTINGS_NONCE_ACTION = Nonce::ACTION_SAVE_CONNECTION;
    public const SETTINGS_NONCE_FIELD  = Nonce::FIELD_SAVE_CONNECTION;
    public const NOTICES_GROUP         = 'nestero_fakturownia';
    public const ADMIN_STYLE_HANDLE    = 'nestero-fakturownia-admin';

    /**
     * Whether the free plugin is loaded and ready to serve the contract.
     */
    public static function isAvailable(): bool
    {
        return defined( 'NESTERO_FAKT_VERSION' ) && class_exists( Container::class );
    }

    /**
     * Version of the free plugin (not of this contract).
     */
    public static function version(): string
    {
        return defined( 'NESTERO_FAKT_VERSION' ) ? (string) NESTERO_FAKT_VERSION : '0.0.0';
    }

    /**
     * Whether this build satisfies the contract an extension was written against.
     *
     * Rozszerzenie deklaruje wersję, z którą je napisano („1.0"). Zgadzamy się,
     * gdy MAJOR jest ten sam, a MINOR nie niższy — czyli gdy wszystko, na co
     * liczy rozszerzenie, nadal tu jest.
     */
    public static function supports( string $required ): bool
    {
        $have = explode( '.', self::CONTRACT_VERSION );
        $want = explode( '.', $required );

        $have_major = (int) ( $have[0] ?? 0 );
        $have_minor = (int) ( $have[1] ?? 0 );
        $want_major = (int) ( $want[0] ?? 0 );
        $want_minor = (int) ( $want[1] ?? 0 );

        return $have_major === $want_major && $have_minor >= $want_minor;
    }

    /**
     * Full settings snapshot, read-only.
     *
     * @return array<string, mixed>
     */
    public static function settings(): array
    {
        return Container::getInstance()->settings()->all();
    }

    /**
     * Single setting with a fallback.
     *
     * @param mixed $default_value Returned when the setting is not set.
     * @return mixed
     */
    public static function setting( string $section, string $key, $default_value = null )
    {
        return Container::getInstance()->settings()->get( $section, $key, $default_value );
    }

    /**
     * Fakturownia API client, already carrying the shop credentials.
     */
    public static function provider(): FakturowniaProvider
    {
        return Container::getInstance()->provider();
    }

    /**
     * Plugin logger — extensions write to the same history the shop owner reads.
     */
    public static function logger(): Logger
    {
        return Container::getInstance()->logger();
    }

    /**
     * Read access to document records, plus parent linking.
     */
    public static function documents(): DocumentsGateway
    {
        return new DocumentsGateway( Container::getInstance()->invoiceRepository() );
    }

    /**
     * Queue a document for background creation.
     *
     * Ta sama kolejka, blokada i ponowienia co przy fakturach wystawianych przez
     * wtyczkę bezpłatną — rozszerzenie nie buduje drugiego mechanizmu.
     */
    public static function enqueueDocument(
        int $order_id,
        string $document_kind = 'vat',
        int $refund_id = 0,
        bool $forced = false
    ): void {
        Container::getInstance()->createInvoiceForOrder()->enqueue( $order_id, $forced, $document_kind, $refund_id );
    }

    /**
     * Queue the customer e-mail for a document that is already issued.
     *
     * Wysyłką zajmuje się wtyczka bezpłatna: zna kanał (WooCommerce albo
     * Fakturownia), szablon i wyłączenie maila dla pojedynczego zamówienia.
     * Rozszerzenie mówi tylko „ten dokument ma pojechać".
     */
    public static function enqueueEmail( int $document_id ): void
    {
        Container::getInstance()->queue()->schedule( 'nestero_fakt_send_email', array( $document_id ) );
    }

    /**
     * Create a document synchronously (admin action, WP-CLI).
     *
     * @throws \Exception Gdy dokument nie powstał — wołający decyduje, co dalej.
     */
    public static function createDocumentNow(
        int $order_id,
        string $document_kind = 'vat',
        int $refund_id = 0,
        bool $forced = true
    ): void {
        Container::getInstance()->createInvoiceForOrder()->execute( $order_id, $document_kind, $refund_id, $forced );
    }

    /**
     * Payload the free plugin would send for this order, as a starting point.
     *
     * Rozszerzenie dostaje gotowego nabywcę, pozycje, stawki i walutę — i zmienia
     * tylko to, co odróżnia jego dokument od faktury VAT.
     *
     * @param array<string, mixed> $context Kontekst dokumentu: `kind`, `refund_id`.
     * @return array<string, mixed>
     */
    public static function basePayload( WC_Order $order, array $context = array() ): array
    {
        $mapper  = new InvoicePayloadMapper( self::settings() );
        $payload = $mapper->map( $order );

        $kind = isset( $context['kind'] ) ? sanitize_key( (string) $context['kind'] ) : '';

        if ( $kind !== '' ) {
            $payload['kind'] = $kind;
        }

        return $payload;
    }

    /**
     * Tax number recorded on the order, normalised, or an empty string.
     *
     * Rozszerzenie decydujące „paragon czy faktura" musi wiedzieć, czy kupujący
     * podał NIP. Klucz meta i jego normalizacja (checkout klasyczny, blokowy,
     * Moje konto, ekran zamówienia) to sprawa wtyczki bezpłatnej — i ma nią
     * zostać, bo zmieniała się już dwa razy.
     */
    public static function orderNip( WC_Order $order ): string
    {
        return OrderFields::nip( $order );
    }

    /**
     * Whether the buyer of the order is a business, by the shop's own rule.
     *
     * Rozszerzenie decydujące „paragon czy faktura" pyta o to samo, o co pyta
     * wtyczka bezpłatna — inaczej jedna strona widziała firmę, a druga konsumenta.
     */
    public static function isBusinessOrder( WC_Order $order ): bool
    {
        return Container::getInstance()->settings()->isB2bOrder( $order );
    }

    /**
     * Why the free plugin's rules would not issue a document for the order, or an empty string.
     *
     * Operacje masowe rozszerzenia działają „na polecenie", ale zamówienia
     * anulowanego czy zerowego i tak nie fakturują — tu dostają ten sam powód,
     * którego użyłaby automatyka.
     */
    public static function skipDecision( WC_Order $order ): string
    {
        if ( ! OrderStatusHelper::isInvoiceable( (string) $order->get_status() ) ) {
            return 'status_changed';
        }

        $settings = Container::getInstance()->settings();

        if ( (bool) $settings->get( 'automation', 'skip_zero', true ) && (float) $order->get_total() <= 0.0 ) {
            return 'zero_total';
        }

        return '';
    }

    /**
     * Whether an order in this status may still get a sales document.
     */
    public static function isInvoiceableStatus( string $status ): bool
    {
        return OrderStatusHelper::isInvoiceable( $status );
    }

    /**
     * Document kinds that are sales documents (the order gets one of them).
     *
     * @return array<int, string>
     */
    public static function salesKinds(): array
    {
        return CreateInvoiceForOrder::salesKinds();
    }

    /**
     * Wait with the document being built, without spending an attempt.
     *
     * Na przykład korekta, która musi poczekać na starszą korektę tego samego
     * zamówienia. Dokument wraca do kolejki po `$seconds` i po trzech dobach
     * czekania zostaje zgłoszony jako błąd.
     *
     * @throws DeferredException Zawsze — to jedyny sposób użycia tej metody.
     * @return never
     */
    public static function deferDocument( string $reason, int $seconds = 300 )
    {
        throw new DeferredException( esc_html( $reason ), $seconds ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- $seconds is an integer.
    }

    /**
     * Refuse to issue the document that is being built, without a retry.
     *
     * Rozszerzenie dowiaduje się dopiero w trakcie budowania payloadu, że nie ma
     * czego wystawiać — zwrot na zero, dokument bez faktury pierwotnej. Zwykły
     * wyjątek trafiłby na ścieżkę ponowień i wracał co kilka minut z tym samym
     * wynikiem; ten kończy sprawę, zapisuje powód przy dokumencie i milknie.
     *
     * @throws MappingException Zawsze — to jedyny sposób użycia tej metody.
     * @return never
     */
    public static function refuseDocument( string $reason )
    {
        // WPCS wymaga escapowania treści wyjątku: wtyczka pokazuje ją potem
        // przy dokumencie, a nie każdy wołający pamięta o `esc_html()`.
        throw new MappingException( esc_html( $reason ) );
    }

    /**
     * Query args that show a one-time notice on the screen the admin lands on.
     *
     * Rozszerzenie po akcji administratora przekierowuje z tymi argumentami —
     * treść nie jedzie w adresie, tylko w transiencie użytkownika.
     *
     * @param string $type    `success` albo `error`.
     * @param string $message Treść komunikatu.
     * @return array<string, string>
     */
    public static function noticeArgs( string $type, string $message ): array
    {
        return FlashNotice::queryArgs( $type, $message );
    }

    /**
     * Document kinds known to the admin screens, slug => label.
     *
     * @return array<string, string>
     */
    public static function documentKinds(): array
    {
        $kinds = array(
            'vat'        => __( 'VAT invoice', 'nestero-integration-for-fakturownia' ),
            'correction' => __( 'Correction', 'nestero-integration-for-fakturownia' ),
        );

        /**
         * Document kinds shown in filters and tables.
         *
         * Rozszerzenie dokładające proformy czy paragony rejestruje je tutaj —
         * inaczej lista Dokumentów pokazałaby surowy slug.
         *
         * @param array<string, string> $kinds Slug => etykieta.
         */
        return (array) apply_filters( 'nestero_fakt_document_kinds', $kinds );
    }
}

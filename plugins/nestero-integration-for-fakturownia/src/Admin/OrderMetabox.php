<?php

/**
 * Order metabox for invoice management.
 *
 * @package Nestero\Fakturownia\Admin
 */

declare(strict_types=1);

namespace Nestero\Fakturownia\Admin;

use Exception;
use Nestero\Fakturownia\Api;
use Nestero\Fakturownia\Application\EmailThrottle;
use Nestero\Fakturownia\Application\CreateInvoiceForOrder;
use Nestero\Fakturownia\Container;
use Nestero\Fakturownia\Domain\Validation\KsefInvoiceValidator;
use Nestero\Fakturownia\Infrastructure\Persistence\InvoiceRepository;
use Nestero\Fakturownia\Infrastructure\Queue\ActionSchedulerQueue;
use Nestero\Fakturownia\Integrations\Fakturownia\InvoicePayloadMapper;
use Nestero\Fakturownia\Integrations\Fakturownia\MappingException;
use Nestero\Fakturownia\Integrations\WooCommerce\OrderFields;
use Nestero\Fakturownia\Security\Capabilities;
use Nestero\Fakturownia\Security\Nonce;
use WC_Order;
use WC_Order_Refund;

/**
 * Renders the invoice metabox and handles manual order actions.
 */
final class OrderMetabox
{
    /**
     * Register hooks.
     */
    public function register(): void
    {
        add_action( 'add_meta_boxes', array( $this, 'addMetabox' ) );
        add_action( 'admin_init', array( $this, 'handleActions' ) );
    }

    /**
     * Register the metabox.
     */
    public function addMetabox(): void
    {
        $screen = function_exists( 'wc_get_page_screen_id' ) ? wc_get_page_screen_id( 'shop-order' ) : 'shop_order';

        add_meta_box(
            'nestero_fakt_invoice',
            __( 'Fakturownia', 'nestero-integration-for-fakturownia' ),
            array( $this, 'render' ),
            $screen,
            'side',
            'default'
        );
    }

    /**
     * Render metabox content.
     *
     * Ekran zamówienia na starym magazynie (wpisy) podaje `WP_Post`, a nie
     * `WC_Order`. Sztywny typ parametru wywracał przy nim całą kartę zamówienia.
     *
     * @param WC_Order|\WP_Post|mixed $post_or_order
     */
    public function render( $post_or_order ): void
    {
        $order = $post_or_order instanceof WC_Order
            ? $post_or_order
            : wc_get_order( $post_or_order instanceof \WP_Post ? $post_or_order->ID : (int) $post_or_order );

        if ( ! $order instanceof WC_Order ) {
            return;
        }

        $this->renderOrderWarnings( $order );

        $records = ( new InvoiceRepository() )->findAllByOrder( $order->get_id() );

        if ( count( $records ) === 0 ) {
            // Pusty stan uczy interfejsu: co się nie stało, dlaczego i co zrobić.
            echo '<div class="nestero-fakt-empty">';
            echo '<p class="nestero-fakt-empty__title">' . esc_html__( 'No invoice issued yet', 'nestero-integration-for-fakturownia' ) . '</p>';

            $this->renderSkipReason( $order );

            echo '<div class="nestero-fakt-doc__actions nestero-fakt-doc__actions--primary">';

            // Bez połączenia kliknięcie kończyło się pewnym błędem w kolejce kilka
            // minut później. Przycisk mówi to od razu i prowadzi tam, gdzie da się
            // coś z tym zrobić.
            if ( $this->isConnected() ) {
                // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- actionButton() returns escaped HTML.
                echo $this->actionButton( $order->get_id(), 'retry_invoice', __( 'Issue the invoice now', 'nestero-integration-for-fakturownia' ), 'button button-primary nestero-fakt-js-busy', array(), 'media-document' );
            } else {
                echo '<span class="button button-primary disabled" aria-disabled="true">' . esc_html__( 'Issue the invoice now', 'nestero-integration-for-fakturownia' ) . '</span>';
                echo '<p class="nestero-fakt-note nestero-fakt-note--warning">' . esc_html__( 'Connect Fakturownia first — without it no invoice can be issued.', 'nestero-integration-for-fakturownia' ) . ' <a href="' . esc_url( admin_url( 'admin.php?page=nestero-fakturownia-settings&tab=connection' ) ) . '">' . esc_html__( 'Connection settings', 'nestero-integration-for-fakturownia' ) . '</a></p>';
            }

            echo '</div>';
            echo '</div>';

            $this->renderExtensionActions( $order, $records );
            $this->renderFooter( $order );

            return;
        }

        foreach ( $records as $record ) {
            $this->renderRecord( $order, $record );
        }

        $this->renderRefundActions( $order, $records );
        $this->renderExtensionActions( $order, $records );
        $this->renderFooter( $order );
    }

    /**
     * Room for document actions added by an extension.
     *
     * Osobny hook od `..._refund_actions`, bo tamten strzela raz na zwrot i żyje
     * w sekcji zwrotów. Proforma czy dokument zaliczkowy nie mają ze zwrotami nic
     * wspólnego i potrzebują miejsca przy zamówieniu jako całości.
     *
     * @param array<int, array<string, mixed>> $records Dokumenty tego zamówienia.
     */
    private function renderExtensionActions( WC_Order $order, array $records ): void
    {
        /**
         * Akcje dokumentów dokładane przez rozszerzenie.
         *
         * @param WC_Order                         $order   Zamówienie.
         * @param array<int, array<string, mixed>> $records Dokumenty tego zamówienia.
         */
        do_action( 'nestero_fakt_order_metabox_actions', $order, $records );
    }

    /**
     * Render the shared metabox footer (order-level toggles and history).
     */
    private function renderFooter( WC_Order $order ): void
    {
        echo '<div class="nestero-fakt-metabox-footer">';
        $this->renderEmailOptOut( $order );
        $this->renderMiniLog( $order );
        echo '</div>';
    }

    /**
     * Explain why automation skipped this order (FR-O-02a).
     *
     * „Czemu faktura się nie wystawiła?" to najczęstsze pytanie do supportu —
     * odpowiedź ma być na karcie zamówienia, nie w logach.
     */
    private function renderSkipReason( WC_Order $order ): void
    {
        $settings = Container::getInstance()->settings();

        if ( ! $settings->isAutomationEnabled() ) {
            echo '<p class="description">' . esc_html__( 'Automatic invoicing is switched off in the settings.', 'nestero-integration-for-fakturownia' ) . '</p>';
            return;
        }

        $decision = $settings->invoiceDecision( $order );

        if ( $decision['allowed'] ) {
            $trigger_statuses = $settings->triggerStatuses();

            if ( ! in_array( $order->get_status(), $trigger_statuses, true ) ) {
                echo '<p class="description">' . esc_html__( 'The order has not reached a status that triggers an invoice yet.', 'nestero-integration-for-fakturownia' ) . '</p>';
            }

            return;
        }

        $message = sprintf(
            /* translators: %s = reason the invoice was skipped */
            __( 'Skipped — %s.', 'nestero-integration-for-fakturownia' ),
            OperationLabels::skipReason( $decision['reason'] )
        );

        echo '<p class="description"><span class="dashicons dashicons-info-outline"></span> ' . esc_html( $message ) . ' ';
        echo esc_html__( 'You can issue the invoice by hand below.', 'nestero-integration-for-fakturownia' ) . '</p>';
    }

    /**
     * Per-order email opt-out toggle (FR-E-08).
     */
    private function renderEmailOptOut( WC_Order $order ): void
    {
        // Przy wyłączonej wysyłce w ustawieniach przełącznik dla jednego
        // zamówienia niczego nie zmienia — zamiast niego mówimy, jak jest.
        if ( ! EmailDelivery::canSend( Container::getInstance()->settings()->emailChannel() ) ) {
            echo '<p class="nestero-fakt-metabox-footer__row nestero-fakt-muted">' . esc_html__( 'Invoice e-mails are switched off in the settings.', 'nestero-integration-for-fakturownia' ) . '</p>';

            return;
        }

        $opted_out = $order->get_meta( '_nestero_fakt_no_email', true ) === '1';

        echo '<p class="nestero-fakt-metabox-footer__row">';

        if ( $opted_out ) {
            echo '<span class="nestero-fakt-flag">' . esc_html__( 'E-mail switched off for this order', 'nestero-integration-for-fakturownia' ) . '</span> ';
        }

        $toggle_button = $this->actionButton(
            $order->get_id(),
            'toggle_no_email',
            $opted_out
                ? __( 'Switch back on', 'nestero-integration-for-fakturownia' )
                : __( 'Do not send an e-mail for this order', 'nestero-integration-for-fakturownia' ),
            'nestero-fakt-optout',
            array(),
            $opted_out ? 'email-alt' : 'email-alt2'
        );
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- actionButton() returns escaped HTML.
        echo $toggle_button;
        echo '</p>';
    }

    /**
     * Collapsed mini-log of the last operations for this order (FR-O-08).
     */
    private function renderMiniLog( WC_Order $order ): void
    {
        $entries = Container::getInstance()->logger()->findRecentForOrder( $order->get_id(), 10 );

        if ( count( $entries ) === 0 ) {
            return;
        }

        echo '<details class="nestero-fakt-minilog">';
        echo '<summary>' . esc_html(
            sprintf(
                /* translators: %d = number of log entries */
                _n( 'Operation history (%d)', 'Operation history (%d)', count( $entries ), 'nestero-integration-for-fakturownia' ),
                count( $entries )
            )
        ) . '</summary>';
        echo '<ul class="nestero-fakt-minilog__list">';

        foreach ( $entries as $entry ) {
            $op    = OperationLabels::describe( $entry );
            $msg   = sanitize_text_field( (string) ( $entry['message'] ?? '' ) );
            $level = sanitize_text_field( (string) ( $entry['level'] ?? 'info' ) );

            echo '<li class="nestero-fakt-minilog__item' . ( $level === 'error' ? ' is-error' : '' ) . '">';
            echo '<span class="nestero-fakt-minilog__op">' . esc_html( $op ) . '</span>';
            echo '<span class="nestero-fakt-minilog__time">' . AdminDate::html( (string) ( $entry['created_at'] ?? '' ) ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- AdminDate::html() escapes.

            if ( $msg !== '' ) {
                echo '<span class="nestero-fakt-minilog__msg">' . esc_html( $msg ) . '</span>';
            }

            echo '</li>';
        }

        echo '</ul></details>';
    }

    /**
     * Render proactive warnings about order data before any invoice action.
     */
    private function renderOrderWarnings( WC_Order $order ): void
    {
        $settings = Container::getInstance()->settings();
        $mapper   = new InvoicePayloadMapper( $settings->all() );

        try {
            $payload = $mapper->map( $order );
        } catch ( MappingException $e ) {
            // Błąd konfiguracji (np. brak mapowania stawki VAT) musi być widoczny
            // PRZED wystawieniem — inaczej admin dowiaduje się z kolejki (FR-O-06).
            echo '<div class="nestero-fakt-note nestero-fakt-note--error nestero-fakt-note--block">';
            echo '<p class="nestero-fakt-note__title">' . esc_html__( 'The current settings make issuing impossible', 'nestero-integration-for-fakturownia' ) . '</p>';
            echo '<p>' . esc_html( $e->getMessage() ) . '</p>';
            echo '<p><a href="' . esc_url( admin_url( 'admin.php?page=nestero-fakturownia-settings&tab=taxes' ) ) . '">' . esc_html__( 'Open the VAT settings', 'nestero-integration-for-fakturownia' ) . '</a></p>';
            echo '</div>';

            return;
        } catch ( Exception $e ) {
            return;
        }

        $warnings = ( new KsefInvoiceValidator() )->collectWarnings( $payload );

        if ( count( $warnings ) === 0 ) {
            return;
        }

        echo '<div class="nestero-fakt-note nestero-fakt-note--warning nestero-fakt-note--block">';
        echo '<p class="nestero-fakt-note__title">' . esc_html__( 'The order data may be rejected', 'nestero-integration-for-fakturownia' ) . '</p>';
        echo '<ul class="nestero-fakt-note__list">';

        foreach ( $warnings as $warning ) {
            echo '<li>' . esc_html( $warning ) . '</li>';
        }

        echo '</ul>';
        echo '</div>';
    }

    /**
     * @param array<string, mixed> $record
     */
    private function renderRecord( WC_Order $order, array $record ): void
    {
        $state       = sanitize_text_field( (string) ( $record['state'] ?? 'queued' ) );
        $number      = sanitize_text_field( (string) ( $record['document_number'] ?? '-' ) );
        $remote_id   = isset( $record['remote_id'] ) ? (int) $record['remote_id'] : null;
        $gov_status  = isset( $record['gov_status'] ) ? sanitize_text_field( (string) $record['gov_status'] ) : null;
        $source      = sanitize_text_field( (string) ( $record['source'] ?? 'plugin' ) );
        $is_external = $source === 'external';
        $kind        = sanitize_text_field( (string) ( $record['document_kind'] ?? 'vat' ) );
        $is_issued   = $remote_id !== null && in_array( $state, array( 'created', 'sent', 'paid' ), true );
        $base_url    = Container::getInstance()->settings()->apiBaseUrl();

        echo '<div class="nestero-fakt-doc">';

        // Nagłówek: rodzaj dokumentu i stan w jednej linii, numer jako to,
        // czego operator faktycznie szuka wzrokiem.
        echo '<div class="nestero-fakt-doc__head">';
        echo '<span class="nestero-fakt-doc__kind">' . esc_html( DocumentLabels::kind( $kind ) ) . '</span>';
        echo DocumentLabels::stateBadge( $state ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- stateBadge() escapes.
        echo '</div>';

        if ( $number !== '' && $number !== '-' ) {
            echo '<p class="nestero-fakt-doc__number">' . esc_html( $number ) . '</p>';
        } else {
            echo '<p class="nestero-fakt-doc__number nestero-fakt-doc__number--empty">' . esc_html__( 'No number assigned yet', 'nestero-integration-for-fakturownia' ) . '</p>';
        }

        $this->renderRecordMeta( $record, $state, $gov_status );

        if ( in_array( $state, array( 'queued', 'creating' ), true ) ) {
            echo '<p class="nestero-fakt-note nestero-fakt-note--info">' . esc_html__( 'The document is waiting in the queue or being issued. Refresh the page in a minute or two.', 'nestero-integration-for-fakturownia' ) . '</p>';
        }

        // Uwaga przy wystawionym dokumencie: zamówienie zmienione albo anulowane
        // po fakturze, rozjazd kwot. Dokument jest w porządku technicznie, ale
        // przestał opisywać sprzedaż — tego nie da się zobaczyć po stanie.
        if ( $is_issued && ! empty( $record['review_note'] ) ) {
            echo '<div class="nestero-fakt-note nestero-fakt-note--warning nestero-fakt-note--block">';
            echo '<p>' . esc_html( (string) $record['review_note'] ) . '</p>';
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- actionButton() returns escaped HTML.
            echo '<p>' . $this->actionButton( $order->get_id(), 'dismiss_review', __( 'Mark as checked', 'nestero-integration-for-fakturownia' ), 'nestero-fakt-js-busy', array( 'record_id' => (int) $record['id'] ), 'yes' ) . '</p>';
            echo '</div>';
        }

        if ( $is_issued && ( $record['email_skipped'] ?? '' ) === 'no_address' ) {
            echo '<p class="nestero-fakt-note nestero-fakt-note--warning">' . esc_html__( 'Not e-mailed: the order has no e-mail address. Add it to the billing details and send the invoice with the button below.', 'nestero-integration-for-fakturownia' ) . '</p>';
        }

        // Rozbieżność sum dokument vs zamówienie (FR-V-08c).
        // Bez osobnej uwagi, gdy rozjazd opisuje już notatka do sprawdzenia.
        if ( isset( $record['total_gross'] ) && $is_issued && $kind === 'vat' && empty( $record['review_note'] ) ) {
            $diff = round( abs( (float) $order->get_total() - (float) $record['total_gross'] ), 2 );

            if ( $diff >= 0.01 ) {
                echo '<p class="nestero-fakt-note nestero-fakt-note--warning">' . esc_html(
                    sprintf(
                        /* translators: 1: document total, 2: order total */
                        __( 'The document total (%1$s) differs from the order total (%2$s). Check the gross/net price setting.', 'nestero-integration-for-fakturownia' ),
                        number_format_i18n( (float) $record['total_gross'], 2 ),
                        number_format_i18n( (float) $order->get_total(), 2 )
                    )
                ) . '</p>';
            }
        }

        if ( $is_external ) {
            echo '<p class="nestero-fakt-note nestero-fakt-note--warning">' . esc_html__( 'This document was issued outside the plugin.', 'nestero-integration-for-fakturownia' ) . '</p>';
        }

        if ( ! empty( $record['last_error_message'] ) ) {
            echo '<p class="nestero-fakt-note nestero-fakt-note--error">' . esc_html( (string) $record['last_error_message'] ) . '</p>';
        }

        $record_args = array( 'record_id' => (int) $record['id'] );

        // Akcje w trzech warstwach: dokument (najczęstsze), operacje, strefa
        // nieodwracalna. Wcześniej wszystkie miały tę samą wagę, więc „Anuluj
        // fakturę" wyglądało tak samo zachęcająco jak „Pobierz PDF".
        if ( $remote_id !== null && ! empty( $record['pdf_token'] ) && $base_url !== '' ) {
            echo '<div class="nestero-fakt-doc__actions nestero-fakt-doc__actions--primary">';
            echo '<a href="' . esc_url( $base_url . '/invoice/' . $record['pdf_token'] . '.pdf' ) . '" target="_blank" rel="noopener noreferrer" class="button button-primary">';
            echo '<span class="dashicons dashicons-pdf" aria-hidden="true"></span> ' . esc_html__( 'Download PDF', 'nestero-integration-for-fakturownia' );
            echo '</a>';
            echo '</div>';

            // To jest wyjście z panelu, nie operacja na dokumencie — dlatego
            // link, nie kolejny prostokąt konkurujący z akcją główną.
            echo '<p class="nestero-fakt-linkout"><a href="' . esc_url( $base_url . '/invoices/' . $remote_id ) . '" target="_blank" rel="noopener noreferrer">';
            echo esc_html__( 'Open in Fakturownia', 'nestero-integration-for-fakturownia' );
            echo '<span class="dashicons dashicons-external" aria-hidden="true"></span>';
            echo '</a></p>';
        }

        echo '<div class="nestero-fakt-doc__actions">';

        if ( $state === 'needs_review' ) {
            $this->renderReviewActions( $order, $record, $kind );
        }

        if ( $state === 'failed' ) {
            $retry_button = $this->actionButton(
                $order->get_id(),
                'retry_invoice',
                __( 'Retry issuing', 'nestero-integration-for-fakturownia' ),
                'button button-primary nestero-fakt-js-busy',
                array(
                    'kind'      => $kind,
                    'refund_id' => (int) ( $record['refund_id'] ?? 0 ),
                ),
                'controls-repeat'
            );
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- actionButton() returns escaped HTML.
            echo $retry_button;
        }

        if ( $is_issued ) {
            $operations = array();

            // „Wyślij e-mail" przy wyłączonej wysyłce obiecywało maila, który po
            // cichu się nie wysyłał.
            if ( EmailDelivery::canSend( Container::getInstance()->settings()->emailChannel() ) ) {
                $operations[] = array( 'send_email', __( 'Send e-mail to the customer', 'nestero-integration-for-fakturownia' ), 'email-alt' );
            }

            $operations[] = array( 'refresh_status', __( 'Refresh from Fakturownia', 'nestero-integration-for-fakturownia' ), 'update' );

            if ( $state !== 'paid' ) {
                $operations[] = array( 'mark_paid', __( 'Mark as paid', 'nestero-integration-for-fakturownia' ), 'yes-alt' );
            }

            // Jeden zestaw z włosowymi liniami zamiast trzech osobnych ramek:
            // w wąskiej kolumnie panelu lista czyta się szybciej niż siatka
            // przycisków, a etykiety nie łamią się w połowie słowa.
            echo '<div class="nestero-fakt-opgroup">';

            foreach ( $operations as $operation ) {
                $button = $this->actionButton( $order->get_id(), $operation[0], $operation[1], 'nestero-fakt-opgroup__item nestero-fakt-js-busy', $record_args, $operation[2] );
                // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- actionButton() returns escaped HTML.
                echo $button;
            }

            echo '</div>';
        }

        echo '</div>';

        echo '<div class="nestero-fakt-doc__danger">';

        if ( $is_issued ) {
            $cancel_button = $this->actionButton(
                $order->get_id(),
                'cancel_invoice',
                __( 'Cancel invoice', 'nestero-integration-for-fakturownia' ),
                'nestero-fakt-danger-link',
                $record_args,
                '',
                array(
                    'data-nf-confirm'          => __( 'Fakturownia cancels the document. With KSeF this means a correction down to zero, and it cannot be undone.', 'nestero-integration-for-fakturownia' ),
                    'data-nf-confirm-title'    => __( 'Cancel this invoice?', 'nestero-integration-for-fakturownia' ),
                    'data-nf-confirm-label'    => __( 'Cancel the invoice', 'nestero-integration-for-fakturownia' ),
                    'data-nf-confirm-reason'   => __( 'Reason (optional, shown on the document)', 'nestero-integration-for-fakturownia' ),
                    'data-nf-confirm-tone'     => 'danger',
                    'data-nf-confirm-required' => '1',
                )
            );
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- actionButton() returns escaped HTML.
            echo $cancel_button;
        }

        if ( $remote_id !== null ) {
            $unlink_button = $this->actionButton(
                $order->get_id(),
                'unlink_invoice',
                __( 'Remove the link', 'nestero-integration-for-fakturownia' ),
                'nestero-fakt-danger-link',
                $record_args,
                '',
                array(
                    'data-nf-confirm'       => __( 'The document stays in Fakturownia untouched, but this order stops showing it. Use this only when the link is wrong.', 'nestero-integration-for-fakturownia' ),
                    'data-nf-confirm-title' => __( 'Remove the link to this document?', 'nestero-integration-for-fakturownia' ),
                    'data-nf-confirm-label' => __( 'Remove the link', 'nestero-integration-for-fakturownia' ),
                    'data-nf-confirm-tone'  => 'danger',
                )
            );
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- actionButton() returns escaped HTML.
            echo $unlink_button;
        }

        echo '</div>';
        echo '</div>';
    }

    /**
     * Choices for a document that waits for the shop owner.
     *
     * @param array<string, mixed> $record
     */
    private function renderReviewActions( WC_Order $order, array $record, string $kind ): void
    {
        $record_args = array( 'record_id' => (int) $record['id'] );
        $candidate   = isset( $record['candidate_remote_id'] ) ? (int) $record['candidate_remote_id'] : 0;
        $base_url    = Container::getInstance()->settings()->apiBaseUrl();

        echo '<div class="nestero-fakt-doc__actions nestero-fakt-doc__actions--primary">';

        if ( $candidate > 0 ) {
            if ( $base_url !== '' ) {
                echo '<p class="nestero-fakt-linkout"><a href="' . esc_url( $base_url . '/invoices/' . $candidate ) . '" target="_blank" rel="noopener noreferrer">';
                echo esc_html__( 'See the document found in Fakturownia', 'nestero-integration-for-fakturownia' );
                echo '<span class="dashicons dashicons-external" aria-hidden="true"></span></a></p>';
            }

            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- actionButton() returns escaped HTML.
            echo $this->actionButton( $order->get_id(), 'accept_candidate', __( 'It is this order — link it', 'nestero-integration-for-fakturownia' ), 'button button-primary nestero-fakt-js-busy', $record_args, 'admin-links' );
        }

        if ( $kind === 'vat' ) {
            $button = $this->actionButton(
                $order->get_id(),
                'issue_new',
                __( 'Issue a new invoice anyway', 'nestero-integration-for-fakturownia' ),
                'button nestero-fakt-js-busy',
                $record_args,
                'media-document',
                array(
                    'data-nf-confirm'       => __( 'The document found in Fakturownia stays untouched and this order gets its own invoice. Do this only when the document found belongs to another sale.', 'nestero-integration-for-fakturownia' ),
                    'data-nf-confirm-title' => __( 'Issue a new invoice?', 'nestero-integration-for-fakturownia' ),
                    'data-nf-confirm-label' => __( 'Issue a new invoice', 'nestero-integration-for-fakturownia' ),
                )
            );
        } else {
            $button = $this->actionButton(
                $order->get_id(),
                'retry_invoice',
                __( 'Try again', 'nestero-integration-for-fakturownia' ),
                'button nestero-fakt-js-busy',
                array(
                    'kind'      => $kind,
                    'refund_id' => (int) ( $record['refund_id'] ?? 0 ),
                ),
                'controls-repeat'
            );
        }

        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- actionButton() returns escaped HTML.
        echo $button;

        echo '</div>';
    }

    /**
     * Render the compact meta list (KSeF, retry counter) under the number.
     *
     * @param array<string, mixed> $record
     */
    private function renderRecordMeta( array $record, string $state, ?string $gov_status ): void
    {
        $rows     = array();
        $attempts = (int) ( $record['attempts'] ?? 0 );

        if ( $gov_status !== null && $gov_status !== '' ) {
            $rows[] = array( __( 'KSeF', 'nestero-integration-for-fakturownia' ), DocumentLabels::ksef( $gov_status ) );
        }

        if ( $attempts > 0 && in_array( $state, array( 'queued', 'creating', 'failed' ), true ) ) {
            $max    = (int) Container::getInstance()->settings()->get( 'automation', 'max_retries', 5 );
            $rows[] = array(
                __( 'Attempt', 'nestero-integration-for-fakturownia' ),
                /* translators: 1: attempt number, 2: max attempts */
                sprintf( __( '%1$d of %2$d', 'nestero-integration-for-fakturownia' ), $attempts, $max ),
            );
        }

        if ( count( $rows ) === 0 ) {
            return;
        }

        echo '<dl class="nestero-fakt-doc__meta">';

        foreach ( $rows as $row ) {
            echo '<dt>' . esc_html( $row[0] ) . '</dt>';
            echo '<dd>' . esc_html( $row[1] ) . '</dd>';
        }

        echo '</dl>';
    }

    /**
     * Render correction buttons for refunds without a correction invoice.
     *
     * @param array<int, array<string, mixed>> $corrections Dokumenty zamówienia, już wczytane przez `render()`.
     */
    private function renderRefundActions( WC_Order $order, array $corrections ): void
    {
        $refunds = $order->get_refunds();

        if ( count( $refunds ) === 0 ) {
            return;
        }

        $corrected_refund_ids = array();

        foreach ( $corrections as $record ) {
            $refund_id = (int) ( $record['refund_id'] ?? 0 );
            if ( $refund_id > 0 ) {
                $corrected_refund_ids[] = $refund_id;
            }
        }

        $uncorrected = 0;

        foreach ( $refunds as $refund ) {
            if ( ! $refund instanceof WC_Order_Refund ) {
                continue;
            }

            if ( in_array( $refund->get_id(), $corrected_refund_ids, true ) ) {
                continue;
            }

            ++$uncorrected;

            echo '<div class="nestero-fakt-doc nestero-fakt-doc--refund">';
            echo '<div class="nestero-fakt-doc__head">';
            /* translators: %d = refund id */
            echo '<span class="nestero-fakt-doc__kind">' . esc_html( sprintf( __( 'Refund #%d', 'nestero-integration-for-fakturownia' ), $refund->get_id() ) ) . '</span>';
            echo DocumentLabels::badge( __( 'No correction yet', 'nestero-integration-for-fakturownia' ), DocumentLabels::TONE_WARNING ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- badge() escapes.
            echo '</div>';

            /**
             * Miejsce na akcje dokładane przez wersję Pro — to ona wystawia korekty.
             *
             * @param WC_Order        $order  Zamówienie.
             * @param WC_Order_Refund $refund Zwrot bez korekty.
             */
            do_action( 'nestero_fakt_order_metabox_refund_actions', $order, $refund );

            echo '</div>';
        }

        // Jedna wskazówka na zamówienie, a nie pod każdym zwrotem z osobna.
        if ( $uncorrected > 0 ) {
            Upsell::renderInline(
                __( 'The Pro extension issues correction invoices for refunds.', 'nestero-integration-for-fakturownia' ),
                'order'
            );
        }
    }

    /**
     * Build an action button/link.
     *
     * @param array<string, int|string> $args       Parametry adresu akcji.
     * @param array<string, string>     $attributes Dodatkowe atrybuty (np. potwierdzenie).
     */
    private function actionButton( int $order_id, string $action, string $label, string $button_class = 'button button-secondary', array $args = array(), string $icon = '', array $attributes = array() ): string
    {
        $query = array( 'nestero_fakt_action' => $action );

        foreach ( $args as $key => $value ) {
            $query[ $key ] = is_int( $value ) ? $value : sanitize_text_field( (string) $value );
        }

        $url = add_query_arg( $query, OrderFields::editUrl( $order_id ) );
        $url = wp_nonce_url( $url, Nonce::ACTION_ORDER_ACTION . '_' . $action . '_' . $order_id, Nonce::FIELD_ORDER_ACTION );

        // Ikona jest dekoracją przy etykiecie tekstowej — czytnik ekranu ma
        // usłyszeć samą etykietę, nie nazwę piktogramu.
        $glyph = $icon === ''
            ? ''
            : '<span class="dashicons dashicons-' . esc_attr( $icon ) . '" aria-hidden="true"></span>';

        $extra = '';

        foreach ( $attributes as $name => $value ) {
            $extra .= ' ' . esc_attr( $name ) . '="' . esc_attr( $value ) . '"';
        }

        return '<a href="' . esc_url( $url ) . '" class="' . esc_attr( $button_class ) . '"' . $extra . '>' . $glyph . '<span>' . esc_html( $label ) . '</span></a>';
    }

    /**
     * Handle manual actions from the metabox.
     */
    public function handleActions(): void
    {
        if ( ! is_admin() || ! isset( $_GET['nestero_fakt_action'] ) ) {
            return;
        }

        $action = sanitize_text_field( wp_unslash( $_GET['nestero_fakt_action'] ) );

        if ( ! in_array( $action, array( 'retry_invoice', 'send_email', 'refresh_status', 'cancel_invoice', 'unlink_invoice', 'toggle_no_email', 'mark_paid', 'accept_candidate', 'issue_new', 'dismiss_review' ), true ) ) {
            return;
        }

        if ( ! isset( $_GET[ Nonce::FIELD_ORDER_ACTION ] ) ) {
            return;
        }

        // HPOS przekazuje identyfikator jako `id`, starszy ekran jako `post`.
        $order_id = isset( $_GET['id'] )
            ? absint( wp_unslash( $_GET['id'] ) )
            : ( isset( $_GET['post'] ) ? absint( wp_unslash( $_GET['post'] ) ) : 0 );

        if ( $order_id <= 0 ) {
            return;
        }
        $nonce = sanitize_text_field( wp_unslash( $_GET[ Nonce::FIELD_ORDER_ACTION ] ) );

        if ( ! wp_verify_nonce( $nonce, Nonce::ACTION_ORDER_ACTION . '_' . $action . '_' . $order_id ) ) {
            wp_die( esc_html__( 'The security check failed.', 'nestero-integration-for-fakturownia' ) );
        }

        if ( ! Capabilities::canManageInvoices() ) {
            wp_die( esc_html__( 'You are not allowed to do this.', 'nestero-integration-for-fakturownia' ) );
        }

        $kind      = isset( $_GET['kind'] ) ? sanitize_key( wp_unslash( $_GET['kind'] ) ) : 'vat';
        $refund_id = isset( $_GET['refund_id'] ) ? (int) $_GET['refund_id'] : 0;
        $record_id = isset( $_GET['record_id'] ) ? (int) $_GET['record_id'] : 0;

        // Rodzaj spoza słownika zakładałby wiersz dokumentu, którego nikt nie
        // umie zbudować — i który wisiałby w kolejce jako „błąd".
        if ( ! isset( Api::documentKinds()[ $kind ] ) ) {
            wp_die( esc_html__( 'Unknown document kind.', 'nestero-integration-for-fakturownia' ) );
        }

        try {
            switch ( $action ) {
                case 'retry_invoice':
                    $this->retryInvoice( $order_id, $kind, $refund_id );
                    break;
                case 'send_email':
                    $this->sendEmail( $this->recordOfOrder( $order_id, $record_id ) );
                    break;
                case 'refresh_status':
                    $this->refreshStatus( $this->recordOfOrder( $order_id, $record_id ) );
                    break;
                case 'cancel_invoice':
                    $reason = isset( $_GET['reason'] ) ? sanitize_text_field( wp_unslash( $_GET['reason'] ) ) : '';

                    // Anulowanie jest nieodwracalne (przy KSeF to korekta do
                    // zera). Bez znacznika potwierdzenia — skrypt się nie załadował
                    // albo ktoś otworzył link wprost — najpierw pytamy.
                    if ( ! isset( $_GET['nf_confirm'] ) ) {
                        $this->renderCancelConfirmation( $order_id, $record_id );
                    }

                    $this->cancelInvoice( $order_id, $this->recordOfOrder( $order_id, $record_id ), $reason );
                    break;
                case 'accept_candidate':
                    $this->acceptCandidate( $order_id, $this->recordOfOrder( $order_id, $record_id ) );
                    break;
                case 'issue_new':
                    $this->issueNew( $order_id, $this->recordOfOrder( $order_id, $record_id ) );
                    break;
                case 'dismiss_review':
                    $this->dismissReview( $order_id, $this->recordOfOrder( $order_id, $record_id ) );
                    break;
                case 'unlink_invoice':
                    $this->unlinkInvoice( $order_id, $this->recordOfOrder( $order_id, $record_id ) );
                    break;
                case 'toggle_no_email':
                    $this->toggleNoEmail( $order_id );
                    break;
                case 'mark_paid':
                    Container::getInstance()->markInvoiceAsPaid()->execute( $order_id, true, $record_id );
                    break;
            }

            $messages = array(
                'retry_invoice'    => __( 'The invoice is being issued. It will show up here within a few minutes.', 'nestero-integration-for-fakturownia' ),
                'send_email'       => __( 'The e-mail to the customer will be sent within a few minutes.', 'nestero-integration-for-fakturownia' ),
                'refresh_status'   => __( 'Document status refreshed.', 'nestero-integration-for-fakturownia' ),
                'mark_paid'        => __( 'Document marked as paid.', 'nestero-integration-for-fakturownia' ),
                'cancel_invoice'   => __( 'Document cancelled in Fakturownia.', 'nestero-integration-for-fakturownia' ),
                'unlink_invoice'   => __( 'Link removed. The document in Fakturownia is untouched.', 'nestero-integration-for-fakturownia' ),
                'toggle_no_email'  => __( 'The e-mail setting for this order has been changed.', 'nestero-integration-for-fakturownia' ),
                'accept_candidate' => __( 'The document from Fakturownia is now linked to this order.', 'nestero-integration-for-fakturownia' ),
                'issue_new'        => __( 'A new invoice is being issued. It will show up here within a few minutes.', 'nestero-integration-for-fakturownia' ),
                'dismiss_review'   => __( 'The note was cleared.', 'nestero-integration-for-fakturownia' ),
            );

            // Lista akcji jest zamknięta przez walidację na wejściu, więc każdy
            // klucz istnieje — brak zapasowego komunikatu jest tu zamierzony.
            $message = $messages[ $action ];
            $type    = 'success';
        } catch ( Exception $e ) {
            $message = $e->getMessage();
            $type    = 'error';
        }

        wp_safe_redirect(
            add_query_arg(
                FlashNotice::queryArgs( $type, $message ),
                OrderFields::editUrl( $order_id )
            )
        );
        exit;
    }

    /**
     * Retry invoice creation.
     */
    private function retryInvoice( int $order_id, string $kind, int $refund_id ): void
    {
        $repository = new InvoiceRepository();
        $record     = $repository->findByOrder( $order_id, $kind, $refund_id );

        // Pierwsze ręczne wystawienie idzie przez `enqueue()`, bo ono zakłada
        // wiersz w stanie „w kolejce". Bez niego metabox po przeładowaniu
        // wyglądał identycznie jak przed kliknięciem — jak zepsuty przycisk.
        if ( $record === null && $kind === 'vat' && $refund_id === 0 ) {
            Container::getInstance()->createInvoiceForOrder()->enqueue( $order_id, true );

            return;
        }

        // Dokument, który już istnieje w Fakturowni, nie wraca do kolejki —
        // ponowne wystawienie zrobiłoby z niego duplikat albo (przy dopasowaniu
        // po numerze zamówienia) oznaczyło własną fakturę jako obcą.
        if ( $record !== null && ! empty( $record['remote_id'] ) ) {
            throw new Exception( esc_html__( 'This document already exists in Fakturownia. Cancel it or remove the link to issue a new one.', 'nestero-integration-for-fakturownia' ) );
        }

        // Stary link (nonce żyje dobę) kliknięty w trakcie wystawiania zakładał
        // drugie zadanie dla dokumentu, który właśnie powstaje.
        if ( $record !== null && in_array( (string) $record['state'], array( 'queued', 'creating' ), true ) ) {
            $updated = strtotime( (string) $record['updated_at'] . ' UTC' );

            if ( $updated !== false && time() - $updated < 15 * MINUTE_IN_SECONDS ) {
                throw new Exception( esc_html__( 'This document is already being issued. Refresh the page in a minute or two.', 'nestero-integration-for-fakturownia' ) );
            }
        }

        if ( $record !== null ) {
            $repository->update(
                (int) $record['id'],
                array(
                    'state'              => 'queued',
                    'last_error_code'    => null,
                    'last_error_message' => null,
                )
            );
        }

        // Kliknięcie administratora jest rozkazem, nie sugestią — flaga jedzie
        // razem z zadaniem, bo w kolejce nie da się odtworzyć intencji.
        ( new ActionSchedulerQueue() )->schedule( 'nestero_fakt_create_invoice', array( $order_id, $kind, $refund_id, true ) );
    }

    /**
     * The document record, provided it belongs to the order the nonce was issued for.
     *
     * Nonce wiąże akcję z zamówieniem, ale identyfikator dokumentu przychodzi
     * osobno w adresie. Bez tej kontroli link z nonce zamówienia A anulował albo
     * odpinał dokument zamówienia B — i zapisywał to w historii zamówienia A.
     *
     * @return array<string, mixed>
     * @throws Exception Gdy dokumentu nie ma albo należy do innego zamówienia.
     */
    private function recordOfOrder( int $order_id, int $record_id ): array
    {
        $record = $record_id > 0 ? ( new InvoiceRepository() )->findById( $record_id ) : null;

        if ( $record === null || (int) $record['order_id'] !== $order_id ) {
            throw new Exception( esc_html__( 'This invoice was not recognised.', 'nestero-integration-for-fakturownia' ) );
        }

        return $record;
    }

    /**
     * Schedule email sending (throttled: 1/min per document).
     *
     * @param array<string, mixed> $record
     */
    private function sendEmail( array $record ): void
    {
        $record_id = (int) $record['id'];

        if ( ! EmailDelivery::canSend( Container::getInstance()->settings()->emailChannel() ) ) {
            throw new Exception( esc_html__( 'Invoice e-mails are switched off in the settings, so nothing was sent.', 'nestero-integration-for-fakturownia' ) );
        }

        if ( ! EmailThrottle::acquire( $record_id ) ) {
            throw new Exception( esc_html__( 'This document was sent less than a minute ago. Wait a moment before sending it again.', 'nestero-integration-for-fakturownia' ) );
        }

        ( new ActionSchedulerQueue() )->schedule( 'nestero_fakt_send_email', array( $record_id ) );
    }

    /**
     * Refresh the document status from the API (FR-O-07b).
     *
     * @param array<string, mixed> $record
     */
    private function refreshStatus( array $record ): void
    {
        if ( empty( $record['remote_id'] ) ) {
            throw new Exception( esc_html__( 'The invoice record has no document linked to it.', 'nestero-integration-for-fakturownia' ) );
        }

        Container::getInstance()->syncRemoteInvoice()->execute( (int) $record['remote_id'], (int) $record['id'] );
    }

    /**
     * Cancel the document in Fakturownia (FR: akcja „Anuluj fakturę").
     *
     * @param array<string, mixed> $record
     */
    private function cancelInvoice( int $order_id, array $record, string $reason ): void
    {
        $repository = new InvoiceRepository();
        $record_id  = (int) $record['id'];

        if ( empty( $record['remote_id'] ) ) {
            throw new Exception( esc_html__( 'The invoice record has no document linked to it.', 'nestero-integration-for-fakturownia' ) );
        }

        if ( $reason === '' ) {
            /* translators: %d = order id */
            $reason = sprintf( __( 'Cancelled from WooCommerce (order #%d)', 'nestero-integration-for-fakturownia' ), $order_id );
        }

        Container::getInstance()->provider()->cancelDocument( (int) $record['remote_id'], $reason );

        $repository->update(
            $record_id,
            array(
                'state'         => 'cancelled',
                'remote_status' => 'cancelled',
            )
        );

        Container::getInstance()->logger()->log(
            'invoice_cancelled',
            array( 'reason' => $reason ),
            $order_id,
            $record_id,
            (int) $record['remote_id'],
            'cancelled',
            null,
            null,
            1,
            null,
            null
        );
    }

    /**
     * Remove the local link only — the document in Fakturownia stays.
     *
     * @param array<string, mixed> $record
     */
    private function unlinkInvoice( int $order_id, array $record ): void
    {
        $repository = new InvoiceRepository();
        $record_id  = (int) $record['id'];

        $repository->delete( $record_id );

        Container::getInstance()->logger()->log(
            'invoice_unlinked',
            array( 'remote_id' => $record['remote_id'] ?? null ),
            $order_id,
            $record_id,
            isset( $record['remote_id'] ) ? (int) $record['remote_id'] : null,
            null,
            null,
            null,
            1,
            null,
            null
        );
    }

    /**
     * Ask for confirmation before cancelling, when the request did not carry it.
     *
     * @return never
     */
    private function renderCancelConfirmation( int $order_id, int $record_id )
    {
        $url = add_query_arg(
            array(
                'nestero_fakt_action'     => 'cancel_invoice',
                'record_id'               => $record_id,
                'nf_confirm'              => 1,
                Nonce::FIELD_ORDER_ACTION => wp_create_nonce( Nonce::ACTION_ORDER_ACTION . '_cancel_invoice_' . $order_id ),
            ),
            OrderFields::editUrl( $order_id )
        );

        $html  = '<h1>' . esc_html__( 'Cancel this invoice?', 'nestero-integration-for-fakturownia' ) . '</h1>';
        $html .= '<p>' . esc_html__( 'Fakturownia cancels the document. With KSeF this means a correction down to zero, and it cannot be undone.', 'nestero-integration-for-fakturownia' ) . '</p>';
        $html .= '<p><a class="button button-primary" href="' . esc_url( $url ) . '">' . esc_html__( 'Cancel the invoice', 'nestero-integration-for-fakturownia' ) . '</a> ';
        $html .= '<a class="button" href="' . esc_url( OrderFields::editUrl( $order_id ) ) . '">' . esc_html__( 'Go back', 'nestero-integration-for-fakturownia' ) . '</a></p>';

        wp_die( wp_kses_post( $html ), esc_html__( 'Cancel this invoice?', 'nestero-integration-for-fakturownia' ), array( 'response' => 200 ) );
    }

    /**
     * Link the document found in Fakturownia to a record waiting for review.
     *
     * @param array<string, mixed> $record
     */
    private function acceptCandidate( int $order_id, array $record ): void
    {
        $candidate = isset( $record['candidate_remote_id'] ) ? (int) $record['candidate_remote_id'] : 0;

        if ( (string) $record['state'] !== 'needs_review' || $candidate <= 0 ) {
            throw new Exception( esc_html__( 'There is no document to link for this order.', 'nestero-integration-for-fakturownia' ) );
        }

        $remote = Container::getInstance()->provider()->getDocument( $candidate );

        if ( empty( $remote['id'] ) ) {
            throw new Exception( esc_html__( 'Fakturownia returned no document data, so the local record was left unchanged.', 'nestero-integration-for-fakturownia' ) );
        }

        $status = sanitize_text_field( (string) ( $remote['status'] ?? 'issued' ) );

        ( new InvoiceRepository() )->update(
            (int) $record['id'],
            array(
                'remote_id'           => (int) $remote['id'],
                'document_number'     => isset( $remote['number'] ) ? sanitize_text_field( (string) $remote['number'] ) : null,
                'state'               => $status === 'paid' ? 'paid' : 'created',
                'source'              => 'external',
                'remote_status'       => $status,
                'pdf_token'           => isset( $remote['token'] ) ? sanitize_text_field( (string) $remote['token'] ) : null,
                'currency'            => isset( $remote['currency'] ) ? sanitize_text_field( (string) $remote['currency'] ) : null,
                'total_gross'         => isset( $remote['price_gross'] ) ? (float) $remote['price_gross'] : null,
                'gov_status'          => isset( $remote['gov_status'] ) ? sanitize_text_field( (string) $remote['gov_status'] ) : null,
                'gov_id'              => isset( $remote['gov_id'] ) ? sanitize_text_field( (string) $remote['gov_id'] ) : null,
                'issue_date'          => isset( $remote['issue_date'] ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $remote['issue_date'] ) === 1 ? (string) $remote['issue_date'] : null,
                'candidate_remote_id' => null,
                'last_error_code'     => null,
                'last_error_message'  => null,
            )
        );

        Container::getInstance()->logger()->log( 'invoice_linked_by_admin', array( 'remote_id' => (int) $remote['id'] ), $order_id, (int) $record['id'], (int) $remote['id'], 'created', null, null, 1, null, null );

        /** This action is documented in CreateInvoiceForOrder::afterIssued(). */
        do_action( 'nestero_fakt_invoice_created', $order_id, (int) $record['id'], (int) $remote['id'] );
    }

    /**
     * Issue a new invoice despite a document with the same order number.
     *
     * @param array<string, mixed> $record
     */
    private function issueNew( int $order_id, array $record ): void
    {
        $order = wc_get_order( $order_id );

        if ( ! $order instanceof WC_Order || (string) $record['state'] !== 'needs_review' ) {
            throw new Exception( esc_html__( 'This document is not waiting for a decision.', 'nestero-integration-for-fakturownia' ) );
        }

        // Decyzja jest zapisana przy zamówieniu: kolejne ponowienia nie mogą
        // wrócić do tego samego pytania.
        $order->update_meta_data( CreateInvoiceForOrder::SKIP_LEGACY_META, '1' );
        $order->save();

        $this->retryInvoice( $order_id, (string) $record['document_kind'], (int) $record['refund_id'] );
    }

    /**
     * Clear the review note of an issued document.
     *
     * @param array<string, mixed> $record
     */
    private function dismissReview( int $order_id, array $record ): void
    {
        ( new InvoiceRepository() )->update(
            (int) $record['id'],
            array(
                'review_code' => null,
                'review_note' => null,
            )
        );

        Container::getInstance()->logger()->log( 'review_dismissed', array( 'code' => $record['review_code'] ?? null ), $order_id, (int) $record['id'], null, null, null, null, 1, null, null );
    }

    /**
     * Toggle the per-order email opt-out flag.
     */
    private function toggleNoEmail( int $order_id ): void
    {
        $order = wc_get_order( $order_id );

        if ( ! $order instanceof WC_Order ) {
            throw new Exception( esc_html__( 'The order does not exist.', 'nestero-integration-for-fakturownia' ) );
        }

        if ( $order->get_meta( '_nestero_fakt_no_email', true ) === '1' ) {
            $order->delete_meta_data( '_nestero_fakt_no_email' );
        } else {
            $order->update_meta_data( '_nestero_fakt_no_email', '1' );
        }

        $order->save();
    }

    /**
     * Whether the shop has a subdomain and a token to issue with.
     */
    private function isConnected(): bool
    {
        $container = Container::getInstance();

        return $container->settings()->subdomain() !== '' && $container->credentials()->getToken() !== '';
    }
}

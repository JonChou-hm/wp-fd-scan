<?php

/**
 * Human-readable names for logged operations.
 *
 * @package Nestero\Fakturownia\Admin
 */

declare(strict_types=1);

namespace Nestero\Fakturownia\Admin;

/**
 * Translates internal operation slugs into language a shop owner reads.
 *
 * Historia operacji jest czytana przez osobę prowadzącą sklep, nie przez
 * autora wtyczki — `invoice_skipped` nic jej nie mówi, a przy pominiętej
 * fakturze to właśnie ona musi zdecydować, czy coś jest nie tak.
 */
final class OperationLabels
{
    /**
     * Label for a single operation slug.
     *
     * Nieznany slug wraca w postaci czytelnej (podkreślniki na spacje), więc
     * rozszerzenia i przyszłe operacje nigdy nie pokażą surowego kodu.
     */
    public static function label( string $operation ): string
    {
        $labels = self::map();
        $label  = $labels[ $operation ] ?? ucfirst( str_replace( '_', ' ', $operation ) );

        /**
         * Nazwa operacji na ekranie logów i w eksporcie.
         *
         * Rozszerzenie pisze do tego samego logu własne operacje (korekty,
         * licencja) i tu podaje ich nazwy — przetłumaczone jego text domain,
         * bez dopisywania ich do tej listy.
         *
         * @since 0.7.0 Kontrakt 1.4.
         *
         * @param string $label     Nazwa czytelna dla człowieka.
         * @param string $operation Kod operacji zapisany w logu.
         */
        return (string) apply_filters( 'nestero_fakt_operation_label', $label, $operation );
    }

    /**
     * Label enriched with the detail that makes the entry actionable.
     *
     * @param array<string, mixed> $entry Log row.
     */
    public static function describe( array $entry ): string
    {
        $operation = sanitize_text_field( (string) ( $entry['operation'] ?? '' ) );
        $label     = self::label( $operation );

        if ( $operation !== 'invoice_skipped' ) {
            return $label;
        }

        $context = $entry['context'] ?? '';
        $decoded = is_string( $context ) ? json_decode( $context, true ) : $context;
        $reason  = is_array( $decoded ) ? (string) ( $decoded['reason'] ?? '' ) : '';

        if ( $reason === '' ) {
            return $label;
        }

        return sprintf(
            /* translators: 1: operation name, 2: reason the invoice was skipped */
            __( '%1$s — %2$s', 'nestero-integration-for-fakturownia' ),
            $label,
            self::skipReason( $reason )
        );
    }

    /**
     * Why automation passed an order over.
     *
     * Współdzielone z metaboksem zamówienia, żeby ta sama decyzja nie była
     * opisywana w panelu na dwa różne sposoby.
     */
    public static function skipReason( string $reason ): string
    {
        $reasons = array(
            'mode_manual'    => __( 'manual mode', 'nestero-integration-for-fakturownia' ),
            'zero_total'     => __( 'a zero-value order', 'nestero-integration-for-fakturownia' ),
            'rule_b2b_only'  => __( 'the "business orders only" rule', 'nestero-integration-for-fakturownia' ),
            'rule_b2c_only'  => __( 'the "private orders only" rule', 'nestero-integration-for-fakturownia' ),
            'not_requested'  => __( 'the customer did not ask for an invoice', 'nestero-integration-for-fakturownia' ),
            'status_changed' => __( 'the order was cancelled or failed before the invoice was issued', 'nestero-integration-for-fakturownia' ),
            'automation_off' => __( 'automatic invoicing was switched off', 'nestero-integration-for-fakturownia' ),
        );

        return $reasons[ $reason ] ?? __( 'an automation rule', 'nestero-integration-for-fakturownia' );
    }

    /**
     * All known operations, for filter dropdowns.
     *
     * @return array<string, string>
     */
    public static function all(): array
    {
        return self::map();
    }

    /**
     * @return array<string, string>
     */
    private static function map(): array
    {
        return array(
            // Wystawianie.
            'invoice_created'               => __( 'Invoice issued', 'nestero-integration-for-fakturownia' ),
            'invoice_already_created'       => __( 'Invoice already existed', 'nestero-integration-for-fakturownia' ),
            'invoice_recovered'             => __( 'Invoice recovered after an error', 'nestero-integration-for-fakturownia' ),
            'invoice_reconciled'            => __( 'Linked a document from Fakturownia', 'nestero-integration-for-fakturownia' ),
            'invoice_skipped'               => __( 'Issuing skipped', 'nestero-integration-for-fakturownia' ),
            'invoice_lock_busy'             => __( 'Issuing was already in progress', 'nestero-integration-for-fakturownia' ),
            'totals_mismatch'               => __( 'Invoice total differs from the order total', 'nestero-integration-for-fakturownia' ),
            'invoice_needs_review'          => __( 'Waiting for your decision', 'nestero-integration-for-fakturownia' ),
            'invoice_linked_by_admin'       => __( 'Document linked by hand', 'nestero-integration-for-fakturownia' ),
            'oid_foreign_document'          => __( 'Ignored a document of another buyer', 'nestero-integration-for-fakturownia' ),
            'late_issue'                    => __( 'Invoice issued after the deadline', 'nestero-integration-for-fakturownia' ),
            'job_recovered'                 => __( 'Stuck document queued again', 'nestero-integration-for-fakturownia' ),
            'review_dismissed'              => __( 'Note marked as checked', 'nestero-integration-for-fakturownia' ),
            'order_changed_after_invoice'   => __( 'Order changed after the invoice', 'nestero-integration-for-fakturownia' ),
            'order_cancelled_after_invoice' => __( 'Order cancelled after the invoice', 'nestero-integration-for-fakturownia' ),
            'refund_without_correction'     => __( 'Refund without a correction', 'nestero-integration-for-fakturownia' ),
            'daily_digest'                  => __( 'Daily summary e-mail', 'nestero-integration-for-fakturownia' ),
            'site_confirmed'                => __( 'Store address confirmed', 'nestero-integration-for-fakturownia' ),

            // Cykl życia dokumentu.
            'invoice_marked_paid'           => __( 'Marked as paid', 'nestero-integration-for-fakturownia' ),
            'mark_paid_failed'              => __( 'Could not mark as paid', 'nestero-integration-for-fakturownia' ),
            'invoice_cancelled'             => __( 'Invoice cancelled', 'nestero-integration-for-fakturownia' ),
            'invoice_unlinked'              => __( 'Document link removed', 'nestero-integration-for-fakturownia' ),
            'invoice_synced'                => __( 'Refreshed the data from Fakturownia', 'nestero-integration-for-fakturownia' ),
            'sync_remote_failed'            => __( 'Could not refresh the data', 'nestero-integration-for-fakturownia' ),

            // E-mail.
            'email_sent'                    => __( 'Invoice e-mail sent', 'nestero-integration-for-fakturownia' ),
            'email_failed'                  => __( 'Invoice e-mail not sent', 'nestero-integration-for-fakturownia' ),
            'email_skipped'                 => __( 'E-mail sending skipped', 'nestero-integration-for-fakturownia' ),
            'email_recipients_truncated'    => __( 'Recipient list shortened', 'nestero-integration-for-fakturownia' ),
            'wc_email_attachment_failed'    => __( 'Could not attach the PDF to the e-mail', 'nestero-integration-for-fakturownia' ),

            // Klienci i połączenie.
            'client_resolve_failed'         => __( 'Could not match the customer', 'nestero-integration-for-fakturownia' ),
            'connection_check_failed'       => __( 'Connection check failed', 'nestero-integration-for-fakturownia' ),
            'http_request'                  => __( 'Request to Fakturownia', 'nestero-integration-for-fakturownia' ),
        );
    }
}

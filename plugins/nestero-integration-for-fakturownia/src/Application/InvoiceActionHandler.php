<?php

/**
 * Action Scheduler callback handler for invoice jobs.
 *
 * @package Nestero\Fakturownia\Application
 */

declare(strict_types=1);

namespace Nestero\Fakturownia\Application;

use Exception;
use Nestero\Fakturownia\Container;
use Nestero\Fakturownia\Infrastructure\Logging\Redactor;
use Nestero\Fakturownia\Infrastructure\Persistence\InvoiceRepository;
use Nestero\Fakturownia\Infrastructure\Queue\ActionSchedulerQueue;
use Nestero\Fakturownia\Infrastructure\Storage\TempPdf;
use Nestero\Fakturownia\Domain\Validation\KsefValidationException;
use Nestero\Fakturownia\Integrations\Fakturownia\AuthException;
use Nestero\Fakturownia\Integrations\Fakturownia\MappingException;
use Nestero\Fakturownia\Integrations\Fakturownia\RateLimitException;
use Nestero\Fakturownia\Integrations\Fakturownia\SiteMovedException;
use Nestero\Fakturownia\Integrations\Fakturownia\ValidationException;
use Throwable;

/**
 * Listens to Action Scheduler hooks and delegates to use cases.
 */
final class InvoiceActionHandler
{
    /**
     * Register Action Scheduler hooks.
     */
    public function register(): void
    {
        add_action( 'nestero_fakt_create_invoice', array( $this, 'createInvoice' ), 10, 4 );
        add_action( 'nestero_fakt_send_email', array( $this, 'sendEmail' ), 10, 3 );
        add_action( 'nestero_fakt_recover_stuck', array( $this, 'recoverStuck' ) );
        add_action( 'nestero_fakt_daily_digest', array( new DailyDigest(), 'send' ) );
        add_action( 'nestero_fakt_mark_paid', array( $this, 'markPaid' ), 10, 1 );
        add_action( 'nestero_fakt_sync_remote_invoice', array( $this, 'syncRemoteInvoice' ), 10, 2 );
        add_action( 'nestero_fakt_daily_connection_check', array( $this, 'dailyConnectionCheck' ) );
        add_action( ConnectionStatus::REFRESH_HOOK, array( $this, 'refreshConnectionStatus' ) );
        add_action( 'nestero_fakt_prune_logs', array( $this, 'pruneLogs' ) );
        add_action( 'nestero_fakt_sweep_temp_files', array( TempPdf::class, 'sweep' ) );
    }

    /**
     * Handle create invoice action.
     *
     * @param mixed $order_id
     * @param mixed $document_kind
     * @param mixed $refund_id
     * @param mixed $forced
     */
    public function createInvoice( $order_id, $document_kind = 'vat', $refund_id = 0, $forced = false ): void
    {
        $order_id      = (int) $order_id;
        $document_kind = (string) $document_kind;
        $refund_id     = (int) $refund_id;
        $forced        = (bool) $forced;

        $container = Container::getInstance();
        $service   = $container->createInvoiceForOrder();

        try {
            $service->execute( $order_id, $document_kind, $refund_id, $forced );
        } catch ( SiteMovedException $e ) {
            // Kopia sklepu: dokument czeka, aż administrator potwierdzi, że to
            // produkcja. Ponowienia co kilka minut niczego by nie zmieniły.
            $this->markFailed( $order_id, $document_kind, $refund_id, $e->getMessage(), $e->reason() );
        } catch ( NeedsReviewException $e ) {
            $this->markNeedsReview( $order_id, $document_kind, $refund_id, $e );
        } catch ( DeferredException $e ) {
            $this->defer( $order_id, $document_kind, $refund_id, $forced, $e );
        } catch ( AuthException $e ) {
            $this->markFailed( $order_id, $document_kind, $refund_id, $e->getMessage(), 'auth_failed' );
            // Do not retry auth errors; they will fail until credentials are fixed.
        } catch ( KsefValidationException $e ) {
            $this->markFailed( $order_id, $document_kind, $refund_id, $e->getMessage(), 'validation_failed' );
            // Do not retry validation errors; the merchant must fix the data.
        } catch ( ValidationException $e ) {
            // 422 z Fakturowni: te same dane dostaną tę samą odpowiedź.
            $this->markFailed( $order_id, $document_kind, $refund_id, $e->getMessage(), 'api_rejected' );
        } catch ( MappingException $e ) {
            $this->markFailed( $order_id, $document_kind, $refund_id, $e->getMessage(), 'config_error' );
            // Do not retry configuration errors; the merchant must fix settings.
        } catch ( RateLimitException $e ) {
            $this->markFailed( $order_id, $document_kind, $refund_id, $e->getMessage(), 'rate_limited' );
            $this->maybeRetry( $order_id, $document_kind, $refund_id, $e->retryAfter(), $forced );
        } catch ( Throwable $e ) {
            // Także błędy typów: odpowiedź API o nieoczekiwanym kształcie nie może
            // zostawić rekordu na zawsze w stanie „w trakcie tworzenia".
            $this->markFailed( $order_id, $document_kind, $refund_id, $e->getMessage() );
            $this->maybeRetry( $order_id, $document_kind, $refund_id, null, $forced );
        }
    }

    /**
     * Handle send email action.
     *
     * @param mixed $invoice_row_id
     * @param mixed $attempt        Numer próby; akcje sprzed 0.6.2 go nie niosą.
     * @param mixed $origin         `auto` po wystawieniu, `manual` z panelu (domyślnie).
     */
    public function sendEmail( $invoice_row_id, $attempt = 0, $origin = 'manual' ): void
    {
        $invoice_row_id = (int) $invoice_row_id;
        $attempt        = max( 0, (int) $attempt );
        $origin         = $origin === 'auto' ? 'auto' : 'manual';

        $container = Container::getInstance();
        $service   = $container->sendInvoiceEmail();

        try {
            $service->execute( $invoice_row_id, $origin === 'auto' );
        } catch ( Throwable $e ) {
            $delay = RetryPolicy::emailDelay( $attempt );

            // Zamówienie z rekordu dokumentu: bez niego nieudany mail nie
            // pojawiał się ani w filtrze logów po zamówieniu, ani w historii
            // na ekranie zamówienia — czyli tam, gdzie się go szuka.
            $record = $container->invoiceRepository()->findById( $invoice_row_id );

            $container->logger()->log(
                'email_failed',
                array(
                    'attempt'     => $attempt + 1,
                    'will_retry'  => $delay !== null,
                    'retry_after' => $delay,
                ),
                $record !== null ? (int) $record['order_id'] : null,
                $invoice_row_id,
                null,
                null,
                null,
                null,
                $attempt + 1,
                'email_failed',
                sanitize_text_field( $e->getMessage() )
            );

            if ( $delay !== null ) {
                $this->maybeRetrySend( $invoice_row_id, $attempt + 1, $delay, $origin );
            }
        }
    }

    /**
     * Handle mark invoice as paid action.
     *
     * @param mixed $order_id
     */
    public function markPaid( $order_id ): void
    {
        $order_id = (int) $order_id;

        $container = Container::getInstance();
        $service   = $container->markInvoiceAsPaid();

        try {
            $service->execute( $order_id );
        } catch ( Throwable $e ) {
            $container->logger()->log(
                'mark_paid_failed',
                array( 'error' => $e->getMessage() ),
                $order_id,
                null,
                null,
                'failed',
                null,
                null,
                1,
                'mark_paid_failed',
                $e->getMessage()
            );
        }
    }

    /**
     * Mark invoice record as failed.
     */
    private function markFailed( int $order_id, string $document_kind, int $refund_id, string $message, ?string $error_code = null ): void
    {
        // Treść wyjątków jest escapowana przy rzucaniu (wymóg WPCS), a przy
        // wyświetlaniu escapujemy ją drugi raz — bez dekodowania klient widział
        // „&amp;" zamiast „&".
        $message = Redactor::scrubText( wp_specialchars_decode( $message, ENT_QUOTES ) );

        $repository = new InvoiceRepository();
        $record     = $repository->findByOrder( $order_id, $document_kind, $refund_id );

        if ( $record === null ) {
            return;
        }

        $repository->update(
            (int) $record['id'],
            array(
                'state'              => 'failed',
                'last_error_code'    => $error_code ?? 'create_failed',
                'last_error_message' => sanitize_text_field( $message ),
            )
        );

        /**
         * Wystawianie faktury nie powiodło się.
         *
         * @param int    $order_id   Zamówienie.
         * @param string $error_code Kod błędu.
         * @param string $message    Komunikat.
         */
        do_action( 'nestero_fakt_invoice_failed', $order_id, $error_code ?? 'create_failed', sanitize_text_field( $message ) );
    }

    /**
     * Schedule a retry with exponential backoff.
     *
     * @param int|null $retry_after Odstęp narzucony przez API (nagłówek Retry-After).
     * @param bool     $forced      Czy pierwotne żądanie pochodziło od administratora.
     */
    private function maybeRetry( int $order_id, string $document_kind, int $refund_id, ?int $retry_after = null, bool $forced = false ): void
    {
        $repository = new InvoiceRepository();
        $record     = $repository->findByOrder( $order_id, $document_kind, $refund_id );

        if ( $record === null ) {
            return;
        }

        $settings = Container::getInstance()->settings();
        $delay    = RetryPolicy::createDelay(
            (int) $record['attempts'],
            (int) $settings->get( 'automation', 'max_retries', 5 ),
            $retry_after
        );

        if ( $delay === null ) {
            return;
        }

        $repository->update(
            (int) $record['id'],
            array( 'next_retry_at' => gmdate( 'Y-m-d H:i:s', time() + $delay ) )
        );

        // Bez unikalności: ta sama akcja właśnie się wykonuje, więc unikalne
        // ponowienie z identycznymi argumentami Action Scheduler by odrzucił.
        ( new ActionSchedulerQueue() )->scheduleLater(
            'nestero_fakt_create_invoice',
            $delay,
            array( $order_id, $document_kind, $refund_id, $forced ),
            false
        );
    }

    /**
     * Sync remote invoice data.
     *
     * @param mixed $remote_id
     * @param mixed $invoice_row_id
     */
    public function syncRemoteInvoice( $remote_id, $invoice_row_id ): void
    {
        $remote_id      = (int) $remote_id;
        $invoice_row_id = (int) $invoice_row_id;

        $container = Container::getInstance();
        $service   = $container->syncRemoteInvoice();

        try {
            $service->execute( $remote_id, $invoice_row_id );
        } catch ( Throwable $e ) {
            // Log and silently fail; webhook should be ack'd quickly.
            $container->logger()->log(
                'sync_remote_failed',
                array( 'error' => $e->getMessage() ),
                null,
                $invoice_row_id,
                $remote_id,
                'failed',
                null,
                null,
                1,
                'sync_failed',
                $e->getMessage()
            );
        }
    }

    /**
     * Schedule a retry for email sending.
     */
    private function maybeRetrySend( int $invoice_row_id, int $attempt, int $delay, string $origin = 'manual' ): void
    {
        ( new ActionSchedulerQueue() )->scheduleLater(
            'nestero_fakt_send_email',
            $delay,
            array( $invoice_row_id, $attempt, $origin ),
            false
        );
    }

    /**
     * Park a document for a decision of the shop owner.
     */
    private function markNeedsReview( int $order_id, string $document_kind, int $refund_id, NeedsReviewException $e ): void
    {
        $repository = new InvoiceRepository();
        $record     = $repository->findByOrder( $order_id, $document_kind, $refund_id );
        $message    = sanitize_text_field( Redactor::scrubText( wp_specialchars_decode( $e->getMessage(), ENT_QUOTES ) ) );

        if ( $record === null ) {
            return;
        }

        $repository->update(
            (int) $record['id'],
            array(
                'state'               => 'needs_review',
                'last_error_code'     => $e->reason(),
                'last_error_message'  => $message,
                'candidate_remote_id' => $e->candidateRemoteId(),
            )
        );

        Container::getInstance()->logger()->log(
            'invoice_needs_review',
            array(
                'reason'    => $e->reason(),
                'candidate' => $e->candidateRemoteId(),
            ),
            $order_id,
            (int) $record['id'],
            $e->candidateRemoteId(),
            'needs_review',
            null,
            null,
            (int) $record['attempts'],
            $e->reason(),
            $message
        );

        /** This action is documented in markFailed(). */
        do_action( 'nestero_fakt_invoice_failed', $order_id, $e->reason(), $message );
    }

    /**
     * Put the job back without spending an attempt.
     */
    private function defer( int $order_id, string $document_kind, int $refund_id, bool $forced, DeferredException $e ): void
    {
        $repository = new InvoiceRepository();
        $record     = $repository->findByOrder( $order_id, $document_kind, $refund_id );
        $message    = sanitize_text_field( wp_specialchars_decode( $e->getMessage(), ENT_QUOTES ) );

        if ( $record === null ) {
            return;
        }

        // Czekanie ma koniec: dokument, który przez trzy doby nie może powstać,
        // staje się błędem widocznym w panelu, a nie wiecznym „w kolejce".
        $created_at = strtotime( (string) $record['created_at'] . ' UTC' );

        if ( $created_at !== false && time() - $created_at > DeferredException::MAX_AGE ) {
            $this->markFailed( $order_id, $document_kind, $refund_id, $message, 'deferred_too_long' );

            return;
        }

        $repository->update(
            (int) $record['id'],
            array(
                'state'              => 'queued',
                'attempts'           => max( 0, (int) $record['attempts'] - 1 ),
                'last_error_code'    => 'deferred',
                'last_error_message' => $message,
                'next_retry_at'      => gmdate( 'Y-m-d H:i:s', time() + $e->delay() ),
            )
        );

        ( new ActionSchedulerQueue() )->scheduleLater(
            'nestero_fakt_create_invoice',
            $e->delay(),
            array( $order_id, $document_kind, $refund_id, $forced ),
            false
        );
    }

    /**
     * Requeue documents whose job vanished (process killed, queue cleared).
     *
     * Proces, który padł w trakcie (limit czasu hostingu, fatal), zostawiał
     * dokument „w trakcie" bez żadnego zadania w kolejce — na zawsze. Raz na
     * godzinę szukamy takich sierot i oddajemy je do kolejki z flagą, z jaką
     * zostały zlecone.
     */
    public function recoverStuck(): void
    {
        if ( ! function_exists( 'as_has_scheduled_action' ) ) {
            return;
        }

        $repository = new InvoiceRepository();
        $queue      = new ActionSchedulerQueue();

        foreach ( $repository->findStuck( 15 * MINUTE_IN_SECONDS, 100 ) as $record ) {
            $order_id  = (int) $record['order_id'];
            $kind      = (string) $record['document_kind'];
            $refund_id = (int) $record['refund_id'];
            $forced    = ! empty( $record['forced'] );

            $waiting = as_has_scheduled_action( 'nestero_fakt_create_invoice', array( $order_id, $kind, $refund_id, true ), ActionSchedulerQueue::GROUP )
                || as_has_scheduled_action( 'nestero_fakt_create_invoice', array( $order_id, $kind, $refund_id, false ), ActionSchedulerQueue::GROUP );

            if ( $waiting ) {
                continue;
            }

            $queue->schedule( 'nestero_fakt_create_invoice', array( $order_id, $kind, $refund_id, $forced ) );

            Container::getInstance()->logger()->log(
                'job_recovered',
                array(
                    'state'         => $record['state'],
                    'document_kind' => $kind,
                ),
                $order_id,
                (int) $record['id'],
                null,
                'queued',
                null,
                null,
                1,
                null,
                __( 'The document was waiting without a job in the queue (the process issuing it was probably stopped by the server). It was queued again.', 'nestero-integration-for-fakturownia' )
            );
        }
    }

    /**
     * Daily connection health check (FR-C-10).
     *
     * Po 3 kolejnych niepowodzeniach AdminNotices pokazuje ostrzeżenie
     * (licznik w opcji `nestero_fakt_connection_failures`).
     */
    public function dailyConnectionCheck(): void
    {
        $container = Container::getInstance();

        if ( $container->settings()->subdomain() === '' || $container->credentials()->getToken() === '' ) {
            return;
        }

        $status = $container->connectionStatus()->refresh();

        if ( ! empty( $status['ok'] ) ) {
            delete_option( 'nestero_fakt_connection_failures' );
            return;
        }

        $failures = (int) get_option( 'nestero_fakt_connection_failures', 0 ) + 1;
        update_option( 'nestero_fakt_connection_failures', $failures, false );

        $container->logger()->log(
            'connection_check_failed',
            array( 'consecutive_failures' => $failures ),
            null,
            null,
            null,
            null,
            null,
            null,
            1,
            'connection_check_failed',
            sanitize_text_field( (string) ( $status['message'] ?? '' ) )
        );
    }

    /**
     * Refresh the cached connection status in the background.
     */
    public function refreshConnectionStatus(): void
    {
        Container::getInstance()->connectionStatus()->refresh();
    }

    /**
     * Prune old logs.
     */
    public function pruneLogs(): void
    {
        ( new \Nestero\Fakturownia\Infrastructure\Logging\Logger() )->prune();
    }
}

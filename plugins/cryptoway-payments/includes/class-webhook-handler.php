<?php
/**
 * Cryptoway webhook handler.
 *
 * @package CryptowayPayment
 */

namespace CryptowayPayment;

defined( 'ABSPATH' ) || exit;

class WebhookHandler {

    /** Largest body that is read: everything below runs before the request is authenticated. */
    private const MAX_BODY_BYTES = 64 * 1024;

    public function handle( \WP_REST_Request $request ): \WP_REST_Response {

        $signature = (string) $request->get_header( 'x_signature' );
        $timestamp = (string) $request->get_header( 'x_timestamp' );
        $raw_body  = (string) $request->get_body();

        if ( strlen( $raw_body ) > self::MAX_BODY_BYTES ) {
            return $this->reply( 413, 'Body too large' );
        }

        if ( '' === $signature ) {
            return $this->reply( 400, 'Missing signature header' );
        }

        if ( '' === $timestamp || ! ctype_digit( ltrim( $timestamp, '-' ) ) || 0 === (int) $timestamp ) {
            return $this->reply( 400, 'Missing or invalid timestamp header' );
        }

        if ( '' === $raw_body ) {
            return $this->reply( 400, 'Empty body' );
        }

        $timestamp = (int) $timestamp;

        // Without a freshness check an intercepted "executed" webhook stays valid forever.
        $tolerance = (int) apply_filters( 'cryptoway_webhook_tolerance', Signature::WEBHOOK_TOLERANCE );
        $skew      = time() - $timestamp;

        if ( abs( $skew ) > $tolerance ) {
            $this->log( sprintf(
                'Webhook rejected: time skew %+d s over a %d s tolerance.',
                $skew,
                $tolerance
            ) );
            return $this->reply( 400, 'Stale timestamp' );
        }

        // Decoded to stdClass: the canonical string depends on the object/list distinction.
        $decoded = json_decode( $raw_body );

        if ( null === $decoded && JSON_ERROR_NONE !== json_last_error() ) {
            return $this->reply( 400, 'Invalid JSON' );
        }

        // No callback key yet: fetch it (at most every five minutes) and answer 503 so
        // Cryptoway re-delivers; a 401 would reject a notification that is only early.
        $callback_key = CallbackKey::for_webhook();

        if ( '' === $callback_key ) {
            $this->log( 'Webhook deferred: no callback key has been received from Cryptoway yet — replying 503 for re-delivery.' );
            return $this->reply( 503, 'Callback key not received yet, please retry' );
        }

        $verified = $this->verify( $signature, $timestamp, $decoded, $callback_key, $raw_body );

        if ( null === $verified ) {
            $this->log_rejection( $raw_body );
            return $this->reply( 401, 'Invalid signature' );
        }

        $payload = $this->extract_payload( $decoded );

        if ( ! is_array( $payload ) ) {
            return $this->reply( 400, 'Unexpected payload' );
        }

        $type = (string) ( $payload['type'] ?? '' );

        $this->log( sprintf(
            'Webhook accepted (canonicalisation: %s), type "%s", status "%s".',
            $verified,
            $type,
            (string) ( $payload['status'] ?? '' )
        ) );

        return match ( $type ) {
            'invoice' => $this->process_invoice( $payload, $signature ),
            'deposit' => $this->process_deposit( $payload, $signature ),
            default   => $this->reply( 200, 'Ignored: unknown type' ),
        };
    }

    /**
     * Verify the signature. The docs show the invoice webhook in a {"params","body"}
     * envelope and the deposit webhook flat, so both forms are accepted with the same key.
     *
     * @return string|null Name of the form that matched, or null.
     */
    private function verify( string $signature, int $timestamp, mixed $decoded, string $key, string $raw ): ?string {

        if ( Signature::verify( $signature, $timestamp, $decoded, $key ) ) {
            return 'body as received';
        }

        // A flat body wrapped in a params/body envelope.
        $is_wrapped = $decoded instanceof \stdClass
            && property_exists( $decoded, 'params' )
            && property_exists( $decoded, 'body' );

        if ( ! $is_wrapped ) {
            $wrapped         = new \stdClass();
            $wrapped->params = '';
            $wrapped->body   = $decoded;

            if ( Signature::verify( $signature, $timestamp, $wrapped, $key ) ) {
                return 'body in a params/body envelope';
            }
        } elseif ( Signature::verify( $signature, $timestamp, $decoded->body, $key ) ) {
            return 'nested body only';
        }

        return null;
    }

    /** The payload from the envelope or from a flat body. */
    private function extract_payload( mixed $decoded ): ?array {
        if ( $decoded instanceof \stdClass
            && property_exists( $decoded, 'params' )
            && property_exists( $decoded, 'body' ) ) {
            $decoded = $decoded->body;
        }

        $array = json_decode( wp_json_encode( $decoded ), true );

        return is_array( $array ) ? $array : null;
    }

    private function process_invoice( array $payload, string $signature ): \WP_REST_Response {

        $invoice_id     = (string) ( $payload['id'] ?? '' );
        $invoice_status = (string) ( $payload['status'] ?? '' );

        if ( '' === $invoice_id || '' === $invoice_status ) {
            return $this->reply( 400, 'Missing invoice id or status' );
        }

        try {
            $order = $this->find_order( $invoice_id, (string) ( $payload['external_id'] ?? '' ) );
        } catch ( \RuntimeException $e ) {
            $this->log( sprintf( 'Order lookup for invoice %s failed (%s) — replying 503 for re-delivery.', $invoice_id, $e->getMessage() ) );
            return $this->reply( 503, 'Order lookup failed, please retry' );
        }

        if ( ! $order ) {
            // The external_id is saved before the invoice is requested, so an order of this
            // store is always found by one of the two ids.
            $this->log( sprintf( 'No order for invoice %s — replying 404.', $invoice_id ) );
            return $this->reply( 404, 'Unknown invoice' );
        }

        $manager = new OrderManager( $order );

        $fingerprint = md5( 'invoice|' . $invoice_id . '|' . $invoice_status . '|' . $signature );
        if ( $manager->is_duplicate_event( $fingerprint ) ) {
            return $this->reply( 200, 'Already processed' );
        }

        // An invoice the order no longer follows: replaced by a newer one, or never saved
        // because the response to its creation was lost.
        if ( $manager->get_invoice_id() !== $invoice_id ) {
            $taken = $manager->take_over_invoice( $invoice_id, 'webhook' );

            if ( 'unknown' === $taken ) {
                return $this->reply( 503, 'Could not check the invoice with Cryptoway, please retry' );
            }

            $manager->remember_event( $fingerprint );

            return $this->reply( 200, 'adopted' === $taken ? 'ok' : 'Ignored: replaced invoice' );
        }

        // The invoice is read from the API for executed, expired and cancelled: the body has
        // neither the amount nor the coins on it. After the deadline a notification may
        // still say active or pending; expired appears slightly later.
        $closing = in_array( $invoice_status, [ 'expired', 'cancelled' ], true );
        $recheck = 'executed' === $invoice_status
            || $closing
            || ( in_array( $invoice_status, [ 'active', 'pending' ], true ) && $manager->deadline_has_passed() );

        $invoice = null;
        if ( $recheck ) {
            $fetched = ApiClient::from_settings()->get_invoice( $invoice_id );
            if ( ! is_wp_error( $fetched ) ) {
                $invoice = $fetched;

                // The API record outranks the body.
                if ( ! empty( $fetched['status'] ) ) {
                    $invoice_status = (string) $fetched['status'];
                }
            } elseif ( $closing ) {
                // Coins may be on the invoice; do not cancel on the claim alone.
                return $this->reply( 503, 'Could not check the invoice with Cryptoway, please retry' );
            } else {
                // Only lets a hold note say why the payment could not be checked.
                $manager->explain_read_failure( $fetched );
            }
        }

        if ( in_array( $invoice_status, [ 'expired', 'cancelled' ], true ) && ! OrderManager::invoice_took_money( $invoice ) ) {
            $previous = $manager->recover_previous_payment( 'webhook' );

            if ( 'unknown' === $previous ) {
                return $this->reply( 503, 'Could not check the invoice with Cryptoway, please retry' );
            }
            if ( 'adopted' === $previous ) {
                $manager->remember_event( $fingerprint );
                return $this->reply( 200, 'ok' );
            }
        }

        $manager->apply_invoice_status( $invoice_status, $invoice, 'webhook' );

        // Recorded only after the work succeeded, so a failed run is retried.
        $manager->remember_event( $fingerprint );

        return $this->reply( 200, 'ok' );
    }

    private function process_deposit( array $payload, string $signature ): \WP_REST_Response {

        $invoice_id     = (string) ( $payload['invoice']['id'] ?? '' );
        $external_id    = (string) ( $payload['external_id'] ?? '' );
        $deposit_status = (string) ( $payload['status'] ?? '' );

        // The documented deposit payload may have no invoice field, only external_id.
        try {
            $order = $this->find_order( $invoice_id, $external_id );
        } catch ( \RuntimeException $e ) {
            $this->log( sprintf( 'Order lookup for a deposit on invoice %s failed (%s) — replying 503 for re-delivery.', $invoice_id, $e->getMessage() ) );
            return $this->reply( 503, 'Order lookup failed, please retry' );
        }

        if ( ! $order ) {
            if ( '' === $invoice_id && '' === $external_id ) {
                // Not about an order, e.g. a payment to a permanent address.
                return $this->reply( 200, 'Ignored: no invoice or external id' );
            }
            return $this->reply( 404, 'Unknown invoice' );
        }

        $manager     = new OrderManager( $order );
        $fingerprint = md5( 'deposit|' . $deposit_status . '|' . $signature );

        // A deposit for an invoice the order no longer follows: its amount and hash must
        // not land on the current invoice.
        $superseded = '' !== $invoice_id
            ? $invoice_id !== $manager->get_invoice_id()
            : '' !== $external_id && '' !== $manager->get_external_id() && $external_id !== $manager->get_external_id();

        if ( $superseded ) {
            if ( $manager->is_duplicate_event( $fingerprint ) ) {
                return $this->reply( 200, 'Already processed' );
            }

            $taken = '' !== $invoice_id
                ? $manager->take_over_invoice( $invoice_id, 'webhook', $payload )
                : $manager->recover_previous_payment( 'webhook' );

            if ( 'unknown' === $taken ) {
                return $this->reply( 503, 'Could not check the invoice with Cryptoway, please retry' );
            }

            $manager->remember_event( $fingerprint );

            return $this->reply( 200, 'adopted' === $taken ? 'ok' : 'Ignored: replaced invoice' );
        }

        $manager->save_deposit_data( $payload );

        if ( $manager->is_duplicate_event( $fingerprint ) ) {
            return $this->reply( 200, 'Already processed' );
        }

        switch ( $deposit_status ) {
            case 'executed':
                // A deposit is one transfer, not a closed invoice: a partial payment is also
                // "executed". The order follows the invoice's state, read from the API.
                $invoice = '' !== $manager->get_invoice_id()
                    ? ApiClient::from_settings()->get_invoice( $manager->get_invoice_id() )
                    : null;

                $invoice_status = ( is_array( $invoice ) && ! empty( $invoice['status'] ) )
                    ? (string) $invoice['status']
                    : '';

                if ( '' === $invoice_status ) {
                    // Lookup failed: record the money without confirming; the scheduled check returns to it.
                    $manager->note_deposit_unconfirmed( is_wp_error( $invoice ) ? $invoice : null );
                    break;
                }

                $manager->apply_invoice_status(
                    $invoice_status,
                    is_array( $invoice ) ? $invoice : null,
                    'webhook'
                );

                if ( 'executed' !== $invoice_status ) {
                    // Coins that already cover the invoice mean only the gap before Cryptoway
                    // closes it, not an underpayment.
                    if ( $manager->invoice_is_covered( is_array( $invoice ) ? $invoice : null ) ) {
                        $manager->note_awaiting_confirmation();
                    } else {
                        $manager->note_partial_payment( is_array( $invoice ) ? $invoice : null );
                    }
                }
                break;

            case 'pending':
            case 'dirty_lock':
                $manager->apply_invoice_status( $deposit_status, null, 'webhook' );
                break;

            case 'cancelled':
                $order->add_order_note( __( 'Cryptoway: the incoming payment was cancelled.', 'cryptoway-payments' ) );
                break;
        }

        // Recorded only after the work succeeded; see remember_event().
        $manager->remember_event( $fingerprint );

        return $this->reply( 200, 'ok' );
    }

    /**
     * The order a notification is about: by invoice id (current or earlier), then by
     * external_id.
     *
     * @throws \RuntimeException When the database could not be asked.
     */
    private function find_order( string $invoice_id, string $external_id ): ?\WC_Order {
        $order = '' !== $invoice_id ? OrderManager::find_by_invoice_id( $invoice_id ) : null;

        if ( ! $order && '' !== $external_id ) {
            $order = OrderManager::find_by_external_id( $external_id );
        }

        return $order;
    }

    private function reply( int $status, string $message ): \WP_REST_Response {
        $key = $status >= 400 ? 'error' : 'status';
        return new \WP_REST_Response( [ $key => $message ], $status );
    }

    /**
     * Log a rejected webhook at most once a minute, with the body truncated: the endpoint
     * is public and the body is attacker-controlled.
     */
    private function log_rejection( string $raw_body ): void {

        $gate = 'cryptoway_bad_webhook_logged';

        if ( false !== get_transient( $gate ) ) {
            return;
        }

        set_transient( $gate, 1, MINUTE_IN_SECONDS );

        $raw_body = ApiClient::mask_secrets( $raw_body );
        $shown    = strlen( $raw_body ) > 1024
            ? substr( $raw_body, 0, 1024 ) . sprintf( '… (truncated, %d bytes total)', strlen( $raw_body ) )
            : $raw_body;

        $this->log( sprintf(
            'Webhook rejected: signature mismatch. Body: %s (further rejections are not logged for a minute)',
            $shown
        ) );
    }

    private function log( string $message ): void {
        if ( function_exists( 'wc_get_logger' ) ) {
            wc_get_logger()->info( '[Cryptoway webhook] ' . $message, [ 'source' => 'cryptoway-payments' ] );
        }
    }
}

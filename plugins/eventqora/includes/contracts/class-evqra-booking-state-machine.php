<?php
/**
 * Canonical booking lifecycle/state machine.
 *
 * Core owns the lifecycle contract. Payment providers and Pro workflows must
 * request transitions through this service instead of writing booking status
 * meta directly.
 */
if (!defined('ABSPATH')) { exit; }

final class EVQRA_Booking_State_Machine {
    private static $transaction_depth = 0;
    public const PENDING = 'pending';
    public const PENDING_PAYMENT = 'pending_payment';
    public const PAYMENT_REVIEW = 'payment_review';
    public const CONFIRMED = 'confirmed';
    public const CANCELLED = 'cancelled';
    public const EXPIRED = 'expired';
    public const REFUNDED = 'refunded';

    public static function statuses() {
        return [
            self::PENDING,
            self::PENDING_PAYMENT,
            self::PAYMENT_REVIEW,
            self::CONFIRMED,
            self::CANCELLED,
            self::EXPIRED,
            self::REFUNDED,
        ];
    }

    public static function transitions() {
        return [
            self::PENDING => [self::PENDING_PAYMENT, self::PAYMENT_REVIEW, self::CONFIRMED, self::CANCELLED, self::EXPIRED],
            self::PENDING_PAYMENT => [self::PAYMENT_REVIEW, self::CONFIRMED, self::CANCELLED, self::EXPIRED],
            self::PAYMENT_REVIEW => [self::CONFIRMED, self::CANCELLED, self::EXPIRED],
            self::CONFIRMED => [self::CANCELLED, self::REFUNDED],
            self::CANCELLED => [self::REFUNDED],
            self::EXPIRED => [],
            self::REFUNDED => [],
        ];
    }

    public static function normalize($status) {
        $status = sanitize_key((string) $status);
        return in_array($status, self::statuses(), true) ? $status : self::PENDING;
    }

    public static function can_transition($from, $to) {
        $from = self::normalize($from);
        $to = sanitize_key((string) $to);
        if ($from === $to) return true;
        $map = self::transitions();
        return in_array($to, $map[$from] ?? [], true);
    }

    /**
     * Transition a booking through the canonical lifecycle.
     *
     * The booking CPT remains the compatibility persistence layer for now;
     * Core's state service is the single authority for new transitions.
     */
    public static function transition($booking_id, $to, $context = []) {
        $booking_id = absint($booking_id);
        $to = sanitize_key((string) $to);

        if (!$booking_id || get_post_type($booking_id) !== 'evqra_booking') {
            return new WP_Error('invalid_booking', __('Invalid booking.', 'eventqora'), ['status' => 400]);
        }
        if (!in_array($to, self::statuses(), true)) {
            return new WP_Error('invalid_booking_status', __('Invalid booking status.', 'eventqora'), ['status' => 400]);
        }

        global $wpdb;
        $context = is_array($context) ? $context : [];

        // Do not assume this request owns the MySQL transaction. WordPress
        // shares one database connection across callbacks, so another plugin can
        // already have a transaction open. Use a savepoint when nested instead
        // of issuing START TRANSACTION/COMMIT against the outer transaction.

        $in_transaction = $wpdb->get_var('SELECT @@session.in_transaction');
        $savepoint = '';
        $owns_transaction = false;
        if ((int) $in_transaction === 1) {
            self::$transaction_depth++;
            $savepoint = 'evqra_booking_lifecycle_' . self::$transaction_depth;
            if (false === $wpdb->query($wpdb->prepare('SAVEPOINT %i', $savepoint))) {
                self::$transaction_depth--;
                $db_error = (string) $wpdb->last_error;
                return new WP_Error(
                    'transaction_failed',
                    __('Unable to establish the booking lifecycle savepoint.', 'eventqora'),
                    ['status'=>500,'db_error'=>$db_error]
                );
            }
        } else {

            if (false === $wpdb->query('START TRANSACTION')) {
                $db_error = (string) $wpdb->last_error;
                return new WP_Error(
                    'transaction_failed',
                    __('Unable to start the booking lifecycle transaction.', 'eventqora'),
                    ['status'=>500,'db_error'=>$db_error]
                );
            }
            $owns_transaction = true;
        }

        $rollback = static function () use ($wpdb, $owns_transaction, $savepoint) {
            if ($owns_transaction) {

                $wpdb->query('ROLLBACK');
            } elseif ($savepoint) {
                $wpdb->query($wpdb->prepare('ROLLBACK TO SAVEPOINT %i', $savepoint));
                $wpdb->query($wpdb->prepare('RELEASE SAVEPOINT %i', $savepoint));
            }
        };
        $commit = static function () use ($wpdb, $owns_transaction, $savepoint) {
            if ($owns_transaction) {

                return false !== $wpdb->query('COMMIT');
            }
            if ($savepoint) {
                return false !== $wpdb->query($wpdb->prepare('RELEASE SAVEPOINT %i', $savepoint));
            }
            return true;
        };

        try {

            $row = $wpdb->get_row($wpdb->prepare(
                'SELECT meta_id, meta_value FROM ' . $wpdb->postmeta . ' WHERE post_id=%d AND meta_key=%s ORDER BY meta_id ASC LIMIT 1 FOR UPDATE',
                $booking_id,
                '_evqra_booking_status'
            ));

            $locked_from = $row ? self::normalize($row->meta_value) : self::PENDING;
            if ($wpdb->last_error) {
                $db_error = (string) $wpdb->last_error;
                $rollback();
                if (self::$transaction_depth > 0 && $savepoint) self::$transaction_depth--;
                return new WP_Error('transaction_failed', __('Unable to read the booking lifecycle state.', 'eventqora'), ['status'=>500,'db_error'=>$db_error]);
            }
            if ($locked_from === $to) {
                if (!$commit()) {
                    $db_error = (string) $wpdb->last_error;
                    $rollback();
                    if (self::$transaction_depth > 0 && $savepoint) self::$transaction_depth--;
                    return new WP_Error('transaction_failed', __('Unable to commit the booking lifecycle state.', 'eventqora'), ['status'=>500,'db_error'=>$db_error]);
                }
                if (self::$transaction_depth > 0 && $savepoint) self::$transaction_depth--;
                return true;
            }
            if (!self::can_transition($locked_from, $to)) {
                $rollback();
                if (self::$transaction_depth > 0 && $savepoint) self::$transaction_depth--;
                return new WP_Error(
                    'invalid_booking_transition',
// translators: Placeholder values in this message are generated event-management data.
                    sprintf(__('Booking changed before this transition could be committed: %i to %2$s is not allowed.', 'eventqora'), $locked_from, $to),
                    ['status'=>409,'from'=>$locked_from,'to'=>$to]
                );
            }

            $updated = $row

                ? $wpdb->update($wpdb->postmeta, ['meta_value'=>$to], ['meta_id'=>(int)$row->meta_id], ['%s'], ['%d'])
                : $wpdb->insert($wpdb->postmeta, ['post_id'=>$booking_id,'meta_key'=>'_evqra_booking_status','meta_value'=>$to], ['%d','%s','%s']);
            if ($updated === false) {
                $db_error = (string) $wpdb->last_error;
                $rollback();
                if (self::$transaction_depth > 0 && $savepoint) self::$transaction_depth--;
                if (defined('WP_DEBUG') && WP_DEBUG && $db_error) {
        EVQRA_Core::debug_log( 'EventQora booking lifecycle state write failed: ' . $db_error);
                }
                return new WP_Error('transaction_failed', __('Unable to persist the booking state transition.', 'eventqora'), ['status'=>500]);
            }
            $from = $locked_from;
            if (!$commit()) {
                $db_error = (string) $wpdb->last_error;
                $rollback();
                if (self::$transaction_depth > 0 && $savepoint) self::$transaction_depth--;
                if (defined('WP_DEBUG') && WP_DEBUG && $db_error) {
        EVQRA_Core::debug_log( 'EventQora booking lifecycle commit failed: ' . $db_error);
                }
                return new WP_Error('transaction_failed', __('Unable to commit the booking state transition.', 'eventqora'), ['status'=>500]);
            }
        } catch (Throwable $e) {
            $rollback();
            if (self::$transaction_depth > 0 && $savepoint) self::$transaction_depth--;
            if (defined('WP_DEBUG') && WP_DEBUG) {
        EVQRA_Core::debug_log( 'EventQora booking lifecycle transaction exception: ' . $e->getMessage());
            }
            return new WP_Error('transaction_failed', __('Unable to persist the booking state transition.', 'eventqora'), ['status'=>500]);
        }

        do_action('evqra_booking_status_changed', $booking_id, $from, $to, $context);
        do_action('evqra_booking_status_' . $to, $booking_id, $from, $context);
        if (class_exists('EVQRA_Event_Bus')) {
            EVQRA_Event_Bus::dispatch_after_commit('booking.' . $to, ['booking_id'=>$booking_id,'from'=>$from,'to'=>$to,'context'=>$context], 'core', [], 'booking', $booking_id, 1);
        }
        return true;
    }

    public static function force_set_legacy($booking_id, $status) {
        $booking_id = absint($booking_id);
        $status = sanitize_key((string) $status);
        if (!$booking_id || !in_array($status, self::statuses(), true)) return false;
        update_post_meta($booking_id, '_evqra_booking_status', $status);
        return true;
    }
}
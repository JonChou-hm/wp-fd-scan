<?php

namespace SrwVendor\Core\Helpers;

/**
 * Refund request statuses.
 *
 * The flow is: the customer submits a request (REQUESTED); the shop accepts it
 * and asks for the goods back (AWAITING_RETURN); the goods arrive and are
 * inspected (VERIFYING); the shop settles the refund by whatever means it agreed
 * with the customer and records that it is done (COMPLETED). REFUSED ends the
 * flow at any point, and CANCELLED records that the customer called the
 * declaration off themselves.
 *
 * Note that COMPLETED is a record, not an action: the plugin never issues a
 * payment itself, because it cannot know how the customer wants to be refunded.
 */
class Statuses {
    const REQUESTED_STATUS = 'requested';

    const AWAITING_CUSTOMER_STATUS = 'awaiting_customer';

    const APPROVED_STATUS = 'approved';

    const AWAITING_RETURN_STATUS = 'awaiting_return';

    const VERIFYING_STATUS = 'verifying';

    const PROCESSING_STATUS = 'processing';

    const COMPLETED_STATUS = 'completed';

    const CANCELLED_STATUS = 'cancelled';

    const REFUSED_STATUS = 'refused';

    public static function get_statuses( $exclude = [] ) : array {
        $statuses = [
            self::REQUESTED_STATUS         => esc_html__( 'Requested', 'smart-refunds-returns-for-woocommerce' ),
            self::AWAITING_CUSTOMER_STATUS => esc_html__( 'Awaiting customer reply', 'smart-refunds-returns-for-woocommerce' ),
            self::APPROVED_STATUS          => esc_html__( 'Approved', 'smart-refunds-returns-for-woocommerce' ),
            self::AWAITING_RETURN_STATUS   => esc_html__( 'Awaiting return', 'smart-refunds-returns-for-woocommerce' ),
            self::VERIFYING_STATUS         => esc_html__( 'Checking returned items', 'smart-refunds-returns-for-woocommerce' ),
            self::PROCESSING_STATUS        => esc_html__( 'In progress', 'smart-refunds-returns-for-woocommerce' ),
            self::COMPLETED_STATUS         => esc_html__( 'Completed', 'smart-refunds-returns-for-woocommerce' ),
            self::CANCELLED_STATUS         => esc_html__( 'Cancelled by customer', 'smart-refunds-returns-for-woocommerce' ),
            self::REFUSED_STATUS           => esc_html__( 'Refused', 'smart-refunds-returns-for-woocommerce' ),
        ];
        if ( !empty( $exclude ) ) {
            foreach ( $exclude as $status ) {
                unset($statuses[$status]);
            }
        }
        return $statuses;
    }

    /**
     * @param string $status_key
     *
     * @return string
     */
    public static function get_status_label( string $status_key ) : string {
        $statuses = self::get_statuses();
        return $statuses[$status_key] ?? 'unknown';
    }

    /**
     * @return string[]
     */
    public static function get_all_statuses() : array {
        return [
            self::REQUESTED_STATUS,
            self::AWAITING_CUSTOMER_STATUS,
            self::APPROVED_STATUS,
            self::AWAITING_RETURN_STATUS,
            self::VERIFYING_STATUS,
            self::PROCESSING_STATUS,
            self::COMPLETED_STATUS,
            self::CANCELLED_STATUS,
            self::REFUSED_STATUS
        ];
    }

    /**
     * A closed return is read-only, so a stale form cannot overwrite a settled
     * case by accident.
     *
     * Staff can always reopen it, which moves the return to "In progress" - and
     * since notifications are now opt-out per change, a correction can still be
     * saved afterwards without the customer being e-mailed again.
     */
    public static function is_locked( string $status ) : bool {
        return in_array( $status, [self::COMPLETED_STATUS, self::CANCELLED_STATUS, self::REFUSED_STATUS], \true );
    }

    /**
     * Statuses that close the request, i.e. the customer can no longer act on it.
     *
     * A cancelled declaration counts as closed, but that does NOT bar the
     * customer from declaring again: the withdrawal right lasts for the whole
     * period, so the refund form is offered once more and each attempt leaves
     * its own record.
     *
     * @return string[]
     */
    public static function get_final_statuses() : array {
        return [self::COMPLETED_STATUS, self::CANCELLED_STATUS, self::REFUSED_STATUS];
    }

    /**
     * The short flow every build can run on its own.
     *
     * The customer declares (REQUESTED), the shop optionally approves
     * (APPROVED), then closes it as COMPLETED or REFUSED. CANCELLED belongs
     * here too, because cancelling is the customer's own withdrawal right.
     *
     * @return string[]
     */
    public static function get_core_statuses() : array {
        return [
            self::REQUESTED_STATUS,
            self::APPROVED_STATUS,
            self::COMPLETED_STATUS,
            self::CANCELLED_STATUS,
            self::REFUSED_STATUS
        ];
    }

    /**
     * Statuses staff can pick on the order screen.
     *
     * The intermediate workflow statuses are driven by request handlers
     * (AwaitingCustomer, AwaitingReturn, Verifying, Processing) that only exist
     * in the Pro build, so this build offers exactly the statuses it can
     * actually carry out.
     *
     * @return array<string, string>
     */
    public static function get_selectable_statuses() : array {
        return array_intersect_key( self::get_statuses(), array_flip( self::get_core_statuses() ) );
    }

    /**
     * Statuses in which the customer may still call the declaration off.
     *
     * Stops at AWAITING_RETURN on purpose: from that point the goods are on
     * their way back or already being inspected, so cancelling would leave the
     * shop holding items against no declaration.
     *
     * @return string[]
     */
    public static function get_cancellable_statuses() : array {
        return [self::REQUESTED_STATUS, self::AWAITING_CUSTOMER_STATUS, self::APPROVED_STATUS];
    }

    /**
     * Statuses that have a customer e-mail attached to them.
     *
     * Derived from the registered WooCommerce e-mail classes rather than being
     * listed by hand, so it cannot drift when an e-mail is added or removed -
     * the same lookup AbstractRequest::send_email() performs.
     *
     * @return string[]
     */
    public static function get_notifying_statuses() : array {
        if ( !function_exists( 'WC' ) || !\WC()->mailer() ) {
            return [];
        }
        $emails = \WC()->mailer()->get_emails();
        $notifying = [];
        foreach ( self::get_all_statuses() as $status ) {
            if ( isset( $emails['wpsp_srw_email_refund_' . $status] ) ) {
                $notifying[] = $status;
            }
        }
        return $notifying;
    }

}

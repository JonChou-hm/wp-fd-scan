<?php

declare(strict_types=1);

namespace Buckmerce\NelloPay\Payment;

use Buckmerce\NelloPay\Logging\Logger;
use Buckmerce\NelloPay\Persistence\DatabaseMutex;
use Buckmerce\NelloPay\Settings\Settings;

/**
 * Local checks of a payment attempt (MonitoringPolicy). Nello Pay cannot be asked for the
 * state of a checkout, so these checks never contact it and never decide that money did or
 * did not arrive: they record that a checkout was abandoned and tell the merchant when an
 * approved payment stays unconfirmed for too long.
 */
final class AttemptWatchdog
{
    public const RESULT_ABANDONED = 'abandoned';
    public const RESULT_OVERDUE = 'overdue';
    public const RESULT_NONE = 'none';

    public function __construct(
        private readonly OrderPaymentProjector $projector,
        private readonly PaymentAlerts $alerts,
        private readonly PaymentMonitor $monitor,
        private readonly Logger $logger,
        private readonly MerchantNotifier $notifier = new MerchantNotifier()
    ) {
    }

    /**
     * @throws \Buckmerce\NelloPay\Exception\PaymentAttemptBusyException When the order is being processed (retry later).
     */
    public function check(int $order_id, ?int $now = null): string
    {
        return DatabaseMutex::with(DatabaseMutex::payment_resource($order_id), function () use ($order_id, $now): string {
            $order = wc_get_order($order_id);
            if (! $order instanceof \WC_Order) {
                return self::RESULT_NONE;
            }
            $now ??= time();
            $state = (string) $order->get_meta(OrderMeta::PAYMENT_STATE, true);
            $result = self::RESULT_NONE;
            if (PaymentState::is_awaiting_customer($state) && MonitoringPolicy::abandonment_due(PaymentMonitor::last_activity($order), $now)) {
                $this->projector->transition($order, PaymentState::ABANDONED, array('source' => 'monitor', 'checkout_id' => (string) $order->get_meta(OrderMeta::CHECKOUT_ID, true)));
                $result = self::RESULT_ABANDONED;
            } elseif (
                PaymentState::PAYMENT_INITIATED === $state
                && 'yes' !== $order->get_meta(OrderMeta::OVERDUE_ALERTED, true)
                && MonitoringPolicy::confirmation_overdue(PaymentMonitor::time((string) $order->get_meta(OrderMeta::INITIATED_AT, true)), $now)
            ) {
                $this->report_overdue($order);
                $result = self::RESULT_OVERDUE;
            }
            $fresh = wc_get_order($order_id);
            if ($fresh instanceof \WC_Order) {
                $this->monitor->refresh($fresh, $now);
            }
            return $result;
        });
    }

    private function report_overdue(\WC_Order $order): void
    {
        $order->update_meta_data(OrderMeta::OVERDUE_ALERTED, 'yes');
        OrderPersistence::save($order, array(OrderMeta::OVERDUE_ALERTED => 'yes'));
        $this->alerts->add($order, PaymentAlerts::CONFIRMATION_OVERDUE);
        $order->add_order_note(__('Nello Pay: the customer approved this bank payment several days ago, but the funds have not been confirmed. Check the Nello Pay Merchant Portal and your bank account, then confirm or reject the payment here.', 'buckmerce-nellopay'));
        $this->notifier->send(
            $order,
            /* translators: %s: order number */
            sprintf(__('Bank payment for order #%s is still unconfirmed', 'buckmerce-nellopay'), $order->get_order_number()),
            sprintf(
                /* translators: %s: order number */
                __('The customer approved the bank payment for order #%s several days ago, but Nello Pay has not confirmed the funds. The order is still On hold. Check the Nello Pay Merchant Portal and your bank account, then open the order and confirm or reject the payment.', 'buckmerce-nellopay'),
                $order->get_order_number()
            )
        );
        $this->logger->log('warning', 'payment_confirmation_overdue', array('order_id' => $order->get_id(), 'checkout_id' => (string) $order->get_meta(OrderMeta::CHECKOUT_ID, true)));
    }

    /** Whether the order carries Nello Pay payment data (whatever its current payment method). */
    public static function is_buckmerce_order(\WC_Order $order): bool
    {
        return Settings::GATEWAY_ID === $order->get_payment_method() || '' !== (string) $order->get_meta(OrderMeta::PAYMENT_SNAPSHOT, true);
    }
}

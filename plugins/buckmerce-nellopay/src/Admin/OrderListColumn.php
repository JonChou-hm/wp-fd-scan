<?php

declare(strict_types=1);

namespace Buckmerce\NelloPay\Admin;

use Buckmerce\NelloPay\Payment\AttemptWatchdog;
use Buckmerce\NelloPay\Payment\OrderMeta;
use Buckmerce\NelloPay\Payment\PaymentState;

/**
 * "Pay by Bank" column in the WooCommerce orders list (HPOS and legacy). It makes payments
 * that wait for a decision of the merchant — manual review, a payment the bank stopped
 * reporting on — and payments whose funds are not confirmed yet impossible to overlook.
 */
final class OrderListColumn
{
    public const COLUMN = 'bmnp_payment';

    public function register(): void
    {
        add_filter('manage_woocommerce_page_wc-orders_columns', array($this, 'columns'));
        add_action('manage_woocommerce_page_wc-orders_custom_column', array($this, 'render_hpos'), 10, 2);
        add_filter('manage_edit-shop_order_columns', array($this, 'columns'));
        add_action('manage_shop_order_posts_custom_column', array($this, 'render_legacy'), 10, 2);
    }

    /**
     * @param array<string, string> $columns
     * @return array<string, string>
     */
    public function columns(array $columns): array
    {
        $result = array();
        foreach ($columns as $key => $label) {
            $result[$key] = $label;
            if ('order_status' === $key) {
                $result[self::COLUMN] = __('Pay by Bank', 'buckmerce-nellopay');
            }
        }
        if (! isset($result[self::COLUMN])) {
            $result[self::COLUMN] = __('Pay by Bank', 'buckmerce-nellopay');
        }
        return $result;
    }

    /** @param mixed $order */
    public function render_hpos(string $column, $order): void
    {
        if (self::COLUMN === $column && $order instanceof \WC_Order) {
            $this->render($order);
        }
    }

    public function render_legacy(string $column, int $post_id): void
    {
        if (self::COLUMN !== $column) {
            return;
        }
        $order = wc_get_order($post_id);
        if ($order instanceof \WC_Order) {
            $this->render($order);
        }
    }

    private function render(\WC_Order $order): void
    {
        if (! AttemptWatchdog::is_buckmerce_order($order)) {
            return;
        }
        [$label, $tone] = self::badge((string) $order->get_meta(OrderMeta::PAYMENT_STATE, true));
        if ('' === $label) {
            return;
        }
        echo '<mark class="order-status bmnp-list-badge bmnp-list-badge--' . esc_attr($tone) . '"><span>' . esc_html($label) . '</span></mark>';
    }

    /** @return array{string, string} label and tone */
    public static function badge(string $state): array
    {
        return match ($state) {
            PaymentState::NONTRACKABLE => array(__('Check bank account', 'buckmerce-nellopay'), 'critical'),
            PaymentState::MANUAL_REVIEW => array(__('Needs review', 'buckmerce-nellopay'), 'warning'),
            PaymentState::FAILED, PaymentState::CHECKOUT_REJECTED => array(__('Bank payment failed', 'buckmerce-nellopay'), 'failed'),
            PaymentState::CANCELLED => array(__('Bank payment cancelled', 'buckmerce-nellopay'), 'failed'),
            PaymentState::EXPIRED, PaymentState::ABANDONED => array(__('Bank payment not finished', 'buckmerce-nellopay'), 'failed'),
            PaymentState::PAYMENT_INITIATED => array(__('Awaiting funds', 'buckmerce-nellopay'), 'pending'),
            PaymentState::COMPLETED => array(__('Funds received', 'buckmerce-nellopay'), 'ok'),
            PaymentState::CHECKOUT_CREATING, PaymentState::CHECKOUT_UNCERTAIN, PaymentState::CHECKOUT_CREATED, PaymentState::CHECKOUT_STARTED, PaymentState::PAYMENT_CREATED => array(__('Awaiting customer', 'buckmerce-nellopay'), 'pending'),
            default => array('', ''),
        };
    }
}

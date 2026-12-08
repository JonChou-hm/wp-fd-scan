<?php

declare(strict_types=1);

namespace Buckmerce\NelloPay\Settings;

use Buckmerce\NelloPay\Logging\Logger;
use Buckmerce\NelloPay\NelloPay\NelloPayEnvironment;
use Buckmerce\NelloPay\Persistence\Installer;
use Buckmerce\NelloPay\Persistence\PaymentLockStore;

/**
 * Protects open payments from losing their only source of truth.
 *
 * Nello Pay reports the outcome of a payment through the webhook only, and the plugin accepts a
 * webhook request only with the configured webhook key. Removing that key while Production
 * payments are open (a checkout the customer may still pay, or an approved payment whose funds
 * are not confirmed) would make their outcome undetectable: the removal is refused, every
 * other setting is saved, and the merchant is told why. Replacing the key is always allowed —
 * it is how a leaked key is rotated — with a reminder to change it in the Merchant Portal at
 * once, because Nello Pay keeps redelivering refused updates for 7 days only. Open Sandbox
 * payments move no real money, so a removal is allowed with a warning.
 *
 * The guard runs on the option update itself, so the settings screen, the WooCommerce REST API
 * and WP-CLI are all covered.
 */
final class WebhookKeyGuard
{
    public const NOTICE_TRANSIENT = 'bmnp_webhook_guard_notice_';

    public const ALLOWED = 'allowed';
    public const BLOCKED = 'blocked';
    public const WARNING = 'warning';

    public function __construct(private readonly PaymentLockStore $locks = new PaymentLockStore())
    {
    }

    public function register(): void
    {
        add_filter('pre_update_option_' . Settings::OPTION, array($this, 'filter'), 10, 2);
        add_action('admin_notices', array($this, 'render_notice'));
    }

    /**
     * @param mixed $new
     * @param mixed $old
     * @return mixed
     */
    public function filter($new, $old)
    {
        if (! is_array($new) || ! is_array($old)) {
            return $new;
        }
        $decision = $this->evaluate(Settings::from_array($old), Settings::from_array($new));
        if (self::ALLOWED === $decision['result']) {
            return $new;
        }
        if (self::BLOCKED === $decision['result']) {
            $new['webhook_key'] = $old['webhook_key'] ?? '';
            ( new Logger() )->security('webhook_key_removal_blocked', array('open_payments' => $decision['payments']));
        }
        $this->remember_notice($decision);
        return $new;
    }

    /** @return array{result:string, payments:int, removed:bool} */
    public function evaluate(Settings $old, Settings $new): array
    {
        $allowed = array('result' => self::ALLOWED, 'payments' => 0, 'removed' => false);
        if (! $old->has_webhook_key() || hash_equals($old->webhook_key(), $new->webhook_key()) || ! Installer::schema_is_current()) {
            return $allowed;
        }
        $open = $this->locks->open_payments()['count'];
        if (0 === $open) {
            return $allowed;
        }
        $removed = ! $new->has_webhook_key();
        $production = $this->locks->open_payments(NelloPayEnvironment::PRODUCTION)['count'];
        return array(
            'result' => $removed && $production > 0 ? self::BLOCKED : self::WARNING,
            'payments' => $removed && $production > 0 ? $production : $open,
            'removed' => $removed,
        );
    }

    /** @param array{result:string, payments:int, removed:bool} $decision */
    private function remember_notice(array $decision): void
    {
        if (self::BLOCKED === $decision['result']) {
            $message = sprintf(
                /* translators: %d: number of open payments */
                __('The previous webhook key was kept: %d Production bank payment(s) are still open, and Nello Pay reports their outcome only through the webhook. Other settings were saved. You can replace the key at any time; remove it after the Nello Pay Health page shows no open payments.', 'buckmerce-nellopay'),
                $decision['payments']
            );
        } elseif ($decision['removed']) {
            $message = sprintf(
                /* translators: %d: number of open payments */
                __('Nello Pay: the webhook key was removed while %d Sandbox bank payment(s) are open. Their updates are refused from now on. Sandbox moves no real money.', 'buckmerce-nellopay'),
                $decision['payments']
            );
        } else {
            $message = sprintf(
                /* translators: %d: number of open payments */
                __('Nello Pay: the webhook key changed while %d bank payment(s) are open. Enter the new key in the Nello Pay Merchant Portal (Company settings → Webhook) now: until then their updates are refused, and an update is no longer redelivered after 7 days.', 'buckmerce-nellopay'),
                $decision['payments']
            );
        }
        if (defined('WP_CLI') && WP_CLI && class_exists('WP_CLI')) {
            \WP_CLI::warning($message);
        }
        // Settings are saved before the admin page renders, so the notice shows on the same screen.
        if (function_exists('get_current_user_id') && get_current_user_id() > 0) {
            set_transient(self::NOTICE_TRANSIENT . get_current_user_id(), array('type' => $decision['result'], 'message' => $message), 10 * MINUTE_IN_SECONDS);
        }
    }

    public function render_notice(): void
    {
        if (! current_user_can('manage_woocommerce')) {
            return;
        }
        $key = self::NOTICE_TRANSIENT . get_current_user_id();
        $notice = get_transient($key);
        if (! is_array($notice) || ! isset($notice['message'], $notice['type'])) {
            return;
        }
        delete_transient($key);
        echo '<div class="notice ' . esc_attr(self::BLOCKED === $notice['type'] ? 'notice-error' : 'notice-warning') . '"><p>' . esc_html((string) $notice['message']) . '</p></div>';
    }
}

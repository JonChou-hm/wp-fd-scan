<?php

declare(strict_types=1);

namespace Buckmerce\NelloPay\Background;

use Buckmerce\NelloPay\Container;
use Buckmerce\NelloPay\Persistence\Installer;
use Buckmerce\NelloPay\Persistence\PaymentLockStore;
use Buckmerce\NelloPay\Persistence\WebhookEventStore;
use Buckmerce\NelloPay\Settings\Settings;

/**
 * Action Scheduler integration. All actions are plugin-owned and grouped under
 * buckmerce-nellopay.
 *
 * Accepting new payments and maintaining existing ones are separate: disabling
 * the gateway only hides Pay by Bank at checkout. The recurring reconciliation keeps running
 * while the gateway accepts payments or there is real work: stored webhook updates that are
 * not applied yet, or payment attempts with a local check ahead. When none remains it stops;
 * an authenticated webhook is stored and applied at any time.
 */
final class Scheduler
{
    public const GROUP = 'buckmerce-nellopay';
    public const PROCESS_EVENTS_HOOK = 'buckmerce_nellopay_process_events';
    public const RECONCILE_HOOK = 'buckmerce_nellopay_reconcile';
    public const RECONCILE_CONTINUE_HOOK = 'buckmerce_nellopay_reconcile_continue';
    public const RECONCILE_INTERVAL = 15 * MINUTE_IN_SECONDS;

    /** @return list<string> */
    public static function hooks(): array
    {
        return array(self::PROCESS_EVENTS_HOOK, self::RECONCILE_HOOK, self::RECONCILE_CONTINUE_HOOK);
    }

    public function __construct(private readonly Container $container)
    {
    }

    public function register(): void
    {
        add_action(self::PROCESS_EVENTS_HOOK, array($this, 'run_event_processing'));
        add_action(self::RECONCILE_HOOK, array($this, 'run_reconciliation'));
        add_action(self::RECONCILE_CONTINUE_HOOK, array($this, 'run_reconciliation'));
        add_action('action_scheduler_init', array($this, 'ensure_recurring'));
    }

    /**
     * Whether the recurring reconciliation must run: the gateway accepts payments, or there is
     * operational work. "A payment once existed" is not work: finished payments need nothing more.
     */
    public static function maintenance_active(Settings $settings): bool
    {
        return $settings->enabled() || self::has_work(self::pending_work());
    }

    /**
     * Operational work that exists independently of the enabled switch. Indexed queries only.
     *
     * @return array{checks:int, events:bool}
     */
    public static function pending_work(): array
    {
        if (! Installer::schema_is_current()) {
            return array('checks' => 0, 'events' => false);
        }
        return array(
            'checks' => ( new PaymentLockStore() )->pending_checks(),
            // Includes updates deferred for a retry: the next run claims them when due.
            'events' => ( new WebhookEventStore() )->has_backlog(),
        );
    }

    /** @param array{checks:int, events:bool} $work */
    public static function has_work(array $work): bool
    {
        return $work['checks'] > 0 || $work['events'];
    }

    public function run_event_processing(): void
    {
        $result = $this->container->event_processing()->run();
        if ($result['more']) {
            self::enqueue_event_processing(MINUTE_IN_SECONDS);
        }
    }

    public function run_reconciliation(): void
    {
        if (! self::maintenance_active(Settings::load())) {
            return;
        }
        $result = $this->container->reconciliation()->run();
        if ($result['more'] && function_exists('as_has_scheduled_action') && ! as_has_scheduled_action(self::RECONCILE_CONTINUE_HOOK, array(), self::GROUP)) {
            as_schedule_single_action(time() + MINUTE_IN_SECONDS, self::RECONCILE_CONTINUE_HOOK, array(), self::GROUP, true);
        }
    }

    /** Called for every stored webhook update. Unique: a burst of updates is drained by one job. */
    public static function enqueue_event_processing(int $delay = 0): bool
    {
        if (! function_exists('as_schedule_single_action')) {
            return false;
        }
        if (as_has_scheduled_action(self::PROCESS_EVENTS_HOOK, array(), self::GROUP)) {
            return true;
        }
        return 0 !== as_schedule_single_action(time() + $delay, self::PROCESS_EVENTS_HOOK, array(), self::GROUP, true);
    }

    /**
     * Keeps the recurring reconciliation scheduled while maintenance is needed. Runs only in
     * admin, cron and WP-CLI requests so storefront requests pay no scheduling queries.
     */
    public function ensure_recurring(): void
    {
        if (! is_admin() && ! wp_doing_cron() && ! (defined('WP_CLI') && WP_CLI)) {
            return;
        }
        if (! function_exists('as_has_scheduled_action')) {
            return;
        }
        $scheduled = as_has_scheduled_action(self::RECONCILE_HOOK, array(), self::GROUP);
        if (! self::maintenance_active(Settings::load())) {
            if ($scheduled && function_exists('as_unschedule_all_actions')) {
                as_unschedule_all_actions(self::RECONCILE_HOOK, array(), self::GROUP);
            }
            return;
        }
        if (! $scheduled) {
            as_schedule_recurring_action(time() + self::RECONCILE_INTERVAL, self::RECONCILE_INTERVAL, self::RECONCILE_HOOK, array(), self::GROUP, true);
        }
    }

    /** Deactivation/uninstall: removes only plugin-owned actions. */
    public static function unschedule_all(): void
    {
        if (! function_exists('as_unschedule_all_actions')) {
            return;
        }
        foreach (self::hooks() as $hook) {
            as_unschedule_all_actions($hook, array(), self::GROUP);
        }
    }
}

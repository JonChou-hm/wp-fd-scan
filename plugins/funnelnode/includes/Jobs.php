<?php
declare(strict_types=1);

namespace FunnelNode;

defined('ABSPATH') || exit;

final class Jobs
{
    public const GROUP = 'funnelnode';

    public const HOOK_SEND_EMAIL             = 'funnelnode_send_email';
    public const HOOK_CLEANUP_SUBMISSIONS    = 'funnelnode_cleanup_submissions';

    public function register(): void
    {
        add_action('init', [self::class, 'schedule_recurring'], 20);
    }

    public static function schedule_recurring(): void
    {
        if (! function_exists('as_schedule_recurring_action')) {
            return;
        }

        if (false === as_next_scheduled_action(self::HOOK_CLEANUP_SUBMISSIONS, [], self::GROUP)) {
            as_schedule_recurring_action(
                time() + DAY_IN_SECONDS,
                DAY_IN_SECONDS,
                self::HOOK_CLEANUP_SUBMISSIONS,
                [],
                self::GROUP
            );
        }

        do_action('funnelnode_schedule_recurring');
    }

    public static function unschedule_all(): void
    {
        if (function_exists('as_unschedule_all_actions')) {
            as_unschedule_all_actions('', [], self::GROUP);
        }
    }
}

<?php
namespace OwnerTrail\Notify;
defined('OWNERTRAIL_TESTING') || defined('ABSPATH') || exit;

use OwnerTrail\Model\Event;
use OwnerTrail\Plugin;
use OwnerTrail\Storage\EventRepositoryInterface;
use OwnerTrail\Support\SettingsInterface;

/**
 * Serious findings by email within minutes. A request that detects a
 * high-severity finding sends one email when it ends, listing every serious
 * finding since the last alert, so a pass that finds many sends one email
 * and anything held back by the hourly limit goes in the next. Only when
 * email alerts are on; muted plugins never trigger it.
 */
final class UrgentAlert
{
    const MIN_GAP = 3600;
    /** One retry when an alert was held back by the gap, so it is late, never lost. */
    const RETRY_HOOK = 'ownertrail_urgent_retry';

    /** @var bool */
    private static $pending = false;
    /** @var bool */
    private static $hooked = false;

    public static function register(): void
    {
        // WpHooks spreads its arguments: the hook receives ($event, $snapshot).
        add_action('ownertrail_event_detected', static function ($event): void {
            if (!$event instanceof Event) {
                return;
            }
            $record = Plugin::instance()->state()->find($event->slug);
            self::take($event, $record !== null && $record->muted);
        }, 10, 1);
    }

    /**
     * Hand a finding over directly: code integrity findings are recorded
     * without the scan's ownertrail_event_detected hook, which promises a
     * plugin Snapshot that WordPress core and uploads do not have.
     */
    public static function take(Event $event, bool $muted): void
    {
        self::queue($event, $muted);
        if (self::$pending && !self::$hooked && function_exists('add_action')) {
            self::$hooked = true;
            add_action('shutdown', static function (): void {
                $plugin = Plugin::instance();
                self::flush($plugin->settings(), $plugin->events(), time());
            });
        }
    }

    public static function queue(Event $event, bool $muted): void
    {
        if (Event::serious($event->severity) && !$muted) {
            self::$pending = true;
        }
    }

    public static function retry(): void
    {
        self::$pending = true;
        $plugin = Plugin::instance();
        self::flush($plugin->settings(), $plugin->events(), time());
    }

    public static function reset(): void
    {
        self::$pending = false;
        self::$hooked = false;
    }

    /** A muted plugin raises no notifications, as the screen promises. */
    private static function muted(string $slug): bool
    {
        try {
            $record = Plugin::instance()->state()->find($slug);

            return $record !== null && $record->muted;
        } catch (\Throwable $e) {
            return false;
        }
    }

    public static function flush(SettingsInterface $settings, EventRepositoryInterface $events, int $now): bool
    {
        $last = (int) $settings->get('last_alert_at', 0);
        if (!self::$pending || !$settings->get('email_enabled', false)) {
            return false;
        }
        if ($now - $last < self::MIN_GAP) {
            if (function_exists('wp_schedule_single_event') && !wp_next_scheduled(self::RETRY_HOOK)) {
                wp_schedule_single_event($last + self::MIN_GAP + 60, self::RETRY_HOOK);
            }

            return false;
        }
        $to = (string) $settings->get('email_address', '');
        if ($to === '') {
            $list = array((string) get_option('admin_email', ''));
            if (class_exists('\OwnerTrail\Security\CodeLock') && function_exists('get_users')) {
                foreach (\OwnerTrail\Security\CodeLock::ownerIds() as $id) {
                    $user = get_userdata($id);
                    $list[] = $user ? (string) $user->user_email : '';
                }
            }
            $to = implode(',', array_unique(array_filter(array_map('trim', $list), static function ($email): bool {
                return $email !== '' && is_email($email) !== false;
            })));
        }
        if ($to === '') {
            return false;
        }
        $found = array_filter($events->unacknowledged(Event::SEVERITY_HIGH, 50), static function (Event $e) use ($last): bool {
            return $e->detectedAt > $last && !self::muted($e->slug);
        });
        if ($found === array()) {
            return false;
        }

        $lines = array(__('OwnerTrail found something that needs your attention:', 'ownertrail'), '');
        $autoUpdating = array();
        foreach ($found as $e) {
            $lines[] = '- ' . $e->slug . ': ' . wp_strip_all_tags($e->summary);
            if (\OwnerTrail\Security\AutoUpdates::warranted(array($e)) && \OwnerTrail\Security\AutoUpdates::isOn($e->slug)) {
                $autoUpdating[$e->slug] = true;
            }
        }
        $lines[] = '';
        $lines[] = __('Open this page and press "What should I do?" under each finding for plain steps:', 'ownertrail');
        $lines[] = admin_url('admin.php?page=ownertrail-events&open=1&severity=high');
        foreach (array_keys($autoUpdating) as $slug) {
            $lines[] = '';
            /* translators: %s: plugin slug */
            $lines[] = sprintf(__('WordPress will update %s by itself. To turn that off, open:', 'ownertrail'), $slug);
            $lines[] = add_query_arg(array('page' => 'ownertrail-detail', 'slug' => $slug), admin_url('admin.php'));
        }
        /**
         * Filters the lines of the urgent email before it is sent, so an
         * add-on can add detail (OwnerTrail Pro adds the changed code lines).
         * Plain text; every line is a string.
         *
         * @since 1.2.0
         *
         * @param string[] $lines
         * @param Event[]  $found the findings the email is about
         */
        $filtered = apply_filters('ownertrail_urgent_alert_lines', $lines, array_values($found));
        $lines = is_array($filtered) ? array_map('strval', $filtered) : $lines;
        /* translators: %s: site name */
        $subject = sprintf(__('[%s] OwnerTrail: a plugin needs your attention', 'ownertrail'), wp_specialchars_decode((string) get_bloginfo('name'), ENT_QUOTES));
        if (!wp_mail($to, $subject, implode("\n", $lines))) {
            return false;
        }
        $settings->set('last_alert_at', $now);
        self::$pending = false;

        return true;
    }
}

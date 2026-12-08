<?php
namespace OwnerTrail\Notify;
defined('OWNERTRAIL_TESTING') || defined('ABSPATH') || exit;

use OwnerTrail\Admin\Formatter;
use OwnerTrail\Model\Event;
use OwnerTrail\Plugin;
use OwnerTrail\Support\HooksInterface;
use OwnerTrail\Support\SettingsInterface;

final class EmailDigest
{
    const MIN_INTERVAL = 86400;

    public static function register(): void
    {
        add_action('ownertrail_daily_complete', array(self::class, 'maybeSend'), 10, 1);
    }

    /**
     * $plugin defaults to null and is guarded below, not because a caller
     * should ever omit it, but because this method is attached directly to
     * a public action hook (register(), above). Anything that fires
     * ownertrail_daily_complete without an argument -- another plugin, a stray
     * do_action('ownertrail_daily_complete') during debugging -- would otherwise
     * produce an ArgumentCountError fatal inside cron.
     */
    public static function maybeSend(?Plugin $plugin = null): bool
    {
        if ($plugin === null) {
            return false;
        }

        $settings = $plugin->settings();
        $now = time();

        $minSeverity = (string) $settings->get('notify_severity', Event::SEVERITY_HIGH);
        $candidates = $plugin->events()->unacknowledged($minSeverity, 50);

        $muted = array();
        foreach ($plugin->state()->all() as $record) {
            if ($record->muted) {
                $muted[] = $record->snapshot->slug;
            }
        }

        $events = self::selectEvents($settings, $candidates, $muted, $now);

        if ($events === array()) {
            return false;
        }

        $address = (string) $settings->get('email_address', '');
        if ($address === '') {
            $address = (string) get_option('admin_email');
        }
        if ($address === '') {
            return false;
        }

        // ownertrail_digest_recipients changes *who* gets the digest, never
        // *whether* it is sent -- the opt-in gate and 24h rate limit above
        // already decided that.
        $recipients = self::resolveRecipients($plugin->hooks(), $address);

        $sent = wp_mail(
            $recipients,
            self::subject($events),
            self::body($events),
            array('Content-Type: text/plain; charset=UTF-8')
        );

        if ($sent) {
            $settings->set('last_digest_at', $now);
        }

        return (bool) $sent;
    }

    /**
     * Pure decision: which of the given candidate events the digest should
     * report right now. Returns an empty array whenever the opt-in gate is
     * off, the 24h rate limit has not elapsed, or nothing survives the
     * acknowledged/muted/severity-floor/freshness filters.
     *
     * Deliberately takes SettingsInterface and plain arrays rather than a
     * Plugin: Plugin is final with a private service map and no injection
     * seam, so nothing built from it (a real, $wpdb-backed repository) can
     * be exercised in this test suite. This method is the whole decision,
     * extracted so it can be -- with ArraySettings and hand-built Event
     * objects, no repository or live WordPress install required.
     *
     * @param Event[]  $candidates Any severity, acknowledged or not; every
     *                             filter is applied here rather than relied
     *                             on from the caller.
     * @param string[] $mutedSlugs
     *
     * @return Event[]
     */
    public static function selectEvents(SettingsInterface $settings, array $candidates, array $mutedSlugs, int $now): array
    {
        if (!$settings->get('email_enabled', false)) {
            return array();
        }

        $lastSent = (int) $settings->get('last_digest_at', 0);
        // Daily cron drifts by minutes or hours; a strict 24 hours skipped every other day.
        if ($now - $lastSent < self::MIN_INTERVAL - 4 * 3600) {
            return array();
        }

        $floor = Event::severityRank((string) $settings->get('notify_severity', Event::SEVERITY_HIGH));
        // Serious findings up to the last urgent alert were already emailed by it.
        $lastAlert = (int) $settings->get('last_alert_at', 0);

        return array_values(array_filter($candidates, static function (Event $event) use ($mutedSlugs, $lastSent, $floor, $lastAlert) {
            return $event->acknowledgedAt === null
                && Event::severityRank($event->severity) >= $floor
                && !in_array($event->slug, $mutedSlugs, true)
                && $event->detectedAt > $lastSent
                && !(Event::serious($event->severity) && $event->detectedAt <= $lastAlert);
        }));
    }

    /**
     * Pure resolution of who receives the digest: the configured address
     * by default, subject to the ownertrail_digest_recipients filter. Every
     * candidate the filter returns survives only if is_email() accepts it;
     * if nothing does, the configured address is used regardless of what
     * the filter returned, so the digest is never silently dropped by a
     * misbehaving filter.
     *
     * Extracted as its own pure seam for the same reason selectEvents() is:
     * it can be exercised with RecordingHooks and a plain string, without a
     * live WordPress install.
     *
     * @return string[] Always at least one address.
     *
     * @since 1.0.0
     */
    public static function resolveRecipients(HooksInterface $hooks, string $configuredAddress): array
    {
        $filtered = $hooks->applyFilters('ownertrail_digest_recipients', array($configuredAddress));

        $valid = array();
        foreach ((array) $filtered as $candidate) {
            if (is_string($candidate) && is_email($candidate)) {
                $valid[] = $candidate;
            }
        }

        return $valid === array() ? array($configuredAddress) : $valid;
    }

    /** @param Event[] $events */
    private static function subject(array $events): string
    {
        return sprintf(
            /* translators: 1: site name, 2: number of findings */
            __('[%1$s] OwnerTrail: %2$d new finding(s)', 'ownertrail'),
            wp_specialchars_decode((string) get_bloginfo('name'), ENT_QUOTES),
            count($events)
        );
    }

    /** @param Event[] $events */
    private static function body(array $events): string
    {
        $lines = array(
            __('OwnerTrail found the following on your site:', 'ownertrail'),
            '',
        );

        foreach ($events as $event) {
            $lines[] = sprintf(
                '- [%s] %s: %s',
                strtoupper($event->severity),
                $event->slug,
                // describe() returns pre-escaped HTML by contract; this line
                // deliberately reverses that (strips tags, then decodes
                // entities) to get back the plain committer names and commit
                // text describe() escaped, because this message body is
                // plain text, not HTML. That un-escaping is safe ONLY
                // because maybeSend() above pins this message to
                // Content-Type: text/plain and nothing here is ever rendered
                // as HTML. If this digest is ever changed to send HTML mail,
                // this line must go -- decoding these entities back out and
                // mailing the result as HTML would hand an attacker-
                // controlled committer name or commit message a live XSS
                // vector in the recipient's mail client.
                html_entity_decode(wp_strip_all_tags(Formatter::describe($event)), ENT_QUOTES, 'UTF-8')
            );
        }

        $lines[] = '';
        $lines[] = __('Review them here:', 'ownertrail');
        $lines[] = add_query_arg(array('page' => 'ownertrail-events', 'open' => '1'), admin_url('admin.php'));

        return implode("\n", $lines);
    }
}

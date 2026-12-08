<?php
namespace OwnerTrail\Admin;
defined('OWNERTRAIL_TESTING') || defined('ABSPATH') || exit;

use OwnerTrail\Model\Event;
use OwnerTrail\Plugin;

/**
 * "What OwnerTrail Pro would have done", shown only on OwnerTrail's own
 * screens, only beside a real finding on this site, only while Pro is not
 * installed, and dismissible for good. Nothing in free is locked, limited or
 * time-boxed by it (wordpress.org guideline 5): it only says what the add-on
 * would have done about what just happened here.
 */
final class ProMoments
{
    const DISMISSED_META = 'ownertrail_pro_notes_dismissed';
    const ACTION_DISMISS = 'ownertrail_dismiss_pro_note';
    const KEYS = array('hold', 'restore', 'developer', 'cleanup', 'service');
    /** Decodeinfy's hands-on cleanup service (1.3.8). The link carries nothing about the site. */
    const SERVICE_URL = 'https://ownertrail.decodeinfy.in/cleanup/';
    const OWNERSHIP_RULES = array('R1', 'R2', 'R3');
    /** Updates free OwnerTrail does not hold, and Pro would (1.3.6). */
    const PRO_ONLY_HOLD_RULES = array('R3');

    public static function register(): void
    {
        add_action('admin_post_' . self::ACTION_DISMISS, array(self::class, 'handleDismiss'));
    }

    /** Pro removes its features from the locked list once it is installed. */
    public static function proActive(): bool
    {
        // lockedFeatures() is keyed by feature: Pro's are missing once it is installed.
        return !array_key_exists('quarantine', Menu::lockedFeatures());
    }

    public static function note(string $key, string $text): string
    {
        if (!in_array($key, self::KEYS, true) || self::proActive() || in_array($key, self::dismissed(), true)) {
            return '';
        }
        $url = wp_nonce_url(add_query_arg(array('action' => self::ACTION_DISMISS, 'note' => $key), admin_url('admin-post.php')), self::ACTION_DISMISS . '_' . $key);

        return sprintf(
            '<div class="ownertrail-pro-moment">%1$s<p>%2$s</p><a class="ownertrail-pro-moment-dismiss" href="%3$s">%4$s</a></div>',
            PaidFeatures::badge(PaidFeatures::PRO),
            esc_html($text),
            esc_url($url),
            esc_html__('Dismiss', 'ownertrail')
        );
    }

    /** @param Event[] $events a plugin's findings */
    public static function holdWarranted(array $events): bool
    {
        foreach ($events as $event) {
            if ($event instanceof Event && $event->severity === Event::SEVERITY_HIGH && in_array($event->ruleId, self::OWNERSHIP_RULES, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * A new administrator appeared (an open access finding): often a
     * developer being let in, which is what Pro's developer access is for.
     *
     * @param Event[] $events access findings
     */
    public static function accessWarranted(array $events): bool
    {
        foreach ($events as $event) {
            if ($event instanceof Event && $event->ruleId === \OwnerTrail\Security\AccessWatch::RULE && $event->acknowledgedAt === null
                && isset($event->detail['kind']) && $event->detail['kind'] === \OwnerTrail\Security\AccessWatch::NEW_ADMIN) {
                return true;
            }
        }

        return false;
    }

    /**
     * Malware-shaped code in any part of the site: what a cleanup is for.
     * A changed file on its own is not enough; that is often an edit.
     *
     * @param array<string,mixed> $results the Code screen's integrity results
     */
    public static function serviceWarranted(array $results): bool
    {
        foreach ($results as $r) {
            if (is_array($r) && CodePage::seriousFlags($r)) {
                return true;
            }
        }

        return false;
    }

    /**
     * "Need it cleaned?": a plain link to Decodeinfy's paid cleanup, beside a
     * finding that usually means the site is infected. Shown with or without
     * Pro (Pro puts files back; it does not do the cleanup for you),
     * dismissible for good, and it sends nothing: the link carries no site
     * address and no finding.
     */
    public static function serviceNote(): string
    {
        if (in_array('service', self::dismissed(), true)) {
            return '';
        }
        $url = wp_nonce_url(add_query_arg(array('action' => self::ACTION_DISMISS, 'note' => 'service'), admin_url('admin-post.php')), self::ACTION_DISMISS . '_service');

        return sprintf(
            '<div class="ownertrail-pro-moment ownertrail-service-note"><p><strong>%1$s</strong> %2$s <a href="%3$s" target="_blank" rel="noopener">%4$s</a></p><a class="ownertrail-pro-moment-dismiss" href="%5$s">%6$s</a></div>',
            esc_html__('Need it cleaned?', 'ownertrail'),
            esc_html__('Decodeinfy, who make OwnerTrail, can clean the site for you: files put back from the genuine releases, the database checked, and a plain report of what was wrong. It is a paid service.', 'ownertrail'),
            esc_url(self::SERVICE_URL),
            esc_html__('See the cleanup service', 'ownertrail'),
            esc_url($url),
            esc_html__('Dismiss', 'ownertrail')
        );
    }

    public static function developerText(): string
    {
        return __('Giving a developer access? OwnerTrail Pro gives them access that ends by itself and stays in the parts of the site they work on; a change anywhere else suspends it.', 'ownertrail');
    }

    /**
     * This site's real counts for the weekly summary: updates Pro would have
     * held (a plugin with an update waiting and a serious change of hands this
     * week) and files it could have put back (changed core or directory-plugin
     * files, which have a genuine copy). Zero while Pro is installed.
     *
     * @param Event[] $events this week's findings
     * @param array<string,mixed> $updates plugin files => update offers
     * @param array<string,bool> $official component slug => has a genuine copy
     *
     * @return array{proHold:int, proRestore:int}
     */
    public static function weekly(array $events, array $updates, array $official, bool $proActive): array
    {
        if ($proActive) {
            return array('proHold' => 0, 'proRestore' => 0);
        }
        $waiting = array();
        foreach (array_keys($updates) as $file) {
            $slug = \OwnerTrail\Scan\InventoryCollector::slugFromFile((string) $file);
            if ($slug !== null) {
                $waiting[$slug] = true;
            }
        }
        $held = array();
        $files = 0;
        foreach ($events as $event) {
            if (!$event instanceof Event || !Event::serious($event->severity)) {
                continue;
            }
            // A change of hands (R1, R2) is held by free OwnerTrail since 1.3.6;
            // what only Pro would have held is a dormant plugin waking up (R3).
            if (in_array($event->ruleId, self::PRO_ONLY_HOLD_RULES, true) && isset($waiting[$event->slug])) {
                $held[$event->slug] = true;
            }
            if ($event->ruleId === 'R6' && !empty($official[$event->slug]) && isset($event->detail['files']) && is_array($event->detail['files'])) {
                $files += count($event->detail['files']);
            }
        }

        return array('proHold' => count($held), 'proRestore' => $files);
    }

    /** Live counts for the weekly summary email. */
    public static function weeklyFromPlugin(Plugin $plugin, int $now): array
    {
        $updates = get_site_transient('update_plugins');
        $updates = is_object($updates) && isset($updates->response) && is_array($updates->response) ? $updates->response : array();
        $official = array();
        foreach ($plugin->integrity()->components() as $c) {
            if (is_array($c) && isset($c['slug'])) {
                $official[(string) $c['slug']] = !empty($c['official']);
            }
        }

        return self::weekly($plugin->events()->since($now - 7 * DAY_IN_SECONDS, 200, Event::SEVERITY_HIGH), $updates, $official, self::proActive());
    }

    /** Anyone who can see OwnerTrail may hide a note for themselves. Capability first, then nonce. */
    public static function handleDismiss(): void
    {
        if (!current_user_can(Actions::CAPABILITY_READ)) {
            wp_die(esc_html__('You do not have permission to do that.', 'ownertrail'), esc_html__('Permission denied', 'ownertrail'), array('response' => 403));
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- checked on the next line, for this key.
        $key = isset($_GET['note']) ? sanitize_key(wp_unslash($_GET['note'])) : '';
        check_admin_referer(self::ACTION_DISMISS . '_' . $key);
        if (in_array($key, self::KEYS, true)) {
            update_user_meta(get_current_user_id(), self::DISMISSED_META, array_values(array_unique(array_merge(self::dismissed(), array($key)))));
        }
        wp_safe_redirect(wp_get_referer() ? wp_get_referer() : admin_url('admin.php?page=ownertrail'));
        exit;
    }

    /** @return string[] */
    private static function dismissed(): array
    {
        $keys = get_user_meta(get_current_user_id(), self::DISMISSED_META, true);

        return is_array($keys) ? array_values(array_filter($keys, 'is_string')) : array();
    }
}

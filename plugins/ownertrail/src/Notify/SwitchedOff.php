<?php
namespace OwnerTrail\Notify;
defined('OWNERTRAIL_TESTING') || defined('ABSPATH') || exit;

use OwnerTrail\Plugin;
use OwnerTrail\Security\CodeLock;
use OwnerTrail\Support\SettingsInterface;

/**
 * Whoever switches OwnerTrail off is exactly who the site's owners want to
 * hear about. On deactivation, and only when email alerts are on, it emails
 * the alert address and every OwnerTrail owner: who, when, and how to switch
 * it back on. The person doing it gets the email too, as a receipt; a taken-
 * over owner account must not be able to hide itself. Deletion over FTP
 * cannot be seen from inside the site.
 */
final class SwitchedOff
{
    /**
     * @param string[] $ownerEmails
     *
     * @return string[]
     */
    public static function recipients(SettingsInterface $settings, array $ownerEmails): array
    {
        // Switching OwnerTrail off is the first thing an intruder does, and
        // alerts are off by default: the site owners hear of it regardless.
        // The alert address is added only when email alerts are on.
        $alert = '';
        if ($settings->get('email_enabled', false)) {
            $alert = (string) $settings->get('email_address', '');
            $alert = $alert !== '' ? $alert : (string) get_option('admin_email', '');
        }
        $out = array();
        foreach (array_merge(array($alert), $ownerEmails) as $email) {
            $email = strtolower(trim((string) $email));
            if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) !== false) {
                $out[$email] = true;
            }
        }

        return array_keys($out);
    }

    public static function message(string $site, string $who, string $when, string $pluginsUrl): string
    {
        return implode("\n", array(
            /* translators: 1: user who switched OwnerTrail off, 2: date and time */
            sprintf(__('OwnerTrail was switched off by %1$s on %2$s.', 'ownertrail'), $who, $when),
            '',
            __('While it is off, nobody is watching who controls your plugins or whether your code changes. Code lock is off too.', 'ownertrail'),
            __('If this was not you or someone you asked, log in, check the administrators, and switch OwnerTrail back on:', 'ownertrail'),
            $pluginsUrl,
            '',
            /* translators: %s: site name */
            sprintf(__('Sent by OwnerTrail on %s.', 'ownertrail'), $site),
        ));
    }

    /** Deactivation hook. */
    public static function send(): void
    {
        $owners = array();
        foreach (CodeLock::ownerIds() as $id) {
            $user = get_userdata($id);
            if ($user) {
                $owners[] = (string) $user->user_email;
            }
        }
        $actor = wp_get_current_user();
        $who = $actor && $actor->exists()
            ? sprintf('%s (%s)', $actor->user_login, $actor->user_email)
            : __('someone without a login, such as WP-CLI or a script', 'ownertrail');
        // On record, so the Events screen shows it once OwnerTrail is back.
        try {
            /* translators: %s: who switched OwnerTrail off */
            $summary = sprintf(__('OwnerTrail was switched off by %s.', 'ownertrail'), $who);
            Plugin::instance()->events()->insert(new \OwnerTrail\Model\Event(\OwnerTrail\Security\AccessWatch::SLUG, \OwnerTrail\Security\AccessWatch::RULE, \OwnerTrail\Model\Event::SEVERITY_HIGH, $summary, array('kind' => 'switched_off', 'by' => $actor && $actor->exists() ? (int) $actor->ID : 0), time()));
        } catch (\Throwable $e) {
            // The tables may already be gone; the email still goes.
        }
        $to = self::recipients(Plugin::instance()->settings(), $owners);
        if ($to === array()) {
            return;
        }
        $site = wp_specialchars_decode((string) get_bloginfo('name'), ENT_QUOTES);
        /* translators: %s: site name */
        $subject = sprintf(__('[%s] OwnerTrail was switched off', 'ownertrail'), $site);
        wp_mail($to, $subject, self::message($site, $who, wp_date('j F Y, H:i T'), admin_url('plugins.php')));
    }
}

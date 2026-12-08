<?php
namespace OwnerTrail\Security;
defined('OWNERTRAIL_TESTING') || defined('ABSPATH') || exit;

use OwnerTrail\Model\Event;
use OwnerTrail\Notify\UrgentAlert;
use OwnerTrail\Plugin;

/**
 * Access watch: the other way into a site is an account. A new
 * administrator, a role raised to administrator, a changed admin email or a
 * new application password is a serious finding (R8, emailed within the hour
 * when alerts are on), and each administrator's last login is recorded for
 * the Code screen's "Who can change this site".
 */
final class AccessWatch
{
    const RULE = 'R8';
    const SLUG = 'access';
    const NEW_ADMIN = 'new_admin';
    const APP_PASSWORD = 'app_password';
    const ADMIN_EMAIL = 'admin_email';
    const LAST_LOGIN = 'ownertrail_last_login';

    /** @param string[] $oldRoles */
    public static function gainedAdmin(string $role, array $oldRoles): bool
    {
        return $role === 'administrator' && !in_array('administrator', $oldRoles, true);
    }

    public static function summary(string $kind, string $who, string $to = ''): string
    {
        switch ($kind) {
            case self::NEW_ADMIN:
                /* translators: %s: user login */
                return sprintf(__('%s was made an administrator.', 'ownertrail'), $who);
            case self::APP_PASSWORD:
                /* translators: %s: user login */
                return sprintf(__('A new application password was created for %s.', 'ownertrail'), $who);
            default:
                /* translators: 1: old email, 2: new email */
                return sprintf(__('The site admin email changed from %1$s to %2$s.', 'ownertrail'), $who, $to);
        }
    }

    public static function register(Plugin $plugin): void
    {
        $seen = array();
        $record = static function (string $summary, array $detail) use ($plugin, &$seen): void {
            // set_role() also fires add_user_role: one finding per change per request.
            if (isset($seen[$summary])) {
                return;
            }
            // These hooks fire wherever WordPress changes a role or the admin
            // email, including in a database OwnerTrail is not installed in
            // (Plugin Check's throwaway site). Nothing to record there.
            if (!\OwnerTrail\Storage\Schema::isInstalled()) {
                return;
            }
            $seen[$summary] = true;
            $event = new Event(self::SLUG, self::RULE, Event::SEVERITY_HIGH, $summary, $detail, time());
            $plugin->events()->insert($event);
            UrgentAlert::take($event, false);
        };
        add_action('set_user_role', static function ($userId, $role, $oldRoles = array()) use ($record): void {
            $user = get_userdata((int) $userId);
            if ($user !== false && self::gainedAdmin((string) $role, (array) $oldRoles)) {
                $record(self::summary(self::NEW_ADMIN, $user->user_login), array('kind' => self::NEW_ADMIN, 'user' => (int) $userId, 'by' => get_current_user_id()));
            }
        }, 10, 3);
        add_action('add_user_role', static function ($userId, $role) use ($record): void {
            $user = get_userdata((int) $userId);
            if ($user !== false && $role === 'administrator') {
                $record(self::summary(self::NEW_ADMIN, $user->user_login), array('kind' => self::NEW_ADMIN, 'user' => (int) $userId, 'by' => get_current_user_id()));
            }
        }, 10, 2);
        add_action('user_register', static function ($userId) use ($record): void {
            $user = get_userdata((int) $userId);
            if ($user !== false && in_array('administrator', (array) $user->roles, true)) {
                $record(self::summary(self::NEW_ADMIN, $user->user_login), array('kind' => self::NEW_ADMIN, 'user' => (int) $userId, 'by' => get_current_user_id()));
            }
        });
        add_action('update_option_admin_email', static function ($old, $new) use ($record): void {
            if ((string) $old !== (string) $new) {
                $record(self::summary(self::ADMIN_EMAIL, (string) $old, (string) $new), array('kind' => self::ADMIN_EMAIL, 'by' => get_current_user_id()));
            }
        }, 10, 2);
        add_action('wp_create_application_password', static function ($userId) use ($record): void {
            $user = get_userdata((int) $userId);
            if ($user !== false) {
                $record(self::summary(self::APP_PASSWORD, $user->user_login), array('kind' => self::APP_PASSWORD, 'user' => (int) $userId, 'by' => get_current_user_id()));
            }
        });
        add_action('wp_login', static function ($login, $user = null): void {
            if ($user instanceof \WP_User) {
                update_user_meta($user->ID, self::LAST_LOGIN, time());
            }
        }, 10, 2);
    }
}

<?php
namespace OwnerTrail\Security;
defined('OWNERTRAIL_TESTING') || defined('ABSPATH') || exit;

use OwnerTrail\Plugin;

/**
 * Code lock: code changes from inside the admin are closed, so the only
 * way to change the site's code is the owner's FTP.
 *
 * EDITORS (the default from activation) takes away WordPress's built-in
 * plugin, theme and file editors from everyone. FULL (one click) also takes
 * away uploading, installing and deleting plugins and themes, and refuses
 * any install that reaches WordPress's upgrader without a capability check
 * (remote managers, add-on installers, migration imports). Updates of code
 * already installed stay possible: blocking security updates would leave
 * sites less safe. An owner can unlock for a set time; it relocks by itself.
 */
final class CodeLock
{
    const EDITORS = 'editors';
    const FULL = 'full';
    const OWNER = 'ownertrail_owner';
    const EDITOR_CAPS = array('edit_plugins', 'edit_themes', 'edit_files');
    const FILE_CAPS = array('upload_plugins', 'install_plugins', 'delete_plugins', 'upload_themes', 'install_themes', 'delete_themes');

    /** @param mixed $caps */
    public static function mapMetaCap($caps, string $cap, string $mode, int $unlockUntil, int $now, int $userId = 0, int $unlockedBy = 0): array
    {
        $caps = (array) $caps;
        // An unlock opens the site for the owner who asked, not for every
        // administrator: a hijacked admin account gains nothing from it.
        if (self::unlockedFor($unlockUntil, $now, $userId, $unlockedBy)) {
            return $caps;
        }
        $locked = $mode === self::FULL ? array_merge(self::EDITOR_CAPS, self::FILE_CAPS) : self::EDITOR_CAPS;

        return in_array($cap, $locked, true) ? array('do_not_allow') : $caps;
    }

    /**
     * upgrader_pre_install: refuse a fresh install while fully locked. WordPress
     * marks installs with action "install"; updates name the plugin or theme
     * they replace, and translations say language_update.
     *
     * @param mixed $return
     *
     * @return mixed
     */
    /** Unlocked, and for this user (an unlock saved before 1.3.3 named nobody: it opens for all, until it runs out). */
    public static function unlockedFor(int $unlockUntil, int $now, int $userId, int $unlockedBy): bool
    {
        return $unlockUntil > $now && ($unlockedBy === 0 || $unlockedBy === $userId);
    }

    public static function vetoInstall($return, array $hookExtra, string $mode, bool $unlocked)
    {
        if ($mode !== self::FULL || $unlocked || isset($hookExtra['language_update'])) {
            return $return;
        }
        $installing = (isset($hookExtra['action']) && $hookExtra['action'] === 'install')
            || (isset($hookExtra['type']) && !isset($hookExtra['plugin']) && !isset($hookExtra['theme']) && (!isset($hookExtra['action']) || $hookExtra['action'] !== 'update'));

        return $installing
            ? new \WP_Error('ownertrail_code_lock', __('Code lock is on: new code can only be added over FTP. A site owner can unlock it for an hour on OwnerTrail > Code.', 'ownertrail'))
            : $return;
    }

    public static function register(Plugin $plugin): void
    {
        $settings = $plugin->settings();
        add_filter('map_meta_cap', static function ($caps, $cap, $userId = 0) use ($settings) {
            return self::mapMetaCap($caps, (string) $cap, (string) $settings->get('code_lock', self::EDITORS), (int) $settings->get('unlock_until', 0), time(), (int) $userId, (int) $settings->get('unlock_by', 0));
        }, 10, 3);
        add_filter('upgrader_pre_install', static function ($return, $hookExtra) use ($settings) {
            $unlocked = self::unlockedFor((int) $settings->get('unlock_until', 0), time(), function_exists('get_current_user_id') ? (int) get_current_user_id() : 0, (int) $settings->get('unlock_by', 0));

            return self::vetoInstall($return, is_array($hookExtra) ? $hookExtra : array(), (string) $settings->get('code_lock', self::EDITORS), $unlocked);
        }, 1, 2);
        // An owner who is no longer an administrator (demoted to Editor, or
        // "no role") keeps the stored capability but is no longer an owner.
        add_filter('user_has_cap', static function ($allcaps) {
            return self::ownerNeedsAdmin(is_array($allcaps) ? $allcaps : array());
        }, 10, 1);
    }

    /** Owners can loosen protection; there is always at least one. */
    public static function ensureOwner(): void
    {
        if (!function_exists('get_users') || !is_user_logged_in() || !current_user_can('manage_options')) {
            return;
        }
        // Owners who are still administrators: a demoted owner must not
        // leave the site with nobody able to unlock it.
        $owners = get_users(array('capability' => array(self::OWNER, 'manage_options'), 'number' => 1, 'fields' => 'ID'));
        if ($owners !== array()) {
            return;
        }
        // First administrator to arrive after activation or an update becomes the owner.
        $user = wp_get_current_user();
        $user->add_cap(self::OWNER);
        if (!get_option('ownertrail_owner_assigned')) {
            update_option('ownertrail_owner_assigned', 1, false);

            return; // the very first owner: normal setup, nothing to report
        }
        // Every owner account had gone. Someone taking over is worth knowing.
        $summary = sprintf(
            /* translators: %s: user login */
            __('%s became an OwnerTrail site owner because no owner was left.', 'ownertrail'),
            $user->user_login
        );
        $event = new \OwnerTrail\Model\Event(AccessWatch::SLUG, AccessWatch::RULE, \OwnerTrail\Model\Event::SEVERITY_HIGH, $summary, array('user' => (int) $user->ID), time());
        Plugin::instance()->events()->insert($event);
        $to = (string) get_option('admin_email');
        if ($to !== '') {
            /* translators: %s: site name */
            wp_mail($to, sprintf(__('[%s] OwnerTrail: a new site owner', 'ownertrail'), wp_specialchars_decode((string) get_bloginfo('name'), ENT_QUOTES)), $summary . "\n\n" . admin_url('admin.php?page=ownertrail-settings'));
        }
    }

    /** @param int[] $ownerIds */
    public static function canRemoveOwner(int $userId, array $ownerIds): bool
    {
        $ownerIds = array_map('intval', $ownerIds);

        return in_array($userId, $ownerIds, true) && count($ownerIds) > 1;
    }

    /** @return int[] */
    public static function ownerIds(): array
    {
        return array_map('intval', (array) get_users(array('capability' => array(self::OWNER, 'manage_options'), 'fields' => 'ID')));
    }

    public static function isOwner(): bool
    {
        return current_user_can(self::OWNER) && current_user_can('manage_options');
    }

    /** @param array<string, bool> $allcaps */
    public static function ownerNeedsAdmin(array $allcaps): array
    {
        if (!empty($allcaps[self::OWNER]) && empty($allcaps['manage_options'])) {
            unset($allcaps[self::OWNER]);
        }

        return $allcaps;
    }
}

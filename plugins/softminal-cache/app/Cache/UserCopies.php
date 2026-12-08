<?php

namespace SoftminalCache\App\Cache;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Housekeeping for logged-in users' private copies (users/{session key}/…):
 * remembering which sessions a user has, removing them when the user logs out
 * or their account changes, and keeping the total bounded.
 */
final class UserCopies
{
    const META_KEY = 'softminal_cache_sessions';

    /** Sessions remembered per user; older ones are removed from disk when pushed out. */
    const SESSIONS_PER_USER = 20;

    /** Sessions with copies on the whole site, so registrations cannot be used to fill the disk. */
    const MAX_SESSIONS = 2000;

    /** Pages kept per session. */
    const MAX_FILES_PER_SESSION = 300;

    /** Events that change what a user may see or whether their session is still good. */
    const PURGE_HOOKS = ['wp_logout', 'profile_update', 'password_reset', 'set_user_role', 'add_user_role', 'remove_user_role', 'delete_user'];

    /** WordPress keeps a user's login sessions in this meta; every login, logout and revocation changes it. */
    const SESSIONS_META = 'session_tokens';

    public function init(): void
    {
        foreach (self::PURGE_HOOKS as $hook) {
            add_action($hook, [$this, 'onUserChange'], 10, 1); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- Core hooks from the list above
        }

        // Any change to a user's sessions, including "log out everywhere" and an admin destroying them,
        // which fire none of the hooks above. A revoked session must stop seeing its stored pages at once.
        foreach (['added_user_meta', 'updated_user_meta', 'deleted_user_meta'] as $hook) {
            add_action($hook, [$this, 'onUserMeta'], 10, 3); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- Core hooks from the list above
        }

        add_action('init', [self::class, 'checkSalts'], 1);
    }

    /**
     * WordPress's salts were rotated (the standard way to log everyone out): give the drop-in the new key and
     * remove every private copy, so cookies made invalid that way stop finding stored pages.
     */
    public static function checkSalts(): void
    {
        if (empty(Config::get()['logged_in_cache'])) {
            return;
        }
        $fingerprint = hash('sha256', Config::userSalt());
        if ((Config::state()['user_salt'] ?? '') === $fingerprint) {
            return;
        }
        Config::updateState(['user_salt' => $fingerprint]);
        Config::writeRuntime();
        self::purgeAll();
    }

    /**
     * @param int|string $metaId   Unused.
     * @param int|string $userId   User whose meta changed.
     * @param string     $metaKey  Meta key that changed.
     */
    public function onUserMeta($metaId, $userId, $metaKey): void
    {
        if ($metaKey === self::SESSIONS_META) {
            $this->onUserChange((int) $userId);
        }
    }

    /** @param int|\WP_User|mixed $user User id, or the user object some hooks pass. */
    public function onUserChange($user): void
    {
        if (!Config::get()['logged_in_cache']) {
            return;
        }

        $id = $user instanceof \WP_User ? (int) $user->ID : (int) $user;
        if ($id > 0) {
            self::purgeUser($id);
        }
    }

    /** Remember that this session has copies, so they can be removed with the user. */
    public static function remember(int $userId, string $key): void
    {
        $keys = self::keys($userId);
        if (in_array($key, $keys, true)) {
            return;
        }

        $keys[] = $key;
        // Keep the newest sessions; the ones pushed out lose their copies.
        foreach (array_splice($keys, 0, max(0, count($keys) - self::SESSIONS_PER_USER)) as $old) {
            self::deleteSession((string) $old);
        }
        update_user_meta($userId, self::META_KEY, $keys);
    }

    /** Remove every private copy of one user. */
    public static function purgeUser(int $userId): void
    {
        foreach (self::keys($userId) as $key) {
            self::deleteSession($key);
        }
        delete_user_meta($userId, self::META_KEY);
    }

    /**
     * Delete one session's copies on every site. On a network the list of sessions is shared but each site
     * keeps its copies in its own folder, so a logout on one site must also empty the others.
     */
    private static function deleteSession(string $key): void
    {
        if (!is_multisite()) {
            Files::deleteTree(Rules::userRoot(Config::root(), $key));
            return;
        }

        // Only the sites that really hold copies of this session (folder names, not every site of the network).
        $base  = Config::networkRoot();
        $sites = is_dir(Rules::userRoot($base, $key)) ? [(int) get_main_site_id()] : [];
        foreach ((array) glob($base . 'site-*', GLOB_ONLYDIR) as $dir) {
            if (preg_match('/site-(\d+)$/', (string) $dir, $m) === 1 && is_dir(Rules::userRoot((string) $dir, $key))) {
                $sites[] = (int) $m[1];
            }
        }
        foreach (array_unique($sites) as $siteId) {
            // As that site, so the delete stays inside its own cache folder.
            switch_to_blog($siteId);
            Files::deleteTree(Rules::userRoot(Config::root(), $key));
            restore_current_blog();
        }
    }

    /** Remove every user's private copies (content changed: any page could embed it). */
    public static function purgeAll(): void
    {
        Files::deleteTree(Config::root() . 'users');
    }

    /** Whether a new copy for this session may be stored without exceeding the limits. */
    public static function canStore(string $key): bool
    {
        $sessionRoot = Rules::userRoot(Config::root(), $key);
        if (!is_dir($sessionRoot)) {
            return count((array) glob(Config::root() . 'users/*', GLOB_ONLYDIR)) < self::MAX_SESSIONS;
        }

        $files = 0;
        $items = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($sessionRoot, \FilesystemIterator::SKIP_DOTS));
        foreach ($items as $item) {
            /** @var \SplFileInfo $item */
            if ($item->isFile() && ++$files >= self::MAX_FILES_PER_SESSION) {
                return false;
            }
        }

        return true;
    }

    /** Delete the stored session lists (uninstall). */
    public static function removeAll(): void
    {
        delete_metadata('user', 0, self::META_KEY, '', true);
    }

    /** @return list<string> */
    private static function keys(int $userId): array
    {
        $keys = get_user_meta($userId, self::META_KEY, true);

        return is_array($keys) ? array_values(array_filter($keys, static fn($key): bool => is_string($key) && (bool) preg_match('/^[a-f0-9]{64}$/', $key))) : [];
    }
}

<?php
declare(strict_types=1);
namespace Remotera\Agent\Agent\Support;

/**
 * WordPress üzerinden `users` istatistikleri (A4 spec §5.2).
 *
 * **Yalnız sayı ve kullanıcı adı okunur.** `get_users()` çağrılarında `fields` **açıkça**
 * `user_login`dır: alan belirtilmezse WordPress tam kullanıcı nesnesi döndürür ve o nesne
 * e-posta, parola hash'i, aktivasyon anahtarı ve meta taşır — bu blok onları **istemez**.
 *
 * `count_users()` rol dağılımını verir; `total_users` aynı çağrının içindedir (ikinci bir
 * sorgu gereksizdir).
 */
final class WpUserProbe implements UserProbe
{
    /** İçeride tutulan sınır: liste **istenenden bir fazla** çekilir, kırpma kararı toplayıcıya aittir. */
    const HARD_LIMIT = 51;

    public function countsByRole()
    {
        if (! function_exists('count_users')) {
            return null;
        }

        $counts = count_users();

        if (! is_array($counts) || ! isset($counts['avail_roles']) || ! is_array($counts['avail_roles'])) {
            return null;
        }

        $roles = [];

        foreach ($counts['avail_roles'] as $role => $count) {
            $roles[(string) $role] = (int) $count;
        }

        return $roles;
    }

    public function total()
    {
        if (! function_exists('count_users')) {
            return null;
        }

        $counts = count_users();

        if (! is_array($counts) || ! isset($counts['total_users'])) {
            return null;
        }

        return (int) $counts['total_users'];
    }

    public function adminUsernames($limit = 0)
    {
        if (! function_exists('get_users')) {
            return null;
        }

        $requested = (int) $limit;

        if ($requested < 1 || $requested > self::HARD_LIMIT) {
            $requested = self::HARD_LIMIT;
        }

        $users = get_users([
            'role' => 'administrator',
            'fields' => 'user_login',
            'orderby' => 'login',
            'order' => 'ASC',
            'number' => $requested,
        ]);

        if (! is_array($users)) {
            return null;
        }

        $logins = [];

        foreach ($users as $login) {
            if (is_string($login) && $login !== '') {
                $logins[] = $login;
            }
        }

        return $logins;
    }

    public function hasAdminUsername($username)
    {
        if (! function_exists('get_users')) {
            return null;
        }

        $users = get_users([
            'role' => 'administrator',
            'fields' => 'user_login',
            'search' => (string) $username,
            'number' => -1,
        ]);

        if (! is_array($users)) {
            return null;
        }

        foreach ($users as $login) {
            // `search` **kısmi** eşleşmedir; karar tam eşitlikle verilir.
            if (is_string($login) && $login === (string) $username) {
                return true;
            }
        }

        return false;
    }
}

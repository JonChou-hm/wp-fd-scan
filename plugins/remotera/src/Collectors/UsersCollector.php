<?php
declare(strict_types=1);
namespace Remotera\Agent\Collectors;

use Remotera\Agent\Agent\AgentConfig;
use Remotera\Agent\Agent\Support\UserProbe;
use Remotera\Agent\Agent\Support\WpUserProbe;

/**
 * `users` bloğu (A4 spec §5.2; [`03`] §6.2).
 *
 * Blok: `users` · kanal **snapshot** · aralık **3600 sn** · şema sürümü **1**.
 *
 * ## Ne toplanır, ne **toplanmaz**
 *
 * | Toplanır | Toplanmaz (ihlal edilemez) |
 * |---|---|
 * | Rol **sayıları** | Kullanıcı **e-postası** |
 * | Yönetici **kullanıcı adları** (en fazla 50) | Parola hash'i, aktivasyon anahtarı, kullanıcı meta'sı |
 * | Toplam sayı, `admin` adlı yönetici var mı | Görünen ad, kayıt/son giriş tarihi, kimin hangi rolde olduğu |
 *
 * Gizlilik sınırı **`UserProbe` imzasındadır**: arayüz bu alanları döndüremez, dolayısıyla
 * blok onları taşıyamaz. `UsersPayloadPrivacyTest` bunu payload üzerinde **deny-list** ile
 * ayrıca denetler (spec §8.5: bu test **zorunludur**).
 *
 * ## Kırpma güvenlik kontrolünü bozamaz
 *
 * `admin_usernames` ilk 50 (alfabetik) ile sınırlıdır ve 50'yi aşarsa `scan_truncated = true`
 * olur. Ama `has_admin_username` **tüm** küme üzerinden hesaplanır: kırpma, "admin adlı
 * yönetici var mı" kontrolünü **gizleyemez**.
 */
final class UsersCollector extends AbstractCollector
{
    /** Panelin kabul ettiği üst sınır (spec §5.2). */
    const MAX_ADMIN_USERNAMES = 50;

    /** Aranan zayıf yönetici adı (spec §5.2 `has_admin_username`). */
    const WEAK_ADMIN_USERNAME = 'admin';

    /** @var UserProbe */
    private $probe;

    /** @var AgentConfig|null Aralıkların kaynağı ([`03`] §3.1). */
    private $config;

    public function __construct(?UserProbe $probe = null, ?AgentConfig $config = null)
    {
        $this->probe = $probe === null ? new WpUserProbe : $probe;
        $this->config = $config;
    }

    public function key()
    {
        return 'users';
    }

    public function channel()
    {
        return 'snapshot';
    }

    /**
     * Aralık **panel `config`inden** gelir; yoksa kanonik yedek (3600 sn).
     *
     * @return int
     */
    public function intervalSeconds()
    {
        $configured = $this->config === null ? null : $this->config->intervalFor('users');

        return $configured === null ? AgentConfig::fallbackIntervalFor('users') : $configured;
    }

    public function collect()
    {
        $counts = $this->probe->countsByRole();
        $total = $this->probe->total();

        // Bir **fazla** istenir: 51. kayıt varsa liste kırpılmıştır (`scan_truncated`).
        $usernames = $this->probe->adminUsernames(self::MAX_ADMIN_USERNAMES + 1);

        $truncated = is_array($usernames) && count($usernames) > self::MAX_ADMIN_USERNAMES;

        if ($truncated) {
            $usernames = array_slice($usernames, 0, self::MAX_ADMIN_USERNAMES);
        }

        return $this->buildEnvelope([
            'counts_by_role' => $counts,
            'total' => $total,
            'admin_usernames' => $usernames,
            // Tüm küme üzerinden: kırpılmış liste bu kararı **veremez**.
            'has_admin_username' => $this->probe->hasAdminUsername(self::WEAK_ADMIN_USERNAME),
        ], $truncated);
    }
}

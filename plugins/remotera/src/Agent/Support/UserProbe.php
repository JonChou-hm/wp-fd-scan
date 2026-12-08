<?php
declare(strict_types=1);
namespace Remotera\Agent\Agent\Support;

/**
 * Kullanıcı **istatistikleri** probu ([`03`] §6.2 `users` bloğu; A4 spec §5.2).
 *
 * ## Gizlilik sınırı: bu arayüz **veri sızdıramaz**
 *
 * Yalnız üç şey okunabilir: rol **sayıları**, toplam kullanıcı sayısı ve yönetici
 * **kullanıcı adları**. E-posta, parola hash'i, aktivasyon anahtarı, görünen ad, kullanıcı
 * meta'sı ve **kimin hangi rolde olduğu** (yönetici dışında) bu arayüzden **geçemez**:
 * imzada yeri yoktur. Gizlilik bir "dikkat" değil, **tip** kısıtıdır.
 *
 * ## Kırpma güvenlik kontrolünü bozamaz
 *
 * `adminUsernames()` **kırpılmış** liste döner (`$limit`), ama `hasAdminUsername()` **tüm
 * küme** üzerinden hesaplanır: 5.000 yöneticili bir sitede "admin" adlı hesap 51. sıradaysa
 * `admin_usernames` onu göstermez, `has_admin_username` yine `true` der. Listeyi kırpıp
 * kontrolü de kırpsaydık, tam da **aranan** zafiyeti gizlemiş olurduk.
 */
interface UserProbe
{
    /**
     * Rol → kullanıcı sayısı. Üretilemezse `null`.
     *
     * @return array<string, int>|null
     */
    public function countsByRole();

    /**
     * Toplam kullanıcı sayısı. Üretilemezse `null`.
     *
     * @return int|null
     */
    public function total();

    /**
     * **Alfabetik** yönetici kullanıcı adları; `$limit` > 0 ise en fazla o kadar.
     *
     * @param  int  $limit
     * @return list<string>|null
     */
    public function adminUsernames($limit = 0);

    /**
     * Verilen kullanıcı adı **tüm** yönetici kümesinde var mı? Üretilemezse `null`.
     *
     * @param  string  $username
     * @return bool|null
     */
    public function hasAdminUsername($username);
}

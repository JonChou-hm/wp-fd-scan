<?php
declare(strict_types=1);
namespace Remotera\Agent\Integrity\Support;

/**
 * `wp_options` deposu — **`autoload` kararı çağıranın değil, uygulamanın**.
 *
 * Checksum haritası yalnız tarama anında okunur; `autoload = yes` ile saklansaydı **her
 * sayfa yüklemesinde** `alloptions`a eklenir ve sitenin her isteğini yavaşlatırdı
 * ([`03`] §2.3 disiplini: `remotera_` öneki + `autoload = no`).
 *
 * Arayüz test edilebilirlik içindir: tarama ve önbellek mantığı WordPress olmadan ölçülür.
 */
interface OptionsStore
{
    /**
     * @param string $key
     * @return mixed Kayıt yoksa `null`.
     */
    public function get($key);

    /**
     * @param string $key
     * @param mixed  $value
     * @param bool   $autoload `false` **varsayılandır**: ajanın kendi verisi asla
     *                         `alloptions`a girmez.
     * @return void
     */
    public function set($key, $value, $autoload = false);

    /**
     * Kaydı siler.
     *
     * `hardening.apply` geri alma yolu bunu kullanır (2026-11-20): mu-plugin yazmak yerine
     * `wp_options` işareti konur ve silinir.
     *
     * @param string $key
     * @return void
     */
    public function delete($key);
}

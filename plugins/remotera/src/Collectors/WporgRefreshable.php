<?php
declare(strict_types=1);
namespace Remotera\Agent\Collectors;

/**
 * WP.org verisini **zorla** tazeleyebilen toplayıcı ([`03`](../../../docs/architecture/03-agent-protocol.md)
 * §8.1 `collect.snapshot {force: true}`; A2 spec §5.6).
 *
 * `force = true` "Şimdi Tara"dır: kullanıcı bilinçli olarak **taze** veri ister, yani
 * `update_check_interval` (12 saat) aralığı **yok sayılır**. Komut, toplamadan **önce**
 * bu işareti koyar; toplayıcı `collect()` içinde tüketir. Bayrağı `collect.snapshot`
 * yerine toplayıcıda tutmak, kullanıcı niyetini veriyi üreten sınıfa taşır — komutun
 * WP.org ayrıntısını bilmesi gerekmez.
 */
interface WporgRefreshable
{
    /**
     * Bir sonraki toplamada WP.org güncelleme verisini zorla tazele.
     *
     * @return void
     */
    public function forceWporgRefresh();
}

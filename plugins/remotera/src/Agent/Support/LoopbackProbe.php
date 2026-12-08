<?php
declare(strict_types=1);
namespace Remotera\Agent\Agent\Support;

/**
 * Cron bloğunun **loopback** ölçümü ([`03`](../../../docs/architecture/03-agent-protocol.md) §6.2).
 *
 * WordPress cronu istek geldikçe tetiklenir: site trafik almıyorsa `wp-cron.php`ye yapılan
 * loopback isteği de olmaz ve zamanlanmış işler **sessizce** durur. Bu yüzden ajan kendi
 * sitesine kısa bir loopback isteği atar ve sonucu raporlar.
 *
 * **Neden arayüz:** testler gerçek ağ isteği atmaz (ve atmamalıdır: test ortamı sahada
 * olmayan bir siteye bağlanmaya çalışırdı). Ayrıca sınır ölçülebilir olur: bu sınıf
 * **yalnız** kendi `wp-cron.php`/REST adresine istek atar, müşteri sitesine dış istek yoktur
 * ([`AGENTS.md`] §Mimari sözleşmeler: panel tarafı için yasak; ajan tarafında da yalnız
 * kendi sitesi).
 */
interface LoopbackProbe
{
    /**
     * @param string $url Ajanın **kendi** sitesindeki adres
     * @return array{ok: bool, status_code: int|null, ms: int|null}
     */
    public function probe($url);
}

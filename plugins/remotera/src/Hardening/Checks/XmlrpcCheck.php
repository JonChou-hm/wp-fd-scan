<?php
declare(strict_types=1);
namespace Remotera\Agent\Hardening\Checks;

use Remotera\Agent\Hardening\HardeningCheck;
use Remotera\Agent\Hardening\Support\FilterReader;
use Remotera\Agent\Hardening\Support\WpFilterReader;

/**
 * `xmlrpc` — `apply_filters('xmlrpc_enabled', true)` **false** dönüyor (A4 spec §5.3).
 *
 * `xmlrpc.php` parola denemesi (brute force) ve pingback üzerinden yansımalı DDoS için en
 * çok kullanılan kapılardan biridir. Kontrol **sitenin kararını** okur: sabit aramak
 * yerine süzgeci uygulamak, `xmlrpc_enabled`ı kapatan eklentiyi de doğru okur.
 *
 * `expected = false`, `value` **etkin mi** sorusudur: süzgeç `true` derse kapı **açık**tır.
 * Ölçülemezse (WordPress yok / süzgeç hata attı) `null` döner.
 */
final class XmlrpcCheck implements HardeningCheck
{
    /** @var FilterReader */
    private $filters;

    /**
     * @param FilterReader|null $filters
     */
    public function __construct(FilterReader $filters = null)
    {
        $this->filters = $filters === null ? new WpFilterReader() : $filters;
    }

    public function key()
    {
        return 'xmlrpc';
    }

    public function expected()
    {
        return false;
    }

    public function run()
    {
        $enabled = $this->filters->apply('xmlrpc_enabled', true);

        // `null` = ölçülemedi (WordPress yok): "kapalı" varsaymak yanlış olurdu.
        return $enabled === null ? null : $enabled === true;
    }
}

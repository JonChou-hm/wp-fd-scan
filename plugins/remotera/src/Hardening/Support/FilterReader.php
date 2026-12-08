<?php
declare(strict_types=1);
namespace Remotera\Agent\Hardening\Support;

/**
 * WordPress süzgeçlerini uygular (`apply_filters`).
 *
 * `xmlrpc` kontrolü sitenin **kendi** kararını okumak zorundadır: eklentiler ve temalar
 * `xmlrpc_enabled` süzgecini kullanır; sabit aramak (`XMLRPC_REQUEST` gibi) yanlış
 * sonuç verirdi. Okuyucu enjekte edilir ki test WordPress'siz koşsun.
 */
interface FilterReader
{
    /**
     * @param string $hook
     * @param mixed  $value
     * @return mixed
     */
    public function apply($hook, $value);
}

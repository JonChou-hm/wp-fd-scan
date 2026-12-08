<?php
declare(strict_types=1);
namespace Remotera\Agent\Integrity\Support;

/**
 * WordPress.org checksum haritasını çeken HTTP katmanı (A4 spec §5.4).
 *
 * Dönüş `null` **ağ hatasıdır** (zaman aşımı, DNS, `wp_error`) ve "şu an erişemedim"
 * demektir — "bu sürüm için veri yok"tan **ayrıdır** (spec §5.4: `unsupported` ile
 * `unavailable` farkı kritiktir). Bu yüzden iki hâl iki ayrı dönüşle taşınır:
 * `null` (ağ) ile `array('status' => 200, 'body' => '')` (veri yok).
 */
interface HttpFetcher
{
    /**
     * @param string $url
     * @param int    $timeoutSeconds
     * @return array{status: int, body: string}|null Ağ hatasında `null`.
     */
    public function get($url, $timeoutSeconds);
}

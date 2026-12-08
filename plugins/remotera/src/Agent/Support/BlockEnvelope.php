<?php
declare(strict_types=1);
namespace Remotera\Agent\Agent\Support;

/**
 * Blok zarfı ([`03`](../../../docs/architecture/03-agent-protocol.md) §6).
 *
 * Zarf, panelin **sağlık kararını** verdiği sözleşmedir: `status` + `missing[]` + `error`.
 * Üç değişmez:
 *
 * 1. **`missing` boş değilse `status` `ok` olamaz.** Eksik zorunlu alanı "iyi" saymak,
 *    [`04`] §7'nin ("eksik veri sağlıklı sayılmaz") ihlalidir.
 * 2. **`null` alan payload'a hiç konmaz.** Değeri `null` olarak taşımak, panelin varlık
 *    denetimini geçer ve eksik alan **görünmez** olur (Adım 17: panel `missing[]`i ajanın
 *    bildirdiğiyle birleştirir — ikisinin aynı şeyi söylemesi gerekir).
 * 3. **`unavailable` ise payload hiç gönderilmez**; `error` dolu olur. Boş bir payload
 *    göndermek, "ölçtüm, hiçbir şey yok" gibi okunurdu.
 */
final class BlockEnvelope
{
    /**
     * Ölçülmüş blok.
     *
     * @param string               $key
     * @param string               $channel
     * @param int                  $version
     * @param array<string, mixed> $payload
     * @param list<string>         $missing
     * @param string               $collectedAt ISO 8601 UTC
     * @param bool                 $scanTruncated
     * @return array<string, mixed>
     */
    public static function ok($key, $channel, $version, array $payload, array $missing, $collectedAt, $scanTruncated = false)
    {
        return array(
            'key' => $key,
            'version' => (int) $version,
            'channel' => $channel,
            'status' => $missing === array() ? 'ok' : 'incomplete',
            'collected_at' => $collectedAt,
            'missing' => array_values($missing),
            'error' => null,
            'payload' => (object) $payload,
            'scan_truncated' => (bool) $scanTruncated,
        );
    }

    /**
     * Ölçülemeyen blok (toplayıcı istisna attı ya da yetki yok).
     *
     * @param string $key
     * @param string $channel
     * @param int    $version
     * @param string $code    Makine tarafından okunabilir kod (ör. `collector_exception`)
     * @param string $message İnsan için kısa açıklama
     * @param string $collectedAt
     * @return array<string, mixed>
     */
    public static function unavailable($key, $channel, $version, $code, $message, $collectedAt)
    {
        return array(
            'key' => $key,
            'version' => (int) $version,
            'channel' => $channel,
            'status' => 'unavailable',
            'collected_at' => $collectedAt,
            'missing' => array(),
            'error' => array('code' => $code, 'message' => $message),
            'scan_truncated' => false,
        );
    }

    /**
     * Şu anki ölçüm anı — **UTC** ve saniye çözünürlüğünde ([`03`] §6 zarf alanı).
     *
     * @param int|null $timestamp
     * @return string
     */
    public static function collectedAt($timestamp = null)
    {
        $timestamp = $timestamp === null ? time() : (int) $timestamp;

        return gmdate('Y-m-d\TH:i:s\Z', $timestamp);
    }
}

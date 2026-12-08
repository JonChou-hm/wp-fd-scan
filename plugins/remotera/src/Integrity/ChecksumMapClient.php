<?php
declare(strict_types=1);
namespace Remotera\Agent\Integrity;

use Remotera\Agent\Agent\Support\CanonicalJson;
use Remotera\Agent\Integrity\Support\HttpFetcher;
use Remotera\Agent\Integrity\Support\OptionsStore;

/**
 * WordPress.org çekirdek checksum haritası (A4 spec §5.4; karar **A-04**).
 *
 * ## Kim çeker: **ajan**
 *
 * Harita `api.wordpress.org/core/checksums/1.0/?version=…&locale=…` üzerinden **ajan**
 * tarafından indirilir ve `remotera_integrity_state` içinde **`autoload = no`** olarak
 * önbelleklenir. Panel müşteri sitesine **bağlanmaz**; protokol sürümü 1'de kalır
 * (A-04; §12.6 S-02 uygulanmadı).
 *
 * ## Üç sonuç, üç **ayrı** hâl
 *
 * | Hâl | `source` | Kod | Anlamı |
 * |---|---|---|---|
 * | Harita alındı | `wporg` | — | Önbelleğe yazıldı |
 * | Önbellek taze | `cached` | — | Ağa **çıkılmadı** |
 * | Gövde boş / `checksums` yok | `unavailable` | `checksum_map_unavailable` | **Kalıcı**: bu sürüm için veri yok → `unsupported` |
 * | Harita < 500 dosya | `unavailable` | `checksum_map_too_small` | **Kalıcı**: kısmi/bozuk harita |
 * | Ağ hatası / zaman aşımı | `unavailable` | `checksum_source_unreachable` | **Geçici**: "şu an erişemedim" |
 *
 * Son iki satır **karıştırılamaz**: biri "veri yok" (hata değil), diğeri "erişemedim"
 * (izlenecek durum). İkisi de **bulgu üretmez** (false positive yasağı, T-17 ruhu).
 *
 * **Önbellek sürüm+locale anahtarıyla geçerlidir:** sürüm yükselince eski harita
 * kullanılmaz (yoksa "her dosya değişmiş" gibi **yanlış** bir sonuç doğardı).
 */
final class ChecksumMapClient
{
    /** `wp_options` anahtarı ([`03`] §2.3: `remotera_` öneki, `autoload = no`). */
    const CACHE_KEY = 'remotera_integrity_state';

    /**
     * Şüpheli derecede küçük harita eşiği (spec §5.4).
     *
     * Gerçek çekirdek haritaları ~2.000 dosya taşır; 500'ün altı **kısmi** bir yanıttır ve
     * onunla "her dosya değişmiş" demek, kullanıcıya **yanlış ihlal** gösterirdi.
     */
    const MIN_FILES = 500;

    /** Önbellek ömrü: harita sürüm başına sabittir, 12 saat fazlasıyla tazedir. */
    const CACHE_TTL_SECONDS = 43200;

    /** @var HttpFetcher */
    private $http;

    /** @var OptionsStore */
    private $options;

    /** @var string */
    private $url;

    /** @var int */
    private $timeoutSeconds;

    /** @var callable */
    private $clock;

    /**
     * @param HttpFetcher   $http
     * @param OptionsStore  $options
     * @param string        $url
     * @param int           $timeoutSeconds
     * @param callable|null $clock
     */
    public function __construct(HttpFetcher $http, OptionsStore $options, $url, $timeoutSeconds = 10, $clock = null)
    {
        $this->http = $http;
        $this->options = $options;
        $this->url = (string) $url;
        $this->timeoutSeconds = (int) $timeoutSeconds;
        $this->clock = $clock === null ? 'time' : $clock;
    }

    /**
     * @param string|null $version
     * @param string|null $locale
     * @return array{source: string, map: array<string, mixed>|null, sha256: string|null, error: string|null}
     */
    public function fetch($version, $locale)
    {
        $cached = $this->fromCache($version, $locale);

        if ($cached !== null) {
            return array(
                'source' => 'cached',
                'map' => $cached['map'],
                'sha256' => $this->sha256($cached['map']),
                'error' => null,
            );
        }

        $response = $this->http->get($this->endpoint($version, $locale), $this->timeoutSeconds);

        if ($response === null) {
            // **Geçici**: "şu an erişemedim" — `unsupported` DEĞİL.
            return array('source' => 'unavailable', 'map' => null, 'sha256' => null, 'error' => 'checksum_source_unreachable');
        }

        if ((int) $response['status'] !== 200) {
            return array('source' => 'unavailable', 'map' => null, 'sha256' => null, 'error' => 'checksum_source_unreachable');
        }

        $decoded = json_decode((string) $response['body'], true);

        if (! is_array($decoded) || ! isset($decoded['checksums']) || ! is_array($decoded['checksums']) || $decoded['checksums'] === array()) {
            // **Kalıcı**: bu sürüm/locale için veri yok (ya da gövde bozuk). Bulgu üretilmez.
            return array('source' => 'unavailable', 'map' => null, 'sha256' => null, 'error' => 'checksum_map_unavailable');
        }

        /** @var array<string, mixed> $map */
        $map = $decoded['checksums'];

        if (count($map) < self::MIN_FILES) {
            // Kısmi harita "her dosya değişmiş" alarmı üretirdi (T-17 ruhu).
            return array('source' => 'unavailable', 'map' => null, 'sha256' => null, 'error' => 'checksum_map_too_small');
        }

        $this->toCache($version, $locale, $map);

        return array('source' => 'wporg', 'map' => $map, 'sha256' => $this->sha256($map), 'error' => null);
    }

    /**
     * Önbelleği **geçersiz kılar** (sürüm değişimi, elle tazeleme).
     *
     * @return void
     */
    public function forget()
    {
        $this->options->set(self::CACHE_KEY, null, false);
    }

    /**
     * @param string|null $version
     * @param string|null $locale
     * @return array{map: array<string, mixed>}|null
     */
    private function fromCache($version, $locale)
    {
        $state = $this->options->get(self::CACHE_KEY);

        if (! is_array($state) || ! isset($state['version'], $state['locale'], $state['map'], $state['fetched_at'])) {
            return null;
        }

        // Sürüm **veya** locale değiştiyse harita geçersizdir: eski harita yanlış ihlal üretir.
        if ((string) $state['version'] !== (string) $version || (string) $state['locale'] !== (string) $locale) {
            return null;
        }

        if (! is_array($state['map']) || count($state['map']) < self::MIN_FILES) {
            return null;
        }

        $age = (int) call_user_func($this->clock) - (int) $state['fetched_at'];

        return $age > self::CACHE_TTL_SECONDS ? null : array('map' => $state['map']);
    }

    /**
     * @param string|null          $version
     * @param string|null          $locale
     * @param array<string, mixed> $map
     * @return void
     */
    private function toCache($version, $locale, array $map)
    {
        $this->options->set(self::CACHE_KEY, array(
            'version' => (string) $version,
            'locale' => (string) $locale,
            'fetched_at' => (int) call_user_func($this->clock),
            'map' => $map,
        ), false);
    }

    /**
     * @param string|null $version
     * @param string|null $locale
     * @return string
     */
    private function endpoint($version, $locale)
    {
        return $this->url.'?version='.rawurlencode((string) $version).'&locale='.rawurlencode((string) $locale);
    }

    /**
     * Haritanın **kanonik** parmak izi — panel `checksum_map_sha256` alanına yazar.
     *
     * Sıra sabitlenir (anahtara göre) ve kanonik JSON kullanılır: aynı harita iki farklı
     * sırayla gelse bile **aynı** özet çıkar ([`03`] §7.1).
     *
     * @param array<string, mixed> $map
     * @return string
     */
    private function sha256(array $map)
    {
        ksort($map);

        return hash('sha256', CanonicalJson::encode($map));
    }
}

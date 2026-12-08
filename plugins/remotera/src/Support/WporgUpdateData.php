<?php
declare(strict_types=1);
namespace Remotera\Agent\Support;

use Remotera\Agent\Agent\AgentConfig;
use Remotera\Agent\Agent\Support\BlockEnvelope;
use Remotera\Agent\Agent\Support\Environment;

/**
 * WP.org güncelleme verisi — **okuyucu + sınırlı tazeleyici** (A2 spec §5.4/§5.6).
 *
 * WordPress `update_plugins`/`update_themes` transient'ını **kendisi** günde ~2 kez tazeler.
 * Ajan saatte bir tarar; bu yüzden veri **okunur** ve yalnız `last_checked` yaşı
 * `config.update_check_interval`ı (varsayılan 12 saat) geçtiyse **bir kez** tazelenir —
 * her turda tazelemek sitenin dış istek sayısını 12 katına çıkarırdı. Karar `refresh()`te;
 * bu sınıf yalnız "elimizde ne var, ne kadar taze" sorusunu yanıtlar.
 *
 * **`is_wporg` ölçütü paket hostudur.** Kendi güncelleme sunucusu olan premium eklentiler
 * `response` haritasında **görünür**; "response'ta varsa WP.org" demek, WP.org'dan gelmeyen
 * bir sürümü resmî güncelleme gibi gösterirdi. Ölçüt bu yüzden `parse_url` ile **tam host**
 * eşleşmesidir (`downloads.wordpress.org`), dize araması değil.
 *
 * **Kanıt zorunluluğu (spec §5.4 kural 3):** `is_wporg = false` (premium/özel) yazmak bir
 * **iddiadır**. Bunun için transient'ın var **ve** `last_checked` taşıyor olması gerekir;
 * aksi hâlde tüm tespit alanları `null` döner ve toplayıcı onları `missing[]`e yazar.
 * "Varsayılan iyi değer" yasaktır ([`04`] §7).
 *
 * **PHP 7.4:** tip bildirimleri, `array()`, `??` yok; PHP 8 sözdizimi kullanılmaz.
 */
final class WporgUpdateData
{
    /** Eklenti güncelleme transient'ı — WordPress'in kanonik anahtarı. */
    const PLUGINS_TRANSIENT = 'update_plugins';

    /** Tema güncelleme transient'ı. */
    const THEMES_TRANSIENT = 'update_themes';

    /** WP.org paketlerinin hostu — `is_wporg` ölçütünün **tek** dayanağı. */
    const WORG_PACKAGE_HOST = 'downloads.wordpress.org';

    /** @var string */
    private $transientKey;

    /** @var bool */
    private $loaded = false;

    /** @var object|null */
    private $data;

    /** @var AgentConfig|null Ajan yapılandırması: tazeleme aralığının kaynağı. */
    private $config;

    /** @var Environment|null Yerel ortam kapısı ([`03`] §9.3). */
    private $environment;

    /**
     * @param string             $transientKey
     * @param AgentConfig|null   $config
     * @param Environment|null   $environment
     */
    public function __construct($transientKey = self::PLUGINS_TRANSIENT, AgentConfig $config = null, Environment $environment = null)
    {
        $this->transientKey = (string) $transientKey;
        $this->config = $config;
        $this->environment = $environment;
    }

    /**
     * @param AgentConfig|null $config
     * @param Environment|null $environment
     * @return WporgUpdateData
     */
    public static function plugins(AgentConfig $config = null, Environment $environment = null)
    {
        return new self(self::PLUGINS_TRANSIENT, $config, $environment);
    }

    /**
     * @param AgentConfig|null $config
     * @param Environment|null $environment
     * @return WporgUpdateData
     */
    public static function themes(AgentConfig $config = null, Environment $environment = null)
    {
        return new self(self::THEMES_TRANSIENT, $config, $environment);
    }

    /**
     * WP.org güncelleme verisini **gerekirse** tazeler (spec §5.6).
     *
     * WordPress transient'ı kendisi günde ~2 kez tazeler; ajan saatte bir taradığı için
     * veriyi **her turda** tazelemek sitenin dış istek sayısını 12 katına çıkarırdı.
     * Kural: `last_checked` yaşı `config.update_check_interval`ı (varsayılan 43200 sn)
     * geçtiyse bir kez çağır. `force = true` ("Şimdi Tara") aralığı yok sayar.
     *
     * **Tazeleme başarısızsa transient'a dokunulmaz** (WordPress kendi yazar): `last_checked`
     * değişmediyse veri **bayat** kalır ve `checkedAt()` eski anı bildirir. Yerel ortamda
     * ([`03`] §9.3) hiç istek atılmaz.
     *
     * @param bool $force
     * @return bool Gerçekten tazelendi mi (çağrı yapıldı **ve** `last_checked` ilerledi mi)
     */
    public function refresh($force = false)
    {
        if (! $force && ! $this->isRefreshDue()) {
            return false;
        }

        if ($this->environment !== null && $this->environment->isLocal()) {
            return false;
        }

        $function = $this->refreshFunction();

        if ($function === null || ! function_exists($function)) {
            return false;
        }

        $before = $this->hasEvidence() ? $this->lastChecked($this->data()) : 0;

        try {
            call_user_func($function);
        } catch (\Throwable $exception) {
            // Ağ hatası: WordPress transient'a **dokunmadı**; eski veri korunur.
            return false;
        }

        // Tembel okuma sıfırlanır: yeni transient okunacak.
        $this->loaded = false;
        $this->data = null;

        return $this->hasEvidence() && $this->lastChecked($this->data()) > $before;
    }

    /**
     * Tazeleme vakti geldi mi — veri yoksa ya da aralık geçtiyse.
     *
     * @return bool
     */
    public function isRefreshDue()
    {
        $data = $this->data();

        if ($data === null || $this->lastChecked($data) <= 0) {
            return true;
        }

        return (time() - $this->lastChecked($data)) >= $this->updateCheckInterval();
    }

    /**
     * Ajanın kendi tazeleme aralığı — panel `config`i, yoksa kanonik yedek (spec §6.7).
     *
     * @return int
     */
    public function updateCheckInterval()
    {
        return $this->config === null
            ? AgentConfig::FALLBACK_UPDATE_CHECK_INTERVAL
            : $this->config->updateCheckInterval();
    }

    /**
     * Transient anahtarına karşılık gelen WordPress tazeleme fonksiyonu.
     *
     * @return string|null
     */
    private function refreshFunction()
    {
        if ($this->transientKey === self::PLUGINS_TRANSIENT) {
            return 'wp_update_plugins';
        }

        return $this->transientKey === self::THEMES_TRANSIENT ? 'wp_update_themes' : null;
    }

    /**
     * @return string
     */
    public function transientKey()
    {
        return $this->transientKey;
    }

    /**
     * "Kanıt var mı?" — transient nesnesi **ve** `last_checked`.
     *
     * `last_checked` olmayan bir transient bayat olabilir; onu kanıt saymak, bayat veriye
     * dayanarak "premium" ya da "güncel" demek olurdu (spec §3.7: bayat veri `none` değildir).
     *
     * @return bool
     */
    public function hasEvidence()
    {
        $data = $this->data();

        return $data !== null && $this->lastChecked($data) > 0;
    }

    /**
     * WP.org kontrolünün **ölçüm anı** — UTC ISO 8601 ([`03`] §6 zarf biçimi).
     *
     * @return string|null
     */
    public function checkedAt()
    {
        if (! $this->hasEvidence()) {
            return null;
        }

        return BlockEnvelope::collectedAt($this->lastChecked($this->data()));
    }

    /**
     * Bir eklenti/tema için WP.org tespiti.
     *
     * **Dönüş sözleşmesi:** dört karar alanı da `null` olabilir ve `null` "kanıt yok" demektir
     * (çağıran `hasEvidence()` ile ayırır). `latest_version` **yalnız** gerçek bir teklifte
     * (`response`) dolar; `no_update` bir teklif değildir, uydurma sürüm yazılmaz.
     *
     * @param string $subject Eklenti için dosya (ör. `akismet/akismet.php`), tema için slug
     * @return array{is_wporg: bool|null, update_available: bool|null, latest_version: string|null, requires_wp: string|null, requires_php: string|null}
     */
    public function detect($subject)
    {
        $unknown = array(
            'is_wporg' => null,
            'update_available' => null,
            'latest_version' => null,
            'requires_wp' => null,
            'requires_php' => null,
        );

        if (! $this->hasEvidence()) {
            return $unknown;
        }

        $subject = (string) $subject;
        $data = $this->data();
        $response = $this->map($data, 'response');
        $noUpdate = $this->map($data, 'no_update');

        if (isset($response[$subject])) {
            $entry = $this->entry($response[$subject]);

            // Teklif var: `new_version` WP.org'dan geliyor, `requires*` da teklifin alanları.
            return array(
                'is_wporg' => $this->isWporgPackage(isset($entry['package']) ? $entry['package'] : null),
                'update_available' => true,
                'latest_version' => $this->stringOrNull(isset($entry['new_version']) ? $entry['new_version'] : null),
                'requires_wp' => $this->stringOrNull(isset($entry['requires']) ? $entry['requires'] : null),
                'requires_php' => $this->stringOrNull(isset($entry['requires_php']) ? $entry['requires_php'] : null),
            );
        }

        if (isset($noUpdate[$subject])) {
            $entry = $this->entry($noUpdate[$subject]);

            // WP.org bu slug'ı tanıyor ama güncelleme yok. `requires*` satırda gerçek veridir.
            return array(
                'is_wporg' => true,
                'update_available' => false,
                'latest_version' => null,
                'requires_wp' => $this->stringOrNull(isset($entry['requires']) ? $entry['requires'] : null),
                'requires_php' => $this->stringOrNull(isset($entry['requires_php']) ? $entry['requires_php'] : null),
            );
        }

        // İki listede de yok: transient **taze** olduğu için bu bir kanıttır (premium/özel).
        return array(
            'is_wporg' => false,
            'update_available' => false,
            'latest_version' => null,
            'requires_wp' => null,
            'requires_php' => null,
        );
    }

    /**
     * Paket hostu **birebir** `downloads.wordpress.org` mu.
     *
     * `parse_url` ile host çıkarılır: `strpos` ile yol içinde geçen `downloads.wordpress.org`
     * (ör. `evil.example.com/downloads.wordpress.org/x.zip`) yanlışlıkla WP.org sayılırdı.
     *
     * @param mixed $package
     * @return bool
     */
    private function isWporgPackage($package)
    {
        if (! is_string($package) || $package === '') {
            return false;
        }

        // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- WordPress dışı (test/CLI) bağlamda wp_parse_url yok; üretimde o kullanılır.
        $host = function_exists('wp_parse_url') ? wp_parse_url($package, PHP_URL_HOST) : parse_url($package, PHP_URL_HOST);

        return is_string($host) && strtolower($host) === self::WORG_PACKAGE_HOST;
    }

    /**
     * Transient'ı **bir kez** okur (tembel).
     *
     * @return object|null
     */
    private function data()
    {
        if ($this->loaded) {
            return $this->data;
        }

        $this->loaded = true;
        $this->data = null;

        if (! function_exists('get_site_transient')) {
            return null;
        }

        $data = get_site_transient($this->transientKey);

        if (is_object($data)) {
            $this->data = $data;
        }

        return $this->data;
    }

    /**
     * @param object $data
     * @return int
     */
    private function lastChecked($data)
    {
        return isset($data->last_checked) ? (int) $data->last_checked : 0;
    }

    /**
     * @param object $data
     * @param string $key
     * @return array<string, mixed>
     */
    private function map($data, $key)
    {
        if (! isset($data->{$key}) || ! is_array($data->{$key})) {
            return array();
        }

        return $data->{$key};
    }

    /**
     * @param mixed $value
     * @return array<string, mixed>
     */
    private function entry($value)
    {
        if (is_array($value)) {
            return $value;
        }

        return is_object($value) ? (array) $value : array();
    }

    /**
     * @param mixed $value
     * @return string|null
     */
    private function stringOrNull($value)
    {
        return is_string($value) && $value !== '' ? $value : null;
    }
}

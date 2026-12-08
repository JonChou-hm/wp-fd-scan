<?php
declare(strict_types=1);
namespace Remotera\Agent\Agent;

/**
 * Panelin `config` nesnesi — **çalışma zamanı** aralıklarının tek kaynağı
 * ([`03`](../../../docs/architecture/03-agent-protocol.md) §3.1/§3.6).
 *
 * `connect` yanıtındaki `config` ve `GET /config` yanıtı **aynı** nesnedir; bu sınıf onu
 * `wp_options`ta saklar ve değerleri tipli erişimle sunar. Aralıkları ajan koduna gömmek,
 * panelin aralığı ajan güncellemesi olmadan değiştirememesi demekti — iki tarafın aralık
 * tablosu **sessizce** ayrışırdı.
 *
 * **Yedekler kanoniktir** (spec §6.7): panel alanı göndermezse (eski panel, eksik alan)
 * `update_check_interval = 43200`, `max_update_duration_seconds = 600`,
 * `agent_archive_keep_hours = 24` ve blok aralıkları [`02`] §5.1 tablosudur. Yedek yazmak
 * **uydurma değer** değildir: kanonik tablonun kendisidir; "bilinmiyor" olsaydı ajan hiç
 * tarama yapamazdı.
 *
 * **Bilinmeyen blok anahtarı yok sayılır** ([`03`] §11): panel ajandan önce güncellenip yeni
 * bir blok eklerse, ajan onu toplamaya çalışmaz — panel onu reddederdi.
 *
 * **PHP 7.4:** tip bildirimleri, `array()`; PHP 8 sözdizimi kullanılmaz.
 */
final class AgentConfig
{
    /** `wp_options` anahtarı — `autoload = no` (yalnız tarama yollarında okunur). */
    const OPTION = 'remotera_wp_config';

    /** `/config` tazeleme aralığı (saniye) — spec §5.6: günde bir. */
    const REFRESH_INTERVAL_SECONDS = 86400;

    /** Panel alanı yoksa düşülen kanonik değerler (spec §6.7). */
    const FALLBACK_UPDATE_CHECK_INTERVAL = 43200;
    const FALLBACK_MAX_UPDATE_DURATION_SECONDS = 600;
    const FALLBACK_ARCHIVE_KEEP_HOURS = 24;

    /** Checksum haritası ucu — ücretsiz ve anahtarsızdır (A4 spec §5.4). */
    const FALLBACK_CHECKSUM_URL = 'https://api.wordpress.org/core/checksums/1.0/';

    /** Panel ayarı yoksa tam tarama (A-07: `1.000` **string**). */
    const FALLBACK_SAMPLE_RATIO = '1.000';

    /** Harita çekimi için zaman aşımı: tarama bütçesini yememeli. */
    const FALLBACK_INTEGRITY_TIMEOUT_SECONDS = 10;

    /** Bir isteğin toplam bütçesi ([`03`] §3.1: `request_budget_seconds` = 20). */
    const FALLBACK_REQUEST_BUDGET_SECONDS = 20;

    /**
     * Kanonik blok aralıkları ([`02`](../../../docs/architecture/02-data-model.md) §5.1).
     *
     * Ajanın **uyguladığı** blokların listesidir: tanımadığı bir anahtar panel `config`inde
     * görünse bile yok sayılır ([`03`] §11).
     *
     * @var array<string, int>
     */
    const FALLBACK_BLOCK_INTERVALS = array(
        'core' => 300,
        'runtime' => 300,
        'database' => 900,
        'cron' => 300,
        'filesystem' => 86400,
        'plugins' => 3600,
        'themes' => 3600,
        // A2x (spec §3): bekleyen dil paketleri saatlik snapshot.
        'translations' => 3600,
        // A4 (spec §5.2): kullanıcı istatistikleri saatlik snapshot.
        'users' => 3600,
        // A4 (spec §5.3): hardening kontrolleri saatlik snapshot.
        'hardening' => 3600,
        // A4 (spec §5.4): bütünlük taraması **günlük** (ağır iş: tüm çekirdek dosyaları).
        'integrity' => 86400,
    );

    /** @var string */
    private $optionName;

    /**
     * @param string|null $optionName
     */
    public function __construct($optionName = null)
    {
        $this->optionName = $optionName === null ? self::OPTION : (string) $optionName;
    }

    /**
     * Panelin `config` nesnesini saklar (bağlanma ve `/config` yanıtı).
     *
     * @param array<string, mixed> $config
     * @param int|null             $now
     * @return void
     */
    public function store(array $config, $now = null)
    {
        $now = $now === null ? time() : (int) $now;

        $this->persist(array(
            'config' => $config,
            // 429 işareti **tüketilir**: tazeleme yapıldı.
            'refresh_requested' => false,
            'refreshed_at' => $now,
        ));
    }

    /**
     * Kayıtlı `config` nesnesi; yoksa **boş dizi** (uydurma değer yok).
     *
     * @return array<string, mixed>
     */
    public function all()
    {
        $stored = $this->stored();

        return isset($stored['config']) && is_array($stored['config']) ? $stored['config'] : array();
    }

    /**
     * Blok aralıkları — panel değeri varsa o, yoksa kanonik yedek.
     *
     * Yalnız ajanın **tanıdığı** bloklar döner; panelin eklediği bilinmeyen anahtar yok
     * sayılır ([`03`] §11).
     *
     * @return array<string, int>
     */
    public function blockIntervals()
    {
        $configured = $this->all();
        $intervals = array();

        foreach (self::FALLBACK_BLOCK_INTERVALS as $block => $fallback) {
            $value = isset($configured['block_intervals'][$block]) ? $configured['block_intervals'][$block] : null;
            $intervals[$block] = is_numeric($value) && (int) $value > 0 ? (int) $value : $fallback;
        }

        return $intervals;
    }

    /**
     * @param string $block
     * @return int|null Yedekte olmayan blok için `null` (sessiz varsayılan yok)
     */
    public function intervalFor($block)
    {
        $block = (string) $block;

        if (! array_key_exists($block, self::FALLBACK_BLOCK_INTERVALS)) {
            return null;
        }

        return self::fallbackIntervalFor($block) === null ? null : $this->blockIntervals()[$block];
    }

    /**
     * @param string $block
     * @return int|null
     */
    public static function fallbackIntervalFor($block)
    {
        $block = (string) $block;

        return array_key_exists($block, self::FALLBACK_BLOCK_INTERVALS)
            ? self::FALLBACK_BLOCK_INTERVALS[$block]
            : null;
    }

    /**
     * WP.org güncelleme kontrolünü ajanın **kendisinin** tetikleme aralığı (sn).
     *
     * @return int
     */
    public function updateCheckInterval()
    {
        return $this->positiveInt('update_check_interval', self::FALLBACK_UPDATE_CHECK_INTERVAL);
    }

    /**
     * @return int
     */
    /**
     * Checksum haritasının ucu ([`03`] §3.1; karar A-04: haritayı **ajan** indirir).
     *
     * @return string
     */
    public function checksumUrl()
    {
        $configured = $this->all();
        $value = isset($configured['integrity_checksum_url']) ? $configured['integrity_checksum_url'] : null;

        return is_string($value) && $value !== '' ? $value : self::FALLBACK_CHECKSUM_URL;
    }

    /**
     * Örnekleme oranı — **string** taşınır ([`05`] §2; C-06: float yasak).
     *
     * Böylece `"1.000"` panelden geldiği gibi kalır ve `payload_hash` platforma göre
     * değişmez; orana çevrim yalnız tarayıcıda yapılır.
     *
     * @return string
     */
    public function sampleRatio()
    {
        $configured = $this->all();
        $value = isset($configured['integrity_sample_ratio']) ? $configured['integrity_sample_ratio'] : null;

        if (is_string($value) && $value !== '') {
            return $value;
        }

        // Sayı gelirse (eski panel) **string'e** çevrilir: float yasağı tavizsizdir.
        return is_numeric($value) ? number_format((float) $value, 3, '.', '') : self::FALLBACK_SAMPLE_RATIO;
    }

    /**
     * İstek bütçesi — tarama bu süreyi aşarsa **kısmi** sonuç gönderilir (§5.4).
     *
     * @return int
     */
    public function requestBudgetSeconds()
    {
        return $this->positiveInt('request_budget_seconds', self::FALLBACK_REQUEST_BUDGET_SECONDS);
    }

    /**
     * @return int
     */
    public function integrityTimeoutSeconds()
    {
        return $this->positiveInt('integrity_timeout_seconds', self::FALLBACK_INTEGRITY_TIMEOUT_SECONDS);
    }

    public function maxUpdateDurationSeconds()
    {
        return $this->positiveInt('max_update_duration_seconds', self::FALLBACK_MAX_UPDATE_DURATION_SECONDS);
    }

    /**
     * @return int
     */
    public function archiveKeepHours()
    {
        return $this->positiveInt('agent_archive_keep_hours', self::FALLBACK_ARCHIVE_KEEP_HOURS);
    }

    /**
     * Son başarılı `/config` tazelemesi; hiç yoksa `null` (uydurma zaman yok).
     *
     * @return int|null
     */
    public function lastRefreshedAt()
    {
        $stored = $this->stored();

        return isset($stored['refreshed_at']) && (int) $stored['refreshed_at'] > 0
            ? (int) $stored['refreshed_at']
            : null;
    }

    /**
     * 429 sonrası tazeleme isteği işaretlenir ([`03`] §3.6).
     *
     * @return void
     */
    public function requestRefresh()
    {
        $stored = $this->stored();
        $stored['refresh_requested'] = true;

        $this->persist($stored);
    }

    /**
     * `/config` çağrısı vakti geldi mi?
     *
     * Üç tetik: hiç tazelenmemiş, 24 saat geçmiş, ya da 429 sonrası istek işaretlenmiş.
     *
     * @param int|null $now
     * @return bool
     */
    public function isRefreshDue($now = null)
    {
        $stored = $this->stored();

        if (! empty($stored['refresh_requested'])) {
            return true;
        }

        $last = $this->lastRefreshedAt();

        if ($last === null) {
            return true;
        }

        $now = $now === null ? time() : (int) $now;

        return $now - $last >= self::REFRESH_INTERVAL_SECONDS;
    }

    /**
     * @return void
     */
    public function forget()
    {
        if (function_exists('delete_option')) {
            delete_option($this->optionName);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function stored()
    {
        if (! function_exists('get_option')) {
            return array();
        }

        $stored = get_option($this->optionName, array());

        return is_array($stored) ? $stored : array();
    }

    /**
     * @param array<string, mixed> $value
     * @return void
     */
    private function persist(array $value)
    {
        if (! function_exists('get_option')) {
            return;
        }

        if (get_option($this->optionName, null) === null && function_exists('add_option')) {
            add_option($this->optionName, $value, '', 'no');

            return;
        }

        if (function_exists('update_option')) {
            update_option($this->optionName, $value);
        }
    }

    /**
     * @param string $key
     * @param int    $fallback
     * @return int
     */
    private function positiveInt($key, $fallback)
    {
        $configured = $this->all();
        $value = isset($configured[$key]) ? $configured[$key] : null;

        return is_numeric($value) && (int) $value > 0 ? (int) $value : $fallback;
    }
}

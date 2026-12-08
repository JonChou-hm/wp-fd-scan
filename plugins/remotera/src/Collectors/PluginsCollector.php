<?php
declare(strict_types=1);
namespace Remotera\Agent\Collectors;

use Remotera\Agent\Agent\AgentConfig;
use Remotera\Agent\Agent\Support\Environment;
use Remotera\Agent\Agent\Support\Limits;
use Remotera\Agent\Support\BlockSizeBudget;
use Remotera\Agent\Support\WporgUpdateData;

/**
 * `plugins` bloğu — kanonik zorunlu alanlar ([`03`](../../../docs/architecture/03-agent-protocol.md)
 * §6.2; A2 spec §5.2/§5.4).
 *
 * **Yükleme disiplini (spec §5.1):** `get_plugins()`, `get_mu_plugins()`, `get_dropins()` ve
 * `is_plugin_active()` WordPress'te `wp-admin/includes/plugin.php` içindedir ve cron/ön uç
 * bağlamında **yüklü değildir**. Bu dosyalar burada `require_once` ile yüklenir; eksik
 * yükleme A2'nin en olası "çalışıyor ama hep `unavailable`" hatasıdır.
 *
 * **`is_wporg` ağ çağrısıyla bulunmaz:** WordPress'in **kendi** güncelleme kontrolünün
 * sonucundan okunur ([`WporgUpdateData`]); ajan kendi başına WP.org'a istek atmaz.
 *
 * **`missing[]` ayrımı:**
 *   - `version`/`name` başlıkta yoksa **eksiktir** (`null` → `missing[]`): bozuk bir eklentiyi
 *     "sürümü yok" diye gizlemek yerine bildiririz.
 *   - `requires_wp`/`requires_php` ne teklifte ne başlıkta yoksa **üretilmiş `null`**dur:
 *     "hiçbir yerde bildirilmemiş" **cevabıdır**. Eksik saysaydık `requires_php` bildirmeyen
 *     her eklenti bloğu kalıcı `incomplete` olur ve eksik uyarısı anlamını yitirirdi.
 *   - `is_wporg`/`update_available`/`latest_version` **kanıt yokken** eksiktir: panel
 *     "güncel" **diyemez** ([`04`] §7).
 *
 * **`is_active`:** `mu-plugins` koşulsuz yüklenir ve drop-in'ler varlıklarıyla devrededir;
 * `is_plugin_active()` ikisi için de `false` der ve **yüklü** bir bileşeni "kapalı"
 * gösterirdi. Bu yüzden ikisi `true` işaretlenir; normal eklentide tek site + (multisite'ta)
 * ağ geneli aktiflik birleşir (V-16).
 *
 * **PHP 7.4:** tip bildirimleri, `array()`, `??` yok; PHP 8 sözdizimi kullanılmaz.
 */
final class PluginsCollector extends AbstractCollector implements WporgRefreshable
{
    /** Otomatik güncelleme listesinin **kanonik** seçenek adı (`wp_options`). */
    const AUTO_UPDATE_OPTION = 'auto_update_plugins';

    /** Eklenti API'sinin dosyası (göreli, `ABSPATH`e göre). */
    const PLUGIN_API = 'wp-admin/includes/plugin.php';

    /** Güncelleme API'sinin dosyası — `wp_update_plugins()` buradadır. */
    const UPDATE_API = 'wp-admin/includes/update.php';

    /** @var WporgUpdateData|null */
    private $wporg;

    /** @var Environment */
    private $environment;

    /** @var string */
    private $rootPath;

    /** @var BlockSizeBudget|null Paylaşılan bayt bütçesi (413'ta `halve()` ile küçülür). */
    private $budget;

    /** @var AgentConfig|null Aralıkların kaynağı ([`03`] §3.1). */
    private $config;

    /** @var bool `collect.snapshot {force: true}` işareti — `collect()` içinde tüketilir. */
    private $forceWporg = false;

    /**
     * @param WporgUpdateData|null  $wporg
     * @param Environment|null      $environment
     * @param string|null           $rootPath
     * @param BlockSizeBudget|null  $budget
     * @param AgentConfig|null      $config
     */
    public function __construct(
        WporgUpdateData $wporg = null,
        Environment $environment = null,
        $rootPath = null,
        BlockSizeBudget $budget = null,
        AgentConfig $config = null
    ) {
        $this->wporg = $wporg;
        $this->environment = $environment === null ? new Environment() : $environment;
        $this->budget = $budget;
        $this->config = $config;

        if ($rootPath === null) {
            $rootPath = defined('ABSPATH') ? ABSPATH : '';
        }

        $this->rootPath = rtrim((string) $rootPath, '/\\');
    }

    public function key()
    {
        return 'plugins';
    }

    public function channel()
    {
        return 'snapshot';
    }

    /**
     * Aralık **panel `config`inden** gelir ([`03`] §3.1); yoksa kanonik yedek (3600 sn).
     *
     * @return int
     */
    public function intervalSeconds()
    {
        $configured = $this->config === null ? null : $this->config->intervalFor('plugins');

        return $configured === null ? AgentConfig::fallbackIntervalFor('plugins') : $configured;
    }

    /**
     * "Şimdi Tara": bir sonraki toplamada WP.org verisi **zorla** tazelenir (spec §5.6).
     *
     * @return void
     */
    public function forceWporgRefresh()
    {
        $this->forceWporg = true;
    }

    public function collect()
    {
        $this->loadPluginApi();

        if (! function_exists('get_plugins')) {
            // Hiçbir şey ölçülemez. Boş bir liste göndermek "sitede eklenti yok" gibi okunurdu;
            // istisna, kayıt defteri tarafından `unavailable`a çevrilir ve görünür olur.
            throw new \RuntimeException('plugin_api_unavailable');
        }

        $wporg = $this->wporg === null
            ? WporgUpdateData::plugins($this->config, $this->environment)
            : $this->wporg;

        // Tazeleme **kararı** burada verilir (spec §5.6): 12 saat geçmediyse çağrı yok.
        // `force` "Şimdi Tara"dır ve aralığı yok sayar; bayrak tek kullanımlıktır.
        $wporg->refresh($this->forceWporg);
        $this->forceWporg = false;

        $evidence = $wporg->hasEvidence();
        $checkedAt = $wporg->checkedAt();
        $items = $this->items($wporg, $evidence);

        // İki kapı (D-01): kanonik **500 öğe tavanı** ve **bayt bütçesi**; hangisi önce
        // bağlarsa kırpma oradadır. `item_count` **gerçek toplamı** taşır ve kırpılmaz.
        $total = count($items);
        $keep = $this->visibleCount($items, $checkedAt, $total);

        return $this->envelope(array_slice($items, 0, $keep), $total, $keep < $total, $checkedAt);
    }

    /**
     * Kaç öğe gönderilecek — kanonik öğe tavanı **ve** bayt bütçesi (D-01).
     *
     * 500 öğe tavanı önce uygulanır (kanonik sınır), sonra bayt kapısı: bütçeye sığan en
     * büyük önek ikili aramayla bulunur. Kırpma **ilk N öğe**dir; liste slug'a göre sıralı
     * olduğu için sonuç deterministiktir.
     *
     * @param list<array<string, mixed>> $items
     * @param string|null                $checkedAt
     * @param int                        $total
     * @return int
     */
    private function visibleCount(array $items, $checkedAt, $total)
    {
        $keep = min($total, Limits::ARRAY_ITEMS_MAX);
        $prefix = array_slice($items, 0, $keep);

        return $this->budget()->largestPrefix($prefix, function (array $candidate) use ($checkedAt, $total) {
            return (string) json_encode(
                $this->envelope($candidate, $total, count($candidate) < $total, $checkedAt)
            );
        });
    }

    /**
     * Blok gövdesi — zarf **ölçümü** ile teslim edilen gövde aynı koddan gelir; aksi hâlde
     * bütçe yanlış şeyi ölçerdi.
     *
     * @param list<array<string, mixed>> $items Görünür (kırpılmış) öğeler
     * @param int                        $total Gerçek toplam (kırpılmaz, D-01)
     * @param bool                       $truncated
     * @param string|null                $checkedAt
     * @return array<string, mixed>
     */
    private function envelope(array $items, $total, $truncated, $checkedAt)
    {
        // `items` **önce** tohumlanır: liste boşsa bile payload `"items": []` taşır (kanonik
        // şema boş diziyi de ister; noktalı yol tek başına boş diziyi ifade edemez).
        $fields = array(
            'items' => array(),
            'item_count' => $total,
            'wporg_checked_at' => $checkedAt === null ? $this->producedNull() : $checkedAt,
        );

        foreach ($items as $index => $item) {
            foreach ($item as $field => $value) {
                $fields['items.'.$index.'.'.$field] = $value;
            }
        }

        return $this->buildEnvelope($fields, $truncated);
    }

    /**
     * Paylaşılan bütçe; verilmemişse kanonik varsayılan (2 MiB × 0.9).
     *
     * @return BlockSizeBudget
     */
    private function budget()
    {
        return $this->budget === null ? new BlockSizeBudget() : $this->budget;
    }

    /**
     * Eklenti + mu-plugin + drop-in listesi, **slug'a göre artan bayt sırasında**.
     *
     * Sıra `payload_hash` kararlılığının şartıdır ([`03`] §7.1 kural 10): sırasız üretim her
     * taramada "değişti" der ve `site_block_changes`i şişirirdi.
     *
     * @param WporgUpdateData $wporg
     * @param bool            $evidence
     * @return list<array<string, mixed>>
     */
    private function items(WporgUpdateData $wporg, $evidence)
    {
        $multisite = (bool) $this->environment->isMultisite();
        $autoUpdate = $this->autoUpdatePlugins();
        $collected = array();

        // Sıra **öncelik** sırasıdır: aynı slug iki kaynakta görünürse normal eklenti kazanır.
        $this->append($collected, $this->entries('get_plugins'), 'plugin', $wporg, $evidence, $autoUpdate, $multisite);
        $this->append($collected, $this->entries('get_mu_plugins'), 'mu', $wporg, $evidence, $autoUpdate, $multisite);
        $this->append($collected, $this->entries('get_dropins'), 'dropin', $wporg, $evidence, $autoUpdate, $multisite);

        ksort($collected, SORT_STRING);

        return array_values($collected);
    }

    /**
     * @param array<string, array<string, mixed>> $collected
     * @param array<string, mixed>                $entries
     * @param string                              $kind
     * @param WporgUpdateData                     $wporg
     * @param bool                                $evidence
     * @param list<string>                        $autoUpdate
     * @param bool                                $multisite
     * @return void
     */
    private function append(array &$collected, array $entries, $kind, WporgUpdateData $wporg, $evidence, array $autoUpdate, $multisite)
    {
        foreach ($entries as $file => $data) {
            $file = (string) $file;
            $slug = $this->slug($file, $kind);

            if ($slug === '' || isset($collected[$slug])) {
                continue;
            }

            $data = is_array($data) ? $data : (is_object($data) ? (array) $data : array());

            $collected[$slug] = $this->item($slug, $file, $data, $kind, $wporg, $evidence, $autoUpdate, $multisite);
        }
    }

    /**
     * Tek kanonik öğe — alan **sırası** kanonik listeyle aynıdır (test bunu ölçer).
     *
     * @param string               $slug
     * @param string               $file
     * @param array<string, mixed> $data
     * @param string               $kind
     * @param WporgUpdateData      $wporg
     * @param bool                 $evidence
     * @param list<string>         $autoUpdate
     * @param bool                 $multisite
     * @return array<string, mixed>
     */
    private function item($slug, $file, array $data, $kind, WporgUpdateData $wporg, $evidence, array $autoUpdate, $multisite)
    {
        $detected = $evidence ? $wporg->detect($file) : null;

        return array(
            'slug' => $slug,
            // `name`/`version` başlıktan; yoksa **eksik** (uydurma değer yok).
            'name' => $this->header($data, 'Name'),
            // **Drop-in istisnası:** WordPress drop-in'leri tek dosyadır ve sürüm başlığı
            // **taşımaz** (`maintenance.php`, `advanced-cache.php` …). Bu yüzden sürümün
            // yokluğu "ölçemedim" değil, **ölçtüm: sürümü yok**tur. Eksik sayıldığında
            // drop-in'i olan her site kalıcı `plugins incomplete` görünüyordu (2026-10-24'te
            // sahada ölçüldü: `missing[] = items.7.version`, öğe `maintenance.php`).
            // Başlık **varsa** yine okunur: bazı drop-in'ler sürüm bildirir.
            'version' => $kind === 'dropin'
                ? $this->produced($this->header($data, 'Version'))
                : $this->header($data, 'Version'),
            'is_active' => $this->isActive($kind, $file, $multisite),
            'is_mu' => $kind === 'mu',
            'is_dropin' => $kind === 'dropin',
            'auto_update' => $kind === 'plugin' ? in_array($file, $autoUpdate, true) : false,
            // Zincir: WP.org teklifi → başlık → üretilmiş `null` (spec §5.4).
            'requires_wp' => $this->produced($this->firstOf(
                $detected === null ? null : $detected['requires_wp'],
                $this->header($data, 'RequiresWP')
            )),
            'requires_php' => $this->produced($this->firstOf(
                $detected === null ? null : $detected['requires_php'],
                $this->header($data, 'RequiresPHP')
            )),
            'is_wporg' => $detected === null ? null : $detected['is_wporg'],
            'update_available' => $detected === null ? null : $detected['update_available'],
            // Teklif yoksa `latest_version` **üretilmiş** `null`dur ("güncelleme yok" cevabı).
            'latest_version' => $detected === null
                ? null
                : $this->produced($detected['latest_version']),
        );
    }

    /**
     * `is_active` — bkz. sınıf açıklaması.
     *
     * @param string $kind
     * @param string $file
     * @param bool   $multisite
     * @return bool
     */
    private function isActive($kind, $file, $multisite)
    {
        if ($kind !== 'plugin') {
            return true;
        }

        if (function_exists('is_plugin_active') && is_plugin_active($file)) {
            return true;
        }

        return $multisite
            && function_exists('is_plugin_active_for_network')
            && is_plugin_active_for_network($file);
    }

    /**
     * Kanonik slug (spec §5.2): dizinli eklentide **dizin adı**, mu-plugin/drop-in ve tek
     * dosyalık eklentide **dosya adı** (uzantısız).
     *
     * @param string $file
     * @param string $kind
     * @return string
     */
    private function slug($file, $kind)
    {
        $file = ltrim(str_replace('\\', '/', $file), '/');

        if ($kind === 'plugin' && strpos($file, '/') !== false) {
            return substr($file, 0, strpos($file, '/'));
        }

        $base = basename($file);

        return substr($base, -4) === '.php' ? substr($base, 0, -4) : $base;
    }

    /**
     * `auto_update_plugins` seçeneği — WP'nin otomatik güncelleme listesi (dosya → açık).
     *
     * @return list<string>
     */
    private function autoUpdatePlugins()
    {
        if (! function_exists('get_option')) {
            return array();
        }

        $list = get_option(self::AUTO_UPDATE_OPTION, array());

        return is_array($list) ? array_map('strval', array_values($list)) : array();
    }

    /**
     * `wp-admin/includes/plugin.php` ve `update.php` — **yalnız eksikse** yüklenir.
     *
     * @return void
     */
    private function loadPluginApi()
    {
        if (! function_exists('get_plugins')) {
            $this->requireOnce(self::PLUGIN_API);
        }

        // `wp_update_plugins()` güncelleme tazeleme yolunun kapısıdır (spec §5.6); cron
        // bağlamında hazır olması gerekir. Adım 5'te **çağrılmaz**, yalnız yüklenir.
        if (! function_exists('wp_update_plugins')) {
            $this->requireOnce(self::UPDATE_API);
        }
    }

    /**
     * @param string $relative
     * @return void
     */
    private function requireOnce($relative)
    {
        if ($this->rootPath === '') {
            return;
        }

        $path = $this->rootPath.'/'.ltrim($relative, '/');

        // Okunamayan dosyayı `require_once` etmek ölümcül hatadır; çağıran bunun yerine
        // "ölçemedim"i görür (eksik veri uydurulmaz).
        if (! is_readable($path)) {
            return;
        }

        require_once $path;
    }

    /**
     * @param string $function
     * @return array<string, mixed>
     */
    private function entries($function)
    {
        if (! function_exists($function)) {
            return array();
        }

        $entries = $function();

        return is_array($entries) ? $entries : array();
    }

    /**
     * Başlık değeri; boş/eksikse `null`.
     *
     * @param array<string, mixed> $data
     * @param string               $key
     * @return string|null
     */
    private function header(array $data, $key)
    {
        if (! isset($data[$key]) || ! is_string($data[$key])) {
            return null;
        }

        $value = trim($data[$key]);

        return $value === '' ? null : $value;
    }

    /**
     * @param string|null $primary
     * @param string|null $fallback
     * @return string|null
     */
    private function firstOf($primary, $fallback)
    {
        if (is_string($primary) && $primary !== '') {
            return $primary;
        }

        if (is_string($fallback) && $fallback !== '') {
            return $fallback;
        }

        return null;
    }

    /**
     * `null` → "üretilmiş null" (payload'da `null`, `missing[]`te **değil**).
     *
     * @param string|null $value
     * @return string|object|null
     */
    private function produced($value)
    {
        return $value === null ? $this->producedNull() : $value;
    }
}

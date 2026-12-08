<?php
declare(strict_types=1);
namespace Remotera\Agent\Collectors;

use Remotera\Agent\Agent\AgentConfig;
use Remotera\Agent\Agent\Support\Environment;
use Remotera\Agent\Agent\Support\Limits;
use Remotera\Agent\Support\BlockSizeBudget;
use Remotera\Agent\Support\WporgUpdateData;

/**
 * `themes` bloğu — kanonik zorunlu alanlar ([`03`](../../../docs/architecture/03-agent-protocol.md)
 * §6.2; A2 spec §5.3).
 *
 * **Aktiflik yalnız `get_stylesheet()` eşleşmesidir.** `get_template()` de karşılaştırılsaydı
 * aktif bir child temada **ebeveyn** de "aktif" görünürdü; kullanıcı hangi temanın gerçekten
 * çalıştığını göremezdi. Child aktifken child `true`, ebeveyn `false` olur.
 *
 * **`is_parent ⇔ parent_slug IS NULL` (C-20).** İki alan birbirinden bağımsız hesaplanmaz:
 * `parent_slug` **esastır**, `is_parent` ondan türetilir. `WP_Theme::parent()` bir nesne
 * döndürüp stylesheet'i boşsa "ebeveyn yok" sayılır; çelişki bloğu `incomplete` **yapmaz**
 * (kanonik [`02`] §3.3 kararı, panel aynı normalizasyonu uygular).
 *
 * **`version`/`name` başlıkta yoksa eksiktir** (`missing[]`); `parent_slug = null` ise
 * **üretilmiş** bir cevaptır ("ebeveyn yok"). Güncelleme alanları (`update_available`,
 * `latest_version`) kanıt yokken eksiktir: "güncel" **denemez** ([`04`] §7).
 *
 * **PHP 7.4:** tip bildirimleri, `array()`; PHP 8 sözdizimi kullanılmaz.
 */
final class ThemesCollector extends AbstractCollector implements WporgRefreshable
{
    /** @var WporgUpdateData|null */
    private $wporg;

    /** @var BlockSizeBudget|null Paylaşılan bayt bütçesi (413'ta `halve()` ile küçülür). */
    private $budget;

    /** @var AgentConfig|null Aralıkların kaynağı ([`03`] §3.1). */
    private $config;

    /** @var Environment|null Yerel ortam kapısı (WP.org tazelemesi için). */
    private $environment;

    /** @var bool `collect.snapshot {force: true}` işareti — `collect()` içinde tüketilir. */
    private $forceWporg = false;

    /**
     * @param WporgUpdateData|null $wporg
     * @param BlockSizeBudget|null $budget
     * @param AgentConfig|null     $config
     * @param Environment|null     $environment
     */
    public function __construct(
        WporgUpdateData $wporg = null,
        BlockSizeBudget $budget = null,
        AgentConfig $config = null,
        Environment $environment = null
    ) {
        $this->wporg = $wporg;
        $this->budget = $budget;
        $this->config = $config;
        $this->environment = $environment;
    }

    public function key()
    {
        return 'themes';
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
        $configured = $this->config === null ? null : $this->config->intervalFor('themes');

        return $configured === null ? AgentConfig::fallbackIntervalFor('themes') : $configured;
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
        // `wp_get_themes()` `wp-includes/theme.php` içindedir ve çekirdekle **her** bağlamda
        // yüklenir; yoksa hiçbir şey ölçülemez. Boş liste göndermek "tema yok" gibi okunurdu.
        if (! function_exists('wp_get_themes')) {
            throw new \RuntimeException('theme_api_unavailable');
        }

        $wporg = $this->wporg === null
            ? WporgUpdateData::themes($this->config, $this->environment)
            : $this->wporg;

        // Tazeleme **kararı** burada verilir (spec §5.6): 12 saat geçmediyse çağrı yok.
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
     * Blok gövdesi — zarf **ölçümü** ile teslim edilen gövde aynı koddan gelir.
     *
     * @param list<array<string, mixed>> $items Görünür (kırpılmış) öğeler
     * @param int                        $total Gerçek toplam (kırpılmaz, D-01)
     * @param bool                       $truncated
     * @param string|null                $checkedAt
     * @return array<string, mixed>
     */
    private function envelope(array $items, $total, $truncated, $checkedAt)
    {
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
     * Slug'a göre artan bayt sırasında tema listesi (`payload_hash` kararlılığı, [`03`] §7.1).
     *
     * @param WporgUpdateData $wporg
     * @param bool            $evidence
     * @return list<array<string, mixed>>
     */
    private function items(WporgUpdateData $wporg, $evidence)
    {
        $active = function_exists('get_stylesheet') ? (string) get_stylesheet() : null;
        $themes = wp_get_themes();
        $collected = array();

        foreach (is_array($themes) ? $themes : array() as $slug => $theme) {
            $slug = (string) $slug;

            if ($slug === '' || ! is_object($theme) || isset($collected[$slug])) {
                continue;
            }

            $collected[$slug] = $this->item($slug, $theme, $wporg, $evidence, $active);
        }

        ksort($collected, SORT_STRING);

        return array_values($collected);
    }

    /**
     * Tek kanonik öğe — alan sırası kanonik listeyle aynıdır.
     *
     * @param string          $slug
     * @param object          $theme
     * @param WporgUpdateData $wporg
     * @param bool            $evidence
     * @param string|null     $active
     * @return array<string, mixed>
     */
    private function item($slug, $theme, WporgUpdateData $wporg, $evidence, $active)
    {
        $parentSlug = $this->parentSlug($theme);
        $detected = $evidence ? $wporg->detect($slug) : null;

        return array(
            'slug' => $slug,
            'name' => $this->value($theme, 'Name'),
            'version' => $this->value($theme, 'Version'),
            'is_active' => $active === null ? null : ($active === $slug),
            // C-20: `parent_slug` **esastır**; `is_parent` ondan türetilir.
            'is_parent' => $parentSlug === null,
            'parent_slug' => $parentSlug === null ? $this->producedNull() : $parentSlug,
            'is_broken' => $this->isBroken($theme),
            'update_available' => $detected === null ? null : $detected['update_available'],
            'latest_version' => $detected === null ? null : $this->produced($detected['latest_version']),
        );
    }

    /**
     * Ebeveyn slug'ı — okunamıyorsa `null` ("ebeveyn yok").
     *
     * `WP_Theme::parent()` ebeveyn yoksa `false` döner; bazı bozuk kurulumlarda nesne döner ama
     * `get_stylesheet()` boştur. Her iki hâlde de `null` döneriz: kimliği okunamayan bir ebeveyn
     * `parent_slug` olarak yazılırsa panel var olmayan bir temaya bağlanır.
     *
     * @param object $theme
     * @return string|null
     */
    private function parentSlug($theme)
    {
        if (! method_exists($theme, 'parent')) {
            return null;
        }

        $parent = $theme->parent();

        if (! is_object($parent) || ! method_exists($parent, 'get_stylesheet')) {
            return null;
        }

        $slug = (string) $parent->get_stylesheet();

        return $slug === '' ? null : $slug;
    }

    /**
     * `WP_Theme::errors()` dolu mu — bozuk tema UI'da uyarı verir (güncelleme yine denenir).
     *
     * @param object $theme
     * @return bool|null
     */
    private function isBroken($theme)
    {
        if (! method_exists($theme, 'errors')) {
            return null;
        }

        $errors = $theme->errors();

        /*
         * **WordPress sözleşmesi** (canlı bulgu, 2026-10-17): `WP_Theme::errors()` hata
         * yoksa **`false`** döner, varsa `WP_Error`. Eski kod `count((array) $errors) > 0`
         * yazıyordu; `(array) false` = `[false]`, yani **1** olduğu için **her** tema
         * "bozuk" görünüyordu ve panel tüm temalara kalıcı bir uyarı basacaktı.
         *
         * Doğru okuma: `WP_Error` ise `has_errors()`, dizi ise boş olup olmadığı, aksi
         * hâlde (özellikle `false`) **bozuk değil**.
         */
        if (is_object($errors) && method_exists($errors, 'has_errors')) {
            return (bool) $errors->has_errors();
        }

        if (is_array($errors)) {
            return $errors !== array();
        }

        return false;
    }

    /**
     * Tema başlığı değeri; boş/eksikse `null` (eksik veri uydurulmaz).
     *
     * @param object $theme
     * @param string $key
     * @return string|null
     */
    private function value($theme, $key)
    {
        if (! method_exists($theme, 'get')) {
            return null;
        }

        $value = $theme->get($key);

        if (! is_string($value)) {
            return null;
        }

        $value = trim($value);

        return $value === '' ? null : $value;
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

<?php
declare(strict_types=1);
namespace Remotera\Agent\Collectors;

use Remotera\Agent\Agent\AgentConfig;
use Remotera\Agent\Agent\Support\BlockEnvelope;
use Remotera\Agent\Agent\Support\Limits;

/**
 * `translations` bloğu — bekleyen **dil paketi** güncellemeleri
 * ([`03`](../../../docs/architecture/03-agent-protocol.md) §6.2; A2x spec §3).
 *
 * **Neden ayrı blok:** mevcut `plugins`/`themes` blokları kanonik şemaya sahiptir ve
 * alan eklemek `payload_hash` paritesini bozar. Dil paketleri ayrı bir olgudur: aynı
 * eklenti için **birden çok dil** olabilir, yani `(slug, language)` çiftidir.
 *
 * **Veri kaynağı WordPress'in kendi transient'ıdır:** `wp_get_translation_updates()`
 * yalnız WP.org'un zaten hesapladığı listeyi döner. Ajan kendi başına WP.org'a istek
 * atmaz (T-01 ile aynı kural: panel/ajan müşteri adına tarayıcı olmaz).
 *
 * **`checked_at` zorunludur ve kanıt yokken alansızdır:** üç transient'ın
 * (`update_plugins`, `update_themes`, `update_core`) `last_checked` anlarının **en
 * eskisi** yazılır. Hiçbiri yoksa alan `missing[]`e girer → blok `incomplete` olur.
 * "Çeviri yok" ile "WP.org verisi yok" **ayırt edilmeden** ikisine de boş liste
 * göstermek, eksik veriyi sağlıklı saymak olurdu ([`AGENTS.md`]).
 *
 * **PHP 7.4:** tip bildirimleri, `array()`; PHP 8 sözdizimi kullanılmaz.
 */
final class TranslationsCollector extends AbstractCollector
{
    /** Güncelleme API'si (`wp_get_translation_updates`) bu dosyadadır. */
    const UPDATE_API = 'wp-admin/includes/update.php';

    /** @var AgentConfig|null Aralıkların kaynağı ([`03`] §3.1). */
    private $config;

    /** @var string */
    private $rootPath;

    /**
     * @param AgentConfig|null $config
     * @param string|null      $rootPath Test/CLI dikişi; boşsa `ABSPATH`
     */
    public function __construct(AgentConfig $config = null, $rootPath = null)
    {
        $this->config = $config;
        $this->rootPath = $rootPath === null
            ? (defined('ABSPATH') ? rtrim((string) constant('ABSPATH'), '/\\') : '')
            : rtrim((string) $rootPath, '/\\');
    }

    public function key()
    {
        return 'translations';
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
        $configured = $this->config === null ? null : $this->config->intervalFor('translations');

        return $configured === null ? AgentConfig::fallbackIntervalFor('translations') : $configured;
    }

    public function collect()
    {
        $this->loadUpdateApi();

        if (! function_exists('wp_get_translation_updates')) {
            // WP < 5.9: çeviri güncellemesi API'si yok. Boş liste göndermek "çeviri yok"
            // gibi okunurdu; istisna kayıt defterinde `unavailable`a çevrilir.
            throw new \RuntimeException('translation_api_unavailable');
        }

        $updates = wp_get_translation_updates();
        $updates = is_array($updates) ? array_values($updates) : array();

        $total = count($updates);
        $kept = array_slice($updates, 0, Limits::ARRAY_ITEMS_MAX);

        $fields = array(
            'items' => array(),
            'item_count' => $total,
            // Kanıt yoksa `null`: `buildEnvelope` alanı `missing[]`e yazar, payload'a koymaz.
            'checked_at' => $this->checkedAt(),
        );

        foreach ($kept as $index => $update) {
            $item = $this->item(is_object($update) ? (array) $update : (array) $update);

            foreach ($item as $field => $value) {
                $fields['items.'.$index.'.'.$field] = $value;
            }
        }

        return $this->buildEnvelope($fields, $total > count($kept));
    }

    /**
     * Tek öğe — kanonik alan sırası: `type`, `slug`, `language`, `version`.
     *
     * Alan yoksa `null` kalır ve **eksik** sayılır (uydurma değer yazılmaz). WordPress
     * bu alanları her zaman doldurur; boş gelmesi bozuk bir veri kaynağı demektir.
     *
     * @param array<string, mixed> $update
     * @return array<string, mixed>
     */
    private function item(array $update)
    {
        return array(
            'type' => $this->text(isset($update['type']) ? $update['type'] : null, 16),
            'slug' => $this->text(isset($update['slug']) ? $update['slug'] : null, 191),
            'language' => $this->text(isset($update['language']) ? $update['language'] : null, 32),
            'version' => $this->text(isset($update['version']) ? $update['version'] : null, 64),
        );
    }

    /**
     * @param mixed $value
     * @param int   $max
     * @return string|null
     */
    private function text($value, $max)
    {
        if (! is_string($value)) {
            return null;
        }

        $value = trim($value);

        if ($value === '') {
            return null;
        }

        return function_exists('mb_substr') ? mb_substr($value, 0, $max) : substr($value, 0, $max);
    }

    /**
     * Üç transient'ın `last_checked` anlarının **en eskisi** (UTC ISO 8601).
     *
     * En eskisi seçilir: veri kümesinin tazeliği **en zayıf halkası** kadardır. En yenisi
     * yazılsaydı, biri taze biri bayat iki transient "taze" görünürdü.
     *
     * @return string|null Hiç kanıt yoksa `null`
     */
    private function checkedAt()
    {
        if (! function_exists('get_site_transient')) {
            return null;
        }

        $oldest = null;

        foreach (array('update_core', 'update_plugins', 'update_themes') as $key) {
            $transient = get_site_transient($key);

            if (! is_object($transient) || ! isset($transient->last_checked)) {
                continue;
            }

            $checked = (int) $transient->last_checked;

            if ($checked <= 0) {
                continue;
            }

            if ($oldest === null || $checked < $oldest) {
                $oldest = $checked;
            }
        }

        return $oldest === null ? null : BlockEnvelope::collectedAt($oldest);
    }

    /**
     * `wp_get_translation_updates()` güncelleme API'sinde yaşar ve cron bağlamında
     * **yüklü değildir**.
     *
     * @return void
     */
    private function loadUpdateApi()
    {
        if (function_exists('wp_get_translation_updates') || $this->rootPath === '') {
            return;
        }

        $path = $this->rootPath.'/'.self::UPDATE_API;

        if (is_readable($path)) {
            require_once $path;
        }
    }
}

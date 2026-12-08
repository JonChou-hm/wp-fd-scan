<?php
declare(strict_types=1);

namespace Remotera\Agent\Collectors;

use Remotera\Agent\Agent\AgentConfig;
use Remotera\Agent\Agent\Support\DatabaseProbe;
use Remotera\Agent\Agent\Support\Environment;
use Remotera\Agent\Agent\Support\WpDatabaseProbe;

/**
 * `core` bloğu — 22 zorunlu alan ([`03`](../../../docs/architecture/03-agent-protocol.md) §6.2).
 *
 * **Gizlilik sınırı:** `wp_config_location` **yol**dur, **içerik değil** ([`04`] §8 tablo).
 * `wp-config.php` parola ve salt değerleri taşır; okunması yasaktır. Yol, `ABSPATH`e
 * **göreli** döner: mutlak yol sunucu yerleşimini (kullanıcı adı, dizin yapısı) panele
 * taşır ve teşhis için gerekli değildir.
 *
 * **`null` = üretilemedi:** WordPress cevap vermezse alan payload'a **hiç konmaz** ve
 * `missing[]`e yazılır ([`04`] §7). Boolean alanlar (`is_multisite`, `https_enabled`…)
 * her zaman üretilir; `null` dönmek tip sözleşmesini bozardı.
 */
final class CoreHealthCollector extends AbstractCollector
{
    /**
     * @var Environment
     */
    private $environment;

    /**
     * @var DatabaseProbe
     */
    private $database;

    /**
     * @var string
     */
    private $rootPath;

    /** @var AgentConfig|null Aralıkların kaynağı ([`03`] §3.1). */
    private $config;

    /**
     * @param Environment          $environment
     * @param DatabaseProbe|null   $database
     * @param string|null          $rootPath
     */
    public function __construct(Environment $environment, DatabaseProbe $database = null, $rootPath = null, AgentConfig $config = null)
    {
        if ($rootPath === null) {
            $rootPath = defined('ABSPATH') ? ABSPATH : '';
        }

        $this->environment = $environment;
        $this->database = $database === null ? new WpDatabaseProbe() : $database;
        $this->rootPath = rtrim((string) $rootPath, '/\\');
        $this->config = $config;
    }

    public function key()
    {
        return 'core';
    }

    public function channel()
    {
        return 'heartbeat';
    }

    /**
     * Aralık **panel `config`inden** gelir ([`03`] §3.1); yoksa kanonik yedek.
     *
     * @return int
     */
    public function intervalSeconds()
    {
        $configured = $this->config === null ? null : $this->config->intervalFor('core');

        return $configured === null ? AgentConfig::fallbackIntervalFor('core') : $configured;
    }

    public function collect()
    {
        $theme = $this->activeTheme();

        return $this->buildEnvelope(array(
            'wp_version' => $this->environment->wpVersion(),
            'php_version' => $this->environment->phpVersion(),
            'db_server' => $this->database->server(),
            'db_version' => $this->database->version(),
            'is_multisite' => $this->environment->isMultisite(),
            'locale' => $this->environment->locale(),
            'timezone' => $this->environment->timezone(),
            'platform' => $this->environment->platform(),
            'site_url' => $this->environment->siteUrl(),
            'home_url' => $this->environment->homeUrl(),
            'https_enabled' => $this->httpsEnabled(),
            'active_theme.slug' => isset($theme['slug']) ? $theme['slug'] : null,
            'active_theme.name' => isset($theme['name']) ? $theme['name'] : null,
            'active_theme.version' => isset($theme['version']) ? $theme['version'] : null,
            'active_theme.is_child' => isset($theme['is_child']) ? $theme['is_child'] : null,
            // Child olmayan temada `parent_slug` **meşru** olarak `null`dur ([`03`] §6.2
            // `active_theme` şekli beş anahtardır): eksik veri değil, "parent yok" cevabı.
            'active_theme.parent_slug' => array_key_exists('parent_slug', $theme)
                ? ($theme['parent_slug'] === null ? $this->producedNull() : $theme['parent_slug'])
                : null,
            'wp_debug' => $this->constant('WP_DEBUG'),
            'wp_debug_log' => $this->constant('WP_DEBUG_LOG'),
            'disallow_file_edit' => $this->constant('DISALLOW_FILE_EDIT'),
            'wp_environment_type' => $this->environmentType(),
            'auto_update_core' => $this->autoUpdateCore(),
            // `WP_AUTO_UPDATE_PLUGINS` diye bir sabit **yoktur**: eklenti/tema otomatik
            // güncellemesi WordPress'te filtreyle ve `wp_is_auto_update_enabled_for_type()`
            // ile belirlenir. Uydurma bir sabit okumak, her sitede `null` veren ölü bir
            // alan üretirdi.
            'auto_update_plugins' => $this->autoUpdateEnabled('plugin'),
            'auto_update_themes' => $this->autoUpdateEnabled('theme'),
            'object_cache_enabled' => $this->objectCacheEnabled(),
            'wp_config_location' => $this->configLocation(),
        ));
    }

    /**
     * Etkin tema alt nesnesi (`{slug, name, version, is_child, parent_slug}`).
     *
     * `wp_get_theme()` yoksa **boş dizi** döner: alanlar `missing[]`e yazılır, uydurma
     * değer atanmaz.
     *
     * @return array<string, mixed>
     */
    private function activeTheme()
    {
        if (! function_exists('wp_get_theme')) {
            return array();
        }

        $theme = wp_get_theme();

        if (! is_object($theme)) {
            return array();
        }

        $slug = method_exists($theme, 'get_stylesheet') ? (string) $theme->get_stylesheet() : null;
        $parent = method_exists($theme, 'parent') ? $theme->parent() : null;
        $parentSlug = is_object($parent) && method_exists($parent, 'get_stylesheet')
            ? (string) $parent->get_stylesheet()
            : null;

        return array(
            'slug' => $slug === '' ? null : $slug,
            'name' => method_exists($theme, 'get') ? $this->stringOrNull($theme->get('Name')) : null,
            'version' => method_exists($theme, 'get') ? $this->stringOrNull($theme->get('Version')) : null,
            // `is_child` **bool**tur: parent yokluğu bilinen bir cevaptır, eksik veri değil.
            'is_child' => $parentSlug !== null && $parentSlug !== '',
            // Anahtar **her zaman** bulunur; değeri child olmayan temada `null`dur.
            'parent_slug' => $parentSlug === '' ? null : $parentSlug,
        );
    }

    /**
     * @return bool
     */
    private function httpsEnabled()
    {
        $home = $this->environment->homeUrl();

        if ($home === null) {
            return false;
        }

        return strpos($home, 'https://') === 0;
    }

    /**
     * WordPress sabitleri. **Tanımsız sabit `null`dur** (`false` değil): "kapalı" ile
     * "bilinmiyor" ayrı şeylerdir.
     *
     * @param string $name
     * @return bool|null
     */
    private function constant($name)
    {
        if (! defined($name)) {
            return null;
        }

        $value = constant($name);

        return is_bool($value) ? $value : (bool) $value;
    }

    /**
     * `auto_update_core` **ham** değeri taşır: `true`, `false` veya `'minor'`
     * (WordPress `WP_AUTO_UPDATE_CORE`ı bu üç değerle kullanır).
     *
     * `'minor'`ı `true`ya indirmek, "yalnız küçük sürümler" politikasını "her şey açık"
     * gibi gösterirdi.
     *
     * @return bool|string|null
     */
    private function autoUpdateCore()
    {
        if (defined('AUTOMATIC_UPDATER_DISABLED') && constant('AUTOMATIC_UPDATER_DISABLED') === true) {
            return false;
        }

        if (! defined('WP_AUTO_UPDATE_CORE')) {
            // WordPress varsayılanı: küçük ve güvenlik güncellemeleri açık.
            return 'minor';
        }

        $value = constant('WP_AUTO_UPDATE_CORE');

        return is_string($value) ? $value : (bool) $value;
    }

    /**
     * Eklenti/tema otomatik güncellemesi açık mı ([`03`] §6.2 `core` bloğu).
     *
     * Kaynak WordPress'in **kendi** API'sidir; sabit yoksa (`AUTOMATIC_UPDATER_DISABLED`
     * tanımlıysa `false`, aksi hâlde **`null`**) uydurma bir varsayılan atanmaz: filtreler
     * devredeyken "açık" demek yanlış olurdu.
     *
     * **F15 — üretim yolu.** `wp_is_auto_update_enabled_for_type()` `wp-admin/includes/update.php`
     * içinde tanımlıdır ve **ön uç / WP-Cron isteği o dosyayı yüklemez**: HTTP bağlamında
     * fonksiyon yoktur, değer `null` olur ve alan `missing[]`e düşerdi — `core` bloğu canlı
     * sitede kalıcı olarak `incomplete {auto_update_plugins, auto_update_themes}` görünürdü
     * (aynı kod WP-CLI'da admin bağlamı yüklü olduğu için `ok {}` dönerdi). Çare, WordPress'in
     * **kendi** otomatik güncelleme yolunda yaptığı şeyi yapmaktır (`wp_maybe_auto_update()`
     * → `wp-admin/includes/update.php`); böylece karar yine **çekirdeğin** fonksiyonu ve
     * süzgeçleriyle verilir, ajan çekirdek mantığını **kopyalamaz**.
     *
     * @param string $type `plugin` | `theme`
     * @return bool|null
     */
    private function autoUpdateEnabled($type)
    {
        $this->loadCoreAutoUpdateApi();

        if (function_exists('wp_is_auto_update_enabled_for_type')) {
            return (bool) wp_is_auto_update_enabled_for_type($type);
        }

        if ($this->constant('AUTOMATIC_UPDATER_DISABLED') === true) {
            return false;
        }

        return null;
    }

    /**
     * `wp_is_auto_update_enabled_for_type()`ı tanımlayan çekirdek dosyasını yükler (F15).
     *
     * WordPress bu dosyayı yalnız yönetim bağlamında (ve otomatik güncelleme cron yolunda)
     * yükler; ön uçta yüklü değildir. Zaten yüklüyse **hiçbir şey yapılmaz** — dosya
     * çekirdeğin kendi yolu olan `ABSPATH . 'wp-admin/includes/update.php'`den okunur ve
     * yalnız **fonksiyon tanımları** içerir (üst düzey yan etkisi yoktur).
     *
     * Dosya okunamıyorsa sessizce dönülür: alanlar `missing[]`e yazılır, uydurma değer
     * atanmaz ("eksik veri sağlıklı sayılmaz").
     *
     * @return void
     */
    private function loadCoreAutoUpdateApi()
    {
        if (function_exists('wp_is_auto_update_enabled_for_type')) {
            return;
        }

        if (! defined('ABSPATH')) {
            return;
        }

        $path = rtrim((string) ABSPATH, '/\\').'/wp-admin/includes/update.php';

        if (! is_readable($path)) {
            return;
        }

        require_once $path;
    }

    /**
     * @return string|null
     */
    private function environmentType()
    {
        if (! function_exists('wp_get_environment_type')) {
            return null;
        }

        $type = wp_get_environment_type();

        return is_string($type) && $type !== '' ? $type : null;
    }

    /**
     * @return bool|null
     */
    private function objectCacheEnabled()
    {
        if (! function_exists('wp_using_ext_object_cache')) {
            return null;
        }

        return (bool) wp_using_ext_object_cache();
    }

    /**
     * `wp-config.php` **konumu** (içerik asla okunmaz). Bedrock'ta dosya webroot'un bir
     * üstündedir, bu yüzden bir üst dizin de denenir.
     *
     * @return string|null `ABSPATH`e göreli yol
     */
    private function configLocation()
    {
        if ($this->rootPath === '') {
            return null;
        }

        if (is_file($this->rootPath.'/wp-config.php')) {
            return 'wp-config.php';
        }

        if (is_file(dirname($this->rootPath).'/wp-config.php')) {
            return '../wp-config.php';
        }

        return null;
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

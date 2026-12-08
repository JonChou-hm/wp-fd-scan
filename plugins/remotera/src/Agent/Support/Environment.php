<?php
declare(strict_types=1);
namespace Remotera\Agent\Agent\Support;

/**
 * Ortam algılama — platform, sürümler ve WordPress küresel değerleri
 * ([`03`](../../../docs/architecture/03-agent-protocol.md) §1174 platform tablosu).
 *
 * **`unknown` asla `classic` sayılmaz.** Bu ayrım, bilinmeyen bir kurulumda yanlışlıkla
 * çekirdek güncellemesi çalıştırıp siteyi bozmanın önündeki tek engeldir; bu yüzden
 * platform kararı **tek** yerde verilir ve ayrı bir testle korunur.
 *
 * **Neden gerçek dosya sistemi, neden sahte değil:** platformu belirleyen şey dosya
 * varlığıdır (`wp-config.php`, `roots/bedrock-autoloader.php`, `composer.json`,
 * `vendor/roots/acorn`). Testler `$rootPath`i geçici bir dizine çevirip **gerçek** dosyalar
 * yazar; böylece ölçülen şey `file_exists` mantığıdır, mock'un kendi davranışı değil.
 *
 * **Sürümler ve URL'ler WordPress fonksiyonlarından okunur**; testler Brain Monkey ile bu
 * fonksiyonları taklit eder. Fonksiyon yoksa (`function_exists` false — ör. CLI)
 * `null`/`''` döner: **eksik veri uydurulmaz**, "bilinmiyor" olarak kalır ([`04`] §7).
 *
 * **Ölçüm sınırı:** Brain Monkey, WordPress fonksiyonlarını her test sürecinde tanımlar;
 * yani "WordPress yok" dalı Brain Monkey yüklüyken **gözlemlenemez**. O dal
 * `IdentityWithoutWordPressTest` içinde `vendor/autoload.php` yüklenmeyen ham bir alt
 * süreçte ölçülür — kapı kaldırılırsa o test kırmızı olur.
 *
 * **PHP 7.4:** tip bildirimleri, `??`, `array()` sözdizimi kullanılır; PHP 8 sözdizimi yok.
 */
final class Environment
{
    public const PLATFORM_CLASSIC = 'classic';
    public const PLATFORM_BEDROCK = 'bedrock';
    public const PLATFORM_ACORN = 'acorn';
    public const PLATFORM_UNKNOWN = 'unknown';

    /**
     * @var string
     */
    private $rootPath;

    /**
     * Test/CLI enjeksiyonu: verilen anahtarlar WordPress okumasını **ezer**.
     *
     * @var array<string, mixed>
     */
    private $overrides;

    /**
     * @param string|null          $rootPath  ABSPATH (null → tanımlıysa `ABSPATH`)
     * @param array<string, mixed> $overrides Test enjeksiyonu
     */
    public function __construct($rootPath = null, array $overrides = array())
    {
        if ($rootPath === null) {
            $rootPath = defined('ABSPATH') ? ABSPATH : '';
        }

        $this->rootPath = rtrim((string) $rootPath, '/\\');
        $this->overrides = $overrides;
    }

    /**
     * Platform kararı — sıra bağlayıcıdır.
     *
     * `bedrock` ve `acorn` **önce** denenir: bir Acorn kurulumu da `composer.json` taşır ve
     * `classic` kontrolü önce yapılsaydı `wp-config.php` yüzünden yanlışlıkla `classic`
     * sayılırdı — yani güncelleme komutları desteklenmeyen bir kurulumda çalışırdı.
     */
    public function platform()
    {
        if (isset($this->overrides['platform'])) {
            return (string) $this->overrides['platform'];
        }

        if ($this->hasAcorn()) {
            return self::PLATFORM_ACORN;
        }

        if ($this->hasBedrock()) {
            return self::PLATFORM_BEDROCK;
        }

        if ($this->isClassic()) {
            return self::PLATFORM_CLASSIC;
        }

        // Hiçbiri eşleşmedi: **unknown**, classic değil ([`03`] platform tablosu).
        return self::PLATFORM_UNKNOWN;
    }

    /**
     * Çekirdek güncellemesi bu platformda destekleniyor mu ([`03`] §846).
     */
    public function supportsCoreUpdates()
    {
        return $this->platform() === self::PLATFORM_CLASSIC;
    }

    public function rootPath()
    {
        return $this->rootPath;
    }

    public function wpVersion()
    {
        if (array_key_exists('wp_version', $this->overrides)) {
            return $this->overrides['wp_version'] === null ? null : (string) $this->overrides['wp_version'];
        }

        if (function_exists('get_bloginfo')) {
            $version = get_bloginfo('version');

            return $version === '' ? null : (string) $version;
        }

        return null;
    }

    public function phpVersion()
    {
        if (array_key_exists('php_version', $this->overrides)) {
            return (string) $this->overrides['php_version'];
        }

        return PHP_VERSION;
    }

    public function isMultisite()
    {
        if (array_key_exists('is_multisite', $this->overrides)) {
            return (bool) $this->overrides['is_multisite'];
        }

        if (function_exists('is_multisite')) {
            return (bool) is_multisite();
        }

        return false;
    }

    public function locale()
    {
        if (array_key_exists('locale', $this->overrides)) {
            return (string) $this->overrides['locale'];
        }

        if (function_exists('get_locale')) {
            $locale = get_locale();

            return $locale === '' ? null : (string) $locale;
        }

        return null;
    }

    public function timezone()
    {
        if (array_key_exists('timezone', $this->overrides)) {
            return $this->overrides['timezone'] === null ? null : (string) $this->overrides['timezone'];
        }

        if (function_exists('wp_timezone_string')) {
            $timezone = wp_timezone_string();

            return $timezone === '' ? null : (string) $timezone;
        }

        return null;
    }

    /**
     * WordPress ortam tipi ([`03`] §9.3).
     *
     * Kaynak `wp_get_environment_type()`tır (WordPress `WP_ENVIRONMENT_TYPE` sabitini de
     * okur). Fonksiyon yoksa sabit denenir; ikisi de yoksa `null` — uydurma `'production'`
     * yazmak, **yerel** bir siteyi üretim sanıp panele veri bastırırdı.
     *
     * @return string|null
     */
    public function environmentType()
    {
        if (array_key_exists('environment_type', $this->overrides)) {
            return $this->overrides['environment_type'] === null ? null : (string) $this->overrides['environment_type'];
        }

        if (function_exists('wp_get_environment_type')) {
            $type = wp_get_environment_type();

            return is_string($type) && $type !== '' ? $type : null;
        }

        if (defined('WP_ENVIRONMENT_TYPE')) {
            $constant = (string) constant('WP_ENVIRONMENT_TYPE');

            return $constant === '' ? null : $constant;
        }

        return null;
    }

    /**
     * Geliştirme koruması: `local` ortamda ajan **hiç istek atmaz** ([`03`] §9.3).
     *
     * @return bool
     */
    public function isLocal()
    {
        return $this->environmentType() === 'local';
    }

    public function siteUrl()
    {
        return $this->urlFrom('site_url', 'site_url');
    }

    public function homeUrl()
    {
        return $this->urlFrom('home_url', 'home_url');
    }

    /**
     * @param string $function
     * @param string $overrideKey
     * @return string|null
     */
    private function urlFrom($function, $overrideKey)
    {
        if (array_key_exists($overrideKey, $this->overrides)) {
            return $this->overrides[$overrideKey] === null ? null : (string) $this->overrides[$overrideKey];
        }

        if (function_exists($function)) {
            $url = $function();

            return $url === '' ? null : (string) $url;
        }

        return null;
    }

    /**
     * Bedrock sinyali: `roots/bedrock-autoloader.php` **veya** `composer.json` içinde
     * `roots/bedrock` ([`03`] platform tablosu).
     */
    private function hasBedrock()
    {
        if ($this->rootPath === '') {
            return false;
        }

        foreach ($this->candidateRoots() as $root) {
            if (is_file($root.'/roots/bedrock-autoloader.php')) {
                return true;
            }

            /*
             * **Yapısal sinyal:** Bedrock'ta `ABSPATH` `web/wp/`dir ve `wp-config.php`
             * `web/` altında durur. Bu iki dosya birlikte varsa kurulum Bedrock'tır —
             * `composer.json` silinmiş/eski olsa bile.
             */
            if (is_file($root.'/wp-config.php') && is_dir($root.'/app')) {
                return true;
            }

            if ($this->composerJsonMentions('roots/bedrock', $root)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Yukarı doğru **üç** aday kök: `ABSPATH`, bir üstü, iki üstü.
     *
     * Neden: Bedrock'ta `ABSPATH` `…/web/wp/`dir; `composer.json`, `roots/` ve
     * `web/wp-config.php` bir-iki seviye yukarıda durur. Yalnız `ABSPATH`e bakmak,
     * sahada ölçüldüğü gibi (2026-11-05: 11 site) Bedrock'ı **`unknown`** gösteriyordu.
     *
     * @return list<string>
     */
    private function candidateRoots()
    {
        $roots = array();
        $current = $this->rootPath;

        for ($depth = 0; $depth < 3; $depth++) {
            if ($current === '' || $current === '/' || $current === '.') {
                break;
            }

            $roots[] = $current;
            $parent = dirname($current);

            if ($parent === $current) {
                break;
            }

            $current = $parent;
        }

        return $roots;
    }

    /**
     * Acorn sinyali: `Roots\Acorn\Application` sınıfı **veya** `vendor/roots/acorn` dizini.
     */
    private function hasAcorn()
    {
        if (class_exists('Roots\\Acorn\\Application')) {
            return true;
        }

        foreach ($this->candidateRoots() as $root) {
            if (is_dir($root.'/vendor/roots/acorn')) {
                return true;
            }
        }

        return false;
    }

    /**
     * Klasik kurulum: `ABSPATH` altında `wp-config.php` **ve** Bedrock autoloader yok.
     *
     * İkinci şart savunma amaçlıdır: Bedrock'ta `wp-config.php` **webroot'un bir üstünde**
     * durur, yani `ABSPATH` altında bulunmaz. Yine de iki sinyal birlikte aranır ki
     * olağandışı bir yerleşim "klasik" sanılmasın.
     */
    private function isClassic()
    {
        if ($this->rootPath === '') {
            return false;
        }

        return is_file($this->rootPath.'/wp-config.php')
            && ! is_file($this->rootPath.'/roots/bedrock-autoloader.php');
    }

    /**
     * `composer.json` içinde bir paket adı geçiyor mu (Bedrock/Acorn sinyali).
     *
     * **Neden `strpos` ve neden JSON ayrıştırma yok:** dosya sahadaki bir kurulumda
     * bozuk olabilir; bozuk bir JSON yüzünden platformun `unknown`a düşmesi, diskteki
     * gerçek `composer.json`ı **yok saymak** olurdu. Aranan şey paket adının geçmesidir.
     *
     * @param string $needle
     * @return bool
     */
    private function composerJsonMentions($needle, $root = null)
    {
        $path = ($root === null ? $this->rootPath : (string) $root).'/composer.json';

        if (! is_file($path) || ! is_readable($path)) {
            return false;
        }

        $contents = file_get_contents($path);

        return is_string($contents) && strpos($contents, $needle) !== false;
    }
}

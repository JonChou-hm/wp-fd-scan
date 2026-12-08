<?php
declare(strict_types=1);
namespace Remotera\Agent\Collectors;

use Remotera\Agent\Agent\AgentConfig;
use Remotera\Agent\Agent\Support\Limits;

/**
 * `runtime` bloğu — PHP ve disk ([`03`](../../../docs/architecture/03-agent-protocol.md) §6.2).
 *
 * **`exec_available` `exec`i çağırmaz** ([`03`] §12): yalnız `function_exists` ve
 * `disable_functions` bakar. Çağırmak, komut yürütmeyi ölçmek için komut yürütmek olurdu —
 * ve bu, A1'de hiçbir komutun ihtiyaç duymadığı bir yan etkidir.
 *
 * **`php_disabled_functions` 50 öğede kırpılır** ve kırpıldığında `scan_truncated = true`
 * olur: sessiz kırpma, "kapalı fonksiyon yok" gibi okunurdu.
 *
 * **`disk_total_bytes = 0`** "ölçülemedi" demektir, "disk yok" değil ([`04`] §7); panel bu
 * durumda bloğu `incomplete`a düşürür (Adım 20'de ölçüldü).
 */
final class RuntimeCollector extends AbstractCollector
{
    /**
     * Kanonik sekiz uzantı ([`03`] §6.2).
     *
     * @var list<string>
     */
    private static $extensions = array('curl', 'mbstring', 'intl', 'zip', 'gd', 'imagick', 'openssl', 'pdo_mysql');

    /**
     * @var string
     */
    private $rootPath;

    /** @var AgentConfig|null Aralıkların kaynağı ([`03`] §3.1). */
    private $config;

    /**
     * @param string|null $rootPath Disk ölçümü için kök dizin
     */
    public function __construct($rootPath = null, AgentConfig $config = null)
    {
        if ($rootPath === null) {
            $rootPath = defined('ABSPATH') ? ABSPATH : sys_get_temp_dir();
        }

        $this->rootPath = rtrim((string) $rootPath, '/\\');
        $this->config = $config;
    }

    /**
     * @return list<string>
     */
    public static function canonicalExtensions()
    {
        return self::$extensions;
    }

    public function key()
    {
        return 'runtime';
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
        $configured = $this->config === null ? null : $this->config->intervalFor('runtime');

        return $configured === null ? AgentConfig::fallbackIntervalFor('runtime') : $configured;
    }

    public function collect()
    {
        $disabled = $this->disabledFunctions();
        $truncated = count($disabled) > Limits::DISABLED_FUNCTIONS_MAX;

        return $this->buildEnvelope(array(
            'disk_free_bytes' => $this->diskBytes('disk_free_space'),
            'disk_total_bytes' => $this->diskBytes('disk_total_space'),
            'php_memory_limit_bytes' => $this->iniBytes('memory_limit'),
            'php_max_execution_time_seconds' => $this->iniInt('max_execution_time'),
            'php_upload_max_filesize_bytes' => $this->iniBytes('upload_max_filesize'),
            'php_post_max_size_bytes' => $this->iniBytes('post_max_size'),
            'php_extensions' => $this->extensions(),
            'php_disabled_functions' => array_slice($disabled, 0, Limits::DISABLED_FUNCTIONS_MAX),
            'exec_available' => $this->execAvailable($disabled),
            'server_software' => $this->serverSoftware(),
        ), $truncated);
    }

    /**
     * @param string $function
     * @return int|null
     */
    private function diskBytes($function)
    {
        if ($this->rootPath === '' || ! function_exists($function)) {
            return null;
        }

        $value = @$function($this->rootPath);

        return is_float($value) || is_int($value) ? (int) $value : null;
    }

    /**
     * `php.ini` kısaltmalarını bayta çevirir (`256M`, `8M`, `-1`).
     *
     * **`-1` korunur:** "sınırsız" demektir; `null` yapmak "bilinmiyor"a çevirirdi.
     *
     * @param string $name
     * @return int|null
     */
    private function iniBytes($name)
    {
        $raw = function_exists('ini_get') ? ini_get($name) : false;

        if (! is_string($raw) || trim($raw) === '') {
            return null;
        }

        $raw = trim($raw);

        if ($raw === '-1') {
            return -1;
        }

        $unit = strtolower(substr($raw, -1));
        $number = (int) $raw;

        switch ($unit) {
            case 'g':
                return $number * 1024 * 1024 * 1024;
            case 'm':
                return $number * 1024 * 1024;
            case 'k':
                return $number * 1024;
            default:
                return $number > 0 ? $number : null;
        }
    }

    /**
     * @param string $name
     * @return int|null
     */
    private function iniInt($name)
    {
        $raw = function_exists('ini_get') ? ini_get($name) : false;

        if (! is_string($raw) || trim($raw) === '') {
            return null;
        }

        return (int) $raw;
    }

    /**
     * @return array<string, bool>
     */
    private function extensions()
    {
        $result = array();

        foreach (self::$extensions as $extension) {
            $result[$extension] = function_exists('extension_loaded') ? (bool) extension_loaded($extension) : false;
        }

        return $result;
    }

    /**
     * `disable_functions` listesi — boş/`none` değerleri ayıklanır, sıra korunur.
     *
     * @return list<string>
     */
    private function disabledFunctions()
    {
        $raw = function_exists('ini_get') ? ini_get('disable_functions') : false;

        if (! is_string($raw) || trim($raw) === '') {
            return array();
        }

        $result = array();

        foreach (explode(',', $raw) as $name) {
            $name = trim($name);

            if ($name !== '' && strtolower($name) !== 'none') {
                $result[] = $name;
            }
        }

        return $result;
    }

    /**
     * @param list<string> $disabled
     * @return bool
     */
    private function execAvailable(array $disabled)
    {
        // `exec` **çağrılmaz**: yalnız varlığı ve kapalı olup olmadığı raporlanır.
        return function_exists('exec') && ! in_array('exec', $disabled, true);
    }

    /**
     * @return string|null
     */
    private function serverSoftware()
    {
        if (! isset($_SERVER['SERVER_SOFTWARE'])) {
            return null;
        }

        /*
         * Sunucu imzası **dışarıdan** gelir: `wp_unslash` + `sanitize_text_field` ile
         * temizlenir. WordPress.org incelemesinde "kaynağı doğrulanmamış girdi" olarak
         * işaretlenen tek alan buydu; panelde ayrıca kaçırılsa da burada temizlenmesi
         * doğru sınırdır.
         */
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- Temizlik hemen altındaki iki satırda; koşullu çağrı sınıfı WordPress'siz test edilebilir tutar.
        $raw = (string) $_SERVER['SERVER_SOFTWARE'];

        if (function_exists('wp_unslash')) {
            $raw = (string) wp_unslash($raw);
        }

        if (function_exists('sanitize_text_field')) {
            $raw = (string) sanitize_text_field($raw);
        }

        $value = trim($raw);

        if ($value === '') {
            return null;
        }

        // Sürüm bilgisi teşhis için değerlidir; **kırpılır** (bazı sunucular uzun imza yazar).
        return function_exists('mb_substr') ? mb_substr($value, 0, 120) : substr($value, 0, 120);
    }
}

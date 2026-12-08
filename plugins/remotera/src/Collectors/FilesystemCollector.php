<?php
declare(strict_types=1);
namespace Remotera\Agent\Collectors;

use Remotera\Agent\Agent\AgentConfig;
use Remotera\Agent\Agent\Support\Limits;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use FilesystemIterator;

/**
 * `filesystem` bloğu — **bütçeli** dizin taraması ([`03`](../../../docs/architecture/03-agent-protocol.md) §6.2).
 *
 * **Neden bütçe:** `content_size_bytes` tüm `wp-content`ı dolaşır; gigabaytlarca yedek
 * dosyası olan bir sitede bu tarama dakikalarca sürer ve paylaşımlı sunucuda siteyi
 * kilitler. Bütçe dolduğunda tarama **durdurulur** ve `scan_truncated = true` yazılır.
 *
 * **Sessiz kırpma yasak:** yarısı taranmış bir boyut gerçek boyuttan **küçük** görünür;
 * kullanıcı diskinin dolduğunu fark etmez. `scan_truncated` bu yüzden zorunludur.
 *
 * **Gizlilik:** yalnız **boyut** ve **varlık** ölçülür; dosya içeriği, adı listesi veya
 * yolu gönderilmez (`dropins` yalnız kanonik drop-in **adlarını** taşır).
 */
final class FilesystemCollector extends AbstractCollector
{
    /**
     * @var string
     */
    private $contentDir;

    /**
     * @var string|null
     */
    private $uploadsDir;

    /**
     * @var int
     */
    private $budgetSeconds;

    /**
     * @var string
     */
    private $muPluginsDir;

    /** @var AgentConfig|null Aralıkların kaynağı ([`03`] §3.1). */
    private $config;

    /**
     * @param string|null $contentDir    `WP_CONTENT_DIR`
     * @param string|null $uploadsDir    `wp_upload_dir()['basedir']`
     * @param int|null    $budgetSeconds
     * @param string|null $muPluginsDir  `WPMU_PLUGIN_DIR`
     */
    public function __construct($contentDir = null, $uploadsDir = null, $budgetSeconds = null, $muPluginsDir = null, AgentConfig $config = null)
    {
        if ($contentDir === null) {
            $contentDir = defined('WP_CONTENT_DIR') ? WP_CONTENT_DIR : '';
        }

        if ($uploadsDir === null && function_exists('wp_upload_dir')) {
            $uploads = wp_upload_dir();
            $uploadsDir = isset($uploads['basedir']) ? (string) $uploads['basedir'] : null;
        }

        if ($muPluginsDir === null) {
            $muPluginsDir = defined('WPMU_PLUGIN_DIR') ? WPMU_PLUGIN_DIR : '';
        }

        $this->contentDir = rtrim((string) $contentDir, '/\\');
        $this->uploadsDir = $uploadsDir === null ? null : rtrim((string) $uploadsDir, '/\\');
        $this->budgetSeconds = $budgetSeconds === null ? Limits::FILESYSTEM_SCAN_BUDGET_SECONDS : (int) $budgetSeconds;
        $this->muPluginsDir = rtrim((string) $muPluginsDir, '/\\');
        $this->config = $config;
    }

    public function key()
    {
        return 'filesystem';
    }

    public function channel()
    {
        return 'snapshot';
    }

    /**
     * Aralık **panel `config`inden** gelir ([`03`] §3.1); yoksa kanonik yedek.
     *
     * @return int
     */
    public function intervalSeconds()
    {
        $configured = $this->config === null ? null : $this->config->intervalFor('filesystem');

        return $configured === null ? AgentConfig::fallbackIntervalFor('filesystem') : $configured;
    }

    public function collect()
    {
        $startedAt = microtime(true);
        $deadline = $startedAt + $this->budgetSeconds;
        $truncated = false;

        $contentSize = $this->directorySize($this->contentDir, $deadline, $truncated);
        $uploadsSize = $this->uploadsDir === null
            ? null
            : $this->directorySize($this->uploadsDir, $deadline, $truncated);

        $durationMs = (int) round((microtime(true) - $startedAt) * 1000);

        return $this->buildEnvelope(array(
            'content_size_bytes' => $contentSize,
            'uploads_size_bytes' => $uploadsSize,
            'error_log_bytes' => $this->fileSize($this->contentDir.'/error_log'),
            'mu_plugins_count' => $this->muPluginsCount(),
            'dropins' => $this->dropins(),
            'debug_log_present' => $this->contentDir !== '' && is_file($this->contentDir.'/debug.log'),
            'scan_duration_ms' => $durationMs,
        ), $truncated);
    }

    /**
     * Dizin boyutu — bütçe dolduğunda **durmadan** döner ve `$truncated`ı `true` yapar.
     *
     * Simlinkler izlenmez (`isFile` false döner): döngüsel bir simlink taramayı sonsuza
     * kadar sürdürürdü.
     *
     * @param string $directory
     * @param float  $deadline
     * @param bool   $truncated
     * @return int|null
     */
    private function directorySize($directory, $deadline, &$truncated)
    {
        if ($directory === '' || ! is_dir($directory)) {
            return null;
        }

        $bytes = 0;

        try {
            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
                RecursiveIteratorIterator::LEAVES_ONLY
            );

            foreach ($iterator as $file) {
                if (microtime(true) >= $deadline) {
                    $truncated = true;

                    return $bytes;
                }

                if ($file->isFile() && ! $file->isLink()) {
                    $bytes += (int) $file->getSize();
                }
            }
        } catch (\Exception $exception) {
            // Okunamayan dizin: elimizdeki **kısmi** toplam gerçek boyuttan küçüktür.
            $truncated = true;

            return $bytes;
        }

        return $bytes;
    }

    /**
     * @param string $path
     * @return int|null
     */
    private function fileSize($path)
    {
        // Dosya yoksa boyut **0**dır, "bilinmiyor" değil: kanonik örnek de `0` gösterir
        // ([`03`] §6.2). `null` dönmek, error_log'u olmayan **her** siteyi `incomplete`
        // yapardı.
        if ($path === '' || ! is_file($path)) {
            return 0;
        }

        $size = @filesize($path);

        return is_int($size) ? $size : 0;
    }

    /**
     * @return int|null
     */
    private function muPluginsCount()
    {
        $directory = $this->muPluginsDir;

        // `mu-plugins` dizini yoksa sayı **0**dır (ölçülmüş bir cevap), `null` değil.
        if ($directory === '' || ! is_dir($directory)) {
            return 0;
        }

        $count = 0;

        foreach ((array) glob(rtrim($directory, '/\\').'/*.php') as $file) {
            if (is_file($file)) {
                $count++;
            }
        }

        return $count;
    }

    /**
     * Var olan kanonik drop-in dosyaları ([`03`] §6.2 örneği: `"dropins": []`).
     *
     * @return list<string>
     */
    private function dropins()
    {
        if ($this->contentDir === '') {
            return array();
        }

        $present = array();

        foreach (Limits::dropinFiles() as $file) {
            if (is_file($this->contentDir.'/'.$file)) {
                $present[] = $file;
            }
        }

        return $present;
    }
}

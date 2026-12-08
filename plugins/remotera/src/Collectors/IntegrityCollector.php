<?php
declare(strict_types=1);
namespace Remotera\Agent\Collectors;

use Remotera\Agent\Agent\AgentConfig;
use Remotera\Agent\Agent\Support\BlockEnvelope;
use Remotera\Agent\Agent\Support\Environment;
use Remotera\Agent\Integrity\ChecksumMapClient;
use Remotera\Agent\Integrity\CoreFileScanner;
use Remotera\Agent\Integrity\Support\WpFileSystem;
use Throwable;

/**
 * `integrity` bloğu (A4 spec §5.4; [`03`] §6.2).
 *
 * Blok: `integrity` · kanal **snapshot** · aralık **86400 sn** · şema sürümü **1**.
 *
 * ## `unsupported` **bulgu üretmez** — ve `unavailable`dan ayrıdır
 *
 * Zarf durumları kanoniktir ([`03`] §6.1): `ok | incomplete | unavailable | invalid`.
 * "Bu sürüm/locale için veri yok" (kalıcı) ile "şu an erişemedim" (geçici) **farklı
 * kodlarla** taşınır; panel birincisini `integrity_scans.status = unsupported`, ikincisini
 * izlenecek bir arıza olarak yazar. İkisi de **yanlış ihlal üretmez** (T-17 ruhu).
 *
 * | Kod | Kalıcı mı | Anlamı |
 * |---|---|---|
 * | `checksum_map_unavailable` | ✔ | Gövde boş / `checksums` yok |
 * | `checksum_map_too_small` | ✔ | Harita < 500 dosya (kısmi/bozuk) |
 * | `version_unsupported` / `locale_unsupported` | ✔ | Haritada bu sürüm/locale yok |
 * | `checksum_source_unreachable` | ✖ | Ağ hatası / zaman aşımı |
 * | `integrity_scan_empty` | ✖ | Harita vardı ama **hiç** dosya kontrol edilemedi |
 *
 * ## `files_checked = 0` + `status = ok` **üretilemez**
 *
 * Panel bu kombinasyonu `invalid` sayar (spec §7.11): "hiç bakmadım" demek "temiz" demek
 * değildir. Toplayıcı bu yüzden boş taramayı **açıkça** bildirir.
 */
final class IntegrityCollector extends AbstractCollector
{
    /** @var Environment */
    private $environment;

    /** @var ChecksumMapClient */
    private $client;

    /** @var CoreFileScanner|null */
    private $scanner;

    /** @var AgentConfig|null */
    private $config;

    /** @var int|null Testler için açık bütçe; `null` ise `config`ten okunur. */
    private $budgetSeconds;

    /**
     * @param Environment|null        $environment
     * @param ChecksumMapClient|null  $client
     * @param CoreFileScanner|null    $scanner
     * @param AgentConfig|null        $config
     */
    public function __construct(
        Environment $environment = null,
        ChecksumMapClient $client = null,
        CoreFileScanner $scanner = null,
        AgentConfig $config = null,
        $budgetSeconds = null
    ) {
        $this->environment = $environment === null ? new Environment() : $environment;
        $this->client = $client;
        $this->scanner = $scanner;
        $this->config = $config;
        $this->budgetSeconds = $budgetSeconds === null ? null : (int) $budgetSeconds;
    }

    public function key()
    {
        return 'integrity';
    }

    public function channel()
    {
        return 'snapshot';
    }

    /**
     * @return int
     */
    public function intervalSeconds()
    {
        $configured = $this->config === null ? null : $this->config->intervalFor('integrity');

        return $configured === null ? AgentConfig::fallbackIntervalFor('integrity') : $configured;
    }

    public function collect()
    {
        if ($this->client === null) {
            // Üretimde istemci `Bootstrap`ta kurulur; kurulmadıysa ölçüm **yoktur**.
            return BlockEnvelope::unavailable(
                $this->key(),
                $this->channel(),
                $this->version(),
                'checksum_source_unreachable',
                'Checksum istemcisi kurulmadı.',
                BlockEnvelope::collectedAt(null)
            );
        }

        $version = $this->environment->wpVersion();
        $locale = $this->environment->locale();

        if ($version === null || $version === '') {
            return $this->unavailable('version_unsupported', 'Kurulu çekirdek sürümü okunamadı.');
        }

        if ($locale === null || $locale === '') {
            return $this->unavailable('locale_unsupported', 'Site locale değeri okunamadı.');
        }

        try {
            $result = $this->client->fetch($version, $locale);
        } catch (Throwable $error) {
            return $this->unavailable('checksum_source_unreachable', 'Checksum haritası alınamadı.');
        }

        if ($result['map'] === null) {
            return $this->unavailable((string) $result['error'], 'Checksum haritası bu sürüm/locale için kullanılamıyor.');
        }

        // Zaman bütçesi **collector** düzeyindedir: tarama kısmi kalırsa bu **bildirilir** (§5.4).
        $deadline = time() + $this->budget();

        $scan = $this->scanner()->scan($result['map'], $this->environment->rootPath(), $this->sampleRatio(), $deadline);

        if ($scan['files_checked'] === 0) {
            // "Hiç kontrol etmedim" **temiz** değildir (spec §7.11): açıkça bildirilir.
            return $this->unavailable('integrity_scan_empty', 'Hiçbir çekirdek dosyası kontrol edilemedi.');
        }

        return BlockEnvelope::ok(
            $this->key(),
            $this->channel(),
            $this->version(),
            array(
                'wp_version' => (string) $version,
                'locale' => (string) $locale,
                'checksum_source' => (string) $result['source'],
                'checksum_map_sha256' => $result['sha256'],
                'files_total' => $scan['files_total'],
                'files_checked' => $scan['files_checked'],
                'files_mismatched' => $scan['mismatched'],
                'files_mismatched_total' => $scan['mismatched_total'],
                'files_missing' => $scan['missing'],
                'files_missing_total' => $scan['missing_total'],
                'files_extra' => $scan['extra'],
                'files_extra_total' => $scan['extra_total'],
                // Hash + boyut; dosya içeriği **yok** (A4 §2, [`04`] §8).
                'mismatch_details' => $scan['mismatch_details'],
                'missing_details' => $scan['missing_details'],
                'extra_details' => $scan['extra_details'],
                'sampled' => $scan['sampled'],
                // **String**: float olsaydı `payload_hash` platforma göre değişirdi (C-06).
                'sample_ratio' => $scan['sample_ratio'],
                'scan_duration_ms' => $scan['duration_ms'],
            ),
            array(),
            BlockEnvelope::collectedAt(null),
            $scan['truncated']
        );
    }

    /**
     * @param string $code
     * @param string $message
     * @return array<string, mixed>
     */
    private function unavailable($code, $message)
    {
        return BlockEnvelope::unavailable(
            $this->key(),
            $this->channel(),
            $this->version(),
            (string) $code,
            (string) $message,
            BlockEnvelope::collectedAt(null)
        );
    }

    /**
     * @return CoreFileScanner
     */
    private function scanner()
    {
        return $this->scanner === null
            ? new CoreFileScanner(new WpFileSystem())
            : $this->scanner;
    }

    /**
     * @return int
     */
    private function budget()
    {
        if ($this->budgetSeconds !== null) {
            return $this->budgetSeconds;
        }

        return $this->config === null
            ? AgentConfig::FALLBACK_REQUEST_BUDGET_SECONDS
            : $this->config->requestBudgetSeconds();
    }

    /**
     * @return string
     */
    private function sampleRatio()
    {
        return $this->config === null ? AgentConfig::FALLBACK_SAMPLE_RATIO : $this->config->sampleRatio();
    }
}

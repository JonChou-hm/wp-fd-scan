<?php
declare(strict_types=1);
namespace Remotera\Agent\Collectors;

use Remotera\Agent\Agent\AgentConfig;
use Remotera\Agent\Agent\Support\Limits;
use Remotera\Agent\Agent\Support\LoopbackProbe;
use Remotera\Agent\Agent\Support\WpLoopbackProbe;

/**
 * `cron` bloğu ([`03`](../../../docs/architecture/03-agent-protocol.md) §6.2).
 *
 * **Neden loopback:** WordPress cronu ziyaretçi trafiğiyle tetiklenir (`wp-cron.php`
 * loopback isteği). Trafiksiz bir sitede zamanlanmış işler **sessizce** durur; panelin
 * bunu görebilmesi için ajan kendi sitesine kısa bir istek atıp sonucu raporlar.
 *
 * **Loopback başarısızsa blok yine gönderilir** ve `incomplete` olur: `loopback_ok = false`
 * **üretilmiş** bir cevaptır, `loopback_status_code`/`loopback_ms` ise üretilemez
 * (`missing[]`e yazılır). Blok hiç gönderilseydi "cron durdu" bilgisi panelde
 * **ölçülemez** olurdu — tam da raporlanması gereken durumda.
 *
 * `wp_cron_disabled` bilinen bir sabittir (`DISABLE_WP_CRON`) → **bool**, hiç `null` olmaz.
 */
final class CronCollector extends AbstractCollector
{
    /**
     * @var LoopbackProbe
     */
    private $loopback;

    /**
     * @var string
     */
    private $cronUrl;

    /**
     * @var string
     */
    private $restUrl;

    /**
     * @var int|null
     */
    private $now;

    /** @var AgentConfig|null Aralıkların kaynağı ([`03`] §3.1). */
    private $config;

    /**
     * @param LoopbackProbe|null $loopback
     * @param string|null        $cronUrl
     * @param string|null        $restUrl
     * @param int|null           $now
     */
    public function __construct(LoopbackProbe $loopback = null, $cronUrl = null, $restUrl = null, $now = null, AgentConfig $config = null)
    {
        $this->loopback = $loopback === null ? new WpLoopbackProbe() : $loopback;
        $this->cronUrl = $cronUrl === null ? $this->defaultUrl('wp-cron.php') : (string) $cronUrl;
        $this->restUrl = $restUrl === null ? $this->defaultUrl('wp-json/') : (string) $restUrl;
        $this->now = $now;
        $this->config = $config;
    }

    public function key()
    {
        return 'cron';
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
        $configured = $this->config === null ? null : $this->config->intervalFor('cron');

        return $configured === null ? AgentConfig::fallbackIntervalFor('cron') : $configured;
    }

    public function collect()
    {
        $now = $this->now === null ? time() : (int) $this->now;
        $events = $this->cronEvents();

        $cron = $this->loopback->probe($this->cronUrl);
        $rest = $this->loopback->probe($this->restUrl);

        return $this->buildEnvelope(array(
            'wp_cron_disabled' => defined('DISABLE_WP_CRON') && constant('DISABLE_WP_CRON') === true,
            // `overdue_count` her zaman bir **sayıdır**: gecikmiş olay yoksa `0`.
            // Yalnız `_get_cron_array()` varsa ölçülür; yoksa `null` (uydurma sıfır yok).
            'overdue_count' => $events === null ? null : $this->overdueCount($events, $now),
            // Zamanlanmış olay yoksa `next_due_at` **meşru** olarak `null`dur (eksik veri
            // değil); `_get_cron_array()` hiç yoksa alan gerçekten eksiktir.
            'next_due_at' => $events === null
                ? null
                : ($this->nextDueAt($events) === null ? $this->producedNull() : $this->nextDueAt($events)),
            'loopback_ok' => isset($cron['ok']) ? (bool) $cron['ok'] : null,
            'loopback_status_code' => isset($cron['status_code']) ? $cron['status_code'] : null,
            'loopback_ms' => isset($cron['ms']) ? $cron['ms'] : null,
            'rest_api_reachable' => isset($rest['ok']) ? (bool) $rest['ok'] : null,
        ));
    }

    /**
     * `_get_cron_array()` — WordPress'in kendi cron tablosu. Yoksa `null` (ölçülemedi).
     *
     * @return array<mixed>|null
     */
    private function cronEvents()
    {
        if (! function_exists('_get_cron_array')) {
            return null;
        }

        $events = _get_cron_array();

        return is_array($events) ? $events : null;
    }

    /**
     * `now - CRON_OVERDUE_GRACE_SECONDS`ten eski olaylar gecikmiş sayılır.
     *
     * @param array<mixed> $events timestamp → kanca → olay
     * @param int          $now
     * @return int
     */
    private function overdueCount(array $events, $now)
    {
        $deadline = $now - Limits::CRON_OVERDUE_GRACE_SECONDS;
        $overdue = 0;

        foreach (array_keys($events) as $timestamp) {
            if ((int) $timestamp < $deadline) {
                $overdue += count((array) $events[$timestamp]);
            }
        }

        return $overdue;
    }

    /**
     * @param array<mixed> $events
     * @return string|null ISO 8601 UTC
     */
    private function nextDueAt(array $events)
    {
        $timestamps = array_map('intval', array_keys($events));

        if ($timestamps === array()) {
            return null;
        }

        sort($timestamps);

        return gmdate('Y-m-d\TH:i:s\Z', $timestamps[0]);
    }

    /**
     * @param string $path
     * @return string
     */
    private function defaultUrl($path)
    {
        if (function_exists('site_url')) {
            return (string) site_url($path);
        }

        return $path;
    }
}

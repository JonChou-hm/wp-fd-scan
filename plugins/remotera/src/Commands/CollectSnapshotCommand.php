<?php
declare(strict_types=1);
namespace Remotera\Agent\Commands;

use Remotera\Agent\Agent\Heartbeat;
use Remotera\Agent\Agent\Identity;
use Remotera\Agent\Collectors\CollectorRegistry;
use Remotera\Agent\Collectors\WporgRefreshable;

/**
 * `collect.snapshot` — bir **snapshot** bloğunu hemen toplar ([`03`] §8.1).
 *
 * İki değişmez:
 *
 * 1. **Kanal denetimi:** yalnız `snapshot` kanalındaki bloklar toplanabilir. Bir heartbeat
 *    bloğunu `/snapshot`tan göndermek protokol ihlalidir; panel de bunu `channel_mismatch`
 *    olarak reddederdi.
 * 2. **`force = false` ve vade dolmamışsa istek atılmaz** (spec C-05): komut yine
 *    `succeeded` olur ve `result = {skipped: true, reason: "interval_not_due"}` döner.
 *    Atlama bir **hata** değil, kuralın sonucudur — `skipped` diye bir komut durumu yoktur (§8.2).
 *
 * `force = true` vadeyi atlar: kullanıcı "Şimdi Tara" dediğinde veri gerçekten taze olmalıdır.
 */
final class CollectSnapshotCommand implements CommandInterface
{
    const PATH = '/api/v1/agent/snapshot';

    /** @var CollectorRegistry */
    private $registry;

    /** @var Heartbeat */
    private $heartbeat;

    /** @var array<string, mixed>|null */
    private $site;

    /**
     * @param CollectorRegistry         $registry
     * @param Heartbeat                 $heartbeat
     * @param array<string, mixed>|null $site Kimlik gövdesi; `null` → üretimde `Identity`
     */
    public function __construct(CollectorRegistry $registry, Heartbeat $heartbeat, array $site = null)
    {
        $this->registry = $registry;
        $this->heartbeat = $heartbeat;
        // Kimlik **enjekte edilir**: WordPress okumalarını komutun içine gömmek, komut
        // testini WP fonksiyon beklentilerine bağlardı.
        $this->site = $site;
    }

    public function type()
    {
        return 'collect.snapshot';
    }

    public function schema()
    {
        return array(
            'block' => array(
                'type' => 'string',
                'required' => true,
                // Yalnız **snapshot** kanalındaki kanonik anahtarlar kabul edilir.
                'values' => $this->snapshotKeys(),
            ),
            'force' => array('type' => 'bool', 'required' => false),
        );
    }

    public function execute(array $params, array $context)
    {
        $now = isset($context['now']) ? (int) $context['now'] : time();
        $block = (string) $params['block'];
        $force = isset($params['force']) ? (bool) $params['force'] : false;

        $collector = $this->registry->collectors()[$block];

        $lastCollected = isset($context['last_collected'][$block]) ? (int) $context['last_collected'][$block] : null;

        if (! $force && ! $this->heartbeat->isDue($lastCollected, $collector->intervalSeconds(), $now)) {
            // **C-05:** atlama başarıdır; `skipped` diye bir durum yoktur.
            return array('skipped' => true, 'reason' => 'interval_not_due', 'block' => $block);
        }

        if ($force && $collector instanceof WporgRefreshable) {
            // "Şimdi Tara": kullanıcı bilinçli olarak **taze** veri istedi; WP.org
            // tazeleme aralığı (12 saat) bu turda yok sayılır (spec §5.6).
            $collector->forceWporgRefresh();
        }

        $envelope = $this->registry->collectOne($collector, $now);

        $delivery = $this->heartbeat->sendNow('snapshot', self::PATH, array(
            'agent_version' => defined('REMOTERA_WP_VERSION') ? REMOTERA_WP_VERSION : '1.0.0',
            'protocol_version' => 1,
            'site' => $this->site === null
                ? (new Identity(new \Remotera\Agent\Agent\Support\Environment()))->toArray()
                : $this->site,
            'block' => $envelope,
        ), $now);

        return array(
            'skipped' => false,
            'block' => $block,
            'status' => $envelope['status'],
            'missing' => $envelope['missing'],
            'delivered' => $delivery['sent'],
            'queued' => $delivery['queued'],
        );
    }

    /**
     * @return list<string>
     */
    private function snapshotKeys()
    {
        $keys = array();

        foreach ($this->registry->collectors() as $collector) {
            if ($collector->channel() === 'snapshot') {
                $keys[] = $collector->key();
            }
        }

        return $keys;
    }
}

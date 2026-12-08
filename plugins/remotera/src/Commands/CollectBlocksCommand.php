<?php
declare(strict_types=1);
namespace Remotera\Agent\Commands;

use Remotera\Agent\Agent\ForcedBlocks;
use Remotera\Agent\Collectors\CollectorRegistry;

/**
 * `collect.blocks` — heartbeat bloklarını **hemen** toplatır ([`03`] §8.1).
 *
 * **Ayrı istek açmaz**: zorlanan bloklar bir sonraki kalp atışı gövdesine eklenir. Komut
 * şimdi toplar (kullanıcı sonucu **anında** görsün) ve listeyi [ForcedBlocks]a bırakır;
 * `Heartbeat::tick()` sıradaki turda listeyi tüketir.
 *
 * **Kanal denetimi:** yalnız `heartbeat` kanalındaki bloklar kabul edilir. `collect.snapshot`
 * ile aynı kural: bir bloğu yanlış uçtan göndermek protokol ihlalidir.
 *
 * **En fazla 6 blok** ([`03`] §8.1): A1'de heartbeat kanalında beş blok vardır; sınır,
 * panelin tek komutla tüm kanalı zorlamasını engeller (istek gövdesi de küçük kalır).
 */
final class CollectBlocksCommand implements CommandInterface
{
    const MAX_BLOCKS = 6;

    /** @var CollectorRegistry */
    private $registry;

    /** @var ForcedBlocks */
    private $forced;

    /**
     * @param CollectorRegistry $registry
     * @param ForcedBlocks      $forced
     */
    public function __construct(CollectorRegistry $registry, ForcedBlocks $forced)
    {
        $this->registry = $registry;
        $this->forced = $forced;
    }

    public function type()
    {
        return 'collect.blocks';
    }

    public function schema()
    {
        return array(
            'blocks' => array(
                'type' => 'list',
                'required' => true,
                'max' => self::MAX_BLOCKS,
            ),
            'force' => array('type' => 'bool', 'required' => false),
        );
    }

    public function execute(array $params, array $context)
    {
        $now = isset($context['now']) ? (int) $context['now'] : time();
        $requested = is_array($params['blocks']) ? $params['blocks'] : array();

        // Tekrarsız ve **kanal denetimli** liste: yinelenen anahtar panele iki kez yazılmaz.
        $heartbeatKeys = $this->heartbeatKeys();
        $accepted = array();
        $rejected = array();

        foreach (array_unique(array_map('strval', $requested)) as $key) {
            if (! in_array($key, $heartbeatKeys, true)) {
                $rejected[] = $key;

                continue;
            }

            $accepted[] = $key;
        }

        if ($rejected !== array()) {
            // Karışık listede **hiçbir** blok zorlanmaz: kısmi kabul, panelin "hepsi tazelendi"
            // sanmasına yol açardı.
            return array('skipped' => true, 'reason' => 'invalid_params', 'rejected' => $rejected);
        }

        $forced = array();

        foreach ($this->registry->collectors() as $collector) {
            if (! in_array($collector->key(), $accepted, true)) {
                continue;
            }

            // Şimdi topla: kullanıcı sonucu anında görsün (gövde sıradaki turda gider).
            $envelope = $this->registry->collectOne($collector, $now);
            $forced[] = $collector->key();
        }

        $this->forced->push($forced);

        return array(
            'skipped' => false,
            'forced' => $forced,
            'next_heartbeat' => true,
        );
    }

    /**
     * @return list<string>
     */
    private function heartbeatKeys()
    {
        $keys = array();

        foreach ($this->registry->collectors() as $collector) {
            if ($collector->channel() === 'heartbeat') {
                $keys[] = $collector->key();
            }
        }

        return $keys;
    }
}

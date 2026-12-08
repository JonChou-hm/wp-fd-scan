<?php
declare(strict_types=1);
namespace Remotera\Agent\Commands;

use Remotera\Agent\Agent\Heartbeat;
use Remotera\Agent\Agent\Support\Limits;
use Remotera\Agent\Collectors\CollectorRegistry;

/**
 * `integrity.scan` — A4'ün kullanıcı eylemi (spec §5.5; [`03`] §8.1).
 *
 * ## Her blok **ayrı** istekle gider
 *
 * `collect.snapshot` tek blok taşır; burada üç blok **birlikte** istenir ama **ayrı**
 * `POST /snapshot` gövdesiyle gönderilir. Neden: (a) bir blok `unavailable` olursa
 * diğerleri yine gider — tek gövdede birleştirmek, bir bloğun hatasını **hepsinin**
 * hatası yapardı; (b) 413 kırpma kararı blok bazında verilir.
 *
 * ## `413` akışı: **kırp, sayıyı koru, yeniden gönder**
 *
 * Gövde büyükse panel `413` döner. Komut listeleri **yarıya indirir** ( `checks`,
 * `admin_usernames`, `files_mismatched`/`missing`/`extra`), `*_total` sayaçlarını
 * **korumaz** — yani onlara dokunmaz — ve `scan_truncated = true` ile yeniden gönderir.
 * En fazla [Limits::MAX_SPLIT_ATTEMPTS] deneme yapılır; sonunda gövde yine büyükse blok
 * `skipped_blocks`a `payload_too_large` koduyla yazılır — **sessiz kayıp yok**.
 */
final class IntegrityScanCommand implements CommandInterface
{
    /** Kapalı blok kümesi (spec §5.5) — panel `IssueCommand` ile **aynı**. */
    const BLOCKS = array('users', 'hardening', 'integrity');

    const MAX_BLOCKS = 3;

    const PATH = '/api/v1/agent/snapshot';

    /** Kırpma sonrası listenin alt sınırı: 0 öğeli liste "hiç sorun yok" gibi okunurdu. */
    const MIN_ITEMS = 1;

    /** @var CollectorRegistry */
    private $registry;

    /** @var Heartbeat */
    private $heartbeat;

    /** @var array<string, mixed>|null */
    private $site;

    /**
     * @param CollectorRegistry         $registry
     * @param Heartbeat                 $heartbeat
     * @param array<string, mixed>|null $site
     */
    public function __construct(CollectorRegistry $registry, Heartbeat $heartbeat, array $site = null)
    {
        $this->registry = $registry;
        $this->heartbeat = $heartbeat;
        $this->site = $site;
    }

    public function type()
    {
        return 'integrity.scan';
    }

    public function schema()
    {
        return array(
            'blocks' => array(
                'type' => 'list',
                'required' => true,
                'max' => self::MAX_BLOCKS,
                // Bilinmeyen blok **şema düzeyinde** reddedilir (`invalid_params`), çalıştırma
                // anında değil: yanlış adı "yürütüp yok saymak" sessiz bir yanlış başarıdır.
                'values' => self::BLOCKS,
            ),
        );
    }

    public function execute(array $params, array $context)
    {
        $now = isset($context['now']) ? (int) $context['now'] : time();
        $requested = is_array($params['blocks']) ? $params['blocks'] : array();

        $sent = array();
        $skipped = array();
        $truncated = array();

        foreach (array_values(array_unique(array_map('strval', $requested))) as $key) {
            $collector = isset($this->registry->collectors()[$key]) ? $this->registry->collectors()[$key] : null;

            if ($collector === null || $collector->channel() !== 'snapshot') {
                // Kanal denetimi: yanlış uçtan göndermek protokol ihlalidir.
                $skipped[$key] = 'block_unknown';

                continue;
            }

            // Vade **sorulmaz**: bu komut kullanıcının "şimdi tara" eylemidir.
            $envelope = $this->registry->collectOne($collector, $now);

            if ($envelope['status'] === 'unavailable') {
                // Bir blok **ölçülemedi**: diğerleri yine gönderilir; kod görünür kalır.
                $skipped[$key] = isset($envelope['error']['code']) ? (string) $envelope['error']['code'] : 'unavailable';

                continue;
            }

            $delivery = $this->deliver($key, $envelope, $now);

            if ($delivery['truncated']) {
                $truncated[] = $key;
            }

            if ($delivery['sent']) {
                $sent[] = $key;

                continue;
            }

            $skipped[$key] = $delivery['code'];
        }

        return array(
            'sent_blocks' => $sent,
            'skipped_blocks' => $skipped,
            'truncated_blocks' => $truncated,
        );
    }

    /**
     * Blok zarfını gönderir; `413`ta kırpıp yeniden dener.
     *
     * @param string               $key
     * @param array<string, mixed> $envelope
     * @param int                  $now
     * @return array{sent: bool, truncated: bool, code: string}
     */
    private function deliver($key, array $envelope, $now)
    {
        $truncated = false;
        $attempts = 0;

        while ($attempts < Limits::MAX_SPLIT_ATTEMPTS) {
            $attempts++;

            $delivery = $this->heartbeat->sendNow('snapshot', self::PATH, array(
                'agent_version' => defined('REMOTERA_WP_VERSION') ? REMOTERA_WP_VERSION : '1.0.0',
                'protocol_version' => 1,
                'site' => $this->site === null
                    ? (new \Remotera\Agent\Agent\Identity(new \Remotera\Agent\Agent\Support\Environment()))->toArray()
                    : $this->site,
                'block' => $envelope,
            ), $now);

            if (! empty($delivery['sent'])) {
                return array('sent' => true, 'truncated' => $truncated, 'code' => '');
            }

            if ((int) (isset($delivery['status']) ? $delivery['status'] : 0) !== 413) {
                return array('sent' => false, 'truncated' => $truncated, 'code' => 'delivery_failed');
            }

            // **413**: gövde büyük. Listeler yarıya iner, `*_total` **korunur** ve kırpma
            // `scan_truncated` ile görünür olur — sessiz kayıp yasak.
            $envelope = $this->shrink($envelope);
            $truncated = true;
        }

        return array('sent' => false, 'truncated' => $truncated, 'code' => 'payload_too_large');
    }

    /**
     * Zarfın **listelerini** yarıya indirir; sayaçlara ve skalarlara dokunmaz.
     *
     * @param array<string, mixed> $envelope
     * @return array<string, mixed>
     */
    private function shrink(array $envelope)
    {
        if (isset($envelope['payload']) && is_object($envelope['payload'])) {
            $envelope['payload'] = (object) $this->shrinkPayload((array) $envelope['payload']);
        }

        $envelope['scan_truncated'] = true;

        return $envelope;
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    private function shrinkPayload(array $payload)
    {
        foreach ($payload as $field => $value) {
            if (is_array($value) && $this->isList($value) && count($value) > self::MIN_ITEMS) {
                $payload[$field] = array_slice($value, 0, max(self::MIN_ITEMS, (int) floor(count($value) / 2)));
            }
        }

        return $payload;
    }

    /**
     * @param array<mixed> $value
     * @return bool
     */
    private function isList(array $value)
    {
        return array_keys($value) === range(0, count($value) - 1);
    }
}

<?php
declare(strict_types=1);
namespace Remotera\Agent\Agent;

use Remotera\Agent\Agent\Support\Environment;
use Remotera\Agent\Agent\Support\Limits;
use Remotera\Agent\Collectors\CollectorRegistry;
use Remotera\Agent\Agent\Http\Client;
use Remotera\Agent\Agent\Http\Request;
use Remotera\Agent\Agent\Http\Response;
use Remotera\Agent\Agent\Http\RetryPolicy;
use Remotera\Agent\Support\BlockSizeBudget;

/**
 * Kalp atışı döngüsü ([`03`](../../../docs/architecture/03-agent-protocol.md) §9).
 *
 * Sıra **bağlayıcıdır** ([`03`] §9.1):
 *
 * 1. **Yerel ortam kapısı** — `WP_ENVIRONMENT_TYPE === 'local'` ise **hiç** istek atılmaz
 *    (§9.3). Kazara bir geliştirme sitesinin üretim paneline veri basması, gerçek müşteri
 *    verisini kirletirdi.
 * 2. **Vade kapısı** — vade dolmadıysa **istek atılmaz** (drain dâhil): her sayfa
 *    yüklemesinde istek atmak paneli ve siteyi yorardı.
 * 3. **Outbox boşaltma** — en eski önce; iki istek arası ≥ 250 ms, toplam bütçe 20 sn.
 * 4. **Taze heartbeat** — ancak bütçe kaldıysa. Başarısızsa zarf **outbox'a** girer.
 *
 * **Durum dışarıdan verilir:** `tick()` son gönderim anını ve blok başına son toplanma
 * anını **parametre** olarak alır, güncellenmiş hâlini döner. Böylece depolama (wp_option)
 * kompozisyon kökünde kalır ve döngü saf/test edilebilir olur (Adım 28).
 */
final class Heartbeat
{
    const HEARTBEAT_PATH = '/api/v1/agent/heartbeat';

    /** @var Environment */
    private $environment;

    /** @var CollectorRegistry */
    private $registry;

    /** @var Client */
    private $client;

    /** @var Outbox */
    private $outbox;

    /** @var RetryPolicy */
    private $policy;

    /** @var callable|null */
    private $clock;

    /** @var callable|null */
    private $sleep;

    /** @var ForcedBlocks */
    private $forcedBlocks;

    /**
     * Kimlik gövdesi. `null` → üretimde `Identity`den okunur; testler **dizi** verir.
     *
     * @var array<string, mixed>|null
     */
    private $site;

    /**
     * Komut kanalının dikişi (F4). Panel komutları **yalnız** heartbeat yanıtında teslim
     * eder ([`03`] §3.2); bu yüzden yanıt, onu işleyebilecek tek yere — komut kanalına —
     * verilir. `null` → komut kanalı bağlı değil (testlerin çoğu bunu kullanır).
     *
     * **Neden `Response` ve neden çağıran çözümlemiyor:** JSON'un nesne/`[]` ayrımı imzayı
     * belirler (`params: {}` ↔ `params: []`); çözümleme kararı komut kanalınındır, kalp
     * atışının değil. Kalp atışı yalnız "başarılı yanıt geldi" der.
     *
     * @var callable|null `function (Response $response): void`
     */
    private $commandSink;

    /**
     * Snapshot bloğunun paylaşılan bayt bütçesi ([`03`] §9.2: `413` → bloğu böl, tekrar dene).
     *
     * **Neden aynı örnek:** `413` gelince bütçe `halve()` ile küçülür ve blok **yeniden**
     * toplanır; koleksiyoncular bütçeyi kendi örneklerinden okur. İki ayrı örnek, küçültmenin
     * hiçbir etkisi olmaması demekti.
     *
     * @var BlockSizeBudget|null
     */
    private $snapshotBudget;

    /**
     * `429` görüldüğünde haber verilen dikiş ([`03`] §3.6: ardışık 429 → `GET /config`).
     *
     * `null` → kimse dinlemiyor (testlerin çoğu). Dikiş **çağrılabilir**dir, `ConfigRefresher`
     * değil: kalp atışı yapılandırma sınıfını bilmez, yalnız olayı bildirir.
     *
     * @var callable|null `function (): void`
     */
    private $rateLimitSink;

    /**
     * @param Environment       $environment
     * @param CollectorRegistry $registry
     * @param Client            $client
     * @param Outbox            $outbox
     * @param RetryPolicy|null  $policy
     * @param callable|null     $clock  `function (): float` (saniye, ondalıklı)
     * @param callable|null     $sleep  `function (int $microseconds): void`
     * @param callable|null     $commandSink `function (Response $response): void`
     * @param BlockSizeBudget|null $snapshotBudget
     */
    public function __construct(
        Environment $environment,
        CollectorRegistry $registry,
        Client $client,
        Outbox $outbox,
        RetryPolicy $policy = null,
        $clock = null,
        $sleep = null,
        ForcedBlocks $forcedBlocks = null,
        array $site = null,
        $commandSink = null,
        BlockSizeBudget $snapshotBudget = null,
        $rateLimitSink = null
    ) {
        $this->environment = $environment;
        $this->registry = $registry;
        $this->client = $client;
        $this->outbox = $outbox;
        $this->policy = $policy === null ? new RetryPolicy() : $policy;
        $this->clock = $clock;
        $this->sleep = $sleep;
        $this->forcedBlocks = $forcedBlocks === null ? new ForcedBlocks() : $forcedBlocks;
        // Kimlik **enjekte edilebilir**: WordPress okumaları (get_bloginfo, is_multisite)
        // testte `function_exists` ile görünmez olur ve Brain Monkey beklentisi ister
        // (Adım 24'ün bulgusu 100'ün üçüncü örneği). Dizi verildiğinde WP hiç okunmaz.
        $this->site = $site;
        $this->commandSink = $commandSink;
        $this->snapshotBudget = $snapshotBudget;
        $this->rateLimitSink = $rateLimitSink;
    }

    /**
     * Gönderim açık mı? Yerel ortamda **kapalıdır** ([`03`] §9.3).
     *
     * @return array{disabled: bool, reason: string|null}
     */
    public function sendingState()
    {
        if ($this->environment->isLocal()) {
            // Metin **ekranın** işidir (Adım 28 `__()` ile çevirir); burada makine
            // tarafından okunabilir sebep döner.
            return array('disabled' => true, 'reason' => 'local_environment');
        }

        return array('disabled' => false, 'reason' => null);
    }

    /**
     * @param int|null $lastSentAt
     * @param int      $intervalSeconds
     * @param int|null $now
     * @return bool
     */
    public function isDue($lastSentAt, $intervalSeconds, $now = null)
    {
        if ($lastSentAt === null) {
            return true;
        }

        $now = $now === null ? $this->now() : (int) $now;

        return $now - (int) $lastSentAt >= (int) $intervalSeconds;
    }

    /**
     * Bir tur.
     *
     * @param array{last_sent_at?: int|null, last_collected?: array<string, int>} $state
     * @param int|null                                                           $now
     * @return array{state: array<string, mixed>, requests: int, sent: int, queued: int, skipped: bool, reason: string|null, stalled: bool}
     */
    public function tick(array $state, $now = null)
    {
        $now = $now === null ? $this->now() : (int) $now;

        $state = array(
            'last_sent_at' => isset($state['last_sent_at']) ? $state['last_sent_at'] : null,
            'last_collected' => isset($state['last_collected']) && is_array($state['last_collected'])
                ? $state['last_collected']
                : array(),
        );

        $result = array(
            'state' => $state,
            'requests' => 0,
            'sent' => 0,
            'queued' => 0,
            'skipped' => false,
            'reason' => null,
            'stalled' => false,
        );

        $sending = $this->sendingState();

        if ($sending['disabled']) {
            return array_merge($result, array('skipped' => true, 'reason' => $sending['reason']));
        }

        $interval = $this->shortestInterval();

        if (! $this->isDue($state['last_sent_at'], $interval, $now)) {
            // Vade dolmadıysa **hiç** istek atılmaz: outbox'ı boşaltmak da bir istektir ve
            // her sayfa yüklemesinde denenirse hız sınırına takılır.
            return array_merge($result, array('skipped' => true, 'reason' => 'interval_not_due'));
        }

        $deadline = $this->now() + Limits::DRAIN_BUDGET_SECONDS;

        // 1) Outbox: **en eski önce** ([`03`] §9.1).
        foreach ($this->outbox->due($now) as $envelope) {
            if ($this->now() >= $deadline) {
                break;
            }

            $outcome = $this->deliver($envelope);
            $result['requests']++;
            $result['sent'] += $outcome['sent'] ? 1 : 0;
            $result['stalled'] = $result['stalled'] || $outcome['stalled'];
        }

        // 2) Taze heartbeat — ancak bütçe kaldıysa.
        if ($this->now() < $deadline) {
            $outcome = $this->sendFresh($state, $now);

            // Atlamada **hiç istek atılmadı**: istek sayacı artmaz, sebep raporda görünür.
            if (isset($outcome['skipped']) && $outcome['skipped']) {
                $result['skipped'] = true;
                $result['reason'] = 'no_due_blocks';
            } else {
                $result['requests']++;
            }

            $result['sent'] += $outcome['sent'] ? 1 : 0;
            $result['queued'] += $outcome['queued'] ? 1 : 0;
            $result['stalled'] = $result['stalled'] || $outcome['stalled'];

            // **Son toplanma anı geri yazılır.** `sendFresh` durumu referansla günceller
            // (bloklar bu turda **toplandı**, teslim edilip edilmediğinden bağımsız —
            // teslim edilemediyse gövde zaten outbox'tadır). Bu satır olmadan blok
            // aralıkları (300/900/86400 sn) anlamsızlaşır ve her tur **tüm** bloklar
            // yeniden toplanır; 24 saatlik `filesystem` taraması bunun en pahalı örneğidir.
            $result['state']['last_collected'] = $state['last_collected'];

            if ($outcome['sent']) {
                $result['state']['last_sent_at'] = $now;
            }
        }

        return $result;
    }

    /**
     * @param array<string, mixed> $state Durum **referansla** gelir: `last_collected`
     *                                    bu turda toplanan bloklarla güncellenir.
     * @param int                  $now
     * @return array{sent: bool, queued: bool, stalled: bool}
     */
    private function sendFresh(array &$state, $now)
    {
        $this->waitBetweenRequests();

        $blocks = $this->registry->collectDue($state['last_collected'], $now);

        // `collect.blocks` ile zorlanan bloklar **bu** gövdeye eklenir ([`03`] §8.1): komut
        // ayrı istek açmaz. `pull()` listeyi boşaltır, yani blok iki kez gönderilmez.
        $forced = $this->forcedBlocks->pull();

        if ($forced !== array()) {
            $blocks = $this->mergeForcedBlocks($blocks, $forced, $state, $now);
        }

        /*
         * **Vadesi gelmiş blok yoksa istek atılmaz** (ölçülen hata F14). Panel `blocks` için
         * `min:1` ister, yani boş gövdeli bir nabız **422** ile geri döner ve `last_sent_at`
         * ilerlemediği için bu istek **her turda** tekrarlanır: panelin hız sınırını ve
         * günlüklerini boşa harcar. Hiçbir şey ölçülmediyse **hiçbir şey gönderilmez**.
         */
        if ($blocks === array()) {
            return array('sent' => false, 'queued' => false, 'stalled' => false, 'skipped' => true);
        }

        foreach ($blocks as $block) {
            $state['last_collected'][$block['key']] = $now;
        }

        $body = array(
            'agent_version' => defined('REMOTERA_WP_VERSION') ? REMOTERA_WP_VERSION : '1.0.0',
            'protocol_version' => 1,
            // Panel `site` nesnesini `sites` satırının platform/tazelik kolonlarına yazar.
            'site' => $this->identityPayload(),
            // Panel `blocks` için **en az bir** blok ister (`min:1`): boş bir heartbeat
            // göndermek, "hiçbir şey ölçmedim" demektir ve 422 alırdı.
            'blocks' => $blocks,
        );

        $response = $this->client->post(self::HEARTBEAT_PATH, $body);

        if ($response->isSuccess()) {
            $this->notifyCommandSink($response);

            return array('sent' => true, 'queued' => false, 'stalled' => false);
        }

        $decision = $this->policy->decide($response->statusCode(), 0, $response->retryAfterSeconds());

        $envelope = $this->outbox->enqueue('heartbeat', self::HEARTBEAT_PATH, $body, $now);

        if ($decision['action'] === 'retry') {
            $this->outbox->markAttempt(
                $envelope['id'],
                $decision['error'],
                $now + (int) $decision['delay_seconds']
            );
        } elseif ($decision['action'] === 'drop') {
            // Gövde **düşürülür** ([`03`] §9.2): retry etmek panele anlamsız yük bindirir.
            $this->outbox->remove($envelope['id']);
        } else {
            // `stalled`: zarf elde kalır ama uzun süre denenmez; durum görünür olmalıdır.
            $this->outbox->markAttempt($envelope['id'], 'stalled', $now + Limits::RETRY_MAX_SECONDS);
        }

        return array(
            'sent' => false,
            'queued' => $decision['action'] !== 'drop',
            'stalled' => $decision['action'] === 'stalled',
        );
    }

    /**
     * Outbox zarfını gönderir ve sonucunu uygular.
     *
     * @param array<string, mixed> $envelope
     * @return array{sent: bool, stalled: bool}
     */
    private function deliver(array $envelope)
    {
        $delivery = $this->sendBody(
            isset($envelope['method']) ? (string) $envelope['method'] : 'POST',
            (string) $envelope['path'],
            isset($envelope['body']) && is_array($envelope['body']) ? $envelope['body'] : array(),
            $this->now()
        );

        $response = $delivery['response'];
        $attempts = isset($envelope['attempts']) ? (int) $envelope['attempts'] : 0;

        if ($response->isSuccess()) {
            $this->outbox->remove((string) $envelope['id']);
            $this->notifyCommandSink($response);

            return array('sent' => true, 'stalled' => false);
        }

        $decision = $this->policy->decide(
            $response->statusCode(),
            $attempts,
            $response->retryAfterSeconds(),
            $this->splitAttempts($delivery)
        );

        if ($decision['action'] === 'drop') {
            $this->outbox->remove((string) $envelope['id']);

            return array('sent' => false, 'stalled' => false);
        }

        if ($decision['action'] === 'stalled') {
            $this->outbox->markAttempt((string) $envelope['id'], 'stalled', $this->now() + Limits::RETRY_MAX_SECONDS);

            return array('sent' => false, 'stalled' => true);
        }

        $delay = $decision['delay_seconds'] === null ? 0 : (int) $decision['delay_seconds'];
        $this->outbox->markAttempt((string) $envelope['id'], $decision['error'], $this->now() + $delay);

        return array('sent' => false, 'stalled' => false);
    }

    /**
     * Başarılı bir yanıtı komut kanalına verir ([`03`] §3.2: teslim yolu heartbeat'tir).
     *
     * **Her** başarılı yanıtta çağrılır — taze heartbeat'te **ve** outbox'tan gönderilen
     * bir zarfta: panel komutları heartbeat yanıtında üretir ve bayat bir gövdenin
     * yanıtındaki komutlar da **günceldir**.
     *
     * @param Response $response
     * @return void
     */
    private function notifyCommandSink(Response $response)
    {
        if (! is_callable($this->commandSink)) {
            return;
        }

        call_user_func($this->commandSink, $response);
    }

    /**
     * `/heartbeat` ve `/snapshot` gövdesindeki `site` nesnesi.
     *
     * @return array<string, mixed>
     */
    private function identityPayload()
    {
        if ($this->site !== null) {
            return $this->site;
        }

        return (new Identity($this->environment))->toArray();
    }

    /**
     * Bir gövdeyi **hemen** gönderir; başarısızsa sınıflandırmaya göre outbox'a alır.
     *
     * `collect.snapshot` komutu bu yolu kullanır ([`03`] §8.1: "hemen toplar ve `POST /snapshot`
     * ile gönderir"). Aynı yolu paylaşmak, snapshot gönderiminin retry/outbox kurallarını
     * **ikinci kez** yazmamak demektir.
     *
     * @param string               $kind
     * @param string               $path
     * @param array<string, mixed> $body
     * @param int|null             $now
     * @return array{sent: bool, queued: bool, stalled: bool}
     */
    public function sendNow($kind, $path, array $body, $now = null)
    {
        $now = $now === null ? $this->now() : (int) $now;

        $delivery = $this->sendBody('POST', (string) $path, $body, $now);
        $response = $delivery['response'];

        if ($response->isSuccess()) {
            // `status` **additive**dir: çağıranlar `sent`/`queued` okur; `integrity.scan` ise
            // `413`ı görüp gövdeyi kırpmak zorundadır (yanıt kodu başka yoldan görünmez).
            return array('sent' => true, 'queued' => false, 'stalled' => false, 'status' => (int) $response->statusCode());
        }

        $decision = $this->policy->decide(
            $response->statusCode(),
            0,
            $response->retryAfterSeconds(),
            $this->splitAttempts($delivery)
        );

        // Kuyruğa **küçültülmüş** gövde girer: `413`tan sonra aynı büyük gövdeyi saklamak,
        // bir sonraki boşaltmada aynı reddi tekrarlamak olurdu.
        $envelope = $this->outbox->enqueue((string) $kind, (string) $path, $delivery['body'], $now);

        if ($decision['action'] === 'drop') {
            $this->outbox->remove($envelope['id']);

            return array('sent' => false, 'queued' => false, 'stalled' => false, 'status' => (int) $response->statusCode());
        }

        if ($decision['action'] === 'stalled') {
            $this->outbox->markAttempt($envelope['id'], 'stalled', $now + Limits::RETRY_MAX_SECONDS);

            return array('sent' => false, 'queued' => true, 'stalled' => true, 'status' => (int) $response->statusCode());
        }

        $delay = $decision['delay_seconds'] === null ? 0 : (int) $decision['delay_seconds'];
        $this->outbox->markAttempt($envelope['id'], $decision['error'], $now + $delay);

        return array('sent' => false, 'queued' => true, 'stalled' => false);
    }

    /**
     * Gövdeyi gönderir; `413` gelirse snapshot bloğunu **küçültüp** yeniden dener
     * ([`03`] §9.2: "bloğu böl, tekrar dene — en fazla 3 kez").
     *
     * **Neden tek yerde:** hem taze gönderim (`sendNow`) hem outbox boşaltma (`deliver`) aynı
     * yoldan geçer. `split` kararı bir yerde tüketilmezse, `413` alan bir gövde hiç
     * küçülmeden kuyrukta döner durur.
     *
     * **Küçültülemeyen snapshot gövdesi "tükendi" sayılır** (sonsuz `413` döngüsü yerine
     * görünür biçimde vazgeçilir); snapshot **olmayan** gövde (ör. 64 KiB'ı aşan heartbeat)
     * eski davranışı korur: karar `RetryPolicy`ye bırakılır.
     *
     * @param string               $method
     * @param string               $path
     * @param array<string, mixed> $body
     * @param int                  $now
     * @return array{response: Response, body: array<string, mixed>, splits: int, exhausted: bool}
     */
    private function sendBody($method, $path, array $body, $now)
    {
        $this->waitBetweenRequests();

        $response = $this->client->send(new Request((string) $method, (string) $path, $body));
        $splits = 0;
        $exhausted = false;

        while (! $response->isSuccess() && $response->statusCode() === 413 && $splits < Limits::MAX_SPLIT_ATTEMPTS) {
            $smaller = $this->shrinkSnapshotBody($body, $now);

            if ($smaller === null) {
                $exhausted = $this->isSnapshotBody($body);

                break;
            }

            $body = $smaller;
            $splits++;

            $this->waitBetweenRequests();
            $response = $this->client->send(new Request((string) $method, (string) $path, $body));
        }

        if ($response->statusCode() === 429) {
            // Hız sınırı, yapılandırmanın değiştiğinin işareti olabilir ([`03`] §3.6).
            $this->notifyRateLimit();
        }

        return array(
            'response' => $response,
            'body' => $body,
            'splits' => $splits,
            'exhausted' => $exhausted,
        );
    }

    /**
     * @return void
     */
    private function notifyRateLimit()
    {
        if (is_callable($this->rateLimitSink)) {
            call_user_func($this->rateLimitSink);
        }
    }

    /**
     * `RetryPolicy`ye verilecek bölme denemesi sayısı.
     *
     * @param array{response: Response, body: array<string, mixed>, splits: int, exhausted: bool} $delivery
     * @return int
     */
    private function splitAttempts(array $delivery)
    {
        return $delivery['exhausted'] ? Limits::MAX_SPLIT_ATTEMPTS : (int) $delivery['splits'];
    }

    /**
     * Bütçeyi yarıya indirir ve snapshot bloğunu **yeniden** toplar.
     *
     * Bütçe paylaşılan örnektir: koleksiyoncu bir sonraki `collect()`ta küçülmüş bütçeyi
     * görür. Liste gerçekten küçülmediyse `null` döner — aynı gövdeyi tekrar göndermek
     * `413`ı tekrarlamaktan başka bir şey yapmaz.
     *
     * @param array<string, mixed> $body
     * @param int                  $now
     * @return array<string, mixed>|null
     */
    private function shrinkSnapshotBody(array $body, $now)
    {
        if ($this->snapshotBudget === null || ! $this->isSnapshotBody($body)) {
            return null;
        }

        $key = isset($body['block']['key']) ? (string) $body['block']['key'] : '';
        $collectors = $this->registry->collectors();

        if ($key === '' || ! isset($collectors[$key])) {
            return null;
        }

        $before = $this->visibleItemCount($body['block']);

        if (! $this->snapshotBudget->halve()) {
            return null;
        }

        $envelope = $this->registry->collectOne($collectors[$key], $now);
        $after = $this->visibleItemCount($envelope);

        if ($before !== null && $after !== null && $after >= $before) {
            return null;
        }

        $body['block'] = $envelope;

        return $body;
    }

    /**
     * @param array<string, mixed> $body
     * @return bool
     */
    private function isSnapshotBody(array $body)
    {
        return isset($body['block']) && is_array($body['block']);
    }

    /**
     * Blokta **görünen** öğe sayısı (`item_count` değil: o gerçek toplamdır, D-01).
     *
     * @param array<string, mixed> $envelope
     * @return int|null
     */
    private function visibleItemCount(array $envelope)
    {
        if (! isset($envelope['payload'])) {
            return null;
        }

        $payload = (array) $envelope['payload'];

        return isset($payload['items']) && is_array($payload['items']) ? count($payload['items']) : null;
    }

    /**
     * Zorlanan blokları toplayıp gövdeye ekler ([`03`] §8.1 `collect.blocks`).
     *
     * `force = true` **vadeyi atlar**: kullanıcı "Şimdi Tara" dediğinde veri gerçekten taze
     * olmalıdır. Zaten toplanmış bir blok (aynı turda) **tekrar toplanmaz**.
     *
     * @param list<array<string, mixed>> $blocks
     * @param list<string>               $forced
     * @param array<string, mixed>       $state
     * @param int                        $now
     * @return list<array<string, mixed>>
     */
    private function mergeForcedBlocks(array $blocks, array $forced, array &$state, $now)
    {
        $present = array();

        foreach ($blocks as $block) {
            $present[(string) $block['key']] = true;
        }

        foreach ($this->registry->collectors() as $collector) {
            if (! in_array($collector->key(), $forced, true)) {
                continue;
            }

            if (isset($present[$collector->key()])) {
                continue;
            }

            $blocks[] = $this->registry->collectOne($collector, $now);
            $present[$collector->key()] = true;
        }

        return $blocks;
    }

    /**
     * İki istek arasında en az `MIN_REQUEST_GAP_MS` bekler ([`03`] §9.1).
     *
     * Hız sınırı **kayan penceredir**; arka arkaya istek atmak paneli `429`a iter ve
     * gereksiz geri çekilme üretir.
     *
     * @return void
     */
    private function waitBetweenRequests()
    {
        if (! is_callable($this->sleep)) {
            return;
        }

        call_user_func($this->sleep, Limits::MIN_REQUEST_GAP_MS * 1000);
    }

    /**
     * Bloğun **en kısa** aralığı: heartbeat vadesi blokların en sıkı olanına bağlıdır
     * ([`03`] §6.2: `core`/`runtime`/`cron` 300 sn).
     *
     * @return int
     */
    private function shortestInterval()
    {
        $intervals = array();

        foreach ($this->registry->collectors() as $collector) {
            $intervals[] = (int) $collector->intervalSeconds();
        }

        return $intervals === array() ? 300 : min($intervals);
    }

    /**
     * @return int
     */
    private function now()
    {
        if (is_callable($this->clock)) {
            return (int) call_user_func($this->clock);
        }

        return time();
    }
}

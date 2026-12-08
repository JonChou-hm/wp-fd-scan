<?php
declare(strict_types=1);
namespace Remotera\Agent\Agent;

use Remotera\Agent\Agent\Http\Client;
use Remotera\Agent\Agent\Http\Response;
use Remotera\Agent\Agent\Support\SiteToken;
use Throwable;

/**
 * Komut kanalı ([`03`](../../../docs/architecture/03-agent-protocol.md) §3.2/§3.5/§8).
 *
 * **Panel komutları yalnız heartbeat yanıtında teslim eder** — `data.commands` (§3.2). Ayrı
 * bir "bekleyen komutlar" ucu **yoktur**; bu yüzden komut çekme görevi bir kalp atışı
 * tetikler (`poll`) ve yanıttaki zarfları yürütür (`handle`).
 *
 * **Teslim ile yürütme ayrıdır:**
 *
 *   1. `Heartbeat::tick()` isteği atar, vade/outbox/retry kurallarını uygular ve **başarılı**
 *      yanıtı bu sınıfa verir. Komut çekme görevi böylece gönderim mantığını **ikinci kez**
 *      yazmaz; outbox ve geri çekilme tek yerde kalır.
 *   2. `handle()` çözümler, **doğrular** (`CommandRunner` katman 1–5), doğrulanan komutu
 *      **onaylar** (`POST /commands/{publicId}/ack`, §3.4) ve sonucu
 *      `POST /commands/{publicId}/result` ile bildirir (§3.5).
 *
 * **Onay sırası bağlayıcıdır** (§8.2): `sent → rejected` ack'ten **önce**, `sent → acked`
 * doğrulamadan **sonra**dır. Reddedilen komut için ack gönderilmez.
 *
 * **Genel amaçlı çalıştırıcı yoktur** ([`AGENTS.md`]): tip → sınıf çözümü **yapılmaz**;
 * zarf olduğu gibi `CommandRunner`a verilir, kayıtlı olmayan tip `not_whitelisted` olur.
 *
 * **Sonuç her komut için ayrı bildirilir ve hiçbir komut diğerini düşürmez:** tek bir
 * komutun yürütmesi istisna atarsa o komut `failed` + `internal_error` olur, kalanlar
 * çalışır. Aksi hâlde bir bozuk komut, aynı turda teslim edilen **diğer** komutların
 * sonucunu da yok ederdi (panel onları sonsuza kadar `sent` görürdü).
 */
final class CommandChannel
{
    /** Sonuç yolu; `%s` **komutun dış kimliğidir** (`public_id`, ULID) — iç `id` değil. */
    const RESULT_PATH = '/api/v1/agent/commands/%s/result';

    /**
     * Onay yolu ([`03`] §3.4); `%s` yine komutun dış kimliğidir.
     *
     * `sent → acked` geçişi **doğrulamadan sonra, yürütmeden önce** olur (§8.2). Onay,
     * komutun ajana ulaştığını panele söyler ve komutu TTL bekçisinden muaf tutar.
     */
    const ACK_PATH = '/api/v1/agent/commands/%s/ack';

    /** Panelin kabul ettiği sonuç durumları (§3.5; şemada `Rule::in`). */
    const STATUSES = array('succeeded', 'failed', 'rejected', 'unsupported');

    /** @var Client */
    private $client;

    /** @var CommandRunner */
    private $runner;

    /** @var Credentials */
    private $credentials;

    /** @var Heartbeat */
    private $heartbeat;

    /** @var HeartbeatState */
    private $state;

    /** @var callable|null */
    private $clock;

    /**
     * @param Client         $client
     * @param CommandRunner  $runner
     * @param Credentials    $credentials
     * @param Heartbeat      $heartbeat
     * @param HeartbeatState $state
     * @param callable|null  $clock `function (): float`
     */
    public function __construct(
        Client $client,
        CommandRunner $runner,
        Credentials $credentials,
        Heartbeat $heartbeat,
        HeartbeatState $state,
        $clock = null
    ) {
        $this->client = $client;
        $this->runner = $runner;
        $this->credentials = $credentials;
        $this->heartbeat = $heartbeat;
        $this->state = $state;
        $this->clock = $clock;
    }

    /**
     * Komut çekme turu: bir kalp atışı tetikler (komutlar onun yanıtında gelir) ve
     * güncellenmiş durumu yazar.
     *
     * **Bağlantı kapısı burada:** token yoksa istek atılmaz. `Heartbeat`in kendi kapıları
     * (yerel ortam §9.3, vade §9.1, outbox §9.1) aynen geçerlidir — **kopyalanmaz**;
     * yerel ortam kapısının tek kaynağı `Heartbeat::sendingState()`tir.
     *
     * @param int|null $now
     * @return array<string, mixed> `Heartbeat::tick()`in sonucu (`not_connected` ise özet)
     */
    public function poll($now = null)
    {
        if (! $this->credentials->isConnected()) {
            return $this->skip('not_connected');
        }

        $result = $this->heartbeat->tick($this->state->load(), $now);

        // `last_sent_at` ve `last_collected` **paylaşılır**: komut çekme turu da bir kalp
        // atışıdır. Yazılmazsa iki görev birbirini görmez ve her tur iki istek atardı.
        $this->state->save($result['state']);

        return $result;
    }

    /**
     * @param string $reason
     * @return array<string, mixed>
     */
    private function skip($reason)
    {
        return array(
            'state' => $this->state->load(),
            'requests' => 0,
            'sent' => 0,
            'queued' => 0,
            'skipped' => true,
            'reason' => (string) $reason,
            'stalled' => false,
        );
    }

    /**
     * Başarılı bir heartbeat yanıtındaki komutları yürütür ([`03`] §3.2).
     *
     * @param Response $response
     * @return list<array<string, mixed>> Komut başına sonuç özeti
     */
    public function handle(Response $response)
    {
        return $this->dispatch($this->commandsFrom($response));
    }

    /**
     * Zarf listesini yürütür ve her sonucu panele bildirir.
     *
     * @param array<mixed> $commands
     * @param int|null     $now
     * @return list<array<string, mixed>>
     */
    public function dispatch(array $commands, $now = null)
    {
        $results = array();

        foreach ($commands as $command) {
            if (! $this->isEnvelope($command)) {
                // Bozuk zarf **yürütme yoluna girmez**: kimliksiz bir sonuç bildirilemez ve
                // tipsiz bir zarf `CommandRunner`da tanımsız anahtar hatası üretirdi.
                continue;
            }

            $results[] = $this->execute($command, $now);
        }

        return $results;
    }

    /**
     * `data.commands` listesini **nesne koruyarak** çözer.
     *
     * İki tuzak burada kapanır:
     *
     *   1. **`params` bir nesnedir** (§8.1): düz dizi çözümlemesi (`json_decode(..., true)`)
     *      `{}`u `[]`a çevirir ve kanonik baytlar değişir → imza geçersiz olur.
     *   2. Panel `params`ı `encrypted:array` olarak saklar; **boş** bir nesne tel üzerinde
     *      `[]` olarak çıkar (`{}` değil) ama imza `{}` üzerinden üretilmiştir
     *      (`SignCommand::normalise` dizi `params`ı nesneye çevirir). Bu yüzden dizi gelen
     *      `params` yine nesneye çevrilir — panelin imzalama kuralının **aynısı**.
     *
     * @param Response $response
     * @return list<array<string, mixed>>
     */
    private function commandsFrom(Response $response)
    {
        $decoded = json_decode($response->body());

        if (! is_object($decoded) || ! isset($decoded->data) || ! is_object($decoded->data)) {
            return array();
        }

        if (! isset($decoded->data->commands) || ! is_array($decoded->data->commands)) {
            return array();
        }

        $commands = array();

        foreach ($decoded->data->commands as $command) {
            if (is_object($command)) {
                $command = get_object_vars($command);
            }

            if (! is_array($command)) {
                continue;
            }

            if (isset($command['params']) && is_array($command['params'])) {
                $command['params'] = (object) $command['params'];
            }

            $commands[] = $command;
        }

        return $commands;
    }

    /**
     * Tek bir zarfı yürütür ve sonucu bildirir.
     *
     * Sıra **kanoniktir** ([`03`] §8.2):
     *
     *   1. **Doğrulama** (imza → TTL → replay → beyaz liste → şema). Reddedilirse ack
     *      **gönderilmez**: `sent → rejected` ack'ten **önce**dir; aksi hâlde panel komutu
     *      `acked` görür ve reddin sebebi güvenlik olayı olmaktan çıkar.
     *   2. **Ack** (`POST /commands/{id}/ack`). Panel `409 command_already_terminal` dönerse
     *      komut **çalıştırılmaz** (§3.4). Ack'in **taşıma hatası** komutu düşürmez: komut
     *      doğrulanmıştır, iş kaybolmamalıdır.
     *   3. **Yürütme** ve sonuç (`POST /commands/{id}/result`).
     *
     * @param array<string, mixed> $command
     * @param int|null             $now
     * @return array<string, mixed>
     */
    private function execute(array $command, $now)
    {
        $id = (string) $command['id'];
        $type = (string) $command['type'];

        $rejection = $this->runner->verify($command, $this->secret(), $now);

        if ($rejection !== null) {
            return $this->report($id, $type, $rejection, $this->now(), $this->now());
        }

        $ack = $this->acknowledge($id);

        if ($ack['terminal']) {
            // Panel komutu bitmiş sayıyor: **çalıştırılmaz** ve sonuç **bildirilmez**
            // ([`03`] §3.4: "ajan bunu hata saymaz, komutu çalıştırmaz").
            return array(
                'id' => $id,
                'type' => $type,
                'status' => 'not_executed',
                'error_code' => 'command_already_terminal',
                'delivered' => $ack['delivered'],
            );
        }

        $startedAt = $this->now();

        try {
            $outcome = $this->runner->execute($command, $now, array(
                // Komutlar blok vadesini **bağlamdan** okur (`collect.snapshot` → C-05).
                'last_collected' => $this->state->load()['last_collected'],
            ));
        } catch (Throwable $exception) {
            // Sonuç **her** durumda bildirilir: sessiz düşen bir komut panelde sonsuza
            // kadar `sent` kalır ve kullanıcı "çalışıyor" sanır (§3.5.1).
            $outcome = array('status' => 'failed', 'result' => null, 'error_code' => 'internal_error');
        }

        return $this->report($id, $type, $outcome, $startedAt, $this->now());
    }

    /**
     * Onay isteği ([`03`] §3.4). Gövde `{"received_at": "<UTC ISO 8601>"}`.
     *
     * @param string $id
     * @return array{terminal: bool, delivered: bool}
     */
    private function acknowledge($id)
    {
        $response = $this->client->post(sprintf(self::ACK_PATH, rawurlencode($id)), array(
            'received_at' => gmdate('Y-m-d\TH:i:s\Z', (int) $this->now()),
        ));

        return array(
            // `409 command_already_terminal`: komut terminal durumda ([`03`] §3.4).
            'terminal' => $response->statusCode() === 409,
            'delivered' => $response->isSuccess(),
        );
    }

    /**
     * Sonucu panele bildirir.
     *
     * @param string               $id
     * @param string               $type
     * @param array<string, mixed> $outcome
     * @param float                $startedAt
     * @param float                $finishedAt
     * @return array<string, mixed>
     */
    private function report($id, $type, array $outcome, $startedAt, $finishedAt)
    {
        $body = $this->resultBody($outcome, $startedAt, $finishedAt);

        $response = $this->client->post(sprintf(self::RESULT_PATH, rawurlencode($id)), $body);

        return array(
            'id' => $id,
            'type' => $type,
            'status' => $body['status'],
            'error_code' => $body['error_code'],
            'delivered' => $response->isSuccess(),
        );
    }

    /**
     * Toparlanma sonucunu bildirir (spec §5.8, §7.1 kural 3).
     *
     * **Komut panelde terminal olabilir** (`failed timeout`): panel geç gelen sonucu
     * **yok sayar** ama ajanın elindeki bilgi kaybolmaz — bir sonraki tarama gerçek sürümü
     * zaten taşır. Bildirimi yine de yapmak bilinçlidir: "geri yükleme yapıldı" cümlesi
     * denetim izinde görünmelidir; sessiz kalmak, toparlanmayı görünmez kılardı.
     *
     * @param array<string, mixed> $pending
     * @return bool Gönderim başarılı mı
     */
    public function reportRecovery(array $pending)
    {
        $id = isset($pending['command_id']) ? (string) $pending['command_id'] : '';

        if ($id === '') {
            return false;
        }

        $now = $this->now();

        $body = array(
            'status' => isset($pending['status']) ? (string) $pending['status'] : 'failed',
            'started_at' => gmdate('Y-m-d\TH:i:s\Z', (int) $now),
            'finished_at' => gmdate('Y-m-d\TH:i:s\Z', (int) $now),
            'duration_ms' => 0,
            'result' => isset($pending['result']) && is_array($pending['result']) ? $pending['result'] : array(),
            'error_code' => isset($pending['error_code']) ? (string) $pending['error_code'] : 'io_error',
        );

        $response = $this->client->post(sprintf(self::RESULT_PATH, rawurlencode($id)), $body);

        return $response->isSuccess();
    }

    /**
     * `POST /commands/{publicId}/result` gövdesi ([`03`] §3.5).
     *
     * **`error_code` `succeeded` dışında zorunludur** (panel `422` döner): "neden başarısız"
     * sorusunu yanıtsız bırakmak, eksik veriyi saklamak olurdu ([`04`] §7). Elimizdeki kod
     * yoksa `internal_error` yazılır — **uydurma bir başarı yazılmaz**.
     *
     * @param array<string, mixed> $outcome
     * @param float                $startedAt
     * @param float                $finishedAt
     * @return array<string, mixed>
     */
    private function resultBody(array $outcome, $startedAt, $finishedAt)
    {
        $status = isset($outcome['status']) && in_array($outcome['status'], self::STATUSES, true)
            ? (string) $outcome['status']
            : 'failed';

        $errorCode = isset($outcome['error_code']) && is_string($outcome['error_code']) && $outcome['error_code'] !== ''
            ? $outcome['error_code']
            : null;

        if ($status !== 'succeeded' && $errorCode === null) {
            $status = 'failed';
            $errorCode = 'internal_error';
        }

        return array(
            'status' => $status,
            'started_at' => gmdate('Y-m-d\TH:i:s\Z', (int) $startedAt),
            'finished_at' => gmdate('Y-m-d\TH:i:s\Z', (int) $finishedAt),
            'duration_ms' => (int) max(0, round(($finishedAt - $startedAt) * 1000)),
            'result' => isset($outcome['result']) && is_array($outcome['result']) ? $outcome['result'] : array(),
            'error_code' => $errorCode,
        );
    }

    /**
     * Komut imzasının anahtarı: token'ın **sır parçası** ([`03`] §2.1/§7.2).
     *
     * Panel `IssueCommand` → `SignCommand::sign(..., $site->token_secret)`; yani
     * `rmt_{live|test}.{16}.{48}` biçimindeki token'ın **48 karakterlik** parçası. Bütün
     * token'ı anahtar sanmak her komutu `signature_mismatch` yapardı.
     *
     * Token kanonik biçimde değilse (eski kayıt) `null` döner ve `CommandRunner` imzayı
     * **reddeder** — yanlış anahtarla "doğrulandı" demek, sessiz bir güvenlik açığı olurdu.
     *
     * @return string|null
     */
    private function secret()
    {
        $token = $this->credentials->token();

        return SiteToken::secret($token === null ? '' : $token);
    }

    /**
     * @param mixed $command
     * @return bool
     */
    private function isEnvelope($command)
    {
        if (! is_array($command)) {
            return false;
        }

        return isset($command['id'], $command['type'])
            && is_string($command['id'])
            && is_string($command['type'])
            && $command['id'] !== ''
            && $command['type'] !== '';
    }

    /**
     * @return float
     */
    private function now()
    {
        if (is_callable($this->clock)) {
            return (float) call_user_func($this->clock);
        }

        return microtime(true);
    }
}

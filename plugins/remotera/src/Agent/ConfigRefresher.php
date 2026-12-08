<?php
declare(strict_types=1);
namespace Remotera\Agent\Agent;

use Remotera\Agent\Agent\Http\Client;
use Remotera\Agent\Agent\Http\Request;
use Remotera\Agent\Agent\Support\Environment;

/**
 * `GET /config` tazeleyicisi ([`03`](../../../docs/architecture/03-agent-protocol.md) §3.6).
 *
 * Panel yapılandırmayı `connect` yanıtında bir kez verir; aralıklar **sonradan** değişirse
 * ajan bunu ancak sorarak öğrenir. İki tetik vardır:
 *
 *   1. **24 saat** geçtiyse (`AgentConfig::REFRESH_INTERVAL_SECONDS`),
 *   2. `429` alındıysa — panelin hız sınırı, yapılandırmanın değiştiğinin işareti olabilir
 *      ([`03`] §3.6). İşaret `AgentConfig::requestRefresh()` ile **kalıcıdır**: tazeleme
 *      başarılı olana kadar bir sonraki turda yeniden denenir.
 *
 * **Başarısızlık eski yapılandırmayı bozmaz:** yanıt gelmezse/bozuksa kayıtlı `config`
 * **korunur** (aksi hâlde ajan bir ağ hatası yüzünden tüm aralıklarını yedeklere düşürürdü).
 * Yerel ortamda **hiç istek atılmaz** ([`03`] §9.3).
 *
 * **PHP 7.4:** tip bildirimleri, `array()`; PHP 8 sözdizimi kullanılmaz.
 */
final class ConfigRefresher
{
    const PATH = '/api/v1/agent/config';

    /** @var Client */
    private $client;

    /** @var AgentConfig */
    private $config;

    /** @var Environment */
    private $environment;

    /** @var callable|null `function (): int` — test için enjekte edilir. */
    private $clock;

    /**
     * @param Client       $client
     * @param AgentConfig  $config
     * @param Environment  $environment
     * @param callable|null $clock
     */
    public function __construct(Client $client, AgentConfig $config, Environment $environment, $clock = null)
    {
        $this->client = $client;
        $this->config = $config;
        $this->environment = $environment;
        $this->clock = $clock;
    }

    /**
     * Gerekliyse yapılandırmayı tazeler.
     *
     * @param int|null $now
     * @return array{refreshed: bool, reason: string}
     */
    public function maybeRefresh($now = null)
    {
        $now = $now === null ? $this->now() : (int) $now;

        if ($this->environment->isLocal()) {
            return array('refreshed' => false, 'reason' => 'local_environment');
        }

        if (! $this->config->isRefreshDue($now)) {
            return array('refreshed' => false, 'reason' => 'not_due');
        }

        // **Tazeleme kalp atışını asla düşürmez.** Taşıma katmanı bu kuralı çiğnerse
        // (canlı bulgu: `GET` gövdesi `TypeError` üretti) istisna burada durur; çağıran
        // `Plugin::runHeartbeat` yalnız "tazelenemedi" görür, nabız **yine gider**.
        try {
            $response = $this->client->send(new Request('GET', self::PATH));
        } catch (\Throwable $exception) {
            return array('refreshed' => false, 'reason' => 'transport_error');
        }

        if (! $response->isSuccess()) {
            // İşaret **kalır**: 429 ya da ağ hatası bir sonraki turda yeniden denenir.
            return array(
                'refreshed' => false,
                'reason' => $response->statusCode() === 429 ? 'rate_limited' : 'request_failed',
            );
        }

        $body = $response->json();
        $payload = isset($body['data']) && is_array($body['data']) ? $body['data'] : $body;

        if ($payload === array()) {
            // Boş gövde yapılandırmayı **silmez**: eksik veri "varsayılana dön" demek değildir.
            return array('refreshed' => false, 'reason' => 'empty_config');
        }

        $this->config->store($payload, $now);

        return array('refreshed' => true, 'reason' => 'ok');
    }

    /**
     * `429` işareti — bir sonraki turda `/config` sorulur ([`03`] §3.6).
     *
     * @return void
     */
    public function noteRateLimited()
    {
        $this->config->requestRefresh();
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

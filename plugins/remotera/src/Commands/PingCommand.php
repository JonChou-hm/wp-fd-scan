<?php
declare(strict_types=1);
namespace Remotera\Agent\Commands;

use Remotera\Agent\Agent\ExecutionLog;

/**
 * `agent.ping` — komut kanalının uçtan uca çalıştığını doğrular ([`03`] §8.1).
 *
 * **Neden gerekli:** panel bir komut gönderip sonucunu göremiyorsa sorun hangi tarafta?
 * Ping, imza + TTL + beyaz liste + şema + yürütme + sonuç gönderiminin **tamamını** tek
 * turda sınar; `execution_log_count` yerel tekrar korumasının da çalıştığını gösterir.
 *
 * Parametresizdir (`{}`): ping'e parametre eklemek, onu "her şeyi çalıştır" komutuna
 * yaklaştırırdı.
 */
final class PingCommand implements CommandInterface
{
    /** @var ExecutionLog */
    private $log;

    /**
     * @param ExecutionLog|null $log
     */
    public function __construct(ExecutionLog $log = null)
    {
        $this->log = $log === null ? new ExecutionLog() : $log;
    }

    public function type()
    {
        return 'agent.ping';
    }

    public function schema()
    {
        // Şema **boş**: bilinmeyen bir parametre `invalid_params` verir.
        return array();
    }

    public function execute(array $params, array $context)
    {
        return array(
            'pong' => true,
            'agent_version' => defined('REMOTERA_WP_VERSION') ? REMOTERA_WP_VERSION : '1.0.0',
            'protocol_version' => 1,
            'execution_log_count' => $this->log->count(),
            'php_version' => PHP_VERSION,
        );
    }
}

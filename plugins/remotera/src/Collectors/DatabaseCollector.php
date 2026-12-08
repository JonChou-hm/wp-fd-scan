<?php
declare(strict_types=1);
namespace Remotera\Agent\Collectors;

use Remotera\Agent\Agent\AgentConfig;
use Remotera\Agent\Agent\Support\DatabaseProbe;
use Remotera\Agent\Agent\Support\WpDatabaseProbe;

/**
 * `database` bloğu — **yalnız şema istatistikleri** ([`03`] §6.2; [`04`] §8).
 *
 * Satır verisi okunmaz: sorgular `WpDatabaseProbe` içinde beyaz listededir ve
 * `DatabaseCollectorTest` bu listeyi denetler (`SELECT *` yok, `users`/`usermeta` yok).
 * Toplayıcının kendisi tek bir SQL **yazmaz** — yazsaydı denetim tek noktadan yapılamazdı.
 */
final class DatabaseCollector extends AbstractCollector
{
    /**
     * @var DatabaseProbe
     */
    private $probe;

    /** @var AgentConfig|null Aralıkların kaynağı ([`03`] §3.1). */
    private $config;

    /**
     * @param DatabaseProbe|null $probe
     */
    public function __construct(DatabaseProbe $probe = null, AgentConfig $config = null)
    {
        $this->probe = $probe === null ? new WpDatabaseProbe() : $probe;
        $this->config = $config;
    }

    public function key()
    {
        return 'database';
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
        $configured = $this->config === null ? null : $this->config->intervalFor('database');

        return $configured === null ? AgentConfig::fallbackIntervalFor('database') : $configured;
    }

    public function collect()
    {
        return $this->buildEnvelope(array(
            'db_size_bytes' => $this->probe->sizeBytes(),
            'table_count' => $this->probe->tableCount(),
            'autoload_bytes' => $this->probe->autoloadBytes(),
            'autoload_count' => $this->probe->autoloadCount(),
            'revisions_count' => $this->probe->revisionsCount(),
            'expired_transients_count' => $this->probe->expiredTransientsCount(),
            'largest_table' => $this->probe->largestTable(),
        ));
    }
}

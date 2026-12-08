<?php

namespace Builderius\Swoop\Bundle\MigrationBundle\Hook;

use Builderius\Swoop\Bundle\HookBundle\Model\AbstractHook;
use Builderius\Swoop\Bundle\MigrationBundle\Executor\MigrationsExecutor;
use Builderius\Swoop\Bundle\MigrationBundle\Loader\MigrationsLoader;
class MigrationsExecutionHook extends AbstractHook
{
    const TRANSIENT = 'swoop_migrations_running';
    /**
     * @var MigrationsLoader
     */
    private $migrationsLoader;
    /**
     * @var MigrationsExecutor
     */
    private $migrationsExecutor;
    /**
     * @param MigrationsLoader $migrationsLoader
     * @return MigrationsExecutionHook
     */
    public function setLoader(MigrationsLoader $migrationsLoader)
    {
        $this->migrationsLoader = $migrationsLoader;
        return $this;
    }
    /**
     * @param MigrationsExecutor $migrationsExecutor
     * @return MigrationsExecutionHook
     */
    public function setExecutor(MigrationsExecutor $migrationsExecutor)
    {
        $this->migrationsExecutor = $migrationsExecutor;
        return $this;
    }
    /**
     * @inheritDoc
     */
    public function getType(): string
    {
        return self::ACTION_TYPE;
    }
    /**
     * @inheritDoc
     */
    public function getFunction(...$args)
    {
        if (\false === get_transient(self::TRANSIENT)) {
            $migrations = $this->migrationsLoader->getMigrations();
            if (!empty($migrations)) {
                set_transient(self::TRANSIENT, \true, 60 * 3);
                $this->migrationsExecutor->executeUp($migrations);
                delete_transient(self::TRANSIENT);
            } else {
                $this->migrationsExecutor->recordLoadedVersions();
            }
        }
    }
}

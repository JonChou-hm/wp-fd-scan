<?php

namespace Builderius\Swoop\Bundle\MigrationBundle\Executor;

use Builderius\Swoop\Bundle\KernelBundle\Provider\PluginsVersionsProvider;
use Builderius\Swoop\Bundle\MigrationBundle\Migration\Migration;
use Builderius\Swoop\Bundle\MigrationBundle\Migration\MigrationState;
class MigrationsExecutor
{
    /**
     * @var array
     */
    protected $plugins;
    /**
     * @param array $plugins plugin files that own bundles (kernel.plugins)
     * @param array $packages package names that own bundles (kernel.packages)
     */
    public function __construct(array $plugins, array $packages = [])
    {
        $this->plugins = array_values(array_unique(array_merge($packages, $plugins)));
    }
    /**
     * @var PluginsVersionsProvider|null
     */
    protected $pluginsVersionsProvider;
    /**
     * The loaded version is recorded for every name the "latest migrations are loaded"
     * condition checks, and that condition reads this same provider. Reading versions
     * from plugin headers instead would fail for a package, which has no header.
     *
     * @param PluginsVersionsProvider $provider
     */
    public function setPluginsVersionsProvider(PluginsVersionsProvider $provider)
    {
        $this->pluginsVersionsProvider = $provider;
    }
    /**
     * Executes UP method for the given migrations
     *
     * @param MigrationState[] $migrations
     *
     * @throws \Exception if at lease one migration failed
     */
    public function executeUp(array $migrations)
    {
        global $wpdb;
        $failedMigrations = \false;
        $wpdb->query("START TRANSACTION");
        foreach ($migrations as $item) {
            $migration = $item->getMigration();
            if (!empty($failedMigrations)) {
                error_log(sprintf('> %s - skipped', get_class($migration)));
                continue;
            }
            if ($this->executeUpMigration($migration)) {
                $item->setSuccessful();
            } else {
                $item->setFailed();
                $failedMigrations[] = get_class($migration);
            }
        }
        if (!empty($failedMigrations)) {
            $wpdb->query("ROLLBACK");
            throw new \Exception(sprintf('Failed migrations: %s.', implode(', ', $failedMigrations)));
        } else {
            $wpdb->query("COMMIT");
            $this->recordLoadedVersions();
        }
    }
    /**
     * Marks the current versions as migrated. Called after a successful run, and also when
     * there was nothing to run: a package without migrations of its own — PRO, Studio —
     * would otherwise never get its option written, and the "latest migrations are loaded"
     * condition would stay false, loading every migration on every request.
     */
    public function recordLoadedVersions()
    {
        if ($this->pluginsVersionsProvider) {
            foreach ($this->pluginsVersionsProvider->getPluginsVersions() as $plugin => $version) {
                update_option(sprintf('%s_loaded_migrations_version', explode('/', $plugin)[0]), $version);
            }
        } else {
            foreach ($this->plugins as $plugin) {
                $data = get_plugin_data(sprintf('%s/%s', WP_PLUGIN_DIR, $plugin));
                update_option(sprintf('%s_loaded_migrations_version', explode('/', $plugin)[0]), $data['Version']);
            }
        }
    }
    /**
     * @param Migration $migration
     *
     * @return bool
     */
    public function executeUpMigration(Migration $migration)
    {
        global $wpdb;
        $result = \true;
        try {
            $migration->up($wpdb);
        } catch (\Exception $ex) {
            $result = \false;
            error_log(sprintf('  ERROR: %s', $ex->getMessage()));
        }
        return $result;
    }
    /**
     * @param Migration[] $migrations
     * @return string[]
     *      key   = bundle name
     *      value = version
     */
    protected function getLatestSuccessMigrationVersions(array $migrations)
    {
        $result = [];
        foreach ($migrations as $migration) {
            if (!$migration->isSuccessful() || !$migration->getVersion()) {
                continue;
            }
            if (isset($result[$migration->getBundleName()])) {
                if (version_compare($result[$migration->getBundleName()], $migration->getVersion()) === -1) {
                    $result[$migration->getBundleName()] = $migration->getVersion();
                }
            } else {
                $result[$migration->getBundleName()] = $migration->getVersion();
            }
        }
        return $result;
    }
}

<?php

namespace Builderius\Swoop\Bundle\KernelBundle\Provider;

class PluginsVersionsProvider
{
    private array $pluginsVersions = [];
    /**
     * @param array $plugins plugin files, or package names for a plugin assembled from packages
     * @param array $knownVersions versions the kernel already holds (packages and the plugin
     *                             file), used instead of reading a plugin header. A package
     *                             has no header of its own to read.
     */
    public function __construct(private array $plugins, private array $knownVersions = [])
    {
    }
    public function getPluginsVersions(): array
    {
        if (empty($this->pluginsVersions)) {
            if (!function_exists('get_plugin_data')) {
                require_once sprintf('%1$swp-admin%2$sincludes%2$splugin.php', ABSPATH, \DIRECTORY_SEPARATOR);
            }
            foreach (array_unique(array_merge($this->plugins, array_keys($this->knownVersions))) as $plugin) {
                $version = $this->knownVersions[$plugin] ?? get_plugin_data(sprintf('%s%s%s', WP_PLUGIN_DIR, \DIRECTORY_SEPARATOR, $plugin), \false, \false)['Version'];
                $this->pluginsVersions[$plugin] = $version;
                $this->pluginsVersions[explode('/', $plugin)[0]] = $version;
            }
        }
        return $this->pluginsVersions;
    }
    public function getPluginVersion(string $plugin): ?string
    {
        $pluginsVersions = $this->getPluginsVersions();
        if (isset($pluginsVersions[$plugin])) {
            return $pluginsVersions[$plugin];
        }
        return null;
    }
}

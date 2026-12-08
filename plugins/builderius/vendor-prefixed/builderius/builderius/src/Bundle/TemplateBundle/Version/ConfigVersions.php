<?php

namespace Builderius\Bundle\TemplateBundle\Version;

use Builderius\Swoop\Bundle\KernelBundle\Provider\PluginsVersionsProvider;

/**
 * The `version` map saved into entity configs, and the check whether a saved map can run
 * on this site.
 *
 * A save records every bundle owner present at that moment, with its version: each
 * package under its own name whichever plugin ships it (all of them at the version in the
 * plugin's main file), plus each extension plugin that joined through
 * `builderius_add_root_dir`, at its own version. The package names are the keys the
 * separate free and PRO plugins wrote, which is what keeps configs saved by them valid.
 *
 * Owners declared neutral (ConfigNeutralPackage, each package declaring its own) are
 * recorded like any other, and also listed under OPTIONAL_KEY: a stored map does not
 * require them. The list travels inside the map, so a site without such a package still
 * knows it does not matter — nothing else has to name it.
 */
class ConfigVersions
{
    /**
     * The key in a `version` map that lists the owners the map does not require.
     */
    public const OPTIONAL_KEY = '_optional';

    /**
     * @var string[]
     */
    private array $neutral = [];

    /**
     * @var string[]|null the owners a map records; null for a plugin that is not assembled from packages
     */
    private ?array $owners = null;

    /**
     * @param iterable<ConfigNeutralPackage> $neutralPackages
     * @param string[] $packages kernel.packages
     * @param string[] $plugins  kernel.plugins: extension plugin files
     */
    public function __construct(
        private PluginsVersionsProvider $pluginsVersionsProvider,
        iterable $neutralPackages = [],
        array $packages = [],
        array $plugins = []
    ) {
        // The provider also lists the running plugin under its folder name. That is not an
        // owner of anything: a plugin's folder need not name a package, and a map carrying it
        // would stop applying on every other plugin.
        if (!empty($packages)) {
            $this->owners = $packages;
            foreach ($plugins as $plugin) {
                $this->owners[] = explode('/', $plugin)[0];
            }
        }
        foreach ($neutralPackages as $package) {
            $this->neutral[] = $package->getName();
        }
    }

    /**
     * What a config saved now records.
     *
     * @return array<string, string>
     */
    public function current(): array
    {
        $versions = [];
        foreach ($this->pluginsVersionsProvider->getPluginsVersions() as $name => $version) {
            if (!str_contains($name, '.php') && ($this->owners === null || in_array($name, $this->owners, true))) {
                $versions[$name] = $version;
            }
        }
        $optional = array_values(array_intersect($this->neutral, array_keys($versions)));
        if (!empty($optional)) {
            $versions[self::OPTIONAL_KEY] = $optional;
        }

        return $versions;
    }

    /**
     * Whether a config saved with `$stored` can run here: every owner it names is present,
     * at the saved version or later — or, with `$exact`, at exactly the saved version.
     * Neutral owners in `$stored` are not required. A config without a map runs anywhere.
     */
    public function isSatisfied(?array $stored, bool $exact = false): bool
    {
        if (empty($stored)) {
            return true;
        }
        $current = $this->current();
        $optional = array_merge($this->neutral, (array) ($stored[self::OPTIONAL_KEY] ?? []));
        unset($stored[self::OPTIONAL_KEY]);
        foreach ($stored as $name => $version) {
            if (in_array($name, $optional, true)) {
                continue;
            }
            if (!isset($current[$name])) {
                return false;
            }
            if ($exact ? $current[$name] !== $version : version_compare($current[$name], (string) $version) === -1) {
                return false;
            }
        }

        return true;
    }
}

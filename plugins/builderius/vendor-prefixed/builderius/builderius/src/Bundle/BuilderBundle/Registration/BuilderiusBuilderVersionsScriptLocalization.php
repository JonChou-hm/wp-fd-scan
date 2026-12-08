<?php

namespace Builderius\Bundle\BuilderBundle\Registration;

use Builderius\Swoop\Bundle\KernelBundle\Provider\PluginsVersionsProvider;

class BuilderiusBuilderVersionsScriptLocalization extends AbstractBuilderiusBuilderScriptLocalization
{
    const PROPERTY_NAME = 'versions';

    public function __construct(private PluginsVersionsProvider $pluginsVersionsProvider)
    {
    }

    /**
     * @inheritDoc
     */
    public function getPropertyData()
    {
        $versions = [];
        foreach ($this->pluginsVersionsProvider->getPluginsVersions() as $plugin => $version) {
            if (!str_contains($plugin, '.php')) {
                $versions[$plugin] = $version;
            }
        }

        return $versions;
    }
}

<?php

namespace Builderius\Bundle\TemplateBundle\Converter\Version;

use Builderius\Bundle\TemplateBundle\Version\ConfigVersions;
use Builderius\Swoop\Bundle\KernelBundle\Provider\PluginNameForClassProvider;
use Builderius\Swoop\Bundle\KernelBundle\Provider\PluginsVersionsProvider;

class CompositeBuilderiusTemplateConfigVersionConverter implements BuilderiusTemplateConfigVersionConverterInterface
{
    /**
     * @var BuilderiusTemplateConfigVersionConverterInterface[]
     */
    private array $converters = [];

    public function __construct(
        private PluginsVersionsProvider $pluginsVersionsProvider,
        private PluginNameForClassProvider $pluginNameForClassProvider
    ) {
    }

    public function addConverter(BuilderiusTemplateConfigVersionConverterInterface $converter): static
    {
        $this->converters[] = $converter;

        return $this;
    }

    /**
     * @return BuilderiusTemplateConfigVersionConverterInterface[]
     */
    public function getConverters(?string $plugin = null, ?string $version = null): array
    {
        if ($plugin && $version) {
            $filtered = $this->filterConverters([$plugin => $version]);
        } else {
            $filtered = $this->filterConverters();
        }
        if ($plugin && isset($filtered[$plugin])) {
            $filtered = $filtered[$plugin];
        }
        if ($version && isset($filtered[$version])) {
            $filtered = $filtered[$version];
        }

        return $filtered;
    }

    public function getVersion(): ?string
    {
        return null;
    }

    public function convert(array $config, ?string $ownerPostType = null): array
    {
        $versions = $config['version'] ?? [];
        $filteredConverters = $this->filterConverters($versions);
        if (empty($filteredConverters)) {
            return $config;
        }
        $newVersions = [];
        foreach ($filteredConverters as $plugin => $pluginConverters) {
            foreach ($pluginConverters as $version => $versionConverters) {
                /** @var BuilderiusTemplateConfigVersionConverterInterface $versionConverter */
                foreach ($versionConverters as $versionConverter) {
                    $config = $versionConverter->convert($config, $ownerPostType = null);
                }
                $newVersions[$plugin] = $version;
            }
        }
        if (isset($config['version'])) {
            foreach ($newVersions as $plugin => $newVersion) {
                $config['version'][$plugin] = $newVersion;
            }
        }
        else {
            $config['version'] = $newVersions;
        }
        foreach ($config['version'] as $plugin => $version) {
            if ($plugin === ConfigVersions::OPTIONAL_KEY) {
                continue;
            }
            $config['version'][$plugin] = $this->pluginsVersionsProvider->getPluginVersion($plugin);
        }

        return $config;
    }

    private function filterConverters(array $versions = []): array
    {
        $filtered = [];
        foreach ($this->converters as $converter) {
            $converterPlugin = $this->pluginNameForClassProvider->getPluginName(get_class($converter), false);
            if (empty($versions) || (isset($versions[$converterPlugin]) &&
                    version_compare($converter->getVersion(), $versions[$converterPlugin]) >= 0))
            {
                $filtered[$converterPlugin][$converter->getVersion()][] = $converter;
            }
        }
        if (!empty($filtered)) {
            foreach ($filtered as &$filteredByPlugin) {
                uksort($filteredByPlugin, function ($a, $b) {
                    return version_compare($a, $b);
                });
                foreach ($filteredByPlugin as &$versionConverters) {
                    if (count($versionConverters) > 1) {
                        usort(
                            $versionConverters,
                            function (
                                BuilderiusTemplateConfigVersionConverterInterface $a,
                                BuilderiusTemplateConfigVersionConverterInterface $b
                            ) {
                                $aOrder = 0;
                                if ($a instanceof BuilderiusTemplateConfigVersionOrderedConverterInterface) {
                                    $aOrder = $a->getOrder();
                                }
                                $bOrder = 0;
                                if ($b instanceof BuilderiusTemplateConfigVersionOrderedConverterInterface) {
                                    $bOrder = $b->getOrder();
                                }
                                if ($aOrder === $bOrder) {
                                    return 0;
                                } elseif ($aOrder < $bOrder) {
                                    return -1;
                                } else {
                                    return 1;
                                }
                            }
                        );
                    }
                }
            }
        }

        return $filtered;
    }
}
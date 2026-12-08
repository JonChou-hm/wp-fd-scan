<?php

namespace Builderius\Bundle\ModuleBundle\Provider;

use Builderius\Bundle\ModuleBundle\Model\BuilderiusModuleInterface;
use Builderius\Bundle\TemplateBundle\Cache\BuilderiusRuntimeObjectCache;

class CompositeBuilderiusCompositeModulesProvider implements BuilderiusModulesProviderInterface
{
    /**
     * @var BuilderiusModulesProviderInterface[]
     */
    private array $providers = [];

    private array $modules = [];

    public function __construct(private BuilderiusRuntimeObjectCache $cache)
    {
    }

    public function addProvider(BuilderiusModulesProviderInterface $provider): static
    {
        $this->providers[] = $provider;

        return $this;
    }

    /**
     * @inheritdoc
     */
    public function getModules(string $technology, bool $withSettings = true, array $configVersions = []): array
    {
        $modules = $this->cache->get(
            sprintf(
                'builderius_%s_composite_modules_%s_%s',
                $technology,
                $withSettings,
                json_encode($configVersions)
            )
        );
        if (false === $modules) {
            if (empty($this->modules) || !isset($this->modules[$technology])) {
                foreach ($this->providers as $provider) {
                    if (!isset($this->modules[$technology])) {
                        $this->modules[$technology] = $provider->getModules($technology, $withSettings, $configVersions);
                    } else {
                        $this->modules[$technology] =
                            array_merge(
                                $this->modules[$technology],
                                $provider->getModules($technology, $withSettings, $configVersions)
                            );
                    }
                }
            }
            $modules = $this->modules[$technology];
            $this->cache->set(sprintf(
                'builderius_%s_composite_modules_%s_%s',
                $technology,
                $withSettings,
                json_encode($configVersions)
            ), $modules);
        }
        
        return $modules;
    }

    public function getModule(
        string $name,
        string $technology,
        bool $withSettings = true,
        array $configVersions = []
    ): ?BuilderiusModuleInterface
    {
        if ($this->hasModule($name, $technology, $withSettings, $configVersions)) {
            return $this->getModules($technology, $withSettings, $configVersions)[$name];
        }

        return null;
    }

    public function hasModule(
        string $name,
        string $technology,
        bool $withSettings = true,
        array $configVersions = []
    ): bool
    {
        if (array_key_exists($name, $this->getModules($technology, $withSettings, $configVersions))) {
            return true;
        }

        return false;
    }
}

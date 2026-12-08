<?php

namespace Builderius\Bundle\ModuleBundle\Provider;

use Builderius\Bundle\ModuleBundle\Model\BuilderiusCompositeModuleInterface;
use Builderius\Bundle\ModuleBundle\Model\BuilderiusModuleInterface;
use Builderius\Bundle\TemplateBundle\Cache\BuilderiusRuntimeObjectCache;

class BuilderiusCompositeRegularModulesProvider implements BuilderiusModulesProviderInterface
{
    private array $modulesByTechs = [];

    public function __construct(
        private BuilderiusRuntimeObjectCache $cache
    ) {
    }

    public function addModule(BuilderiusCompositeModuleInterface $module): static
    {
        $this->preprocessModule($module);

        return $this;
    }

    private function preprocessModule(BuilderiusCompositeModuleInterface $module): void
    {
        foreach ($module->getTechnologies() as $technology) {
            if (!isset($this->modulesByTechs[$technology])) {
                $this->modulesByTechs[$technology] = [];
            }
            if (!in_array($module, $this->modulesByTechs[$technology])) {
                $this->modulesByTechs[$technology][$module->getName()] = $module;
            }
        }
    }

    /**
     * @inheritDoc
     */
    public function getModules(string $technology, bool $withSettings = true, array $configVersions = []): array
    {
        $cacheKey = sprintf(
            'builderius_%s_regular_composite_modules_%s_%s',
            $technology,
            $withSettings,
            json_encode($configVersions)
        );
        $modules = $this->cache->get($cacheKey);
        if (false === $modules) {
            if ($technology === 'all') {
                $technology = 'html';
            }
            if (!isset($this->modulesByTechs[$technology])) {
                return [];
            }

            $modules = $this->modulesByTechs[$technology];
            $this->cache->set($cacheKey, $modules);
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
        return array_key_exists($name, $this->getModules($technology, $withSettings, $configVersions));
    }
}

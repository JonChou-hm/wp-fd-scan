<?php

namespace Builderius\Bundle\ModuleBundle\Provider;

use Builderius\Bundle\ModuleBundle\Model\BuilderiusModuleInterface;

interface BuilderiusModulesProviderInterface
{
    /**
     * @return BuilderiusModuleInterface[]
     */
    public function getModules(
        string $technology,
        bool $withSettings = true,
        array $configVersions = []
    ): array;

    public function getModule(
        string $name,
        string $technology,
        bool $withSettings = true,
        array $configVersions = []
    ): ?BuilderiusModuleInterface;

    public function hasModule(
        string $name,
        string $technology,
        bool $withSettings = true,
        array $configVersions = []
    ): bool;
}

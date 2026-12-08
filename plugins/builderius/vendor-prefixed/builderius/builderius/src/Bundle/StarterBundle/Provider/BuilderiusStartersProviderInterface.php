<?php

namespace Builderius\Bundle\StarterBundle\Provider;

use Builderius\Bundle\StarterBundle\Model\BuilderiusStarterInterface;

interface BuilderiusStartersProviderInterface
{
    /**
     * @return BuilderiusStarterInterface[]
     */
    public function getStarters(): array;

    public function getStarter(string $name): ?BuilderiusStarterInterface;

    public function hasStarter(string $name): bool;
}

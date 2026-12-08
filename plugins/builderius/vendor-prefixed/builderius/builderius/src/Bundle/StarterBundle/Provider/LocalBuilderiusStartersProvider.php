<?php

namespace Builderius\Bundle\StarterBundle\Provider;

use Builderius\Bundle\StarterBundle\Model\BuilderiusStarterInterface;

class LocalBuilderiusStartersProvider implements BuilderiusStartersProviderInterface
{
    /**
     * @var BuilderiusStarterInterface[]
     */
    private array $starters = [];

    public function __construct(iterable $starters)
    {
        foreach ($starters as $starter) {
            $this->starters[$starter->getName()] = $starter;
        }
    }

    /**
     * @inheritDoc
     */
    public function getStarters(): array
    {
        return $this->starters;
    }

    public function getStarter(string $name): ?BuilderiusStarterInterface
    {
        return $this->starters[$name] ?? null;
    }

    public function hasStarter(string $name): bool
    {
        return isset($this->starters[$name]);
    }
}
<?php

namespace Builderius\Bundle\StarterBundle\Provider;

use Builderius\Bundle\StarterBundle\Model\BuilderiusStarterInterface;

class CompositeBuilderiusStartersProvider implements BuilderiusStartersProviderInterface
{
    /**
     * @var BuilderiusStarterInterface[]
     */
    private array $starters = [];

    /**
     * @param BuilderiusStartersProviderInterface[] $providers
     */
    public function __construct(private iterable $providers)
    {}

    /**
     * @inheritDoc
     */
    public function getStarters(): array
    {
        if(empty($this->starters)) {
            foreach ($this->providers as $provider) {
                foreach ($provider->getStarters() as $starter) {
                    $this->starters[$starter->getName()] = $starter;
                }
            }
        }

        return $this->starters;
    }

    public function getStarter(string $name): ?BuilderiusStarterInterface
    {
        $starters = $this->getStarters();

        return $starters[$name] ?? null;
    }

    public function hasStarter(string $name): bool
    {
        $starters = $this->getStarters();

        return isset($starters[$name]);
    }
}
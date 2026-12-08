<?php

namespace Builderius\Bundle\TemplateBundle\Converter\Version\v0_92_0\ResponsiveStrategy;

class BuilderiusResponsiveStrategiesProvider implements BuilderiusResponsiveStrategiesProviderInterface
{
    /**
     * @var BuilderiusResponsiveStrategyInterface[]
     */
    private array $responsiveStrategies = [];

    public function addResponsiveStrategy(BuilderiusResponsiveStrategyInterface $responsiveStrategy): static
    {
        $this->responsiveStrategies[$responsiveStrategy->getName()] = $responsiveStrategy;

        return $this;
    }

    public function getResponsiveStrategies(): array
    {
        return $this->responsiveStrategies;
    }

    public function getResponsiveStrategy(string $name): ?BuilderiusResponsiveStrategyInterface
    {
        if ($this->hasResponsiveStrategy($name)) {
            return $this->responsiveStrategies[$name];
        }
        
        return null;
    }

    public function hasResponsiveStrategy(string $name): bool
    {
        return isset($this->responsiveStrategies[$name]);
    }
}

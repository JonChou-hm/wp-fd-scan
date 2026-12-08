<?php

namespace Builderius\Bundle\TemplateBundle\Converter\Version\v0_92_0\ResponsiveStrategy;

interface BuilderiusResponsiveStrategiesProviderInterface
{
    /**
     * @return BuilderiusResponsiveStrategyInterface[]
     */
    public function getResponsiveStrategies(): array;

    public function getResponsiveStrategy(string $name): ?BuilderiusResponsiveStrategyInterface;

    public function hasResponsiveStrategy(string $name): bool;
}

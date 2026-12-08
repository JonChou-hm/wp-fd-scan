<?php

namespace Builderius\Bundle\TemplateBundle\Converter\Version\v0_92_0\ResponsiveStrategy;

interface BuilderiusResponsiveStrategyInterface
{
    public function getName(): string;

    public function sort(array $mediaQueries): array;
}
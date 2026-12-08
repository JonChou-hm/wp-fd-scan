<?php

namespace Builderius\Bundle\LayoutBundle\Provider;

use Builderius\Bundle\LayoutBundle\Model\BuilderiusLayoutInterface;

interface BuilderiusLayoutsProviderInterface
{
    /**
     * @return BuilderiusLayoutInterface[]
     */
    public function getLayouts(string $technology): array;

    public function getLayout(string $name, string $technology): ?BuilderiusLayoutInterface;

    public function hasLayout(string $name, string $technology): bool;
}

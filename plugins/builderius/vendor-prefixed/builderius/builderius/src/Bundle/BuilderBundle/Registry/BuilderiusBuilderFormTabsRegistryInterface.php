<?php

namespace Builderius\Bundle\BuilderBundle\Registry;

use Builderius\Bundle\BuilderBundle\Model\BuilderiusBuilderFormTabInterface;

interface BuilderiusBuilderFormTabsRegistryInterface
{
    /**
     * @return BuilderiusBuilderFormTabInterface[]
     */
    public function getTabs(): array;

    public function getTab(string $name): ?BuilderiusBuilderFormTabInterface;

    public function hasTab(string $name): bool;
}

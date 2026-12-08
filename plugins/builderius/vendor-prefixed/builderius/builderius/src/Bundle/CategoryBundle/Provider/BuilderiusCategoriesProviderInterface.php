<?php

namespace Builderius\Bundle\CategoryBundle\Provider;

use Builderius\Bundle\CategoryBundle\Model\BuilderiusCategoryInterface;

interface BuilderiusCategoriesProviderInterface
{
    /**
     * @return BuilderiusCategoryInterface[]
     */
    public function getCategories(?string $group = null): array;

    public function getCategory(string $group, string $name): ?BuilderiusCategoryInterface;

    public function hasCategory(string $group, string $name): bool;
}

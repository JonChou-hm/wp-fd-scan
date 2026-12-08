<?php

namespace Builderius\Bundle\CategoryBundle\Provider;

use Builderius\Bundle\CategoryBundle\Model\BuilderiusCategoryInterface;

class StandardBuilderiusCategoriesProvider implements BuilderiusCategoriesProviderInterface
{
    protected array $categoriesByGroups = [];

    public function addCategory(BuilderiusCategoryInterface $category): static
    {
        foreach ($category->getGroups() as $group) {
            $this->categoriesByGroups[$group][sanitize_text_field($category->getName())] = $category;
        }

        return $this;
    }

    /**
     * {@inheritdoc}
     */
    public function getCategories(?string $group = null): array
    {
        if ($group !== null) {
            return $this->categoriesByGroups[$group] ?? [];
        }

        return $this->categoriesByGroups;
    }

    public function getCategory(string $group, string $name): ?BuilderiusCategoryInterface
    {
        if ($this->hasCategory($group, $name)) {
            return $this->categoriesByGroups[$group][$name];
        }
        
        return null;
    }

    public function hasCategory(string $group, string $name): bool
    {
        if (isset($this->categoriesByGroups[$group][$name])) {
            return true;
        }

        return false;
    }
}

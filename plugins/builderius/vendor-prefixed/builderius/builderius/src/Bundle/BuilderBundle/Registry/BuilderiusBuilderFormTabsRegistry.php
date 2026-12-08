<?php

namespace Builderius\Bundle\BuilderBundle\Registry;

use Builderius\Bundle\BuilderBundle\Model\BuilderiusBuilderFormTabInterface;

class BuilderiusBuilderFormTabsRegistry implements BuilderiusBuilderFormTabsRegistryInterface
{
    /**
     * @var BuilderiusBuilderFormTabInterface[]
     */
    protected array $tabs = [];

    public function addTab(BuilderiusBuilderFormTabInterface $tab): void
    {
        $this->tabs[$tab->getName()] = $tab;
    }

    /**
     * {@inheritdoc}
     */
    public function getTabs(): array
    {
        usort($this->tabs, function (BuilderiusBuilderFormTabInterface $a, BuilderiusBuilderFormTabInterface $b) {
            $aSortOrder = $a->getSortOrder();
            $bSortOrder = $b->getSortOrder();
            if ($aSortOrder < $bSortOrder) {
                return -1;
            } elseif ($aSortOrder > $bSortOrder) {
                return 1;
            } else {
                return 0;
            }
        });

        return $this->tabs;
    }

    public function getTab(string $name): ?BuilderiusBuilderFormTabInterface
    {
        if ($this->hasTab($name)) {
            return $this->tabs[$name];
        }
        
        return null;
    }

    public function hasTab(string $name): bool
    {
        return isset($this->tabs[$name]);
    }
}

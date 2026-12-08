<?php

namespace Builderius\Bundle\TemplateBundle\DynamicDataHelper;

class BaseDynamicDataHelpersProvider implements DynamicDataHelpersProviderInterface
{
    /**
     * @var DynamicDataHelperInterface[]
     */
    private array $helpers = [];

    public function addHelper(DynamicDataHelperInterface $helper): static
    {
        $this->helpers[$helper->getName()] = $helper;

        return $this;
    }

    /**
     * @inheritDoc
     */
    public function getDynamicDataHelpers(): array
    {
        return $this->helpers;
    }

    public function getDynamicDataHelper($name): ?DynamicDataHelperInterface
    {
        if ($this->hasDynamicDataHelper($name)) {
            return $this->helpers[$name];
        }

        return null;
    }

    public function hasDynamicDataHelper($name): bool
    {
        return isset($this->helpers[$name]);
    }
}
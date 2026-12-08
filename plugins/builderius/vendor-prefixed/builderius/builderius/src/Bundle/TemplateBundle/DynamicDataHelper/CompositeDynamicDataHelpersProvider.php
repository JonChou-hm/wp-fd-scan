<?php

namespace Builderius\Bundle\TemplateBundle\DynamicDataHelper;

class CompositeDynamicDataHelpersProvider implements DynamicDataHelpersProviderInterface
{
    /**
     * @var DynamicDataHelpersProviderInterface[]
     */
    private array $providers = [];

    /**
     * @var DynamicDataHelperInterface[]
     */
    private array $helpers = [];

    public function addProvider(DynamicDataHelpersProviderInterface $provider): static
    {
        $this->providers[] = $provider;

        return $this;
    }

    /**
     * @inheritDoc
     */
    public function getDynamicDataHelpers(): array
    {
        if (empty($this->helpers)) {
            foreach ($this->providers as $provider) {
                foreach ($provider->getDynamicDataHelpers() as $helper) {
                    $this->helpers[$helper->getName()] = $helper;
                }
            }
        }

        return $this->helpers;
    }

    public function getDynamicDataHelper($name): ?DynamicDataHelperInterface
    {
        if ($this->hasDynamicDataHelper($name)) {
            return $this->getDynamicDataHelpers()[$name];
        }

        return null;
    }

    public function hasDynamicDataHelper($name): bool
    {
        return isset($this->getDynamicDataHelpers()[$name]);
    }
}
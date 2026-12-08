<?php

namespace Builderius\Bundle\TemplateBundle\Checker\ContentConfig\Chain\Element;

use Builderius\Bundle\TemplateBundle\Checker\ContentConfig\BuilderiusTemplateContentConfigCheckerInterface;
use Builderius\Bundle\TemplateBundle\Converter\ConfigToHierarchicalConfigConverter;
use Exception;

abstract class AbstractBuilderiusTemplateContentConfigCheckerChainElement implements
    BuilderiusTemplateContentConfigCheckerInterface
{
    private ?BuilderiusTemplateContentConfigCheckerInterface $successor = null;

    public function setSuccessor(BuilderiusTemplateContentConfigCheckerInterface $checker): static
    {
        $this->successor = $checker;

        return $this;
    }

    protected function getSuccessor(): ?BuilderiusTemplateContentConfigCheckerInterface
    {
        return $this->successor;
    }

    /**
     * @throws Exception
     */
    public function check(array $contentConfig): bool
    {
        if (empty($contentConfig)) {
            return true;
        }
        if (!isset($contentConfig['template']['technology'])) {
            throw new Exception(
                'There is no template technology'
            );
        }
        $templateTechnology = $contentConfig['template']['technology'];
        $hierarchicalConfig = ConfigToHierarchicalConfigConverter::convert($contentConfig);
        $result = true;
        foreach ($hierarchicalConfig as $configItem) {
            $result = $this->checkConfigItem($configItem, $templateTechnology);
        }

        if ($this->getSuccessor()) {
            return $this->getSuccessor()->check($contentConfig);
        } else {
            return $result;
        }
    }

    protected function checkConfigItem(array $configItem, string $templateTechnology): mixed
    {
        $result = $this->evaluate($configItem, $templateTechnology);
        if (!empty($configItem['children'])) {
            foreach ($configItem['children'] as $childItem) {
                $result = $this->checkConfigItem($childItem, $templateTechnology);
            }
        }

        return $result;
    }

    abstract protected function evaluate(array $configItem, string $templateTechnology): bool;
}

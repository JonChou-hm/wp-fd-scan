<?php

namespace Builderius\Bundle\TemplateBundle\Checker\ContentConfig\Chain\Element;

use Builderius\Bundle\ModuleBundle\Provider\BuilderiusModulesProviderInterface;

class BuilderiusTemplateContentConfigCheckerModuleExistenceChainElement extends
AbstractBuilderiusTemplateContentConfigCheckerChainElement
{
    public function __construct(private BuilderiusModulesProviderInterface $modulesProvider)
    {
    }

    /**
     * @throws \Exception
     */
    protected function evaluate(array $configItem, string $templateTechnology): bool
    {
        if (!$this->modulesProvider->hasModule($configItem['name'], $templateTechnology)) {
            throw new \Exception(
                sprintf(
                    'There is no registered module with name "%s"',
                    $configItem['name']
                )
            );
        }

        return true;
    }
}

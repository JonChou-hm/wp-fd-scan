<?php

namespace Builderius\Bundle\ModuleBundle\RenderingCondition;

interface BuilderiusModuleRenderingConditionsProviderInterface
{
    /**
     * @return BuilderiusModuleRenderingConditionInterface[]
     */
    public function getRenderingConditions(): array;

    public function getRenderingCondition(string $name): ?BuilderiusModuleRenderingConditionInterface;
}
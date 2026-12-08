<?php

namespace Builderius\Bundle\ModuleBundle\RenderingCondition;

class BuilderiusModuleRenderingConditionsProvider implements BuilderiusModuleRenderingConditionsProviderInterface
{
    /**
     * @var BuilderiusModuleRenderingConditionInterface[]
     */
    private array $renderingConditions = [];

    public function addRenderingCondition(BuilderiusModuleRenderingConditionInterface $condition): static
    {
        $this->renderingConditions[$condition->getName()] = $condition;

        return $this;
    }
    /**
     * @inheritDoc
     */
    public function getRenderingConditions(): array
    {
        return $this->renderingConditions;
    }

    public function getRenderingCondition(string $name): ?BuilderiusModuleRenderingConditionInterface
    {
        return $this->renderingConditions[$name] ?? null;
    }
}
<?php

namespace Builderius\Bundle\TemplateBundle\Condition;

use Builderius\Bundle\TemplateBundle\Provider\DeliverableTemplateSubModule\DeliverableTemplateSubModuleProviderInterface;
use Builderius\Swoop\Bundle\ConditionBundle\Model\AbstractCondition;

class HasAppliedBuilderiusDeliverableTemplateCondition extends AbstractCondition
{
    private DeliverableTemplateSubModuleProviderInterface $builderiusDtsmProvider;

    public function setBuilderiusDeliverableTemplateSubModuleProvider(
        DeliverableTemplateSubModuleProviderInterface $builderiusDtsmProvider
    ): static
    {
        $this->builderiusDtsmProvider = $builderiusDtsmProvider;

        return $this;
    }

    /**
     * @throws \Exception
     */
    protected function getResult(): bool
    {
        if ($this->builderiusDtsmProvider->getTemplateSubModule()) {
            return true;
        }

        return false;
    }
}
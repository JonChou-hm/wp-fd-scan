<?php

namespace Builderius\Bundle\TemplateBundle\Condition;

use Builderius\Bundle\TemplateBundle\Provider\DeliverableTemplateSubModule\DeliverableTemplateSubModulesProviderInterface;
use Builderius\Swoop\Bundle\ConditionBundle\Model\AbstractCondition;

class HasAppliedBuilderiusDeliverableHookTemplatesCondition extends AbstractCondition
{
    private DeliverableTemplateSubModulesProviderInterface $builderiusDhtsmsProvider;

    public function setBuilderiusDeliverableTemplateSubModulesProvider(
        DeliverableTemplateSubModulesProviderInterface $builderiusDhtsmsProvider
    ): static
    {
        $this->builderiusDhtsmsProvider = $builderiusDhtsmsProvider;

        return $this;
    }

    /**
     * @throws \Exception
     */
    protected function getResult(): bool
    {
        if ($this->builderiusDhtsmsProvider->getTemplateSubModules()) {
            return true;
        }

        return false;
    }
}
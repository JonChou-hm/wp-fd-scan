<?php

namespace Builderius\Bundle\TemplateBundle\Condition;

use Builderius\Bundle\TemplateBundle\Provider\Template\BuilderiusTemplateProviderInterface;
use Builderius\Swoop\Bundle\ConditionBundle\Model\AbstractCondition;

class HasAppliedBuilderiusTemplateCondition extends AbstractCondition
{
    private BuilderiusTemplateProviderInterface $builderiusTemplateProvider;

    public function setBuilderiusTemplateProvider(
        BuilderiusTemplateProviderInterface $builderiusTemplateProvider
    ): static {
        $this->builderiusTemplateProvider = $builderiusTemplateProvider;

        return $this;
    }

    /**
     * @throws \Exception
     */
    protected function getResult(): bool
    {
        if ($this->builderiusTemplateProvider->getTemplatePost()) {
            return true;
        }

        return false;
    }
}
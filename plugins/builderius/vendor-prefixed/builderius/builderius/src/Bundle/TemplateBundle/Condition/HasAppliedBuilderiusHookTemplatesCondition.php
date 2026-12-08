<?php

namespace Builderius\Bundle\TemplateBundle\Condition;

use Builderius\Bundle\TemplateBundle\Provider\Template\BuilderiusTemplatesProviderInterface;
use Builderius\Swoop\Bundle\ConditionBundle\Model\AbstractCondition;

class HasAppliedBuilderiusHookTemplatesCondition extends AbstractCondition
{
    private BuilderiusTemplatesProviderInterface $builderiusTemplatesProvider;

    public function setBuilderiusHookTemplatesProvider(
        BuilderiusTemplatesProviderInterface $builderiusTemplatesProvider
    ): static {
        $this->builderiusTemplatesProvider = $builderiusTemplatesProvider;

        return $this;
    }

    /**
     * @throws \Exception
     */
    protected function getResult(): bool
    {
        if (!empty($this->builderiusTemplatesProvider->getTemplatePosts())) {
            return true;
        }

        return false;
    }
}
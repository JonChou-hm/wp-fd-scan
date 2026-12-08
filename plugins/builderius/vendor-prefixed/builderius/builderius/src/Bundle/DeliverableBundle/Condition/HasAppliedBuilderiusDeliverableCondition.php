<?php

namespace Builderius\Bundle\DeliverableBundle\Condition;

use Builderius\Bundle\DeliverableBundle\Provider\BuilderiusDeliverableProviderInterface;
use Builderius\Swoop\Bundle\ConditionBundle\Model\AbstractCondition;

class HasAppliedBuilderiusDeliverableCondition extends AbstractCondition
{
    private BuilderiusDeliverableProviderInterface $builderiusDeliverableProvider;

    public function setBuilderiusDeliverableProvider(
        BuilderiusDeliverableProviderInterface $builderiusDeliverableProvider
    ): static
    {
        $this->builderiusDeliverableProvider = $builderiusDeliverableProvider;

        return $this;
    }

    protected function getResult(): bool
    {
        if ($this->builderiusDeliverableProvider->getDeliverablePost()) {
            return true;
        }

        return false;
    }
}
<?php

namespace Builderius\Bundle\BuilderBundle\Condition;

use Builderius\Swoop\Bundle\ConditionBundle\Model\AbstractCondition;

class IsNotBuilderModeCondition extends AbstractCondition
{
    protected function getResult(): bool
    {
        if (array_key_exists('builderius', $_GET)) {
            return false;
        }

        return true;
    }
}
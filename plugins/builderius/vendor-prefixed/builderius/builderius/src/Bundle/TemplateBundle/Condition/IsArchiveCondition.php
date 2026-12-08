<?php

namespace Builderius\Bundle\TemplateBundle\Condition;

use Builderius\Swoop\Bundle\ConditionBundle\Model\AbstractCondition;

class IsArchiveCondition extends AbstractCondition
{
    protected function getResult(): bool
    {
        return is_archive() || is_home();
    }
}
<?php

namespace Builderius\Bundle\TemplateBundle\Condition;

use Builderius\Swoop\Bundle\ConditionBundle\Model\AbstractCondition;

class IsTermArchiveCondition extends AbstractCondition
{
    protected function getResult(): bool
    {
        return is_tax() || is_category() || is_tag();
    }
}
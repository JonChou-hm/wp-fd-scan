<?php

namespace Builderius\Bundle\TemplateBundle\Condition;

use Builderius\Swoop\Bundle\ConditionBundle\Model\AbstractCondition;

class IsAuthorArchiveCondition extends AbstractCondition
{
    protected function getResult(): bool
    {
        return is_author();
    }
}
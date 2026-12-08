<?php

namespace Builderius\Bundle\TemplateBundle\Condition;

use Builderius\Swoop\Bundle\ConditionBundle\Model\AbstractCondition;

class NotEmptyCategoriesCondition extends AbstractCondition
{
    /**
     * @inheritDoc
     */
    protected function getResult()
    {
        return !empty(get_categories(['hide_empty' => false]));
    }
}
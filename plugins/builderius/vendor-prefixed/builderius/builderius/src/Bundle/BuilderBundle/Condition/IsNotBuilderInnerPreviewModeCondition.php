<?php

namespace Builderius\Bundle\BuilderBundle\Condition;

use Builderius\Swoop\Bundle\ConditionBundle\Model\AbstractCondition;

class IsNotBuilderInnerPreviewModeCondition extends AbstractCondition
{
    protected function getResult(): bool
    {
        if (
            array_key_exists('builderius_inner_preview', $_GET) &&
            array_key_exists('entity_id', $_GET) &&
            !empty($_GET['entity_id'])
        ) {
            return false;
        }

        return true;
    }
}
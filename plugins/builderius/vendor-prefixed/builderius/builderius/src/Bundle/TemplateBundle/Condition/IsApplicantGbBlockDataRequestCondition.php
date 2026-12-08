<?php

namespace Builderius\Bundle\TemplateBundle\Condition;

use Builderius\Swoop\Bundle\ConditionBundle\Model\AbstractCondition;

class IsApplicantGbBlockDataRequestCondition extends AbstractCondition
{
    protected function getResult(): bool
    {
        return isset( $_POST['builderius-applicant-gbblock-data']);
    }
}
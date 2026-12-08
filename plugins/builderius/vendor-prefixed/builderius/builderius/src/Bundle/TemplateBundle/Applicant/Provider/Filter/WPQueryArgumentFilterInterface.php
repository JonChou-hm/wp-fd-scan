<?php

namespace Builderius\Bundle\TemplateBundle\Applicant\Provider\Filter;

interface WPQueryArgumentFilterInterface extends ConditionsFilterInterface
{
    public function applyToQueryArgs(array &$queryArgs, array $condition): void;
}
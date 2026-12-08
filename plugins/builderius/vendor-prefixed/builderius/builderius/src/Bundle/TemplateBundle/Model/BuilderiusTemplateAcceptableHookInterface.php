<?php

namespace Builderius\Bundle\TemplateBundle\Model;

interface BuilderiusTemplateAcceptableHookInterface
{
    public function getType(): string;

    public function getName(): string;

    public function getAcceptedArgs(): int;

    public function isPossibleToClearHooks(): string;
}
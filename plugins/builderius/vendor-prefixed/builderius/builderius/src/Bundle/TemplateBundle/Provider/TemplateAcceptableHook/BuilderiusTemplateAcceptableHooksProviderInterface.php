<?php

namespace Builderius\Bundle\TemplateBundle\Provider\TemplateAcceptableHook;

use Builderius\Bundle\TemplateBundle\Model\BuilderiusTemplateAcceptableHookInterface;

interface BuilderiusTemplateAcceptableHooksProviderInterface
{
    public function isAcceptable(): bool;

    /**
     * @return BuilderiusTemplateAcceptableHookInterface[]
     */
    public function getAcceptableHooks(): array;
}
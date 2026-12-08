<?php

namespace Builderius\Bundle\BuilderBundle\Hook;

use Builderius\Swoop\Bundle\HookBundle\Model\AbstractFilter;

class HideAdminBarHook extends AbstractFilter
{
    /**
     * @inheritDoc
     */
    public function getFunction(...$args)
    {
        return false;
    }
}

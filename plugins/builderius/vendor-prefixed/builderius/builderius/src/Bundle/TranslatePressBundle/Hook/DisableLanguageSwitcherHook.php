<?php

namespace Builderius\Bundle\TranslatePressBundle\Hook;

use Builderius\Swoop\Bundle\HookBundle\Model\AbstractFilter;

class DisableLanguageSwitcherHook extends AbstractFilter
{
    /**
     * @inheritDoc
     */
    public function getFunction(...$args)
    {
        return '';
    }
}
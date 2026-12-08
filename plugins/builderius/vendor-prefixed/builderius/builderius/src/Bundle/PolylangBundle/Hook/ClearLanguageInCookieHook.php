<?php

namespace Builderius\Bundle\PolylangBundle\Hook;

use Builderius\Swoop\Bundle\HookBundle\Model\AbstractAction;

class ClearLanguageInCookieHook extends AbstractAction
{
    /**
     * @inheritDoc
     */
    public function getFunction(...$args): void
    {
        unset($_COOKIE['pll_language']);
    }
}
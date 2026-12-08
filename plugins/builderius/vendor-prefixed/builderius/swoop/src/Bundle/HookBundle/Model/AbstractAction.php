<?php

namespace Builderius\Swoop\Bundle\HookBundle\Model;

abstract class AbstractAction extends AbstractHook
{
    /**
     * @inheritDoc
     */
    public function getType(): string
    {
        return self::ACTION_TYPE;
    }
}

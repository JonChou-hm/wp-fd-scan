<?php

namespace Builderius\Swoop\Bundle\HookBundle\Processor;

use Builderius\Swoop\Bundle\HookBundle\Model\HookInterface;
interface HooksProcessorInterface
{
    /**
     * @param HookInterface[] $hooks
     */
    public function registerHooks(array $hooks);
}

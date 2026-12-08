<?php

namespace Builderius\Swoop\Bundle\HookBundle\Registry;

use Builderius\Swoop\Bundle\HookBundle\Model\HookInterface;
interface HooksRegistryInterface
{
    /**
     * @return HookInterface[]
     */
    public function getHooks();
}

<?php

namespace Builderius\Swoop\Bundle\MenuBundle\Processor;

use Exception;
use Builderius\Swoop\Bundle\MenuBundle\Model\MenuElementInterface;
interface MenuElementsProcessorInterface
{
    /**
     * @param MenuElementInterface[] $menuElements
     * @throws Exception
     */
    public function register(array $menuElements);
}

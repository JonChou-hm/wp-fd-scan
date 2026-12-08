<?php

namespace Builderius\Swoop\Bundle\KernelBundle\EventDispatcher;

use Builderius\Swoop\Bundle\ConditionBundle\Model\ConditionAwareInterface;
use Builderius\Swoop\Bundle\ConditionBundle\Model\ConditionAwareTrait;
class ConditionAwareEventListener implements ConditionAwareInterface
{
    use ConditionAwareTrait;
}

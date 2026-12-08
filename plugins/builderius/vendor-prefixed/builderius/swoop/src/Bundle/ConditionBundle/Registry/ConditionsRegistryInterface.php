<?php

namespace Builderius\Swoop\Bundle\ConditionBundle\Registry;

use Builderius\Swoop\Bundle\ConditionBundle\Model\ConditionInterface;
interface ConditionsRegistryInterface
{
    /**
     * @return ConditionInterface[]
     */
    public function getConditions();
    /**
     * @param string $name
     * @return ConditionInterface
     */
    public function getCondition($name);
    /**
     * @param string $name
     * @return bool
     */
    public function hasCondition($name);
}

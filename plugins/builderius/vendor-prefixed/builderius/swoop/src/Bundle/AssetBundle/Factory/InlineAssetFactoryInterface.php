<?php

namespace Builderius\Swoop\Bundle\AssetBundle\Factory;

use Builderius\Swoop\Bundle\AssetBundle\Model\InlineAssetInterface;
use Builderius\Swoop\Bundle\ConditionBundle\Model\ConditionInterface;
interface InlineAssetFactoryInterface
{
    /**
     * @param array $arguments
     * @param ConditionInterface[] $conditions
     */
    public static function create(array $arguments, array $conditions = []): InlineAssetInterface;
}

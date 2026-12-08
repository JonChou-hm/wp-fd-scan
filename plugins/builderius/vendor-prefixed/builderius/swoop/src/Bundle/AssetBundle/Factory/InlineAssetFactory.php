<?php

namespace Builderius\Swoop\Bundle\AssetBundle\Factory;

use Builderius\Swoop\Bundle\AssetBundle\Model\InlineAsset;
use Builderius\Swoop\Bundle\AssetBundle\Model\InlineAssetInterface;
class InlineAssetFactory implements InlineAssetFactoryInterface
{
    /**
     * @inheritDoc
     */
    public static function create(array $arguments, array $conditions = []): InlineAssetInterface
    {
        $script = new InlineAsset($arguments);
        if (!empty($conditions)) {
            foreach ($conditions as $condition) {
                $script->addCondition($condition);
            }
        }
        return $script;
    }
}

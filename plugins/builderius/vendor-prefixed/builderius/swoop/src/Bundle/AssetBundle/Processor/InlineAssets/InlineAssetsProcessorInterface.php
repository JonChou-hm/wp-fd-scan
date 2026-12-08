<?php

namespace Builderius\Swoop\Bundle\AssetBundle\Processor\InlineAssets;

use Builderius\Swoop\Bundle\AssetBundle\Model\InlineAssetInterface;
interface InlineAssetsProcessorInterface
{
    /**
     * @param InlineAssetInterface[] $assets
     */
    public function registerAssets(array $assets): void;
}

<?php

namespace Builderius\Swoop\Bundle\AssetBundle\Registry;

use Builderius\Swoop\Bundle\AssetBundle\Model\InlineAssetInterface;
interface InlineAssetsRegistryInterface
{
    /**
     * @return InlineAssetInterface[]
     */
    public function getAssets(string $category): array;
}

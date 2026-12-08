<?php

namespace Builderius\Swoop\Bundle\AssetBundle\Registry;

use Builderius\Swoop\Bundle\AssetBundle\Model\AssetInterface;
interface AssetsRegistryInterface
{
    /**
     * @return AssetInterface[]
     */
    public function getAssets(string $category): array;
}

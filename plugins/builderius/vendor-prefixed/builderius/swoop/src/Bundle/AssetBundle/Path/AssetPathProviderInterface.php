<?php

namespace Builderius\Swoop\Bundle\AssetBundle\Path;

use Builderius\Swoop\Bundle\AssetBundle\Model\AssetInterface;
interface AssetPathProviderInterface
{
    public function getAssetPath(AssetInterface $asset): ?string;
}

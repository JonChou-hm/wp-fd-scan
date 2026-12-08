<?php

namespace Builderius\Bundle\ModuleBundle\Model;

use Builderius\Swoop\Bundle\AssetBundle\Model\AssetInterface;

interface ModuleConfigVersionsRelatedAssetInterface extends AssetInterface
{
    public function getConfigVersions(): array;
}
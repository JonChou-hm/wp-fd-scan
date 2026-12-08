<?php

namespace Builderius\Bundle\ModuleBundle\Model;

use Builderius\Swoop\Bundle\AssetBundle\Model\AssetAwareInterface;
use Builderius\Swoop\Bundle\AssetBundle\Model\AssetAwareTrait;
use Builderius\Swoop\Bundle\AssetBundle\Model\InlineAssetAwareInterface;
use Builderius\Swoop\Bundle\AssetBundle\Model\InlineAssetAwareTrait;

class AssetAwareBuilderiusContainerModule extends BuilderiusContainerModule implements AssetAwareInterface, InlineAssetAwareInterface
{
    use AssetAwareTrait;
    use InlineAssetAwareTrait;
}
<?php

namespace Builderius\Swoop\Bundle\AssetBundle\Processor\Assets\Chain\Element;

use Builderius\Swoop\Bundle\AssetBundle\Model\AssetInterface;
interface AssetsProcessorChainElementInterface
{
    public function isApplicable(AssetInterface $asset): bool;
    public function register(AssetInterface $asset);
}

<?php

namespace Builderius\Bundle\ModuleBundle\Model;

use Builderius\Swoop\Bundle\AssetBundle\Model\AssetInterface;

interface ModuleAssetWithConditionInterface extends AssetInterface
{
    public function getConditionExpression(): string;

    public function loadIfEmptyContext(): bool;
}
<?php

namespace Builderius\Bundle\ModuleBundle\Model;

use Builderius\Swoop\Bundle\AssetBundle\Model\InlineAssetInterface;

interface ModuleInlineAssetWithConditionInterface extends InlineAssetInterface
{
    public function getConditionExpression(): string;

    public function loadIfEmptyContext(): bool;

    public function getContentTemplate(): string;
}

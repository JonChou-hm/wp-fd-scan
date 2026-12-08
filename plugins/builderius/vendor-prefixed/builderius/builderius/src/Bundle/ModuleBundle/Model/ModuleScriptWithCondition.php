<?php

namespace Builderius\Bundle\ModuleBundle\Model;

use Builderius\Swoop\Bundle\AssetBundle\Model\Script;

class ModuleScriptWithCondition extends Script implements ModuleAssetWithConditionInterface
{
    const CONDITION_EXPRESSION_FIELD = 'condition_expression';
    const LOAD_IF_EMPTY_CONTEXT = 'load_if_empty_context';

    public function getConditionExpression(): string
    {
        return $this->get(self::CONDITION_EXPRESSION_FIELD);
    }

    public function loadIfEmptyContext(): bool
    {
        return $this->get(self::LOAD_IF_EMPTY_CONTEXT, false);
    }
}
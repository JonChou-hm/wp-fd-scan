<?php

namespace Builderius\Bundle\ModuleBundle\Model;

use Builderius\Swoop\Bundle\AssetBundle\Model\InlineAsset;

class ModuleInlineAssetWithCondition extends InlineAsset implements ModuleInlineAssetWithConditionInterface
{
    const CONDITION_EXPRESSION_FIELD = 'condition_expression';
    const LOAD_IF_EMPTY_CONTEXT = 'load_if_empty_context';
    const CONTENT_TEMPLATE_FIELD = 'contentTemplate';

    public function getConditionExpression(): string
    {
        return $this->get(self::CONDITION_EXPRESSION_FIELD);
    }

    public function loadIfEmptyContext(): bool
    {
        return $this->get(self::LOAD_IF_EMPTY_CONTEXT, false);
    }

    public function getContentTemplate(): string
    {
        return $this->get(self::CONTENT_TEMPLATE_FIELD);
    }
}
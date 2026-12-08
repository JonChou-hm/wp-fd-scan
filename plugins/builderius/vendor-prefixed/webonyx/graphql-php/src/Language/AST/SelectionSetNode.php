<?php

declare (strict_types=1);
namespace Builderius\GraphQL\Language\AST;

class SelectionSetNode extends Node
{
    /** @var string */
    public $kind = NodeKind::SELECTION_SET;
    /** @var NodeList<SelectionNode&Node> */
    public $selections;
}

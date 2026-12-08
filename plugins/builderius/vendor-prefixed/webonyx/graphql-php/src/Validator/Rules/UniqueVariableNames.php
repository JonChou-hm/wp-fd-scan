<?php

declare (strict_types=1);
namespace Builderius\GraphQL\Validator\Rules;

use Builderius\GraphQL\Error\Error;
use Builderius\GraphQL\Language\AST\NameNode;
use Builderius\GraphQL\Language\AST\NodeKind;
use Builderius\GraphQL\Language\AST\VariableDefinitionNode;
use Builderius\GraphQL\Validator\ValidationContext;
use function sprintf;
class UniqueVariableNames extends ValidationRule
{
    /** @var NameNode[] */
    public $knownVariableNames;
    public function getVisitor(ValidationContext $context)
    {
        $this->knownVariableNames = [];
        return [NodeKind::OPERATION_DEFINITION => function (): void {
            $this->knownVariableNames = [];
        }, NodeKind::VARIABLE_DEFINITION => function (VariableDefinitionNode $node) use ($context): void {
            $variableName = $node->variable->name->value;
            if (!isset($this->knownVariableNames[$variableName])) {
                $this->knownVariableNames[$variableName] = $node->variable->name;
            } else {
                $context->reportError(new Error(self::duplicateVariableMessage($variableName), [$this->knownVariableNames[$variableName], $node->variable->name]));
            }
        }];
    }
    public static function duplicateVariableMessage($variableName)
    {
        return sprintf('There can be only one variable named "%s".', $variableName);
    }
}

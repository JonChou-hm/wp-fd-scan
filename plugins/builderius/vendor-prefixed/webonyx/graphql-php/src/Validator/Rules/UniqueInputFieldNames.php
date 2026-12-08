<?php

declare (strict_types=1);
namespace Builderius\GraphQL\Validator\Rules;

use Builderius\GraphQL\Error\Error;
use Builderius\GraphQL\Language\AST\NameNode;
use Builderius\GraphQL\Language\AST\NodeKind;
use Builderius\GraphQL\Language\AST\ObjectFieldNode;
use Builderius\GraphQL\Language\Visitor;
use Builderius\GraphQL\Language\VisitorOperation;
use Builderius\GraphQL\Validator\ASTValidationContext;
use Builderius\GraphQL\Validator\SDLValidationContext;
use Builderius\GraphQL\Validator\ValidationContext;
use function array_pop;
use function sprintf;
class UniqueInputFieldNames extends ValidationRule
{
    /** @var array<string, NameNode> */
    public $knownNames;
    /** @var array<array<string, NameNode>> */
    public $knownNameStack;
    public function getVisitor(ValidationContext $context)
    {
        return $this->getASTVisitor($context);
    }
    public function getSDLVisitor(SDLValidationContext $context)
    {
        return $this->getASTVisitor($context);
    }
    public function getASTVisitor(ASTValidationContext $context)
    {
        $this->knownNames = [];
        $this->knownNameStack = [];
        return [NodeKind::OBJECT => ['enter' => function (): void {
            $this->knownNameStack[] = $this->knownNames;
            $this->knownNames = [];
        }, 'leave' => function (): void {
            $this->knownNames = array_pop($this->knownNameStack);
        }], NodeKind::OBJECT_FIELD => function (ObjectFieldNode $node) use ($context): VisitorOperation {
            $fieldName = $node->name->value;
            if (isset($this->knownNames[$fieldName])) {
                $context->reportError(new Error(self::duplicateInputFieldMessage($fieldName), [$this->knownNames[$fieldName], $node->name]));
            } else {
                $this->knownNames[$fieldName] = $node->name;
            }
            return Visitor::skipNode();
        }];
    }
    public static function duplicateInputFieldMessage($fieldName)
    {
        return sprintf('There can be only one input field named "%s".', $fieldName);
    }
}

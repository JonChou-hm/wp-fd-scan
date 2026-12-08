<?php

declare (strict_types=1);
namespace Builderius\GraphQL\Validator\Rules;

use Builderius\GraphQL\Error\Error;
use Builderius\GraphQL\Language\AST\FragmentSpreadNode;
use Builderius\GraphQL\Language\AST\NodeKind;
use Builderius\GraphQL\Validator\ValidationContext;
use function sprintf;
class KnownFragmentNames extends ValidationRule
{
    public function getVisitor(ValidationContext $context)
    {
        return [NodeKind::FRAGMENT_SPREAD => static function (FragmentSpreadNode $node) use ($context): void {
            $fragmentName = $node->name->value;
            $fragment = $context->getFragment($fragmentName);
            if ($fragment) {
                return;
            }
            $context->reportError(new Error(self::unknownFragmentMessage($fragmentName), [$node->name]));
        }];
    }
    /**
     * @param string $fragName
     */
    public static function unknownFragmentMessage($fragName)
    {
        return sprintf('Unknown fragment "%s".', $fragName);
    }
}

<?php

namespace Builderius\Bundle\GraphQLBundle\Type;

use Builderius\GraphQL\Error\Error;
use Builderius\GraphQL\Language\AST\FloatValueNode;
use Builderius\GraphQL\Language\AST\IntValueNode;
use Builderius\GraphQL\Language\AST\Node;
use Builderius\GraphQL\Language\AST\StringValueNode;
use Builderius\GraphQL\Type\Definition\ScalarType;
use Exception;

class FloatOrDataVarType extends ScalarType
{
    public $name = 'FloatOrDataVar';
    public $description = 'int|float|"{{localDataVar}}"|"[[globalDataVar]]"';

    /**
     * @param mixed $value
     */
    public function serialize($value): mixed
    {
        return is_float($value) || is_int($value) ?
            (float) $value :
            (
            (
                (is_string($value) && str_contains($value, '[[') && str_contains($value, ']]')) ||
                (is_string($value) && str_contains($value, '{{') && str_contains($value, '}}'))
            ) ?
                $value :
                null
            );
    }
    /**
     * @param mixed $value
     */
    public function parseValue($value) : mixed
    {
        return is_float($value) || is_int($value) ?
            (float) $value :
            (
                (
                    (is_string($value) && str_contains($value, '[[') && str_contains($value, ']]')) ||
                    (is_string($value) && str_contains($value, '{{') && str_contains($value, '}}'))
                ) ?
                $value :
                null
            );
    }
    /**
     * @throws Exception
     */
    public function parseLiteral(Node $valueNode, ?array $variables = null): mixed
    {
        if ($valueNode instanceof FloatValueNode || $valueNode instanceof IntValueNode) {
            return (float) $valueNode->value;
        }
        if ($valueNode instanceof StringValueNode) {
            $number = filter_var($valueNode->value, FILTER_VALIDATE_FLOAT);
            if ($number !== false) {
                return (float)$valueNode->value;
            } elseif ((str_contains($valueNode->value, '[[') && str_contains($valueNode->value, ']]'))) {
                return $valueNode->value;
            } elseif ((str_contains($valueNode->value, '{{') && str_contains($valueNode->value, '}}'))) {
                return $valueNode->value;
            } elseif ($valueNode->value === '') {
                return null;
            }
        }
        // Intentionally without message, as all information already in wrapped Exception
        throw new Error();
    }
}

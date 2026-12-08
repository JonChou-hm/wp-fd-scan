<?php

namespace Builderius\Bundle\GraphQLBundle\Type;

use Builderius\GraphQL\Error\Error;
use Builderius\GraphQL\Language\AST\IntValueNode;
use Builderius\GraphQL\Language\AST\Node;
use Builderius\GraphQL\Language\AST\StringValueNode;
use Builderius\GraphQL\Type\Definition\ScalarType;
use Exception;

class IntOrDataVarType extends ScalarType
{
    private const MAX_INT = 2147483647;
    private const MIN_INT = -2147483648;

    public $name = 'IntOrDataVar';
    public $description = 'int|"{{localDataVar}}"|"[[globalDataVar]]"';

    /**
     * @param mixed $value
     */
    public function serialize($value): mixed
    {
        return is_int($value) && $value <= self::MAX_INT && $value >= self::MIN_INT ?
            $value :
            (
                is_string($value) && (
                    (str_contains($value, '[[') && strpos($value, ']]')) ||
                    (str_contains($value, '{{') && strpos($value, '}}'))
                ) !== false ?
                $value :
                null
            );
    }
    /**
     * @param mixed $value
     */
    public function parseValue($value) : mixed
    {
        return is_int($value) && $value <= self::MAX_INT && $value >= self::MIN_INT ?
            $value :
            (
                is_string($value) && (
                    (str_contains($value, '[[') && strpos($value, ']]')) ||
                    (str_contains($value, '{{') && strpos($value, '}}'))
                ) !== false ?
                $value :
                null
            );
    }
    /**
     * @throws Exception
     */
    public function parseLiteral(Node $valueNode, ?array $variables = null): mixed
    {
        if ($valueNode instanceof IntValueNode) {
            $val = (int) $valueNode->value;
            if ($valueNode->value === (string) $val && self::MIN_INT <= $val && $val <= self::MAX_INT) {
                return $val;
            }
        }
        if ($valueNode instanceof StringValueNode) {
            $number = filter_var($valueNode->value, FILTER_VALIDATE_INT);
            if ($number !== false) {
                return (int)$valueNode->value;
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

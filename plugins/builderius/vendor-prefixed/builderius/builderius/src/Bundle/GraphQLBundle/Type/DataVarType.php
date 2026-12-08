<?php

namespace Builderius\Bundle\GraphQLBundle\Type;

use Builderius\GraphQL\Error\Error;
use Builderius\GraphQL\Language\AST\Node;
use Builderius\GraphQL\Language\AST\StringValueNode;
use Builderius\GraphQL\Type\Definition\ScalarType;
use Builderius\GraphQL\Utils\Utils;
use Exception;

class DataVarType extends ScalarType
{
    public $name = 'DataVar';
    public $description = '"{{localDataVar}}"|"[[globalDataVar]]"';

    /**
     * @param mixed $value
     *
     * @throws Error
     */
    public function serialize($value): string
    {
        $result = is_string($value) && (
            (str_contains($value, '[[') && strpos($value, ']]')) ||
            (str_contains($value, '{{') && strpos($value, '}}'))
        ) !== false ?
            $value :
            null;
        if ($result === null) {
            throw new Error('DataVar cannot represent non enclosed in {{}} or [[]] string value: ' . Utils::printSafe($value));
        }
        return $result;
    }
    /**
     * @param mixed $value
     *
     * @throws Error
     */
    public function parseValue($value) : float
    {
        $result = is_string($value) && (
            (str_contains($value, '[[') && strpos($value, ']]')) ||
            (str_contains($value, '{{') && strpos($value, '}}'))
        ) !== false ?
            $value :
            null;
        if ($result === null) {
            throw new Error('DataVar cannot represent non enclosed in {{}} or [[]] string value: ' . Utils::printSafe($value));
        }
        return $result;
    }
    /**
     * @throws Exception
     */
    public function parseLiteral(Node $valueNode, ?array $variables = null): mixed
    {
        if ($valueNode instanceof StringValueNode) {
            if ((str_contains($valueNode->value, '[[') && str_contains($valueNode->value, ']]'))) {
                return $valueNode->value;
            } elseif ((str_contains($valueNode->value, '{{') && str_contains($valueNode->value, '}}'))) {
                return $valueNode->value;
            }
        }
        // Intentionally without message, as all information already in wrapped Exception
        throw new Error();
    }
}

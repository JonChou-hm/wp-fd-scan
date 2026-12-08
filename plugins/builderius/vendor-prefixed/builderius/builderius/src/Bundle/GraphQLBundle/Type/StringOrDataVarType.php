<?php

namespace Builderius\Bundle\GraphQLBundle\Type;

use Builderius\GraphQL\Type\Definition\StringType;

class StringOrDataVarType extends StringType
{
    public $name = 'StringOrDataVar';
    public $description = 'string|"{{localDataVar}}"|"[[globalDataVar]]"';
}

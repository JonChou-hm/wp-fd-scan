<?php

namespace Builderius\Bundle\GraphQLBundle\Type;

class MixedOrDataVarType extends MixedType
{
    public $name = 'MixedOrDataVar';
    public $description = 'bool|int|float|string|array|"{{localDataVar}}"|"[[globalDataVar]]"';
}
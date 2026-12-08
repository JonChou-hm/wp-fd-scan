<?php

namespace Builderius\Bundle\GraphQLBundle\Provider\Type;

use Builderius\GraphQL\Type\Definition\Type;

interface GraphQLTypesProviderInterface
{
    /**
     * @return Type[]
     */
    public function getTypes(): array;

    public function getType(string $name): ?Type;

    public function hasType(string $name): bool;
}
<?php

namespace Builderius\Bundle\GraphQLBundle\Provider\FieldResolver;

use Builderius\Bundle\GraphQLBundle\Resolver\GraphQLFieldResolverInterface;

interface GraphQLFieldResolversProviderInterface
{
    /**
     * @return GraphQLFieldResolverInterface[]
     */
    public function getResolvers(string $typeName, string $fieldName): array;

    public function hasResolvers(string $typeName, string $fieldName): bool;
}
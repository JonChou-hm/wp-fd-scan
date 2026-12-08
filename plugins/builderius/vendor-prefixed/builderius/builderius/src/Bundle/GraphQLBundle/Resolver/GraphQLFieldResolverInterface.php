<?php

namespace Builderius\Bundle\GraphQLBundle\Resolver;

use Builderius\GraphQL\Type\Definition\ResolveInfo;

interface GraphQLFieldResolverInterface
{
    public function getTypeNames(): array;

    public function getFieldName(): string;

    public function getSortOrder(): int;

    public function isApplicable(mixed $objectValue, array $args, $context, ResolveInfo $info): bool;

    public function resolve(mixed $objectValue, array $args, $context, ResolveInfo $info): mixed;
}
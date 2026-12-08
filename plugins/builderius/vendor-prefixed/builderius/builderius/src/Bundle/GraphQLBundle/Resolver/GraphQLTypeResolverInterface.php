<?php

namespace Builderius\Bundle\GraphQLBundle\Resolver;

use Builderius\GraphQL\Type\Definition\ResolveInfo;

interface GraphQLTypeResolverInterface
{
    public function resolve(mixed $value, mixed $context, ResolveInfo $info): mixed;
}
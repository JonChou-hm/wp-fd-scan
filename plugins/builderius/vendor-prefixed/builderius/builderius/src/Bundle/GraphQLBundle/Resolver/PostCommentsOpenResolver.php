<?php

namespace Builderius\Bundle\GraphQLBundle\Resolver;

use Builderius\GraphQL\Type\Definition\ResolveInfo;

class PostCommentsOpenResolver extends AbstractGraphQLFieldResolver
{
    protected string $fieldName = 'comments_open';
    protected array $typeNames = ['Post'];

    public function resolve(mixed $objectValue, array $args, $context, ResolveInfo $info): bool
    {
        /** @var \WP_Post $objectValue */
        return comments_open($objectValue);
    }
}
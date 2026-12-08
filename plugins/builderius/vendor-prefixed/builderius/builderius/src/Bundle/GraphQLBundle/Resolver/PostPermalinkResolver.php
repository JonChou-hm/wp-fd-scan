<?php

namespace Builderius\Bundle\GraphQLBundle\Resolver;

use Builderius\GraphQL\Type\Definition\ResolveInfo;

class PostPermalinkResolver extends AbstractGraphQLFieldResolver
{
    protected string $fieldName = 'permalink';
    protected array $typeNames = ['Post'];

    public function resolve(mixed $objectValue, array $args, $context, ResolveInfo $info): string|bool
    {
        /** @var \WP_Post $objectValue */
        return get_permalink($objectValue);
    }
}
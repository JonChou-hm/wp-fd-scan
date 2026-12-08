<?php

namespace Builderius\Bundle\GraphQLBundle\Resolver;

use Builderius\GraphQL\Type\Definition\ResolveInfo;

class PostHasFeaturedImageResolver extends AbstractGraphQLFieldResolver
{
    protected string $fieldName = 'has_featured_image';
    protected array $typeNames = ['Post'];

    public function resolve(mixed $objectValue, array $args, $context, ResolveInfo $info): bool
    {
        /** @var \WP_Post $objectValue */
        return has_post_thumbnail($objectValue);
    }
}
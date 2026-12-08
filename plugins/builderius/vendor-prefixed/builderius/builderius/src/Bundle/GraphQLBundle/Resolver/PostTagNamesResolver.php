<?php

namespace Builderius\Bundle\GraphQLBundle\Resolver;

use Builderius\GraphQL\Type\Definition\ResolveInfo;

class PostTagNamesResolver extends AbstractGraphQLFieldResolver
{
    protected string $fieldName = 'tag_names';
    protected array $typeNames = ['Post'];

    public function resolve(mixed $objectValue, array $args, $context, ResolveInfo $info): string
    {
        /** @var \WP_Post $objectValue */
        $categories = wp_get_post_tags($objectValue->ID, ['fields' => 'names']);

        return implode(', ', $categories);
    }
}
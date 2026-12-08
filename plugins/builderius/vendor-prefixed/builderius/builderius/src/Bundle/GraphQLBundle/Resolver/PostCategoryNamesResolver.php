<?php

namespace Builderius\Bundle\GraphQLBundle\Resolver;

use Builderius\GraphQL\Type\Definition\ResolveInfo;

class PostCategoryNamesResolver extends AbstractGraphQLFieldResolver
{
    protected string $fieldName = 'category_names';
    protected array $typeNames = ['Post'];

    public function resolve(mixed $objectValue, array $args, $context, ResolveInfo $info): mixed
    {
        /** @var \WP_Post $objectValue */
        $categories = wp_get_post_categories($objectValue->ID, ['fields' => 'names']);

        return implode(', ', $categories);
    }
}
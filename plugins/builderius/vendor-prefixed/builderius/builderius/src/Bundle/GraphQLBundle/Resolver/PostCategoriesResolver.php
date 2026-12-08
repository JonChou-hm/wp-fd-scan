<?php

namespace Builderius\Bundle\GraphQLBundle\Resolver;

use Builderius\GraphQL\Type\Definition\ResolveInfo;

class PostCategoriesResolver extends AbstractLocalVarsAwareResolver
{
    protected string $fieldName = 'categories';
    protected array $typeNames = ['Post'];

    public function resolve(mixed $objectValue, array $args, $context, ResolveInfo $info): mixed
    {
        $query = $args['query'] ?? [];
        $query = $this->processArguments($query, $info->path);
        $query['fields'] = 'all';
        /** @var \WP_Post $objectValue */

        return wp_get_post_categories($objectValue->ID, $query);
    }
}
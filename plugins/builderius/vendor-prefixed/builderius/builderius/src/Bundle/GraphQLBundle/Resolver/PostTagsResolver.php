<?php

namespace Builderius\Bundle\GraphQLBundle\Resolver;

use Builderius\GraphQL\Type\Definition\ResolveInfo;

class PostTagsResolver extends AbstractLocalVarsAwareResolver
{
    protected string $fieldName = 'tags';
    protected array $typeNames = ['Post'];

    public function resolve(mixed $objectValue, array $args, $context, ResolveInfo $info): mixed
    {
        $query = $args['query'] ?? [];
        $query = $this->processArguments($query, $info->path);
        $query['fields'] = 'all';
        /** @var \WP_Post $objectValue */

        return wp_get_post_tags($objectValue->ID, $query);
    }
}
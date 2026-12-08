<?php

namespace Builderius\Bundle\GraphQLBundle\Resolver;

use Builderius\GraphQL\Type\Definition\ResolveInfo;

class PageUrlResolver extends AbstractLocalVarsAwareResolver
{
    protected string $fieldName = 'page_url';

    public function resolve(mixed $objectValue, array $args, $context, ResolveInfo $info): ?string
    {
        $args = $this->processArguments($args, $info->path);
        if (!isset($args['name'])) {
            return null;

        }
        $page = get_page_by_path($args['name']);
        if ($page) {
            return get_permalink($page);
        }

        return null;
    }
}
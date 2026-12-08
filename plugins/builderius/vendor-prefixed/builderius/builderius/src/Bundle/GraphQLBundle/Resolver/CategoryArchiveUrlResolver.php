<?php

namespace Builderius\Bundle\GraphQLBundle\Resolver;

use Builderius\GraphQL\Type\Definition\ResolveInfo;

class CategoryArchiveUrlResolver extends AbstractLocalVarsAwareResolver
{
    protected string $fieldName = 'category_archive_url';

    public function resolve(mixed $objectValue, array $args, $context, ResolveInfo $info): ?string
    {
        $args = $this->processArguments($args, $info->path);
        if (!isset($args['slug'])) {
            return null;

        }
        $category = get_term_by( 'slug', $args['slug'], 'category' );
        if ($category) {
            return get_term_link($category);
        }

        return null;
    }
}
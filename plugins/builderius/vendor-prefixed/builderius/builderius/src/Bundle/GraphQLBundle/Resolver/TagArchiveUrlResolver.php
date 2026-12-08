<?php

namespace Builderius\Bundle\GraphQLBundle\Resolver;

use Builderius\GraphQL\Type\Definition\ResolveInfo;

class TagArchiveUrlResolver extends AbstractLocalVarsAwareResolver
{
    protected string $fieldName = 'tag_archive_url';

    public function resolve(mixed $objectValue, array $args, $context, ResolveInfo $info): ?string
    {
        $args = $this->processArguments($args, $info->path);
        if (!isset($args['slug'])) {
            return null;

        }
        $tag = get_term_by( 'slug', $args['slug'], 'post_tag' );
        if ($tag) {
            return get_term_link($tag);
        }

        return null;
    }
}
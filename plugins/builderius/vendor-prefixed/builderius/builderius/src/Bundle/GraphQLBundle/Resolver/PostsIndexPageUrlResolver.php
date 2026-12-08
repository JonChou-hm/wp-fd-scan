<?php

namespace Builderius\Bundle\GraphQLBundle\Resolver;

use Builderius\GraphQL\Type\Definition\ResolveInfo;

class PostsIndexPageUrlResolver extends AbstractGraphQLFieldResolver
{
    protected string $fieldName = 'posts_index_page_url';

    public function resolve(mixed $objectValue, array $args, $context, ResolveInfo $info): ?string
    {
        $postsPageId = get_option('page_for_posts');
        $showOnFront = get_option('show_on_front');
        if ($showOnFront === 'posts') {
            return get_site_url();
        } elseif ($postsPageId) {
            return get_permalink($postsPageId);
        }

        return null;
    }
}
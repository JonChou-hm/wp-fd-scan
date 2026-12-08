<?php

namespace Builderius\Bundle\GraphQLBundle\Resolver;

use Builderius\GraphQL\Type\Definition\ResolveInfo;

class PostTagLinksResolver extends AbstractGraphQLFieldResolver
{
    protected string $fieldName = 'tag_links';
    protected array $typeNames = ['Post'];

    public function resolve(mixed $objectValue, array $args, $context, ResolveInfo $info): string
    {
        /** @var \WP_Post $objectValue */
        $tags = wp_get_post_tags($objectValue->ID, ['fields' => 'all']);
        $html = '';
        foreach ($tags as $tag) {
            $html .= '<a href="' . esc_url(get_tag_link($tag)) . '">' . esc_html($tag->name) . '</a>,  ';
        }

        return rtrim($html, ', ');
    }
}
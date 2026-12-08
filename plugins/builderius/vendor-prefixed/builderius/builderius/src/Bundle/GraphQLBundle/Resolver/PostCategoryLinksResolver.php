<?php

namespace Builderius\Bundle\GraphQLBundle\Resolver;

use Builderius\GraphQL\Type\Definition\ResolveInfo;

class PostCategoryLinksResolver extends AbstractGraphQLFieldResolver
{
    protected string $fieldName = 'category_links';
    protected array $typeNames = ['Post'];

    public function resolve(mixed $objectValue, array $args, $context, ResolveInfo $info): mixed
    {
        /** @var \WP_Post $objectValue */
        $categories = wp_get_post_categories($objectValue->ID, ['fields' => 'all']);
        $html = '';
        foreach ($categories as $category) {
            $html .= '<a href="' . esc_url(get_category_link($category)) . '">' . esc_html($category->name) . '</a>, ';
        }

        return rtrim($html, ', ');
    }
}
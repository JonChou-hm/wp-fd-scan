<?php

namespace Builderius\Bundle\GraphQLBundle\Resolver;

use Builderius\GraphQL\Type\Definition\ResolveInfo;

class TermLinkResolver extends AbstractGraphQLFieldResolver
{
    protected string $fieldName = 'link';
    protected array $typeNames = ['Term'];

    public function resolve(mixed $objectValue, array $args, $context, ResolveInfo $info): ?string
    {
        /** @var \WP_Term $objectValue */
        $link = get_term_link($objectValue);

        return is_wp_error($link) ? null : $link;
    }
}

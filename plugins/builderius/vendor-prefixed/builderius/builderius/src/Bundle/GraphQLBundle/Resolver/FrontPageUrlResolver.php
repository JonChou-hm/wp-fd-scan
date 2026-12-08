<?php

namespace Builderius\Bundle\GraphQLBundle\Resolver;

use Builderius\GraphQL\Type\Definition\ResolveInfo;

class FrontPageUrlResolver extends AbstractGraphQLFieldResolver
{
    protected string $fieldName = 'front_page_url';

    public function resolve(mixed $objectValue, array $args, $context, ResolveInfo $info): string
    {
        return get_site_url();
    }
}
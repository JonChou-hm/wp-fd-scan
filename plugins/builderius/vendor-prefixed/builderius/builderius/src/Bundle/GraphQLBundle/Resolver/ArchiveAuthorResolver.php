<?php

namespace Builderius\Bundle\GraphQLBundle\Resolver;

use Builderius\GraphQL\Type\Definition\ResolveInfo;

class ArchiveAuthorResolver extends AbstractGraphQLFieldResolver
{
    protected string $fieldName = 'author';
    protected array $typeNames = ['Archive'];

    public function resolve(mixed $objectValue, array $args, $context, ResolveInfo $info): \WP_User
    {
        $queriedObject = get_queried_object();

        if ($queriedObject instanceof \WP_User) {
            return $queriedObject;
        }

        return new \WP_User();
    }
}
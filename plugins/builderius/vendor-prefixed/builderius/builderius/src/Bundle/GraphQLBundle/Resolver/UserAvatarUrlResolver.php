<?php

namespace Builderius\Bundle\GraphQLBundle\Resolver;

use Builderius\GraphQL\Type\Definition\ResolveInfo;

class UserAvatarUrlResolver extends AbstractGraphQLFieldResolver
{
    protected string $fieldName = 'avatar_url';
    protected array $typeNames = ['User'];

    public function resolve(mixed $objectValue, array $args, $context, ResolveInfo $info): ?string
    {
        /** @var \WP_User $objectValue */
        if (is_object($objectValue) && property_exists($objectValue, 'ID')) {
            return get_avatar_url($objectValue->ID);
        }

        return null;
    }
}
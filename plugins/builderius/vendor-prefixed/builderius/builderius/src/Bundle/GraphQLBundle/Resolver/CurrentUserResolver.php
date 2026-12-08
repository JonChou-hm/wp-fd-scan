<?php


namespace Builderius\Bundle\GraphQLBundle\Resolver;

use Builderius\GraphQL\Type\Definition\ResolveInfo;

class CurrentUserResolver extends AbstractGraphQLFieldResolver
{
    protected string $fieldName = 'current_user';

    public function resolve(mixed $objectValue, array $args, $context, ResolveInfo $info): \WP_User
    {
        $user = wp_get_current_user();
        if ($user instanceof \WP_User) {
            return $user;
        }

        return new \WP_User();
    }
}
<?php

namespace Builderius\Bundle\GraphQLBundle\Resolver;

use Builderius\GraphQL\Type\Definition\ResolveInfo;

class UserMetaResolver extends AbstractGraphQLFieldResolver
{
    protected string $fieldName = 'meta';
    protected array $typeNames = ['User'];

    public function resolve(mixed $objectValue, array $args, $context, ResolveInfo $info): array
    {
        /** @var \WP_User $objectValue */
        $array = get_user_meta($objectValue->ID, '', true);
        $values = [];
        foreach ($array as $key => $value) {
            $values[] = ['key' => $key, 'value' => reset($value)];
        }

        return $values;
    }
}
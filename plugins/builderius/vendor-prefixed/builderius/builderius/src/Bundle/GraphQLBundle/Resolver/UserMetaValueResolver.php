<?php

namespace Builderius\Bundle\GraphQLBundle\Resolver;

use Builderius\GraphQL\Type\Definition\ResolveInfo;

class UserMetaValueResolver extends AbstractLocalVarsAwareResolver
{
    protected string $fieldName = 'meta_value';
    protected array $typeNames = ['User'];

    public function resolve(mixed $objectValue, array $args, $context, ResolveInfo $info): mixed
    {
        if (!isset($args['key'])) {
            return null;
        }
        $args = $this->processArguments($args, $info->path);

        /** @var \WP_User $objectValue */
        return get_user_meta($objectValue->ID, $args['key'], true);
    }
}
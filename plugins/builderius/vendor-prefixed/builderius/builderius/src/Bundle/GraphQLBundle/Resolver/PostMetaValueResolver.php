<?php

namespace Builderius\Bundle\GraphQLBundle\Resolver;

use Builderius\GraphQL\Type\Definition\ResolveInfo;

class PostMetaValueResolver extends AbstractLocalVarsAwareResolver
{
    protected string $fieldName = 'meta_value';
    protected array $typeNames = ['Post'];

    public function resolve(mixed $objectValue, array $args, $context, ResolveInfo $info): mixed
    {
        if (!isset($args['key']) || !property_exists($objectValue, 'ID')) {
            return null;
        }
        $args = $this->processArguments($args, $info->path);

        /** @var \WP_Post $objectValue */
        return get_post_meta($objectValue->ID, $args['key'], true);
    }
}
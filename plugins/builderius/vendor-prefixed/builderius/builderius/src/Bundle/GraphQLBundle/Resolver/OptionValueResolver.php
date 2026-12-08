<?php

namespace Builderius\Bundle\GraphQLBundle\Resolver;

use Builderius\GraphQL\Type\Definition\ResolveInfo;

class OptionValueResolver extends AbstractLocalVarsAwareResolver
{
    protected string $fieldName = 'option_value';

    public function resolve(mixed $objectValue, array $args, $context, ResolveInfo $info): mixed
    {
        if (!isset($args['name'])) {
            return null;
        }
        $args = $this->processArguments($args, $info->path);

        return get_option($args['name'], null);
    }
}
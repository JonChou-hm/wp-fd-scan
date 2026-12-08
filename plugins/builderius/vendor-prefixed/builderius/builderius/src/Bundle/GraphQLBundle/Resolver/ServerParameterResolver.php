<?php

namespace Builderius\Bundle\GraphQLBundle\Resolver;

use Builderius\GraphQL\Type\Definition\ResolveInfo;

class ServerParameterResolver extends AbstractLocalVarsAwareResolver
{
    protected string $fieldName = 'server_parameter';

    public function resolve(mixed $objectValue, array $args, $context, ResolveInfo $info): mixed
    {
        $args = $this->processArguments($args, $info->path);
        $name = $args['name'];
        $fallback = $args['fallback'] ?? null;

        return array_key_exists($name, $_SERVER) ? (is_string($_SERVER[$name]) ?
            sanitize_text_field($_SERVER[$name]) : $_SERVER[$name]) : $fallback;
    }
}
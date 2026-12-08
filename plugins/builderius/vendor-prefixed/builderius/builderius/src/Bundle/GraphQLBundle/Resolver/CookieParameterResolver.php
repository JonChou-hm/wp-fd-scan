<?php

namespace Builderius\Bundle\GraphQLBundle\Resolver;

use Builderius\GraphQL\Type\Definition\ResolveInfo;

class CookieParameterResolver extends AbstractLocalVarsAwareResolver
{
    protected string $fieldName = 'cookie_parameter';

    public function resolve(mixed $objectValue, array $args, $context, ResolveInfo $info): mixed
    {
        $args = $this->processArguments($args, $info->path);
        $name = $args['name'];
        $fallback = $args['fallback'] ?? null;

        return array_key_exists($name, $_COOKIE)
            ? (is_string($_COOKIE[$name])
                ? sanitize_text_field($_COOKIE[$name])
                : $_COOKIE[$name])
            : $fallback;
    }
}
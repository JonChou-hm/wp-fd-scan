<?php

namespace Builderius\Bundle\GraphQLBundle\Resolver;

use Builderius\GraphQL\Type\Definition\ResolveInfo;

class UrlParameterResolver extends AbstractLocalVarsAwareResolver
{
    protected string $fieldName = 'url_parameter';

    public function resolve(mixed $objectValue, array $args, $context, ResolveInfo $info): mixed
    {
        $args = $this->processArguments($args, $info->path);
        $name = $args['name'];
        $fallback = $args['fallback'] ?? null;

        return array_key_exists($name, $_GET) ? (is_string($_GET[$name]) ?
            sanitize_text_field($_GET[$name]) : $_GET[$name]) : $fallback;
    }
}
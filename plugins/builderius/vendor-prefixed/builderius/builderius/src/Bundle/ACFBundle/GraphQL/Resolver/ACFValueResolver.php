<?php

namespace Builderius\Bundle\ACFBundle\GraphQL\Resolver;

use Builderius\GraphQL\Type\Definition\ResolveInfo;

class ACFValueResolver extends AbstractACFValueResolver
{
    public function resolve(mixed $objectValue, array $args, $context, ResolveInfo $info): mixed
    {
        if (!isset($args['name'])) {
            return null;
        }
        if (!$this->isOption && !$objectValue->ID && !$objectValue->term_id && !$objectValue->comment_ID) {
            return null;
        }
        $args = $this->processArguments($args, $info->path);

        return get_field($args['name'], $this->getOwnerId($objectValue));
    }
}
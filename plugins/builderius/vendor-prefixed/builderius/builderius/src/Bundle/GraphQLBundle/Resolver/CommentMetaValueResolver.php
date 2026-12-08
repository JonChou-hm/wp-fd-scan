<?php

namespace Builderius\Bundle\GraphQLBundle\Resolver;

use Builderius\GraphQL\Type\Definition\ResolveInfo;

class CommentMetaValueResolver extends AbstractLocalVarsAwareResolver
{
    protected string $fieldName =  'meta_value';
    protected array $typeNames = ['Comment'];

    public function resolve(mixed $objectValue, array $args, $context, ResolveInfo $info): mixed
    {
        if (!isset($args['key'])) {
            return null;
        }
        $args = $this->processArguments($args, $info->path);

        /** @var \WP_Comment $objectValue */
        return get_comment_meta($objectValue->comment_ID, $args['key'], true);
    }
}
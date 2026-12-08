<?php

namespace Builderius\Bundle\GraphQLBundle\Resolver;

use Builderius\GraphQL\Type\Definition\ResolveInfo;

class CommentMetaResolver extends AbstractGraphQLFieldResolver
{
    protected string $fieldName =  'meta';
    protected array $typeNames = ['Comment'];


    public function resolve(mixed $objectValue, array $args, $context, ResolveInfo $info): array
    {
        /** @var \WP_Comment $objectValue */
        $array = get_comment_meta($objectValue->comment_ID, '', true);
        $values = [];
        foreach ($array as $key => $value) {
            $values[] = ['key' => $key, 'value' => reset($value)];
        }

        return $values;
    }
}
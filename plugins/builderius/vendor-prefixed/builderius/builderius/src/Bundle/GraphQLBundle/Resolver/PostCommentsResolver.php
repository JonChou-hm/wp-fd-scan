<?php


namespace Builderius\Bundle\GraphQLBundle\Resolver;

use Builderius\GraphQL\Type\Definition\ResolveInfo;

class PostCommentsResolver extends AbstractGraphQLFieldResolver
{
    protected string $fieldName = 'comments';
    protected array $typeNames = ['Post'];

    public function resolve(mixed $objectValue, array $args, $context, ResolveInfo $info): array
    {
        /** @var \WP_Post $objectValue */
        return get_comments(['post_id' => $objectValue->ID]);
    }
}
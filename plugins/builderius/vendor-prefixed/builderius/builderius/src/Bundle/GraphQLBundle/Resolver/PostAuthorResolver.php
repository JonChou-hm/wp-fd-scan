<?php

namespace Builderius\Bundle\GraphQLBundle\Resolver;

use Builderius\GraphQL\Type\Definition\ResolveInfo;

class PostAuthorResolver extends AbstractGraphQLFieldResolver
{
    protected string $fieldName = 'post_author';
    protected array $typeNames = ['Post'];

    public function resolve(mixed $objectValue, array $args, $context, ResolveInfo $info): mixed
    {
        $user = get_user_by('ID', $objectValue->post_author);
        if ($user instanceof \WP_User) {
            return $user;
        }

        return new \WP_User();
    }
}
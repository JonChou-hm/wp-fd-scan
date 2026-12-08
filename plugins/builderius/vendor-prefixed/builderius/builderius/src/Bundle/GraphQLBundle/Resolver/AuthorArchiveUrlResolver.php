<?php

namespace Builderius\Bundle\GraphQLBundle\Resolver;

use Builderius\GraphQL\Type\Definition\ResolveInfo;

class AuthorArchiveUrlResolver extends AbstractLocalVarsAwareResolver
{
    protected string $fieldName = 'author_archive_url';

    public function resolve(mixed $objectValue, array $args, $context, ResolveInfo $info): ?string
    {
        $args = $this->processArguments($args, $info->path);
        if (!isset($args['username'])) {
            return null;

        }
        $user = get_user_by('login', $args['username']);
        if ($user) {
            return get_author_posts_url($user->ID);
        }

        return null;
    }
}
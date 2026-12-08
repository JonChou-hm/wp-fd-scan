<?php

namespace Builderius\Bundle\GraphQLBundle\Resolver;

use Builderius\GraphQL\Type\Definition\ResolveInfo;

class PostUrlResolver extends AbstractLocalVarsAwareResolver
{
    protected string $fieldName = 'post_url';

    public function resolve(mixed $objectValue, array $args, $context, ResolveInfo $info): ?string
    {
        $args = $this->processArguments($args, $info->path);
        if (!isset($args['name'])) {
            return null;

        }
        $args = [
            'name'        => $args['name'],
            'post_type'   => 'post',
            'post_status' => 'publish',
            'numberposts' => 1
        ];

        $posts = get_posts($args);
        if (!empty($posts)) {
            $post = $posts[0];
            return get_permalink($post);
        }

        return null;
    }
}
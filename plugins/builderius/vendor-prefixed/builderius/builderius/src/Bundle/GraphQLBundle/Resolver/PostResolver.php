<?php

namespace Builderius\Bundle\GraphQLBundle\Resolver;

use Builderius\GraphQL\Type\Definition\ResolveInfo;

class PostResolver extends AbstractLocalVarsAwareResolver
{
    protected string $fieldName = 'post';

    public function resolve(mixed $objectValue, array $args, $context, ResolveInfo $info): ?\WP_Post
    {
        $args = $this->processArguments($args, $info->path);
        if (empty($args)) {
            $queriedObject = get_queried_object();

            if ($queriedObject instanceof \WP_Post) {
                return $queriedObject;
            } else {
                return null;
            }
        }
        if (!isset($args['identifier']) || $args['identifier'] === 'ID') {
            try{
                return get_post($args['value']);
            } catch (\Exception) {
                return null;
            }

        } elseif ($args['identifier'] === 'slug') {
            $wpQuery = new \WP_Query();
            $posts = $wpQuery->query(
                [
                    'name' => $args['value'],
                    'post_status' => get_post_stati()
                ]
            );
            if (!empty($posts)) {
                return $posts[0];
            } else {
                $posts = $wpQuery->query(
                    [
                        'pagename' => $args['value'],
                        'post_status' => get_post_stati()
                    ]
                );
                if (!empty($posts)) {
                    return $posts[0];
                } else {
                    return null;
                }
            }
        }

        return null;
    }
}
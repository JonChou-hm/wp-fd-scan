<?php

namespace Builderius\Bundle\GraphQLBundle\Resolver;

use Builderius\Bundle\TemplateBundle\Cache\BuilderiusRuntimeObjectCache;
use Builderius\GraphQL\Type\Definition\ResolveInfo;

class PostExcerptResolver extends AbstractGraphQLFieldResolver
{
    protected string $fieldName = 'post_excerpt';
    protected array $typeNames = ['Post'];

    private BuilderiusRuntimeObjectCache $cache;

    public function setCache(BuilderiusRuntimeObjectCache $cache): static
    {
        $this->cache = $cache;

        return $this;
    }

    /**
     * Same contract as PostContentResolver::resolve() — the global $post is
     * borrowed so `the_excerpt` callbacks resolve against the right post, and
     * handed back afterwards so a collection loop does not leave it parked on
     * its last item. See that method for why the leak reaches the page head.
     */
    public function resolve(mixed $objectValue, array $args, $context, ResolveInfo $info): mixed
    {
        if (isset($args['raw']) && $args['raw'] === true) {
            return $objectValue->post_excerpt;
        }

        /** @var \WP_Post $objectValue */
        $hadPost = array_key_exists('post', $GLOBALS);
        $previousPost = $hadPost ? $GLOBALS['post'] : null;
        $GLOBALS['post'] = $objectValue;
        try {
            $postExcerpt = $this->cache->get(sprintf('builderius_graphql_post_%d_excerpt', $objectValue->ID));
            if (false === $postExcerpt) {
                $this->cache->set('builderius_graphql_post_excerpt_resolving', true);
                $postExcerpt = str_replace(
                    ']]>', ']]&gt;',
                    apply_filters(
                        'the_excerpt',
                        get_the_excerpt(
                            $objectValue
                        )
                    )
                );
                $postExcerpt = wp_strip_all_tags($postExcerpt);
                if (str_ends_with($postExcerpt, '[&hellip;]')) {
                    $postExcerpt = substr($postExcerpt, 0, -strlen('[&hellip;]'));
                }
                $this->cache->set(sprintf('builderius_graphql_post_%d_excerpt', $objectValue->ID), $postExcerpt);
                $this->cache->delete('builderius_graphql_post_excerpt_resolving');
            }

            return $postExcerpt;
        } finally {
            if ($hadPost) {
                $GLOBALS['post'] = $previousPost;
            } else {
                unset($GLOBALS['post']);
            }
        }
    }
}

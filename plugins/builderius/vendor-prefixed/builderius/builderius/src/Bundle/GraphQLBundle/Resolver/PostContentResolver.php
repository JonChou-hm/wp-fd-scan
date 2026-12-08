<?php

namespace Builderius\Bundle\GraphQLBundle\Resolver;

use Builderius\Bundle\TemplateBundle\Cache\BuilderiusRuntimeObjectCache;
use Builderius\GraphQL\Type\Definition\ResolveInfo;

class PostContentResolver extends AbstractGraphQLFieldResolver
{
    protected string $fieldName = 'post_content';
    protected array $typeNames = ['Post'];

    private BuilderiusRuntimeObjectCache $cache;

    public function setCache(BuilderiusRuntimeObjectCache $cache): static
    {
        $this->cache = $cache;

        return $this;
    }

    /**
     * The global $post has to point at the post being rendered, because
     * `the_content` callbacks (shortcodes, ACF, page builders) read it rather
     * than the post handed to the filter. But it is WordPress's post, not ours:
     * a template that renders post_content for a collection walks the global
     * across every item and, without a restore, leaves it on whichever post the
     * loop happened to end on.
     *
     * That matters far outside this resolver. Builderius resolves its own data
     * from the main query, so nothing here breaks — but the head-time asset pass
     * (wp_assets_before_registration fires inside wp_enqueue_scripts, i.e. inside
     * wp_head) resolves data vars, so the loop can run BEFORE the head is
     * written. Anything reading the global afterwards — SEO plugins printing
     * schema and og: meta, get_previous_post()/get_next_post() in a template —
     * then reads the wrong post, and which wrong post it is shifts with the
     * loop's contents from one request to the next.
     *
     * Hence: set for the duration of the filter, restore unconditionally. The
     * restore also has to cover the cached branch, which sets the global just as
     * the uncached one does.
     */
    public function resolve(mixed $objectValue, array $args, $context, ResolveInfo $info): mixed
    {
        if (isset($args['raw']) && $args['raw'] === true) {
            return $objectValue->post_content;
        }

        /** @var \WP_Post $objectValue */
        $hadPost = array_key_exists('post', $GLOBALS);
        $previousPost = $hadPost ? $GLOBALS['post'] : null;
        $GLOBALS['post'] = $objectValue;
        try {
            $postContent = $this->cache->get(sprintf('builderius_graphql_post_%d_content', $objectValue->ID));
            if (false === $postContent) {
                $this->cache->set('builderius_graphql_post_content_resolving', true);
                $postContent = str_replace(
                    ']]>', ']]&gt;',
                    apply_filters(
                        'the_content',
                        get_the_content(
                            null,
                            false,
                            $objectValue
                        )
                    )
                );
                $this->cache->set(sprintf('builderius_graphql_post_%d_content', $objectValue->ID), $postContent);
                $this->cache->delete('builderius_graphql_post_content_resolving');
            }

            return $postContent;
        } finally {
            if ($hadPost) {
                $GLOBALS['post'] = $previousPost;
            } else {
                unset($GLOBALS['post']);
            }
        }
    }
}

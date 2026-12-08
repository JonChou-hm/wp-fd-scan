<?php

namespace Builderius\Bundle\TemplateBundle\Hook;

use Builderius\Bundle\GraphQLBundle\Executor\BuilderiusEntitiesGraphQLQueriesExecutorInterface;
use Builderius\Bundle\TemplateBundle\Cache\BuilderiusRuntimeObjectCache;
use Builderius\Bundle\TemplateBundle\Factory\BuilderiusTemplateFromPostFactory;
use Builderius\Bundle\TemplateBundle\Registration\BuilderiusTemplatePostType;
use Builderius\Swoop\Bundle\HookBundle\Model\AbstractFilter;


class AddEditLinkToPagesTableHook extends AbstractFilter
{
    private \WP_Query $wpQuery;
    private BuilderiusEntitiesGraphQLQueriesExecutorInterface $graphQLQueriesExecutor;

    private BuilderiusRuntimeObjectCache $cache;

    public function setWpQuery(\WP_Query $wpQuery): static
    {
        $this->wpQuery = $wpQuery;

        return $this;
    }

    public function setGraphQLQueriesExecutor(BuilderiusEntitiesGraphQLQueriesExecutorInterface $graphQLQueriesExecutor): static
    {
        $this->graphQLQueriesExecutor = $graphQLQueriesExecutor;

        return $this;
    }

    public function setCache(BuilderiusRuntimeObjectCache $cache): static
    {
        $this->cache = $cache;

        return $this;
    }

    /**
     * @inheritDoc
     */
    public function getFunction(...$args)
    {
        $actions = $args[0];
        /** @var \WP_Post $post */
        $post = $args[1];

        // Detect if the post is the Blog Index (Posts Page)
        /*$postsPageId = (int) get_option('page_for_posts');
        $isPostsPage = $postsPageId === $post->ID;
        if ($isPostsPage) {
            $templates = $this->cache->get('templates_for_posts_table');
            if (false === $templates) {
                // Fetch templates via GraphQL
                $queries = [
                    [
                        'name' => 'templates',
                        'query' => 'query {
                        templates(type: regular) {
                            id
                            apply_rules_config
                            builder_mode_link
                        }
                    }'
                    ]
                ];
                $results = $this->graphQLQueriesExecutor->execute($queries);
                $templates = $results['templates']['data']['templates'] ?? [];
                $this->cache->set('templates_for_posts_table', $templates);
            }

            foreach ($templates as $template) {
                $location = $template['apply_rules_config']['location'] ?? null;
                if (($isPostsPage && $location === 'home')) {
                    unset($template['apply_rules_config']);

                    $actions['edit_in_builderius'] = sprintf(
                        '<a href="%s">%s</a>',
                        esc_url($template['builder_mode_link']),
                        __('Edit with Builderius', 'builderius')
                    );

                    return $actions;
                }
            }
        }*/

        // Standard logic for regular pages and posts
        $templatesPosts = $this->wpQuery->query([
            'post_parent' => $post->ID,
            'post_type' => BuilderiusTemplatePostType::POST_TYPE,
            'post_status' => get_post_stati()
        ]);

        if (!empty($templatesPosts)) {
            $templatesPost = reset($templatesPosts);
                $actions['edit_in_builderius'] = sprintf(
                    '<a href="%s">%s</a>',
                    esc_url(BuilderiusTemplateFromPostFactory::generateBuilderModeLink($templatesPost)),
                    __('Edit with Builderius', 'builderius')
                );
        }

        return $actions;
    }
}

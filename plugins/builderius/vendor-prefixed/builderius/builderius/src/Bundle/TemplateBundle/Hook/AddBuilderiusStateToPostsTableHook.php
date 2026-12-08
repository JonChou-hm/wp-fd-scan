<?php

namespace Builderius\Bundle\TemplateBundle\Hook;

use Builderius\Bundle\GraphQLBundle\Executor\BuilderiusEntitiesGraphQLQueriesExecutorInterface;
use Builderius\Bundle\TemplateBundle\Cache\BuilderiusRuntimeObjectCache;
use Builderius\Bundle\TemplateBundle\Registration\BuilderiusTemplatePostType;
use Builderius\Swoop\Bundle\HookBundle\Model\AbstractFilter;

class AddBuilderiusStateToPostsTableHook extends AbstractFilter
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
        $postStates = $args[0];
        /** @var \WP_Post $post */
        $post = $args[1];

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
                    $postStates[] = 'Builderius';

                    return $postStates;
                }
            }
        }*/

        $childPosts = $this->wpQuery->query([
            'post_type' => BuilderiusTemplatePostType::POST_TYPE,
            'post_parent' => $post->ID,
            'posts_per_page' => 1,
        ]);

        if (!empty($childPosts)) {
            $postStates[] = 'Builderius';
        }

        return $postStates;
    }
}
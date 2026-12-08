<?php

namespace Builderius\Bundle\GraphQLBundle\Resolver;

use Builderius\GraphQL\Type\Definition\ResolveInfo;

class ArchivePostsQueryResolver extends AbstractPostsResolver
{
    protected string $fieldName = 'posts_query';
    protected array $typeNames = ['Archive'];

    /**
     * @throws \Exception
     */
    public function resolve(mixed $objectValue, array $args, $context, ResolveInfo $info): object
    {
        if (is_singular() || is_404()) {
            return (object)[
                'posts_count' => 0,
                'posts' => [],
                'facets' => [],
                'has_pagination' => false,
                'pagination' => (object)[
                    'current_page' => 0,
                    'total_pages' => 0,
                    'posts_per_page' => 0
                ]
            ];
        } else {
            $this->graphqlFacetsCache->delete('query_args');
            $this->graphqlFacetsCache->delete('facets_args');
            $this->graphqlFacetsCache->delete('submitted_facets');
            global $wp_query;
            $query_vars = $wp_query->query_vars;
            if ((empty($args['query'])) && (empty($args['facets']))) {
                $posts = $wp_query->posts ?: $wp_query->get_posts();

                return (object)[
                    'posts_count' => $wp_query->post_count,
                    'posts' => $posts,
                    'facets' => [],
                    'has_pagination' => ($wp_query->post_count > 0 && $wp_query->max_num_pages > 1),
                    'pagination' => (object)[
                        'current_page' => is_int($query_vars['paged']) && $query_vars['paged'] > 0 ?
                            $query_vars['paged'] : 1,
                        'total_pages' => $wp_query->max_num_pages ?: 1,
                        'posts_per_page' => $wp_query->get('posts_per_page') ?:
                            get_option('posts_per_page')
                    ]
                ];
            } else {
                $args = $this->processQueryArgs($args, $info->path);
                $defaults = $wp_query->fill_query_vars([]);
                $new_vars = array_filter($query_vars, function ($value, $key) use ($defaults) {
                    return !isset($defaults[$key]) || $defaults[$key] !== $value;
                }, ARRAY_FILTER_USE_BOTH);
                foreach ($args as $key => $value) {
                    $new_vars[$key] = $value;
                }
                if ((isset($args['posts_per_page']) || isset($args['posts_per_archive_page']))
                    && !isset($args['nopaging'])) {
                    unset($new_vars['nopaging']);
                }
                $wpQuery = new \WP_Query();
                $posts = $wpQuery->query($new_vars);
                $queryVars = $wpQuery->query_vars;

                return (object)[
                    'posts_count' => $wpQuery->post_count,
                    'posts' => $posts,
                    'facets' => [],
                    'has_pagination' => ($wpQuery->post_count > 0 && $wpQuery->max_num_pages > 1),
                    'pagination' => (object)[
                        'current_page' => is_int($queryVars['paged']) && $queryVars['paged'] > 0 ?
                            $queryVars['paged'] : 1,
                        'total_pages' => $wpQuery->max_num_pages ?: 1,
                        'posts_per_page' => $wpQuery->get('posts_per_page')?:
                            ($wp_query->get('posts_per_page')?:get_option('posts_per_page'))
                    ]
                ];
            }
        }
    }
}
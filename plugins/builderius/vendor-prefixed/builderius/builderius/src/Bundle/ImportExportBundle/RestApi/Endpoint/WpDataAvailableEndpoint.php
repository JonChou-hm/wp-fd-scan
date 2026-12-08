<?php

namespace Builderius\Bundle\ImportExportBundle\RestApi\Endpoint;

use Builderius\Bundle\BuilderBundle\Condition\UserIsBuilderiusDeveloper;
use Builderius\Bundle\GraphQLBundle\Executor\BuilderiusEntitiesGraphQLQueriesExecutorInterface;
use Builderius\Bundle\ImportExportBundle\Event\WpDataResponseEvent;
use Builderius\Swoop\Bundle\KernelBundle\EventDispatcher\EventDispatcher;
use Builderius\Swoop\Bundle\RestApiBundle\Endpoint\RestApiEndpointInterface;

class WpDataAvailableEndpoint implements RestApiEndpointInterface
{
    const NAMESPACE = 'builderius/v1';
    const REST_BASE = 'wp-data-available';

    public function __construct(
        private UserIsBuilderiusDeveloper $userIsBuilderiusDeveloperCondition,
        private BuilderiusEntitiesGraphQLQueriesExecutorInterface $graphQLQueriesExecutor,
        private EventDispatcher $eventDispatcher
    ) {
    }

    public function registerRoutes(): void
    {
        register_rest_route(self::NAMESPACE, '/' . self::REST_BASE, [
            [
                'methods' => \WP_REST_Server::READABLE,
                'callback' => [$this, 'getData'],
                'permission_callback' => [$this, 'permissionCheck'],
                'args' => [
                    'release_id' => [
                        'required' => false,
                        'type' => 'integer',
                        'sanitize_callback' => 'absint',
                    ],
                ],
            ],
        ]);
    }

    public function permissionCheck(): bool
    {
        return $this->userIsBuilderiusDeveloperCondition->evaluate() === true;
    }

    public function getData(\WP_REST_Request $request): \WP_REST_Response
    {
        $releaseId = $request->get_param('release_id');
        $templateBoundIds = $releaseId ? $this->getTemplateBoundIds((int)$releaseId) : [];

        $groups = [];

        $pageItems = $this->getPageItems();
        if (!empty($pageItems)) {
            $groups['pages'] = [
                'label' => __('Pages', 'builderius'),
                'sort_order' => 10,
                'locked_badge' => __('Required', 'builderius'),
                'template_bound_ids' => $templateBoundIds['pages'] ?? [],
                'items' => $pageItems,
            ];
        }

        $postItems = $this->getPostItems();
        if (!empty($postItems)) {
            $groups['posts'] = [
                'label' => __('Blog Posts', 'builderius'),
                'sort_order' => 20,
                'locked_badge' => __('Required', 'builderius'),
                'template_bound_ids' => $templateBoundIds['posts'] ?? [],
                'items' => $postItems,
            ];
        }

        $categoryItems = $this->getCategoryItems();
        if (!empty($categoryItems)) {
            $groups['categories'] = [
                'label' => __('Categories', 'builderius'),
                'sort_order' => 40,
                'items' => $categoryItems,
            ];
        }

        foreach ($this->getCustomTaxonomyTermGroups() as $groupKey => $group) {
            $groups[$groupKey] = $group;
        }

        $menuItems = $this->getMenuItems();
        if (!empty($menuItems)) {
            $groups['menus'] = [
                'label' => __('Navigation Menus', 'builderius'),
                'sort_order' => 50,
                'items' => $menuItems,
            ];
        }

        $optionItems = $this->getOptionItems();
        if (!empty($optionItems)) {
            $groups['options'] = [
                'label' => __('WP Settings', 'builderius'),
                'sort_order' => 60,
                'group_type' => 'options',
                'items' => $optionItems,
            ];
        }

        $event = new WpDataResponseEvent($groups, ['release_id' => $releaseId]);
        $this->eventDispatcher->dispatch($event, 'builderius_wp_data_available');
        $groups = $event->getData();

        return new \WP_REST_Response(['groups' => $groups]);
    }

    private function getPageItems(): array
    {
        $pages = get_posts([
            'post_type' => 'page',
            'post_status' => ['publish', 'draft', 'private'],
            'numberposts' => -1,
        ]);

        $pagesWithTemplates = $this->getPagesWithDedicatedTemplates();

        $result = [];
        foreach ($pages as $page) {
            $item = [
                'id' => $page->ID,
                'title' => $page->post_title,
                'meta' => $page->post_name,
            ];
            if (in_array($page->ID, $pagesWithTemplates, true)) {
                $item['badge'] = __('Has Builderius page', 'builderius');
            }
            $result[] = $item;
        }

        return $result;
    }

    private function getPagesWithDedicatedTemplates(): array
    {
        $templatePosts = get_posts([
            'post_type' => 'builderius_template',
            'post_status' => 'any',
            'numberposts' => -1,
        ]);

        $pageIds = [];
        foreach ($templatePosts as $templatePost) {
            $attributes = get_post_meta($templatePost->ID, 'attributes', true);
            if (is_string($attributes)) {
                $attributes = json_decode($attributes, true);
            }
            if (!is_array($attributes)) {
                continue;
            }

            $rules = $attributes['apply_rules_config']['conditions']['rules'] ?? [];
            $this->extractPageIdsFromRules($rules, $pageIds);
        }

        return $pageIds;
    }

    private function getPostItems(): array
    {
        $posts = get_posts([
            'post_type' => 'post',
            'post_status' => 'publish',
            'numberposts' => -1,
        ]);

        $result = [];
        foreach ($posts as $post) {
            $categories = wp_get_post_categories($post->ID, ['fields' => 'slugs']);
            $catList = is_array($categories) ? $categories : [];

            $item = [
                'id' => $post->ID,
                'title' => $post->post_title,
            ];
            if (!empty($catList)) {
                $item['meta'] = implode(', ', $catList);
            }
            if (has_post_thumbnail($post->ID)) {
                $item['badge'] = __('Has image', 'builderius');
            }
            $result[] = $item;
        }

        return $result;
    }

    private function getCategoryItems(): array
    {
        $categories = get_categories([
            'hide_empty' => false,
        ]);

        $result = [];
        foreach ($categories as $category) {
            if ($category->slug === 'uncategorized') {
                continue;
            }
            $item = [
                'id' => $category->term_id,
                'title' => $category->name,
                'meta' => $category->slug,
            ];
            if ($category->count > 0) {
                $item['badge'] = sprintf(
                    '%d %s',
                    $category->count,
                    _n('post', 'posts', $category->count, 'builderius')
                );
            }
            $result[] = $item;
        }

        return $result;
    }

    /**
     * Build one selection group per non-builtin public taxonomy that has terms.
     * Keyed `tax_terms_<taxonomy>`. Built-in category/post_tag are excluded
     * (categories handled by their own group).
     *
     * @return array<string, array>
     */
    private function getCustomTaxonomyTermGroups(): array
    {
        $groups = [];
        $taxonomies = get_taxonomies(['public' => true, '_builtin' => false], 'objects');

        foreach ($taxonomies as $taxonomy) {
            $terms = get_terms([
                'taxonomy' => $taxonomy->name,
                'hide_empty' => false,
            ]);
            if (is_wp_error($terms) || empty($terms)) {
                continue;
            }

            $items = [];
            foreach ($terms as $term) {
                $item = [
                    'id' => $term->term_id,
                    'title' => $term->name,
                    'meta' => $term->slug,
                ];
                if ($term->count > 0) {
                    $item['badge'] = sprintf(
                        '%d %s',
                        $term->count,
                        _n('post', 'posts', $term->count, 'builderius')
                    );
                }
                $items[] = $item;
            }

            $groups['tax_terms_' . $taxonomy->name] = [
                'label' => $taxonomy->labels->name,
                'sort_order' => 45,
                'items' => $items,
            ];
        }

        return $groups;
    }

    private function getMenuItems(): array
    {
        $menus = wp_get_nav_menus();

        $result = [];
        foreach ($menus as $menu) {
            $items = wp_get_nav_menu_items($menu->term_id);
            $count = is_array($items) ? count($items) : 0;
            $result[] = [
                'id' => $menu->term_id,
                'title' => $menu->name,
                'badge' => sprintf(
                    '%d %s',
                    $count,
                    _n('item', 'items', $count, 'builderius')
                ),
            ];
        }

        return $result;
    }

    private function getOptionItems(): array
    {
        $result = [];

        $showOnFront = get_option('show_on_front', 'posts');
        if ($showOnFront === 'page') {
            $frontPageId = (int)get_option('page_on_front');
            if ($frontPageId) {
                $frontPage = get_post($frontPageId);
                if ($frontPage) {
                    $result[] = [
                        'id' => 'page_on_front',
                        'title' => __('Front page', 'builderius'),
                        'meta' => $frontPage->post_title,
                    ];
                }
            }

            $postsPageId = (int)get_option('page_for_posts');
            if ($postsPageId) {
                $postsPage = get_post($postsPageId);
                if ($postsPage) {
                    $result[] = [
                        'id' => 'page_for_posts',
                        'title' => __('Posts page', 'builderius'),
                        'meta' => $postsPage->post_title,
                    ];
                }
            }
        }

        $permalinkStructure = get_option('permalink_structure', '');
        if (!empty($permalinkStructure)) {
            $result[] = [
                'id' => 'permalink_structure',
                'title' => __('Permalink structure', 'builderius'),
                'meta' => $permalinkStructure,
            ];
        }

        return $result;
    }

    private function getTemplateBoundIds(int $releaseId): array
    {
        $result = ['posts' => [], 'pages' => []];

        $queries = [
            [
                'name' => 'release',
                'query' => 'query {
                    release(id: ' . $releaseId . ') {
                        sub_modules {
                            type
                            attributes
                        }
                    }
                }'
            ]
        ];

        $queryResults = $this->graphQLQueriesExecutor->execute($queries);
        $subModules = $queryResults['release']['data']['release']['sub_modules'] ?? [];

        foreach ($subModules as $subModule) {
            $type = $subModule['type'] ?? '';
            if ($type === 'page') {
                $key = 'pages';
            } elseif ($type === 'post') {
                $key = 'posts';
            } else {
                continue;
            }

            $rules = $subModule['attributes']['apply_rules_config']['conditions']['rules'] ?? [];
            $ids = [];
            $this->extractPageIdsFromRules($rules, $ids);

            foreach ($ids as $id) {
                if (!in_array($id, $result[$key], true)) {
                    $result[$key][] = $id;
                }
            }
        }

        return $result;
    }

    private function extractPageIdsFromRules(array $rules, array &$pageIds): void
    {
        foreach ($rules as $rule) {
            if (isset($rule['name']) && in_array($rule['name'], ['page_with_id', 'blog_post_with_id', 'post_id'], true) && isset($rule['value'])) {
                $pageIds[] = (int)$rule['value'];
            }
            if (isset($rule['rules']) && is_array($rule['rules'])) {
                $this->extractPageIdsFromRules($rule['rules'], $pageIds);
            }
        }
    }
}

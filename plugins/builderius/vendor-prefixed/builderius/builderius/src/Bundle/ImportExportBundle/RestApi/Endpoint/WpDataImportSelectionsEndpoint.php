<?php

namespace Builderius\Bundle\ImportExportBundle\RestApi\Endpoint;

use Builderius\Bundle\BuilderBundle\Condition\UserIsBuilderiusDeveloper;
use Builderius\Bundle\ImportExportBundle\Event\WpDataResponseEvent;
use Builderius\Swoop\Bundle\KernelBundle\EventDispatcher\EventDispatcher;
use Builderius\Swoop\Bundle\RestApiBundle\Endpoint\RestApiEndpointInterface;

class WpDataImportSelectionsEndpoint implements RestApiEndpointInterface
{
    const NAMESPACE = 'builderius/v1';
    const REST_BASE = 'wp-data-import-selections';

    public function __construct(
        private UserIsBuilderiusDeveloper $userIsBuilderiusDeveloperCondition,
        private EventDispatcher $eventDispatcher
    ) {
    }

    public function registerRoutes(): void
    {
        register_rest_route(self::NAMESPACE, '/' . self::REST_BASE, [
            [
                'methods' => \WP_REST_Server::READABLE,
                'callback' => [$this, 'getSelections'],
                'permission_callback' => [$this, 'permissionCheck'],
                'args' => [
                    'release_id' => [
                        'required' => true,
                        'type' => 'integer',
                        'sanitize_callback' => 'absint',
                    ],
                ],
            ],
            [
                'methods' => \WP_REST_Server::CREATABLE,
                'callback' => [$this, 'storeSelections'],
                'permission_callback' => [$this, 'permissionCheck'],
            ],
        ]);
    }

    public function permissionCheck(): bool
    {
        return $this->userIsBuilderiusDeveloperCondition->evaluate() === true;
    }

    /**
     * GET — read wp_data from release, return per-item detail with site cross-reference.
     */
    public function getSelections(\WP_REST_Request $request): \WP_REST_Response
    {
        $releaseId = (int)$request->get_param('release_id');
        $wpDataJson = get_post_meta($releaseId, 'wp_data', true);

        if (empty($wpDataJson)) {
            return new \WP_REST_Response([
                'has_wp_data' => false,
                'groups' => [],
            ]);
        }

        $wpData = json_decode($wpDataJson, true);
        if (!is_array($wpData) || empty($wpData)) {
            return new \WP_REST_Response([
                'has_wp_data' => false,
                'groups' => [],
            ]);
        }

        // Detect template-bound slugs from release sub_modules
        $templateBoundSlugs = $this->getTemplateBoundSlugs($releaseId);

        $groups = [];

        // Posts (type=post)
        if (!empty($wpData['posts'])) {
            $postItems = [];
            $pageItems = [];
            foreach ($wpData['posts'] as $postData) {
                $postType = $postData['post_type'] ?? 'post';
                $slug = $postData['post_name'] ?? '';
                $title = $postData['post_title'] ?? $slug;

                $item = [
                    'slug' => $slug,
                    'title' => $title,
                    'type' => $postType,
                ];

                if ($postType === 'page') {
                    $existingPage = get_page_by_path($slug, OBJECT, 'page');
                    $item['exists_on_site'] = $existingPage !== null;
                    $item['template_bound'] = in_array($slug, $templateBoundSlugs['pages'] ?? [], true);
                    $pageItems[] = $item;
                } else {
                    $existingPost = get_page_by_path($slug, OBJECT, 'post');
                    $item['exists_on_site'] = $existingPost !== null;
                    $item['template_bound'] = in_array($slug, $templateBoundSlugs['posts'] ?? [], true);
                    $postItems[] = $item;
                }
            }

            if (!empty($pageItems)) {
                $groups['pages'] = [
                    'label' => __('Pages', 'builderius'),
                    'supports_clear' => true,
                    'clear_warning' => __('All existing pages on this site will be deleted before import.', 'builderius'),
                    'locked_badge' => __('Required', 'builderius'),
                    'items' => $pageItems,
                ];
            }
            if (!empty($postItems)) {
                $groups['posts'] = [
                    'label' => __('Blog Posts', 'builderius'),
                    'supports_clear' => true,
                    'clear_warning' => __('All existing blog posts on this site will be deleted before import.', 'builderius'),
                    'locked_badge' => __('Required', 'builderius'),
                    'items' => $postItems,
                ];
            }
        }

        // Categories
        if (!empty($wpData['categories'])) {
            $categoryItems = [];
            foreach ($wpData['categories'] as $catData) {
                $slug = $catData['slug'] ?? '';
                $existing = get_category_by_slug($slug);
                $categoryItems[] = [
                    'slug' => $slug,
                    'title' => $catData['name'] ?? $slug,
                    'exists_on_site' => $existing !== false,
                ];
            }
            $groups['categories'] = [
                'label' => __('Categories', 'builderius'),
                'supports_clear' => true,
                'clear_warning' => __('All existing categories (except Uncategorized) will be deleted before import.', 'builderius'),
                'items' => $categoryItems,
            ];
        }

        // Custom taxonomy terms — one group per taxonomy in the release data
        if (!empty($wpData['taxonomies']) && is_array($wpData['taxonomies'])) {
            foreach ($wpData['taxonomies'] as $taxonomy => $terms) {
                if (!is_array($terms) || empty($terms)) {
                    continue;
                }

                $taxonomyObject = get_taxonomy($taxonomy);
                $label = $taxonomyObject ? $taxonomyObject->labels->name : $taxonomy;

                $termItems = [];
                foreach ($terms as $termData) {
                    $slug = $termData['slug'] ?? '';
                    $existing = $slug ? get_term_by('slug', $slug, $taxonomy) : false;
                    $termItems[] = [
                        'slug' => $slug,
                        'title' => $termData['name'] ?? $slug,
                        'exists_on_site' => $existing !== false && $existing !== null,
                    ];
                }

                $groups['tax_terms_' . $taxonomy] = [
                    'label' => $label,
                    'supports_clear' => true,
                    'clear_warning' => sprintf(
                        /* translators: %s: taxonomy plural label */
                        __('All existing %s on this site will be deleted before import.', 'builderius'),
                        strtolower($label)
                    ),
                    'items' => $termItems,
                ];
            }
        }

        // Menus
        if (!empty($wpData['menu'])) {
            $menuItems = [];
            foreach ($wpData['menu'] as $menuName => $items) {
                $existing = wp_get_nav_menu_object($menuName);
                $itemCount = is_array($items) ? count($items) : 0;
                $menuItems[] = [
                    'slug' => $menuName,
                    'title' => $menuName,
                    'meta' => sprintf(_n('%d item', '%d items', $itemCount, 'builderius'), $itemCount),
                    'item_count' => $itemCount,
                    'exists_on_site' => $existing !== false,
                ];
            }
            $groups['menus'] = [
                'label' => __('Navigation Menus', 'builderius'),
                'identifier_field' => 'slug',
                'supports_clear' => true,
                'clear_warning' => __('All existing navigation menus will be deleted before import.', 'builderius'),
                'items' => $menuItems,
            ];
        }

        // Options — each wp_option as a separate item
        if (!empty($wpData['options'])) {
            $optionItems = [];

            if (!empty($wpData['options']['page_on_front'])) {
                $slug = $wpData['options']['page_on_front'];
                $existingPage = get_page_by_path($slug, OBJECT, 'page');
                $optionItems[] = [
                    'slug' => 'page_on_front',
                    'title' => __('Front page', 'builderius'),
                    'meta' => $slug,
                    'exists_on_site' => $existingPage !== null,
                ];
            }

            if (!empty($wpData['options']['page_for_posts'])) {
                $slug = $wpData['options']['page_for_posts'];
                $existingPage = get_page_by_path($slug, OBJECT, 'page');
                $optionItems[] = [
                    'slug' => 'page_for_posts',
                    'title' => __('Posts page', 'builderius'),
                    'meta' => $slug,
                    'exists_on_site' => $existingPage !== null,
                ];
            }

            if (!empty($wpData['options']['permalink_structure'])) {
                $structure = $wpData['options']['permalink_structure'];
                $currentStructure = get_option('permalink_structure', '');
                $optionItems[] = [
                    'slug' => 'permalink_structure',
                    'title' => __('Permalink structure', 'builderius'),
                    'meta' => $structure,
                    'exists_on_site' => $currentStructure === $structure,
                ];
            }

            if (!empty($optionItems)) {
                $groups['options'] = [
                    'label' => __('WP Settings', 'builderius'),
                    'group_type' => 'options',
                    'items' => $optionItems,
                ];
            }
        }

        $event = new WpDataResponseEvent($groups, [
            'release_id' => $releaseId,
            'wp_data' => $wpData,
            'template_bound_slugs' => $templateBoundSlugs,
        ]);
        $this->eventDispatcher->dispatch($event, 'builderius_wp_data_import_groups');
        $groups = $event->getData();

        return new \WP_REST_Response([
            'has_wp_data' => true,
            'groups' => $groups,
        ]);
    }

    /**
     * POST — store user selections before mutation.
     */
    public function storeSelections(\WP_REST_Request $request): \WP_REST_Response
    {
        $body = $request->get_json_params();

        $rawSelections = is_array($body['selections'] ?? null) ? $body['selections'] : [];
        $rawClearExisting = is_array($body['clear_existing'] ?? null) ? $body['clear_existing'] : [];

        // Sanitize: selections values must be arrays, clear_existing values must be booleans
        $sanitizedSelections = [];
        foreach ($rawSelections as $key => $value) {
            $sanitizedSelections[$key] = is_array($value) ? $value : [];
        }

        $sanitizedClearExisting = [];
        foreach ($rawClearExisting as $key => $value) {
            $sanitizedClearExisting[$key] = !empty($value);
        }

        $data = [
            'selections' => $sanitizedSelections,
            'clear_existing' => $sanitizedClearExisting,
        ];

        $event = new WpDataResponseEvent($data, ['body' => $body]);
        $this->eventDispatcher->dispatch($event, 'builderius_wp_data_import_store');
        $data = $event->getData();

        update_option('builderius_wp_data_import_selections', $data);

        return new \WP_REST_Response(['success' => true]);
    }

    /**
     * Detect which post/page slugs are referenced in release sub_module apply_rules_config.
     */
    private function getTemplateBoundSlugs(int $releaseId): array
    {
        $result = ['posts' => [], 'pages' => []];

        $subModulePosts = get_posts([
            'post_parent' => $releaseId,
            'post_type' => 'builderius_dsm',
            'posts_per_page' => -1,
            'post_status' => 'any',
        ]);

        foreach ($subModulePosts as $subModulePost) {
            $attributesJson = get_post_meta($subModulePost->ID, 'attributes', true);
            if (empty($attributesJson)) {
                continue;
            }

            $attributes = json_decode($attributesJson, true);
            if (!is_array($attributes)) {
                continue;
            }

            $applyRules = $attributes['apply_rules_config'] ?? [];

            // Check for slug-based reference (from imported releases)
            if (isset($applyRules['reference'])) {
                $ref = $applyRules['reference'];
                if (isset($ref['type'], $ref['slug'])) {
                    $key = $this->getTemplateBoundKey($ref['type']);
                    if (!isset($result[$key])) {
                        $result[$key] = [];
                    }
                    if (!in_array($ref['slug'], $result[$key], true)) {
                        $result[$key][] = $ref['slug'];
                    }
                }
                continue;
            }

            // Check for ID-based conditions (from local releases)
            $rules = $applyRules['conditions']['rules'] ?? [];
            $this->extractBoundSlugsFromRules($rules, $result);
        }

        return $result;
    }

    private function extractBoundSlugsFromRules(array $rules, array &$result): void
    {
        foreach ($rules as $rule) {
            if (isset($rule['name']) && in_array($rule['name'], ['page_with_id', 'blog_post_with_id', 'post_id'], true) && isset($rule['value'])) {
                $post = get_post((int)$rule['value']);
                if ($post) {
                    $key = $this->getTemplateBoundKey($post->post_type);
                    if (!isset($result[$key])) {
                        $result[$key] = [];
                    }
                    if (!in_array($post->post_name, $result[$key], true)) {
                        $result[$key][] = $post->post_name;
                    }
                }
            }
            if (isset($rule['rules']) && is_array($rule['rules'])) {
                $this->extractBoundSlugsFromRules($rule['rules'], $result);
            }
        }
    }

    /**
     * Map post type to template_bound_slugs key.
     * Built-in types get pluralized keys; CPTs use their slug as-is.
     */
    private function getTemplateBoundKey(string $postType): string
    {
        return match ($postType) {
            'page' => 'pages',
            'post' => 'posts',
            default => $postType,
        };
    }
}

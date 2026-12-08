<?php

namespace Builderius\Bundle\StarterBundle\RestApi\Endpoint;

use Builderius\Bundle\BuilderBundle\Condition\UserIsBuilderiusDeveloper;
use Builderius\Bundle\StarterBundle\Provider\BuilderiusStartersProviderInterface;
use Builderius\Swoop\Bundle\RestApiBundle\Endpoint\RestApiEndpointInterface;

class StarterWpDataEndpoint implements RestApiEndpointInterface
{
    const NAMESPACE = 'builderius/v1';
    const REST_BASE = 'starter-wp-data';

    public function __construct(
        private UserIsBuilderiusDeveloper $userIsBuilderiusDeveloperCondition,
        private BuilderiusStartersProviderInterface $startersProvider
    ) {
    }

    public function registerRoutes(): void
    {
        register_rest_route(self::NAMESPACE, '/' . self::REST_BASE, [
            [
                'methods' => \WP_REST_Server::READABLE,
                'callback' => [$this, 'getWpData'],
                'permission_callback' => [$this, 'permissionCheck'],
                'args' => [
                    'name' => [
                        'required' => true,
                        'type' => 'string',
                        'sanitize_callback' => 'sanitize_text_field',
                    ],
                ],
            ],
        ]);
    }

    public function permissionCheck(): bool
    {
        return $this->userIsBuilderiusDeveloperCondition->evaluate() === true;
    }

    public function getWpData(\WP_REST_Request $request): \WP_REST_Response
    {
        $starterName = $request->get_param('name');
        $starter = $this->startersProvider->getStarter($starterName);

        if (!$starter) {
            return new \WP_REST_Response(['message' => 'Invalid starter name.'], 404);
        }

        $releaseUrl = $starter->getReleaseUrl();
        if (empty($releaseUrl) || !file_exists($releaseUrl)) {
            return new \WP_REST_Response([
                'has_wp_data' => false,
                'groups' => [],
            ]);
        }

        $tempDir = wp_get_upload_dir()['basedir'] . '/builderius/temp/starter-wp-data-' . uniqid();
        $filesystem = $this->getFileSystem();
        $filesystem->mkdir($tempDir);

        try {
            $wpData = $this->extractWpDataFromZip($releaseUrl, $tempDir, $filesystem);
            $releaseConfig = $this->extractReleaseConfigFromZip($releaseUrl, $tempDir, $filesystem);
        } finally {
            $filesystem->rmdir($tempDir, true);
        }

        if (empty($wpData) || !is_array($wpData)) {
            return new \WP_REST_Response([
                'has_wp_data' => false,
                'groups' => [],
            ]);
        }

        $templateBoundSlugs = $this->getTemplateBoundSlugs($releaseConfig);
        $groups = $this->buildGroups($wpData, $templateBoundSlugs);

        return new \WP_REST_Response([
            'has_wp_data' => true,
            'groups' => $groups,
        ]);
    }

    private function extractWpDataFromZip(string $zipPath, string $tempDir, \WP_Filesystem_Base $filesystem): ?array
    {
        $zip = new \ZipArchive();
        if ($zip->open($zipPath) !== true) {
            return null;
        }

        $extracted = $zip->extractTo($tempDir, ['release_data.json']);
        $zip->close();

        if (!$extracted || !$filesystem->exists($tempDir . '/release_data.json')) {
            return null;
        }

        $content = file_get_contents($tempDir . '/release_data.json');
        if (false === $content) {
            return null;
        }

        return json_decode($content, true);
    }

    private function extractReleaseConfigFromZip(string $zipPath, string $tempDir, \WP_Filesystem_Base $filesystem): ?array
    {
        $zip = new \ZipArchive();
        if ($zip->open($zipPath) !== true) {
            return null;
        }

        $extracted = $zip->extractTo($tempDir, ['release_config.json']);
        $zip->close();

        if (!$extracted || !$filesystem->exists($tempDir . '/release_config.json')) {
            return null;
        }

        $content = file_get_contents($tempDir . '/release_config.json');
        if (false === $content) {
            return null;
        }

        return json_decode($content, true);
    }

    private function getTemplateBoundSlugs(?array $releaseConfig): array
    {
        $result = ['posts' => [], 'pages' => []];

        if (empty($releaseConfig) || empty($releaseConfig['sub_modules'])) {
            return $result;
        }

        foreach ($releaseConfig['sub_modules'] as $subModule) {
            $applyRules = $subModule['attributes']['apply_rules_config'] ?? [];

            if (isset($applyRules['reference'])) {
                $ref = $applyRules['reference'];
                if (isset($ref['type'], $ref['slug'])) {
                    $key = $ref['type'] === 'page' ? 'pages' : 'posts';
                    if (!in_array($ref['slug'], $result[$key], true)) {
                        $result[$key][] = $ref['slug'];
                    }
                }
            }
        }

        return $result;
    }

    private function buildGroups(array $wpData, array $templateBoundSlugs): array
    {
        $groups = [];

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

        if (!empty($wpData['menu'])) {
            $menuItems = [];
            foreach ($wpData['menu'] as $menuName => $items) {
                $existing = wp_get_nav_menu_object($menuName);
                $itemCount = is_array($items) ? count($items) : 0;
                $menuItems[] = [
                    'slug' => $menuName,
                    'title' => $menuName,
                    'meta' => sprintf(_n('%d item', '%d items', $itemCount, 'builderius'), $itemCount),
                    'exists_on_site' => $existing !== false,
                ];
            }
            $groups['menus'] = [
                'label' => __('Navigation Menus', 'builderius'),
                'supports_clear' => true,
                'clear_warning' => __('All existing navigation menus will be deleted before import.', 'builderius'),
                'items' => $menuItems,
            ];
        }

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

            if (!empty($optionItems)) {
                $groups['options'] = [
                    'label' => __('WP Settings', 'builderius'),
                    'group_type' => 'options',
                    'items' => $optionItems,
                ];
            }
        }

        return $groups;
    }

    private static function getFileSystem(): \WP_Filesystem_Base
    {
        global $wp_filesystem;

        if (!$wp_filesystem) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
            WP_Filesystem();
        }

        return $wp_filesystem;
    }
}

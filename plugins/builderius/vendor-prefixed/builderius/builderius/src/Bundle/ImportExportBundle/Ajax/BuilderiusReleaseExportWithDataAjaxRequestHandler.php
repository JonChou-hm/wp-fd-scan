<?php

namespace Builderius\Bundle\ImportExportBundle\Ajax;

use Builderius\Bundle\GraphQLBundle\Executor\BuilderiusEntitiesGraphQLQueriesExecutorInterface;
use Builderius\Bundle\ImportExportBundle\Converter\ImportExportPostContentAttachmentConverter;
use Builderius\Bundle\ImportExportBundle\Provider\ImportExportAttachmentConvertersProviderInterface;
use Builderius\Bundle\ImportExportBundle\Provider\ImportExportCptConfigProvidersProviderInterface;
use Builderius\Bundle\ImportExportBundle\Event\WpDataResponseEvent;
use Builderius\Bundle\TemplateBundle\Converter\ConfigToHierarchicalConfigConverter;
use Builderius\Swoop\Bundle\KernelBundle\EventDispatcher\EventDispatcher;
use Builderius\Swoop\Bundle\RequestBundle\Handler\RequestHandlerInterface;
use Builderius\Symfony\Component\Filesystem\Filesystem;
use Builderius\Bundle\ImportExportBundle\Converter\PostMetaValueNormalizer;

class BuilderiusReleaseExportWithDataAjaxRequestHandler implements RequestHandlerInterface
{
    use RequiresBuilderiusDeveloper;

    const ACTION_NAME = 'builderius_release_export_with_data';
    const CONFIG_FILENAME = 'release_config.json';
    const DATA_FILENAME = 'release_data.json';

    private \ZipArchive $zip;

    /**
     * Excluded internal post meta keys
     */
    private const EXCLUDED_META_KEYS = [
        '_edit_lock',
        '_edit_last',
        '_wp_old_slug',
        '_wp_page_template',
        '_thumbnail_id',
    ];

    public function __construct(
        private BuilderiusEntitiesGraphQLQueriesExecutorInterface $graphQLQueriesExecutor,
        private ImportExportAttachmentConvertersProviderInterface $ieAttachmentConvertersProvider,
        private ImportExportPostContentAttachmentConverter $postContentConverter,
        private ImportExportCptConfigProvidersProviderInterface $cptConfigProvider,
        private EventDispatcher $eventDispatcher
    ) {
    }

    public function getActionName(): string
    {
        return self::ACTION_NAME;
    }

    public function isAjax(): bool
    {
        return true;
    }

    public function isPrivileged(): bool
    {
        return true;
    }

    public function handle(): void
    {
        check_ajax_referer('builderius_ajax_nonce', 'nonce');
        $this->assertBuilderiusDeveloper();

        if (!isset($_POST['id'])) {
            wp_send_json(['message' => __('missing required parameter "id"', 'builderius')], 400);
        }

        $keepWpData = !empty($_POST['keep_wp_data']);
        $wpDataSelections = isset($_POST['wp_data']) ? json_decode(stripslashes($_POST['wp_data']), true) : [];

        // Execute the same GraphQL query as the base export handler
        $queries = [
            [
                'name' => 'release',
                'query' => 'query {
                    release(id: ' . (int)$_POST['id'] . ') {
                        version
                        tags
                        description
                        sub_modules {
                            name
                            type
                            technology
                            entity_type
                            attributes
                            content_config
                        }
                    }
                }'
            ]
        ];
        $results = $this->graphQLQueriesExecutor->execute($queries);
        $releaseData = $results['release']['data']['release'];

        if (in_array('auto', $releaseData['tags'])) {
            $releaseData['tags'] = array_values(array_filter($releaseData['tags'], function ($item) {
                return $item !== 'auto';
            }));
        }

        if ($releaseData) {
            $this->createZip((int)$_POST['id'], (array)$releaseData, $wpDataSelections, $keepWpData);
        }
    }

    /**
     * Build a release ZIP file with WP data included and return its path.
     *
     * @param array $wpDataSelections User-selected WP data items (categories, posts, menus, etc.)
     * @param bool  $keepWpData       When true, re-export existing wp_data from release post meta.
     * @return string|\WP_Error  Path to the ZIP file, or WP_Error on failure.
     */
    public function buildZipFile(int $releaseId, array $releaseData, array $wpDataSelections = [], bool $keepWpData = false)
    {
        if (!class_exists('ZipArchive')) {
            return new \WP_Error('Export failed', esc_html__('ZipArchive class is not installed on your server.', 'builderius'));
        }

        $this->zip = new \ZipArchive();
        $uploadDir = wp_get_upload_dir()['basedir'];
        $builderiusDir = $uploadDir . '/builderius';

        if (!file_exists($builderiusDir)) {
            wp_mkdir_p($builderiusDir);
        }

        $exportPath = $builderiusDir . sprintf('/release_export_%d.zip', $releaseId);
        $openZip = $this->zip->open($exportPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);

        if (true !== $openZip) {
            return new \WP_Error(
                'Export failed',
                sprintf(esc_html__('Could not create the export file in %s', 'builderius'), $exportPath)
            );
        }

        $templatePageData = [];
        $templatePageSlugs = [];
        $supportedTypes = array_merge(['page', 'post'], $this->cptConfigProvider->getAllRegisteredPostTypes());
        foreach ($releaseData['sub_modules'] as $k => $subModule) {
            $config = is_array($subModule['content_config']) ? $subModule['content_config'] : [];
            $releaseData['sub_modules'][$k]['content_config'] = $this->addImages($config);

            $pageData = $this->getPageData($subModule, $keepWpData, $supportedTypes);
            if (!empty($pageData)) {
                $templatePageData = array_merge($templatePageData, $pageData);
                foreach ($pageData as $pd) {
                    $templatePageSlugs[] = $pd['post_name'];
                }
                $releaseData['sub_modules'][$k]['attributes']['apply_rules_config'] = $subModule['attributes']['apply_rules_config'];
            }
        }

        $configJson = wp_json_encode($releaseData, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_IGNORE);
        if ($configJson === false) {
            $this->zip->close();
            return new \WP_Error('Export failed', esc_html__('Failed to encode release configuration to JSON.', 'builderius'));
        }
        $this->zip->addFromString(self::CONFIG_FILENAME, $configJson);

        if ($keepWpData) {
            $releaseDataContent = $this->getExistingWpData($releaseId);
        } else {
            $releaseDataContent = $this->buildReleaseData($wpDataSelections, $templatePageData, $templatePageSlugs);
        }

        if (!empty($releaseDataContent)) {
            $releaseDataContent['source_site_url'] = untrailingslashit(get_site_url());
            $dataJson = wp_json_encode($releaseDataContent, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_IGNORE);
            if ($dataJson !== false) {
                $this->zip->addFromString(self::DATA_FILENAME, $dataJson);
            }
        }

        $this->zip->close();

        return $exportPath;
    }

    private function createZip(int $releaseId, array $releaseData, array $wpDataSelections, bool $keepWpData = false): void
    {
        if (!class_exists('ZipArchive')) {
            wp_send_json(['message' => __('ZipArchive class is not installed on your server.', 'builderius')], 500);
            return;
        }

        $this->zip = new \ZipArchive();
        $uploadDir = wp_get_upload_dir()['basedir'];
        $builderiusDir = $uploadDir . '/builderius';

        if (!file_exists($builderiusDir)) {
            wp_mkdir_p($builderiusDir);
        }

        $exportPath = $builderiusDir . sprintf('/release_export_%d.zip', $releaseId);
        $openZip = $this->zip->open($exportPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);

        if (true !== $openZip) {
            wp_send_json(['message' => sprintf(__('Could not create the export file in %s', 'builderius'), $exportPath)], 500);
            return;
        }

        // Process sub_modules (same as base handler - handle images and page data)
        $templatePageData = [];
        $templatePageSlugs = [];
        $supportedTypes = array_merge(['page', 'post'], $this->cptConfigProvider->getAllRegisteredPostTypes());
        foreach ($releaseData['sub_modules'] as $k => $subModule) {
            $config = is_array($subModule['content_config']) ? $subModule['content_config'] : [];
            $releaseData['sub_modules'][$k]['content_config'] = $this->addImages($config);

            $pageData = $this->getPageData($subModule, $keepWpData, $supportedTypes);
            if (!empty($pageData)) {
                $templatePageData = array_merge($templatePageData, $pageData);
                foreach ($pageData as $pd) {
                    $templatePageSlugs[] = $pd['post_name'];
                }
                $releaseData['sub_modules'][$k]['attributes']['apply_rules_config'] = $subModule['attributes']['apply_rules_config'];
            }
        }

        // Build release_config.json
        $configJson = wp_json_encode($releaseData, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_IGNORE);
        if ($configJson === false) {
            $this->zip->close();
            wp_send_json(['message' => __('Failed to encode release configuration to JSON.', 'builderius')], 500);
            return;
        }
        $this->zip->addFromString(self::CONFIG_FILENAME, $configJson);

        // Build release_data.json
        if ($keepWpData) {
            $releaseDataContent = $this->getExistingWpData($releaseId);
        } else {
            $releaseDataContent = $this->buildReleaseData($wpDataSelections, $templatePageData, $templatePageSlugs);
        }

        if (!empty($releaseDataContent)) {
            $releaseDataContent['source_site_url'] = untrailingslashit(get_site_url());
            $dataJson = wp_json_encode($releaseDataContent, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_IGNORE);
            if ($dataJson !== false) {
                $this->zip->addFromString(self::DATA_FILENAME, $dataJson);
            }
        }

        $this->zip->close();
        $archiveFileName = basename($exportPath);

        // Clean all output buffers
        while (ob_get_level()) {
            ob_end_clean();
        }

        if (function_exists('wp_ob_end_flush_all')) {
            wp_ob_end_flush_all();
        }

        header('Content-type: application/zip');
        header('Content-Disposition: attachment; filename=' . $archiveFileName);
        header('Content-Length: ' . filesize($exportPath));
        header('Pragma: no-cache');
        header('Expires: 0');

        $filesystem = new Filesystem();
        readfile($exportPath);
        $filesystem->remove($exportPath);
        exit();
    }

    /**
     * Use existing wp_data from the release post meta (pass-through export).
     * Adds file attachments to the ZIP and strips internal keys.
     */
    private function getExistingWpData(int $releaseId): array
    {
        $wpDataJson = get_post_meta($releaseId, 'wp_data', true);
        if (empty($wpDataJson)) {
            return [];
        }

        $wpData = json_decode($wpDataJson, true);
        if (!is_array($wpData)) {
            return [];
        }

        // Add file attachments to the ZIP
        if (!empty($wpData['_file_attachments'])) {
            foreach ($wpData['_file_attachments'] as $filename => $attachmentId) {
                $filePath = get_attached_file($attachmentId);
                if ($filePath && file_exists($filePath)) {
                    $this->zip->addFromString('files/' . $filename, file_get_contents($filePath));
                }
            }
        }

        // Remove internal keys before export
        unset($wpData['_file_attachments']);
        unset($wpData['_file_contents']);

        return $wpData;
    }

    private function buildReleaseData(array $selections, array $templatePageData, array $templatePageSlugs): array
    {
        $data = [];

        // Categories
        $selectedCategoryIds = $selections['categories'] ?? [];
        if (!empty($selectedCategoryIds)) {
            $data['categories'] = $this->exportCategories($selectedCategoryIds);
        }

        // Posts (blog posts using generic templates)
        $selectedPostIds = $selections['posts'] ?? [];
        $postData = [];
        if (!empty($selectedPostIds)) {
            $postData = $this->exportPosts($selectedPostIds);
        }

        // Pages
        $selectedPageIds = $selections['pages'] ?? [];
        $pageData = [];
        if (!empty($selectedPageIds)) {
            $pageData = $this->exportPosts($selectedPageIds);
        }

        // CPT posts — any selection key matching a registered CPT slug
        $registeredCptTypes = $this->cptConfigProvider->getAllRegisteredPostTypes();
        $cptPostData = [];
        foreach ($registeredCptTypes as $cptSlug) {
            $selectedCptIds = $selections[$cptSlug] ?? [];
            if (!empty($selectedCptIds)) {
                $cptPostData = array_merge($cptPostData, $this->exportPosts($selectedCptIds));
            }
        }

        // Merge template page data, selected posts, pages, and CPT posts, avoiding duplicates
        $allPosts = $templatePageData;
        foreach (array_merge($postData, $pageData, $cptPostData) as $post) {
            if (!in_array($post['post_name'], $templatePageSlugs, true)) {
                $allPosts[] = $post;
            }
        }
        if (!empty($allPosts)) {
            $data['posts'] = $allPosts;
        }

        // Options — selections may be boolean (legacy) or per-key object
        $optionsSelections = $selections['options'] ?? [];
        $hasSelectedOptions = is_array($optionsSelections)
            ? !empty(array_filter($optionsSelections))
            : !empty($optionsSelections);
        if ($hasSelectedOptions) {
            $data['options'] = $this->exportOptions();
        }

        // Menus
        $selectedMenuIds = $selections['menus'] ?? [];
        if (!empty($selectedMenuIds)) {
            $data['menu'] = $this->exportMenus($selectedMenuIds);
        }

        // Custom taxonomy terms — any selection key matching tax_terms_<taxonomy>
        foreach ($selections as $key => $termIds) {
            if (!is_array($termIds) || empty($termIds) || !str_starts_with($key, 'tax_terms_')) {
                continue;
            }
            $taxonomy = substr($key, strlen('tax_terms_'));
            if (!taxonomy_exists($taxonomy)) {
                continue;
            }
            $terms = $this->exportTerms($termIds, $taxonomy);
            if (!empty($terms)) {
                $data['taxonomies'][$taxonomy] = $terms;
            }
        }

        // Gather selected config slugs from plugin config groups (configs_* keys)
        $hasConfigSelections = false;
        $selectedConfigSlugs = [];
        foreach ($selections as $key => $value) {
            if (str_starts_with($key, 'configs_') && is_array($value)) {
                $hasConfigSelections = true;
                $selectedConfigSlugs = array_merge($selectedConfigSlugs, $value);
            }
        }

        // Export CPT configurations
        $cptConfigs = [];
        $pluginRequirements = [];
        $usedPostTypes = $this->getUsedPostTypes($allPosts);
        foreach ($this->cptConfigProvider->getActiveProviders() as $provider) {
            $usedSlugs = array_intersect(
                $provider->getRegisteredPostTypes(),
                $usedPostTypes
            );
            // Filter by user selection if plugin config groups were presented
            if ($hasConfigSelections) {
                $usedSlugs = array_intersect($usedSlugs, $selectedConfigSlugs);
            }
            if (!empty($usedSlugs)) {
                foreach ($usedSlugs as $slug) {
                    $config = $provider->exportCptConfig($slug);
                    if ($config) {
                        $cptConfigs[$provider->getPluginName()][] = $config;
                    }
                }
                $pluginRequirements[] = [
                    'name' => $provider->getPluginName(),
                    'label' => $provider->getPluginLabel(),
                    'required_for' => array_values($usedSlugs),
                ];
            }
        }
        if (!empty($cptConfigs)) {
            $data['custom_post_types'] = $cptConfigs;
        }
        if (!empty($pluginRequirements)) {
            $data['plugin_requirements'] = $pluginRequirements;
        }

        // Allow extensions to add their own data to the export
        $event = new WpDataResponseEvent($data, [
            'selections' => $selections,
            'has_config_selections' => $hasConfigSelections,
            'selected_config_slugs' => $selectedConfigSlugs,
        ]);
        $this->eventDispatcher->dispatch($event, 'builderius_release_export_data');
        $data = $event->getData();

        return $data;
    }

    private function exportCategories(array $categoryIds): array
    {
        $categories = [];
        foreach ($categoryIds as $catId) {
            $category = get_category($catId);
            if ($category && !is_wp_error($category)) {
                $categories[] = [
                    'name' => $category->name,
                    'slug' => $category->slug,
                    'description' => $category->description,
                ];
            }
        }

        return $categories;
    }

    /**
     * Export custom taxonomy terms by ID. Parent is stored as a slug so it can
     * be re-resolved on the destination site.
     */
    private function exportTerms(array $termIds, string $taxonomy): array
    {
        $terms = [];
        foreach ($termIds as $termId) {
            $term = get_term((int)$termId, $taxonomy);
            if (!$term || is_wp_error($term)) {
                continue;
            }

            $parentSlug = '';
            if ($term->parent) {
                $parent = get_term($term->parent, $taxonomy);
                if ($parent && !is_wp_error($parent)) {
                    $parentSlug = $parent->slug;
                }
            }

            $terms[] = [
                'name' => $term->name,
                'slug' => $term->slug,
                'description' => $term->description,
                'parent' => $parentSlug,
            ];
        }

        return $terms;
    }

    /**
     * Collect a post's term assignments for non-builtin taxonomies, keyed by
     * taxonomy slug (built-in category/post_tag handled separately).
     *
     * @return array<string, string[]>
     */
    private function getPostTerms(\WP_Post $post): array
    {
        $result = [];
        foreach (get_object_taxonomies($post->post_type, 'names') as $taxonomy) {
            $taxObj = get_taxonomy($taxonomy);
            if (!$taxObj || $taxObj->_builtin) {
                continue;
            }
            $slugs = wp_get_object_terms($post->ID, $taxonomy, ['fields' => 'slugs']);
            if (is_array($slugs) && !empty($slugs)) {
                $result[$taxonomy] = $slugs;
            }
        }

        return $result;
    }

    private function exportPosts(array $postIds): array
    {
        $posts = [];
        foreach ($postIds as $postId) {
            $post = get_post($postId);
            $supportedTypes = array_merge(['page', 'post'], $this->cptConfigProvider->getAllRegisteredPostTypes());
            if (!$post || !in_array($post->post_type, $supportedTypes, true)) {
                continue;
            }

            $postEntry = [
                'post_name' => $post->post_name,
                'post_title' => $post->post_title,
                'post_type' => $post->post_type,
                'post_content' => $this->postContentConverter->convertContentOnExport($this->zip, $post->post_content),
                'post_excerpt' => $post->post_excerpt,
                'post_status' => $post->post_status,
                'featured_image' => null,
                'post_meta' => [],
                'post_categories' => [],
            ];

            // Featured image (prefix with post slug to avoid filename collisions)
            $featuredImageId = get_post_thumbnail_id($postId);
            if ($featuredImageId) {
                $featuredImagePath = get_attached_file($featuredImageId);
                if ($featuredImagePath && file_exists($featuredImagePath)) {
                    $featuredImageName = $post->post_name . '_' . basename($featuredImagePath);
                    $this->zip->addFromString('files/' . $featuredImageName, file_get_contents($featuredImagePath));
                    $postEntry['featured_image'] = $featuredImageName;
                }
            }

            // Post meta (excluding internal keys)
            $postMeta = array_filter(
                get_post_meta($postId),
                fn($key) => !in_array($key, self::EXCLUDED_META_KEYS, true),
                ARRAY_FILTER_USE_KEY
            );
            // get_post_meta() returns key => [raw, ...] — unserialize each raw value,
            // not the wrapping list, or serialized arrays survive as strings and get
            // re-serialized a layer deeper on import.
            $postEntry['post_meta'] = array_map(
                fn($values) => array_map([PostMetaValueNormalizer::class, 'normalize'], (array)$values),
                $postMeta
            );

            // Categories
            if ($post->post_type === 'post') {
                $categories = wp_get_post_categories($postId, ['fields' => 'slugs']);
                if (is_array($categories)) {
                    $postEntry['post_categories'] = $categories;
                }
            }

            // Custom taxonomy term assignments (non-builtin taxonomies)
            $postTerms = $this->getPostTerms($post);
            if (!empty($postTerms)) {
                $postEntry['post_terms'] = $postTerms;
            }

            $posts[] = $postEntry;
        }

        return $posts;
    }

    private function exportOptions(): array
    {
        $showOnFront = get_option('show_on_front', 'posts');
        $options = [
            'show_on_front' => $showOnFront,
            'page_on_front' => '',
            'page_for_posts' => '',
            'permalink_structure' => get_option('permalink_structure', ''),
        ];

        if ($showOnFront === 'page') {
            $frontPageId = (int)get_option('page_on_front');
            $postsPageId = (int)get_option('page_for_posts');

            if ($frontPageId) {
                $frontPage = get_post($frontPageId);
                if ($frontPage) {
                    $options['page_on_front'] = $frontPage->post_name;
                }
            }

            if ($postsPageId) {
                $postsPage = get_post($postsPageId);
                if ($postsPage) {
                    $options['page_for_posts'] = $postsPage->post_name;
                }
            }
        }

        return $options;
    }

    private function exportMenus(array $menuIds): array
    {
        $menus = [];
        foreach ($menuIds as $menuId) {
            $menuObj = wp_get_nav_menu_object($menuId);
            if (!$menuObj) {
                continue;
            }

            $menuItems = wp_get_nav_menu_items($menuId);
            if (!is_array($menuItems)) {
                $menus[$menuObj->name] = [];
                continue;
            }

            $items = [];
            foreach ($menuItems as $item) {
                $menuItemEntry = [
                    'id' => $item->ID,
                    'title' => $item->title,
                    'url' => $item->url,
                    'type' => 'custom',
                    'object' => '',
                    'order' => $item->menu_order,
                    'parent_id' => (int)$item->menu_item_parent,
                ];

                if ($item->type === 'post_type') {
                    $linkedPost = get_post($item->object_id);
                    if ($linkedPost) {
                        $menuItemEntry['type'] = $linkedPost->post_type; // 'page' or 'post'
                        $menuItemEntry['object'] = $linkedPost->post_name;
                    }
                } elseif ($item->type === 'taxonomy') {
                    $term = get_term($item->object_id);
                    if ($term && !is_wp_error($term)) {
                        $menuItemEntry['type'] = 'category';
                        $menuItemEntry['object'] = $term->slug;
                    }
                }

                $items[] = $menuItemEntry;
            }

            $menus[$menuObj->name] = $items;
        }

        return $menus;
    }

    /**
     * Reused from base export handler - extracts page data from template sub_module
     */
    private function getPageData(array &$subModule, bool $skipImages = false, array $supportedTypes = ['page', 'post']): array
    {
        $applyRulesConfig = $subModule['attributes']['apply_rules_config'];
        $version = $applyRulesConfig['version'] ?? null;
        $post = null;
        $reference = null;

        // Path 1: reference already exists (re-export of an imported release)
        if (isset($applyRulesConfig['reference']['type'], $applyRulesConfig['reference']['slug'])) {
            $reference = $applyRulesConfig['reference'];
            $found = get_posts([
                'name' => $reference['slug'],
                'post_type' => $reference['type'],
                'post_status' => 'any',
                'numberposts' => 1,
            ]);
            $post = !empty($found) ? $found[0] : null;
        } else {
            // Path 2: extract post_id from conditions, convert to reference
            $conditions = $applyRulesConfig['conditions']['rules'] ?? [];
            $pageId = $this->extractPageIdFromConditions($conditions);
            if ($pageId) {
                $post = get_post($pageId);
                if ($post && in_array($post->post_type, $supportedTypes, true)) {
                    $reference = [
                        'type' => $post->post_type,
                        'slug' => $post->post_name,
                    ];
                }
            }
        }

        // Always write reference-only format — no raw post IDs in the zip
        if ($reference) {
            $subModule['attributes']['apply_rules_config'] = ['reference' => $reference];
            if ($version) {
                $subModule['attributes']['apply_rules_config']['version'] = $version;
            }
        }

        if (!$post || !in_array($post->post_type, $supportedTypes, true)) {
            return [];
        }

        // Handle the featured image (prefix with post slug to avoid filename collisions)
        // Skip when doing a keep-wp-data export — images come from getExistingWpData()
        $featuredImageName = null;
        if (!$skipImages) {
            $featuredImageId = get_post_thumbnail_id($post->ID);
            if ($featuredImageId) {
                $featuredImagePath = get_attached_file($featuredImageId);
                if ($featuredImagePath && file_exists($featuredImagePath)) {
                    $featuredImageName = $post->post_name . '_' . basename($featuredImagePath);
                    $this->zip->addFromString('files/' . $featuredImageName, file_get_contents($featuredImagePath));
                }
            }
        }

        // Post meta (excluding internal keys)
        $postMeta = array_filter(
            get_post_meta($post->ID),
            fn($key) => !in_array($key, self::EXCLUDED_META_KEYS, true),
            ARRAY_FILTER_USE_KEY
        );

        $entry = [
            'post_name' => $post->post_name,
            'post_title' => $post->post_title,
            'post_type' => $post->post_type,
            'post_content' => $this->postContentConverter->convertContentOnExport($this->zip, $post->post_content),
            'post_excerpt' => $post->post_excerpt,
            'post_status' => $post->post_status,
            'featured_image' => $featuredImageName,
            'post_meta' => array_map(
                fn($values) => array_map([PostMetaValueNormalizer::class, 'normalize'], (array)$values),
                $postMeta
            ),
        ];

        $postTerms = $this->getPostTerms($post);
        if (!empty($postTerms)) {
            $entry['post_terms'] = $postTerms;
        }

        return [$entry];
    }

    /**
     * Extracts unique post types used in the release data posts.
     *
     * @return string[]
     */
    private function getUsedPostTypes(array $posts): array
    {
        $types = [];
        foreach ($posts as $post) {
            if (isset($post['post_type'])) {
                $types[] = $post['post_type'];
            }
        }

        return array_unique($types);
    }

    private function extractPageIdFromConditions(array $rules): ?int
    {
        foreach ($rules as $rule) {
            if (isset($rule['name']) && in_array($rule['name'], ['page_with_id', 'blog_post_with_id', 'post_id'], true) && isset($rule['value'])) {
                return (int)$rule['value'];
            }
            if (isset($rule['rules']) && is_array($rule['rules'])) {
                $pageId = $this->extractPageIdFromConditions($rule['rules']);
                if ($pageId) {
                    return $pageId;
                }
            }
        }

        return null;
    }

    private function addImages(array $config): array
    {
        if (
            isset($config[ConfigToHierarchicalConfigConverter::CONFIG_MODULES_KEY]) &&
            is_array($config[ConfigToHierarchicalConfigConverter::CONFIG_MODULES_KEY])
        ) {
            foreach ($config[ConfigToHierarchicalConfigConverter::CONFIG_MODULES_KEY] as $ids => $modConf) {
                if (is_array($modConf['settings'])) {
                    foreach ($modConf['settings'] as $k => $settConf) {
                        if ($this->ieAttachmentConvertersProvider->hasAttachmentConverter($settConf['name'])) {
                            $converter = $this->ieAttachmentConvertersProvider->getAttachmentConverter($settConf['name']);
                            $config[ConfigToHierarchicalConfigConverter::CONFIG_MODULES_KEY][$ids]['settings'][$k] =
                                $converter->convertOnExport($this->zip, $settConf);
                        }
                    }
                }
            }
        }
        if (is_array($config['template']) && is_array($config['template']['settings'])) {
            foreach ($config['template']['settings'] as $k => $settConf) {
                if ($this->ieAttachmentConvertersProvider->hasAttachmentConverter($settConf['name'])) {
                    $converter = $this->ieAttachmentConvertersProvider->getAttachmentConverter($settConf['name']);
                    $config['template']['settings'][$k] =
                        $converter->convertOnExport($this->zip, $settConf);
                }
            }
        }

        return $config;
    }
}

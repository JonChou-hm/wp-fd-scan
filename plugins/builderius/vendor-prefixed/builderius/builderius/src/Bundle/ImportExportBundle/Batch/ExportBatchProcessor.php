<?php

namespace Builderius\Bundle\ImportExportBundle\Batch;

use Builderius\Bundle\GraphQLBundle\Executor\BuilderiusEntitiesGraphQLQueriesExecutorInterface;
use Builderius\Bundle\ImportExportBundle\Converter\ImportExportPostContentAttachmentConverter;
use Builderius\Bundle\ImportExportBundle\Event\WpDataResponseEvent;
use Builderius\Bundle\ImportExportBundle\Model\BatchJob;
use Builderius\Bundle\ImportExportBundle\Provider\ImportExportAttachmentConvertersProviderInterface;
use Builderius\Bundle\ImportExportBundle\Provider\ImportExportCptConfigProvidersProviderInterface;
use Builderius\Bundle\TemplateBundle\Converter\ConfigToHierarchicalConfigConverter;
use Builderius\Swoop\Bundle\KernelBundle\EventDispatcher\EventDispatcher;
use Builderius\Bundle\ImportExportBundle\Converter\ModuleConditionPostRebinder;
use Builderius\Bundle\ImportExportBundle\Converter\PostMetaValueNormalizer;

class ExportBatchProcessor
{
    const POSTS_BATCH_SIZE = 10;
    const CONFIG_FILENAME = 'release_config.json';
    const DATA_FILENAME = 'release_data.json';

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

    /**
     * Phase: init — Fetch release, process sub-module images + page data, build work queue.
     */
    public function phaseInit(BatchJob $job): void
    {
        $releaseId = (int) $job->getDataValue('release_id');
        $keepWpData = (bool) $job->getDataValue('keep_wp_data', false);
        $wpDataSelections = $job->getDataValue('selections', []);

        // Fetch release via GraphQL
        $queries = [
            [
                'name' => 'release',
                'query' => 'query {
                    release(id: ' . $releaseId . ') {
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

        // Setup ZIP file
        $uploadDir = wp_get_upload_dir()['basedir'];
        $builderiusDir = $uploadDir . '/builderius';
        if (!file_exists($builderiusDir)) {
            wp_mkdir_p($builderiusDir);
        }
        $zipPath = $builderiusDir . sprintf('/release_export_%d_%s.zip', $releaseId, $job->getId());

        $zip = new \ZipArchive();
        $openResult = $zip->open($zipPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
        if ($openResult !== true) {
            $job->markFailed('Could not create the export file.');
            return;
        }
        $zip->close();

        // Process sub-module images and page data
        $templatePageData = [];
        $templatePageSlugs = [];
        $supportedTypes = array_merge(['page', 'post'], $this->cptConfigProvider->getAllRegisteredPostTypes());

        foreach ($releaseData['sub_modules'] as $k => $subModule) {
            $config = is_array($subModule['content_config']) ? $subModule['content_config'] : [];
            $releaseData['sub_modules'][$k]['content_config'] = $this->addImages($zip, $zipPath, $config);

            $pageData = $this->getPageData($zip, $zipPath, $subModule, $keepWpData, $supportedTypes);
            if (!empty($pageData)) {
                $templatePageData = array_merge($templatePageData, $pageData);
                foreach ($pageData as $pd) {
                    $templatePageSlugs[] = $pd['post_name'];
                }
                $releaseData['sub_modules'][$k]['attributes']['apply_rules_config'] = $subModule['attributes']['apply_rules_config'] ?? [];
            }
        }

        /*
         * A `post_id` rule inside a module's rendering conditions is the id of a
         * page on THIS site, and it is about to travel to one where that id means
         * something else or nothing at all. Nothing else in the payload can stand
         * in for it, so each one is written down by {type, slug} for the import to
         * resolve - the same contract `apply_rules_config` already travels under.
         */
        $releaseData['post_references'] = $this->collectConditionPostReferences($releaseData['sub_modules']);

        // Build work queue for data phase
        $queue = [];
        $totalItems = 0;

        if ($keepWpData) {
            $queue[] = ['type' => 'keep_wp_data'];
            $totalItems = 1;
        } else {
            if (!empty($wpDataSelections['categories'] ?? [])) {
                $queue[] = ['type' => 'categories', 'ids' => $wpDataSelections['categories']];
                $totalItems += count($wpDataSelections['categories']);
            }

            $postIds = $wpDataSelections['posts'] ?? [];
            if (!empty($postIds)) {
                foreach (array_chunk($postIds, self::POSTS_BATCH_SIZE) as $chunk) {
                    $queue[] = ['type' => 'posts', 'ids' => $chunk];
                }
                $totalItems += count($postIds);
            }

            $pageIds = $wpDataSelections['pages'] ?? [];
            if (!empty($pageIds)) {
                foreach (array_chunk($pageIds, self::POSTS_BATCH_SIZE) as $chunk) {
                    $queue[] = ['type' => 'pages', 'ids' => $chunk];
                }
                $totalItems += count($pageIds);
            }

            // CPT posts
            $registeredCptTypes = $this->cptConfigProvider->getAllRegisteredPostTypes();
            foreach ($registeredCptTypes as $cptSlug) {
                $cptIds = $wpDataSelections[$cptSlug] ?? [];
                if (!empty($cptIds)) {
                    foreach (array_chunk($cptIds, self::POSTS_BATCH_SIZE) as $chunk) {
                        $queue[] = ['type' => 'cpt_posts', 'ids' => $chunk, 'cpt_slug' => $cptSlug];
                    }
                    $totalItems += count($cptIds);
                }
            }

            $optionsSelections = $wpDataSelections['options'] ?? [];
            $hasSelectedOptions = is_array($optionsSelections) ? !empty(array_filter($optionsSelections)) : !empty($optionsSelections);
            if ($hasSelectedOptions) {
                $queue[] = ['type' => 'options'];
                $totalItems++;
            }

            if (!empty($wpDataSelections['menus'] ?? [])) {
                $queue[] = ['type' => 'menus', 'ids' => $wpDataSelections['menus']];
                $totalItems += count($wpDataSelections['menus']);
            }

            // Custom taxonomy terms — any selection key matching tax_terms_<taxonomy>
            foreach ($wpDataSelections as $selKey => $selIds) {
                if (!is_array($selIds) || empty($selIds) || !str_starts_with($selKey, 'tax_terms_')) {
                    continue;
                }
                $taxonomy = substr($selKey, strlen('tax_terms_'));
                foreach (array_chunk($selIds, self::POSTS_BATCH_SIZE) as $chunk) {
                    $queue[] = ['type' => 'taxonomy_terms', 'taxonomy' => $taxonomy, 'ids' => $chunk];
                }
                $totalItems += count($selIds);
            }

            // Extensibility event
            $queue[] = ['type' => 'event'];
        }

        // Store accumulated data in temp file
        $tempDataPath = $builderiusDir . sprintf('/export_%s_data.json', $job->getId());
        file_put_contents($tempDataPath, json_encode([
            'wp_data' => [],
            'template_page_data' => $templatePageData,
            'template_page_slugs' => $templatePageSlugs,
        ], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_IGNORE));

        $job->setDataValue('zip_path', $zipPath);
        $job->setDataValue('temp_data_path', $tempDataPath);
        $job->setDataValue('release_data', $releaseData);
        $job->setDataValue('queue', $queue);
        $job->setDataValue('queue_index', 0);
        $job->setTotalItems($totalItems);
        $job->setProcessedItems(0);
        $job->setPhase('data');
        $job->setStatus(BatchJob::STATUS_PROCESSING);
    }

    /**
     * Phase: data — Process one batch of items from queue.
     * Returns true when all items are processed.
     */
    public function phaseData(BatchJob $job): bool
    {
        $queue = $job->getDataValue('queue', []);
        $queueIndex = $job->getDataValue('queue_index', 0);

        if ($queueIndex >= count($queue)) {
            return true;
        }

        $item = $queue[$queueIndex];
        $zipPath = $job->getDataValue('zip_path');
        $tempDataPath = $job->getDataValue('temp_data_path');
        $releaseId = (int) $job->getDataValue('release_id');
        $wpDataSelections = $job->getDataValue('selections', []);

        // Load accumulated data
        $accumulated = json_decode(file_get_contents($tempDataPath), true);
        $wpData = $accumulated['wp_data'];

        $zip = new \ZipArchive();
        $zip->open($zipPath, \ZipArchive::CREATE);

        $processedCount = 0;

        switch ($item['type']) {
            case 'keep_wp_data':
                $job->setCurrentItem(__('Exporting included data...', 'builderius'));
                $wpData = $this->getExistingWpData($zip, $releaseId);
                $processedCount = 1;
                break;

            case 'categories':
                $job->setCurrentItem(__('Exporting categories...', 'builderius'));
                $wpData['categories'] = $this->exportCategories($item['ids']);
                $processedCount = count($item['ids']);
                break;

            case 'posts':
            case 'pages':
            case 'cpt_posts':
                $postIds = $item['ids'];
                $firstPost = get_post($postIds[0] ?? 0);
                $label = $firstPost ? $firstPost->post_title : '';
                $job->setCurrentItem(sprintf(__('Exporting %s...', 'builderius'), $label));

                $exported = $this->exportPosts($zip, $postIds);

                // Merge with template page data deduplication
                $templatePageSlugs = $accumulated['template_page_slugs'];
                $existingPosts = $wpData['posts'] ?? [];
                foreach ($exported as $post) {
                    if (!in_array($post['post_name'], $templatePageSlugs, true)) {
                        $existingPosts[] = $post;
                    }
                }
                $wpData['posts'] = $existingPosts;
                $processedCount = count($postIds);
                break;

            case 'options':
                $job->setCurrentItem(__('Exporting options...', 'builderius'));
                $wpData['options'] = $this->exportOptions();
                $processedCount = 1;
                break;

            case 'menus':
                $job->setCurrentItem(__('Exporting menus...', 'builderius'));
                $wpData['menu'] = $this->exportMenus($item['ids']);
                $processedCount = count($item['ids']);
                break;

            case 'taxonomy_terms':
                $taxonomy = $item['taxonomy'];
                $job->setCurrentItem(__('Exporting taxonomy terms...', 'builderius'));
                if (taxonomy_exists($taxonomy)) {
                    $existingTerms = $wpData['taxonomies'][$taxonomy] ?? [];
                    $wpData['taxonomies'][$taxonomy] = array_merge(
                        $existingTerms,
                        $this->exportTerms($item['ids'], $taxonomy)
                    );
                }
                $processedCount = count($item['ids']);
                break;

            case 'event':
                $job->setCurrentItem(__('Finalizing data...', 'builderius'));
                // CPT configs + extensibility event
                $allPosts = array_merge($accumulated['template_page_data'], $wpData['posts'] ?? []);
                $cptConfigs = [];
                $pluginRequirements = [];
                $usedPostTypes = $this->getUsedPostTypes($allPosts);

                $hasConfigSelections = false;
                $selectedConfigSlugs = [];
                foreach ($wpDataSelections as $key => $value) {
                    if (str_starts_with($key, 'configs_') && is_array($value)) {
                        $hasConfigSelections = true;
                        $selectedConfigSlugs = array_merge($selectedConfigSlugs, $value);
                    }
                }

                foreach ($this->cptConfigProvider->getActiveProviders() as $provider) {
                    $usedSlugs = array_intersect($provider->getRegisteredPostTypes(), $usedPostTypes);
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
                    $wpData['custom_post_types'] = $cptConfigs;
                }
                if (!empty($pluginRequirements)) {
                    $wpData['plugin_requirements'] = $pluginRequirements;
                }

                $event = new WpDataResponseEvent($wpData, [
                    'selections' => $wpDataSelections,
                    'has_config_selections' => $hasConfigSelections,
                    'selected_config_slugs' => $selectedConfigSlugs,
                ]);
                $this->eventDispatcher->dispatch($event, 'builderius_release_export_data');
                $wpData = $event->getData();
                break;
        }

        $zip->close();

        // Save accumulated data
        $accumulated['wp_data'] = $wpData;
        file_put_contents($tempDataPath, json_encode($accumulated, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_IGNORE));

        $job->incrementProcessedItems($processedCount);
        $job->setDataValue('queue_index', $queueIndex + 1);

        return ($queueIndex + 1) >= count($queue);
    }

    /**
     * Phase: finalize — Write JSON files to ZIP, mark complete.
     */
    public function phaseFinalize(BatchJob $job): void
    {
        $zipPath = $job->getDataValue('zip_path');
        $tempDataPath = $job->getDataValue('temp_data_path');
        $releaseData = $job->getDataValue('release_data');
        $keepWpData = (bool) $job->getDataValue('keep_wp_data', false);

        $job->setCurrentItem(__('Building archive...', 'builderius'));

        // Load accumulated data
        $accumulated = json_decode(file_get_contents($tempDataPath), true);
        $wpData = $accumulated['wp_data'];

        // Merge template page data into posts if not keep_wp_data
        if (!$keepWpData && !empty($accumulated['template_page_data'])) {
            $existingPosts = $wpData['posts'] ?? [];
            $existingSlugs = array_column($existingPosts, 'post_name');
            foreach ($accumulated['template_page_data'] as $pageData) {
                if (!in_array($pageData['post_name'], $existingSlugs, true)) {
                    $existingPosts[] = $pageData;
                }
            }
            $wpData['posts'] = $existingPosts;
        }

        $zip = new \ZipArchive();
        $zip->open($zipPath, \ZipArchive::CREATE);

        // Write release_config.json
        $configJson = wp_json_encode($releaseData, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_IGNORE);
        if ($configJson !== false) {
            $zip->addFromString(self::CONFIG_FILENAME, $configJson);
        }

        // Write release_data.json
        if (!empty($wpData)) {
            $dataJson = wp_json_encode($wpData, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_IGNORE);
            if ($dataJson !== false) {
                $zip->addFromString(self::DATA_FILENAME, $dataJson);
            }
        }

        $zip->close();

        // Cleanup temp data file
        if (file_exists($tempDataPath)) {
            @unlink($tempDataPath);
        }

        // Build download URL
        $uploadDir = wp_get_upload_dir();
        $relativePath = str_replace($uploadDir['basedir'], '', $zipPath);
        $downloadUrl = $uploadDir['baseurl'] . $relativePath;

        $job->setDataValue('download_url', $downloadUrl);
        $job->markComplete();
    }

    // ---------------------------------------------------------------
    // Methods reused from BuilderiusReleaseExportWithDataAjaxRequestHandler
    // ---------------------------------------------------------------

    private function getExistingWpData(\ZipArchive $zip, int $releaseId): array
    {
        $wpDataJson = get_post_meta($releaseId, 'wp_data', true);
        if (empty($wpDataJson)) {
            return [];
        }

        $wpData = json_decode($wpDataJson, true);
        if (!is_array($wpData)) {
            return [];
        }

        if (!empty($wpData['_file_attachments'])) {
            foreach ($wpData['_file_attachments'] as $filename => $attachmentId) {
                $filePath = get_attached_file($attachmentId);
                if ($filePath && file_exists($filePath)) {
                    $zip->addFromString('files/' . $filename, file_get_contents($filePath));
                }
            }
        }

        unset($wpData['_file_attachments']);
        unset($wpData['_file_contents']);

        return $wpData;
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

    private function exportPosts(\ZipArchive $zip, array $postIds): array
    {
        $posts = [];
        $supportedTypes = array_merge(['page', 'post'], $this->cptConfigProvider->getAllRegisteredPostTypes());

        foreach ($postIds as $postId) {
            $post = get_post($postId);
            if (!$post || !in_array($post->post_type, $supportedTypes, true)) {
                continue;
            }

            $postEntry = [
                'post_name' => $post->post_name,
                'post_title' => $post->post_title,
                'post_type' => $post->post_type,
                'post_content' => $this->postContentConverter->convertContentOnExport($zip, $post->post_content),
                'post_excerpt' => $post->post_excerpt,
                'post_status' => $post->post_status,
                'featured_image' => null,
                'post_meta' => [],
                'post_categories' => [],
            ];

            $featuredImageId = get_post_thumbnail_id($postId);
            if ($featuredImageId) {
                $featuredImagePath = get_attached_file($featuredImageId);
                if ($featuredImagePath && file_exists($featuredImagePath)) {
                    $featuredImageName = $post->post_name . '_' . basename($featuredImagePath);
                    $zip->addFromString('files/' . $featuredImageName, file_get_contents($featuredImagePath));
                    $postEntry['featured_image'] = $featuredImageName;
                }
            }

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

            if ($post->post_type === 'post') {
                $categories = wp_get_post_categories($postId, ['fields' => 'slugs']);
                if (is_array($categories)) {
                    $postEntry['post_categories'] = $categories;
                }
            }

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
            $frontPageId = (int) get_option('page_on_front');
            $postsPageId = (int) get_option('page_for_posts');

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
                    'parent_id' => (int) $item->menu_item_parent,
                ];

                if ($item->type === 'post_type') {
                    $linkedPost = get_post($item->object_id);
                    if ($linkedPost) {
                        $menuItemEntry['type'] = $linkedPost->post_type;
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

    private function addImages(\ZipArchive $zip, string $zipPath, array $config): array
    {
        $zip->open($zipPath, \ZipArchive::CREATE);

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
                                $converter->convertOnExport($zip, $settConf);
                        }
                    }
                }
            }
        }
        if (is_array($config['template'] ?? null) && is_array($config['template']['settings'] ?? null)) {
            foreach ($config['template']['settings'] as $k => $settConf) {
                if ($this->ieAttachmentConvertersProvider->hasAttachmentConverter($settConf['name'])) {
                    $converter = $this->ieAttachmentConvertersProvider->getAttachmentConverter($settConf['name']);
                    $config['template']['settings'][$k] =
                        $converter->convertOnExport($zip, $settConf);
                }
            }
        }

        $zip->close();

        return $config;
    }

    private function getPageData(\ZipArchive $zip, string $zipPath, array &$subModule, bool $skipImages, array $supportedTypes): array
    {
        // `serialized_apply_rules_config` is optional when a template is created, so a
        // template can legitimately have none — and then the whole release export died on
        // this one read, with an "Undefined array key" that named neither the template nor
        // the fix. Every line below already copes with the config being absent.
        $applyRulesConfig = $subModule['attributes']['apply_rules_config'] ?? [];
        $post = null;
        $reference = null;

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

        if ($reference) {
            /*
             * The reference is ADDED to the config, never substituted for it. It is here
             * so the destination can find the page again when the id cannot travel - but
             * the binding is one value inside the conditions, and everything around it is
             * the template's own logic. Exporting the reference alone threw that away:
             * `user_logged_in` is what keeps a cabinet page private, and a password-reset
             * page matches a `url_parameter` in a second OR group. The import then built
             * a bare `post_id` rule out of what was left, so members-only pages arrived
             * public on the destination with nothing reporting a problem.
             */
            $applyRulesConfig['reference'] = $reference;
            $subModule['attributes']['apply_rules_config'] = $applyRulesConfig;
        }

        if (!$post || !in_array($post->post_type, $supportedTypes, true)) {
            return [];
        }

        $featuredImageName = null;
        if (!$skipImages) {
            $featuredImageId = get_post_thumbnail_id($post->ID);
            if ($featuredImageId) {
                $featuredImagePath = get_attached_file($featuredImageId);
                if ($featuredImagePath && file_exists($featuredImagePath)) {
                    $featuredImageName = $post->post_name . '_' . basename($featuredImagePath);
                    $zip->open($zipPath, \ZipArchive::CREATE);
                    $zip->addFromString('files/' . $featuredImageName, file_get_contents($featuredImagePath));
                    $zip->close();
                }
            }
        }

        $postMeta = array_filter(
            get_post_meta($post->ID),
            fn($key) => !in_array($key, self::EXCLUDED_META_KEYS, true),
            ARRAY_FILTER_USE_KEY
        );

        $entry = [
            'post_name' => $post->post_name,
            'post_title' => $post->post_title,
            'post_type' => $post->post_type,
            'post_content' => $this->postContentConverter->convertContentOnExport($zip, $post->post_content),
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

    /**
     * Describe every post a module condition in this release points at.
     *
     * @param array<int, array> $subModules
     * @return array<string, array{type: string, slug: string}>
     */
    private function collectConditionPostReferences(array $subModules): array
    {
        $describe = static function (int $postId): ?array {
            $post = get_post($postId);

            if (!$post instanceof \WP_Post || $post->post_name === '') {
                return null;
            }

            return ['type' => $post->post_type, 'slug' => $post->post_name];
        };

        $references = [];

        foreach ($subModules as $subModule) {
            $config = $subModule['content_config'] ?? null;

            if (!is_array($config)) {
                continue;
            }

            $references += ModuleConditionPostRebinder::collectReferences($config, $describe);
        }

        return $references;
    }

    private function extractPageIdFromConditions(array $rules): ?int
    {
        foreach ($rules as $rule) {
            if (isset($rule['name']) && in_array($rule['name'], ['page_with_id', 'blog_post_with_id', 'post_id'], true) && isset($rule['value'])) {
                return (int) $rule['value'];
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
}

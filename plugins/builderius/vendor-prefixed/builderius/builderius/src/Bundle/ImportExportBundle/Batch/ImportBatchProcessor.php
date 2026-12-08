<?php

namespace Builderius\Bundle\ImportExportBundle\Batch;

use Builderius\Bundle\DeliverableBundle\Model\BuilderiusDeliverableSubModule;
use Builderius\Bundle\DeliverableBundle\Registration\BulderiusDeliverableSubModulePostType;
use Builderius\Bundle\GraphQLBundle\Executor\BuilderiusEntitiesGraphQLQueriesExecutorInterface;
use Builderius\Bundle\ImportExportBundle\Converter\ImportExportPostContentAttachmentConverter;
use Builderius\Bundle\ImportExportBundle\Event\WpDataResponseEvent;
use Builderius\Bundle\ImportExportBundle\Model\BatchJob;
use Builderius\Bundle\ImportExportBundle\Provider\ImportExportAttachmentConvertersProviderInterface;
use Builderius\Bundle\ImportExportBundle\Provider\ImportExportCptConfigProvidersProviderInterface;
use Builderius\Bundle\ReleaseBundle\GraphQL\Resolver\BuilderiusRootMutationFieldDeleteReleaseResolver;
use Builderius\Bundle\ReleaseBundle\GraphQL\Resolver\BuilderiusRootMutationFieldExtractReleaseResolver;
use Builderius\Bundle\ReleaseBundle\GraphQL\Resolver\BuilderiusRootMutationFieldPublishReleaseResolver;
use Builderius\Bundle\ReleaseBundle\Registration\BuilderiusReleaseTagTaxonomy;
use Builderius\Bundle\ReleaseBundle\Registration\BulderiusReleasePostType;
use Builderius\Bundle\StarterBundle\Provider\BuilderiusStartersProviderInterface;
use Builderius\Bundle\TemplateBundle\Cache\BuilderiusRuntimeObjectCache;
use Builderius\Bundle\TemplateBundle\Checker\ContentConfig\BuilderiusTemplateContentConfigCheckerInterface;
use Builderius\Bundle\TemplateBundle\Converter\ConfigToHierarchicalConfigConverter;
use Builderius\Bundle\TemplateBundle\Converter\Version\BuilderiusTemplateConfigVersionConverterInterface;
use Builderius\Bundle\TemplateBundle\Event\ConfigContainingEvent;
use Builderius\Bundle\TemplateBundle\Provider\Content\Template\BuilderiusTemplateContentProviderInterface;
use Builderius\Swoop\Bundle\KernelBundle\EventDispatcher\EventDispatcher;
use Builderius\Bundle\ImportExportBundle\Converter\PostMetaValueNormalizer;
use Builderius\Bundle\ImportExportBundle\Converter\ApplyRulesConfigRebinder;
use Builderius\Bundle\ImportExportBundle\Converter\ModuleConditionPostRebinder;

class ImportBatchProcessor
{
    const POSTS_BATCH_SIZE = 5;

    public function __construct(
        private BuilderiusTemplateContentProviderInterface $contentProvider,
        private BuilderiusTemplateConfigVersionConverterInterface $configVersionConverter,
        private BuilderiusTemplateContentConfigCheckerInterface $contentConfigChecker,
        private ImportExportAttachmentConvertersProviderInterface $ieAttachmentConvertersProvider,
        private EventDispatcher $eventDispatcher,
        private BuilderiusEntitiesGraphQLQueriesExecutorInterface $graphQLQueriesExecutor,
        private \WP_Query $wpQuery,
        private ImportExportPostContentAttachmentConverter $postContentConverter,
        private ImportExportCptConfigProvidersProviderInterface $cptConfigProvider,
        private BuilderiusRootMutationFieldExtractReleaseResolver $releaseExtractResolver,
        private BuilderiusRootMutationFieldPublishReleaseResolver $releasePublishResolver,
        private BuilderiusRootMutationFieldDeleteReleaseResolver $releaseDeleteResolver,
        private BuilderiusRuntimeObjectCache $cache,
        private BuilderiusStartersProviderInterface $startersProvider
    ) {
    }

    /**
     * Phase: upload — Extract ZIP, parse configs, prepare data.
     */
    public function phaseUpload(BatchJob $job): void
    {
        $type = $job->getType();
        $zipPath = null;

        if ($type === 'starter') {
            $starterName = $job->getDataValue('starter_name');
            $starter = $this->startersProvider->getStarter($starterName);
            if (!$starter) {
                $job->markFailed('Invalid starter name.');
                return;
            }
            $zipPath = $starter->getReleaseUrl();
            $job->setDataValue('publish', $job->getDataValue('publish', false) && $starter->isPublishable());
            $job->setDataValue('is_publishable', $starter->isPublishable());
        } else {
            $zipPath = $job->getDataValue('uploaded_zip_path');
        }

        if (!$zipPath || !file_exists($zipPath)) {
            $job->markFailed('ZIP file not found.');
            return;
        }

        // Extract ZIP
        $tempFolderLocation = wp_get_upload_dir()['basedir'] . '/builderius/temp';
        $fileInfo = pathinfo($zipPath);
        $newFilename = wp_unique_filename($tempFolderLocation, $fileInfo['filename']);
        $tempLocation = sprintf('%s/%s', $tempFolderLocation, $newFilename);

        $filesystem = $this->getFileSystem();
        if (!file_exists($tempLocation)) {
            $filesystem->mkdir($tempLocation);
        }

        $unzip = unzip_file($zipPath, $tempLocation);
        if (is_wp_error($unzip)) {
            $filesystem->rmdir($tempLocation, true);
            $job->markFailed('Failed to extract ZIP: ' . $unzip->get_error_message());
            return;
        }

        $tempLocation = trailingslashit($tempLocation);

        // Parse release_config.json
        $content = ($filesystem->exists($tempLocation . 'release_config.json'))
            ? file_get_contents($tempLocation . 'release_config.json')
            : false;
        if ($content === false) {
            $filesystem->rmdir($tempLocation, true);
            $job->markFailed('No configuration file found inside uploaded ZIP.');
            return;
        }

        $releaseConfig = json_decode($content, true);
        $event = new ConfigContainingEvent($releaseConfig);
        $this->eventDispatcher->dispatch($event, 'builderius_release_config_before_import');
        $releaseConfig = $event->getConfig();

        if (empty($releaseConfig) || empty($releaseConfig['sub_modules'])) {
            $filesystem->rmdir($tempLocation, true);
            $job->markFailed('Release config file is empty.');
            return;
        }

        // Parse release_data.json
        $dataContent = ($filesystem->exists($tempLocation . 'release_data.json'))
            ? file_get_contents($tempLocation . 'release_data.json')
            : false;
        if ($dataContent !== false) {
            $wpData = json_decode($dataContent, true);
            if (is_array($wpData) && !empty($wpData)) {
                // Read file contents into memory for later attachment creation
                $filesDir = $tempLocation . 'files/';
                if (is_dir($filesDir)) {
                    $fileContents = [];
                    $files = glob($filesDir . '*');
                    foreach ($files as $file) {
                        if (is_file($file)) {
                            $fileContents[basename($file)] = base64_encode(file_get_contents($file));
                        }
                    }
                    if (!empty($fileContents)) {
                        $wpData['_file_contents'] = $fileContents;
                    }
                }
                $releaseConfig['wp_data'] = $wpData;
            }
        }

        // Normalize sub-module versions
        foreach ($releaseConfig['sub_modules'] as $k => $sm) {
            if (isset($sm['content_config']['version'])) {
                $ver = [];
                foreach ($sm['content_config']['version'] as $plugin => $version) {
                    if (is_array($version) && isset($version[$plugin])) {
                        $ver[$plugin] = $version[$plugin];
                    } else {
                        $ver[$plugin] = $version;
                    }
                }
                $releaseConfig['sub_modules'][$k]['content_config']['version'] = $ver;
            }
        }

        // Count total items
        $subModuleCount = count($releaseConfig['sub_modules']);
        $wpDataPostCount = count($releaseConfig['wp_data']['posts'] ?? []);
        $totalItems = $subModuleCount + $wpDataPostCount + 3; // +3 for release, extract, finalize

        $job->setDataValue('work_dir', $tempLocation);
        $job->setDataValue('release_config', $releaseConfig);
        $job->setDataValue('sub_module_index', 0);
        $job->setTotalItems($totalItems);
        $job->setProcessedItems(0);
        $job->setPhase('config');
        $job->setStatus(BatchJob::STATUS_PROCESSING);
    }

    /**
     * Phase: existingRelease — Start from an existing release (skip upload/config/release).
     * Used when the release was already imported via AJAX and needs extract/wp_data processing.
     */
    public function phaseExistingRelease(BatchJob $job): void
    {
        $releaseId = (int) $job->getDataValue('release_id');
        $post = get_post($releaseId);

        if (!$post) {
            $job->markFailed('Release not found.');
            return;
        }

        // Read wp_data from release post meta to count items
        $wpDataJson = get_post_meta($releaseId, 'wp_data', true);
        $wpData = [];
        if (!empty($wpDataJson)) {
            $wpData = json_decode($wpDataJson, true);
            if (!is_array($wpData)) {
                $wpData = [];
            }
        }

        $wpDataPostCount = count($wpData['posts'] ?? []);
        $totalItems = $wpDataPostCount + 2; // +2 for extract + finalize

        // Store wp_data in release_config for phase processing
        $job->setDataValue('release_config', ['wp_data' => $wpData]);
        $job->setTotalItems($totalItems);
        $job->setProcessedItems(0);
        $job->setStatus(BatchJob::STATUS_PROCESSING);
        $job->setCurrentItem(__('Starting...', 'builderius'));

        // Import WP data before extraction so pages exist for template creation
        if (!empty($wpData)) {
            $job->setPhase('wp_data');
            $job->setDataValue('wp_data_step', 'categories');
            $job->setDataValue('wp_data_post_offset', 0);
        } else {
            $job->setPhase('extract');
        }
    }

    /**
     * Phase: config — Process attachment converters per sub-module.
     * Returns true when all sub-modules are processed.
     */
    public function phaseConfig(BatchJob $job): bool
    {
        $releaseConfig = $job->getDataValue('release_config');
        $tempLocation = $job->getDataValue('work_dir');
        $index = $job->getDataValue('sub_module_index', 0);
        $subModules = $releaseConfig['sub_modules'];

        if ($index >= count($subModules)) {
            return true;
        }

        $subModule = $subModules[$index];
        $job->setCurrentItem(sprintf(__('Processing template %d/%d...', 'builderius'), $index + 1, count($subModules)));

        if (isset($subModule['content_config']) && is_array($subModule['content_config'])) {
            $config = $subModule['content_config'];

            // Process attachment converters
            if (isset($config[ConfigToHierarchicalConfigConverter::CONFIG_MODULES_KEY]) && is_array($config[ConfigToHierarchicalConfigConverter::CONFIG_MODULES_KEY])) {
                foreach ($config[ConfigToHierarchicalConfigConverter::CONFIG_MODULES_KEY] as $ids => $modConf) {
                    if (is_array($modConf['settings'])) {
                        foreach ($modConf['settings'] as $k => $settConf) {
                            if ($this->ieAttachmentConvertersProvider->hasAttachmentConverter($settConf['name'])) {
                                $converter = $this->ieAttachmentConvertersProvider->getAttachmentConverter($settConf['name']);
                                $config[ConfigToHierarchicalConfigConverter::CONFIG_MODULES_KEY][$ids]['settings'][$k] =
                                    $converter->convertOnImport($tempLocation, $settConf);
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
                            $converter->convertOnImport($tempLocation, $settConf);
                    }
                }
            }

            // Version conversion + content check
            $config = $this->configVersionConverter->convert($config);
            $this->contentConfigChecker->check($config);

            $releaseConfig['sub_modules'][$index]['content_config'] = $config;
        }

        $job->setDataValue('release_config', $releaseConfig);
        $job->setDataValue('sub_module_index', $index + 1);
        $job->incrementProcessedItems();

        return ($index + 1) >= count($subModules);
    }

    /**
     * Phase: release — Create release post + DSM posts, store wp_data.
     */
    public function phaseRelease(BatchJob $job): void
    {
        $releaseConfig = $job->getDataValue('release_config');
        $job->setCurrentItem(__('Creating release...', 'builderius'));

        // Version & tags handling
        $version = $releaseConfig['tag'] ?? $releaseConfig['version'];
        unset($releaseConfig['tag']);
        $releaseConfig['version'] = $version;
        $tags = $releaseConfig['tags'] ?? [];
        if (in_array('auto', $tags)) {
            $tags = array_filter($tags, fn($item) => $item !== 'auto');
        }

        $count = 1;
        while (!$this->checkSameVersionReleases($version, $tags)) {
            if ($count > 1) {
                $previousTag = $count === 2 ? "copy" : "copy-" . ($count - 1);
                $tags = array_filter($tags, fn($tag) => $tag !== $previousTag);
            }
            $tagToAdd = $count === 1 ? "copy" : "copy-$count";
            $tags[] = $tagToAdd;
            $count++;
        }
        $releaseConfig['tags'] = $tags;

        // Create release post
        $preparedPost = new \stdClass;
        $preparedPost->post_title = $releaseConfig['version'];
        $preparedPost->post_type = BulderiusReleasePostType::POST_TYPE;
        $preparedPost->post_excerpt = $releaseConfig['description'] ?? '';
        $preparedPost->post_status = 'draft';
        $preparedPost->post_author = apply_filters('builderius_get_current_user', wp_get_current_user())->ID;
        $preparedPost->post_date = current_time('mysql');
        $preparedPost->post_date_gmt = get_gmt_from_date($preparedPost->post_date);

        $postId = wp_insert_post(wp_slash((array) $preparedPost), true);

        if (is_wp_error($postId)) {
            $job->markFailed($postId->get_error_message());
            return;
        }

        wp_set_object_terms($postId, $tags, BuilderiusReleaseTagTaxonomy::NAME);

        /*
         * Kept on the release, not consumed here: the pages a module condition
         * points at are created by the wp_data phase, which has not run yet. The
         * extraction listener resolves them once it has, for this import and for
         * every later re-extraction of the same release.
         */
        if (!empty($releaseConfig['post_references']) && is_array($releaseConfig['post_references'])) {
            update_post_meta(
                $postId,
                ModuleConditionPostRebinder::RELEASE_META_KEY,
                wp_slash(json_encode($releaseConfig['post_references'], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_IGNORE))
            );
        }

        // Create DSM posts
        foreach ($releaseConfig['sub_modules'] as $subModule) {
            $this->createDSMPost($postId, $subModule);
        }

        // Store WP data as post meta
        if (isset($releaseConfig['wp_data']) && !empty($releaseConfig['wp_data'])) {
            $wpData = $releaseConfig['wp_data'];

            // Upload files as private attachments
            if (!empty($wpData['_file_contents'])) {
                require_once(ABSPATH . 'wp-admin/includes/image.php');
                global $wpdb;
                $fileAttachments = [];
                $postSlugs = array_column($wpData['posts'] ?? [], 'post_name');
                foreach ($wpData['_file_contents'] as $filename => $base64Data) {
                    $existingId = $this->findExistingAttachmentByFilename($wpdb, $filename, $postSlugs);
                    if ($existingId) {
                        $fileAttachments[$filename] = $existingId;
                        continue;
                    }

                    $upload = wp_upload_bits($filename, null, base64_decode($base64Data));
                    if (!$upload['error']) {
                        $wpFiletype = wp_check_filetype($upload['file']);
                        $attachment = [
                            'post_mime_type' => $wpFiletype['type'],
                            'post_title' => sanitize_file_name($filename),
                            'post_content' => '',
                            'post_status' => 'private',
                            'post_parent' => $postId,
                        ];
                        $attachmentId = wp_insert_attachment($attachment, $upload['file'], $postId);
                        if (!is_wp_error($attachmentId)) {
                            $attachmentData = wp_generate_attachment_metadata($attachmentId, $upload['file']);
                            wp_update_attachment_metadata($attachmentId, $attachmentData);
                            $fileAttachments[$filename] = $attachmentId;
                        }
                    }
                }
                unset($wpData['_file_contents']);
                if (!empty($fileAttachments)) {
                    $wpData['_file_attachments'] = $fileAttachments;
                }
            }

            update_post_meta(
                $postId,
                'wp_data',
                wp_slash(json_encode($wpData, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_IGNORE))
            );
        }

        $job->setDataValue('release_id', $postId);
        $job->incrementProcessedItems();

        // Import WP data BEFORE extraction so that pages exist when
        // the extraction listener creates page/post templates.
        $releaseConfig = $job->getDataValue('release_config');
        $wpData = $releaseConfig['wp_data'] ?? [];
        if (!empty($wpData)) {
            $job->setPhase('wp_data');
            $job->setDataValue('wp_data_step', 'categories');
            $job->setDataValue('wp_data_post_offset', 0);
        } else {
            $job->setPhase('extract');
        }
    }

    /**
     * Phase: extract — Call extractRelease resolver.
     *
     * WP data is imported before this phase (in phaseWpData) so that pages
     * exist when the extraction listener creates page/post templates.
     * The event listener resolves DSM references during extraction.
     */
    public function phaseExtract(BatchJob $job): void
    {
        $releaseId = $job->getDataValue('release_id');
        $job->setCurrentItem(__('Extracting release...', 'builderius'));

        // An entity the extractor refuses is skipped rather than aborting the run — every
        // template is deleted up front, so throwing would lose the ones not yet recreated.
        // Skipping is right; doing it silently was not. Anything refused is collected here
        // and reported, so a partial import stops looking like a clean one.
        $rejections = [];
        $collect = static function (string $message) use (&$rejections): void {
            $rejections[] = $message;
        };
        add_action('builderius_deliverable_extraction_rejected', $collect, 10, 1);

        try {
            $this->releaseExtractResolver->process(['id' => $releaseId]);
        } finally {
            remove_action('builderius_deliverable_extraction_rejected', $collect, 10);
        }

        foreach (array_unique($rejections) as $rejection) {
            $job->addError($rejection);
        }

        $job->incrementProcessedItems();
        $job->setPhase('finalize');
    }

    /**
     * Phase: wp_data — Process WP data in batches (categories, posts, options, menus).
     * Returns true when all WP data is processed.
     */
    public function phaseWpData(BatchJob $job): bool
    {
        $releaseId = $job->getDataValue('release_id');
        $releaseConfig = $job->getDataValue('release_config');
        $wpData = $releaseConfig['wp_data'] ?? [];
        $step = $job->getDataValue('wp_data_step', 'categories');
        $action = $job->getDataValue('action', 'extract');

        // Read selections and file attachments
        $selectionsOption = get_option('builderius_wp_data_import_selections', '');
        $hasSelections = is_array($selectionsOption) && !empty($selectionsOption['selections']);
        $selectedSlugs = $hasSelections ? $selectionsOption['selections'] : null;
        $clearExisting = $hasSelections ? ($selectionsOption['clear_existing'] ?? []) : [];

        // Get file attachments from release post meta
        $wpDataJson = get_post_meta($releaseId, 'wp_data', true);
        $storedWpData = !empty($wpDataJson) ? json_decode($wpDataJson, true) : [];
        $fileAttachments = $storedWpData['_file_attachments'] ?? [];

        // Get protected slugs from DSMs
        $protectedSlugs = $this->getReferencedSlugs($releaseId);

        switch ($step) {
            case 'categories':
                $job->setCurrentItem(__('Importing categories...', 'builderius'));

                // Fire extensibility event before processing
                try {
                    $importEvent = new WpDataResponseEvent($wpData, [
                        'selected_slugs' => $selectedSlugs,
                        'clear_existing' => $clearExisting,
                    ]);
                    $this->eventDispatcher->dispatch($importEvent, 'builderius_release_import_data');

                    // Listeners report what they could not place — field groups belonging to
                    // a plugin that is not installed, for instance — by writing them back on
                    // the event. Silently dropping them made an import that lost half a
                    // release look successful.
                    foreach ($importEvent->getData()['_unimported'] ?? [] as $unimported) {
                        $job->addError((string) $unimported);
                    }
                } catch (\Throwable $e) {
                    error_log('[Builderius] builderius_release_import_data failed: ' . $e->getMessage());
                }

                if (isset($wpData['categories'])) {
                    $categories = $wpData['categories'];
                    if ($selectedSlugs !== null) {
                        $selectedCatSlugs = $selectedSlugs['categories'] ?? [];
                        $categories = array_filter($categories, fn($cat) => in_array($cat['slug'] ?? '', $selectedCatSlugs, true));
                    }
                    if (!empty($clearExisting['categories'])) {
                        $this->clearAllCategories();
                    }
                    $this->processCategories(array_values($categories));
                }

                $job->setDataValue('wp_data_step', 'taxonomies');
                return false;

            case 'taxonomies':
                $job->setCurrentItem(__('Importing taxonomy terms...', 'builderius'));
                if (isset($wpData['taxonomies']) && is_array($wpData['taxonomies'])) {
                    foreach ($wpData['taxonomies'] as $taxonomy => $terms) {
                        if (!taxonomy_exists($taxonomy) || !is_array($terms)) {
                            continue;
                        }

                        $selectionKey = 'tax_terms_' . $taxonomy;
                        if ($selectedSlugs !== null) {
                            $selectedTermSlugs = $selectedSlugs[$selectionKey] ?? [];
                            $terms = array_filter($terms, fn($term) => in_array($term['slug'] ?? '', $selectedTermSlugs, true));
                        }

                        if (!empty($clearExisting[$selectionKey])) {
                            $this->clearAllTerms($taxonomy, $protectedSlugs[$taxonomy] ?? []);
                        }

                        $this->processTerms($taxonomy, array_values($terms));
                    }
                }
                $job->setDataValue('wp_data_step', 'posts');
                return false;

            case 'posts':
                if (!isset($wpData['posts'])) {
                    $job->setDataValue('wp_data_step', 'options');
                    return false;
                }

                $posts = $wpData['posts'];
                if ($selectedSlugs !== null) {
                    $selectedPostSlugs = $selectedSlugs['posts'] ?? [];
                    $selectedPageSlugs = $selectedSlugs['pages'] ?? [];
                    $allSelectedSlugs = array_merge($selectedPostSlugs, $selectedPageSlugs);
                    foreach ($this->cptConfigProvider->getAllRegisteredPostTypes() as $cptSlug) {
                        $allSelectedSlugs = array_merge($allSelectedSlugs, $selectedSlugs[$cptSlug] ?? []);
                    }
                    $posts = array_values(array_filter($posts, fn($post) => in_array($post['post_name'] ?? '', $allSelectedSlugs, true)));
                }

                $offset = $job->getDataValue('wp_data_post_offset', 0);

                // Apply clear flags once (on first batch only)
                if ($offset === 0) {
                    if (!empty($clearExisting['posts'])) {
                        $this->clearAllPosts($protectedSlugs['posts'] ?? []);
                    }
                    if (!empty($clearExisting['pages'])) {
                        $this->clearAllPages($protectedSlugs['pages'] ?? []);
                    }
                    foreach ($this->cptConfigProvider->getAllRegisteredPostTypes() as $cptSlug) {
                        if (!empty($clearExisting[$cptSlug])) {
                            $this->clearAllCptPosts($cptSlug, $protectedSlugs[$cptSlug] ?? []);
                        }
                    }
                }

                $batch = array_slice($posts, $offset, self::POSTS_BATCH_SIZE);
                if (!empty($batch)) {
                    $firstPost = $batch[0];
                    $job->setCurrentItem(sprintf(
                        __('Importing posts %d/%d...', 'builderius'),
                        min($offset + self::POSTS_BATCH_SIZE, count($posts)),
                        count($posts)
                    ));
                    $this->processPosts($batch, $fileAttachments);
                    $job->incrementProcessedItems(count($batch));
                }

                $nextOffset = $offset + self::POSTS_BATCH_SIZE;
                if ($nextOffset >= count($posts)) {
                    $job->setDataValue('wp_data_step', 'options');
                } else {
                    $job->setDataValue('wp_data_post_offset', $nextOffset);
                }

                return false;

            case 'options':
                $job->setCurrentItem(__('Importing options...', 'builderius'));
                if (isset($wpData['options'])) {
                    $selectedOptions = $selectedSlugs !== null ? ($selectedSlugs['options'] ?? []) : null;
                    $this->processOptions($wpData['options'], $selectedOptions);
                }
                $job->setDataValue('wp_data_step', 'menus');
                return false;

            case 'menus':
                $job->setCurrentItem(__('Importing menus...', 'builderius'));
                if (isset($wpData['menu'])) {
                    $menus = $wpData['menu'];
                    if ($selectedSlugs !== null) {
                        $selectedMenuNames = $selectedSlugs['menus'] ?? [];
                        $menus = array_filter($menus, fn($items, $menuName) => in_array($menuName, $selectedMenuNames, true), ARRAY_FILTER_USE_BOTH);
                    }
                    if (!empty($clearExisting['menus'])) {
                        $this->clearAllMenus();
                    }
                    $this->processMenus($menus);
                }
                $job->setPhase('extract');
                return true;
        }

        return true;
    }

    /**
     * Phase: finalize — Resolve references, cleanup.
     */
    public function phaseFinalize(BatchJob $job): void
    {
        $releaseId = $job->getDataValue('release_id');
        $job->setCurrentItem(__('Finalizing...', 'builderius'));

        // Re-resolve sub-module references after posts are created
        $this->resolveSubModuleReferences($releaseId);

        // Flush runtime cache
        $this->cache->flush();

        // Clean up selections option
        delete_option('builderius_wp_data_import_selections');

        // Handle publish for starters
        if ($job->getType() === 'starter') {
            $publish = $job->getDataValue('publish', false);
            $isPublishable = $job->getDataValue('is_publishable', true);

            if ($isPublishable && $publish) {
                $this->releasePublishResolver->process(['id' => $releaseId]);
            } elseif (!$isPublishable) {
                $this->releaseDeleteResolver->process(['id' => $releaseId]);
            }
        }

        // Publish for import if action is 'publish'
        if ($job->getType() === 'import') {
            $action = $job->getDataValue('action', 'extract');
            if ($action === 'publish') {
                $this->releasePublishResolver->process(['id' => $releaseId]);
            }
        }

        // Clean up temp directory
        $workDir = $job->getDataValue('work_dir');
        if ($workDir && is_dir($workDir)) {
            $filesystem = $this->getFileSystem();
            $filesystem->rmdir($workDir, true);
        }

        $job->incrementProcessedItems();
        $job->markComplete();
    }

    // ---------------------------------------------------------------
    // WP Data Processing (from WpDataOnReleaseActionEventListener)
    // ---------------------------------------------------------------

    private function processCategories(array $categories): void
    {
        foreach ($categories as $categoryData) {
            $existing = get_category_by_slug($categoryData['slug']);
            if ($existing) {
                wp_update_term($existing->term_id, 'category', [
                    'name' => $categoryData['name'],
                    'description' => $categoryData['description'],
                    'slug' => $categoryData['slug'],
                ]);
            } else {
                wp_insert_term($categoryData['name'], 'category', [
                    'description' => $categoryData['description'],
                    'slug' => $categoryData['slug'],
                ]);
            }
        }
    }

    private function processPosts(array $posts, array $fileAttachments): void
    {
        $categorySlugsToIds = [];
        $allCategories = get_categories(['hide_empty' => false]);
        foreach ($allCategories as $cat) {
            $categorySlugsToIds[$cat->slug] = $cat->term_id;
        }

        foreach ($posts as $postData) {
            $postType = $postData['post_type'] ?? 'post';
            $existing = $this->findPostBySlug($postData['post_name'], $postType);

            $postArgs = [
                'post_name' => $postData['post_name'],
                'post_title' => html_entity_decode($postData['post_title'], ENT_QUOTES | ENT_HTML5, 'UTF-8'),
                'post_type' => $postType,
                'post_content' => $this->postContentConverter->convertContentOnImport('', $postData['post_content']),
                'post_excerpt' => $postData['post_excerpt'],
                'post_status' => $postData['post_status'],
            ];

            // wp_slash: wp_insert_post()/wp_update_post() unslash what they are
            // given, so a literal backslash in the content or the title is
            // stripped on the way in — a regex, a Windows path, an escaped
            // quote. Every other wp_insert_post in this file already slashes;
            // the carried-post loop was the one that did not.
            if ($existing) {
                $postArgs['ID'] = $existing->ID;
                $postId = wp_update_post(wp_slash($postArgs));
            } else {
                $postId = wp_insert_post(wp_slash($postArgs));
            }

            if (is_wp_error($postId)) {
                continue;
            }

            if (isset($postData['post_meta']) && is_array($postData['post_meta'])) {
                // get_post_meta() wraps every value in an array — unwrap on import
                // so that scalar values are stored as scalars, not serialized arrays.
                //
                // wp_slash for the same reason the post args above are slashed:
                // add_post_meta()/update_post_meta() unslash, which strips literal
                // backslashes out of regex patterns, paths and escaped quotes. It
                // is deep, so it reaches inside the normalized array too.
                //
                // The normalizer undoes the wrapping all the way down. One
                // maybe_unserialize undid exactly one layer and storing re-applied
                // exactly one, so a value the pre-fix code had already buried stayed
                // buried at that depth for good — found three deep in a shipped
                // starter on 2026-10-06.
                foreach ($postData['post_meta'] as $metaKey => $metaValue) {
                    if (is_array($metaValue)) {
                        delete_post_meta($postId, $metaKey);
                        foreach ($metaValue as $single) {
                            add_post_meta($postId, $metaKey, wp_slash(PostMetaValueNormalizer::normalize($single)));
                        }
                    } else {
                        update_post_meta($postId, $metaKey, wp_slash(PostMetaValueNormalizer::normalize($metaValue)));
                    }
                }
            }

            if (!empty($postData['featured_image'])) {
                $existingThumbnailId = get_post_thumbnail_id($postId);
                $skipFeaturedImage = false;
                if ($existingThumbnailId) {
                    $existingFile = get_post_meta($existingThumbnailId, '_wp_attached_file', true);
                    if ($existingFile && str_contains(basename($existingFile), pathinfo($postData['featured_image'], PATHINFO_FILENAME))) {
                        $skipFeaturedImage = true;
                    }
                }

                if (!$skipFeaturedImage) {
                    // Check if the base image (without post-slug prefix) already exists
                    // from module setting converter imports
                    global $wpdb;
                    $existingAttachmentId = $this->findFeaturedImageAttachment(
                        $wpdb,
                        $postData['featured_image'],
                        $postData['post_name'] ?? ''
                    );

                    if ($existingAttachmentId) {
                        set_post_thumbnail($postId, $existingAttachmentId);
                    } elseif (isset($fileAttachments[$postData['featured_image']])) {
                        $sourceAttachmentId = $fileAttachments[$postData['featured_image']];
                        $sourcePath = get_attached_file($sourceAttachmentId);

                        if ($sourcePath && file_exists($sourcePath)) {
                            $upload = wp_upload_bits($postData['featured_image'], null, file_get_contents($sourcePath));
                            if (!$upload['error']) {
                                require_once(ABSPATH . 'wp-admin/includes/image.php');
                                $wpFiletype = wp_check_filetype($upload['file']);
                                $attachment = [
                                    'post_mime_type' => $wpFiletype['type'],
                                    'post_title' => sanitize_file_name($postData['featured_image']),
                                    'post_content' => '',
                                    'post_status' => 'inherit',
                                ];
                                $attachmentId = wp_insert_attachment($attachment, $upload['file'], $postId);
                                if (!is_wp_error($attachmentId)) {
                                    $attachmentData = wp_generate_attachment_metadata($attachmentId, $upload['file']);
                                    wp_update_attachment_metadata($attachmentId, $attachmentData);
                                    set_post_thumbnail($postId, $attachmentId);
                                }
                            }
                        }
                    }
                }
            }

            if (isset($postData['post_categories']) && $postType === 'post') {
                $categoryIds = [];
                foreach ($postData['post_categories'] as $categorySlug) {
                    if (isset($categorySlugsToIds[$categorySlug])) {
                        $categoryIds[] = $categorySlugsToIds[$categorySlug];
                    }
                }
                wp_set_post_categories($postId, $categoryIds);
            }

            // Custom taxonomy term assignments — resolve slugs to existing term IDs
            // (terms are created in the taxonomies step). Only assign when at least
            // one slug resolves, to avoid wiping existing assignments.
            if (isset($postData['post_terms']) && is_array($postData['post_terms'])) {
                foreach ($postData['post_terms'] as $taxonomy => $termSlugs) {
                    if (!taxonomy_exists($taxonomy) || !is_array($termSlugs)) {
                        continue;
                    }
                    $termIds = [];
                    foreach ($termSlugs as $termSlug) {
                        $term = get_term_by('slug', $termSlug, $taxonomy);
                        if ($term) {
                            $termIds[] = (int) $term->term_id;
                        }
                    }
                    if (!empty($termIds)) {
                        wp_set_object_terms($postId, $termIds, $taxonomy);
                    }
                }
            }
        }
    }

    private function processTerms(string $taxonomy, array $terms): void
    {
        foreach ($terms as $termData) {
            $slug = $termData['slug'] ?? '';
            if ($slug === '') {
                continue;
            }
            $name = $termData['name'] ?? $slug;
            $description = $termData['description'] ?? '';
            $existing = get_term_by('slug', $slug, $taxonomy);

            if ($existing) {
                wp_update_term($existing->term_id, $taxonomy, [
                    'name' => $name,
                    'description' => $description,
                    'slug' => $slug,
                ]);
            } else {
                wp_insert_term($name, $taxonomy, [
                    'description' => $description,
                    'slug' => $slug,
                ]);
            }
        }

        // Second pass — assign parents now that every term exists.
        foreach ($terms as $termData) {
            $slug = $termData['slug'] ?? '';
            $parentSlug = $termData['parent'] ?? '';
            if ($slug === '' || $parentSlug === '') {
                continue;
            }
            $term = get_term_by('slug', $slug, $taxonomy);
            $parent = get_term_by('slug', $parentSlug, $taxonomy);
            if ($term && $parent) {
                wp_update_term($term->term_id, $taxonomy, ['parent' => $parent->term_id]);
            }
        }
    }

    private function clearAllTerms(string $taxonomy, array $protectedSlugs = []): void
    {
        $terms = get_terms(['taxonomy' => $taxonomy, 'hide_empty' => false]);
        if (!is_array($terms)) {
            return;
        }
        foreach ($terms as $term) {
            if (in_array($term->slug, $protectedSlugs, true)) {
                continue;
            }
            wp_delete_term($term->term_id, $taxonomy);
        }
    }

    private function processOptions(array $options, ?array $selectedOptions): void
    {
        if ($options['show_on_front'] === 'page') {
            $processPageOnFront = $selectedOptions === null || !empty($selectedOptions['page_on_front']);
            $processPageForPosts = $selectedOptions === null || !empty($selectedOptions['page_for_posts']);

            if ($processPageOnFront || $processPageForPosts) {
                update_option('show_on_front', 'page');
            }

            if ($processPageOnFront && !empty($options['page_on_front'])) {
                $frontPage = get_page_by_path($options['page_on_front']);
                if ($frontPage) {
                    update_option('page_on_front', $frontPage->ID);
                }
            }

            if ($processPageForPosts && !empty($options['page_for_posts'])) {
                $postsPage = get_page_by_path($options['page_for_posts']);
                if ($postsPage) {
                    update_option('page_for_posts', $postsPage->ID);
                }
            }
        } else {
            update_option('show_on_front', 'posts');
        }

        $processPermalinks = $selectedOptions === null || !empty($selectedOptions['permalink_structure']);
        if ($processPermalinks && !empty($options['permalink_structure'])) {
            update_option('permalink_structure', $options['permalink_structure']);
            flush_rewrite_rules();
        }
    }

    private function processMenus(array $menus): void
    {
        foreach ($menus as $menuName => $menuItems) {
            $menuExists = wp_get_nav_menu_object($menuName);

            if (!$menuExists) {
                $menuId = wp_create_nav_menu($menuName);
            } else {
                $menuId = $menuExists->term_id;
                $existingItems = wp_get_nav_menu_items($menuId);
                if (is_array($existingItems)) {
                    foreach ($existingItems as $existingItem) {
                        wp_delete_post($existingItem->ID, true);
                    }
                }
            }

            $existingMenuItemsByTitle = [];
            $existingMenuItems = wp_get_nav_menu_items($menuId);
            if ($existingMenuItems) {
                foreach ($existingMenuItems as $item) {
                    $existingMenuItemsByTitle[$item->title] = $item->ID;
                }
            }

            $oldToNewIds = [];
            foreach ($menuItems as $menuItem) {
                $itemArgs = [
                    'menu-item-title' => $menuItem['title'],
                    'menu-item-url' => $menuItem['url'],
                    'menu-item-status' => 'publish',
                    'menu-item-position' => $menuItem['order'],
                ];

                $parentId = $menuItem['parent_id'] ?? 0;
                if ($parentId && isset($oldToNewIds[$parentId])) {
                    $itemArgs['menu-item-parent-id'] = $oldToNewIds[$parentId];
                }

                switch ($menuItem['type']) {
                    case 'post':
                        $post = get_page_by_path($menuItem['object'], OBJECT, 'post');
                        if ($post) {
                            $itemArgs['menu-item-object'] = 'post';
                            $itemArgs['menu-item-object-id'] = $post->ID;
                            $itemArgs['menu-item-type'] = 'post_type';
                        }
                        break;
                    case 'page':
                        $page = get_page_by_path($menuItem['object']);
                        if ($page) {
                            $itemArgs['menu-item-object'] = 'page';
                            $itemArgs['menu-item-object-id'] = $page->ID;
                            $itemArgs['menu-item-type'] = 'post_type';
                        }
                        break;
                    case 'category':
                        $category = get_category_by_slug($menuItem['object']);
                        if ($category) {
                            $itemArgs['menu-item-object'] = 'category';
                            $itemArgs['menu-item-object-id'] = $category->term_id;
                            $itemArgs['menu-item-type'] = 'taxonomy';
                        }
                        break;
                    default:
                        $itemArgs['menu-item-type'] = 'custom';
                        break;
                }

                $oldId = $menuItem['id'] ?? 0;
                if (isset($existingMenuItemsByTitle[$menuItem['title']])) {
                    $newId = wp_update_nav_menu_item($menuId, $existingMenuItemsByTitle[$menuItem['title']], $itemArgs);
                } else {
                    $newId = wp_update_nav_menu_item($menuId, 0, $itemArgs);
                }

                if ($oldId && !is_wp_error($newId)) {
                    $oldToNewIds[$oldId] = $newId;
                }
            }
        }
    }

    // ---------------------------------------------------------------
    // Reference resolution (from WpDataOnReleaseActionEventListener)
    // ---------------------------------------------------------------

    private function resolveSubModuleReferences(int $releaseId): void
    {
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

            if (isset($applyRules['reference'])) {
                $reference = $applyRules['reference'];
                if (!isset($reference['type'], $reference['slug'])) {
                    continue;
                }
                $post = $this->findPostBySlug($reference['slug'], $reference['type']);
                if (!$post) {
                    continue;
                }
                $newRules = ApplyRulesConfigRebinder::rebind($applyRules, $reference['type'], $post->ID);
                $newRules['reference'] = $reference;
                $attributes['apply_rules_config'] = $newRules;
                update_post_meta($subModulePost->ID, 'attributes', wp_slash(json_encode($attributes, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_IGNORE)));
                continue;
            }

            $postId = $this->extractPostIdFromConditions($applyRules['conditions']['rules'] ?? []);
            if (!$postId) {
                continue;
            }

            $existingPost = get_post($postId);
            if ($existingPost) {
                $attributes['apply_rules_config']['reference'] = [
                    'type' => $existingPost->post_type,
                    'slug' => $existingPost->post_name,
                ];
                update_post_meta($subModulePost->ID, 'attributes', wp_slash(json_encode($attributes, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_IGNORE)));
                continue;
            }

            $entityType = $this->getDsmEntityType($subModulePost);
            if (!$entityType) {
                continue;
            }
            $post = $this->findPostByTitle($subModulePost->post_title, $entityType);
            if (!$post) {
                continue;
            }
            $newRules = ApplyRulesConfigRebinder::rebind($applyRules, $entityType, $post->ID);
            $newRules['reference'] = ['type' => $entityType, 'slug' => $post->post_name];
            $attributes['apply_rules_config'] = $newRules;
            update_post_meta($subModulePost->ID, 'attributes', wp_slash(json_encode($attributes, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_IGNORE)));
        }
    }

    // ---------------------------------------------------------------
    // Helper methods
    // ---------------------------------------------------------------

    private function createDSMPost(int $releaseId, array $subModuleConfig): void
    {
        $preparedPost = new \stdClass;
        $preparedPost->post_type = BulderiusDeliverableSubModulePostType::POST_TYPE;
        $preparedPost->post_title = html_entity_decode($subModuleConfig['name'], ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $preparedPost->post_name = $subModuleConfig['name'];
        $preparedPost->post_excerpt = json_encode([
            BuilderiusDeliverableSubModule::TYPE_FIELD => $subModuleConfig['type'],
            BuilderiusDeliverableSubModule::TECHNOLOGY_FIELD => $subModuleConfig['technology'],
            BuilderiusDeliverableSubModule::ENTITY_TYPE_FIELD => $subModuleConfig['entity_type']
        ]);
        $preparedPost->post_parent = $releaseId;
        $preparedPost->post_author = apply_filters('builderius_get_current_user', wp_get_current_user())->ID;
        $preparedPost->post_date = current_time('mysql');
        $preparedPost->post_date_gmt = get_gmt_from_date($preparedPost->post_date);

        $postId = wp_insert_post(wp_slash((array) $preparedPost), true);
        if (is_wp_error($postId)) {
            return;
        }

        $post = get_post($postId);
        $post->post_content = json_encode(
            $this->contentProvider->getContent($subModuleConfig['technology'], $subModuleConfig['content_config']),
            JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_IGNORE
        );
        remove_all_filters('content_save_pre');
        wp_update_post($post);
        update_post_meta($postId, BuilderiusDeliverableSubModule::CONTENT_CONFIG_FIELD, wp_slash(json_encode($subModuleConfig['content_config'], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_IGNORE)));
        update_post_meta($postId, BuilderiusDeliverableSubModule::ATTRIBUTES_FIELD, wp_slash(json_encode($subModuleConfig['attributes'], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_IGNORE)));
    }

    private function checkSameVersionReleases(string $version, array $tags = []): bool
    {
        $tagTerms = empty($tags) ? [] : get_terms([
            'taxonomy' => BuilderiusReleaseTagTaxonomy::NAME,
            'name' => $tags,
            'fields' => 'slugs'
        ]);
        if (empty($tagTerms) && !empty($tags) || count($tagTerms) < count($tags)) {
            foreach ($tags as $tag) {
                $slug = sanitize_title($tag);
                if (!in_array($slug, $tagTerms)) {
                    $tagTerms[] = $slug;
                }
            }
        }
        $args = [
            'post_type' => BulderiusReleasePostType::POST_TYPE,
            'title' => $version,
            'posts_per_page' => 1,
            'no_found_rows' => true,
            'post_status' => get_post_stati(),
            'tax_query' => ['relation' => 'AND'],
        ];
        if (!empty($tagTerms)) {
            foreach ($tagTerms as $term) {
                $args['tax_query'][] = [
                    'taxonomy' => BuilderiusReleaseTagTaxonomy::NAME,
                    'field' => 'slug',
                    'terms' => $term,
                    'operator' => 'IN',
                ];
            }
        } else {
            $args['tax_query'][] = [
                'taxonomy' => BuilderiusReleaseTagTaxonomy::NAME,
                'operator' => 'NOT EXISTS',
            ];
        }

        return empty($this->wpQuery->query($args));
    }

    private function getReferencedSlugs(int $releaseId): array
    {
        $protected = ['pages' => [], 'posts' => []];
        $subModulePosts = get_posts([
            'post_parent' => $releaseId,
            'post_type' => 'builderius_dsm',
            'posts_per_page' => -1,
            'post_status' => 'any',
        ]);

        foreach ($subModulePosts as $subModulePost) {
            $attributesJson = get_post_meta($subModulePost->ID, 'attributes', true);
            if (empty($attributesJson)) continue;
            $attributes = json_decode($attributesJson, true);
            if (!is_array($attributes)) continue;
            $applyRules = $attributes['apply_rules_config'] ?? [];

            $reference = $applyRules['reference'] ?? null;
            if (isset($reference['type'], $reference['slug'])) {
                $this->addProtectedSlug($protected, $reference['type'], $reference['slug']);
                continue;
            }

            $postId = $this->extractPostIdFromConditions($applyRules['conditions']['rules'] ?? []);
            if ($postId) {
                $post = get_post($postId);
                if ($post) {
                    $this->addProtectedSlug($protected, $post->post_type, $post->post_name);
                }
            }
        }

        return $protected;
    }

    private function addProtectedSlug(array &$protected, string $postType, string $slug): void
    {
        $key = $postType === 'page' ? 'pages' : ($postType === 'post' ? 'posts' : $postType);
        if (!isset($protected[$key])) {
            $protected[$key] = [];
        }
        $protected[$key][] = $slug;
    }

    /**
     * Find an existing media attachment by filename, also checking without post-slug prefix.
     *
     * During export, featured images are stored as {post_slug}_{original_filename}.
     * The original file may already exist from module setting converter imports,
     * so we check both the full prefixed name and the base filename.
     */
    private function findExistingAttachmentByFilename(\wpdb $wpdb, string $filename, array $postSlugs): ?int
    {
        $existingId = $wpdb->get_var($wpdb->prepare(
            "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_wp_attached_file' AND meta_value LIKE %s LIMIT 1",
            '%' . $wpdb->esc_like($filename)
        ));
        if ($existingId) {
            return (int) $existingId;
        }

        foreach ($postSlugs as $slug) {
            $prefix = $slug . '_';
            if (str_starts_with($filename, $prefix)) {
                $baseFilename = substr($filename, strlen($prefix));
                if ($baseFilename === '') {
                    continue;
                }
                $existingId = $wpdb->get_var($wpdb->prepare(
                    "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_wp_attached_file' AND meta_value LIKE %s LIMIT 1",
                    '%' . $wpdb->esc_like($baseFilename)
                ));
                if ($existingId) {
                    return (int) $existingId;
                }
            }
        }

        return null;
    }

    /**
     * Find an existing attachment for a featured image filename.
     * Strips the post-slug prefix and checks for the base filename.
     */
    private function findFeaturedImageAttachment(\wpdb $wpdb, string $featuredImageName, string $postSlug): ?int
    {
        $prefix = $postSlug . '_';
        if ($postSlug && str_starts_with($featuredImageName, $prefix)) {
            $baseFilename = substr($featuredImageName, strlen($prefix));
            if ($baseFilename !== '') {
                $existingId = $wpdb->get_var($wpdb->prepare(
                    "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_wp_attached_file' AND meta_value LIKE %s LIMIT 1",
                    '%' . $wpdb->esc_like($baseFilename)
                ));
                if ($existingId) {
                    return (int) $existingId;
                }
            }
        }

        return null;
    }

    private function findPostBySlug(string $slug, string $postType): ?\WP_Post
    {
        $posts = get_posts(['name' => $slug, 'post_type' => $postType, 'post_status' => 'any', 'numberposts' => 1]);
        return !empty($posts) ? $posts[0] : null;
    }

    private function getDsmEntityType(\WP_Post $dsmPost): ?string
    {
        $excerpt = json_decode($dsmPost->post_excerpt, true);
        return $excerpt['entity_type'] ?? null;
    }

    private function findPostByTitle(string $title, string $postType): ?\WP_Post
    {
        global $wpdb;
        $postId = $wpdb->get_var($wpdb->prepare(
            "SELECT ID FROM {$wpdb->posts} WHERE post_title = %s AND post_type = %s AND post_status NOT IN ('trash', 'auto-draft') LIMIT 1",
            $title,
            $postType
        ));
        return $postId ? get_post((int) $postId) : null;
    }

    private function extractPostIdFromConditions(array $rules): ?int
    {
        foreach ($rules as $rule) {
            if (isset($rule['name'], $rule['value']) && in_array($rule['name'], ApplyRulesConfigRebinder::BINDING_RULE_NAMES, true)) {
                return (int) $rule['value'];
            }
            if (isset($rule['rules']) && is_array($rule['rules'])) {
                $id = $this->extractPostIdFromConditions($rule['rules']);
                if ($id !== null) return $id;
            }
        }
        return null;
    }

    private function generateApplyRulesConfig(string $postType, int $postId): array
    {
        return ApplyRulesConfigRebinder::generate($postType, $postId);
    }

    private function clearAllCategories(): void
    {
        foreach (get_categories(['hide_empty' => false]) as $cat) {
            if ($cat->slug !== 'uncategorized') wp_delete_term($cat->term_id, 'category');
        }
    }

    private function clearAllPosts(array $protectedSlugs = []): void
    {
        foreach (get_posts(['post_type' => 'post', 'post_status' => 'any', 'numberposts' => -1]) as $post) {
            if (!in_array($post->post_name, $protectedSlugs, true)) wp_delete_post($post->ID, true);
        }
    }

    private function clearAllPages(array $protectedSlugs = []): void
    {
        foreach (get_posts(['post_type' => 'page', 'post_status' => 'any', 'numberposts' => -1]) as $page) {
            if (!in_array($page->post_name, $protectedSlugs, true)) wp_delete_post($page->ID, true);
        }
    }

    private function clearAllMenus(): void
    {
        foreach (wp_get_nav_menus() as $menu) {
            wp_delete_nav_menu($menu->term_id);
        }
    }

    private function clearAllCptPosts(string $postType, array $protectedSlugs = []): void
    {
        foreach (get_posts(['post_type' => $postType, 'post_status' => 'any', 'numberposts' => -1]) as $post) {
            if (!in_array($post->post_name, $protectedSlugs, true)) wp_delete_post($post->ID, true);
        }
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

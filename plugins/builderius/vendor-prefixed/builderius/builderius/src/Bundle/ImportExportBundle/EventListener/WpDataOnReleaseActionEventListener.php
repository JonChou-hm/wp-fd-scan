<?php

namespace Builderius\Bundle\ImportExportBundle\EventListener;

use Builderius\Bundle\ImportExportBundle\Converter\ImportExportPostContentAttachmentConverter;
use Builderius\Bundle\ImportExportBundle\Event\WpDataResponseEvent;
use Builderius\Bundle\ImportExportBundle\Model\BatchJob;
use Builderius\Bundle\ImportExportBundle\Provider\ImportExportCptConfigProvidersProviderInterface;
use Builderius\Bundle\TemplateBundle\Cache\BuilderiusRuntimeObjectCache;
use Builderius\Bundle\TemplateBundle\Event\PostContainingEvent;
use Builderius\Swoop\Bundle\KernelBundle\EventDispatcher\EventDispatcher;
use Builderius\Bundle\ImportExportBundle\Converter\PostMetaValueNormalizer;
use Builderius\Bundle\ImportExportBundle\Converter\ApplyRulesConfigRebinder;
use Builderius\Bundle\ImportExportBundle\Converter\ModuleConditionPostRebinder;
use Builderius\Bundle\DeliverableBundle\Model\BuilderiusDeliverableSubModule;
use Builderius\Bundle\TemplateBundle\Provider\Content\Template\BuilderiusTemplateContentProviderInterface;

class WpDataOnReleaseActionEventListener
{
    /** @var int[] Release IDs already processed in this request (prevents double-fire on extract+publish) */
    private static array $processedReleases = [];

    public function __construct(
        private BuilderiusRuntimeObjectCache $cache,
        private ImportExportPostContentAttachmentConverter $postContentConverter,
        private ImportExportCptConfigProvidersProviderInterface $cptConfigProvider,
        private EventDispatcher $eventDispatcher,
        private BuilderiusTemplateContentProviderInterface $contentProvider
    ) {
    }

    /**
     * Fires BEFORE extraction or publish.
     * Creates WP data (pages, posts, categories, menus) so that template
     * references can be resolved to real post IDs during extraction/publish.
     */
    public function onBeforeReleaseAction(PostContainingEvent $event): void
    {
        $releasePost = $event->getPost();

        if (in_array($releasePost->ID, self::$processedReleases, true)) {
            return;
        }

        // Skip WP data processing during batch import — the batch endpoint handles
        // it. Asked as a question about KINDS: more than one job can be running,
        // so "the current job" is no longer a thing to read.
        if (BatchJob::isRunning(['import', 'starter'])) {
            $this->resolveSubModuleReferences($releasePost->ID);
            $this->rebindModuleConditions($releasePost->ID);
            $this->cache->flush();
            self::$processedReleases[] = $releasePost->ID;
            delete_option('builderius_wp_data_import_selections');
            return;
        }

        // Collect slugs referenced by page/post templates in this release —
        // these must be protected from "clear all" deletion.
        $protectedSlugs = $this->getReferencedSlugs($releasePost->ID);

        // 1. Create WP data first (pages/posts must exist before reference resolution)
        $wpDataJson = get_post_meta($releasePost->ID, 'wp_data', true);
        if (!empty($wpDataJson)) {
            $wpData = json_decode($wpDataJson, true);
            if (is_array($wpData) && !empty($wpData)) {
                $selectionsOption = get_option('builderius_wp_data_import_selections', '');
                $fileAttachments = $wpData['_file_attachments'] ?? [];
                $sourceUrl = get_post_meta($releasePost->ID, '_builderius_source_url', true) ?: '';
                $destinationUrl = untrailingslashit(get_site_url());
                $this->processWpData($wpData, $fileAttachments, $selectionsOption, $protectedSlugs, $sourceUrl, $destinationUrl);
            }
        }

        // 2. Resolve template references — runs ALWAYS, not just when wp_data
        //    is present. Handles both reference-format DSMs and stale post_id DSMs.
        //    For stale IDs, uses DSM title + entity_type to find the matching post.
        $this->resolveSubModuleReferences($releasePost->ID);

        // 2b. Re-point the post ids inside module rendering conditions, for the
        //     same reason and at the same moment: the pages they name now exist.
        $this->rebindModuleConditions($releasePost->ID);

        // 3. Flush runtime cache — the import step may have cached sub-module
        //    objects with unresolved apply_rules_config (e.g. when starter import
        //    and extraction run in the same PHP request). Without this flush,
        //    createRelease() would return stale cached sub-modules and page
        //    templates would silently fail to be created.
        $this->cache->flush();

        self::$processedReleases[] = $releasePost->ID;

        // wp_data and file attachments are kept on the release post —
        // the release is an immutable artifact that can be re-extracted/published

        delete_option('builderius_wp_data_import_selections');
    }

    /**
     * Re-point the post ids inside every module rendering condition in a release.
     *
     * Runs after the pages exist and BEFORE extraction, so the working entities
     * the extractor builds carry the local ids. The DSM's compiled html is
     * rebuilt from the corrected config, because that html is what a published
     * release renders from and the condition is baked into it as a literal.
     *
     * A release imported before the export started recording references has none,
     * and is left exactly as it is: see ModuleConditionPostRebinder.
     */
    private function rebindModuleConditions(int $releaseId): void
    {
        $referencesJson = get_post_meta($releaseId, ModuleConditionPostRebinder::RELEASE_META_KEY, true);

        if (empty($referencesJson)) {
            return;
        }

        $references = json_decode((string) $referencesJson, true);

        if (!is_array($references) || !$references) {
            return;
        }

        $resolve = function (string $slug, string $type): ?int {
            $post = $this->findPostBySlug($slug, $type);

            return $post instanceof \WP_Post ? $post->ID : null;
        };

        $subModulePosts = get_posts([
            'post_parent' => $releaseId,
            'post_type' => 'builderius_dsm',
            'posts_per_page' => -1,
            'post_status' => 'any',
        ]);

        foreach ($subModulePosts as $subModulePost) {
            $configJson = get_post_meta($subModulePost->ID, BuilderiusDeliverableSubModule::CONTENT_CONFIG_FIELD, true);

            if (empty($configJson)) {
                continue;
            }

            $config = json_decode((string) $configJson, true);

            if (!is_array($config)) {
                continue;
            }

            $result = ModuleConditionPostRebinder::rebind($config, $references, $resolve);

            foreach ($result['unresolved'] as $note) {
                // Reported rather than guessed. A condition left pointing at a
                // foreign id hides one block; inventing a target could reveal one.
                do_action(
                    'builderius_deliverable_extraction_rejected',
                    sprintf(
                        /* translators: 1: entity name, 2: what could not be resolved */
                        __('%1$s: a rendering condition still points at post %2$s.', 'builderius'),
                        $subModulePost->post_title,
                        $note
                    )
                );
            }

            if ($result['moved'] < 1) {
                continue;
            }

            update_post_meta(
                $subModulePost->ID,
                BuilderiusDeliverableSubModule::CONTENT_CONFIG_FIELD,
                wp_slash(json_encode($result['config'], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_IGNORE))
            );

            $excerpt = json_decode((string) $subModulePost->post_excerpt, true);
            $technology = is_array($excerpt)
                ? ($excerpt[BuilderiusDeliverableSubModule::TECHNOLOGY_FIELD] ?? null)
                : null;

            if (!$technology) {
                continue;
            }

            $subModulePost->post_content = json_encode(
                $this->contentProvider->getContent($technology, $result['config']),
                JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_IGNORE
            );
            remove_all_filters('content_save_pre');
            wp_update_post($subModulePost);
        }
    }

    /**
     * Find sub_module posts that have unresolved references or stale post IDs
     * and update their apply_rules_config with the real post IDs.
     *
     * Handles three cases:
     * 1. DSMs with `reference` key → resolve by slug (import from ZIP)
     * 2. DSMs with valid `post_id` → add reference for future safety
     * 3. DSMs with stale `post_id` (post doesn't exist) → find matching post
     *    by DSM title + entity_type (the DSM title = original page/post title)
     *
     * In all cases, the `reference` key is preserved so subsequent extractions
     * can re-resolve without depending on post IDs remaining stable.
     */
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

            // Path 1: Has reference key → resolve by slug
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
                $newRules['reference'] = $reference; // Preserve for future re-resolution
                $attributes['apply_rules_config'] = $newRules;
                update_post_meta(
                    $subModulePost->ID,
                    'attributes',
                    wp_slash(json_encode($attributes, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_IGNORE))
                );
                continue;
            }

            // Path 2: No reference — extract post_id from conditions
            $postId = $this->extractPostIdFromConditions($applyRules['conditions']['rules'] ?? []);
            if (!$postId) {
                continue;
            }

            $existingPost = get_post($postId);
            if ($existingPost) {
                // Post exists — add reference for future re-resolution safety
                $attributes['apply_rules_config']['reference'] = [
                    'type' => $existingPost->post_type,
                    'slug' => $existingPost->post_name,
                ];
                update_post_meta(
                    $subModulePost->ID,
                    'attributes',
                    wp_slash(json_encode($attributes, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_IGNORE))
                );
                continue;
            }

            // Path 3: Stale post_id — find matching post by DSM title + entity_type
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
            update_post_meta(
                $subModulePost->ID,
                'attributes',
                wp_slash(json_encode($attributes, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_IGNORE))
            );
        }
    }

    /**
     * Collects slugs referenced by DSMs in this release, grouped by post type.
     * Handles both reference-format DSMs and post_id-format DSMs.
     * Stale post_ids (posts that no longer exist) are skipped — they don't need
     * protection since clear_existing can't delete them anyway.
     *
     * @return array<string, string[]> Keys are post types ('pages', 'posts', or CPT slugs), values are arrays of post slugs.
     */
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
            if (empty($attributesJson)) {
                continue;
            }

            $attributes = json_decode($attributesJson, true);
            if (!is_array($attributes)) {
                continue;
            }

            $applyRules = $attributes['apply_rules_config'] ?? [];

            // Path 1: Has reference key → use slug directly
            $reference = $applyRules['reference'] ?? null;
            if (isset($reference['type'], $reference['slug'])) {
                $this->addProtectedSlug($protected, $reference['type'], $reference['slug']);
                continue;
            }

            // Path 2: No reference — extract post_id from conditions
            $postId = $this->extractPostIdFromConditions($applyRules['conditions']['rules'] ?? []);
            if (!$postId) {
                continue;
            }

            // Protect only if the post currently exists
            $post = get_post($postId);
            if ($post) {
                $this->addProtectedSlug($protected, $post->post_type, $post->post_name);
            }
        }

        return $protected;
    }

    private function addProtectedSlug(array &$protected, string $postType, string $slug): void
    {
        if ($postType === 'page') {
            $protected['pages'][] = $slug;
        } elseif ($postType === 'post') {
            $protected['posts'][] = $slug;
        } else {
            if (!isset($protected[$postType])) {
                $protected[$postType] = [];
            }
            $protected[$postType][] = $slug;
        }
    }

    private function findPostBySlug(string $slug, string $postType): ?\WP_Post
    {
        $posts = get_posts([
            'name' => $slug,
            'post_type' => $postType,
            'post_status' => 'any',
            'numberposts' => 1,
        ]);

        return !empty($posts) ? $posts[0] : null;
    }

    /**
     * Extracts the entity_type from a DSM post's excerpt JSON.
     * Returns the post type (e.g., 'page', 'post', 'movie') or null.
     */
    private function getDsmEntityType(\WP_Post $dsmPost): ?string
    {
        $excerpt = json_decode($dsmPost->post_excerpt, true);
        return $excerpt['entity_type'] ?? null;
    }

    /**
     * Finds a WP post by exact title and post type.
     * Used to resolve stale post_id references when the original ID no longer exists
     * but the post was recreated (by processWpData) with the same title.
     */
    private function findPostByTitle(string $title, string $postType): ?\WP_Post
    {
        global $wpdb;
        $postId = $wpdb->get_var($wpdb->prepare(
            "SELECT ID FROM {$wpdb->posts} WHERE post_title = %s AND post_type = %s AND post_status NOT IN ('trash', 'auto-draft') LIMIT 1",
            $title,
            $postType
        ));

        return $postId ? get_post((int)$postId) : null;
    }

    /**
     * Extracts the post ID from apply_rules_config conditions.
     * Handles multiple legacy condition names: post_id, page_with_id, blog_post_with_id.
     */
    private function extractPostIdFromConditions(array $rules): ?int
    {
        foreach ($rules as $rule) {
            if (isset($rule['name'], $rule['value'])
                && in_array($rule['name'], ApplyRulesConfigRebinder::BINDING_RULE_NAMES, true)
            ) {
                return (int)$rule['value'];
            }

            if (isset($rule['rules']) && is_array($rule['rules'])) {
                $id = $this->extractPostIdFromConditions($rule['rules']);
                if ($id !== null) {
                    return $id;
                }
            }
        }

        return null;
    }

    private function generateApplyRulesConfig(string $postType, int $postId): array
    {
        return ApplyRulesConfigRebinder::generate($postType, $postId);
    }

    // ──────────────────────────────────────────────────────────
    // URL Rewriting
    // ──────────────────────────────────────────────────────────

    /**
     * Replace source site URLs with destination site URLs in a string.
     * Handles both http and https variants of the source.
     */
    private function rewriteUrls(string $content, string $sourceUrl, string $destinationUrl): string
    {
        if (empty($sourceUrl) || empty($destinationUrl) || $sourceUrl === $destinationUrl || $content === '') {
            return $content;
        }

        $variants = [$sourceUrl];
        if (str_starts_with($sourceUrl, 'https://')) {
            $variants[] = 'http://' . substr($sourceUrl, 8);
        } elseif (str_starts_with($sourceUrl, 'http://')) {
            $variants[] = 'https://' . substr($sourceUrl, 7);
        }

        return str_replace($variants, $destinationUrl, $content);
    }

    /**
     * Recursively rewrite URLs in meta values (strings, arrays, nested structures).
     */
    private function rewriteUrlsInMeta($value, string $sourceUrl, string $destinationUrl)
    {
        if (empty($sourceUrl) || empty($destinationUrl) || $sourceUrl === $destinationUrl) {
            return $value;
        }

        if (is_string($value)) {
            return $this->rewriteUrls($value, $sourceUrl, $destinationUrl);
        }

        if (is_array($value)) {
            foreach ($value as $k => $v) {
                $value[$k] = $this->rewriteUrlsInMeta($v, $sourceUrl, $destinationUrl);
            }
        }

        return $value;
    }

    // ──────────────────────────────────────────────────────────
    // WP Data Processing
    // ──────────────────────────────────────────────────────────

    /**
     * @param array $data         The full wp_data from the release
     * @param array $fileAttachments  File attachment mappings
     * @param mixed $selectionsOption The stored selections option (array with 'selections' + 'clear_existing', or empty)
     * @param array $protectedSlugs  Slugs referenced by release DSMs — must not be deleted by "clear all"
     */
    private function processWpData(array $data, array $fileAttachments, $selectionsOption, array $protectedSlugs = [], string $sourceUrl = '', string $destinationUrl = ''): void
    {
        // When selectionsOption is empty (starters, headless, no UI): default merge all items
        $hasSelections = is_array($selectionsOption) && !empty($selectionsOption['selections']);

        $selectedSlugs = $hasSelections ? $selectionsOption['selections'] : null;
        $clearExisting = $hasSelections ? ($selectionsOption['clear_existing'] ?? []) : [];

        // Allow extensions to process their own data (CPT configs, field groups)
        // BEFORE posts — CPTs must be registered before their posts can be created
        try {
            $importEvent = new WpDataResponseEvent($data, [
                'selected_slugs' => $selectedSlugs,
                'clear_existing' => $clearExisting,
            ]);
            $this->eventDispatcher->dispatch($importEvent, 'builderius_release_import_data');
        } catch (\Throwable $e) {
            error_log('[Builderius] builderius_release_import_data failed: ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
        }

        if (isset($data['categories'])) {
            $categories = $data['categories'];
            if ($selectedSlugs !== null) {
                $selectedCatSlugs = $selectedSlugs['categories'] ?? [];
                $categories = array_filter($categories, function ($cat) use ($selectedCatSlugs) {
                    return in_array($cat['slug'] ?? '', $selectedCatSlugs, true);
                });
            }

            if (!empty($clearExisting['categories'])) {
                $this->clearAllCategories();
            }

            $this->processCategories(array_values($categories), $sourceUrl, $destinationUrl);
        }

        // Custom taxonomy terms — runs after configs (taxonomy registered) and
        // before posts (so post term assignments can resolve).
        if (isset($data['taxonomies']) && is_array($data['taxonomies'])) {
            foreach ($data['taxonomies'] as $taxonomy => $terms) {
                if (!taxonomy_exists($taxonomy) || !is_array($terms)) {
                    continue;
                }

                $selectionKey = 'tax_terms_' . $taxonomy;
                if ($selectedSlugs !== null) {
                    $selectedTermSlugs = $selectedSlugs[$selectionKey] ?? [];
                    $terms = array_filter($terms, function ($term) use ($selectedTermSlugs) {
                        return in_array($term['slug'] ?? '', $selectedTermSlugs, true);
                    });
                }

                if (!empty($clearExisting[$selectionKey])) {
                    $this->clearAllTerms($taxonomy, $protectedSlugs[$taxonomy] ?? []);
                }

                $this->processTerms($taxonomy, array_values($terms), $sourceUrl, $destinationUrl);
            }
        }

        if (isset($data['posts'])) {
            $posts = $data['posts'];
            if ($selectedSlugs !== null) {
                $selectedPostSlugs = $selectedSlugs['posts'] ?? [];
                $selectedPageSlugs = $selectedSlugs['pages'] ?? [];
                $allSelectedSlugs = array_merge($selectedPostSlugs, $selectedPageSlugs);
                // Include CPT selection slugs
                foreach ($this->cptConfigProvider->getAllRegisteredPostTypes() as $cptSlug) {
                    $allSelectedSlugs = array_merge($allSelectedSlugs, $selectedSlugs[$cptSlug] ?? []);
                }
                $posts = array_filter($posts, function ($post) use ($allSelectedSlugs) {
                    return in_array($post['post_name'] ?? '', $allSelectedSlugs, true);
                });
            }

            // Apply clear flags per type — protect referenced slugs
            if (!empty($clearExisting['posts'])) {
                $this->clearAllPosts($protectedSlugs['posts'] ?? []);
            }
            if (!empty($clearExisting['pages'])) {
                $this->clearAllPages($protectedSlugs['pages'] ?? []);
            }
            // Clear CPT posts if requested
            foreach ($this->cptConfigProvider->getAllRegisteredPostTypes() as $cptSlug) {
                if (!empty($clearExisting[$cptSlug])) {
                    $this->clearAllCptPosts($cptSlug, $protectedSlugs[$cptSlug] ?? []);
                }
            }

            $this->processPosts(array_values($posts), $fileAttachments, $sourceUrl, $destinationUrl);
        }

        if (isset($data['options'])) {
            $selectedOptions = null;
            if ($selectedSlugs !== null) {
                $selectedOptions = $selectedSlugs['options'] ?? [];
            }
            $this->processOptions($data['options'], $selectedOptions);
        }

        if (isset($data['menu'])) {
            $menus = $data['menu'];
            if ($selectedSlugs !== null) {
                $selectedMenuNames = $selectedSlugs['menus'] ?? [];
                $menus = array_filter($menus, function ($items, $menuName) use ($selectedMenuNames) {
                    return in_array($menuName, $selectedMenuNames, true);
                }, ARRAY_FILTER_USE_BOTH);
            }

            if (!empty($clearExisting['menus'])) {
                $this->clearAllMenus();
            }

            $this->processMenus($menus, $sourceUrl, $destinationUrl);
        }
    }

    // ──────────────────────────────────────────────────────────
    // Clear helpers — delete ALL items of a type before import
    // ──────────────────────────────────────────────────────────

    private function clearAllCategories(): void
    {
        $categories = get_categories(['hide_empty' => false]);
        foreach ($categories as $category) {
            if ($category->slug === 'uncategorized') {
                continue;
            }
            wp_delete_term($category->term_id, 'category');
        }
    }

    private function clearAllTerms(string $taxonomy, array $protectedSlugs = []): void
    {
        $terms = get_terms([
            'taxonomy' => $taxonomy,
            'hide_empty' => false,
        ]);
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

    private function clearAllPosts(array $protectedSlugs = []): void
    {
        $posts = get_posts([
            'post_type' => 'post',
            'post_status' => 'any',
            'numberposts' => -1,
        ]);
        foreach ($posts as $post) {
            if (in_array($post->post_name, $protectedSlugs, true)) {
                continue;
            }
            wp_delete_post($post->ID, true);
        }
    }

    private function clearAllPages(array $protectedSlugs = []): void
    {
        $pages = get_posts([
            'post_type' => 'page',
            'post_status' => 'any',
            'numberposts' => -1,
        ]);
        foreach ($pages as $page) {
            if (in_array($page->post_name, $protectedSlugs, true)) {
                continue;
            }
            wp_delete_post($page->ID, true);
        }
    }

    private function clearAllMenus(): void
    {
        $menus = wp_get_nav_menus();
        foreach ($menus as $menu) {
            wp_delete_nav_menu($menu->term_id);
        }
    }

    private function clearAllCptPosts(string $postType, array $protectedSlugs = []): void
    {
        $posts = get_posts([
            'post_type' => $postType,
            'post_status' => 'any',
            'numberposts' => -1,
        ]);
        foreach ($posts as $post) {
            if (in_array($post->post_name, $protectedSlugs, true)) {
                continue;
            }
            wp_delete_post($post->ID, true);
        }
    }

    // ──────────────────────────────────────────────────────────
    // Process methods — always merge logic (update existing, create new)
    // ──────────────────────────────────────────────────────────

    private function processCategories(array $categories, string $sourceUrl = '', string $destinationUrl = ''): void
    {
        foreach ($categories as $categoryData) {
            $description = $this->rewriteUrls($categoryData['description'] ?? '', $sourceUrl, $destinationUrl);
            $existing = get_category_by_slug($categoryData['slug']);

            if ($existing) {
                wp_update_term(
                    $existing->term_id,
                    'category',
                    [
                        'name' => $categoryData['name'],
                        'description' => $description,
                        'slug' => $categoryData['slug'],
                    ]
                );
            } else {
                wp_insert_term(
                    $categoryData['name'],
                    'category',
                    [
                        'description' => $description,
                        'slug' => $categoryData['slug'],
                    ]
                );
            }
        }
    }

    /**
     * Insert/update custom taxonomy terms (merge by slug). Parent assignment is
     * deferred to a second pass so child terms resolve their parent slug
     * regardless of ordering in the export.
     */
    private function processTerms(string $taxonomy, array $terms, string $sourceUrl = '', string $destinationUrl = ''): void
    {
        foreach ($terms as $termData) {
            $slug = $termData['slug'] ?? '';
            if ($slug === '') {
                continue;
            }
            $name = $termData['name'] ?? $slug;
            $description = $this->rewriteUrls($termData['description'] ?? '', $sourceUrl, $destinationUrl);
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

    private function processPosts(array $posts, array $fileAttachments, string $sourceUrl = '', string $destinationUrl = ''): void
    {
        $categorySlugsToIds = [];
        $allCategories = get_categories(['hide_empty' => false]);
        foreach ($allCategories as $cat) {
            $categorySlugsToIds[$cat->slug] = $cat->term_id;
        }

        foreach ($posts as $postData) {
            $postType = $postData['post_type'] ?? 'post';
            $existing = $this->findPostBySlug($postData['post_name'], $postType);

            $postContent = $this->postContentConverter->convertContentOnImport('', $postData['post_content']);

            $postArgs = [
                'post_name' => $postData['post_name'],
                'post_title' => html_entity_decode($postData['post_title'], ENT_QUOTES | ENT_HTML5, 'UTF-8'),
                'post_type' => $postType,
                'post_content' => $this->rewriteUrls($postContent, $sourceUrl, $destinationUrl),
                'post_excerpt' => $this->rewriteUrls($postData['post_excerpt'] ?? '', $sourceUrl, $destinationUrl),
                'post_status' => $postData['post_status'],
            ];

            // wp_slash: wp_insert_post()/wp_update_post() unslash what they are
            // given, so a literal backslash in the content or the title is
            // stripped on the way in. Every other wp_insert_post in this bundle
            // already slashes; the carried-post loop was the one that did not.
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
                // The normalizer undoes the wrapping all the way down, so a value
                // buried by the pre-fix code comes back out instead of staying there.
                //
                // wp_slash last of all: add_post_meta()/update_post_meta() unslash,
                // which strips literal backslashes out of regex patterns, paths and
                // escaped quotes. It is deep, so it reaches inside the array too.
                //
                // Normalize BEFORE rewriting URLs, never after. A pre-fix release
                // carries its values as serialized STRINGS, and rewriting a URL
                // inside one edits the body without touching the `s:NN:` byte count
                // in front of it — so the string no longer unserializes, and what
                // got stored was the broken text. It only bites when the two
                // domains differ in length, which is most of the time.
                foreach ($postData['post_meta'] as $metaKey => $metaValue) {
                    if (is_array($metaValue)) {
                        delete_post_meta($postId, $metaKey);
                        foreach ($metaValue as $single) {
                            add_post_meta($postId, $metaKey, wp_slash($this->rewriteUrlsInMeta(
                                PostMetaValueNormalizer::normalize($single),
                                $sourceUrl,
                                $destinationUrl
                            )));
                        }
                    } else {
                        update_post_meta($postId, $metaKey, wp_slash($this->rewriteUrlsInMeta(
                            PostMetaValueNormalizer::normalize($metaValue),
                            $sourceUrl,
                            $destinationUrl
                        )));
                    }
                }
            }

            if (!empty($postData['featured_image'])) {
                // If the post already has a thumbnail derived from the same source file, keep it
                $existingThumbnailId = get_post_thumbnail_id($postId);
                $skipFeaturedImage = false;
                if ($existingThumbnailId) {
                    $existingFile = get_post_meta($existingThumbnailId, '_wp_attached_file', true);
                    if ($existingFile && str_contains(basename($existingFile), pathinfo($postData['featured_image'], PATHINFO_FILENAME))) {
                        $skipFeaturedImage = true;
                    }
                }

                if ($skipFeaturedImage) {
                    // Same featured image already set — skip
                } elseif (isset($fileAttachments[$postData['featured_image']])) {
                    $sourceAttachmentId = $fileAttachments[$postData['featured_image']];
                    $sourcePath = get_attached_file($sourceAttachmentId);

                    if ($sourcePath && file_exists($sourcePath)) {
                        $upload = wp_upload_bits($postData['featured_image'], null, file_get_contents($sourcePath));

                        if (!$upload['error']) {
                            $wpFiletype = wp_check_filetype($upload['file']);
                            $attachment = [
                                'post_mime_type' => $wpFiletype['type'],
                                'post_title' => sanitize_file_name($postData['featured_image']),
                                'post_content' => '',
                                'post_status' => 'inherit',
                            ];

                            require_once(ABSPATH . 'wp-admin/includes/image.php');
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

            if (isset($postData['post_categories']) && $postType === 'post') {
                $categoryIds = [];
                foreach ($postData['post_categories'] as $categorySlug) {
                    if (isset($categorySlugsToIds[$categorySlug])) {
                        $categoryIds[] = $categorySlugsToIds[$categorySlug];
                    }
                }
                wp_set_post_categories($postId, $categoryIds);
            }

            // Custom taxonomy term assignments — resolve slugs to existing term
            // IDs (terms are created in the taxonomies step). Only assign when at
            // least one slug resolves, to avoid wiping existing assignments.
            if (isset($postData['post_terms']) && is_array($postData['post_terms'])) {
                foreach ($postData['post_terms'] as $taxonomy => $termSlugs) {
                    if (!taxonomy_exists($taxonomy) || !is_array($termSlugs)) {
                        continue;
                    }
                    $termIds = [];
                    foreach ($termSlugs as $termSlug) {
                        $term = get_term_by('slug', $termSlug, $taxonomy);
                        if ($term) {
                            $termIds[] = (int)$term->term_id;
                        }
                    }
                    if (!empty($termIds)) {
                        wp_set_object_terms($postId, $termIds, $taxonomy);
                    }
                }
            }
        }
    }

    /**
     * @param array $options        The options data from wp_data
     * @param array|null $selectedOptions  Per-key selections (null = process all)
     */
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

        // Permalink structure
        $processPermalinks = $selectedOptions === null || !empty($selectedOptions['permalink_structure']);
        if ($processPermalinks && !empty($options['permalink_structure'])) {
            update_option('permalink_structure', $options['permalink_structure']);
            flush_rewrite_rules();
        }
    }

    private function processMenus(array $menus, string $sourceUrl = '', string $destinationUrl = ''): void
    {
        foreach ($menus as $menuName => $menuItems) {
            $menuExists = wp_get_nav_menu_object($menuName);

            if (!$menuExists) {
                $menuId = wp_create_nav_menu($menuName);
            } else {
                $menuId = $menuExists->term_id;

                // Always clear existing items before importing (merge = update menu structure)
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
                    'menu-item-url' => $this->rewriteUrls($menuItem['url'] ?? '', $sourceUrl, $destinationUrl),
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
}

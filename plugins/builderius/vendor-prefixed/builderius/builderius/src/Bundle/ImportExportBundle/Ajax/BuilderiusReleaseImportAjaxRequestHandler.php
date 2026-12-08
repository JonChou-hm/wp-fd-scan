<?php

namespace Builderius\Bundle\ImportExportBundle\Ajax;

use Builderius\Bundle\DeliverableBundle\Model\BuilderiusDeliverableSubModule;
use Builderius\Bundle\DeliverableBundle\Registration\BulderiusDeliverableSubModulePostType;
use Builderius\Bundle\GraphQLBundle\Executor\BuilderiusEntitiesGraphQLQueriesExecutorInterface;
use Builderius\Bundle\ImportExportBundle\Converter\ImportExportPostContentAttachmentConverter;
use Builderius\Bundle\ImportExportBundle\Provider\ImportExportAttachmentConvertersProviderInterface;
use Builderius\Bundle\ImportExportBundle\Provider\ImportExportCptConfigProvidersProviderInterface;
use Builderius\Bundle\ReleaseBundle\Registration\BuilderiusReleaseTagTaxonomy;
use Builderius\Bundle\ReleaseBundle\Registration\BulderiusReleasePostType;
use Builderius\Bundle\TemplateBundle\Checker\ContentConfig\BuilderiusTemplateContentConfigCheckerInterface;
use Builderius\Bundle\TemplateBundle\Converter\ConfigToHierarchicalConfigConverter;
use Builderius\Bundle\TemplateBundle\Converter\Version\BuilderiusTemplateConfigVersionConverterInterface;
use Builderius\Bundle\TemplateBundle\Event\ConfigContainingEvent;
use Builderius\Bundle\TemplateBundle\Event\PostContainingEvent;
use Builderius\Bundle\TemplateBundle\Provider\Content\Template\BuilderiusTemplateContentProviderInterface;
use Builderius\Swoop\Bundle\KernelBundle\EventDispatcher\EventDispatcher;
use Builderius\Swoop\Bundle\RequestBundle\Handler\RequestHandlerInterface;
use Builderius\Bundle\ImportExportBundle\Converter\PostMetaValueNormalizer;
use Builderius\Bundle\ImportExportBundle\Converter\ApplyRulesConfigRebinder;
use Builderius\Bundle\ImportExportBundle\Converter\ModuleConditionPostRebinder;

class BuilderiusReleaseImportAjaxRequestHandler implements RequestHandlerInterface
{
    use RequiresBuilderiusDeveloper;

    const ACTION_NAME = 'builderius_release_import';

    public function __construct(
        private BuilderiusTemplateContentProviderInterface $contentProvider,
        private BuilderiusTemplateConfigVersionConverterInterface $configVersionConverter,
        private BuilderiusTemplateContentConfigCheckerInterface $contentConfigChecker,
        private ImportExportAttachmentConvertersProviderInterface $ieAttachmentConvertersProvider,
        private EventDispatcher $eventDispatcher,
        private BuilderiusEntitiesGraphQLQueriesExecutorInterface $graphQLQueriesExecutor,
        private \WP_Query $wpQuery,
        private ImportExportPostContentAttachmentConverter $postContentConverter,
        private ImportExportCptConfigProvidersProviderInterface $cptConfigProvider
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
        if (!isset($_FILES['file'])) {
            wp_send_json(['message' => __('missing required parameter "file"', 'builderius')], 400);
        }
        try {
            $results = $this->processReleaseArchive($_FILES['file']['tmp_name']);

            wp_send_json(
                $results['release']['data'],
                201
            );
        } catch (\Exception $e) {
            wp_send_json(
                ['message' => __(method_exists($e, 'getFullMessage') ? $e->getFullMessage() : $e->getMessage())],
                400
            );
        }
    }

    /**
     * @throws \Exception
     */
    public function processReleaseArchive(string $zipPath): array
    {
        /*
         * A full release import is minutes of work, not seconds.
         *
         * Installing the Architecture Studio starter measured 43.6s on a local
         * machine with nothing else running: download, unzip, then create every
         * template, component and page it contains. PHP's default web limit is 30s
         * and most shared hosts set the same, so the request was killed partway —
         * surfacing as a 500 from deep inside validation rather than as a timeout,
         * with a half-imported site left behind.
         *
         * Guarded because hosts may disable set_time_limit(); where they do, the
         * import is no worse off than before.
         */
        if (function_exists('set_time_limit')) {
            @set_time_limit(0);
        }
        wp_raise_memory_limit('admin');

        $releaseConfig = $this->insertTemplatePackage($zipPath);
        if ($releaseConfig instanceof \WP_Error) {
            throw new \Exception($releaseConfig->get_error_message(), 400);
        }

        return $this->processReleaseConfig($releaseConfig);
    }

    /**
     * @throws \Exception
     */
    public function processReleaseConfig($releaseConfig): array
    {
        $version = $releaseConfig['tag'] ?? $releaseConfig['version'];
        unset($releaseConfig['tag']);
        $releaseConfig['version'] = $version;
        $tags = $releaseConfig['tags'] ?? [];
        if (in_array('auto', $tags)) {
            $tags = array_filter($tags, function ($item) {
                return $item !== 'auto';
            });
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

        // Do NOT resolve references here — pages from wp_data may not exist yet.
        // References are resolved during extraction/publish by
        // WpDataOnReleaseActionEventListener::resolveSubModuleReferences()
        // after wp_data pages have been created.

        foreach ($releaseConfig['sub_modules'] as $key => $subModule) {
            if (isset($subModule['content_config']) && is_array($subModule['content_config'])) {
                $config = $subModule['content_config'];
                $config = $this->configVersionConverter->convert($config);
                $this->contentConfigChecker->check($config);
                $releaseConfig['sub_modules'][$key]['content_config'] = $config;
            }
        }
        $preparedPost = new \stdClass;
        $preparedPost->post_title = $releaseConfig['version'];
        $preparedPost->post_type = BulderiusReleasePostType::POST_TYPE;
        $preparedPost->post_excerpt = $releaseConfig['description'];
        $preparedPost->post_status = 'draft';
        $preparedPost->post_author = apply_filters('builderius_get_current_user', wp_get_current_user())->ID;
        $preparedPost->post_date = current_time('mysql');
        $preparedPost->post_date_gmt = get_gmt_from_date($preparedPost->post_date);

        $postId = wp_insert_post(wp_slash((array)$preparedPost), true);

        if (is_wp_error($postId)) {
            /** @var \WP_Error $postId */
            if ('db_insert_error' === $postId->get_error_code()) {
                throw new \Exception($postId->get_error_message(), 500);
            } else {
                throw new \Exception($postId->get_error_message(), 400);
            }
        }
        wp_set_object_terms($postId, $tags, BuilderiusReleaseTagTaxonomy::NAME);

        // Resolved later, by the extraction listener: see phaseRelease() in
        // ImportBatchProcessor for why it cannot happen here.
        if (!empty($releaseConfig['post_references']) && is_array($releaseConfig['post_references'])) {
            update_post_meta(
                $postId,
                ModuleConditionPostRebinder::RELEASE_META_KEY,
                wp_slash(json_encode($releaseConfig['post_references'], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_IGNORE))
            );
        }

        $post = get_post($postId);
        foreach ($releaseConfig['sub_modules'] as $subModule) {
            $this->createDSMPost($post->ID, $subModule);
        }

        // Store WP data as post meta for deferred processing on extraction/publish
        if (isset($releaseConfig['wp_data']) && !empty($releaseConfig['wp_data'])) {
            $wpData = $releaseConfig['wp_data'];

            // Upload files as private attachments on the release post
            if (!empty($wpData['_file_contents'])) {
                require_once(ABSPATH . 'wp-admin/includes/image.php');
                global $wpdb;
                $fileAttachments = [];
                $postSlugs = array_column($wpData['posts'] ?? [], 'post_name');
                foreach ($wpData['_file_contents'] as $filename => $base64Data) {
                    // Reuse existing attachment if one with the same filename already exists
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

            // Persist source site URL for URL rewriting during extraction/publish
            if (!empty($wpData['source_site_url'])) {
                update_post_meta($postId, '_builderius_source_url', $wpData['source_site_url']);
                unset($wpData['source_site_url']);
            }

            update_post_meta(
                $postId,
                'wp_data',
                wp_slash(json_encode($wpData, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_IGNORE))
            );
        }

        $this->eventDispatcher->dispatch(new PostContainingEvent($post), 'builderius_release_created');
        $queries = [
            [
                'name' => 'release',
                'query' => 'query {
                            release(id: ' . $post->ID . ') {
                                id
                                version
                                tags
                                description
                                status
                                sub_modules {
                                    id
                                    name
                                    type
                                    technology
                                    entity_type
                                }
                                created_at
                                author {
                                    display_name
                                }
                            }
                        }'
            ]
        ];

        return $this->graphQLQueriesExecutor->execute($queries);
    }

    private function updateApplyRulesConfig(array &$releaseConfig): void
    {
        foreach ($releaseConfig['sub_modules'] as &$subModule) {
            if (isset($subModule['attributes']['apply_rules_config']['reference'])) {
                $version = $subModule['attributes']['apply_rules_config']['version'];
                $reference = $subModule['attributes']['apply_rules_config']['reference'];

                // Validate that reference has necessary fields
                if (isset($reference['type'], $reference['slug'])) {
                    $newId = $this->findIdByReference($reference['type'], $reference['slug']);

                    if ($newId) {
                        $rebound = ApplyRulesConfigRebinder::rebind(
                            $subModule['attributes']['apply_rules_config'],
                            $reference['type'],
                            $newId
                        );
                        $rebound['version'] = $version;
                        $subModule['attributes']['apply_rules_config'] = $rebound;
                    } else {
                        // Log or handle cases where the ID cannot be found
                        error_log("Unable to find ID for reference: " . json_encode($reference));
                    }
                }
            }
        }
    }
    private function findIdByReference(string $type, string $slug): ?int
    {
        $args = [
            'name'        => $slug,
            'post_type'   => $type,
            'post_status' => 'any',
            'numberposts' => 1,
        ];

        $posts = get_posts($args);

        if (!empty($posts)) {
            return $posts[0]->ID;
        }

        return null; // Return null if no matching post is found
    }

    private function generateApplyRulesConfig(string $postType, int $postId): array
    {
        if ($postType === 'page') {
            $location = 'pages';
        } elseif ($postType === 'post') {
            $location = 'blog_posts';
        } else {
            $location = 'custom_posts';
        }

        $andRules = [];

        // CPTs require a post_type condition alongside post_id
        if ($location === 'custom_posts') {
            $andRules[] = [
                'name' => 'post_type',
                'operator' => 'equals',
                'value' => $postType,
            ];
        }

        $andRules[] = [
            'name' => 'post_id',
            'operator' => 'equals',
            'value' => $postId,
        ];

        return [
            'location' => $location,
            'conditions' => [
                'condition' => 'or',
                'rules' => [
                    [
                        'condition' => 'and',
                        'rules' => $andRules,
                    ],
                ],
            ],
        ];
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
                if(!in_array($slug, $tagTerms)) {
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
            'tax_query' => [
                'relation' => 'AND',
            ]
        ];

        if (!empty($tagTerms)) {
            foreach ($tagTerms as $term) {
                $args['tax_query'][] = [
                    'taxonomy' => BuilderiusReleaseTagTaxonomy::NAME,
                    'field'    => 'slug',
                    'terms'    => $term,
                    'operator' => 'IN',
                ];
            }
        } else {
            $args['tax_query'][] = [
                'taxonomy' => BuilderiusReleaseTagTaxonomy::NAME,
                'operator' => 'NOT EXISTS',
            ];
        }
        $postsWithSameVersion = $this->wpQuery->query($args);

        return empty($postsWithSameVersion);
    }

    public function processReleaseData($data, $temp_dir): void
    {
        // Handle the categories creation or update
        if (isset($data['categories'])) {
            $category_slugs_to_ids = [];
            foreach ($data['categories'] as $category_data) {
                $existing_category = get_category_by_slug($category_data['slug']);

                if ($existing_category) {
                    $category_id = wp_update_term(
                        $existing_category->term_id,
                        'category',
                        array(
                            'name' => $category_data['name'],
                            'description' => $category_data['description'],
                            'slug' => $category_data['slug']
                        )
                    );
                } else {
                    $category_id = wp_insert_term(
                        $category_data['name'],
                        'category',
                        array(
                            'description' => $category_data['description'],
                            'slug' => $category_data['slug']
                        )
                    );
                }

                if (!is_wp_error($category_id)) {
                    $category_slugs_to_ids[$category_data['slug']] = $category_id['term_id'];
                } else {
                    // Handle error
                    error_log('Error inserting/updating category: ' . $category_data['name']);
                }
            }
        }

        // Handle the posts creation or update
        if (isset($data['posts'])) {
            foreach ($data['posts'] as $post_data) {
                $existing_post = $this->getPostBySlug($post_data['post_name'], $post_data['post_type']);

                $post_args = array(
                    'post_name' => $post_data['post_name'],
                    'post_title' => html_entity_decode($post_data['post_title'], ENT_QUOTES | ENT_HTML5, 'UTF-8'),
                    'post_type' => $post_data['post_type'],
                    'post_content' => $this->postContentConverter->convertContentOnImport($temp_dir . '/', $post_data['post_content']),
                    'post_excerpt' => $post_data['post_excerpt'],
                    'post_status' => $post_data['post_status']
                );

                // wp_slash: wp_insert_post()/wp_update_post() unslash what they
                // are given, so a literal backslash in the content or the title
                // is stripped on the way in.
                if ($existing_post) {
                    $post_args['ID'] = $existing_post->ID;
                    $post_id = wp_update_post(wp_slash($post_args));
                } else {
                    $post_id = wp_insert_post(wp_slash($post_args));
                }

                if (!is_wp_error($post_id)) {
                    // Add or update post meta.
                    // get_post_meta() wraps every value in an array — unwrap on import
                    // so that scalar values are stored as scalars, not serialized arrays.
                    // wp_slash: add_post_meta()/update_post_meta() unslash, which
                    // strips literal backslashes out of regex patterns and paths.
                    // The normalizer undoes the wrapping all the way down, so a value
                    // the pre-fix code buried comes back out instead of staying there.
                    foreach ($post_data['post_meta'] as $meta_key => $meta_value) {
                        if (is_array($meta_value)) {
                            delete_post_meta($post_id, $meta_key);
                            foreach ($meta_value as $single) {
                                add_post_meta($post_id, $meta_key, wp_slash(PostMetaValueNormalizer::normalize($single)));
                            }
                        } else {
                            update_post_meta($post_id, $meta_key, wp_slash(PostMetaValueNormalizer::normalize($meta_value)));
                        }
                    }

                    // Set the featured image
                    if (isset($post_data['featured_image'])) {
                        // If the post already has a thumbnail derived from the same source file, keep it
                        $existing_thumbnail_id = get_post_thumbnail_id($post_id);
                        $skip_featured_image = false;
                        if ($existing_thumbnail_id) {
                            $existing_file = get_post_meta($existing_thumbnail_id, '_wp_attached_file', true);
                            if ($existing_file && str_contains(basename($existing_file), pathinfo($post_data['featured_image'], PATHINFO_FILENAME))) {
                                $skip_featured_image = true;
                            }
                        }

                        if (!$skip_featured_image) {
                            // Check if the base image (without post-slug prefix) already exists
                            // from module setting converter imports
                            global $wpdb;
                            $existingAttachmentId = $this->findFeaturedImageAttachment(
                                $wpdb,
                                $post_data['featured_image'],
                                $post_data['post_name'] ?? ''
                            );

                            if ($existingAttachmentId) {
                                set_post_thumbnail($post_id, $existingAttachmentId);
                            } else {
                                $image_path = $temp_dir . '/files/' . $post_data['featured_image'];
                                if (file_exists($image_path)) {
                                    $upload = wp_upload_bits($post_data['featured_image'], null, file_get_contents($image_path));

                                    if (!$upload['error']) {
                                        $wp_filetype = wp_check_filetype($upload['file']);
                                        $attachment = array(
                                            'post_mime_type' => $wp_filetype['type'],
                                            'post_title' => sanitize_file_name($upload['file']),
                                            'post_content' => '',
                                            'post_status' => 'inherit'
                                        );

                                        $attachment_id = wp_insert_attachment($attachment, $upload['file'], $post_id);

                                        if (!is_wp_error($attachment_id)) {
                                            require_once(ABSPATH . 'wp-admin/includes/image.php');
                                            $attachment_data = wp_generate_attachment_metadata($attachment_id, $upload['file']);
                                            wp_update_attachment_metadata($attachment_id, $attachment_data);
                                            set_post_thumbnail($post_id, $attachment_id);
                                        }
                                    }
                                }
                            }
                        }
                    }

                    // Assign categories to the post
                    if (isset($post_data['post_categories'])) {
                        $category_ids = [];
                        foreach ($post_data['post_categories'] as $category_slug) {
                            if (isset($category_slugs_to_ids[$category_slug])) {
                                $category_ids[] = $category_slugs_to_ids[$category_slug];
                            }
                        }
                        wp_set_post_categories($post_id, $category_ids);
                    }
                } else {
                    // Handle error
                    error_log('Error inserting/updating post: ' . $post_data['post_title']);
                }
            }
        }

        // Handle the options
        if (isset($data['options'])) {
            $options = $data['options'];
            if ($options['show_on_front'] === 'page') {
                // Get the IDs of the front page and posts page
                $front_page = get_page_by_path($options['page_on_front']);
                $posts_page = get_page_by_path($options['page_for_posts']);

                if ($front_page && $posts_page) {
                    update_option('show_on_front', 'page');
                    update_option('page_on_front', $front_page->ID);
                    update_option('page_for_posts', $posts_page->ID);
                } else {
                    error_log('Error setting front page or posts page: One or both pages not found.');
                }
            } else {
                update_option('show_on_front', 'posts');
            }
        }

        // Handle the menu
        if (isset($data['menu'])) {
            foreach ($data['menu'] as $menu_name => $menu_items) {
                $menu_exists = wp_get_nav_menu_object($menu_name);

                if (!$menu_exists) {
                    $menu_id = wp_create_nav_menu($menu_name);
                } else {
                    $menu_id = $menu_exists->term_id;
                }

                // Get existing menu items to update or create new ones
                $existing_menu_items = wp_get_nav_menu_items($menu_id);
                $existing_menu_items_by_title = array();
                if ($existing_menu_items) {
                    foreach ($existing_menu_items as $item) {
                        $existing_menu_items_by_title[$item->title] = $item->ID;
                    }
                }

                $oldToNewIds = [];

                foreach ($menu_items as $menu_item) {
                    $item_args = array(
                        'menu-item-title' => $menu_item['title'],
                        'menu-item-url' => $menu_item['url'],
                        'menu-item-status' => 'publish',
                        'menu-item-position' => $menu_item['order']
                    );

                    // Restore parent-child relationship
                    $parentId = $menu_item['parent_id'] ?? 0;
                    if ($parentId && isset($oldToNewIds[$parentId])) {
                        $item_args['menu-item-parent-id'] = $oldToNewIds[$parentId];
                    }

                    switch ($menu_item['type']) {
                        case 'post':
                            $post = get_page_by_path($menu_item['object'], OBJECT, 'post');
                            if ($post) {
                                $item_args['menu-item-object'] = 'post';
                                $item_args['menu-item-object-id'] = $post->ID;
                                $item_args['menu-item-type'] = 'post_type';
                            }
                            break;
                        case 'page':
                            $page = get_page_by_path($menu_item['object']);
                            if ($page) {
                                $item_args['menu-item-object'] = 'page';
                                $item_args['menu-item-object-id'] = $page->ID;
                                $item_args['menu-item-type'] = 'post_type';
                            }
                            break;
                        case 'category':
                            $category = get_category_by_slug($menu_item['object']);
                            if ($category) {
                                $item_args['menu-item-object'] = 'category';
                                $item_args['menu-item-object-id'] = $category->term_id;
                                $item_args['menu-item-type'] = 'taxonomy';
                            }
                            break;
                        default:
                            $item_args['menu-item-type'] = 'custom';
                            break;
                    }

                    $oldId = $menu_item['id'] ?? 0;

                    if (isset($existing_menu_items_by_title[$menu_item['title']])) {
                        $newId = wp_update_nav_menu_item($menu_id, $existing_menu_items_by_title[$menu_item['title']], $item_args);
                    } else {
                        $newId = wp_update_nav_menu_item($menu_id, 0, $item_args);
                    }

                    if ($oldId && !is_wp_error($newId)) {
                        $oldToNewIds[$oldId] = $newId;
                    }
                }
            }
        }
    }

    /**
     * @throws \Exception
     */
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
        $preparedPost->post_date = current_time( 'mysql' );
        $preparedPost->post_date_gmt = get_gmt_from_date($preparedPost->post_date);

        $postId = wp_insert_post(wp_slash((array)$preparedPost), true);

        if (is_wp_error($postId)) {
            /** @var \WP_Error $postId */
            if ('db_insert_error' === $postId->get_error_code()) {
                throw new \Exception($postId->get_error_message(), 500);
            } else {
                throw new \Exception($postId->get_error_message(), 400);
            }
        }
        $post = get_post($postId);
        $post->post_content = json_encode(
            $this->contentProvider->getContent($subModuleConfig['technology'], $subModuleConfig['content_config']),
            JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_IGNORE
        );
        remove_all_filters('content_save_pre');
        wp_update_post($post);
        update_post_meta(
            $postId,
            BuilderiusDeliverableSubModule::CONTENT_CONFIG_FIELD,
            wp_slash(json_encode($subModuleConfig['content_config'], JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_IGNORE))
        );
        update_post_meta(
            $postId,
            BuilderiusDeliverableSubModule::ATTRIBUTES_FIELD,
            wp_slash(json_encode($subModuleConfig['attributes'], JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_IGNORE))
        );
    }

    public function insertTemplatePackage(string $file_path): mixed
    {
        $temp_folder_location = wp_get_upload_dir()['basedir'] . '/builderius/temp';
        $file_info = pathinfo($file_path);
        $newfilename = wp_unique_filename($temp_folder_location, $file_info['filename']);
        $tempLocation = sprintf('%s/%s', $temp_folder_location, $newfilename);

        $filesystem = $this->getFileSystem();
        if (!file_exists($tempLocation)) {
            $filesystem->mkdir($tempLocation);
        }

        $unzip = unzip_file($file_path, $tempLocation);
        if (is_wp_error($unzip)) {
            $filesystem->rmdir($tempLocation, true);

            return $unzip;
        }
        $tempLocation = trailingslashit($tempLocation);
        $content = ($filesystem->exists($tempLocation . 'release_config.json')) ? file_get_contents($tempLocation . 'release_config.json') : false;
        if (false === $content) {
            $filesystem->rmdir($tempLocation, true);
            return new \WP_Error('Import failed', __('No configuration file found inside uploaded zip.', 'builderius'));
        }
        $releaseConfig = json_decode($content, true);
        $event = new ConfigContainingEvent($releaseConfig);
        $this->eventDispatcher->dispatch($event, 'builderius_release_config_before_import');
        $releaseConfig = $event->getConfig();
        if (empty($releaseConfig) || empty($releaseConfig['sub_modules'])) {
            $filesystem->rmdir($tempLocation, true);
            return new \WP_Error('Import failed', __('Release config file is empty. There is nothing to import.', 'builderius'));
        }
        foreach ($releaseConfig['sub_modules'] as $key => $subModule) {
            if (isset($subModule['content_config']) && is_array($subModule['content_config'])) {
                $config = $subModule['content_config'];
                if (isset($config[ConfigToHierarchicalConfigConverter::CONFIG_MODULES_KEY]) && is_array($config[ConfigToHierarchicalConfigConverter::CONFIG_MODULES_KEY])) {
                    foreach ($config[ConfigToHierarchicalConfigConverter::CONFIG_MODULES_KEY] as $ids => $modConf) {
                        if (is_array($modConf['settings'])) {
                            foreach ($modConf['settings'] as $k => $settConf) {
                                if ($this->ieAttachmentConvertersProvider->hasAttachmentConverter($settConf['name'])) {
                                    $converter = $this->ieAttachmentConvertersProvider->getAttachmentConverter($settConf['name']);
                                    $releaseConfig['sub_modules'][$key]['content_config'][ConfigToHierarchicalConfigConverter::CONFIG_MODULES_KEY][$ids]['settings'][$k] =
                                        $converter->convertOnImport($tempLocation, $settConf);
                                }
                            }
                        }
                    }
                }
                if (is_array($config['template']) && is_array($config['template']['settings'])) {
                    foreach ($config['template']['settings'] as $k => $settConf) {
                        if ($this->ieAttachmentConvertersProvider->hasAttachmentConverter($settConf['name'])) {
                            $converter = $this->ieAttachmentConvertersProvider->getAttachmentConverter($settConf['name']);
                            $releaseConfig['sub_modules'][$key]['content_config']['template']['settings'][$k] =
                                $converter->convertOnImport($tempLocation, $settConf);
                        }
                    }
                }
            }
        }
        $subModules = $releaseConfig['sub_modules'];
        foreach ($subModules as $k => $sm) {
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
        $data = ($filesystem->exists($tempLocation . 'release_data.json')) ? file_get_contents($tempLocation . 'release_data.json') : false;
        if (false !== $data) {
            $wpData = json_decode($data, true);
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
        $filesystem->rmdir($tempLocation, true);

        return $releaseConfig;
    }

    public static function getFileSystem(): \WP_Filesystem_Base
    {
        global $wp_filesystem;

        if ( ! $wp_filesystem ) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
            WP_Filesystem();
        }

        return $wp_filesystem;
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

    private function getPostBySlug(string $slug, string $post_type = 'post'): bool|int|\WP_Post
    {
        $args = array(
            'name' => $slug,
            'post_type' => $post_type,
            'post_status' => 'any',
            'numberposts' => 1
        );
        $posts = get_posts($args);

        return !empty($posts) ? $posts[0] : false;
    }
}

<?php

namespace Builderius\Bundle\ImportExportBundle\Ajax;

use Builderius\Bundle\GraphQLBundle\Executor\BuilderiusEntitiesGraphQLQueriesExecutorInterface;
use Builderius\Bundle\ImportExportBundle\Converter\ImportExportPostContentAttachmentConverter;
use Builderius\Bundle\ImportExportBundle\Provider\ImportExportAttachmentConvertersProviderInterface;
use Builderius\Bundle\ImportExportBundle\Provider\ImportExportCptConfigProvidersProviderInterface;
use Builderius\Bundle\TemplateBundle\Converter\ConfigToHierarchicalConfigConverter;
use Builderius\Swoop\Bundle\RequestBundle\Handler\RequestHandlerInterface;
use Builderius\Symfony\Component\Filesystem\Filesystem;
use Builderius\Bundle\ImportExportBundle\Converter\PostMetaValueNormalizer;

class BuilderiusReleaseExportAjaxRequestHandler implements RequestHandlerInterface
{
    use RequiresBuilderiusDeveloper;

    const ACTION_NAME = 'builderius_release_export';
    const CONFIG_FILENAME = 'release_config.json';
    const DATA_FILENAME = 'release_data.json';

    private \ZipArchive $zip;

    public function __construct(
        private BuilderiusEntitiesGraphQLQueriesExecutorInterface $graphQLQueriesExecutor,
        private ImportExportAttachmentConvertersProviderInterface $ieAttachmentConvertersProvider,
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
        if (!isset($_POST['id'])) {
            wp_send_json(['message' => __('missing required parameter "id"', 'builderius')], 400);
        }

        $queries = [
            [
                'name' => 'release',
                'query' => 'query {
                            release(id: ' . $_POST['id'] . ') {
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
            $releaseData['tags'] = array_filter($releaseData['tags'], function($item) {
                return $item !== 'auto';
            });
        }

        if ($releaseData) {
            $this->createZip($_POST['id'], (array)$releaseData);
        }
    }

    public function createZip(int $releaseId, array $releaseData)
    {
        $result = $this->buildZipFile($releaseId, $releaseData);
        if ($result instanceof \WP_Error) {
            return $result;
        }

        $archiveFileName = basename($result);

        // Clean all output buffers to prevent corruption
        while (ob_get_level()) {
            ob_end_clean();
        }

        // Disable WordPress output buffering if enabled
        if (function_exists('wp_ob_end_flush_all')) {
            wp_ob_end_flush_all();
        }

        // Send headers
        header('Content-type: application/zip');
        header('Content-Disposition: attachment; filename=' . $archiveFileName);
        header('Content-Length: ' . filesize($result));
        header('Pragma: no-cache');
        header('Expires: 0');

        // Read and output the file in chunks to avoid memory issues
        $filesystem = new Filesystem();
        readfile($result);
        $filesystem->remove($result);
        exit();
    }

    /**
     * Build a release export ZIP and return its file path.
     *
     * @return string|\WP_Error  Path to the ZIP file on success, WP_Error on failure.
     */
    public function buildZipFile(int $releaseId, array $releaseData)
    {
        if (!class_exists('ZipArchive')) {
            return new \WP_Error('Export failed', esc_html__('ZipArchive class is not installed on your server.', 'builderius'));
        }
        $this->zip = new \ZipArchive();
        $uploadDir = wp_get_upload_dir()['basedir'];
        $builderiusDir = $uploadDir . '/builderius';

        // Ensure the builderius directory exists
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

        $pageData = [];
        $supportedTypes = array_merge(['page', 'post'], $this->cptConfigProvider->getAllRegisteredPostTypes());
        foreach ($releaseData['sub_modules'] as $k => $subModule) {
            $config = is_array($subModule['content_config']) ? $subModule['content_config'] : [];
            $releaseData['sub_modules'][$k]['content_config'] = $this->addImages($config);

            $subModulePageData = $this->getPageData($subModule, $supportedTypes);
            if (!empty($subModulePageData)) {
                $pageData = array_merge($pageData, $subModulePageData);
                $releaseData['sub_modules'][$k]['attributes']['apply_rules_config'] = $subModule['attributes']['apply_rules_config'];
            }
        }

        // Encode JSON and check for errors
        $configJson = wp_json_encode($releaseData, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_IGNORE);
        if ($configJson === false) {
            return new \WP_Error('Export failed', esc_html__('Failed to encode release configuration to JSON.', 'builderius'));
        }

        $addResult = $this->zip->addFromString(self::CONFIG_FILENAME, $configJson);
        if (!$addResult) {
            return new \WP_Error('Export failed', esc_html__('Failed to add configuration file to archive.', 'builderius'));
        }

        if (!empty($pageData)) {
            $dataJson = wp_json_encode(['posts' => $pageData], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_IGNORE);
            if ($dataJson !== false) {
                $this->zip->addFromString(self::DATA_FILENAME, $dataJson);
            }
        }

        $this->zip->close();

        return $exportPath;
    }

    private function getPageData(array &$subModule, array $supportedTypes = ['page', 'post']): array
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

        // Handle the featured image
        $featuredImageId = get_post_thumbnail_id($post->ID);
        $featuredImageName = null;
        if ($featuredImageId) {
            $featuredImagePath = get_attached_file($featuredImageId);
            if ($featuredImagePath && file_exists($featuredImagePath)) {
                $featuredImageName = $post->post_name . '_' . basename($featuredImagePath);
                $this->zip->addFromString('files/' . $featuredImageName, file_get_contents($featuredImagePath));
            }
        }

        // Exclude specific internal post meta fields
        $excludedMetaKeys = [
            '_edit_lock',
            '_edit_last',
            '_wp_old_slug',
            '_wp_page_template',
            '_thumbnail_id', // Already handled separately
        ];

        $postMeta = array_filter(
            get_post_meta($post->ID),
            fn($key) => !in_array($key, $excludedMetaKeys, true),
            ARRAY_FILTER_USE_KEY
        );

        return [
            [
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
            ]
        ];
    }

    /**
     * Extracts the page or post ID from the apply_rules_config conditions.
     */
    private function extractPageIdFromConditions(array $rules): ?int
    {
        foreach ($rules as $rule) {
            // Support both old format (page_with_id, blog_post_with_id) and new format (post_id)
            if (isset($rule['name']) && in_array($rule['name'], ['page_with_id', 'blog_post_with_id', 'post_id'], true) && isset($rule['value'])) {
                return (int)$rule['value'];
            }

            // Recursively check nested conditions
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

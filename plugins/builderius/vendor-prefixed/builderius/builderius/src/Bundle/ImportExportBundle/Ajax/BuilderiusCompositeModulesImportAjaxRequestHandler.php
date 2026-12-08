<?php

namespace Builderius\Bundle\ImportExportBundle\Ajax;

use Builderius\Bundle\GraphQLBundle\Executor\BuilderiusEntitiesGraphQLQueriesExecutor;
use Builderius\Bundle\ImportExportBundle\Provider\ImportExportAttachmentConvertersProviderInterface;
use Builderius\Bundle\TemplateBundle\Checker\ContentConfig\BuilderiusTemplateContentConfigCheckerInterface;
use Builderius\Bundle\TemplateBundle\Converter\ConfigToHierarchicalConfigConverter;
use Builderius\Bundle\TemplateBundle\Converter\Version\BuilderiusTemplateConfigVersionConverterInterface;
use Builderius\Swoop\Bundle\RequestBundle\Handler\RequestHandlerInterface;

class BuilderiusCompositeModulesImportAjaxRequestHandler implements RequestHandlerInterface
{
    use RequiresBuilderiusDeveloper;

    const ACTION_NAME = 'builderius_composite_modules_import';

    public function __construct(
        private BuilderiusTemplateConfigVersionConverterInterface $configVersionConverter,
        private BuilderiusTemplateContentConfigCheckerInterface $contentConfigChecker,
        private ImportExportAttachmentConvertersProviderInterface $ieAttachmentConvertersProvider,
        private BuilderiusEntitiesGraphQLQueriesExecutor $graphqlExecutor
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
        if (!isset($_POST['technology'])) {
            wp_send_json(['message' => __('missing required parameter "technology"', 'builderius')], 400);
        }
        $technology = sanitize_text_field($_POST['technology']);
        if (!isset($_FILES['file'])) {
            wp_send_json(['message' => __('missing required parameter "file"', 'builderius')], 400);
        }
        try {
            $config = $this->insert_template_package( $_FILES['file']['tmp_name'] );
            if ($config instanceof \WP_Error) {
                throw new \Exception($config->get_error_message(), 400);
            }
            $mutations = [];
            foreach ($config['modules'] as $i => $cModConf) {
                $itemConfig = $cModConf['config'];
                $itemConfig['template'] = [
                    'type' => 'template',
                    'technology' => $technology
                ];
                $itemConfig = $this->configVersionConverter->convert($itemConfig);
                $this->contentConfigChecker->check($itemConfig);
                unset($itemConfig['template']);
                $mutations[] =
                    [
                        'name' => 'saved_module_' . $i,
                        'query' => 'mutation {
                                createSavedCompositeModule(input: {
                                    label: "' . $cModConf['label'] .'",
                                    technology: ' . $technology . ',
                                    category: "' . $cModConf['category'] .'",
                                    tags: ' . json_encode($cModConf['tags']) .',
                                    serialized_config: "' . wp_slash(json_encode($itemConfig, JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_IGNORE)) .'",
                                    replace: true
                                }) {
                                   saved_composite_module {
                                      id
                                      name
                                      label 
                                      config
                                      category
                                      tags
                                      public
                                   }
                                }
                            }'
                    ];
            }
            $results = $this->graphqlExecutor->execute($mutations);
            $data = [];
            foreach ($results as $row) {
                if (!empty($row['data'])) {
                    $data[] = $row['data']['createSavedCompositeModule']['saved_composite_module'];
                }
            }
            wp_send_json_success($data);
        } catch (\Exception $e) {
            wp_send_json(
                ['message' => __(method_exists($e, 'getFullMessage') ? $e->getFullMessage() : $e->getMessage())],
                400
            );
        }
    }

    public function insert_template_package(string $file_path): mixed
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
        $content = ($filesystem->exists($tempLocation . 'content_config.json')) ? file_get_contents($tempLocation . 'content_config.json') : false;
        if (false === $content) {
            $filesystem->rmdir($tempLocation, true);
            return new \WP_Error('Import failed', __('No configuration file found inside uploaded zip.', 'builderius'));
        }
        $config = json_decode($content, true);
        if (empty($config)) {
            $filesystem->rmdir($tempLocation, true);
            return new \WP_Error('Import failed', __('Content config file is empty. There is nothing to import.', 'builderius'));
        }
        if (array_key_exists('modules', $config) && is_array($config['modules'])) {
            foreach ($config['modules'] as $i => $cModuleConfig) {
                if (is_array($cModuleConfig['config']) && is_array($cModuleConfig['config'][ConfigToHierarchicalConfigConverter::CONFIG_MODULES_KEY])) {
                    foreach ($cModuleConfig['config'][ConfigToHierarchicalConfigConverter::CONFIG_MODULES_KEY] as $ids => $modConf) {
                        if (is_array($modConf['settings'])) {
                            foreach ($modConf['settings'] as $k => $settConf) {
                                if ($this->ieAttachmentConvertersProvider->hasAttachmentConverter($settConf['name'])) {
                                    $converter = $this->ieAttachmentConvertersProvider->getAttachmentConverter($settConf['name']);
                                    $config['modules'][$i]['config'][ConfigToHierarchicalConfigConverter::CONFIG_MODULES_KEY][$ids]['settings'][$k] =
                                        $converter->convertOnImport($tempLocation, $settConf);
                                }
                            }
                        }
                    }
                }
            }
        }
        $filesystem->rmdir($tempLocation, true);

        return $config;
    }

    public static function getFileSystem(): \WP_Filesystem_Base
    {
        global $wp_filesystem;

        if ( ! $wp_filesystem ) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
            \WP_Filesystem();
        }

        return $wp_filesystem;
    }
}

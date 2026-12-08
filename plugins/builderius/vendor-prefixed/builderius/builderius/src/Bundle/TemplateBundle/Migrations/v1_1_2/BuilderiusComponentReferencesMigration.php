<?php

namespace Builderius\Bundle\TemplateBundle\Migrations\v1_1_2;

use Builderius\Bundle\TemplateBundle\Converter\Version\BuilderiusTemplateConfigVersionConverterInterface;
use Builderius\Bundle\TemplateBundle\Converter\Version\CompositeBuilderiusTemplateConfigVersionConverter;
use Builderius\Bundle\TemplateBundle\Helper\ContentConfigHelper;
use Builderius\Bundle\VCSBundle\Model\BuilderiusCommit;
use Builderius\Swoop\Bundle\MigrationBundle\Migration\Migration;
use Builderius\Swoop\Bundle\KernelBundle\Container\ContainerAwareInterface;
use Builderius\Swoop\Bundle\KernelBundle\Container\ContainerAwareTrait;

class BuilderiusComponentReferencesMigration implements Migration, ContainerAwareInterface
{
    use ContainerAwareTrait;

    const VERSION = '1.1.2';

    public function up(\wpdb $wpdb)
    {
        // Get all builderius_commit posts
        $commitPosts = $wpdb->get_results(
            "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'builderius_commit'"
        );

        $updateCount = 0;
        
        foreach ($commitPosts as $post) {
            $this->maybeUpdateConfig($post->ID, BuilderiusCommit::CONTENT_CONFIG_FIELD, $updateCount);
        }
        
        error_log("Builderius Migration v1.1.2: Updated component references in {$updateCount} commit posts");
    }
    
    private function maybeUpdateConfig(int $postId, string $metaKey, int &$updateCount): void
    {
        $rawConfig = get_post_meta($postId, $metaKey, true);
        $config = ContentConfigHelper::formatConfig(json_decode($rawConfig, true));

        if (!is_array($config)) {
            return;
        }
        
        $version = $config['version']['builderius'] ?? null;

        //if ($version === null || version_compare($version, self::VERSION) === -1) {
            $originalConfig = $config;
            
            foreach ($this->getBuilderiusTemplateConfigVersionConverters() as $converter) {
                $config = $converter->convert($config, 'builderius_commit');
            }

            $config['version']['builderius'] = self::VERSION;

            // Only update if changes were made
            if ($config !== $originalConfig) {
                update_post_meta(
                    $postId,
                    $metaKey,
                    wp_slash(json_encode($config, JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_IGNORE))
                );
                $updateCount++;
            }
        //}
    }

    /**
     * @return BuilderiusTemplateConfigVersionConverterInterface[]
     */
    private function getBuilderiusTemplateConfigVersionConverters(): array
    {
        /** @var CompositeBuilderiusTemplateConfigVersionConverter $compositeConverter */
        $compositeConverter = $this->container->get('builderius_template.version_converter.composite');
        return $compositeConverter->getConverters('builderius', self::VERSION);
    }
}
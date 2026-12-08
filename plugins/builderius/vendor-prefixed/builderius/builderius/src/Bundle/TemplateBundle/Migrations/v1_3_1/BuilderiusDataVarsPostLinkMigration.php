<?php

namespace Builderius\Bundle\TemplateBundle\Migrations\v1_3_1;

use Builderius\Bundle\DeliverableBundle\Model\BuilderiusDeliverableSubModule;
use Builderius\Bundle\ModuleBundle\Model\BuilderiusCompositeModule;
use Builderius\Bundle\SavedFragmentBundle\Model\BuilderiusSavedFragment;
use Builderius\Bundle\TemplateBundle\Converter\Version\BuilderiusTemplateConfigVersionConverterInterface;
use Builderius\Bundle\TemplateBundle\Converter\Version\CompositeBuilderiusTemplateConfigVersionConverter;
use Builderius\Bundle\TemplateBundle\Helper\ContentConfigHelper;
use Builderius\Bundle\VCSBundle\Model\BuilderiusCommit;
use Builderius\Swoop\Bundle\MigrationBundle\Migration\Migration;
use Builderius\Swoop\Bundle\KernelBundle\Container\ContainerAwareInterface;
use Builderius\Swoop\Bundle\KernelBundle\Container\ContainerAwareTrait;

class BuilderiusDataVarsPostLinkMigration implements Migration, ContainerAwareInterface
{
    use ContainerAwareTrait;

    const VERSION = '1.3.1';

    public function up(\wpdb $wpdb)
    {
        $updateCount = 0;

        // 1. Commits
        $commitPosts = $wpdb->get_results(
            "SELECT ID, post_parent FROM {$wpdb->posts} WHERE post_type = 'builderius_commit'"
        );

        foreach ($commitPosts as $post) {
            $ownerPostType = $this->resolveOwnerPostType($post->post_parent);
            $this->maybeUpdateConfig($post->ID, BuilderiusCommit::CONTENT_CONFIG_FIELD, $ownerPostType, $updateCount);
        }

        // 2. Saved Composite Modules
        $savedCmPosts = $wpdb->get_results(
            "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'builderius_saved_cm'"
        );

        foreach ($savedCmPosts as $post) {
            $this->maybeUpdateConfig($post->ID, BuilderiusCompositeModule::CONFIG_FIELD, 'builderius_saved_cm', $updateCount);
        }

        // 3. Saved Fragments
        $savedFrPosts = $wpdb->get_results(
            "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'builderius_saved_fr'"
        );

        foreach ($savedFrPosts as $post) {
            $this->maybeUpdateConfig($post->ID, BuilderiusSavedFragment::STATIC_CONTENT_CONFIG_FIELD, 'builderius_saved_fr', $updateCount);
            $this->maybeUpdateConfig($post->ID, BuilderiusSavedFragment::DYNAMIC_CONTENT_CONFIG_FIELD, 'builderius_saved_fr', $updateCount);
        }

        // 4. Deliverable Sub Modules (releases)
        $deliverableSmPosts = $wpdb->get_results(
            "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'builderius_dsm'"
        );

        foreach ($deliverableSmPosts as $post) {
            $this->maybeUpdateConfig($post->ID, BuilderiusDeliverableSubModule::CONTENT_CONFIG_FIELD, 'builderius_dsm', $updateCount);
        }

        error_log("Builderius Migration v1.3.1: Updated post_link guid->permalink in {$updateCount} posts");
    }

    private function resolveOwnerPostType($branchPostId): ?string
    {
        $branchPost = get_post($branchPostId);
        if ($branchPost) {
            $ownerPost = get_post($branchPost->post_parent);
            if ($ownerPost) {
                return $ownerPost->post_type;
            }
        }
        return null;
    }

    private function maybeUpdateConfig(int $postId, string $metaKey, ?string $postTypeContext, int &$updateCount): void
    {
        $rawConfig = get_post_meta($postId, $metaKey, true);
        $config = ContentConfigHelper::formatConfig(json_decode($rawConfig, true));

        if (!is_array($config)) {
            return;
        }

        $version = $config['version']['builderius'] ?? null;

        if ($version === null || version_compare($version, self::VERSION) === -1) {
            $originalConfig = $config;

            foreach ($this->getBuilderiusTemplateConfigVersionConverters() as $converter) {
                $config = $converter->convert($config, $postTypeContext);
            }

            $config['version']['builderius'] = self::VERSION;

            if ($config !== $originalConfig) {
                update_post_meta(
                    $postId,
                    $metaKey,
                    wp_slash(json_encode($config, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_IGNORE))
                );
                $updateCount++;
            }
        }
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

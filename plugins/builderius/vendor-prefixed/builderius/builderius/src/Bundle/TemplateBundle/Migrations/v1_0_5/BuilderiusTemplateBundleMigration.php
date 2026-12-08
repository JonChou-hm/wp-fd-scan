<?php

namespace Builderius\Bundle\TemplateBundle\Migrations\v1_0_5;

use Builderius\Bundle\DeliverableBundle\Model\BuilderiusDeliverableSubModule;
use Builderius\Bundle\ModuleBundle\Model\BuilderiusCompositeModule;
use Builderius\Bundle\SavedFragmentBundle\Model\BuilderiusSavedFragment;
use Builderius\Bundle\TemplateBundle\Converter\Version\BuilderiusTemplateConfigVersionConverterInterface;
use Builderius\Bundle\TemplateBundle\Converter\Version\CompositeBuilderiusTemplateConfigVersionConverter;
use Builderius\Bundle\TemplateBundle\Helper\ContentConfigHelper;
use Builderius\Bundle\TemplateBundle\Provider\Content\Template\BuilderiusTemplateHtmlContentProvider;
use Builderius\Bundle\VCSBundle\Model\BuilderiusCommit;
use Builderius\Swoop\Bundle\MigrationBundle\Migration\Migration;
use Builderius\Swoop\Bundle\KernelBundle\Container\ContainerAwareInterface;
use Builderius\Swoop\Bundle\KernelBundle\Container\ContainerAwareTrait;

class BuilderiusTemplateBundleMigration implements Migration, ContainerAwareInterface
{
    use ContainerAwareTrait;

    const VERSION = '1.0.5';

    private ?BuilderiusTemplateHtmlContentProvider $htmlContentProvider = null;

    public function up(\wpdb $wpdb)
    {
        $this->htmlContentProvider = $this->container->get('builderius_template.provider.template_content.html');
        // 1. Commits
        $commitPosts = $wpdb->get_results(
            "SELECT ID, post_parent FROM {$wpdb->posts} WHERE post_type = 'builderius_commit' AND post_content != 'null' AND post_content IS NOT NULL"
        );

        foreach ($commitPosts as $post) {
            $ownerPostType = $this->resolveOwnerPostType($post->post_parent);

            $this->maybeUpdateConfig(
                $post->ID,
                BuilderiusCommit::CONTENT_CONFIG_FIELD,
                $ownerPostType,
                true
            );
        }

        // 2. Saved Composite Modules
        $savedCmPosts = $wpdb->get_results(
            "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'builderius_saved_cm'"
        );

        foreach ($savedCmPosts as $post) {
            $this->maybeUpdateConfig(
                $post->ID,
                BuilderiusCompositeModule::CONFIG_FIELD,
                'builderius_saved_cm'
            );
        }

        // 3. Saved Fragments – static + dynamic configs
        $savedFrPosts = $wpdb->get_results(
            "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'builderius_saved_fr'"
        );

        foreach ($savedFrPosts as $post) {
            $this->maybeUpdateConfig(
                $post->ID,
                BuilderiusSavedFragment::STATIC_CONTENT_CONFIG_FIELD,
                'builderius_saved_fr'
            );

            $this->maybeUpdateConfig(
                $post->ID,
                BuilderiusSavedFragment::DYNAMIC_CONTENT_CONFIG_FIELD,
                'builderius_saved_fr'
            );
        }

        $deliverableSmPosts = $wpdb->get_results(
            "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'builderius_dsm'"
        );

        foreach ($deliverableSmPosts as $post) {
            $this->maybeUpdateConfig(
                $post->ID,
                BuilderiusDeliverableSubModule::CONTENT_CONFIG_FIELD,
                'builderius_dsm',
                true
            );
        }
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

    private function maybeUpdateConfig(int $postId, string $metaKey, ?string $postTypeContext = null, $updateHtmlContent = false): void
    {
        $rawConfig = get_post_meta($postId, $metaKey, true);
        $config = ContentConfigHelper::formatConfig(json_decode($rawConfig, true));

        if (!is_array($config)) {
            return;
        }
        if (isset($config['version']['builderius']['builderius'])) {
            $config['version']['builderius'] = $config['version']['builderius']['builderius'];
        }
        if (isset($config['version']['builderius-pro']['builderius-pro'])) {
            $config['version']['builderius-pro'] = $config['version']['builderius-pro']['builderius-pro'];
        }
        $version = $config['version']['builderius'] ?? null;

        if ($version === null || version_compare($version, self::VERSION) === -1) {
            foreach ($this->getBuilderiusTemplateConfigVersionConverters() as $converter) {
                $config = $converter->convert($config, $postTypeContext);
            }

            $config['version']['builderius'] = self::VERSION;

            update_post_meta(
                $postId,
                $metaKey,
                wp_slash(json_encode($config))
            );
            if ($updateHtmlContent) {
                /*
                 * Regenerating the markup must not be able to take the site
                 * down. This runs on `init`, over every saved config on the
                 * site, so anything thrown here is a fatal on every page and
                 * every REST call — which is how one unresolvable module name
                 * read as "there has been a critical error on this website"
                 * (2026-10-08). The config above is already converted and
                 * saved; the markup is derived from it and can be rebuilt, so
                 * leaving the old markup in place and carrying on is always
                 * better than stopping the request.
                 */
                try {
                    $post = get_post($postId);
                    $content = json_decode(
                        $post->post_content,
                        true
                    );
                    $htmlContent = $this->htmlContentProvider->getContent('html', $config);
                    $content[BuilderiusTemplateHtmlContentProvider::CONTENT_TYPE] = $htmlContent;
                    $post->post_content = json_encode($content, JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_IGNORE);
                    remove_all_filters('content_save_pre');
                    wp_update_post($post);
                } catch (\Throwable $e) {
                    error_log(sprintf(
                        'Builderius migration v1.0.5: could not rebuild the markup of post %d, leaving it as it was (%s)',
                        $postId,
                        $e->getMessage()
                    ));
                }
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

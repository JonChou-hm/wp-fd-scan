<?php

namespace Builderius\Bundle\SettingBundle\EventListener;

use Builderius\Bundle\SettingBundle\Factory\BuilderiusGlobalSettingsSetFromPostFactory;
use Builderius\Bundle\SettingBundle\Helper\BuilderiusCssAssetWriter;
use Builderius\Bundle\SettingBundle\Registration\BuilderiusGlobalSettingsSetPostType;
use Builderius\Bundle\TemplateBundle\Provider\Content\Template\BuilderiusTemplateCssContentProvider;
use Builderius\Bundle\TemplateBundle\Provider\Content\Template\BuilderiusTemplateMediaQueriesContentProvider;
use Builderius\Bundle\TemplateBundle\Sanitizer\CssContentSanitizer;

class GlobalDevCssAssetCreationListener
{
    public function __construct(
        private \WP_Query $wpQuery,
        private BuilderiusGlobalSettingsSetFromPostFactory $globalSettingsSetFromPostFactory,
        private BuilderiusCssAssetWriter $cssAssetWriter
    ) {
    }

    public function create(): void
    {
        $queryArgs = [
            'post_type' => BuilderiusGlobalSettingsSetPostType::POST_TYPE,
            'post_status' => get_post_stati(),
            'posts_per_page' => -1,
            'no_found_rows' => true,
            'name' => 'html'
        ];

        $posts = $this->wpQuery->query($queryArgs);
        if (!empty($posts)) {
            $post = reset($posts);
            $gss = $this->globalSettingsSetFromPostFactory->createGlobalSettingsSet($post);
            if (!empty($gss)) {
                $activeBranch = $gss->getActiveBranch();
                if ($activeBranch) {
                    $activeCommit = $activeBranch->getActiveCommit();
                    if ($activeCommit) {
                        $mediaQueries = $activeCommit->getContent(BuilderiusTemplateMediaQueriesContentProvider::CONTENT_TYPE);
                        $globalCss = $activeCommit->getContent(BuilderiusTemplateCssContentProvider::CONTENT_TYPE);
                        if (is_array($mediaQueries)) {
                            $globalCss = CssContentSanitizer::compileMediaQueries($globalCss ?? '', $mediaQueries);
                        }
                        $globalCss = CssContentSanitizer::sanitize($globalCss ?? '');
                        $globalCss = CssContentSanitizer::minify($globalCss);
                        $uploadDir = wp_upload_dir();
                        $builderiusCssPath = $uploadDir['basedir'] . '/builderius/assets/dev/css';

                        // Through the writer, so this file counts as produced by the pass
                        // and the sweep keeps it. Nothing is deleted up front any more.
                        $this->cssAssetWriter->write($builderiusCssPath, 'global.css', trim($globalCss));
                    }
                }
            }
        }
    }
}

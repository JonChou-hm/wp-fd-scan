<?php

namespace Builderius\Bundle\ComponentBundle\EventListener;

use Builderius\Bundle\ComponentBundle\Factory\BuilderiusComponentFromPostFactory;
use Builderius\Bundle\ComponentBundle\Helper\ComponentNameHelper;
use Builderius\Bundle\ComponentBundle\Registration\BuilderiusComponentPostType;
use Builderius\Bundle\SettingBundle\Factory\BuilderiusGlobalSettingsSetFromPostFactory;
use Builderius\Bundle\SettingBundle\Registration\BuilderiusGlobalSettingsSetPostType;
use Builderius\Bundle\TemplateBundle\Provider\Content\Template\BuilderiusTemplateCssContentProvider;
use Builderius\Bundle\TemplateBundle\Provider\Content\Template\BuilderiusTemplateMediaQueriesContentProvider;
use Builderius\Bundle\TemplateBundle\Sanitizer\CssContentSanitizer;

class ComponentDevCssAssetsCreationListener
{

    public function __construct(
        private \WP_Query $wpQuery,
        private BuilderiusGlobalSettingsSetFromPostFactory $globalSettingsSetFromPostFactory,
        private BuilderiusComponentFromPostFactory $componentFromPostFactory,
        private \Builderius\Bundle\SettingBundle\Helper\BuilderiusCssAssetWriter $cssAssetWriter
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
                        $queryArgs = [
                            'post_type' => BuilderiusComponentPostType::POST_TYPE,
                            'post_status' => get_post_stati(),
                            'posts_per_page' => -1,
                            'no_found_rows' => true,
                        ];
                        $posts = $this->wpQuery->query($queryArgs);
                        $components = [];
                        foreach ($posts as $post) {
                            $components[] = $this->componentFromPostFactory->createComponent($post);
                        }
                        if (!empty($components)) {
                            $uploadDir = wp_upload_dir();
                            $builderiusCssPath = $uploadDir['basedir'] . '/builderius/assets/dev/css';
                            foreach ($components as $component) {
                                $activeBranch = $component->getActiveBranch();
                                if ($activeBranch) {
                                    $activeCommit = $activeBranch->getActiveCommit();
                                    if ($activeCommit) {
                                        $componentCss = $activeCommit->getContent(BuilderiusTemplateCssContentProvider::CONTENT_TYPE);
                                        if (is_array($mediaQueries)) {
                                            foreach ($mediaQueries as $k => $v) {
                                                $componentCss = str_replace($k, $v, $componentCss);
                                            }
                                        }
                                        $componentCss = CssContentSanitizer::sanitize($componentCss ?? '');
                                        $componentCss = CssContentSanitizer::minify($componentCss);
                                        //if (trim($componentCss) !== '') {
                                        $fileName = str_replace('_', '-', ComponentNameHelper::sanitizeComponentName($component->getName())) . '-component.css';

                                        // Through the writer: the file counts as produced
                                        // by this pass, so the sweep keeps it.
                                        $this->cssAssetWriter->write(
                                            $builderiusCssPath,
                                            $fileName,
                                            trim($componentCss)
                                        );
                                    }
                                }
                            }
                        }
                    }
                }
            }
        }
    }
}

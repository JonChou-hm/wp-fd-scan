<?php

namespace Builderius\Bundle\TemplateBundle\EventListener;

use Builderius\Bundle\SettingBundle\Factory\BuilderiusGlobalSettingsSetFromPostFactory;
use Builderius\Bundle\SettingBundle\Registration\BuilderiusGlobalSettingsSetPostType;
use Builderius\Bundle\TemplateBundle\Factory\BuilderiusTemplateFromPostFactory;
use Builderius\Bundle\TemplateBundle\Provider\Content\Template\BuilderiusTemplateCssContentProvider;
use Builderius\Bundle\TemplateBundle\Provider\Content\Template\BuilderiusTemplateMediaQueriesContentProvider;
use Builderius\Bundle\TemplateBundle\Registration\BuilderiusTemplatePostType;
use Builderius\Bundle\TemplateBundle\Sanitizer\CssContentSanitizer;

class TemplateDevCssAssetsCreationListener
{

    public function __construct(
        private \WP_Query $wpQuery,
        private BuilderiusGlobalSettingsSetFromPostFactory $globalSettingsSetFromPostFactory,
        private BuilderiusTemplateFromPostFactory $templateFromPostFactory,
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
                            'post_type' => BuilderiusTemplatePostType::POST_TYPE,
                            'post_status' => get_post_stati(),
                            'posts_per_page' => -1,
                            'no_found_rows' => true,
                        ];
                        $posts = $this->wpQuery->query($queryArgs);
                        $templates = [];
                        foreach ($posts as $post) {
                            $templates[] = $this->templateFromPostFactory->createTemplate($post);
                        }
                        if (!empty($templates)) {
                            $uploadDir = wp_upload_dir();
                            $builderiusCssPath = $uploadDir['basedir'] . '/builderius/assets/dev/css';
                            foreach ($templates as $template) {
                                $activeBranch = $template->getActiveBranch();
                                if ($activeBranch) {
                                    $activeCommit = $activeBranch->getActiveCommit();
                                    if ($activeCommit) {
                                        $templateCss = $activeCommit->getContent(BuilderiusTemplateCssContentProvider::CONTENT_TYPE);
                                        if (is_array($mediaQueries)) {
                                            foreach ($mediaQueries as $k => $v) {
                                                $templateCss = str_replace($k, $v, $templateCss);
                                            }
                                        }
                                        $templateCss = CssContentSanitizer::sanitize($templateCss ?? '');
                                        $templateCss = CssContentSanitizer::minify($templateCss);
                                        //if (trim($templateCss) !== '') {
                                        $fileName = sanitize_title($template->getName()) . '-' . $template->getEntityType() . '.css';

                                        // Through the writer: the file counts as produced
                                        // by this pass, so the sweep keeps it.
                                        $this->cssAssetWriter->write(
                                            $builderiusCssPath,
                                            $fileName,
                                            trim($templateCss)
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

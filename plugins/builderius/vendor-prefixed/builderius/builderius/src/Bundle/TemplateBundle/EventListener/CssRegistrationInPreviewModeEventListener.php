<?php

namespace Builderius\Bundle\TemplateBundle\EventListener;

use Builderius\Bundle\SettingBundle\Factory\BuilderiusGlobalSettingsSetFromPostFactory;
use Builderius\Bundle\SettingBundle\Registration\BuilderiusGlobalSettingsSetPostType;
use Builderius\Bundle\TemplateBundle\Provider\Content\Template\BuilderiusTemplateCssContentProvider;
use Builderius\Bundle\TemplateBundle\Provider\Content\Template\BuilderiusTemplateMediaQueriesContentProvider;
use Builderius\Bundle\TemplateBundle\Provider\Template\BuilderiusTemplateProviderInterface;
use Builderius\Bundle\TemplateBundle\Sanitizer\CssContentSanitizer;
use Builderius\Swoop\Bundle\AssetBundle\Event\InlineAssetsContainingEvent;
use Builderius\Swoop\Bundle\AssetBundle\Model\AssetDataItem;
use Builderius\Swoop\Bundle\AssetBundle\Model\InlineAsset;
use Builderius\Swoop\Bundle\KernelBundle\EventDispatcher\ConditionAwareEventListener;
use Builderius\Symfony\Component\Templating\EngineInterface;

class CssRegistrationInPreviewModeEventListener extends ConditionAwareEventListener
{
    public function __construct(
        private BuilderiusTemplateProviderInterface $builderiusTemplateProvider,
        private EngineInterface $templatingEngine,
        private BuilderiusGlobalSettingsSetFromPostFactory $globalSettingsSetFromPostFactory,
        private \WP_Query $wpQuery
    ) {
    }

    /**
     * @throws \Exception
     */
    public function beforeAssetsRegistration(InlineAssetsContainingEvent $event): void
    {
        $assets = $event->getAssets();
        $template = $this->builderiusTemplateProvider->getTemplate();
        if ($template) {
            if ($branch = $template->getActiveBranch()) {
                if ($commit = $branch->getActiveCommit()) {
                    if ($cssContent = $commit->getContent(BuilderiusTemplateCssContentProvider::CONTENT_TYPE)) {
                        $cssContent = $this->templatingEngine->render(
                            'BuilderiusTemplateBundle:templateDynamicContent.twig',
                            [
                                'dynamicContent' => $cssContent
                            ]
                        );
                        $posts = $this->wpQuery->query([
                            'post_type' => BuilderiusGlobalSettingsSetPostType::POST_TYPE,
                            'post_status' => get_post_stati(),
                            'name' => $template->getTechnology(),
                            'posts_per_page' => -1,
                            'no_found_rows' => true,
                            'orderby' => 'name',
                            'order' => 'ASC'
                        ]);
                        $post = reset($posts);
                        $globalSettingsSet = $this->globalSettingsSetFromPostFactory->createGlobalSettingsSet($post);
                        $branch = $globalSettingsSet->getActiveBranch();
                        $commit = $branch->getActiveCommit();
                        if ($commit) {
                            $mediaQueries = $commit->getContent(BuilderiusTemplateMediaQueriesContentProvider::CONTENT_TYPE);
                            if (is_array($mediaQueries)) {
                                foreach ($mediaQueries as $k => $v) {
                                    $cssContent = str_replace($k, $v, $cssContent);
                                }
                            }
                        }
                        $cssContent = CssContentSanitizer::sanitize($cssContent);
                        if (trim($cssContent) !== '') {
                            $asset = new InlineAsset([
                                InlineAsset::TYPE_FIELD => 'style',
                                InlineAsset::CONTENT_FIELD => $cssContent
                            ]);
                            $assetDataItem = new AssetDataItem([
                                AssetDataItem::GROUP_FIELD => 'htmlAttributes',
                                AssetDataItem::KEY_FIELD => 'class',
                                AssetDataItem::VALUE_FIELD => 'builderius-css'
                            ]);
                            $asset->addAssetDataItem($assetDataItem);
                            $assets[] = $asset;
                        }
                    }
                }
            }
        }
        $event->setAssets($assets);
    }
}
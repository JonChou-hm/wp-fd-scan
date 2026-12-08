<?php

namespace Builderius\Bundle\SettingBundle\EventListener;

use Builderius\Bundle\DeliverableBundle\Provider\BuilderiusDeliverableProviderInterface;
use Builderius\Bundle\TemplateBundle\Provider\Content\Template\BuilderiusTemplateCssContentProvider;
use Builderius\Bundle\TemplateBundle\Provider\Content\Template\BuilderiusTemplateMediaQueriesContentProvider;
use Builderius\Bundle\TemplateBundle\Provider\DeliverableTemplateSubModule\DeliverableTemplateSubModuleProviderInterface;
use Builderius\Bundle\TemplateBundle\Provider\DeliverableTemplateSubModule\DeliverableTemplateSubModulesProviderInterface;
use Builderius\Bundle\TemplateBundle\Sanitizer\CssContentSanitizer;
use Builderius\Swoop\Bundle\AssetBundle\Event\InlineAssetsContainingEvent;
use Builderius\Swoop\Bundle\AssetBundle\Model\AssetDataItem;
use Builderius\Swoop\Bundle\AssetBundle\Model\InlineAsset;
use Builderius\Swoop\Bundle\KernelBundle\EventDispatcher\ConditionAwareEventListener;
use Builderius\Symfony\Component\Templating\EngineInterface;
use Exception;

class CssRegistrationInFrontendModeEventListener extends ConditionAwareEventListener
{
    public function __construct(
        private BuilderiusDeliverableProviderInterface $deliverableProvider,
        private DeliverableTemplateSubModuleProviderInterface $dtsmProvider,
        private DeliverableTemplateSubModulesProviderInterface $dhtsmsProvider,
        private EngineInterface $templatingEngine
    ) {
    }

    /**
     * @throws Exception
     */
    public function beforeAssetsRegistration(InlineAssetsContainingEvent $event): void
    {
        $assets = $event->getAssets();
        $templateSubModule = $this->dtsmProvider->getTemplateSubModule();
        if (!$templateSubModule) {
            $hookTemplateSubModules = $this->dhtsmsProvider->getTemplateSubModules();
            if (!empty($hookTemplateSubModules)) {
                $templateSubModule = reset($hookTemplateSubModules);
            }
        }
        if ($templateSubModule) {
            $technology = $templateSubModule->getTechnology();
            $deliverable = $this->deliverableProvider->getDeliverable();
            $gssAll = $deliverable->getSubModules('global_settings_set', $technology);
            if (!empty($gssAll)) {
                $gssAll = reset($gssAll);
                if ($cssContent = $gssAll->getContent(BuilderiusTemplateCssContentProvider::CONTENT_TYPE)) {
                    $cssContent = $this->templatingEngine->render(
                        'BuilderiusTemplateBundle:templateDynamicContent.twig',
                        [
                            'dynamicContent' => $cssContent
                        ]
                    );
                    $mediaQueries = $gssAll->getContent(BuilderiusTemplateMediaQueriesContentProvider::CONTENT_TYPE);
                    if (is_array($mediaQueries)) {
                        $cssContent = CssContentSanitizer::compileMediaQueries($cssContent, $mediaQueries);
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
                        if (!in_array($asset, $assets)) {
                            $assets[] = $asset;
                        }
                    }
                }
            }
        }
        $event->setAssets($assets);
    }
}
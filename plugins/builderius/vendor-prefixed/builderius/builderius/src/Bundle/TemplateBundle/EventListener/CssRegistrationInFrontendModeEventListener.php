<?php

namespace Builderius\Bundle\TemplateBundle\EventListener;

use Builderius\Bundle\DeliverableBundle\Provider\BuilderiusDeliverableProviderInterface;
use Builderius\Bundle\TemplateBundle\Provider\Content\Template\BuilderiusTemplateCssContentProvider;
use Builderius\Bundle\TemplateBundle\Provider\Content\Template\BuilderiusTemplateMediaQueriesContentProvider;
use Builderius\Bundle\TemplateBundle\Provider\DeliverableTemplateSubModule\DeliverableTemplateSubModuleProviderInterface;
use Builderius\Bundle\TemplateBundle\Sanitizer\CssContentSanitizer;
use Builderius\Swoop\Bundle\AssetBundle\Event\InlineAssetsContainingEvent;
use Builderius\Swoop\Bundle\AssetBundle\Model\AssetDataItem;
use Builderius\Swoop\Bundle\AssetBundle\Model\InlineAsset;
use Builderius\Swoop\Bundle\KernelBundle\EventDispatcher\ConditionAwareEventListener;
use Builderius\Symfony\Component\Templating\EngineInterface;

class CssRegistrationInFrontendModeEventListener extends ConditionAwareEventListener
{
    public function __construct(
        private BuilderiusDeliverableProviderInterface $deliverableProvider,
        private DeliverableTemplateSubModuleProviderInterface $dtsmProvider,
        private EngineInterface $templatingEngine
    ) {
    }

    /**
     * @throws \Exception
     */
    public function beforeAssetsRegistration(InlineAssetsContainingEvent $event): void
    {
        $assets = $event->getAssets();
        $templateSubModule = $this->dtsmProvider->getTemplateSubModule();
        if ($templateSubModule) {
            if ($cssContent = $templateSubModule->getContent(BuilderiusTemplateCssContentProvider::CONTENT_TYPE)) {
                $cssContent = $this->templatingEngine->render(
                    'BuilderiusTemplateBundle:templateDynamicContent.twig',
                    [
                        'dynamicContent' => $cssContent
                    ]
                );
                $technology = $templateSubModule->getTechnology();
                $deliverable = $this->deliverableProvider->getDeliverable();
                $gssAll = $deliverable->getSubModules('global_settings_set', $technology);
                if (!empty($gssAll)) {
                    $gssAll = reset($gssAll);
                }
                $mediaQueries = $gssAll->getContent(BuilderiusTemplateMediaQueriesContentProvider::CONTENT_TYPE);
                if (is_array($mediaQueries)) {
                    foreach ($mediaQueries as $k => $v) {
                        $cssContent = str_replace($k, $v, $cssContent);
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
        $event->setAssets($assets);
    }
}
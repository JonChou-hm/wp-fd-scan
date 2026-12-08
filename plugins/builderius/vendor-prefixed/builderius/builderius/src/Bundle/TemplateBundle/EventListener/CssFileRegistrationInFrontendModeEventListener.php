<?php

namespace Builderius\Bundle\TemplateBundle\EventListener;

use Builderius\Bundle\DeliverableBundle\Provider\BuilderiusDeliverableProviderInterface;
use Builderius\Bundle\TemplateBundle\Event\ConfigContainingEvent;
use Builderius\Bundle\TemplateBundle\Provider\DeliverableTemplateSubModule\DeliverableTemplateSubModuleProviderInterface;
use Builderius\Swoop\Bundle\AssetBundle\Event\AssetsContainingEvent;
use Builderius\Swoop\Bundle\AssetBundle\Model\Style;
use Builderius\Swoop\Bundle\KernelBundle\EventDispatcher\ConditionAwareEventListener;
use Builderius\Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Builderius\Bundle\DeliverableBundle\Helper\DeliverableAssetVersion;

class CssFileRegistrationInFrontendModeEventListener extends ConditionAwareEventListener
{
    private string $builderiusCssUrl = '';
    private string $builderiusCssPath = '';

    public function __construct(
        private BuilderiusDeliverableProviderInterface $deliverableProvider,
        private DeliverableTemplateSubModuleProviderInterface $dtsmProvider,
        private EventDispatcherInterface $eventDispatcher,
    ) {
    }

    /**
     * @param AssetsContainingEvent $event
     * @throws \Exception
     */
    public function beforeAssetsRegistration(AssetsContainingEvent $event)
    {
        $assets = $event->getAssets();
        $templateSubModule = $this->dtsmProvider->getTemplateSubModule();
        $uploadDir = wp_upload_dir();
        $this->builderiusCssUrl = $uploadDir['baseurl'] . '/builderius/assets/prod/css';
        $this->builderiusCssPath = $uploadDir['basedir'] . '/builderius/assets/prod/css';
        if ($templateSubModule) {
            $release = $this->deliverableProvider->getDeliverable();
            $sanitizedName = sanitize_title($templateSubModule->getName());
            $cssUrl = $this->builderiusCssUrl . '/' . $sanitizedName . '-' . $templateSubModule->getEntityType() . '.css';
            $cssPath = $this->builderiusCssPath . '/' . $sanitizedName . '-' . $templateSubModule->getEntityType() . '.css';
            if (!file_exists($cssPath)) {
                $this->eventDispatcher->dispatch(new ConfigContainingEvent([]), 'builderius_generate_prod_css_assets');
            }
            if (filesize($cssPath) > 0) {
                $assets[] = new Style([
                    Style::HANDLE_FIELD => 'builderius-' . $sanitizedName . '-' . $templateSubModule->getEntityType(),
                    Style::SOURCE_FIELD => $cssUrl,
                    Style::CATEGORY_FIELD => 'frontend',
                    Style::VERSION_FIELD => DeliverableAssetVersion::forFile($release, $cssPath)
                ]);
            }
        }
        $event->setAssets($assets);
    }
}
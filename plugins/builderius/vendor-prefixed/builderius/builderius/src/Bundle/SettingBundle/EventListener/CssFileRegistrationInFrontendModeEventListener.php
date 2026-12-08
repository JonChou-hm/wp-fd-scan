<?php

namespace Builderius\Bundle\SettingBundle\EventListener;

use Builderius\Bundle\DeliverableBundle\Provider\BuilderiusDeliverableProviderInterface;
use Builderius\Bundle\TemplateBundle\Event\ConfigContainingEvent;
use Builderius\Bundle\TemplateBundle\Provider\DeliverableTemplateSubModule\DeliverableTemplateSubModuleProviderInterface;
use Builderius\Bundle\TemplateBundle\Provider\DeliverableTemplateSubModule\DeliverableTemplateSubModulesProviderInterface;
use Builderius\Swoop\Bundle\AssetBundle\Event\AssetsContainingEvent;
use Builderius\Swoop\Bundle\AssetBundle\Model\Style;
use Builderius\Swoop\Bundle\KernelBundle\EventDispatcher\ConditionAwareEventListener;
use Builderius\Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Builderius\Bundle\DeliverableBundle\Helper\DeliverableAssetVersion;

class CssFileRegistrationInFrontendModeEventListener extends ConditionAwareEventListener
{
    private string $builderiusCssUrl = '';

    public function __construct(
        private BuilderiusDeliverableProviderInterface $deliverableProvider,
        private DeliverableTemplateSubModuleProviderInterface $dtsmProvider,
        private DeliverableTemplateSubModulesProviderInterface $dhtsmsProvider,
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
        $builderiusCssFilePath = $uploadDir['basedir'] . '/builderius/assets/prod/css/global.css';

        if (!$templateSubModule) {
            $hookTemplateSubModules = $this->dhtsmsProvider->getTemplateSubModules();
            if (!empty($hookTemplateSubModules)) {
                $templateSubModule = reset($hookTemplateSubModules);
            }
        }

        if ($templateSubModule) {
            if (!file_exists($builderiusCssFilePath)) {
                $this->eventDispatcher->dispatch(new ConfigContainingEvent([]), 'builderius_generate_prod_css_assets');
            }
            if (filesize($builderiusCssFilePath) > 0) {
                $release = $this->deliverableProvider->getDeliverable();
                $cssUrl = $this->builderiusCssUrl . '/global.css';
                $assets[] = new Style([
                    Style::HANDLE_FIELD => 'builderius-global',
                    Style::SOURCE_FIELD => $cssUrl,
                    Style::CATEGORY_FIELD => 'frontend',
                    Style::VERSION_FIELD => DeliverableAssetVersion::forFile($release, $builderiusCssFilePath)
                ]);
            }
        }

        $event->setAssets($assets);
    }
}
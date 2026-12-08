<?php

namespace Builderius\Bundle\TemplateBundle\EventListener;

use Builderius\Bundle\ExpressionLanguageBundle\ExpressionLanguage;
use Builderius\Bundle\ModuleBundle\Provider\BuilderiusModulesProviderInterface;
use Builderius\Bundle\TemplateBundle\Provider\Content\Template\BuilderiusTemplateModulesWithAssetsContentProvider;
use Builderius\Bundle\TemplateBundle\Provider\DeliverableTemplateSubModule\DeliverableTemplateSubModuleProviderInterface;
use Builderius\Bundle\TemplateBundle\Twig\TemplateDataVarsExtension;
use Builderius\Swoop\Bundle\AssetBundle\Event\AssetsContainingEvent;

class ModulesAssetsRegistrationInFrontendModeEventListener extends AbstractModulesAssetsRegistrationEventListener
{
    public function __construct(
        private DeliverableTemplateSubModuleProviderInterface $dtsmProvider,
        BuilderiusModulesProviderInterface $modulesProvider,
        TemplateDataVarsExtension $twigExtension,
        ExpressionLanguage $expressionLanguage
    ) {
        $this->modulesProvider = $modulesProvider;
        $this->twigExtension = $twigExtension;
        $this->expressionLanguage = $expressionLanguage;
    }

    /**
     * @throws \Exception
     */
    public function beforeAssetsRegistration(AssetsContainingEvent $event): void
    {
        $assets = $event->getAssets();
        $templateSubModule = $this->dtsmProvider->getTemplateSubModule();
        if ($templateSubModule) {
            if ($modulesAssetsContent = $templateSubModule->getContent(BuilderiusTemplateModulesWithAssetsContentProvider::CONTENT_TYPE)) {
                if (is_array($modulesAssetsContent) && !empty($modulesAssetsContent)) {
                    $config = $templateSubModule->getContentConfig();
                    $this->setConfigVersion($config['version']);
                    $technologyName = $templateSubModule->getTechnology();
                    foreach ($modulesAssetsContent as $moduleName) {
                        $assets = $this->processModuleAssets($moduleName, $technologyName, $assets);
                    }
                }
            }
        }
        $event->setAssets($this->processSsr($assets));
    }
}
<?php

namespace Builderius\Bundle\TemplateBundle\EventListener;

use Builderius\Bundle\ModuleBundle\Provider\BuilderiusModulesProviderInterface;
use Builderius\Swoop\Bundle\AssetBundle\Event\AssetsContainingEvent;
use Builderius\Swoop\Bundle\AssetBundle\Model\AssetAwareInterface;
use Builderius\Swoop\Bundle\KernelBundle\EventDispatcher\ConditionAwareEventListener;

class ModulesAssetsRegistrationInBuilderInnerModeEventListener extends ConditionAwareEventListener
{
    public function __construct(
        private BuilderiusModulesProviderInterface $modulesProvider
    ) {
    }

    public function beforeAssetsRegistration(AssetsContainingEvent $event): void
    {
        $assets = $event->getAssets();
        foreach ($this->modulesProvider->getModules('html') as $module) {
            if ($module instanceof AssetAwareInterface && !empty($module->getAssets())) {
                foreach ($module->getAssets() as $asset) {
                    if (!in_array($asset, $assets) && !str_contains($asset->getHandle(), 'ssr')) {
                        $assets[] = $asset;
                    }
                }
            }
        }
        $event->setAssets($assets);
    }
}
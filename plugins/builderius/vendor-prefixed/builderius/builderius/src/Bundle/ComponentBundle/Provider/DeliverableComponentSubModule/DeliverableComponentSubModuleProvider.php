<?php

namespace Builderius\Bundle\ComponentBundle\Provider\DeliverableComponentSubModule;

use Builderius\Bundle\ComponentBundle\Helper\ComponentNameHelper;
use Builderius\Bundle\DeliverableBundle\Model\BuilderiusDeliverableSubModuleInterface;
use Builderius\Bundle\DeliverableBundle\Provider\BuilderiusDeliverableProviderInterface;
use Builderius\Bundle\TemplateBundle\Cache\BuilderiusRuntimeObjectCache;

class DeliverableComponentSubModuleProvider implements DeliverableComponentSubModuleProviderInterface
{
    public function __construct(
        private BuilderiusDeliverableProviderInterface $deliverableProvider,
        private BuilderiusRuntimeObjectCache $cache
    ) {
    }

    public function getComponentSubModule(string $name): ?BuilderiusDeliverableSubModuleInterface
    {
        $cacheKey = sprintf('dcsm_%s', $name);
        $componentSubModule = $this->cache->get($cacheKey);
        if (false === $componentSubModule) {
            $componentSubModule = null;
            $deliverable = $this->deliverableProvider->getDeliverable();
            if ($deliverable) {
                $componentSubModules = $deliverable->getSubModules('component');
                foreach ($componentSubModules as $componentSM) {
                    // the stored name first (a component's title can differ from its name),
                    // else the title, for releases made before the name was stored
                    $smAttributes = (array)($componentSM->getAttributes() ?? []);
                    $smName = !empty($smAttributes['name']) ? (string)$smAttributes['name'] : $componentSM->getName();
                    if (ComponentNameHelper::sanitizeComponentName($smName) === ComponentNameHelper::sanitizeComponentName($name)) {
                        $componentSubModule = $componentSM;
                        $this->cache->set($cacheKey, $componentSubModule);
                        break;
                    }
                }
            }
        }

        return $componentSubModule;
    }
}
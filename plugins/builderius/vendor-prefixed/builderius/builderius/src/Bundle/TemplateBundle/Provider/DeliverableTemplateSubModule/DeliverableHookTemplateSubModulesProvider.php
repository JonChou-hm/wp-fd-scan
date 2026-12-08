<?php

namespace Builderius\Bundle\TemplateBundle\Provider\DeliverableTemplateSubModule;

use Builderius\Bundle\DeliverableBundle\Model\BuilderiusDeliverableSubModuleInterface;
use Builderius\Bundle\DeliverableBundle\Provider\BuilderiusDeliverableProviderInterface;
use Builderius\Bundle\TemplateBundle\Location\Checker\BuilderiusTemplateApplyRulesChecker;
use Builderius\Bundle\TemplateBundle\Cache\BuilderiusRuntimeObjectCache;
use Builderius\Bundle\TemplateBundle\Model\BuilderiusTemplate;

class DeliverableHookTemplateSubModulesProvider implements DeliverableTemplateSubModulesProviderInterface
{
    public function __construct(
        private BuilderiusDeliverableProviderInterface $deliverableProvider,
        private BuilderiusRuntimeObjectCache $cache,
        private BuilderiusTemplateApplyRulesChecker $applyRuleChecker
    ) {
    }

    /**
     * @inheritDoc
     * @throws \Exception
     */
    public function getTemplateSubModules(): array
    {
        $applicableTmpltSubModules = $this->cache->get('hook_dtsms');
        if (false === $applicableTmpltSubModules) {
            $applicableTmpltSubModules = [];
            $deliverable = $this->deliverableProvider->getDeliverable();
            if ($deliverable) {
                $tmpltSubModules = $deliverable->getSubModules('template', 'html', 'hook');
                foreach ($tmpltSubModules as $tmpltSubModule) {
                    $applyRuleConfig = $tmpltSubModule->getAttribute(BuilderiusTemplate::APPLY_RULES_CONFIG_FIELD) ?: [];
                    if ($this->applyRuleChecker->checkApplyRule($applyRuleConfig)) {
                        $applicableTmpltSubModules[] = $tmpltSubModule;
                    }
                }
                if (count($applicableTmpltSubModules) > 1) {
                    usort($applicableTmpltSubModules, function (BuilderiusDeliverableSubModuleInterface $a, BuilderiusDeliverableSubModuleInterface $b) {
                        $aSortOrder = (int)$a->getAttribute(BuilderiusTemplate::SORT_ORDER_FIELD) ?: 10;
                        $bSortOrder = (int)$b->getAttribute(BuilderiusTemplate::SORT_ORDER_FIELD) ?: 10;
                        if ($aSortOrder < $bSortOrder) {
                            return -1;
                        } elseif ($aSortOrder > $bSortOrder) {
                            return 1;
                        } else {
                            return 0;
                        }
                    });
                }
                $this->cache->set('hook_dtsms', $applicableTmpltSubModules);
            }
        }

        return $applicableTmpltSubModules;
    }
}
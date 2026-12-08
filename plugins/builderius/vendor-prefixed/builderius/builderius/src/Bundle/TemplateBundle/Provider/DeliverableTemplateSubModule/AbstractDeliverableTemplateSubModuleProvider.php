<?php

namespace Builderius\Bundle\TemplateBundle\Provider\DeliverableTemplateSubModule;

use Builderius\Bundle\DeliverableBundle\Model\BuilderiusDeliverableSubModuleInterface;

abstract class AbstractDeliverableTemplateSubModuleProvider implements DeliverableTemplateSubModuleProviderInterface
{
    private ?DeliverableTemplateSubModuleProviderInterface $successor = null;

    public function setSuccessor(DeliverableTemplateSubModuleProviderInterface $provider): static
    {
        $this->successor = $provider;

        return $this;
    }

    protected function getSuccessor(): ?DeliverableTemplateSubModuleProviderInterface
    {
        return $this->successor;
    }

    public function getTemplateSubModule(): ?BuilderiusDeliverableSubModuleInterface
    {
        return $this->successor?->getTemplateSubModule();
    }
}
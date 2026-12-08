<?php

namespace Builderius\Bundle\TemplateBundle\Provider\DeliverableTemplateSubModule;

use Builderius\Bundle\DeliverableBundle\Model\BuilderiusDeliverableSubModuleInterface;

interface DeliverableTemplateSubModuleProviderInterface
{
    public function getTemplateSubModule(): ?BuilderiusDeliverableSubModuleInterface;
}
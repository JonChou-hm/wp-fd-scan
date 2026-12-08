<?php

namespace Builderius\Bundle\ComponentBundle\Provider\DeliverableComponentSubModule;

use Builderius\Bundle\DeliverableBundle\Model\BuilderiusDeliverableSubModuleInterface;

interface DeliverableComponentSubModuleProviderInterface
{
    public function getComponentSubModule(string $name): ?BuilderiusDeliverableSubModuleInterface;
}
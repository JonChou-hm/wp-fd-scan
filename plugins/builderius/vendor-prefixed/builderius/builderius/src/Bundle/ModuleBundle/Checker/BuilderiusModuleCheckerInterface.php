<?php

namespace Builderius\Bundle\ModuleBundle\Checker;

use Builderius\Bundle\ModuleBundle\Model\BuilderiusModuleInterface;

interface BuilderiusModuleCheckerInterface
{
    public function check(BuilderiusModuleInterface $module): bool;
}

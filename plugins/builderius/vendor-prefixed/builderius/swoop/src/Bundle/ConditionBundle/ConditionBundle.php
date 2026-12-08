<?php

namespace Builderius\Swoop\Bundle\ConditionBundle;

use Builderius\Swoop\Bundle\ConditionBundle\DependencyInjection\CompilerPass\ConditionsNamesServicesCompilerPass;
use Builderius\Swoop\Bundle\KernelBundle\Bundle\Bundle;
use Builderius\Swoop\Bundle\KernelBundle\DependencyInjection\CompilerPass\KernelCompilerPass;
use Builderius\Symfony\Component\DependencyInjection\ContainerBuilder;
class ConditionBundle extends Bundle
{
    /**
     * @inheritDoc
     */
    public function build(ContainerBuilder $container)
    {
        parent::build($container);
        $container->addCompilerPass(new KernelCompilerPass('wp_condition', 'swoop_condition.registry.conditions', 'addCondition'));
        $container->addCompilerPass(new ConditionsNamesServicesCompilerPass());
    }
}

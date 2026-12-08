<?php

namespace Builderius\Swoop\Bundle\QueryBundle;

use Builderius\Swoop\Bundle\KernelBundle\Bundle\Bundle;
use Builderius\Swoop\Bundle\QueryBundle\DependencyInjection\CompilerPass\QueryCompilerPass;
use Builderius\Symfony\Component\DependencyInjection\ContainerBuilder;
class QueryBundle extends Bundle
{
    /**
     * @inheritDoc
     */
    public function build(ContainerBuilder $container)
    {
        parent::build($container);
        $container->addCompilerPass(new QueryCompilerPass());
    }
}

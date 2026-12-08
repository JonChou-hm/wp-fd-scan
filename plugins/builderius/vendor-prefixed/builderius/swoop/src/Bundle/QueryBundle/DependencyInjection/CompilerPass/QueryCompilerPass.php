<?php

namespace Builderius\Swoop\Bundle\QueryBundle\DependencyInjection\CompilerPass;

use Builderius\Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Builderius\Symfony\Component\DependencyInjection\ContainerBuilder;
use Builderius\Symfony\Component\DependencyInjection\Reference;
class QueryCompilerPass implements CompilerPassInterface
{
    /**
     * @inheritDoc
     */
    public function process(ContainerBuilder $container)
    {
        //$container->set('swoop_query.wp_the_query', $GLOBALS['wp_the_query']);
        //$container->set('swoop_query.wp_query', $GLOBALS['wp_query']);
    }
}

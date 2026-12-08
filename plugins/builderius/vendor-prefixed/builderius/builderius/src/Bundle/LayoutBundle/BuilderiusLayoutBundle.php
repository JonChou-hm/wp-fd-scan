<?php

namespace Builderius\Bundle\LayoutBundle;

use Builderius\Swoop\Bundle\KernelBundle\Bundle\Bundle;
use Builderius\Swoop\Bundle\KernelBundle\DependencyInjection\CompilerPass\KernelCompilerPass;
use Builderius\Symfony\Component\DependencyInjection\ContainerBuilder;

class BuilderiusLayoutBundle extends Bundle
{
    public function build(ContainerBuilder $container): void
    {
        parent::build($container);

        $container->addCompilerPass(
            new KernelCompilerPass(
                'builderius_layout',
                'builderius_layout.provider.standard',
                'addLayout'
            )
        );
        $container->addCompilerPass(
            new KernelCompilerPass(
                'builderius_layout_provider',
                'builderius_layout.provider.composite',
                'addProvider'
            )
        );
    }
}

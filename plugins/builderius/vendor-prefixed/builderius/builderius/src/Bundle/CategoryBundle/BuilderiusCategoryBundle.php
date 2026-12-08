<?php

namespace Builderius\Bundle\CategoryBundle;

use Builderius\Swoop\Bundle\KernelBundle\Bundle\Bundle;
use Builderius\Swoop\Bundle\KernelBundle\DependencyInjection\CompilerPass\KernelCompilerPass;
use Builderius\Symfony\Component\DependencyInjection\ContainerBuilder;

class BuilderiusCategoryBundle extends Bundle
{
    /**
     * {@inheritdoc}
     */
    public function build(ContainerBuilder $container): void
    {
        parent::build($container);

        $container->addCompilerPass(
            new KernelCompilerPass(
                'builderius_category',
                'builderius_category.provider.categories.standard',
                'addCategory'
            )
        );
        $container->addCompilerPass(
            new KernelCompilerPass(
                'builderius_categories_provider',
                'builderius_category.provider.categories.composite',
                'addProvider'
            )
        );
    }
}

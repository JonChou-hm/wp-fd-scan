<?php

namespace Builderius\Bundle\ImportExportBundle;

use Builderius\Swoop\Bundle\KernelBundle\Bundle\Bundle;
use Builderius\Swoop\Bundle\KernelBundle\DependencyInjection\CompilerPass\KernelCompilerPass;
use Builderius\Symfony\Component\DependencyInjection\ContainerBuilder;

class BuilderiusImportExportBundle extends Bundle
{
    public function build(ContainerBuilder $container): void
    {
        parent::build($container);

        $container->addCompilerPass(
            new KernelCompilerPass(
                'builderius_importexport_attachment_converter',
                'builderius_importexport.provider.attachment_converters',
                'addConverter'
            )
        );

        $container->addCompilerPass(
            new KernelCompilerPass(
                'builderius_importexport_cpt_config_provider',
                'builderius_importexport.provider.cpt_config_providers',
                'addProvider'
            )
        );
    }
}

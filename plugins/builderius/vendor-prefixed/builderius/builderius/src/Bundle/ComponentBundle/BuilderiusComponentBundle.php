<?php

namespace Builderius\Bundle\ComponentBundle;

use Builderius\Bundle\ComponentBundle\DependencyInjection\Compiler\BuilderiusProCompatibilityPass;
use Builderius\Swoop\Bundle\KernelBundle\Bundle\Bundle;
use Builderius\Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * @noinspection PhpUnused
 */
class BuilderiusComponentBundle extends Bundle
{
    public function build(ContainerBuilder $container): void
    {
        parent::build($container);
        
        $container->addCompilerPass(new BuilderiusProCompatibilityPass());
    }
}

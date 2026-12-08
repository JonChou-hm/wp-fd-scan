<?php

namespace Builderius\Swoop\Bundle\KernelBundle\Boot;

use Builderius\Symfony\Component\DependencyInjection\ContainerInterface;
interface BootServiceInterface
{
    public function boot(ContainerInterface $container): void;
}

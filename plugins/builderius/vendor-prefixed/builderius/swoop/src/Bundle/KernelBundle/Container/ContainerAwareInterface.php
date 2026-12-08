<?php

namespace Builderius\Swoop\Bundle\KernelBundle\Container;

use Builderius\Symfony\Component\DependencyInjection\ContainerInterface;
interface ContainerAwareInterface
{
    public function setContainer(?ContainerInterface $container = null): void;
}

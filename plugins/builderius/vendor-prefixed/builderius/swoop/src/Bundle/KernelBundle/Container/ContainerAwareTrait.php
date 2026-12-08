<?php

namespace Builderius\Swoop\Bundle\KernelBundle\Container;

use Builderius\Symfony\Component\DependencyInjection\ContainerInterface;
trait ContainerAwareTrait
{
    protected ?ContainerInterface $container = null;
    public function setContainer(?ContainerInterface $container = null): void
    {
        $this->container = $container;
    }
}

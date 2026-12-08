<?php

namespace Builderius\Swoop\Bundle\HookBundle;

use Builderius\Swoop\Bundle\HookBundle\Processor\HooksProcessorInterface;
use Builderius\Swoop\Bundle\HookBundle\Registry\HooksRegistryInterface;
use Builderius\Swoop\Bundle\KernelBundle\Bundle\Bundle;
use Builderius\Swoop\Bundle\KernelBundle\DependencyInjection\CompilerPass\KernelCompilerPass;
use Builderius\Symfony\Component\DependencyInjection\ContainerBuilder;
class HookBundle extends Bundle
{
    /**
     * @inheritDoc
     */
    public function build(ContainerBuilder $container)
    {
        parent::build($container);
        $container->addCompilerPass(new KernelCompilerPass('wp_hook', 'swoop_hook.registry.hooks', 'addHook'));
    }
    /**
     * @inheritDoc
     */
    public function boot()
    {
        /** @var HooksRegistryInterface $hooksRegistry */
        $hooksRegistry = $this->container->get('swoop_hook.registry.hooks');
        /** @var HooksProcessorInterface $hooksProcessor */
        $hooksProcessor = $this->container->get('swoop_hook.hooks_processor.main');
        $hooksProcessor->registerHooks($hooksRegistry->getHooks());
        parent::boot();
    }
}

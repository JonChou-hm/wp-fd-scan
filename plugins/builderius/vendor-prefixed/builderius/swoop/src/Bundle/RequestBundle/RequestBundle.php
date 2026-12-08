<?php

namespace Builderius\Swoop\Bundle\RequestBundle;

use Builderius\Swoop\Bundle\KernelBundle\Bundle\Bundle;
use Builderius\Swoop\Bundle\KernelBundle\DependencyInjection\CompilerPass\KernelCompilerPass;
use Builderius\Swoop\Bundle\RequestBundle\Handler\Processor\RequestHandlersProcessorInterface;
use Builderius\Swoop\Bundle\RequestBundle\Registry\RequestHandlersRegistryInterface;
use Builderius\Symfony\Component\DependencyInjection\ContainerBuilder;
class RequestBundle extends Bundle
{
    /**
     * @inheritDoc
     */
    public function build(ContainerBuilder $container)
    {
        parent::build($container);
        $container->addCompilerPass(new KernelCompilerPass('wp_request_handler', 'swoop_request.registry.request_handlers', 'addHandler'));
    }
    /**
     * @inheritDoc
     */
    public function boot()
    {
        /** @var RequestHandlersRegistryInterface $requestHandlersRegistry */
        $requestHandlersRegistry = $this->container->get('swoop_request.registry.request_handlers');
        /** @var RequestHandlersProcessorInterface $requestHandlersProcessor */
        $requestHandlersProcessor = $this->container->get('swoop_request.handlers_processor.main');
        $requestHandlersProcessor->registerRequestHandlers($requestHandlersRegistry->getHandlers());
        parent::boot();
    }
}

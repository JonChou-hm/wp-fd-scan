<?php

namespace Builderius\Swoop\Bundle\RestApiBundle;

use Builderius\Swoop\Bundle\KernelBundle\Bundle\Bundle;
use Builderius\Swoop\Bundle\KernelBundle\DependencyInjection\CompilerPass\KernelCompilerPass;
use Builderius\Swoop\Bundle\RestApiBundle\Controller\Processor\RestApiControllersProcessorInterface;
use Builderius\Swoop\Bundle\RestApiBundle\Controller\Registry\RestApiControllersRegistryInterface;
use Builderius\Swoop\Bundle\RestApiBundle\Endpoint\Processor\RestApiEndpointsProcessorInterface;
use Builderius\Swoop\Bundle\RestApiBundle\Endpoint\Registry\RestApiEndpointsRegistryInterface;
use Builderius\Swoop\Bundle\RestApiBundle\Field\Processor\RestApiFieldsProcessorInterface;
use Builderius\Swoop\Bundle\RestApiBundle\Field\Registry\RestApiFieldProvidersRegistryInterface;
use Builderius\Symfony\Component\DependencyInjection\ContainerBuilder;
class RestApiBundle extends Bundle
{
    /**
     * @inheritDoc
     */
    public function build(ContainerBuilder $container)
    {
        parent::build($container);
        $container->addCompilerPass(new KernelCompilerPass('wp_rest_endpoint', 'swoop_rest_api.registry.rest_api.endpoints', 'addEndpoint'));
        $container->addCompilerPass(new KernelCompilerPass('wp_rest_controller', 'swoop_rest_api.registry.rest_api.controllers', 'addController'));
        $container->addCompilerPass(new KernelCompilerPass('wp_rest_field_provider', 'swoop_rest_api.registry.rest_api.field_providers', 'addProvider'));
    }
    /**
     * @inheritDoc
     */
    public function boot()
    {
        /** @var RestApiEndpointsRegistryInterface $restEndpointsRegistry */
        $restEndpointsRegistry = $this->container->get('swoop_rest_api.registry.rest_api.endpoints');
        /** @var RestApiEndpointsProcessorInterface $restEndpointsProcessor */
        $restEndpointsProcessor = $this->container->get('swoop_rest_api.processor.rest_api.endpoints');
        $restEndpointsProcessor->registerRestEndpoints($restEndpointsRegistry->getEndpoints());
        /** @var RestApiControllersRegistryInterface $restControllersRegistry */
        $restControllersRegistry = $this->container->get('swoop_rest_api.registry.rest_api.controllers');
        /** @var RestApiControllersProcessorInterface $restControllersProcessor */
        $restControllersProcessor = $this->container->get('swoop_rest_api.processor.rest_api.controllers');
        $restControllersProcessor->registerRestControllers($restControllersRegistry->getControllers());
        /** @var RestApiFieldProvidersRegistryInterface $restFieldProvidersRegistry */
        $restFieldProvidersRegistry = $this->container->get('swoop_rest_api.registry.rest_api.field_providers');
        /** @var RestApiFieldsProcessorInterface $restFieldsProcessor */
        $restFieldsProcessor = $this->container->get('swoop_rest_api.processor.rest_api.fields');
        $restFieldsProcessor->registerFields($restFieldProvidersRegistry->getRestApiFieldProviders());
        parent::boot();
    }
}

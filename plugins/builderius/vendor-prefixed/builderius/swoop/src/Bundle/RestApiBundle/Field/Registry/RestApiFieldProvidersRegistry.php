<?php

namespace Builderius\Swoop\Bundle\RestApiBundle\Field\Registry;

use Builderius\Swoop\Bundle\KernelBundle\Boot\BootServiceInterface;
use Builderius\Swoop\Bundle\RestApiBundle\Field\RestApiFieldProviderInterface;
use Builderius\Symfony\Component\DependencyInjection\ContainerInterface;
class RestApiFieldProvidersRegistry implements RestApiFieldProvidersRegistryInterface
{
    /**
     * @var RestApiFieldProviderInterface[]
     */
    private $providers = [];
    /**
     * @param RestApiFieldProviderInterface $provider
     */
    public function addProvider(RestApiFieldProviderInterface $provider)
    {
        $this->providers[] = $provider;
    }
    /**
     * @inheritDoc
     */
    public function getRestApiFieldProviders()
    {
        return $this->providers;
    }
}

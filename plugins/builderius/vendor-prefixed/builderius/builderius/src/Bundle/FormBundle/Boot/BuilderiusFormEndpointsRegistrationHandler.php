<?php

namespace Builderius\Bundle\FormBundle\Boot;

use Builderius\Bundle\FormBundle\RestApi\Factory\BuilderiusFormSubmitEndpointsFactory;
use Builderius\Swoop\Bundle\KernelBundle\Boot\BootServiceInterface;
use Builderius\Symfony\Component\DependencyInjection\ContainerInterface;

class BuilderiusFormEndpointsRegistrationHandler implements BootServiceInterface
{
    public function boot(ContainerInterface $container): void
    {
        /** @var BuilderiusFormSubmitEndpointsFactory $endpointsFactory */
        $endpointsFactory = $container->get('builderius_form.rest_api.endpoint.builderius_form_submit.factory');
        $endpointsFactory->registerEndpoints();
    }
}
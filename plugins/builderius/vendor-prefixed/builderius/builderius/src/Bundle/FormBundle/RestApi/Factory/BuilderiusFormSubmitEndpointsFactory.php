<?php

namespace Builderius\Bundle\FormBundle\RestApi\Factory;

use Builderius\Bundle\FormBundle\Provider\BuilderiusFormsProviderInterface;
use Builderius\Bundle\FormBundle\RestApi\Endpoint\BuilderiusFormSubmitEndpoint;
use Builderius\Swoop\Bundle\RestApiBundle\Endpoint\Processor\RestApiEndpointsProcessorInterface;

class BuilderiusFormSubmitEndpointsFactory
{
    public function __construct(
        private BuilderiusFormsProviderInterface $formsProvider,
        private RestApiEndpointsProcessorInterface $restApiEndpointsProcessor
    ) {
    }

    public function registerEndpoints(): static
    {
        $endpoints = [];
        foreach ($this->formsProvider->getForms() as $form) {
            $endpoint = new BuilderiusFormSubmitEndpoint($form);
            $endpoints[] = $endpoint;
        }
        $this->restApiEndpointsProcessor->registerRestEndpoints($endpoints);

        return $this;
    }
}
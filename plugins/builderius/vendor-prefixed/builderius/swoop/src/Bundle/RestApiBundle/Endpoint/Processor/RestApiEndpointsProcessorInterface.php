<?php

namespace Builderius\Swoop\Bundle\RestApiBundle\Endpoint\Processor;

use Builderius\Swoop\Bundle\RestApiBundle\Endpoint\RestApiEndpointInterface;
interface RestApiEndpointsProcessorInterface
{
    /**
     * @param RestApiEndpointInterface[] $endpoints
     */
    public function registerRestEndpoints(array $endpoints);
}

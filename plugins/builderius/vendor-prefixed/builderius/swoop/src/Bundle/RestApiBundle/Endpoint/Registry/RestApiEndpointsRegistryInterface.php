<?php

namespace Builderius\Swoop\Bundle\RestApiBundle\Endpoint\Registry;

use Builderius\Swoop\Bundle\RestApiBundle\Endpoint\RestApiEndpointInterface;
interface RestApiEndpointsRegistryInterface
{
    /**
     * @return RestApiEndpointInterface[]
     */
    public function getEndpoints();
}

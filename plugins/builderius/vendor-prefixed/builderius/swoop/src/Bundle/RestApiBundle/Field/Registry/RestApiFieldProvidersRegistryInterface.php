<?php

namespace Builderius\Swoop\Bundle\RestApiBundle\Field\Registry;

use Builderius\Swoop\Bundle\RestApiBundle\Field\RestApiFieldProviderInterface;
interface RestApiFieldProvidersRegistryInterface
{
    /**
     * @return RestApiFieldProviderInterface[]
     */
    public function getRestApiFieldProviders();
}

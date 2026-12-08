<?php

namespace Builderius\Swoop\Bundle\RequestBundle\Handler\Processor;

use Builderius\Swoop\Bundle\RequestBundle\Handler\RequestHandlerInterface;
interface RequestHandlersProcessorInterface
{
    /**
     * @param RequestHandlerInterface[] $handlers
     */
    public function registerRequestHandlers(array $handlers);
}

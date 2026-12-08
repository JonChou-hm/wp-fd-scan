<?php

namespace SrwVendor\View\Resolver;

use SrwVendor\View\Renderer\Renderer;
use SrwVendor\View\Resolver\Exception\CanNotResolve;
/**
 * This resolver never finds the file
 *
 * @package Srw\View\Resolver
 */
class NullResolver implements Resolver
{
    public function resolve($name, ?Renderer $renderer = null)
    {
        throw new CanNotResolve('Null Cannot resolve');
    }
}

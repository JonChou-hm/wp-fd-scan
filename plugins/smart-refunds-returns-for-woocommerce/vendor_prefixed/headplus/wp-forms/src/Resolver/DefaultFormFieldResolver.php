<?php

namespace SrwVendor\Forms\Resolver;

use SrwVendor\View\Renderer\Renderer;
use SrwVendor\View\Resolver\DirResolver;
use SrwVendor\View\Resolver\Resolver;
/**
 * Use with View to resolver form fields to default templates.
 *
 * @package Srw\Forms\Resolver
 */
class DefaultFormFieldResolver implements Resolver
{
    /** @var Resolver */
    private $dir_resolver;
    public function __construct()
    {
        $this->dir_resolver = new DirResolver(__DIR__ . '/../../templates');
    }
    public function resolve($name, ?Renderer $renderer = null): string
    {
        return $this->dir_resolver->resolve($name, $renderer);
    }
}

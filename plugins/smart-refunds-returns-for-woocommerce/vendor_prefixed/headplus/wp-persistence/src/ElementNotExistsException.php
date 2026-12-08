<?php

namespace SrwVendor\Persistence;

use SrwVendor\Psr\Container\NotFoundExceptionInterface;
/**
 * @package Srw\Persistence
 */
class ElementNotExistsException extends \RuntimeException implements NotFoundExceptionInterface
{
}

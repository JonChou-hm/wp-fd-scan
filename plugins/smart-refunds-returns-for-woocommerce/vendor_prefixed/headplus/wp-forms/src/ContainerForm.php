<?php

namespace SrwVendor\Forms;

use SrwVendor\Psr\Container\ContainerInterface;
use SrwVendor\Persistence\PersistentContainer;
/**
 * Persistent container support for forms.
 *
 * @package Srw\Forms
 */
interface ContainerForm
{
    /**
     * @param ContainerInterface $data
     *
     * @return void
     */
    public function set_data(ContainerInterface $data);
    /**
     * Put data from form into a container.
     *
     * @return void
     */
    public function put_data(PersistentContainer $container);
}

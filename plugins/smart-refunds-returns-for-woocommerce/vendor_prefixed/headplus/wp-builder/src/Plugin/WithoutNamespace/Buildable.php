<?php

namespace SrwVendor;

/**
 * Have info about what class should be built by Srw_Builder
 *
 * have to be compatible with PHP 5.2.x
 */
interface Srw_Buildable
{
    /** @return string */
    public function get_class_name();
}

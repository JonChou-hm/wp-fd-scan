<?php

namespace SrwVendor;

if (!\interface_exists('SrwVendor\Srw_Translable')) {
    require_once 'Translable.php';
}
/**
 * Have info about textdomain - how to translate texts
 *
 * have to be compatible with PHP 5.2.x
 */
interface Srw_Translatable extends Srw_Translable
{
    /** @return string */
    public function get_text_domain();
}

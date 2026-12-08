<?php
if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly
function oxygen_elements_init()
{

    if (!class_exists('OxygenElement')) {
        return;
    }

    foreach ( glob(plugin_dir_path(__FILE__) . "elements/*.php" ) as $filename)
    {
        include $filename;
    }

}
<?php

namespace SiteletsWP;

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}

class Repeater extends \Elementor\Repeater {
    public function get_controls( $control_id = null ) {
        $admin = (MULTISITE_SITELETS_MODE === 'admin');

        $controls = parent::get_controls($control_id);

        print_r($controls);
        return [];
    }
}
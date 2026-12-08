<?php

/**
 * Templating Class
 */

if ( ! defined( 'ABSPATH' ) ) {
    return;
}

class EDDC_Templating {

    /**
     * Constructor
     */
    public function __construct() {
        add_filter( 'template_include', array( $this, 'template_include' ) );
    }

    /**
     * Template Include
     *
     * @param string $template
     * @return void
     */
    public function template_include( $template ) {

        if ( is_singular( 'lesson' ) ) {
            return edd_get_template_part( 'course-template', null, false );
        }

        return $template;
    }
}
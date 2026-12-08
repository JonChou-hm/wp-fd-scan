<?php

namespace Pinecast\Admin;

if (!defined('ABSPATH')) exit; // Exit if accessed directly

class Admin {

    public $settings = null;


    /**
     * Constructor.
     *
     * @since 1.0.0
     */
    public function __construct() {
    }


    /**
     * Initialize admin parts.
     *
     * @since 1.0.0
     */
    public function init() {
        $this->settings = new \Pinecast\Admin\Settings();
    }
}

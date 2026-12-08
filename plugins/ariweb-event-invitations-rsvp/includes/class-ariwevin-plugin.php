<?php

if (! defined('ABSPATH')) {
    exit;
}

class ARIWEVIN_Plugin
{
    protected static $instance = null;
    protected $admin;
    protected $frontend;
    protected $privacy;

    public static function instance()
    {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    protected function __construct()
    {
        $this->admin    = new ARIWEVIN_Admin();
        $this->frontend = new ARIWEVIN_Frontend();
        $this->privacy  = new ARIWEVIN_Privacy();

        $this->admin->hooks();
        $this->frontend->hooks();
        $this->privacy->hooks();
    }
}

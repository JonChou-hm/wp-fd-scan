<?php

if (!defined('ABSPATH')) {
    exit;
}

class Foodiisi_Includes {

    public static function init() {
        self::load_dependencies();
        self::define_admin_hooks();
        self::define_public_hooks();
    }

    private static function load_dependencies() {
        require_once FOODIISI_PATH . 'includes/foodiisi-admin.php';
        require_once FOODIISI_PATH . 'includes/foodiisi-frontend.php';
    }

    private static function define_admin_hooks() {
        if(is_admin()) {
            Foodiisi_Admin::init(); 
        }
    }

    private static function define_public_hooks() {
        Foodiisi_Frontend::init();
    }
}
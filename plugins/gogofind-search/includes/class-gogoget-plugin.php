<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Plugin bootstrap.
 */
class GogoGet_Plugin
{
    /** @var self|null */
    private static $instance = null;

    public static function instance(): self
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct()
    {
        GogoGet_Connect::init();
        GogoGet_Floating::init();
        GogoGet_Shortcode::init();
        GogoGet_Block::init();
        GogoGet_Admin::init();

        register_activation_hook(GOGOGET_PLUGIN_FILE, [self::class, 'activate']);
    }

    public static function activate(): void
    {
        if (get_option(GogoGet_Options::OPT_INSTALL_MODE, null) === null) {
            update_option(GogoGet_Options::OPT_INSTALL_MODE, GogoGet_Options::MODE_FLOATING);
        }
        if (get_option(GogoGet_Options::OPT_FLOATING_ENABLED, null) === null) {
            update_option(GogoGet_Options::OPT_FLOATING_ENABLED, '0');
        }
    }
}

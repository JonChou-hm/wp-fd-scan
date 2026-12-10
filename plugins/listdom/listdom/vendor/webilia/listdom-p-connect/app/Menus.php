<?php
namespace LSDPACCON;

class Menus extends Base
{
    public function init()
    {
        // Register only when this package has been initialized by its owner.
        add_filter('lsd_submission_sources', [$this, 'submission']);

        // Addon Menus
        add_action('admin_menu', [$this, 'register'], 2);
        add_action('parent_file', [$this, 'mainmenu'], 2);
        add_action('submenu_file', [$this, 'submenu'], 2);

        // Include Backend Assets
        add_filter('lsd_should_include_backend', [$this, 'should_include']);
    }

    public function submission(array $sources): array
    {
        return ['contact' => ['label' => __('Contact', 'listdom-connect'), 'post_type' => Base::PTYPE_INQUIRY]] + $sources;
    }

    public function register()
    {
        $position = 5 + (int) \LSD_Menus::compact_menu() + (int) \LSD_Payments_Engine::instance()->listdom();
        add_submenu_page('listdom', esc_html__('Inquiries', 'listdom-connect'), esc_html__('Inquiries', 'listdom-connect'), 'manage_options', 'edit.php?post_type=' . Base::PTYPE_INQUIRY, null, $position);
    }

    public function mainmenu($parent_file)
    {
        global $current_screen;
        $post_type = $current_screen->post_type;

        // Don't do anything if the post type is not Inquiry Post Type
        if ($post_type !== Base::PTYPE_INQUIRY) return $parent_file;

        return 'listdom';
    }

    public function submenu($submenu_file)
    {
        global $current_screen;
        $post_type = $current_screen->post_type;

        // Don't do anything if the post type is not Inquiry Post Type
        if ($post_type !== Base::PTYPE_INQUIRY) return $submenu_file;

        return 'edit.php?post_type=' . $post_type;
    }

    public function should_include($should): bool
    {
        // Current Screen
        $screen = get_current_screen();

        // It's Inquiry Post Type
        if (trim($screen->post_type) && $screen->post_type === Base::PTYPE_INQUIRY) return true;

        return $should;
    }
}

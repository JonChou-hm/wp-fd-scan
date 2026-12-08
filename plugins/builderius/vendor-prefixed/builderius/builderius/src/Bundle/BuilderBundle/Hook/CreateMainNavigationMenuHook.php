<?php

namespace Builderius\Bundle\BuilderBundle\Hook;

use Builderius\Swoop\Bundle\HookBundle\Model\AbstractAction;

class CreateMainNavigationMenuHook extends AbstractAction
{
    /**
     * @inheritDoc
     */
    public function getFunction(...$args)
    {
        // Define the menu name
        $menu_name = 'Main Navigation';
        // Check if the menu already exists
        $menu_exists = wp_get_nav_menu_object($menu_name);
        if (!$menu_exists) {
            // Create the menu
            $menu_id = wp_create_nav_menu($menu_name);
            // Get the site URL
            $site_url = home_url();
            // Add a "Home" custom link to the menu
            wp_update_nav_menu_item($menu_id, 0, array(
                'menu-item-title' => __('Home'),
                'menu-item-url' => $site_url,
                'menu-item-status' => 'publish',
                'menu-item-type' => 'custom',
            ));
        }
    }
}
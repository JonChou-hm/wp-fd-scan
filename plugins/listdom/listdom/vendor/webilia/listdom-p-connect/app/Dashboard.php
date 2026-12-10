<?php
namespace LSDPACCON;

class Dashboard extends Base
{
    public function init()
    {
        // Dashboard Hooks
        add_filter('lsd_dashboard_modes', [$this, 'output'], 20, 2);
        add_filter('lsd_dashboard_menus', [$this, 'menu'], 20, 3);
    }

    public function menu(array $menus, \LSD_Shortcodes_Dashboard $dashboard, bool $include_disabled = false): array
    {
        $user_id = get_current_user_id();
        if (!$user_id) return $menus;
        if (!$include_disabled && !current_user_can('edit_others_posts') && !$dashboard->listing_counts() && !get_posts([
            'post_type' => Base::PTYPE_INQUIRY,
            'post_status' => 'publish',
            'author' => $user_id,
            'posts_per_page' => 1,
            'fields' => 'ids',
        ])) return $menus;

        $logout = $menus['logout'] ?? null;
        unset($menus['logout']);

        $menus['inquiries'] = [
            'label' => esc_html__('Inquiries', 'listdom-connect'),
            'default_label' => esc_html__('Inquiries', 'listdom-connect'),
            'id' => 'lsd_dashboard_menus_inquiries',
            'url' => $dashboard->add_qs_var('mode', 'inquiries', $dashboard->url),
            'icon' => 'fa fa-question-circle'
        ];

        if ($logout) $menus['logout'] = $logout;

        return $menus;
    }

    public function output($output, $dashboard): string
    {
        // Is it Inquiries Mode?
        if ($dashboard->mode !== 'inquiries') return $output;

        \LSD_Bar::instance()->menu(
            admin_url('admin.php?page=listdom-settings&tab=addons&subtab=connect'),
            esc_html__('Connect Settings', 'listdom-connect')
        );

        // Dashboard
        ob_start();
        include $this->template('manage-inquiries.php');
        return \LSD_Kses::page(ob_get_clean());
    }
}

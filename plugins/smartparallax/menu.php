<?php
if (!defined('ABSPATH')) { exit; }

(function () {

    $plugin_slug = basename(dirname(__FILE__));
    $base_path   = plugin_dir_path(__FILE__);

    $stored_type = get_option($plugin_slug . '_menu_type', 'main');

    $plugin_labels = [
        'menu_type'  => $stored_type,
        'menu_title' => __( 'SmartParallax FREE', 'smartparallax' ),
        'main_page'  => __( 'Main Page', 'smartparallax' ),
        'icon'       => 'dashicons-admin-customizer',
        'position'   => 26,

        'submenus'   => array_filter([
            'info'       => __( 'Information', 'smartparallax' ),
            'settings'   => __( 'Settings', 'smartparallax' ),
            'readme'     => __( 'Readme', 'smartparallax' ),
            'upgrade'    => __( 'SmartParallax PRO', 'smartparallax' ),

        ]),
    ];

    /*
     * 🧩 FEHLENDER BLOCK – GENAU DIESER HAT DEN FATAL ERROR VERURSACHT!
     * $add_hosted_page MUSS EXISTIEREN, SONST IST ES NULL → FATAL ERROR
     */
    $add_hosted_page = function($page_title, $menu_title, $capability, $slug, $callback)
        use ($plugin_labels)
    {
        switch ($plugin_labels['menu_type']) {
            case 'options':   return add_options_page($page_title, $menu_title, $capability, $slug, $callback);
            case 'tools':     return add_management_page($page_title, $menu_title, $capability, $slug, $callback);
            case 'theme':     return add_theme_page($page_title, $menu_title, $capability, $slug, $callback);
            case 'plugins':   return add_plugins_page($page_title, $menu_title, $capability, $slug, $callback);
            case 'users':     return add_users_page($page_title, $menu_title, $capability, $slug, $callback);
            case 'profile':   return add_profile_page($page_title, $menu_title, $capability, $slug, $callback);
            case 'media':     return add_media_page($page_title, $menu_title, $capability, $slug, $callback);
            case 'posts':     return add_posts_page($page_title, $menu_title, $capability, $slug, $callback);
            case 'pages':     return add_pages_page($page_title, $menu_title, $capability, $slug, $callback);
            case 'comments':  return add_comments_page($page_title, $menu_title, $capability, $slug, $callback);
            case 'dashboard': return add_dashboard_page($page_title, $menu_title, $capability, $slug, $callback);
        }

        // fallback (eigener Menüpunkt)
        return add_menu_page(
            $page_title,
            $menu_title,
            $capability,
            $slug,
            $callback,
            $plugin_labels['icon'],
            (int)$plugin_labels['position']
        );
    };

    // ---------------------------------------------------------
    // Renderer
    // ---------------------------------------------------------
    $render_include = function (string $key) use ($plugin_slug, $base_path) {
        $file = $base_path . 'includes/admin/' . $key . '.php';

        if (!file_exists($file)) {
            echo '<p><em>' . esc_html__('Datei fehlt:', 'smartparallax') . ' ' . esc_html($key) . '.php</em></p>';
            return;
        }

        $submenu_key = sanitize_key($key);
        $__hook_id   = $plugin_slug . '_page_' . $submenu_key;

        ob_start();
        $ret = (function ($plugin_slug, $submenu_key, $__hook_id, $file) {
            return include $file;
        })($plugin_slug, $submenu_key, $__hook_id, $file);
        $out = ob_get_clean();

        if (is_callable($ret)) {
            $ret($plugin_slug, $submenu_key, $__hook_id);
            return;
        }

        if (has_action($__hook_id) && !did_action($__hook_id)) {
            do_action($__hook_id);
            return;
        }

        if ($out !== '') {
            echo wp_kses_post($out);
        }
    };

    // ---------------------------------------------------------
    // Tabs Renderer
    // ---------------------------------------------------------
    $render_tabs_page = function(array $tabs, string $default_key, string $page_slug)
        use ($render_include, $plugin_slug)
    {
        $current = isset($_GET['tab']) ? sanitize_key(wp_unslash($_GET['tab'])) : $default_key;
        if (!isset($tabs[$current])) $current = $default_key;

        $base = menu_page_url($page_slug, false);
        if (!$base) $base = admin_url('admin.php?page=' . urlencode($page_slug));

        $base_url = remove_query_arg('tab', $base);

        echo '<div class="wrap">';
        echo '<h1>' . esc_html(get_admin_page_title()) . '</h1>';
        echo '<h2 class="nav-tab-wrapper">';

        foreach ($tabs as $key => $label) {

            $url = add_query_arg(['tab' => $key], $base_url);
            $active = ($key === $current) ? ' nav-tab-active' : '';


            echo '<a href="' . esc_url($url) . '" class="nav-tab' . esc_attr($active) . '">' . esc_html($label) . '</a>';
        }

        echo '</h2>';
        echo '<div style="margin-top:20px">';


        /* Release ruft IMMER das Include normal auf */
        $render_include($current);

        echo '</div></div>';
    };

    // ---------------------------------------------------------
    // Tabs Array
    // ---------------------------------------------------------
    $get_tabs = function() use ($plugin_labels) {
        $tabs = [];
        foreach ($plugin_labels['submenus'] as $k => $lbl) {
            $tabs[$k] = $lbl;
        }
        return $tabs ?: ['info' => 'Information'];
    };

    // ---------------------------------------------------------
    // Capabilities
    // ---------------------------------------------------------
    $cap_map = [
        'main'      => 'manage_options',
        'options'   => 'manage_options',
        'tools'     => 'manage_options',
        'theme'     => 'edit_theme_options',
        'plugins'   => 'activate_plugins',
        'users'     => 'list_users',
        'profile'   => 'read',
        'media'     => 'upload_files',
        'posts'     => 'edit_posts',
        'pages'     => 'edit_pages',
        'comments'  => 'moderate_comments',
        'dashboard' => 'manage_options',
    ];

    $menu_type = strtolower($plugin_labels['menu_type']);
    $cap       = $cap_map[$menu_type] ?? 'manage_options';

    $default_tab = array_key_exists('info', $plugin_labels['submenus'])
        ? 'info'
        : array_key_first($plugin_labels['submenus']);

    // ---------------------------------------------------------
    // Menü-Aufbau
    // ---------------------------------------------------------
    add_action('admin_menu', function ()
        use ($plugin_slug, $plugin_labels, $add_hosted_page, $render_tabs_page, $get_tabs, $cap, $menu_type, $default_tab)
    {
        $top_slug = $plugin_slug;
        $tabs     = $get_tabs();

        if ($menu_type === 'main') {

            add_menu_page(
                $plugin_labels['main_page'],
                $plugin_labels['menu_title'],
                $cap,
                $top_slug,
                function () use ($render_tabs_page, $tabs, $default_tab, $top_slug) {
                    $render_tabs_page($tabs, $default_tab, $top_slug);
                },
                $plugin_labels['icon'],
                (int)$plugin_labels['position']
            );

            foreach ($tabs as $key => $title) {

                $sub_slug = $plugin_slug . '_' . $key;

                add_submenu_page(
                    $top_slug,
                    $title,
                    $title,
                    $cap,
                    $sub_slug,
                    (function () use ($render_tabs_page, $tabs, $key, $sub_slug) {
                        return function() use ($render_tabs_page, $tabs, $key, $sub_slug) {
                            $render_tabs_page($tabs, $key, $sub_slug);
                        };
                    })()
                );
            }

            remove_submenu_page($top_slug, $top_slug);

        } else {

            $slug = $plugin_slug . '_page';

            $add_hosted_page(
                $plugin_labels['menu_title'],
                $plugin_labels['menu_title'],
                $cap,
                $slug,
                function () use ($render_tabs_page, $tabs, $default_tab, $slug) {
                    $render_tabs_page($tabs, $default_tab, $slug);
                }
            );
        }
    });

})();
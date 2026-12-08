
<?php
/**
 * IBS WebMCP Gateway - Dashboard Preview
 *
 * @package Ibs_Webmcp_Gateway
 */

if (!defined('ABSPATH')) {
    exit;
}

/*
|--------------------------------------------------------------------------
| Dashboard Data
|--------------------------------------------------------------------------
*/
$gateway_name = Ibs_Webmcp_Gateway_Admin::get_display_name();

$gateway_active = (bool) get_option('ibs_webmcp_gateway_enable', 0);

$rate_limit = absint(
    get_option('ibs_webmcp_gateway_rate_limit', 120)
);

$rate_window = absint(
    get_option('ibs_webmcp_gateway_rate_window', 60)
);

$manifest_url = rest_url(
    IBS_WEBMCP_GATEWAY_REST_NAMESPACE . '/manifest'
);

/*
 * Read existing tool cache first.
 * Fall back to the existing tool registry.
 */
$registered_tools = get_transient('ibs_webmcp_gateway_tools_cache');

if (!is_array($registered_tools)) {
    $registered_tools = class_exists('Ibs_Webmcp_Gateway_Tools')
        ? Ibs_Webmcp_Gateway_Tools::register()
        : array();
}

$registered_total = count($registered_tools);

// Collect integration source labels from registered custom tools.
$registered_tool_sources = array();

if (class_exists('Ibs_Webmcp_Gateway_Tool_Registry')) {

    $gateway_registry = Ibs_Webmcp_Gateway_Tool_Registry::instance();

    foreach ($gateway_registry->get_tools() as $tool_id => $tool_config) {

        if (!empty($tool_config['source_label'])) {

            $registered_tool_sources[sanitize_key($tool_id)] =
                sanitize_text_field($tool_config['source_label']);
        }
    }
}



/*
|--------------------------------------------------------------------------
| Organize Registered Tools
|--------------------------------------------------------------------------
*/

$tool_groups = array(
    'wordpress' => array(),
    'woocommerce' => array(),
    'forms' => array(),
    'core' => array(),
);

foreach ($registered_tools as $tool) {

    if (!is_array($tool)) {
        continue;
    }

    $group = strtolower($tool['group'] ?? 'core');

    if (in_array($group, array('content', 'navigation', 'wordpress'), true)) {
        $group_key = 'wordpress';
    } elseif ($group === 'woocommerce') {
        $group_key = 'woocommerce';
    } elseif (in_array(
        $group,
        array('form', 'forms', 'form_tools', 'wpforms', 'ninja_forms', 'gravity_forms', 'contact_form_7'),
        true
    )) {
        $group_key = 'forms';
    } else {
        $group_key = 'core';
    }

    $tool_groups[$group_key][] = $tool;
}

/*
|--------------------------------------------------------------------------
| Detect Form Integrations
|--------------------------------------------------------------------------
*/

if (
    !function_exists('get_plugins') ||
    !function_exists('is_plugin_active')
) {
    require_once ABSPATH . 'wp-admin/includes/plugin.php';
}

$plugins = get_plugins();

$integration_configs = array(

    'wpforms' => array(
        'name' => 'WPForms',
        'addon_name' => 'IBS WebMCP for WPForms',
        'addon_folder' => 'ibs-webmcp-for-wpforms/',
        'dashboard_page' => 'ibs-webmcp-for-wpforms',
        'parent_files' => array(
            'wpforms-lite/wpforms.php',
            'wpforms/wpforms.php',
        ),
        'parent_domains' => array('wpforms', 'wpforms-lite'),
        'parent_pattern' => '/^WPForms(?: Lite)?$/i',
    ),

    'ninja_forms' => array(
        'name' => 'Ninja Forms',
        'addon_name' => 'IBS WebMCP for Ninja Forms',
        'addon_folder' => 'ibs-webmcp-for-ninja-forms/',
        'dashboard_page' => 'ibs-webmcp-for-ninja-forms',
        'parent_files' => array(
            'ninja-forms/ninja-forms.php',
        ),
        'parent_domains' => array('ninja-forms'),
        'parent_pattern' => '/^Ninja Forms$/i',
    ),

    'gravity_forms' => array(
        'name' => 'Gravity Forms',
        'addon_name' => 'WebMCPFY Gravity Forms',
        'addon_folder' => 'webmcpfy-gravity-forms/',
        'dashboard_page' => 'webmcpfy-gravity-forms',
        'parent_files' => array(
            'gravityforms/gravityforms.php',
        ),
        'parent_domains' => array('gravityforms'),
        'parent_pattern' => '/^Gravity Forms$/i',
    ),

    'contact_form_7' => array(
        'name' => 'Contact Form 7',
        'addon_name' => 'WebMCPFY Contact Form 7',
        'addon_folder' => 'webmcpfy-contact-form-7/',
        'dashboard_page' => 'webmcpfy-contact-form-7',
        'parent_files' => array(
            'contact-form-7/wp-contact-form-7.php',
        ),
        'parent_domains' => array('contact-form-7'),
        'parent_pattern' => '/^Contact Form 7$/i',
    ),

);

$is_plugin_enabled = function ($plugin_file) {

    if (!$plugin_file) {
        return false;
    }

    if (is_plugin_active($plugin_file)) {
        return true;
    }

    return is_multisite()
        && function_exists('is_plugin_active_for_network')
        && is_plugin_active_for_network($plugin_file);
};

$integrations = array();
$active_integrations = 0;

foreach ($integration_configs as $key => $config) {

    $parent_file = '';
    $addon_file = '';

    /*
     * Detect parent form plugin.
     */
    foreach ($plugins as $plugin_file => $plugin_data) {

        $plugin_name = isset($plugin_data['Name'])
            ? trim(wp_strip_all_tags($plugin_data['Name']))
            : '';

        $text_domain = isset($plugin_data['TextDomain'])
            ? strtolower($plugin_data['TextDomain'])
            : '';

        if (
            in_array($plugin_file, $config['parent_files'], true)
            || in_array($text_domain, $config['parent_domains'], true)
            || preg_match($config['parent_pattern'], $plugin_name)
        ) {
            $parent_file = $plugin_file;
            break;
        }
    }

    /*
     * Detect WebMCP integration add-on.
     */
    foreach ($plugins as $plugin_file => $plugin_data) {

        $plugin_name = isset($plugin_data['Name'])
            ? trim(wp_strip_all_tags($plugin_data['Name']))
            : '';

        if (
            strpos($plugin_file, $config['addon_folder']) === 0
            || strcasecmp($plugin_name, $config['addon_name']) === 0
        ) {
            $addon_file = $plugin_file;
            break;
        }
    }

    $parent_active = $is_plugin_enabled($parent_file);
    $addon_active = $is_plugin_enabled($addon_file);

    $integration_active = $parent_active && $addon_active;

    if ($integration_active) {
        $active_integrations++;
    }

    /*
     * Integration status.
     */
    if (!$parent_file) {
        $status_label = 'Form Plugin Missing';
    } elseif (!$parent_active) {
        $action_url = add_query_arg(
            array(
                'tab'  => 'search',
                'type' => 'term',
                's'    => $config['name'],
            ),
            self_admin_url('plugin-install.php')
        );
        $action_label = 'Activate Form Plugin';
    } elseif (!$addon_file) {
        $status_label = 'Add-on Not Installed';
    } elseif (!$addon_active) {
        $status_label = 'Add-on Inactive';
    } else {
        $status_label = 'Active';
    }

    /*
    * Action URL and Label.
    */
    $action_url = '';
    $action_label = '';

    if (!$parent_file) {

        // Form plugin not installed.
        $action_url = add_query_arg(
            array(
                'tab'  => 'search',
                'type' => 'term',
                's'    => $config['name'],
            ),
            self_admin_url('plugin-install.php')
        );

        $action_label = 'Install Form Plugin';

    } elseif (!$parent_active) {

        // Special activation handling for Gravity Forms.
        if ($key === 'gravity_forms' && !empty($parent_file)) {

            $action_url = wp_nonce_url(
                add_query_arg(
                    array(
                        'action' => 'activate',
                        'plugin' => $parent_file,
                    ),
                    self_admin_url('plugins.php')
                ),
                'activate-plugin_' . $parent_file
            );

        } else {

            // Existing behavior for other form plugins.
            $action_url = add_query_arg(
                array(
                    'tab'  => 'search',
                    'type' => 'term',
                    's'    => $config['name'],
                ),
                self_admin_url('plugin-install.php')
            );

        }

        $action_label = 'Activate Form Plugin';

    } elseif (!$addon_file) {

        // WebMCP add-on not installed.
        $action_url = add_query_arg(
            array(
                'tab'  => 'search',
                'type' => 'term',
                's'    => $config['addon_name'],
            ),
            self_admin_url('plugin-install.php')
        );

        $action_label = 'Install WebMCP Add-on';

    } elseif (!$addon_active) {

        // WebMCP add-on installed but inactive.
        $action_url = add_query_arg(
            array(
                'tab'  => 'search',
                'type' => 'term',
                's'    => $config['addon_name'],
            ),
            self_admin_url('plugin-install.php')
        );

        $action_label = 'Activate WebMCP Add-on';
    }

    /*
    * Open the selected integration inside Gateway.
    */
    $dashboard_link = '';

    if ($integration_active) {

        $dashboard_link = add_query_arg(
            array(
                'page'          => IBS_WEBMCP_GATEWAY_SLUG,
                'dashboard_tab' => 'active_plugins',
                'active_plugin' => $key,
            ),
            admin_url('admin.php')
        );
    }

    $integrations[] = array(
        'key' => $key,
        'name' => $config['name'],
        'description' => $config['addon_name'],
        'addon_name' => $config['addon_name'],
        'parent_installed' => !empty($parent_file),
        'addon_installed'  => !empty($addon_file),
        'parent_status' => !$parent_file
            ? 'Not installed'
            : ($parent_active ? 'Active' : 'Inactive'),
        'addon_status' => !$addon_file
            ? 'Not installed'
            : ($addon_active ? 'Active' : 'Inactive'),
        'status_label' => $status_label,
        'active' => $integration_active,
        'dashboard_link' => $dashboard_link,
        'action_url' => $action_url,
        'action_label' => $action_label,
    );

}

/*
|--------------------------------------------------------------------------
| Sort Integrations: Active First
|--------------------------------------------------------------------------
*/

$integrations_active_first = array();
$integrations_inactive_after = array();

foreach ($integrations as $integration) {

    if (!empty($integration['active'])) {
        $integrations_active_first[] = $integration;
    } else {
        $integrations_inactive_after[] = $integration;
    }
}

$integrations = array_merge(
    $integrations_active_first,
    $integrations_inactive_after
);

/*
|--------------------------------------------------------------------------
| Get Active WebMCP Add-ons
|--------------------------------------------------------------------------
*/

$active_plugin_integrations = array_values(
    array_filter($integrations, function ($integration) {
        return !empty($integration['active']);
    })
);

/*
 * Determine which integration dashboard should be selected.
 */
$requested_active_plugin = isset($_GET['active_plugin'])
    ? sanitize_key(wp_unslash($_GET['active_plugin']))
    : '';

$selected_active_plugin = '';

foreach ($active_plugin_integrations as $integration) {

    if ($integration['key'] === $requested_active_plugin) {
        $selected_active_plugin = $integration['key'];
        break;
    }
}


/*
|--------------------------------------------------------------------------
| WordPress Tools Configuration
|--------------------------------------------------------------------------
*/

$wordpress_tools = array(
    'search_posts' => array(
        'title' => 'Search Posts',
        'description' => 'Search posts, pages, or other public post types by keywords.',
        'icon' => 'dashicons-search',
    ),
    'get_posts' => array(
        'title' => 'Get Posts',
        'description' => 'Retrieve a list of posts with pagination support.',
        'icon' => 'dashicons-list-view',
    ),
    'get_post' => array(
        'title' => 'Get Single Post',
        'description' => 'Retrieve a single WordPress post or page by title, keyword, slug, or ID.',
        'icon' => 'dashicons-media-document',
    ),
    'get_categories' => array(
        'title' => 'Get Categories',
        'description' => 'List post categories with their slugs and post counts.',
        'icon' => 'dashicons-category',
    ),
    'get_menu' => array(
        'title' => 'Navigation',
        'description' => 'Provides access to the website navigation menu structure.',
        'icon' => 'dashicons-menu',
    ),
    'get_site_info' => array(
        'title' => 'Get Site Information',
        'description' => 'Return basic site metadata, including name, URL and language.',
        'icon' => 'dashicons-info',
    ),
);

$saved_wordpress_tools = get_option(
    'ibs_webmcp_gateway_enabled_tools',
    null
);

$enabled_wordpress_tools = array_values(
    array_intersect(
        array_keys($wordpress_tools),
        $saved_wordpress_tools
    )
);

if ($saved_wordpress_tools === null) {
    $saved_wordpress_tools = array_keys($wordpress_tools);
}

if (!is_array($saved_wordpress_tools)) {
    $saved_wordpress_tools = array();
}

$saved_wordpress_tools = array_map(
    'sanitize_key',
    $saved_wordpress_tools
);


/*
|--------------------------------------------------------------------------
| WooCommerce Configuration
|--------------------------------------------------------------------------
*/

$woocommerce_available = class_exists('WooCommerce');

$woocommerce_enabled = (bool) get_option(
    'ibs_webmcp_gateway_enable_woocommerce',
    0
);

$woocommerce_tool_groups = array(

    'products' => array(
        'title' => 'Product Tools',
        'icon' => 'dashicons-products',
        'tools' => array(
            array(
                'name' => 'Search Products',
                'description' => 'Search WooCommerce products by keyword.',
                'slug' => 'wc_search_products',
            ),
            array(
                'name' => 'Get Product',
                'description' => 'Retrieve complete product details by ID or slug.',
                'slug' => 'wc_get_product',
            ),
            array(
                'name' => 'Get Product Categories',
                'description' => 'Retrieve all WooCommerce product categories.',
                'slug' => 'wc_get_product_categories',
            ),
            array(
                'name' => 'Get Products by Category',
                'description' => 'Find products belonging to a selected category.',
                'slug' => 'wc_get_products_by_category',
            ),
        ),
    ),

    'cart' => array(
        'title' => 'Cart Tools',
        'icon' => 'dashicons-cart',
        'tools' => array(
            array(
                'name' => 'Add to Cart',
                'description' => 'Add a product to the shopper’s cart.',
                'slug' => 'wc_add_to_cart',
            ),
            array(
                'name' => 'Get Cart',
                'description' => 'Retrieve current cart items and totals.',
                'slug' => 'wc_get_cart',
            ),
            array(
                'name' => 'Remove from Cart',
                'description' => 'Remove a product or variation from the cart.',
                'slug' => 'wc_remove_from_cart',
            ),
            array(
                'name' => 'Update Cart Quantity',
                'description' => 'Update the quantity of an existing cart item.',
                'slug' => 'wc_update_cart_quantity',
            ),
            array(
                'name' => 'Clear Cart',
                'description' => 'Remove all items from the shopper’s cart.',
                'slug' => 'wc_clear_cart',
            ),
            array(
                'name' => 'Apply Coupon',
                'description' => 'Apply a coupon code to the current cart.',
                'slug' => 'wc_apply_coupon',
            ),
            array(
                'name' => 'Remove Coupon',
                'description' => 'Remove an applied coupon from the cart.',
                'slug' => 'wc_remove_coupon',
            ),
        ),
    ),

    'other' => array(
        'title' => 'Other Tools',
        'icon' => 'dashicons-admin-generic',
        'tools' => array(
            array(
                'name' => 'Get Checkout Fields',
                'description' => 'Retrieve checkout form fields for AI agents.',
                'slug' => 'wc_get_checkout_fields',
            ),
        ),
    ),

);


/*
|--------------------------------------------------------------------------
| Developer Tools Configuration
|--------------------------------------------------------------------------
*/

$developer_tool_groups = array(
    'wordpress' => array(
        'title' => 'WordPress Tools',
        'tools' => array(),
    ),
    'woocommerce' => array(
        'title' => 'WooCommerce Tools',
        'tools' => array(),
    ),
    'forms' => array(
        'title' => 'Form Tools',
        'tools' => array(),
    ),
    'custom' => array(
        'title' => 'Custom Tools',
        'tools' => array(),
    ),
    'core' => array(
        'title' => 'Core / System Tools',
        'tools' => array(),
    ),
);

foreach ($registered_tools as $tool) {

    if (!is_array($tool)) {
        continue;
    }

    $group = sanitize_key($tool['group'] ?? 'core');

    if (in_array($group, array('content', 'navigation', 'wordpress'), true)) {
        $group_key = 'wordpress';
    } elseif ($group === 'woocommerce') {
        $group_key = 'woocommerce';
    } elseif (in_array(
        $group,
        array(
        'form',
        'forms',
        'form_tools',
        'wpforms',
        'ninja_forms',
        'gravity_forms',
        'contact_form_7',
    ),
        true
    )) {
        $group_key = 'forms';
    } elseif ($group === 'custom') {
        $group_key = 'custom';
    } else {
        $group_key = 'core';
    }

    $developer_tool_groups[$group_key]['tools'][] = $tool;
}

/*
|--------------------------------------------------------------------------
| Custom Tool Registration Example
|--------------------------------------------------------------------------
*/

$custom_tool_code = <<<'PHP'
/**
 * Register a custom IBS WebMCP Gateway tool.
 *
 * Add this to your theme's functions.php
 * or a custom plugin.
 */

add_action('ibs_webmcp_gateway_register_tools', function($registry) {

    if (!is_object($registry)) {
        return;
    }

    $registry->register('my_custom_tool', [

        'description' => 'Does something useful.',

        'public' => false,

        'capability' => 'manage_options',

        'group' => 'custom',

        'inputSchema' => [
            'type' => 'object',
            'properties' => [
                'name' => [
                    'type' => 'string',
                    'description' => 'A name.'
                ]
            ],
            'required' => ['name']
        ],

        'callback' => function($params) {
            return [
                'hello' => sanitize_text_field($params['name'])
            ];
        }

    ]);

});
PHP;

$custom_tool_code = str_replace(
    'IBS WebMCP Gateway',
    $gateway_name,
    $custom_tool_code
);


/*
|--------------------------------------------------------------------------
| API Playground Configuration
|--------------------------------------------------------------------------
*/

$playground_manifest_url = rest_url(
    IBS_WEBMCP_GATEWAY_REST_NAMESPACE . '/manifest'
);

$playground_tools_url = rest_url(
    IBS_WEBMCP_GATEWAY_REST_NAMESPACE . '/tools'
);

$playground_execute_url = rest_url(
    IBS_WEBMCP_GATEWAY_REST_NAMESPACE . '/execute'
);

$playground_rest_nonce = wp_create_nonce('wp_rest');


/*
|--------------------------------------------------------------------------
| Security & Logs Configuration
|--------------------------------------------------------------------------
*/

$security_logs_enabled = (bool) get_option(
    'ibs_webmcp_gateway_enable_logs',
    1
);

$security_rate_limit = absint(
    get_option('ibs_webmcp_gateway_rate_limit', 120)
);

$security_rate_window = absint(
    get_option('ibs_webmcp_gateway_rate_window', 60)
);

$upload_directory = wp_upload_dir();

$security_log_file = trailingslashit($upload_directory['basedir'])
    . 'ibs-webmcp-gateway-logs/ibs-webmcp-gateway.log';

$security_log_exists = is_file($security_log_file);

$security_log_size = $security_log_exists
    ? size_format(filesize($security_log_file))
    : '0 B';

$security_log_updated = $security_log_exists
    ? wp_date(
        get_option('date_format') . ' ' . get_option('time_format'),
        filemtime($security_log_file)
    )
    : 'Never';

$security_log_display_path =
    'uploads/ibs-webmcp-gateway-logs/ibs-webmcp-gateway.log';

/*
|--------------------------------------------------------------------------
| Retrieve Recent Gateway Logs
|--------------------------------------------------------------------------
*/

$security_log_entries = array();

if (class_exists('Ibs_Webmcp_Gateway_Logger')) {

    $raw_security_logs =
        Ibs_Webmcp_Gateway_Logger::get_logs();

    foreach ($raw_security_logs as $log_line) {

        if (
            preg_match(
                '/^\[([^\]]+)\]\s+\[([^\]]+)\]\s*(.*)$/',
                $log_line,
                $matches
            )
        ) {

            $security_log_entries[] = array(
                'time' => $matches[1],
                'type' => strtoupper($matches[2]),
                'message' => $matches[3],
            );

        } else {

            $security_log_entries[] = array(
                'time' => 'Unknown',
                'type' => 'INFO',
                'message' => $log_line,
            );

        }
    }
}

/*
|--------------------------------------------------------------------------
| Navigation
|--------------------------------------------------------------------------
*/

$sections = array(
    'overview' => array(
        'title' => 'Overview',
        'icon' => 'dashicons-dashboard',
    ),
    'wordpress' => array(
        'title' => 'WordPress Tools',
        'icon' => 'dashicons-wordpress',
    ),
    'woocommerce' => array(
        'title' => 'WooCommerce',
        'icon' => 'dashicons-cart',
    ),
    'integrations' => array(
        'title' => 'Integrations',
        'icon' => 'dashicons-networking',
    ),
    'active_plugins' => array(
        'title' => 'Active Plugins',
        'icon' => 'dashicons-admin-plugins',
    ),
    'developer' => array(
        'title' => 'Developer Tools',
        'icon' => 'dashicons-editor-code',
    ),
    'security' => array(
        'title' => 'Security & Logs',
        'icon' => 'dashicons-shield',
    ),

);

/**
 * Hide WooCommerce section when WooCommerce is not installed or active.
 */
if (!$woocommerce_available) {
    unset($sections['woocommerce']);
}

$active_section = isset($_GET['dashboard_tab'])
    ? sanitize_key(wp_unslash($_GET['dashboard_tab']))
    : 'overview';

if (!array_key_exists($active_section, $sections)) {
    $active_section = 'overview';
}

?>

<div class="wrap ibs-wmcp-preview-wrap" data-initial-tab="<?php echo esc_attr($active_section); ?>">

    <!-- DASHBOARD HEADER -->
     <h1 class="webmcp_gatewaynotshow"></h1>
    <div class="ibs-wmcp-page-header">
        <div class="ibs_webmcp_head_outer">
            <div class="ibs_webmcp_logo">
                <img src="<?php echo esc_url(IBS_WEBMCP_GATEWAY_PLUGIN_URL . 'admin/images/logo-ibs-webmcp-gateway.png'); ?>" alt="logo-ibs-webmcp-gateway">
            </div>
            <div class="ibs-wmcp-page-title">
                <h1><?php echo esc_html($gateway_name); ?></h1>
                <p>
                    Make Your WordPress Site AI Agent Ready
                </p>
            </div>
        </div>


        <div class="ibs-wmcp-header-actions">

            <span class="ibs-wmcp-status <?php echo $gateway_active ? 'is-active' : 'is-inactive'; ?>">

                <span class="ibs-wmcp-status-dot"></span>

                <?php echo esc_html($gateway_name); ?> <?php echo $gateway_active ? 'Active' : 'Inactive'; ?>

            </span>

            <form method="post"
                action="<?php echo esc_url(admin_url('admin-post.php')); ?>"
                class="ibs-wmcp-clear-cache-form">

                <input type="hidden" name="action" value="ibs_webmcp_clear_cache">

                <?php wp_nonce_field('ibs_webmcp_gateway_clear_cache_nonce'); ?>

                <button type="submit" class="ibs-wmcp-primary-button">

                    <span class="dashicons dashicons-update"></span>
                    Clear All Cache

                </button>

            </form>

        </div>

    </div>

    <!-- MAIN DASHBOARD -->
    <div class="ibs-wmcp-settings-layout">

        <!-- VERTICAL NAVIGATION -->
        <aside class="ibs-wmcp-settings-nav">

            <div class="ibs-wmcp-nav-heading">
                GATEWAY SETTINGS
            </div>

            <nav class="ibs-wmcp-nav"
                role="tablist"
                aria-label="Gateway dashboard sections"
                aria-orientation="vertical">

                <?php foreach ($sections as $key => $section) : ?>

                    <button
                        type="button"
                        class="ibs-wmcp-nav-item <?php echo $key === $active_section ? 'is-active' : ''; ?>"
                        id="ibs-wmcp-tab-<?php echo esc_attr($key); ?>"
                        role="tab"
                        aria-selected="<?php echo $key === $active_section ? 'true' : 'false'; ?>"
                        aria-controls="ibs-wmcp-panel-<?php echo esc_attr($key); ?>"
                        data-tab="<?php echo esc_attr($key); ?>"
                        tabindex="<?php echo $key === $active_section ? '0' : '-1'; ?>">

                        <span class="dashicons <?php echo esc_attr($section['icon']); ?>"></span>

                        <span><?php echo esc_html($section['title']); ?></span>

                    </button>

                <?php endforeach; ?>

            </nav>

        </aside>

        <!-- MAIN CONTENT -->
        <main class="ibs-wmcp-settings-content">

            <!-- =========================================
                 OVERVIEW
            ========================================== -->
            <section
                class="ibs-wmcp-panel <?php echo $active_section === 'overview' ? 'is-visible' : ''; ?>"
                id="ibs-wmcp-panel-overview"
                role="tabpanel"
                aria-labelledby="ibs-wmcp-tab-overview"
                data-panel="overview"
                <?php echo $active_section !== 'overview' ? 'hidden' : ''; ?>>

                <?php if (
                    isset($_GET['gateway-saved']) &&
                    sanitize_text_field(wp_unslash($_GET['gateway-saved'])) === '1'
                ) : ?>

    <div class="notice notice-success is-dismissible">
        <p>Gateway settings updated successfully.</p>
    </div>

<?php endif; ?>

                <div class="ibs-wmcp-panel-heading">

                    <div>
                        <h2>Overview</h2>

                        <p>
                            A quick summary of your gateway configuration and status.
                        </p>
                    </div>

                </div>

                <!-- STATISTICS -->
                <div class="ibs-wmcp-stat-grid">

                    <div class="ibs-wmcp-stat-card">

                        <span class="dashicons dashicons-editor-code"></span>

                        <div>
                            <small>Registered Tools</small>
                            <strong><?php echo esc_html($registered_total); ?></strong>
                        </div>

                    </div>

                    <div class="ibs-wmcp-stat-card">

                        <span class="dashicons dashicons-networking"></span>

                        <div>
                            <small>Active Integrations</small>
                            <strong><?php echo esc_html($active_integrations); ?></strong>
                        </div>

                    </div>

                    <div class="ibs-wmcp-stat-card">

                        <span class="dashicons dashicons-performance"></span>

                        <div>
                            <small>Rate Limit (calls)</small>
                            <strong><?php echo esc_html($rate_limit); ?></strong>
                        </div>

                    </div>

                    <div class="ibs-wmcp-stat-card">

                        <span class="dashicons dashicons-clock"></span>

                        <div>
                            <small>Rate Window (seconds)</small>
                            <strong><?php echo esc_html($rate_window); ?></strong>
                        </div>

                    </div>

                </div>

                <!-- TOP CARDS -->
                <div class="ibs-wmcp-overview-grid">

                    <!-- GATEWAY CONFIGURATION -->
                    <div class="ibs-wmcp-card">

                        <h3>
                            <span class="dashicons dashicons-admin-generic"></span>
                            Gateway Configuration
                        </h3>

                        <div class="ibs-wmcp-config-row">

                            <div>
                                <strong>Enable <?php echo esc_html($gateway_name); ?></strong>

                                <small>
                                    Controls the manifest and tool execution endpoints.
                                </small>
                            </div>

                            <form method="post"
                                action="<?php echo esc_url(admin_url('admin-post.php')); ?>"
                                class="ibs-wmcp-gateway-toggle-form">

                                <input type="hidden"
                                    name="action"
                                    value="ibs_wmcp_preview_toggle_gateway">

                                <?php wp_nonce_field('ibs_wmcp_preview_toggle_gateway'); ?>

                                <label class="ibs-wmcp-toggle">

                                    <input
                                        type="checkbox"
                                        name="ibs_wmcp_gateway_enabled"
                                        value="1"
                                        class="ibs-wmcp-gateway-toggle"
                                        <?php checked($gateway_active); ?>
                                        aria-label="Enable <?php echo esc_html($gateway_name); ?>">

                                    <span class="ibs-wmcp-toggle-slider"></span>

                                </label>

                            </form>

                        </div>

                        <div class="ibs-wmcp-manifest-section">

                            <strong>Manifest URL</strong>

                            <small>
                                AI agents discover your tools via:
                            </small>

                            <div class="ibs-wmcp-manifest-box">

                                <code><?php echo esc_url($manifest_url); ?></code>

                                <button
                                    type="button"
                                    class="ibs-wmcp-copy-button"
                                    data-copy="<?php echo esc_attr($manifest_url); ?>"
                                    aria-label="Copy manifest URL">

                                    <span class="dashicons dashicons-admin-page"></span>

                                </button>

                            </div>

                        </div>

                    </div>

                    <!-- QUICK ACTIONS -->
                    <div class="ibs-wmcp-card">

                        <h3>
                            <span class="dashicons dashicons-flash"></span>
                            Quick Actions
                        </h3>

                        <form method="post"
                            action="<?php echo esc_url(admin_url('admin-post.php')); ?>"
                            class="ibs-wmcp-quick-cache-form">

                            <input type="hidden" name="action" value="ibs_webmcp_clear_cache">

                            <?php wp_nonce_field('ibs_webmcp_gateway_clear_cache_nonce'); ?>

                            <button type="submit" class="ibs-wmcp-action-button">

                                <span class="dashicons dashicons-update"></span>
                                <span>Clear All Cache</span>
                                <span class="dashicons dashicons-arrow-right-alt2"></span>

                            </button>

                        </form>

                        <button type="button"
                            class="ibs-wmcp-action-button"
                            data-open-tab="developer">

                            <span class="dashicons dashicons-editor-code"></span>
                            <span>View Registered Tools</span>
                            <span class="dashicons dashicons-arrow-right-alt2"></span>

                        </button>

                        <button type="button"
                            class="ibs-wmcp-action-button"
                            data-open-tab="developer">

                            <span class="dashicons dashicons-external"></span>
                            <span>Open API Playground</span>
                            <span class="dashicons dashicons-arrow-right-alt2"></span>

                        </button>

                    </div>

                    <!-- INTEGRATION STATUS -->
                    <div class="ibs-wmcp-card">

                        <h3>
                            <span class="dashicons dashicons-networking"></span>
                            Integration Status
                        </h3>

                        <div class="ibs-wmcp-integration-list">

                            <?php foreach ($integrations as $integration) : ?>

                                <div class="ibs-wmcp-integration-row">

                                    <div class="ibs-wmcp-integration-icon">
                                        <span class="dashicons <?php echo esc_attr($integration['icon'] ?? 'dashicons-networking'); ?>"></span>
                                    </div>

                                    <div class="ibs-wmcp-integration-info">

                                        <strong>
                                            <?php echo esc_html($integration['name']); ?>
                                        </strong>

                                        <small>
                                            <?php
                                                            echo esc_html(
                                                                $integration['description']
                                                                ?? $integration['addon_name']
                                                                ?? ''
                                                            );
                                ?>
                                        </small>

                                    </div>

                                    <span class="ibs-wmcp-integration-status <?php echo $integration['active'] ? 'is-active' : 'is-inactive'; ?>">

                                        <?php echo $integration['active'] ? 'Active' : 'Inactive'; ?>

                                    </span>

                                    <div class="ibs-wmcp-integration-action">

                                        <?php if ($integration['active'] && !empty($integration['dashboard_link'])) : ?>

                                            <a href="<?php echo esc_url($integration['dashboard_link']); ?>">
                                                Open Dashboard ↗
                                            </a>

                                        <?php elseif (!empty($integration['action_url'])) : ?>

                                            <a
                                                href="<?php echo esc_url($integration['action_url']); ?>"
                                                target="_blank"
                                                rel="noopener noreferrer"
                                            >
                                                <?php echo esc_html($integration['action_label'] ?: 'Manage Plugins'); ?> ↗
                                            </a>

                                        <?php else : ?>

                                            <a href="<?php echo esc_url(admin_url('plugins.php')); ?>">
                                                Manage Plugins ↗
                                            </a>

                                        <?php endif; ?>

                                    </div>
                                </div>

                            <?php endforeach; ?>

                        </div>

                    </div>

                    <!-- REGISTERED TOOLS -->
                    <div class="ibs-wmcp-card" id="ibs-wmcp-registered-tools">

                        <h3>
                            <span class="dashicons dashicons-admin-tools"></span>
                            Registered Tools (<?php echo esc_html($registered_total); ?>)
                        </h3>

                        <div class="ibs-wmcp-tool-groups">

                            <?php
                                                        $tool_group_labels = array(
                                                            'wordpress' => 'WordPress Tools',
                                                            'woocommerce' => 'WooCommerce Tools',
                                                            'forms' => 'Form Tools',
                                                            'core' => 'Core / System Tools',
                                                        );?>

                            <?php foreach ($tool_group_labels as $group_key => $group_label) : ?>

                                <details class="ibs-wmcp-tool-group">

                                    <summary>

                                        <span>
                                            <?php echo esc_html($group_label); ?>
                                        </span>

                                        <span class="ibs-wmcp-tool-count">
                                            <?php echo esc_html(count($tool_groups[$group_key])); ?> tools
                                        </span>

                                        <span class="dashicons dashicons-arrow-down-alt2"></span>

                                    </summary>

                                    <div class="ibs-wmcp-tool-group-content">

                                        <?php if (!empty($tool_groups[$group_key])) : ?>

                                            <?php foreach ($tool_groups[$group_key] as $tool) : ?>

                                                <div class="ibs-wmcp-tool-detail">

                                                    <div class="ibs-wmcp-developer-tool-name">

                                                        <strong>
                                                            <?php echo esc_html($tool['name'] ?? 'Unnamed Tool'); ?>
                                                        </strong>

                                                        <?php
                                                        $annotations = isset($tool['annotations']) && is_array($tool['annotations'])
                                                            ? $tool['annotations']
                                                            : array();

                                                $is_action_tool =
                                                    (isset($annotations['readOnlyHint']) && $annotations['readOnlyHint'] === false)
                                                    || (!empty($annotations['consequentialHint']));

                                                if ($is_action_tool) {
                                                    $tool_type = 'Action Tool';
                                                    $tool_class = 'is-action';
                                                } elseif (!empty($tool['public'])) {
                                                    $tool_type = 'Public';
                                                    $tool_class = 'is-public';
                                                } else {
                                                    $tool_type = 'Non-public';
                                                    $tool_class = 'is-private';
                                                }
                                                ?>

                                                        <span class="ibs-wmcp-tool-visibility <?php echo esc_attr($tool_class); ?>">
                                                            <?php echo esc_html($tool_type); ?>
                                                        </span>

                                                    </div>

                                                    <small>
                                                        <?php echo esc_html($tool['description'] ?? ''); ?>
                                                    </small>

                                                    <?php
                                                        $tool_source_label = $registered_tool_sources[
                                                            sanitize_key($tool['name'] ?? '')
                                                        ] ?? ''; ?>

                                                        <?php if ($tool_source_label !== '') : ?>

                                                            <span class="ibs-wmcp-tool-source">
                                                                <?php echo esc_html($tool_source_label); ?>
                                                            </span>

                                                        <?php endif; ?>

                                                </div>

                                            <?php endforeach; ?>

                                        <?php else : ?>

                                            <p class="ibs-wmcp-empty-tools">
                                                No tools registered in this group.
                                            </p>

                                        <?php endif; ?>

                                    </div>

                                </details>

                            <?php endforeach; ?>

                        </div>

                    </div>

                </div>

            </section>

            <!-- OTHER FIVE SECTIONS -->
            <?php foreach ($sections as $key => $section) :

                if ($key === 'overview') {
                    continue;
                }

                $descriptions = array(
                    'wordpress' => 'Configure WordPress content and navigation tools.',
                    'woocommerce' => 'Configure product, cart, checkout and store tools.',
                    'integrations' => 'Manage your form plugin integrations.',
                    'developer' => 'Explore registered tools, custom tools and API testing.',
                    'security' => 'Configure rate limits, logging and view Gateway activity.',
                    'active_plugins' => 'Access and manage dashboards of your active WebMCP add-ons.',
                );

                ?>

                <section
                    class="ibs-wmcp-panel <?php echo $active_section === $key ? 'is-visible' : ''; ?>"
                    id="ibs-wmcp-panel-<?php echo esc_attr($key); ?>"
                    role="tabpanel"
                    aria-labelledby="ibs-wmcp-tab-<?php echo esc_attr($key); ?>"
                    data-panel="<?php echo esc_attr($key); ?>"
                    <?php echo $active_section !== $key ? 'hidden' : ''; ?>>

                    <div class="ibs-wmcp-panel-heading">

                        <div>
                            <h2><?php echo esc_html($section['title']); ?></h2>

                            <p>
                                <?php echo esc_html($descriptions[$key]); ?>
                            </p>
                        </div>

                    </div>

                    
                    <?php if ($key === 'wordpress') : ?>

                        <?php if (isset($_GET['wp-tools-saved']) && $_GET['wp-tools-saved'] === '1') : ?>
                            <div class="notice notice-success is-dismissible">
                                <p>WordPress tool settings saved successfully.</p>
                            </div>
                        <?php endif; ?>

                        <div class="ibs-wmcp-card ibs-wmcp-tools-card">

                            <form method="post"
                                action="<?php echo esc_url(admin_url('admin-post.php')); ?>">

                                <input type="hidden"
                                    name="action"
                                    value="ibs_wmcp_preview_save_wp_tools">

                                <?php wp_nonce_field('ibs_wmcp_preview_save_wp_tools'); ?>

                                <div class="ibs-wmcp-tools-enable-row">

                                    <div>
                                        <strong>Enable WordPress Tools</strong>
                                        <small>
                                            Expose WordPress content tools (posts, pages, categories,
                                            navigation, etc.) to AI agents.
                                        </small>
                                    </div>

                                    <div class="ibs-wmcp-master-controls">

                                        <span class="ibs-wmcp-tools-count"
                                            id="ibs-wmcp-wp-tools-count">
                                            <?php echo esc_html(count($enabled_wordpress_tools)); ?>
                                            / <?php echo esc_html(count($wordpress_tools)); ?> enabled
                                        </span>

                                        <label class="ibs-wmcp-toggle">

                                            <input
                                                type="checkbox"
                                                id="ibs-wmcp-wp-tools-master"
                                                <?php checked(!empty($enabled_wordpress_tools)); ?>
                                                aria-label="Enable all WordPress tools"
                                            >

                                            <span class="ibs-wmcp-toggle-slider"></span>

                                        </label>

                                    </div>

                                </div>

                                <div class="ibs-wmcp-tools-list">

                                    <?php foreach ($wordpress_tools as $tool_key => $tool) : ?>

                                        <?php $is_enabled = in_array(
                                            $tool_key,
                                            $saved_wordpress_tools,
                                            true
                                        ); ?>

                                        <label class="ibs-wmcp-tool-setting">

                                            <span class="ibs-wmcp-tool-setting-icon">
                                                <span class="dashicons <?php echo esc_attr($tool['icon']); ?>"></span>
                                            </span>

                                            <span class="ibs-wmcp-tool-setting-info">

                                                <strong>
                                                    <?php echo esc_html($tool['title']); ?>
                                                </strong>

                                                <small>
                                                    <?php echo esc_html($tool['description']); ?>
                                                </small>

                                            </span>

                                            <span class="ibs-wmcp-toggle">

                                                <input
                                                    type="checkbox"
                                                    class="ibs-wmcp-wp-tool-checkbox"
                                                    name="ibs_wmcp_wp_tools[]"
                                                    value="<?php echo esc_attr($tool_key); ?>"
                                                    <?php checked($is_enabled); ?>
                                                >

                                                <span class="ibs-wmcp-toggle-slider"></span>

                                            </span>

                                        </label>

                                    <?php endforeach; ?>

                                </div>

                                <div class="ibs-wmcp-tools-footer">

                                    <span>
                                        Select the tools that AI agents can access.
                                    </span>

                                    <button type="submit" class="ibs-wmcp-primary-button">
                                        <span class="dashicons dashicons-saved"></span>
                                        Save Changes
                                    </button>

                                </div>

                            </form>

                        </div>
                    
                    
                    <?php elseif ($key === 'woocommerce') : ?>

                            <?php
                            $woo_saved = isset($_GET['woo-settings-saved'])
                                && sanitize_text_field(
                                    wp_unslash($_GET['woo-settings-saved'])
                                ) === '1';
                        ?>

                            <?php if ($woo_saved) : ?>
                                <div class="notice notice-success is-dismissible">
                                    <p>WooCommerce settings saved successfully.</p>
                                </div>
                            <?php endif; ?>

                            <?php if (!$woocommerce_available) : ?>
                                <div class="notice notice-warning">
                                    <p>
                                        WooCommerce is not currently active.
                                        Activate WooCommerce to enable these tools.
                                    </p>
                                </div>
                            <?php endif; ?>

                            <div class="ibs-wmcp-card ibs-wmcp-woo-master-card">

                                <form method="post"
                                    action="<?php echo esc_url(admin_url('admin-post.php')); ?>">

                                    <input type="hidden"
                                        name="action"
                                        value="ibs_wmcp_preview_save_woocommerce">

                                    <?php wp_nonce_field('ibs_wmcp_preview_save_woocommerce'); ?>

                                    <div class="ibs-wmcp-woo-master-row">

                                        <div class="ibs-wmcp-woo-master-info">

                                            <strong>Enable WooCommerce</strong>

                                            <small>
                                                Allow AI agents to search products, manage carts
                                                and access store information.
                                            </small>

                                            <span class="ibs-wmcp-woo-tool-total">
                                                12 WooCommerce tools available
                                            </span>

                                        </div>

                                        <label class="ibs-wmcp-toggle">

                                            <input
                                                type="checkbox"
                                                name="ibs_wmcp_enable_woocommerce"
                                                value="1"
                                                <?php checked($woocommerce_enabled); ?>
                                                <?php disabled(!$woocommerce_available); ?>
                                                aria-label="Enable WooCommerce tools"
                                            >

                                            <span class="ibs-wmcp-toggle-slider"></span>

                                        </label>

                                    </div>

                                    <div class="ibs-wmcp-woo-save-row">

                                        <span>
                                            This setting controls all WooCommerce tools.
                                        </span>

                                        <button type="submit" class="ibs-wmcp-primary-button">

                                            <span class="dashicons dashicons-saved"></span>
                                            Save Changes

                                        </button>

                                    </div>

                                </form>

                            </div>

                            <?php if (!$woocommerce_available || !$woocommerce_enabled) : ?>

    <div class="ibs-wmcp-woo-disabled-notice">

        <span class="dashicons dashicons-info-outline"></span>

        <span>
            <?php if (!$woocommerce_available) : ?>

                WooCommerce is not active. Activate WooCommerce to make
                these tools available.

            <?php else : ?>

                WooCommerce tools are currently disabled.
                Enable WooCommerce and save changes to expose these tools
                to AI agents.

            <?php endif; ?>
        </span>

    </div>

<?php endif; ?>

                            <!-- WOOCOMMERCE TOOL GROUPS -->
                            <div class="ibs-wmcp-woo-grid">

                                <?php foreach ($woocommerce_tool_groups as $group_key => $group) : ?>

                                    <div class="ibs-wmcp-card ibs-wmcp-woo-group-card <?php echo ($woocommerce_available && $woocommerce_enabled) ? 'is-enabled' : 'is-disabled'; ?>">

                                        <div class="ibs-wmcp-woo-group-heading">

                                            <h3>
                                                <span class="dashicons <?php echo esc_attr($group['icon']); ?>"></span>

                                                <?php echo esc_html($group['title']); ?>
                                            </h3>

                                            <span class="ibs-wmcp-woo-group-count">
                                                <?php echo esc_html(count($group['tools'])); ?> tools
                                            </span>

                                        </div>

                                        <div class="ibs-wmcp-woo-tool-list">

                                            <?php foreach ($group['tools'] as $tool) : ?>

                                                <div class="ibs-wmcp-woo-tool-row">

                                                    <span class="dashicons <?php
                                                        echo ($woocommerce_available && $woocommerce_enabled)
                                                            ? 'dashicons-yes-alt'
                                                            : 'dashicons-lock';?>">
                                                    </span>

                                                    <div>
                                                        <strong>
                                                            <?php echo esc_html($tool['name']); ?>
                                                        </strong>

                                                        <small>
                                                            <?php echo esc_html($tool['description']); ?>
                                                        </small>
                                                    </div>

                                                </div>

                                            <?php endforeach; ?>

                                        </div>

                                    </div>

                                <?php endforeach; ?>

                            </div>

                    <?php elseif ($key === 'integrations') : ?>    

                        <?php
                            $integration_icons = array(
                                'wpforms' => 'dashicons-feedback',
                                'ninja_forms' => 'dashicons-forms',
                                'gravity_forms' => 'dashicons-feedback',
                                'contact_form_7' => 'dashicons-email-alt',
                            );
                        ?>

                            <?php
                                // Get integrations where the form plugin or WebMCP add-on is installed.
                                $installed_integrations = array_filter(
                                    $integrations,
                                    function ($integration) {
                                        return !empty($integration['parent_installed'])
                                            || !empty($integration['addon_installed']);
                                    }
                                );

                        // Show only installed integrations that are not fully activated.
                        $pending_integrations = array_filter(
                            $installed_integrations,
                            function ($integration) {
                                return empty($integration['active']);
                            }
                        ); ?>
                        <?php if (empty($installed_integrations)) : ?>

                            <!-- No supported plugins installed -->
                            <div class="ibs-wmcp-integration-empty-state">

                                <div class="ibs-wmcp-empty-icon">
                                    <span class="dashicons dashicons-forms"></span>
                                </div>

                                <h3>Connect Your Forms to WebMCP</h3>

                                <p class="ibs-wmcp-empty-description">
                                    No supported form plugins were found on your website.
                                    Install and activate one of the supported form plugins below
                                    to get started.
                                </p>

                                <div class="ibs-wmcp-supported-plugins">

                                    <span class="ibs-wmcp-supported-plugin">WPForms</span>

                                    <span class="ibs-wmcp-supported-plugin">Ninja Forms</span>

                                    <span class="ibs-wmcp-supported-plugin">Gravity Forms</span>

                                    <span class="ibs-wmcp-supported-plugin">Contact Form 7</span>

                                </div>

                                <div class="ibs-wmcp-empty-note">
                                    <span class="dashicons dashicons-info-outline"></span>

                                    <p>
                                        After activating a plugin, install its corresponding WebMCP add-on to enable WebMCP functionality for that plugin.
                                    </p>
                                </div>

                            </div>

                        <?php elseif (empty($pending_integrations)) : ?>

                            <!-- All installed integrations are active -->
                            <div class="ibs-wmcp-all-active">

                                <div class="ibs-wmcp-success-icon">
                                    <span class="dashicons dashicons-yes-alt"></span>
                                </div>

                                <h3>
                                    <?php esc_html_e("You're All Set!", 'ibs-webmcp-gateway'); ?>
                                </h3>

                                <span class="ibs-wmcp-active-badge">
                                    <?php esc_html_e('All Integrations Active', 'ibs-webmcp-gateway'); ?>
                                </span>

                                <p>
                                    <?php esc_html_e(
                                        'All your installed integrations are successfully activated and ready to use with IBS WebMCP Gateway.',
                                        'ibs-webmcp-gateway'
                                    ); ?>
                                </p>

                                <div class="ibs-wmcp-manage-hint">
                                    <span class="dashicons dashicons-layout"></span>
                                    <div>
                                        <strong>
                                            <?php esc_html_e('Manage Your Integrations', 'ibs-webmcp-gateway'); ?>
                                        </strong>
                                        <span>
                                            <?php esc_html_e(
                                                'Visit the Active Plugins section to access individual integration dashboards and manage their settings.',
                                                'ibs-webmcp-gateway'
                                            ); ?>
                                        </span>
                                    </div>
                                </div>

                            </div>

                        <?php else : ?>
                        <div class="ibs-wmcp-integration-grid<?php echo empty($pending_integrations) ? ' show_full_width' : ''; ?>">

                            <?php foreach ($pending_integrations as $integration) : ?>

                                <?php
                                                    $parent_class = $integration['parent_status'] === 'Active'
                                                        ? 'is-active'
                                                        : 'is-inactive';

                                $addon_class = $integration['addon_status'] === 'Active'
                                    ? 'is-active'
                                    : 'is-inactive';
                                ?>

                                <div class="ibs-wmcp-card ibs-wmcp-integration-card">

                                    <!-- CARD HEADER -->
                                    <div class="ibs-wmcp-integration-card-header">

                                        <div class="ibs-wmcp-integration-card-title">

                                            <span class="ibs-wmcp-integration-icon">
                                                <span class="dashicons <?php
                                                    echo esc_attr(
                                                        $integration_icons[$integration['key']] ?? 'dashicons-admin-plugins'
                                                    );
                                ?>"></span>
                                            </span>

                                            <div>
                                                <h3><?php echo esc_html($integration['name']); ?></h3>

                                                <small>
                                                    <?php echo esc_html($integration['addon_name']); ?>
                                                </small>
                                            </div>

                                        </div>

                                        <span class="ibs-wmcp-integration-status <?php echo $integration['active'] ? 'is-active' : 'is-inactive'; ?>">
                                            <?php echo esc_html($integration['status_label']); ?>
                                        </span>

                                    </div>

                                    <!-- PARENT PLUGIN STATUS -->
                                    <div class="ibs-wmcp-integration-detail">

                                        <span>Form Plugin</span>

                                        <span class="ibs-wmcp-plugin-state <?php echo esc_attr($parent_class); ?>">
                                            <span class="ibs-wmcp-state-dot"></span>
                                            <?php echo esc_html($integration['parent_status']); ?>
                                        </span>

                                    </div>

                                    <!-- WEBMCP ADD-ON STATUS -->
                                    <div class="ibs-wmcp-integration-detail">

                                        <span>WebMCP Add-on</span>

                                        <span class="ibs-wmcp-plugin-state <?php echo esc_attr($addon_class); ?>">
                                            <span class="ibs-wmcp-state-dot"></span>
                                            <?php echo esc_html($integration['addon_status']); ?>
                                        </span>

                                    </div>

                                    <!-- ACTION -->
                                    <div class="ibs-wmcp-integration-card-footer">

                                        <?php if ($integration['active'] && !empty($integration['dashboard_link'])) : ?>

                                            <a href="<?php echo esc_url($integration['dashboard_link']); ?>"
                                                class="ibs-wmcp-integration-action-button">

                                                Open Dashboard

                                                <span class="dashicons dashicons-arrow-right-alt2"></span>

                                            </a>

                                        <?php elseif (!$integration['active'] && !empty($integration['action_url'])) : ?>

                                            <a
                                                href="<?php echo esc_url($integration['action_url']); ?>"
                                                class="ibs-wmcp-integration-action-button"
                                                target="_blank"
                                                rel="noopener noreferrer"
                                            >

                                                <?php echo esc_html($integration['action_label']); ?>

                                                <span class="dashicons dashicons-arrow-right-alt2"></span>

                                            </a>

                                        <?php else : ?>

                                            <a href="<?php echo esc_url(admin_url('plugins.php')); ?>"
                                                class="ibs-wmcp-integration-action-button">

                                                Manage Plugins

                                                <span class="dashicons dashicons-arrow-right-alt2"></span>

                                            </a>

                                        <?php endif; ?>

                                    </div>

                                </div>

                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                <?php elseif ($key === 'active_plugins') : ?>

                    <?php
                    $active_plugin_icons = array(
                        'wpforms'        => 'dashicons-feedback',
                        'ninja_forms'    => 'dashicons-forms',
                        'gravity_forms'  => 'dashicons-feedback',
                        'contact_form_7' => 'dashicons-email-alt',
                    );
                    ?>

                    
                        <div class="ibs-wmcp-active-plugins" data-initial-active-plugin="<?php echo esc_attr($selected_active_plugin); ?>">

                            <?php if (!empty($active_plugin_integrations)) : ?>

                                <!-- Active Plugin List -->
                                <div
                                    class="ibs-wmcp-active-plugin-list"
                                    data-active-plugin-list
                                >
                                    <div
                                        class="ibs-wmcp-active-plugin-cards"
                                        role="group"
                                        aria-label="Active WebMCP plugins"
                                    >

                                        <?php foreach ($active_plugin_integrations as $integration) : ?>

                                            <?php
                                            $plugin_key = $integration['key'];

                                            $plugin_icon = $active_plugin_icons[$plugin_key]
                                                ?? 'dashicons-admin-plugins';
                                            ?>

                                            <button
                                                type="button"
                                                class="ibs-wmcp-active-plugin-card"
                                                data-active-plugin="<?php echo esc_attr($plugin_key); ?>"
                                                aria-controls="ibs-wmcp-active-panel-<?php echo esc_attr($plugin_key); ?>"
                                            >

                                                <span class="ibs-wmcp-active-plugin-icon">
                                                    <span class="dashicons <?php echo esc_attr($plugin_icon); ?>"></span>
                                                </span>

                                                <span class="ibs-wmcp-active-plugin-card-content">

                                                    <span class="ibs-wmcp-active-plugin-card-title">
                                                        <?php echo esc_html($integration['addon_name']); ?>
                                                    </span>

                                                    <span class="ibs-wmcp-active-plugin-card-description">
                                                        <?php echo esc_html($integration['name']); ?>
                                                    </span>

                                                </span>

                                                <span class="ibs-wmcp-active-plugin-card-action">
                                                    Open Dashboard
                                                    <span class="dashicons dashicons-arrow-right-alt2"></span>
                                                </span>

                                            </button>

                                        <?php endforeach; ?>

                                    </div>
                                </div>


                            <!-- Selected Plugin Dashboard -->
                            <div class="ibs-wmcp-active-plugin-workspace" data-active-plugin-workspace hidden>

                                <?php foreach ($active_plugin_integrations as $index => $integration) : ?>

                                    <?php
                                    $plugin_key = $integration['key'];

                                    $render_hook = 'ibs_webmcp_gateway_render_'
                                        . $plugin_key
                                        . '_dashboard';

                                    $plugin_icon = $active_plugin_icons[$plugin_key] ?? 'dashicons-admin-plugins';
                                    ?>

                                    <section
                                        class="ibs-wmcp-active-plugin-panel"
                                        id="ibs-wmcp-active-panel-<?php echo esc_attr($plugin_key); ?>"
                                        data-active-plugin-panel="<?php echo esc_attr($plugin_key); ?>"
                                        hidden
                                    >

                                        <button
                                            type="button"
                                            class="ibs-wmcp-back-to-active-plugins"
                                            data-back-to-active-plugins
                                        >
                                            <span class="dashicons dashicons-arrow-left-alt2"></span>
                                            Back to Active Plugins
                                        </button>

                                        <div class="ibs-wmcp-active-plugin-dashboard">

                                            <?php if (has_action($render_hook)) : ?>

                                                <?php do_action($render_hook); ?>

                                            <?php else :

                                                $plugin_file = $integration['plugin_file'] ?? '';
                                                $update_plugins = get_site_transient('update_plugins');

                                                $update_available = (
                                                    ! empty($plugin_file) &&
                                                    isset($update_plugins->response[$plugin_file])
                                                );

                                                $can_update = current_user_can('update_plugins');

                                                $update_url = '';

                                                if ($update_available && $can_update) {
                                                    $update_url = wp_nonce_url(
                                                        self_admin_url(
                                                            'update.php?action=upgrade-plugin&plugin=' . rawurlencode($plugin_file)
                                                        ),
                                                        'upgrade-plugin_' . $plugin_file
                                                    );
                                                } ?>

                                                    <div class="ibs-wmcp-plugin-update-notice">

                                                        <div class="ibs-wmcp-update-icon">
                                                            <span class="dashicons dashicons-update"></span>
                                                        </div>

                                                        <h3>
                                                            <?php esc_html_e('Update Required to Access Dashboard', 'ibs-webmcp-gateway'); ?>
                                                        </h3>

                                                        <p>
                                                            <?php
                                                                                                            printf(
                                                                                                                esc_html__(
                                                                                                                    'The installed version of %s does not support the latest Gateway dashboard. Update the add-on to access its dashboard and WebMCP integration features.',
                                                                                                                    'ibs-webmcp-gateway'
                                                                                                                ),
                                                                                                                esc_html($integration['addon_name'])
                                                                                                            );
                                                ?>
                                                        </p>

                                                        <?php if ($update_available && $can_update) : ?>

                                                            <div class="ibs-wmcp-update-status">
                                                                <span class="dashicons dashicons-info-outline"></span>
                                                                <?php esc_html_e('A plugin update is available.', 'ibs-webmcp-gateway'); ?>
                                                            </div>

                                                            <a href="<?php echo esc_url($update_url); ?>"
                                                            class="button button-primary ibs-wmcp-update-button">
                                                                <span class="dashicons dashicons-update"></span>
                                                                <?php esc_html_e('Update Plugin', 'ibs-webmcp-gateway'); ?>
                                                            </a>

                                                        <?php elseif (!$can_update) : ?>

                                                            <p class="ibs-wmcp-update-hint">
                                                                <?php esc_html_e('You need administrator permissions to update this plugin.', 'ibs-webmcp-gateway'); ?>
                                                            </p>

                                                        <?php else : ?>

                                                            <a href="<?php echo esc_url(admin_url('update-core.php')); ?>"
                                                            class="button button-secondary ibs-wmcp-update-button">
                                                                <?php esc_html_e('Check for Updates', 'ibs-webmcp-gateway'); ?>
                                                            </a>

                                                        <?php endif; ?>

                                                    </div>

                                                <?php endif; ?>

                                        </div>

                                    </section>

                                <?php endforeach; ?>

                            </div>

                        <?php else : ?>

                        <div class="ibs-wmcp-integration-empty-state">

                            <div class="ibs-wmcp-empty-icon">
                                <span class="dashicons dashicons-admin-plugins"></span>
                            </div>

                            <h3>No Active Integrations</h3>

                            <p class="ibs-wmcp-empty-description">
                                No WebMCP integrations are currently active on your website.
                                Activate a supported WebMCP add-on to access and manage
                                its dashboard here.
                            </p>

                            <div class="ibs-wmcp-empty-note">
                                <span class="dashicons dashicons-info-outline"></span>

                                <p>
                                    Visit the Integrations section to install or activate
                                    supported WebMCP add-ons.
                                </p>
                            </div>

                        </div>

                    <?php endif; ?>

                    </div>   

                    
                    <?php elseif ($key === 'developer') : ?>

                        <div class="ibs-wmcp-developer-grid">

                            <!-- REGISTERED TOOLS -->
                            <div class="ibs-wmcp-card ibs-wmcp-developer-tools-card">

                                <div class="ibs-wmcp-developer-card-heading">

                                    <div>
                                        <h3>
                                            <span class="dashicons dashicons-editor-code"></span>
                                            Registered Tools (<?php echo esc_html($registered_total); ?>)
                                        </h3>

                                        <p>
                                            Explore tools currently registered with the Gateway.
                                        </p>
                                    </div>

                                </div>

                                <div class="ibs-wmcp-tool-groups">

                                    <?php foreach ($developer_tool_groups as $group) : ?>

                                        <details class="ibs-wmcp-tool-group">

                                            <summary>

                                                <span>
                                                    <?php echo esc_html($group['title']); ?>
                                                </span>

                                                <span class="ibs-wmcp-tool-count">
                                                    <?php echo esc_html(count($group['tools'])); ?> tools
                                                </span>

                                                <span class="dashicons dashicons-arrow-down-alt2"></span>

                                            </summary>

                                            <div class="ibs-wmcp-tool-group-content">

                                                <?php if (!empty($group['tools'])) : ?>

                                                    <?php foreach ($group['tools'] as $tool) : ?>

                                                        <div class="ibs-wmcp-tool-detail">

                                                            <div class="ibs-wmcp-developer-tool-name">
                                                                <strong>
                                                                    <?php echo esc_html($tool['name'] ?? 'Unnamed Tool'); ?>
                                                                </strong>

                                                                <?php
                                                                                            $annotations = isset($tool['annotations']) && is_array($tool['annotations'])
                                                ? $tool['annotations']
                                                : array();

                                                        $is_action_tool =
                                                            (isset($annotations['readOnlyHint']) && $annotations['readOnlyHint'] === false)
                                                            || (!empty($annotations['consequentialHint']));

                                                        if ($is_action_tool) {
                                                            $tool_type = 'Action Tool';
                                                            $tool_class = 'is-action';
                                                        } elseif (!empty($tool['public'])) {
                                                            $tool_type = 'Public';
                                                            $tool_class = 'is-public';
                                                        } else {
                                                            $tool_type = 'Non-public';
                                                            $tool_class = 'is-private';
                                                        }
                                                        ?>

                                                                    <span class="ibs-wmcp-tool-visibility <?php echo esc_attr($tool_class); ?>">
                                                                        <?php echo esc_html($tool_type); ?>
                                                                    </span>
                                                            </div>

                                                            <small>
                                                                <?php echo esc_html($tool['description'] ?? ''); ?>
                                                            </small>

                                                            <?php
                                                                $tool_source_label = $registered_tool_sources[
                                                                    sanitize_key($tool['name'] ?? '')
                                                                ] ?? ''; ?>

                                                                <?php if ($tool_source_label !== '') : ?>

                                                                    <span class="ibs-wmcp-tool-source">
                                                                        <?php echo esc_html($tool_source_label); ?>
                                                                    </span>

                                                                <?php endif; ?>

                                                        </div>

                                                    <?php endforeach; ?>

                                                <?php else : ?>

                                                    <p class="ibs-wmcp-empty-tools">
                                                        No tools registered in this group.
                                                    </p>

                                                <?php endif; ?>

                                            </div>

                                        </details>

                                    <?php endforeach; ?>

                                </div>

                            </div>

                            <!-- REGISTER CUSTOM TOOLS -->
                            <div class="ibs-wmcp-card ibs-wmcp-custom-tool-card">

                                <div class="ibs-wmcp-developer-card-heading">

                                    <div>
                                        <h3>
                                            <span class="dashicons dashicons-admin-tools"></span>
                                            Register Custom Tools
                                        </h3>

                                        <p>
                                            Add custom tools to your theme's functions.php
                                            or a custom plugin.
                                        </p>
                                    </div>

                                    <button
                                        type="button"
                                        class="ibs-wmcp-copy-button ibs-wmcp-copy-code-button"
                                        data-copy="<?php echo esc_attr($custom_tool_code); ?>"
                                        aria-label="Copy custom tool registration code"
                                        title="Copy Code">

                                        <span class="dashicons dashicons-admin-page"></span>
                                        Copy Code

                                    </button>

                                </div>

                                <div class="ibs-wmcp-custom-code-container">

                                    <pre><code><?php echo esc_html($custom_tool_code); ?></code></pre>

                                </div>

                            </div>

                        </div>

                    
                        <!-- API PLAYGROUND -->
                        <div class="ibs-wmcp-card ibs-wmcp-api-playground">

                        <div class="ibs-wmcp-developer-card-heading">

                            <div>
                                <h3>
                                    <span class="dashicons dashicons-rest-api"></span>
                                    <?php echo esc_html($gateway_name); ?> API Playground
                                </h3>

                                <p>
                                    Execute API requests directly from this interface
                                    to test your registered tools.
                                </p>
                            </div>

                            <span class="ibs-wmcp-api-badge">
                                REST API
                            </span>

                        </div>

                        <!-- PLAYGROUND TABS -->
                        <div class="ibs-wmcp-playground-tabs" role="tablist">

                            <button type="button"
                                class="ibs-wmcp-playground-tab is-active"
                                data-playground="manifest"
                                aria-selected="true">
                                Manifest
                            </button>

                            <button type="button"
                                class="ibs-wmcp-playground-tab"
                                data-playground="site-info"
                                aria-selected="false">
                                Site Info
                            </button>

                            <button type="button"
                                class="ibs-wmcp-playground-tab"
                                data-playground="search-posts"
                                aria-selected="false">
                                Search Posts
                            </button>

                            <button type="button"
                                class="ibs-wmcp-playground-tab"
                                data-playground="categories"
                                aria-selected="false">
                                Categories
                            </button>

                            <button type="button"
                                class="ibs-wmcp-playground-tab"
                                data-playground="search-products"
                                aria-selected="false">
                                Search Products
                            </button>

                        </div>

                        <div class="ibs-wmcp-playground-workspace"
                            data-manifest-url="<?php echo esc_url($playground_manifest_url); ?>"
                            data-tools-url="<?php echo esc_url($playground_tools_url); ?>"
                            data-execute-url="<?php echo esc_url($playground_execute_url); ?>"
                            data-rest-nonce="<?php echo esc_attr($playground_rest_nonce); ?>">

                            <?php
                                $playground_examples = array(

                                    'manifest' => array(
                                        'title' => sprintf('Retrieve %s Manifest', $gateway_name),
                                        'description' => sprintf(
                                            'Fetch all tools currently exposed by %s.',
                                            $gateway_name
                                        ),
                                        'method' => 'GET',
                                        'endpoint' => 'manifest',
                                        'tool' => '',
                                        'params' => array(),
                                    ),

                                    'site-info' => array(
                                        'title' => 'Get Site Information',
                                        'description' => 'Return basic site metadata, including name, URL and language.',
                                        'method' => 'POST',
                                        'endpoint' => 'execute',
                                        'tool' => 'get_site_info',
                                        'params' => new stdClass(),
                                    ),

                                    'search-posts' => array(
                                        'title' => 'Search Posts',
                                        'description' => 'Search WordPress posts and pages by keyword.',
                                        'method' => 'POST',
                                        'endpoint' => 'execute',
                                        'tool' => 'search_posts',
                                        'params' => array(
                                            'query' => 'wordpress',
                                            'post_type' => 'post',
                                            'per_page' => 5,
                                            'page' => 1,
                                        ),
                                    ),

                                    'categories' => array(
                                        'title' => 'Get Categories',
                                        'description' => 'Retrieve WordPress categories with their slugs and post counts.',
                                        'method' => 'POST',
                                        'endpoint' => 'execute',
                                        'tool' => 'get_categories',
                                        'params' => array(
                                            'per_page' => 10,
                                            'page' => 1,
                                        ),
                                    ),

                                    'search-products' => array(
                                        'title' => 'Search WooCommerce Products',
                                        'description' => 'Search WooCommerce products and return product details.',
                                        'method' => 'POST',
                                        'endpoint' => 'execute',
                                        'tool' => 'wc_search_products',
                                        'params' => array(
                                            'query' => 'shirt',
                                            'per_page' => 5,
                                            'page' => 1,
                                        ),
                                    ),

                                ); ?>

                            <?php foreach ($playground_examples as $example_key => $example) : ?>

                                <div class="ibs-wmcp-playground-panel"
                                    data-playground-panel="<?php echo esc_attr($example_key); ?>"
                                    <?php echo $example_key !== 'manifest' ? 'hidden' : ''; ?>>

                                    <div class="ibs-wmcp-playground-description">
                                        <strong><?php echo esc_html($example['title']); ?></strong>
                                        <p><?php echo esc_html($example['description']); ?></p>
                                    </div>

                                    <div class="ibs-wmcp-playground-request">

                                        <div class="ibs-wmcp-request-heading">

                                            <span class="ibs-wmcp-method <?php echo strtolower($example['method']) === 'get' ? 'is-get' : 'is-post'; ?>">
                                                <?php echo esc_html($example['method']); ?>
                                            </span>

                                            <code>
                                                <?php
                                                echo esc_html(
                                                    $playground_urls = $example['endpoint'] === 'manifest'
                                                        ? $playground_manifest_url
                                                        : $playground_execute_url
                                                ); ?>
                                            </code>

                                        </div>

                                        <?php if ($example['method'] === 'POST') : ?>

                                            <label class="ibs-wmcp-params-label">
                                                Request Parameters (JSON)
                                            </label>

                                            <textarea
                                                class="ibs-wmcp-playground-params"
                                                rows="5"
                                                spellcheck="false"><?php
                                    echo esc_textarea(
                                        wp_json_encode(
                                            array(
                                                'tool' => $example['tool'],
                                                'params' => $example['params'],
                                            ),
                                            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
                                        )
                                    );
                                            ?></textarea>

                                        <?php else : ?>

                                            <div class="ibs-wmcp-request-note">
                                                No request body is required for this GET request.
                                            </div>

                                        <?php endif; ?>

                                        <button type="button"
                                            class="ibs-wmcp-primary-button ibs-wmcp-run-api"
                                            data-example="<?php echo esc_attr($example_key); ?>">

                                            <span class="dashicons dashicons-controls-play"></span>
                                            Run Request

                                        </button>

                                    </div>

                                    <div class="ibs-wmcp-response-container">

                                        <div class="ibs-wmcp-response-heading">
                                            <strong>API Response</strong>
                                            <span class="ibs-wmcp-response-status">Not executed</span>
                                        </div>

                                        <pre class="ibs-wmcp-api-result">Run the request to see the API response.</pre>

                                    </div>


                                    <div class="ibs-wmcp-code-examples">

                                        <!-- CURL EXAMPLE -->
                                        <div class="ibs-wmcp-code-card">

                                            <div class="ibs-wmcp-code-header">
                                                <strong>CURL</strong>

                                                <button type="button"
                                                    class="ibs-wmcp-code-copy"
                                                    data-copy-snippet="curl">

                                                    <span class="dashicons dashicons-admin-page"></span>
                                                    Copy
                                                </button>
                                            </div>

                                            <pre><code class="ibs-wmcp-curl-snippet">Preparing cURL example...</code></pre>

                                        </div>

                                        <!-- JAVASCRIPT EXAMPLE -->
                                        <div class="ibs-wmcp-code-card">

                                            <div class="ibs-wmcp-code-header">
                                                <strong>JAVASCRIPT</strong>

                                                <button type="button"
                                                    class="ibs-wmcp-code-copy"
                                                    data-copy-snippet="javascript">

                                                    <span class="dashicons dashicons-admin-page"></span>
                                                    Copy
                                                </button>
                                            </div>

                                            <pre><code class="ibs-wmcp-js-snippet">Preparing JavaScript example...</code></pre>

                                        </div>

                                    </div>


                                </div>

                            <?php endforeach; ?>

                        </div>

                    </div>


<?php elseif ($key === 'security') : ?>

    <?php
    $security_saved = isset($_GET['security-settings-saved'])
        && sanitize_text_field(
            wp_unslash($_GET['security-settings-saved'])
        ) === '1';

    $logs_cleared = isset($_GET['logs-cleared'])
        && sanitize_text_field(
            wp_unslash($_GET['logs-cleared'])
        ) === '1';
    ?>

    <?php if ($security_saved) : ?>
        <div class="notice notice-success is-dismissible">
            <p>Security settings saved successfully.</p>
        </div>
    <?php endif; ?>

    <?php if ($logs_cleared) : ?>
        <div class="notice notice-success is-dismissible">
            <p>Gateway logs cleared successfully.</p>
        </div>
    <?php endif; ?>

    <!-- SECURITY SETTINGS AND LOG INFORMATION -->

    <div class="ibs-wmcp-security-grid">

        <!-- SECURITY SETTINGS -->
        <div class="ibs-wmcp-card ibs-wmcp-security-card">

            <h3>
                <span class="dashicons dashicons-shield"></span>
                Security Settings
            </h3>

            <form method="post"
                action="<?php echo esc_url(admin_url('admin-post.php')); ?>">

                <input type="hidden"
                    name="action"
                    value="ibs_wmcp_preview_save_security">

                <?php wp_nonce_field('ibs_wmcp_preview_save_security'); ?>

                <!-- ENABLE LOGGING -->

                <div class="ibs-wmcp-security-setting-row">

                    <div>
                        <strong>Enable Logging for <?php echo esc_html($gateway_name); ?></strong>

                        <small>
                            When enabled, Gateway activity will be recorded
                            in the log file.
                        </small>
                    </div>

                    <label class="ibs-wmcp-toggle">

                        <input
                            type="checkbox"
                            name="ibs_wmcp_enable_logs"
                            value="1"
                            <?php checked($security_logs_enabled); ?>
                            aria-label="Enable Gateway logging">

                        <span class="ibs-wmcp-toggle-slider"></span>

                    </label>

                </div>

                <!-- RATE LIMIT -->

                <div class="ibs-wmcp-security-field">

                    <label for="ibs-wmcp-rate-limit">
                        Rate Limit (calls)
                    </label>

                    <input
                        type="number"
                        id="ibs-wmcp-rate-limit"
                        name="ibs_wmcp_rate_limit"
                        min="1"
                        max="100000"
                        step="1"
                        value="<?php echo esc_attr($security_rate_limit); ?>"
                        required>

                    <small>
                        Maximum number of API calls allowed within the
                        configured time window.
                    </small>

                </div>

                <!-- RATE WINDOW -->

                <div class="ibs-wmcp-security-field">

                    <label for="ibs-wmcp-rate-window">
                        Rate Window (seconds)
                    </label>

                    <input
                        type="number"
                        id="ibs-wmcp-rate-window"
                        name="ibs_wmcp_rate_window"
                        min="1"
                        max="86400"
                        step="1"
                        value="<?php echo esc_attr($security_rate_window); ?>"
                        required>

                    <small>
                        Time window in seconds for the rate limiter.
                    </small>

                </div>

                <div class="ibs-wmcp-security-save">

                    <button type="submit" class="ibs-wmcp-primary-button">

                        <span class="dashicons dashicons-saved"></span>
                        Save Changes

                    </button>

                </div>

            </form>

        </div>

        <!-- LOG INFORMATION -->
        <div class="ibs-wmcp-card ibs-wmcp-log-info-card">

            <h3>
                <span class="dashicons dashicons-media-text"></span>
                Log Information
            </h3>

            <div class="ibs-wmcp-log-info-row">

                <strong>Log File</strong>

                <code>
                    <?php echo esc_html($security_log_display_path); ?>
                </code>

            </div>

            <div class="ibs-wmcp-log-info-row">

                <strong>Log Size</strong>

                <span>
                    <?php echo esc_html($security_log_size); ?>
                </span>

            </div>

            <div class="ibs-wmcp-log-info-row">

                <strong>Last Updated</strong>

                <span>
                    <?php echo esc_html($security_log_updated); ?>
                </span>

            </div>

            <div class="ibs-wmcp-log-actions">

                <!-- DOWNLOAD LOG -->
                <form method="post"
                    action="<?php echo esc_url(admin_url('admin-post.php')); ?>">

                    <input type="hidden"
                        name="action"
                        value="ibs_wmcp_preview_download_logs">

                    <?php wp_nonce_field('ibs_wmcp_preview_download_logs'); ?>

                    <button type="submit"
                        class="ibs-wmcp-log-download-button"
                        <?php disabled(!$security_log_exists); ?>>

                        <span class="dashicons dashicons-download"></span>
                        Download Log

                    </button>

                </form>

                <!-- CLEAR LOGS -->
                <form method="post"
                    action="<?php echo esc_url(admin_url('admin-post.php')); ?>"
                    data-confirm-clear-logs>

                    <input type="hidden"
                        name="action"
                        value="ibs_wmcp_preview_clear_logs">

                    <?php wp_nonce_field('ibs_wmcp_preview_clear_logs'); ?>

                    <button type="submit"
                        class="ibs-wmcp-log-clear-button"
                        <?php disabled(!$security_log_exists || !is_writable($security_log_file)); ?>>

                        <span class="dashicons dashicons-trash"></span>
                        Clear Logs

                    </button>

                </form>

            </div>

        </div>

    </div>

    <!-- GATEWAY ACTIVITY TABLE -->

    <div class="ibs-wmcp-card ibs-wmcp-gateway-log-card">

        <div class="ibs-wmcp-log-table-heading">

            <div>
                <h3>
                    <span class="dashicons dashicons-list-view"></span>
                    <?php echo esc_html($gateway_name); ?> Logs
                </h3>

                <p>
                    Recent Gateway activity and recorded events.
                </p>
            </div>

            <span class="ibs-wmcp-log-record-count">
                <?php echo esc_html(count($security_log_entries)); ?>
                recent entries
            </span>

        </div>

        <div class="ibs-wmcp-log-table-wrapper">

            <table class="ibs-wmcp-log-table">

                <thead>
                    <tr>
                        <th>Time</th>
                        <th>Type</th>
                        <th>Message</th>
                    </tr>
                </thead>

                <tbody>

                    <?php if (!empty($security_log_entries)) : ?>

                        <?php foreach ($security_log_entries as $entry) : ?>

                            <?php
                            $log_type_class = sanitize_html_class(
                                'is-' . strtolower($entry['type'])
                            );
                            ?>

                            <tr>

                                <td>
                                    <?php echo esc_html($entry['time']); ?>
                                </td>

                                <td>
                                    <span class="ibs-wmcp-log-type <?php echo esc_attr($log_type_class); ?>">
                                        <?php echo esc_html($entry['type']); ?>
                                    </span>
                                </td>

                                <td>
                                    <?php echo esc_html($entry['message']); ?>
                                </td>

                            </tr>

                        <?php endforeach; ?>

                    <?php else : ?>

                        <tr>
                            <td colspan="3" class="ibs-wmcp-no-logs">
                                No Gateway log entries are available.
                            </td>
                        </tr>

                    <?php endif; ?>

                </tbody>

            </table>

        </div>

    </div>

                                

                    <?php else : ?>
                            <div class="ibs-wmcp-card ibs-wmcp-module-card">

                                <span class="dashicons <?php echo esc_attr($section['icon']); ?>"></span>

                                <div>
                                    <h3><?php echo esc_html($section['title']); ?></h3>

                                    <p>
                                        This section will be connected to the existing
                                        Gateway functionality in the next development steps.
                                    </p>

                                    <span class="ibs-wmcp-coming-soon">
                                        Interface ready for development
                                    </span>
                                </div>

                            </div>
                    <?php endif; ?>


                </section>

            <?php endforeach; ?>



        </main>

    </div>

</div>

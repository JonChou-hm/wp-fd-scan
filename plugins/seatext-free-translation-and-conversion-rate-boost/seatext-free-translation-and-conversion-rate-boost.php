<?php
/*
Plugin Name: SEATEXT FREE Translation and Conversion Rate Boost
Description: 🌎 100% Free AI translation | 🤖 AI imporove converison rate 35% | 🛡️ Smart GDPR cookies  | 🎯 AI for Google ADs
Version: 4.0.4
Author: Seatext.com
License: GPLv2 or later
License URI: http://www.gnu.org/licenses/gpl-2.0.html

*/

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

// Function to log messages to the database new format
function seatext_log($message) { 
    global $wpdb;
    $table_name = $wpdb->prefix . 'seatext_log';
    
    // Create the table if it doesn't exist
    if($wpdb->get_var("SHOW TABLES LIKE '$table_name'") != $table_name) {
        $charset_collate = $wpdb->get_charset_collate();
        $sql = "CREATE TABLE $table_name (
            id mediumint(9) NOT NULL AUTO_INCREMENT,
            time datetime DEFAULT '0000-00-00 00:00:00' NOT NULL,
            message text NOT NULL,
            PRIMARY KEY  (id)
        ) $charset_collate;";
        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        dbDelta($sql);
        
        if($wpdb->get_var("SHOW TABLES LIKE '$table_name'") != $table_name) {
            seatext_log('Failed to create log table');
            return;
        }
    }

    $wpdb->insert(
        $table_name,
        array(
            'time' => current_time('mysql'),
            'message' => $message
        )
    );
}

// Function to get the Seatext log from the database. we dont use it but we will use later
function seatext_get_log() {
    if (!current_user_can('manage_options')) {
        return __('Access denied', 'seatext');
    }

    global $wpdb;
    $table_name = $wpdb->prefix . 'seatext_log';

    $results = $wpdb->get_results("SELECT time, message FROM $table_name ORDER BY time DESC LIMIT 100");

    if (empty($results)) {
        return __("No log entries found", 'seatext');
    }

    $log = "";
    foreach ($results as $row) {
        $log .= sprintf("[%s] %s\n", $row->time, $row->message);
    }

    return $log;
}

// Activation hook remade
register_activation_hook(__FILE__, 'seatext_activate');

function seatext_activate() {
    global $wpdb;
    $table_name = $wpdb->prefix . 'seatext_log';
    $charset_collate = $wpdb->get_charset_collate();
    $sql = "CREATE TABLE IF NOT EXISTS $table_name (
        id mediumint(9) NOT NULL AUTO_INCREMENT,
        time datetime DEFAULT '0000-00-00 00:00:00' NOT NULL,
        message text NOT NULL,
        PRIMARY KEY  (id)
    ) $charset_collate;";
    require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
    dbDelta($sql);

    try {
        $existing_id = get_option('seatext_id');
        if ($existing_id) {
            seatext_log('Existing Seatext ID found: ' . $existing_id);
            return;
        }

        $site_url = get_site_url();
        $admin_email = get_option('admin_email');

        if ($site_url && $admin_email) {
            seatext_log('Generating ID from site URL and admin email');
            $seatext_id = 'wordpress_' . seatext_generate_url_safe_id_from_data($site_url . $admin_email);
        } else {
            seatext_log('Generating random ID');
            $seatext_id = 'wordpress_' . seatext_generate_url_safe_id(16);
        }

        seatext_log('Generated ID: ' . $seatext_id);

        update_option('seatext_id', $seatext_id);
        seatext_log('ID saved to options');

        seatext_log('Activation completed successfully');
    } catch (Exception $e) {
        seatext_log('Activation error: ' . $e->getMessage());
    }
}

// Function to generate a URL-safe ID from data (e.g., site URL and admin email)
function seatext_generate_url_safe_id_from_data($data) {
    seatext_log('Generating URL-safe ID from data');
    return substr(preg_replace('/[^a-zA-Z0-9]/', '', base64_encode(md5($data))), 0, 16); 
}

// Function to generate a random URL-safe ID starting with "wordpress-"
function seatext_generate_url_safe_id($length = 16) {
    seatext_log('Generating random URL-safe ID');
    $prefix = 'wordpress';
    $characters = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
    $id = $prefix;
    $random_length = $length - strlen($prefix);
    for ($i = 0; $i < $random_length; $i++) {
        $id .= $characters[wp_rand(0, strlen($characters) - 1)];
    }
    return $id;
}

// Fallback activation check
add_action('plugins_loaded', 'seatext_check_activation');

function seatext_check_activation() {
    if (!get_option('seatext_activated')) {
        seatext_activate();
        update_option('seatext_activated', true);
    }
}

// Uninstall hook
function seatext_uninstall() {
    // Remove only the 'seatext_activated' option
    delete_option('seatext_activated');

    // Log the uninstallation (since we're keeping the log table)
    seatext_log('Plugin uninstalled');

    // Any other cleanup code... as if user will reinstall seatext we need ot be sure that id stay not changed. This is needed as we keep trasnlations on our server, and user may not want to delete  link to them if he reinstalls plugin.
}

register_uninstall_hook(__FILE__, 'seatext_uninstall');




// Remove duplicate function and consolidate into one clean version
function seatext_enqueue_scripts() {
    if (is_admin() || is_customize_preview()) {
        return;
    }

    $seatext_id = get_option('seatext_id', '');
    if (empty($seatext_id)) {
        return;
    }

    // Add a random cache-busting parameter
    $cache_buster = wp_rand(10000, 99999);
    
    // Register and enqueue the AJAX script with cache-busting parameter
    wp_enqueue_script(
        'seatext-id-script', 
        admin_url('admin-ajax.php') . '?action=seatext_id&nocache=' . $cache_buster, 
        array(), 
        null, 
        true
    );

    // Data for wp_localize_script (keep for compatibility)
    $script_data = array(
        'seatextId' => esc_js($seatext_id),
        'url' => esc_url(home_url('/')),
        'device' => wp_is_mobile() ? 'mobile' : 'desktop',
        'time' => esc_js(current_time('mysql', 1)),
        'lang' => esc_js(get_bloginfo('language')),
        'tz' => esc_js(get_option('timezone_string')),
        'ref' => esc_js(wp_get_referer()),
        'debug' => WP_DEBUG ? 'true' : 'false'
    );
    wp_localize_script('seatext-id-script', 'seatextData', $script_data);
}

// Single AJAX handler function
function seatext_id_script() {
    $seatext_id = get_option('seatext_id', '');
    
    // Set no-cache headers
    nocache_headers();
    header('Content-Type: application/javascript');
    
    echo <<<EOT
// Seatext.com JS script code
const seatext_preloader_active = "active";
const seatextId = "{$seatext_id}";

document.addEventListener('DOMContentLoaded', function() {
    window.globalSeatextID = seatextId;
    window.seatextId = seatextId;
    
    const uniqueUrl = encodeURIComponent(window.location.href),
        uniqueDevice = /mobile|android|iphone|ipad|phone|tablet|opera mini|iemobile/.test(navigator.userAgent.toLowerCase()) ? 'mobile' : 'desktop',
        uniqueTime = new Date().toISOString(),
        uniqueLang = navigator.language || navigator.userLanguage,
        uniqueTz = new Date().getTimezoneOffset(),
        uniqueRef = encodeURIComponent(document.referrer),
        uniqueScriptUrl = 'https://login.seatext.com/seatext.js?id=' + seatextId + 
            '&url=' + uniqueUrl + 
            '&device=' + uniqueDevice + 
            '&time=' + uniqueTime + 
            '&lang=' + uniqueLang + 
            '&tz=' + uniqueTz + 
            '&ref=' + uniqueRef + 
            '&nocache=' + Math.random();

    let scanInterval;

    function seatext_preloader_scanAndModifyDOM() {
        const walker = document.createTreeWalker(
            document.body,
            NodeFilter.SHOW_TEXT,
            null
        );
        
        let node;
        while (node = walker.nextNode()) {
            const textModifiers = {
                'seatextdont': 'data-seatextdont',
                'seatextonly': 'data-seatextonly',
                'seatexttranslateoff': 'data-seatexttranslateoff',
                'seatextconversion': 'data-seatextconversion'
            };

            for (const [textMarker, attribute] of Object.entries(textModifiers)) {
                if (node.textContent.includes(textMarker)) {
                    node.textContent = node.textContent.replace(new RegExp(textMarker, 'g'), '').trim();
                    if (node.parentElement) {
                        node.parentElement.setAttribute(attribute, "true");
                    }
                }
            }
        }
    }

    // Initial scan
    seatext_preloader_scanAndModifyDOM();
    
    // Continuous scanning
    scanInterval = setInterval(seatext_preloader_scanAndModifyDOM, 100);

    // Load the main Seatext script
    const scriptElement = document.createElement('script');
    scriptElement.async = true;
    scriptElement.src = uniqueScriptUrl;
    
    scriptElement.onload = function() {
        clearInterval(scanInterval);
    };

    (document.head || document.documentElement).appendChild(scriptElement);
});
EOT;
    exit;
}

// Fallback function
function seatext_inline_fallback() {
    $cache_buster = wp_rand(10000, 99999);
    echo "<script>
        if (typeof seatextData === 'undefined') {
            var ajaxScript = document.createElement('script');
            ajaxScript.src = '" . esc_url(admin_url('admin-ajax.php') . '?action=seatext_id&nocache=' . $cache_buster) . "';
            document.body.appendChild(ajaxScript);
        }
    </script>";
}

// AJAX actions
add_action('wp_ajax_nopriv_seatext_id', 'seatext_id_script');
add_action('wp_ajax_seatext_id', 'seatext_id_script');

// WordPress hooks (remove duplicates)
add_action('wp_enqueue_scripts', 'seatext_enqueue_scripts', 999);
add_action('wp_footer', 'seatext_enqueue_scripts', 999);
add_action('wp_footer', 'seatext_inline_fallback', 9999);

// WooCommerce hooks
add_action('woocommerce_after_main_content', 'seatext_enqueue_scripts', 999);
add_action('woocommerce_before_main_content', 'seatext_enqueue_scripts', 999);

// Page builder hooks
add_action('elementor/frontend/after_enqueue_scripts', 'seatext_enqueue_scripts', 999);
add_action('elementor/frontend/before_enqueue_scripts', 'seatext_enqueue_scripts', 999);

// Add settings link on plugin page
function seatext_settings_link($links) {
    $settings_link = '<a href="' . esc_url(admin_url('admin.php?page=seatext-settings')) . '">' . 
        esc_html__('Settings', 'seatext') . '</a>';
    array_unshift($links, $settings_link);
    return $links;
}

$plugin = plugin_basename(__FILE__);
add_filter("plugin_action_links_$plugin", 'seatext_settings_link');

// Add admin menu
function seatext_add_admin_menu() {
    add_menu_page(
        __('Seatext AI Settings', 'seatext'),
        __('Seatext AI', 'seatext'),
        'manage_options',
        'seatext-settings',
        'seatext_render_settings_page',
        'dashicons-translation'
    );
}
add_action('admin_menu', 'seatext_add_admin_menu');

// Deactivation hook
register_deactivation_hook(__FILE__, 'seatext_deactivate');

// Load text domain for translations
function seatext_load_textdomain() {
    load_plugin_textdomain('seatext', false, dirname(plugin_basename(__FILE__)) . '/languages');
}

add_action('plugins_loaded', 'seatext_load_textdomain');


function seatext_deactivate() {
    seatext_log('Plugin deactivated');
    delete_option('seatext_activated');
}

function seatext_admin_enqueue_scripts($hook) {
    if ('toplevel_page_seatext-settings' !== $hook) {
        return;
    }
    wp_enqueue_style('seatext-admin-style', plugins_url('css/admin-style.css', __FILE__));
    wp_enqueue_script('seatext-admin-script');
}
add_action('admin_enqueue_scripts', 'seatext_admin_enqueue_scripts');

function seatext_render_settings_page() {
    $seatext_id = get_option('seatext_id', '');
    $seatext_url = 'https://login.seatext.com/?seatextId=' . urlencode($seatext_id);
    $seatext_settings_url = 'https://login.seatext.com/welcome/aimanager';
    
    ?>
    <div class="wrap seatext-settings-page">
        <div class="seatext-header">
            <h2 class="seatext-title seatext-main-title">
                <?php echo esc_html__('Welcome to SEATEXT AI, the first AI for websites.', 'seatext'); ?>
            </h2>
            <div class="seatext-buttons">
                <button class="seatext-button" data-url="<?php echo esc_url($seatext_url); ?>">
                    <span class="dashicons dashicons-admin-users"></span> 
                    <?php echo esc_html__('Register at Seatext.com', 'seatext'); ?>
                </button>
                <button class="seatext-button" data-url="<?php echo esc_url($seatext_settings_url); ?>">
                    <span class="dashicons dashicons-admin-generic"></span>
                    <?php echo esc_html__('Manage AI Settings', 'seatext'); ?>
                </button>
                <p class="button-explanation">
                    <?php echo esc_html__('Click "Register" to create your Seatext account and activate the plugin. After connecting your website, use "Manage AI Settings" to configure AI models, customize text variations, and track your progress.', 'seatext'); ?>
                </p>
            </div>
        </div>

        <div class="seatext-products-container">
            <div class="seatext-products">
                <?php
                $products = [
                    [
                        'title' => __('Free, Unlimited Translations', 'seatext'),
                        'emoji' => '🌎',
                        'description' => __('Translate your entire website to 125 languages at no cost, regardless of traffic volume or page count. SEATEXT AI is the only website translation system that A/B tests translations, eliminating mistakes and boosting international sales by +35%.', 'seatext'),
                        'image' => 'picture-1.png',
                        'alt' => __('Translation', 'seatext')
                    ],
                    [
                        'title' => __('AI-Driven Conversion Rate Optimization', 'seatext'),
                        'emoji' => '🤖',
                        'description' => __('Amazon runs 12,000 A/B tests each year to identify the most effective copy. SEATEXT AI replicates Amazon\'s approach by automatically generating thousands of text variations of your website copy and A/B testing them on a small portion of your website visitors. Once SEATEXT AI identifies the winning copy, it prioritizes showing it to your visitors, improving your website\'s sales and conversion rate.', 'seatext'),
                        'image' => 'picture-2.png',
                        'alt' => __('CRO', 'seatext')
                    ],
                    [
                        'title' => __('AI-Optimized Product Descriptions', 'seatext'),
                        'emoji' => '🛍️',
                        'description' => __('FOR ONLINE STORES SEATEXT AI fine-tunes product descriptions for +20% sales. With thousands of SKUs, A/B testing product descriptions individually is a daunting task. SEATEXT simplifies this process by auto-generating and AB testing multiple description variants.', 'seatext'),
                        'image' => 'picture-3.png',
                        'alt' => __('Product Descriptions', 'seatext')
                    ],
                    [
                        'title' => __('AI-Powered Google Ads Optimization', 'seatext'),
                        'emoji' => '🎯',
                        'description' => __('Most advertisers make a crucial mistake - using the same landing page for different search keywords. Our AI automatically optimizes your landing pages for each keyword in your Google Ads campaigns. It continuously generates and tests personalized versions, matching search intent to content perfectly. This tailored approach typically improves conversion rates by 35% while boosting quality scores.', 'seatext'),
                        'image' => 'picture-4.png',
                        'alt' => __('Google Ads Optimization', 'seatext')
                    ],
                    [
                        'title' => __('Smart GDPR Cookies', 'seatext'),
                        'emoji' => '🛡️',
                        'description' => __('Meet the adaptive, conversion-friendly cookie popup. It starts as a small, unobtrusive banner for the first 20 seconds, letting visitors engage with your content immediately and minimizing bounce rates. Afterward, it expands to prompt consent, aiding in retargeting efforts. Thanks to AI-driven geo-targeting and consent history, many users won’t see a popup at all. It’s fully GDPR/CCPA compliant, free forever, and works seamlessly with popular analytics platforms.', 'seatext'),
                        'image' => 'picture-5.png',
                        'alt' => __('GDPR Cookies', 'seatext')
                    ],
                    [
                        'title' => __('AI Personalization', 'seatext'),
                        'emoji' => '🎯',
                        'description' => __('Connect your CRM, email database, or external data sources and leverage GPT to create customized prompts for each potential client. Seatext AI rewrites your page for individual prospects, providing personalized links with one click - ideal for ABM, targeted campaigns, and cold email.', 'seatext'),
                        'image' => 'picture-6.png',
                        'alt' => __('Personalization', 'seatext')
                    ]
                ];
                ?>
                <!-- [CSS styles remain the same] -->
                <style>
                    .wrap.seatext-settings-page {
                        margin: 20px 0 0 0;
                        max-width: 100%;
                    }

                    .seatext-products-container {
                        margin-right: -20px; /* Compensate for WordPress admin margin */
                        width: calc(100% + 20px); /* Extend full width */
                    }

                    .seatext-products {
                        display: grid;
                        grid-template-columns: repeat(2, 1fr); /* Two columns */
                        gap: 30px;
                        padding: 20px;
                        max-width: 100%;
                    }

                    .seatext-product-card {
                        background: #fff;
                        border-radius: 12px;
                        box-shadow: 0 4px 6px rgba(0,0,0,0.1);
                        overflow: hidden;
                        display: flex;
                        flex-direction: column;
                        transition: transform 0.2s ease-in-out;
                        min-width: 0; /* Prevent overflow */
                    }

                    .seatext-product-card:hover {
                        transform: translateY(-5px);
                        box-shadow: 0 6px 12px rgba(0,0,0,0.15);
                    }

                    .seatext-product-card .card-content {
                        padding: 25px;
                        flex-grow: 1;
                    }

                    .seatext-product-card .title-container {
                        display: flex;
                        align-items: center;
                        gap: 10px;
                        margin-bottom: 15px;
                    }

                    .seatext-product-card .emoji {
                        font-size: 24px;
                        line-height: 1;
                    }

                    .seatext-product-card h2 {
                        margin: 0;
                        color: #333;
                        font-size: 20px;
                        line-height: 1.3;
                    }

                    .seatext-product-card p {
                        font-size: 15px;
                        line-height: 1.6;
                        color: #555;
                        margin: 0;
                    }

                    .seatext-product-card img {
                        width: 100%;
                        height: auto;
                        object-fit: cover;
                        border-top: 1px solid #eee;
                    }

                    @media screen and (max-width: 1200px) {
                        .seatext-products {
                            grid-template-columns: 1fr; /* Single column on smaller screens */
                        }
                    }
                </style>
                <?php
                foreach ($products as $product) :
                ?>
                    <div class="seatext-product-card">
                        <div class="card-content">
                            <div class="title-container">
                                <span class="emoji"><?php echo esc_html($product['emoji']); ?></span>
                                <h2><?php echo esc_html($product['title']); ?></h2>
                            </div>
                            <p><?php echo esc_html($product['description']); ?></p>
                        </div>
                        <img src="<?php echo esc_url(plugins_url('images/' . $product['image'], __FILE__)); ?>" alt="<?php echo esc_attr($product['alt']); ?>">
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
    <?php
    
    // Register and enqueue the inline script
    wp_register_script('seatext-admin-script', '', [], '', true);
    wp_enqueue_script('seatext-admin-script');
    
    $inline_script = "
        document.addEventListener('DOMContentLoaded', function() {
            var buttons = document.querySelectorAll('.seatext-button');
            buttons.forEach(function(button) {
                button.addEventListener('click', function() {
                    var url = this.getAttribute('data-url');
                    var seatextWindow = window.open(url, 'SeatextWindow', 'fullscreen=yes,menubar=no,toolbar=no,location=no,status=no');
                    if (seatextWindow) {
                        seatextWindow.moveTo(0,0);
                        seatextWindow.resizeTo(screen.width, screen.height);
                    } else {
                        alert('Please allow pop-ups for this website to open your Seatext account.');
                    }
                });
            });
        });
    ";
    
    wp_add_inline_script('seatext-admin-script', $inline_script);
}
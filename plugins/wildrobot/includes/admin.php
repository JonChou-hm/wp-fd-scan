<?php

/**
 * The admin-specific functionality of the plugin.
 *
 * @link       https://wildrobot.no
 * @since      1.0.0
 *
 * @package    Wildrobot
 * @subpackage Wildrobot/admin
 */

if (!defined("ABSPATH")) {
    exit();
}

/**
 * The admin-specific functionality of the plugin.
 *
 * Coordinates admin features and handles core admin checks.
 *
 * @package    Wildrobot
 * @subpackage Wildrobot/admin
 * @author     Robertosnap <robin@wildrobot.no>
 */
class Wildrobot_Admin
{
    /**
     * The ID of this plugin.
     *
     * @since    1.0.0
     * @access   private
     * @var      string    $plugin_name    The ID of this plugin.
     */
    private $plugin_name;

    /**
     * The version of this plugin.
     *
     * @since    1.0.0
     * @access   private
     * @var      string    $version    The current version of this plugin.
     */
    private $version;

    /**
     * Initialize the class and set its properties.
     *
     * @since    1.0.0
     * @param      string    $plugin_name       The name of this plugin.
     * @param      string    $version    The version of this plugin.
     */
    public function __construct($plugin_name, $version)
    {
        $this->plugin_name = $plugin_name;
        $this->version = $version;

        add_action("admin_init", [$this, "check_woocommerce_active"]);
        add_action("admin_footer", [$this, "carrier_debug_script"]);
    }

    /**
     * Check if WooCommerce is active and show an admin notice if it's not.
     */
    public function check_woocommerce_active()
    {
        if (!class_exists("WooCommerce")) {
            add_action("admin_notices", [$this, "woocommerce_missing_notice"]);
        }
    }

    /**
     * Output inline JS to log carrier info when the carrier dropdown changes.
     * Only loads on the WooCommerce shipping settings page.
     */
    public function carrier_debug_script()
    {
        $screen = get_current_screen();
        if (!$screen || $screen->id !== 'woocommerce_page_wc-settings') {
            return;
        }
        $tab = isset($_GET['tab'])
            ? sanitize_text_field(wp_unslash($_GET['tab']))
            : '';
        if ($tab !== 'shipping') {
            return;
        }

        $agreements = wildrobot_get_option("profrakt_agreements", []);
        ?>
        <script>
        (function() {
            var agreements = <?php echo wp_json_encode($agreements); ?>;

            document.addEventListener('change', function(e) {
                if (!e.target || e.target.id !== 'woocommerce_wildrobot_freight_carrier') return;

                var value = e.target.value;
                var label = e.target.options[e.target.selectedIndex].text;
                var info = { carrier: value, label: label };

                if (value.indexOf('profrakt::') === 0) {
                    var parts = value.substring('profrakt::'.length).split('__', 2);
                    info.carrierId = parts[0];
                    info.productId = parts[1];

                    for (var i = 0; i < agreements.length; i++) {
                        var ag = agreements[i];
                        if (ag.carrier && ag.carrier.identifier === parts[0]) {
                            info.agreement = ag;
                            var products = ag.products || [];
                            for (var j = 0; j < products.length; j++) {
                                if (products[j].identifier === parts[1]) {
                                    info.product = products[j];
                                    break;
                                }
                            }
                            break;
                        }
                    }
                }

                console.log('[WildRobot] Carrier selected:', info);
            });
        })();
        </script>
        <?php
    }

    /**
     * Display a notice if WooCommerce is missing.
     */
    public function woocommerce_missing_notice()
    {
        ?>
        <div class="error">
            <p><?php esc_html_e(
                "Wildrobot Freight requires WooCommerce to be installed and active.",
                "wildrobot",
            ); ?></p>
        </div>
        <?php
    }

}

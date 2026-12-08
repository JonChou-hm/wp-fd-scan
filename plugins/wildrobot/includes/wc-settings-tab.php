<?php

/**
 * WooCommerce settings tab.
 *
 * @link       https://wildrobot.no
 * @since      1.1.0
 *
 * @package    Wildrobot
 * @subpackage Wildrobot/includes
 */

if (!defined("ABSPATH")) {
    exit();
}

/**
 * Registers a "Wildrobot" tab under WooCommerce → Settings.
 *
 * The tab is a signpost: merchants who look for the settings under
 * WooCommerce → Settings find a short explanation and a button to the
 * plugin's own page (WooCommerce → Wildrobot). The full settings UI is not
 * embedded here, because WooCommerce already renders a heading and a tab
 * row for its settings screen and the plugin's page would nest a second
 * one inside it.
 *
 * @package    Wildrobot
 * @subpackage Wildrobot/includes
 */
class Wildrobot_WC_Settings_Tab
{
    /**
     * Settings tab slug (admin.php?page=wc-settings&tab=wildrobot).
     */
    const TAB_ID = "wildrobot";

    /**
     * Add the Wildrobot tab to the WooCommerce settings tabs.
     *
     * @param array $tabs Existing WooCommerce settings tabs.
     * @return array
     */
    public function add_settings_tab($tabs)
    {
        $tabs[self::TAB_ID] = __("Wildrobot", "wildrobot");
        return $tabs;
    }

    /**
     * Render the Wildrobot settings tab content.
     */
    public function render_settings_tab()
    {
        // Nothing on this tab is saved through WooCommerce's settings form,
        // so its "Save changes" button would do nothing (and trigger the
        // unsaved-changes prompt). WooCommerce checks this global before
        // rendering the button.
        $GLOBALS["hide_save_button"] = true;

        $sections = [
            [
                "label" => __("Settings", "wildrobot"),
                "description" => __(
                    "Package defaults, return address, order automation and the connection to WildRobot.",
                    "wildrobot",
                ),
                "hash" => "settings",
            ],
            [
                "label" => __("Shipping Carriers", "wildrobot"),
                "description" => __(
                    "Your carrier account, sender address and shipping agreements.",
                    "wildrobot",
                ),
                "hash" => "carriers",
            ],
            [
                "label" => __("Shipping Methods", "wildrobot"),
                "description" => __(
                    "The delivery options your customers choose between at checkout.",
                    "wildrobot",
                ),
                "hash" => "shipping-methods",
            ],
            [
                "label" => __("Billing", "wildrobot"),
                "description" => __(
                    "Your WildRobot subscription and usage.",
                    "wildrobot",
                ),
                "hash" => "billing",
            ],
        ];

        $page_url = admin_url("admin.php?page=wildrobot");
        ?>
        <div class="wildrobot-wc-settings-tab">
            <h2><?php echo esc_html__(
                "WildRobot has its own settings page",
                "wildrobot",
            ); ?></h2>
            <p>
                <?php echo esc_html__(
                    "Everything WildRobot needs is set up under WooCommerce → Wildrobot in the admin menu, not on this screen.",
                    "wildrobot",
                ); ?>
            </p>
            <p>
                <a class="button button-primary" href="<?php echo esc_url(
                    $page_url,
                ); ?>">
                    <?php echo esc_html__("Open WildRobot settings", "wildrobot"); ?>
                </a>
            </p>
            <p><?php echo esc_html__("What you will find there:", "wildrobot"); ?></p>
            <ul class="ul-disc">
                <?php foreach ($sections as $section): ?>
                    <li>
                        <a href="<?php echo esc_url(
                            $page_url . "#" . $section["hash"],
                        ); ?>"><?php echo esc_html($section["label"]); ?></a>
                        &mdash; <?php echo esc_html($section["description"]); ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
        <?php
    }
}

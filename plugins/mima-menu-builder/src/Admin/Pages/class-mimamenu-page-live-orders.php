<?php

if (!defined('ABSPATH')) {
    exit;
}

class MimaMenu_Page_Live_Orders {

    public function render() {
        if (!mimamenu_user_can_manage_orders()) {
            echo '<div class="wrap"><p>' . esc_html__('You do not have permission to view this page.', 'mima-menu-builder') . '</p></div>';
            return;
        }

        // Restaurant status comes from Ordering settings + Working Hours.
        $settings = MimaMenu_Orders_Service::get_settings();
        $manual_open = !empty($settings['enabled']);
        $hours_open = class_exists('MimaMenu_Working_Hours') ? MimaMenu_Working_Hours::is_open_by_hours() : true;
        $is_open = $manual_open && $hours_open;
        $closed_reason = '';
        if (!$manual_open) {
            $closed_reason = 'manual';
        } elseif (!$hours_open) {
            $closed_reason = 'hours';
        }
        ?>
        <div class="wrap mimamenu-live-orders-page">
            <div class="mimamenu-page-header">
                <div>
                    <h1 class="mimamenu-page-title"><?php echo esc_html__('Live Orders', 'mima-menu-builder'); ?></h1>
                    <p class="mimamenu-page-description description"><?php echo esc_html__('Real-time live mode shows new orders instantly and lets you process them without refreshing.', 'mima-menu-builder'); ?></p>
                </div>

                <div class="mimamenu-live-top-actions">
                    <div class="mimamenu-restaurant-status" id="mimamenu-restaurant-status" data-open="<?php echo $is_open ? '1' : '0'; ?>">
                        <div class="mimamenu-restaurant-status__label"><?php echo esc_html__('Business Status', 'mima-menu-builder'); ?></div>
                        <div class="mimamenu-restaurant-status__value">
                            <span class="mimamenu-dot <?php echo $is_open ? 'is-green' : 'is-red'; ?>"></span>
                            <span class="mimamenu-restaurant-status__text"><?php
                            if ($is_open) {
                                echo esc_html__('Accepting Orders', 'mima-menu-builder');
                            } else {
                                echo ($closed_reason === 'hours') ? esc_html__('Closed (Outside working hours)', 'mima-menu-builder') : esc_html__('Closed', 'mima-menu-builder');
                            }
                        ?></span>
                        </div>
                        <label class="mimamenu-switch" title="<?php echo esc_attr__('Toggle business open/closed', 'mima-menu-builder'); ?>">
                            <input type="checkbox" id="mimamenu-restaurant-open" <?php checked($manual_open); ?> />
                            <span class="mimamenu-switch-slider"></span>
                        </label>
                    </div>

                    <div class="mimamenu-live-toggle <?php echo $is_open ? 'is-live' : 'is-closed'; ?>" id="mimamenu-live-indicator" aria-live="polite">
                        <span class="mimamenu-live-toggle__dot"></span>
                        <span class="mimamenu-live-toggle__text"><?php echo $is_open ? esc_html__('Live', 'mima-menu-builder') : esc_html__('Closed', 'mima-menu-builder'); ?></span>
                    </div>
                </div>
            </div>

            <div class="mimamenu-live-shell">
                <div class="mimamenu-live-left">
                    <div class="mimamenu-card mimamenu-live-left-card">
                        <div class="mimamenu-live-tabs" role="tablist">
                            <button type="button" class="mimamenu-live-tab is-active" data-tab="pending" role="tab" aria-selected="true">
                                <?php echo esc_html__('Incoming', 'mima-menu-builder'); ?>
                                <span class="mimamenu-live-badge" id="mimamenu-live-count-pending">0</span>
                            </button>
                            <button type="button" class="mimamenu-live-tab" data-tab="preparing" role="tab" aria-selected="false">
                                <?php echo esc_html__('Preparing', 'mima-menu-builder'); ?>
                                <span class="mimamenu-live-badge" id="mimamenu-live-count-preparing">0</span>
                            </button>
							<button type="button" class="mimamenu-live-tab" data-tab="ready" role="tab" aria-selected="false">
								<?php echo esc_html__('Ready', 'mima-menu-builder'); ?>
								<span class="mimamenu-live-badge" id="mimamenu-live-count-ready">0</span>
							</button>
							<button type="button" class="mimamenu-live-tab" data-tab="out_for_delivery" role="tab" aria-selected="false">
								<?php echo esc_html__('On Route', 'mima-menu-builder'); ?>
								<span class="mimamenu-live-badge" id="mimamenu-live-count-out-for-delivery">0</span>
							</button>
                        </div>

                        <div class="mimamenu-live-toolbar">
                            <div class="mimamenu-live-search">
                                <span class="dashicons dashicons-search"></span>
                                <input type="text" id="mimamenu-live-search" placeholder="<?php echo esc_attr__('Search', 'mima-menu-builder'); ?>" />
                            </div>
                            <button type="button" class="button" id="mimamenu-live-filter-btn"><?php echo esc_html__('Filter', 'mima-menu-builder'); ?></button>
                        </div>

                        <div id="mimamenu-live-app" class="mimamenu-live-app" data-initial-tab="pending">
                            <div class="mimamenu-live-list" id="mimamenu-live-list"></div>
                        </div>

                        <div class="mimamenu-live-scheduled-bar">
                            <button type="button" id="mimamenu-live-scheduled-btn" class="mimamenu-live-scheduled-btn" aria-pressed="false">
                                <?php echo esc_html__('Scheduled Orders', 'mima-menu-builder'); ?>
                                <span class="mimamenu-live-badge" id="mimamenu-live-count-scheduled">0</span>
                            </button>
                        </div>

                    </div>
                </div>

                <div class="mimamenu-live-right">
                    <div class="mimamenu-card mimamenu-live-detail-card" id="mimamenu-live-detail">
                        <div class="mimamenu-live-empty">
                            <h2><?php echo esc_html__('Select an order', 'mima-menu-builder'); ?></h2>
                            <p><?php echo esc_html__('Choose an order from the left panel to see details here.', 'mima-menu-builder'); ?></p>
                        </div>

                    </div>
                </div>
            </div>
        </div>
        <?php
    }
}

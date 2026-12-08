<?php
if (!defined('ABSPATH')) exit;

class MimaMenu_Page_Delivery_Zones {

    public function handle_post() {
        if (!mimamenu_user_can_manage_plugin()) {
            return;
        }

        if (empty($_POST['mimamenu_delivery_zones_save'])) {
            return;
        }

        check_admin_referer('mimamenu_delivery_zones_save', 'mimamenu_delivery_zones_nonce');
        $raw_zones = isset($_POST['delivery_zones']) && is_array($_POST['delivery_zones']) ? map_deep(wp_unslash($_POST['delivery_zones']), 'sanitize_text_field') : [];
        $zones = $this->sanitize_zones($raw_zones);
        update_option('mimamenu_delivery_zones_v1', $zones, false);
        wp_safe_redirect(add_query_arg('ezm_notice', 'saved', menu_page_url('mimamenu_delivery_zones', false)));
        exit;
    }


    private function get_restaurant_profile() {
        $profile = get_option('mimamenu_restaurant_profile', []);
        return is_array($profile) ? $profile : [];
    }

    private function get_zones() {
        $zones = get_option('mimamenu_delivery_zones_v1', []);
        return is_array($zones) ? array_values($zones) : [];
    }

    private function sanitize_polygon_coords($coords) {
        if (is_string($coords)) {
            $decoded = json_decode(wp_unslash($coords), true);
            $coords = is_array($decoded) ? $decoded : [];
        }

        if (!is_array($coords)) {
            return [];
        }

        $out = [];
        foreach ($coords as $point) {
            if (!is_array($point)) {
                continue;
            }
            $lat = isset($point['lat']) ? (float) $point['lat'] : 0.0;
            $lng = isset($point['lng']) ? (float) $point['lng'] : 0.0;
            if ($lat === 0.0 && $lng === 0.0) {
                continue;
            }
            $out[] = [
                'lat' => round($lat, 6),
                'lng' => round($lng, 6),
            ];
        }

        return count($out) >= 3 ? $out : [];
    }

    private function sanitize_zones($raw_zones) {
        $zones = [];
        $sort_order = 0;

        if (!is_array($raw_zones)) {
            return $zones;
        }

        foreach ($raw_zones as $zone) {
            if (!is_array($zone)) {
                continue;
            }

            $name = isset($zone['name']) ? sanitize_text_field(wp_unslash($zone['name'])) : '';
            $zone_type = isset($zone['zone_type']) ? sanitize_key(wp_unslash($zone['zone_type'])) : 'radius';
            if (!in_array($zone_type, ['radius', 'polygon'], true)) {
                $zone_type = 'radius';
            }

            $radius_km = isset($zone['radius_km']) ? (float) wp_unslash($zone['radius_km']) : 0;
            $fee = isset($zone['fee']) ? (float) wp_unslash($zone['fee']) : 0;
            $min_order = isset($zone['min_order']) ? (float) wp_unslash($zone['min_order']) : 0;
            $eta = isset($zone['eta']) ? sanitize_text_field(wp_unslash($zone['eta'])) : '';
            $is_active = !empty($zone['is_active']) ? 1 : 0;
            $polygon_coords = isset($zone['polygon_coords']) ? $this->sanitize_polygon_coords($zone['polygon_coords']) : [];

            if ($name === '' && $radius_km <= 0 && $fee <= 0 && $min_order <= 0 && $eta === '' && !$polygon_coords) {
                continue;
            }

            $radius_km = max(0, min(999, $radius_km));
            $fee = max(0, $fee);
            $min_order = max(0, $min_order);

            if ($name === '') {
                $name = sprintf(
                    /* translators: %d: delivery zone number. */
                    __('Zone %d', 'mima-menu-builder'),
                    $sort_order + 1
                );
            }

            if ($zone_type === 'radius' && $radius_km <= 0) {
                continue;
            }

            if ($zone_type === 'polygon' && count($polygon_coords) < 3) {
                continue;
            }

            $zones[] = [
                'name' => $name,
                'zone_type' => $zone_type,
                'radius_km' => $zone_type === 'radius' ? $radius_km : 0,
                'polygon_coords' => $zone_type === 'polygon' ? $polygon_coords : [],
                'fee' => $fee,
                'min_order' => $min_order,
                'eta' => $eta,
                'is_active' => $is_active,
                'sort_order' => $sort_order,
            ];
            $sort_order++;
        }

        return $zones;
    }

    public function render() {
        if (!mimamenu_user_can_manage_plugin()) {
            echo '<div class="notice notice-error"><p>Access denied.</p></div>';
            return;
        }

        $zones = $this->get_zones();
        $profile = $this->get_restaurant_profile();
        $restaurant_name = isset($profile['name']) ? (string) $profile['name'] : '';
        $restaurant_address = isset($profile['address']) ? (string) $profile['address'] : '';
        $restaurant_lat = isset($profile['lat']) ? (string) $profile['lat'] : '';
        $restaurant_lng = isset($profile['lng']) ? (string) $profile['lng'] : '';
        $has_location = ($restaurant_lat !== '' && $restaurant_lng !== '');
        ?>
        <div class="wrap mimamenu-page-wrap mimamenu-delivery-zones-page">
            <div class="mimamenu-page-header">
                <div>
                    <h1 class="mimamenu-page-title"><?php echo esc_html__('Delivery Zones', 'mima-menu-builder'); ?></h1>
                    <div class="mimamenu-subhint"><?php echo esc_html__('Create radius zones or draw polygon zones directly on the map.', 'mima-menu-builder'); ?></div>
                </div>
                <div class="mimamenu-toolbar">
                    <button type="button" class="em-btn em-btn-ghost" id="em-add-delivery-zone"><?php echo esc_html__('Add Zone', 'mima-menu-builder'); ?></button>
                    <button type="submit" form="em-delivery-zones-form" class="em-btn em-btn-primary"><?php echo esc_html__('Save', 'mima-menu-builder'); ?></button>
                </div>
            </div>

            <form method="post" id="em-delivery-zones-form">
                <?php wp_nonce_field('mimamenu_delivery_zones_save', 'mimamenu_delivery_zones_nonce'); ?>
                <input type="hidden" name="mimamenu_delivery_zones_save" value="1">

                <div class="em-delivery-zones-layout">
                    <div class="em-delivery-zones-main">
                        <div class="mimamenu-card">
                            <div class="mimamenu-card-title"><?php echo esc_html__('Business Center', 'mima-menu-builder'); ?></div>
                            <?php if ($has_location): ?>
                                <div class="em-restaurant-summary-grid">
                                    <div class="em-summary-box">
                                        <span class="em-summary-label"><?php echo esc_html__('Business', 'mima-menu-builder'); ?></span>
                                        <strong><?php echo esc_html($restaurant_name !== '' ? $restaurant_name : __('Not set', 'mima-menu-builder')); ?></strong>
                                    </div>
                                    <div class="em-summary-box">
                                        <span class="em-summary-label"><?php echo esc_html__('Address', 'mima-menu-builder'); ?></span>
                                        <strong><?php echo esc_html($restaurant_address !== '' ? $restaurant_address : __('Not set', 'mima-menu-builder')); ?></strong>
                                    </div>
                                </div>
                            <?php else: ?>
                                <div class="notice notice-warning inline"><p><?php echo esc_html__('Business location is not set yet. Go to Business Profile and select the business location first.', 'mima-menu-builder'); ?></p></div>
                            <?php endif; ?>
                        </div>

                        <div class="mimamenu-card">
                            <div class="mimamenu-card-title"><?php echo esc_html__('Zones', 'mima-menu-builder'); ?></div>
                            <div class="em-zones-stack" id="em-zones-stack">
                                <?php if (!$zones): ?>
                                    <?php $zones = [[
                                        'name' => '',
                                        'zone_type' => 'radius',
                                        'radius_km' => '',
                                        'polygon_coords' => [],
                                        'fee' => '',
                                        'min_order' => '',
                                        'eta' => '',
                                        'is_active' => 1,
                                        'sort_order' => 0,
                                    ]]; ?>
                                <?php endif; ?>

                                <?php foreach ($zones as $index => $zone): ?>
                                    <?php $this->render_zone_row($zone, $index); ?>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>

                    <div class="em-delivery-zones-side">
                        <div class="mimamenu-card">
                            <div class="mimamenu-card-title"><?php echo esc_html__('Map Preview', 'mima-menu-builder'); ?></div>
                            <div class="em-map-note"><?php echo esc_html__('Radius zones use the restaurant location as center. Polygon zones are drawn manually on the map.', 'mima-menu-builder'); ?></div>
                            <div class="em-zone-map-wrap">
                                <div id="em-delivery-zones-map" class="em-delivery-zones-map" aria-label="<?php echo esc_attr__('Delivery zones map preview', 'mima-menu-builder'); ?>"></div>
                            </div>
                        </div>

                        <div class="mimamenu-card">
                            <div class="mimamenu-card-title"><?php echo esc_html__('How it works', 'mima-menu-builder'); ?></div>
                            <ul class="em-help-list">
                                <li><?php echo esc_html__('Polygon zones are checked first during checkout.', 'mima-menu-builder'); ?></li>
                                <li><?php echo esc_html__('If no polygon matches, MimaMenu falls back to radius zones.', 'mima-menu-builder'); ?></li>
                                <li><?php echo esc_html__('Use “Draw polygon” on a zone, then draw directly on the map.', 'mima-menu-builder'); ?></li>
                                <li><?php echo esc_html__('You can still keep radius zones as a simple fallback.', 'mima-menu-builder'); ?></li>
                            </ul>
                        </div>
                    </div>
                </div>
            </form>

            <script type="text/template" id="tmpl-em-delivery-zone-row">
                <?php
                ob_start();
                $this->render_zone_row([
                    'name' => '',
                    'zone_type' => 'radius',
                    'radius_km' => '',
                    'polygon_coords' => [],
                    'fee' => '',
                    'min_order' => '',
                    'eta' => '',
                    'is_active' => 1,
                    'sort_order' => 0,
                ], '{{INDEX}}');
                $template_html = str_replace(['<script', '</script>'], ['<scr' . 'ipt', '</scr' . 'ipt>'], ob_get_clean());
                echo wp_kses($template_html, $this->get_zone_template_allowed_html());
                ?>
            </script>
        </div>
        <?php
    }


    private function get_zone_template_allowed_html() {
        $allowed = wp_kses_allowed_html('post');
        $allowed['input'] = [
            'type' => true,
            'name' => true,
            'value' => true,
            'class' => true,
            'id' => true,
            'placeholder' => true,
            'step' => true,
            'min' => true,
            'max' => true,
            'checked' => true,
            'disabled' => true,
            'data-zone-name' => true,
            'data-zone-radius' => true,
            'data-zone-polygon' => true,
            'data-zone-active' => true,
        ];
        $allowed['select'] = [
            'name' => true,
            'class' => true,
            'id' => true,
            'data-zone-type' => true,
        ];
        $allowed['option'] = [
            'value' => true,
            'selected' => true,
        ];
        $allowed['button'] = [
            'type' => true,
            'class' => true,
            'id' => true,
            'disabled' => true,
            'data-remove-zone' => true,
            'data-draw-polygon' => true,
            'data-clear-polygon' => true,
        ];
        $allowed['div']['data-zone-row'] = true;
        $allowed['div']['data-zone-radius-wrap'] = true;
        $allowed['div']['data-zone-polygon-wrap'] = true;
        $allowed['div']['data-polygon-status'] = true;
        return $allowed;
    }

    private function render_zone_row($zone, $index) {
        $index_attr = esc_attr((string) $index);
        $is_active = !isset($zone['is_active']) || !empty($zone['is_active']);
        $zone_type = isset($zone['zone_type']) && in_array($zone['zone_type'], ['radius', 'polygon'], true) ? $zone['zone_type'] : 'radius';
        $polygon_coords = isset($zone['polygon_coords']) && is_array($zone['polygon_coords']) ? $zone['polygon_coords'] : [];
        $polygon_json = !empty($polygon_coords) ? wp_json_encode($polygon_coords) : '[]';
        ?>
        <div class="em-zone-row" data-zone-row>
            <div class="em-zone-row-head">
                <div>
                    <strong class="em-zone-row-title"><?php echo esc_html__('Delivery Zone', 'mima-menu-builder'); ?></strong>
                    <span class="em-zone-row-subtitle"><?php echo esc_html__('Radius or polygon zone', 'mima-menu-builder'); ?></span>
                </div>
                <button type="button" class="em-remove-zone button-link-delete" data-remove-zone><?php echo esc_html__('Remove', 'mima-menu-builder'); ?></button>
            </div>

            <div class="em-form-grid em-form-grid-2">
                <div class="em-field">
                    <label><?php echo esc_html__('Zone Name', 'mima-menu-builder'); ?></label>
                    <input type="text" name="delivery_zones[<?php echo esc_attr($index_attr); ?>][name]" value="<?php echo esc_attr(isset($zone['name']) ? $zone['name'] : ''); ?>" placeholder="<?php echo esc_attr__('Zone name', 'mima-menu-builder'); ?>" data-zone-name>
                </div>

                <div class="em-field">
                    <label><?php echo esc_html__('Zone Type', 'mima-menu-builder'); ?></label>
                    <select name="delivery_zones[<?php echo esc_attr($index_attr); ?>][zone_type]" data-zone-type>
                        <option value="radius" <?php selected($zone_type, 'radius'); ?>><?php echo esc_html__('Radius', 'mima-menu-builder'); ?></option>
                        <option value="polygon" <?php selected($zone_type, 'polygon'); ?>><?php echo esc_html__('Polygon', 'mima-menu-builder'); ?></option>
                    </select>
                </div>

                <div class="em-field em-zone-radius-field" data-zone-radius-wrap>
                    <label><?php echo esc_html__('Radius (km)', 'mima-menu-builder'); ?></label>
                    <input type="number" step="0.1" min="0" name="delivery_zones[<?php echo esc_attr($index_attr); ?>][radius_km]" value="<?php echo esc_attr(isset($zone['radius_km']) ? (string) $zone['radius_km'] : ''); ?>" placeholder="<?php echo esc_attr__('Radius in kilometers', 'mima-menu-builder'); ?>" data-zone-radius>
                </div>

                <div class="em-field em-zone-polygon-field" data-zone-polygon-wrap>
                    <label><?php echo esc_html__('Polygon Shape', 'mima-menu-builder'); ?></label>
                    <input type="hidden" name="delivery_zones[<?php echo esc_attr($index_attr); ?>][polygon_coords]" value="<?php echo esc_attr($polygon_json); ?>" data-zone-polygon>
                    <div class="em-zone-polygon-tools">
                        <button type="button" class="em-btn em-btn-ghost em-btn-sm" data-draw-polygon><?php echo esc_html(!empty($polygon_coords) ? __('Redraw polygon', 'mima-menu-builder') : __('Draw polygon', 'mima-menu-builder')); ?></button>
                        <button type="button" class="em-btn em-btn-ghost em-btn-sm" data-clear-polygon <?php disabled(empty($polygon_coords)); ?>><?php echo esc_html__('Clear', 'mima-menu-builder'); ?></button>
                    </div>
                    <div class="em-polygon-status" data-polygon-status>
                        <?php echo !empty($polygon_coords) ? esc_html__('Polygon saved', 'mima-menu-builder') : esc_html__('No polygon drawn yet.', 'mima-menu-builder'); ?>
                    </div>
                </div>

                <div class="em-field">
                    <label><?php echo esc_html__('Delivery Fee', 'mima-menu-builder'); ?></label>
                    <input type="number" step="0.01" min="0" name="delivery_zones[<?php echo esc_attr($index_attr); ?>][fee]" value="<?php echo esc_attr(isset($zone['fee']) ? (string) $zone['fee'] : ''); ?>" placeholder="<?php echo esc_attr__('Delivery fee', 'mima-menu-builder'); ?>">
                </div>

                <div class="em-field">
                    <label><?php echo esc_html__('Minimum Order', 'mima-menu-builder'); ?></label>
                    <input type="number" step="0.01" min="0" name="delivery_zones[<?php echo esc_attr($index_attr); ?>][min_order]" value="<?php echo esc_attr(isset($zone['min_order']) ? (string) $zone['min_order'] : ''); ?>" placeholder="<?php echo esc_attr__('Minimum order amount', 'mima-menu-builder'); ?>">
                </div>

                <div class="em-field">
                    <label><?php echo esc_html__('Estimated Time', 'mima-menu-builder'); ?></label>
                    <input type="text" name="delivery_zones[<?php echo esc_attr($index_attr); ?>][eta]" value="<?php echo esc_attr(isset($zone['eta']) ? $zone['eta'] : ''); ?>" placeholder="<?php echo esc_attr__('Example: 30 - 45 min', 'mima-menu-builder'); ?>">
                </div>

                <div class="em-field em-field-toggle">
                    <label><?php echo esc_html__('Status', 'mima-menu-builder'); ?></label>
                    <label class="em-field-inline em-switch-row">
                        <input type="checkbox" name="delivery_zones[<?php echo esc_attr($index_attr); ?>][is_active]" value="1" <?php checked($is_active); ?> data-zone-active>
                        <span><?php echo esc_html__('Active Zone', 'mima-menu-builder'); ?></span>
                    </label>
                </div>
            </div>
        </div>
        <?php
    }
}

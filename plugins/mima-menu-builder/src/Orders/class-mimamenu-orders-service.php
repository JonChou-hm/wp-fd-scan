<?php
// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin-owned table names are built from $wpdb->prefix and sanitized ID lists.
if (!defined('ABSPATH')) {
    exit;
}

class MimaMenu_Orders_Service {
    /**
     * Option key storing ordering settings (including enabled/disabled).
     */
    const OPTION_KEY = 'mimamenu_ordering_settings';


    public static function default_payment_methods() {
        return [
            [
                'key' => 'cod',
                'label' => 'Cash on Delivery',
                'description' => 'Pay with cash when your order arrives.',
                'enabled' => 1,
                'delivery_enabled' => 1,
                'pickup_enabled' => 0,
                'sort_order' => 0,
            ],
            [
                'key' => 'card_on_delivery',
                'label' => 'Card on Delivery',
                'description' => 'Pay by card when your order arrives.',
                'enabled' => 1,
                'delivery_enabled' => 1,
                'pickup_enabled' => 0,
                'sort_order' => 10,
            ],
            [
                'key' => 'pay_at_restaurant',
                'label' => 'Pay at Restaurant',
                'description' => 'Pay when you collect your order.',
                'enabled' => 1,
                'delivery_enabled' => 0,
                'pickup_enabled' => 1,
                'sort_order' => 20,
            ],
        ];
    }

    public static function normalize_payment_methods($methods) {
        $defaults = self::default_payment_methods();
        $default_map = [];
        foreach ($defaults as $row) {
            $default_map[$row['key']] = $row;
        }

        $normalized = [];
        if (is_array($methods)) {
            $is_legacy = true;
            foreach ($methods as $row) {
                if (is_array($row)) {
                    $is_legacy = false;
                    break;
                }
            }

            if ($is_legacy) {
                $sort = 0;
                foreach ($methods as $key) {
                    $key = sanitize_key($key);
                    if ($key === '') {
                        continue;
                    }
                    $row = isset($default_map[$key]) ? $default_map[$key] : [
                        'key' => $key,
                        'label' => ucwords(str_replace('_', ' ', $key)),
                        'description' => '',
                        'enabled' => 1,
                        'delivery_enabled' => 1,
                        'pickup_enabled' => 1,
                        'sort_order' => $sort,
                    ];
                    $row['enabled'] = 1;
                    $row['sort_order'] = $sort;
                    $normalized[] = $row;
                    $sort += 10;
                }
            } else {
                $sort = 0;
                foreach ($methods as $row) {
                    if (!is_array($row)) {
                        continue;
                    }
                    $key = isset($row['key']) ? sanitize_key($row['key']) : '';
                    if ($key === '') {
                        continue;
                    }
                    $default = isset($default_map[$key]) ? $default_map[$key] : null;
                    $normalized[] = [
                        'key' => $key,
                        'label' => isset($row['label']) && $row['label'] !== '' ? sanitize_text_field($row['label']) : ($default ? $default['label'] : ucwords(str_replace('_', ' ', $key))),
                        'description' => isset($row['description']) ? sanitize_text_field($row['description']) : ($default ? $default['description'] : ''),
                        'enabled' => !isset($row['enabled']) || !empty($row['enabled']) ? 1 : 0,
                        'delivery_enabled' => !empty($row['delivery_enabled']) ? 1 : 0,
                        'pickup_enabled' => !empty($row['pickup_enabled']) ? 1 : 0,
                        'sort_order' => isset($row['sort_order']) ? absint($row['sort_order']) : $sort,
                    ];
                    $sort += 10;
                }
            }
        }

        if (!$normalized) {
            $normalized = $defaults;
        } else {
            $existing_keys = [];
            foreach ($normalized as $row) {
                if (!empty($row['key'])) {
                    $existing_keys[$row['key']] = true;
                }
            }
            foreach ($defaults as $default_row) {
                if (!isset($existing_keys[$default_row['key']])) {
                    $normalized[] = $default_row;
                }
            }
        }

        usort($normalized, function($a, $b){
            return ((int) $a['sort_order']) <=> ((int) $b['sort_order']);
        });

        return array_values($normalized);
    }

    public static function get_payment_methods() {
        $settings = self::get_settings();
        return self::normalize_payment_methods(isset($settings['payment_methods']) ? $settings['payment_methods'] : []);
    }

    public static function get_payment_methods_for_order_type($order_type) {
        $order_type = $order_type === 'pickup' ? 'pickup' : 'delivery';
        $methods = self::get_payment_methods();
        $out = [];
        foreach ($methods as $method) {
            if (empty($method['enabled'])) {
                continue;
            }
            if ($order_type === 'pickup' && empty($method['pickup_enabled'])) {
                continue;
            }
            if ($order_type === 'delivery' && empty($method['delivery_enabled'])) {
                continue;
            }
            $out[] = $method;
        }
        return array_values($out);
    }

    public static function get_payment_method_label($key) {
        $key = sanitize_key($key);
        foreach (self::get_payment_methods() as $method) {
            if ($method['key'] === $key) {
                return $method['label'];
            }
        }
        return ucwords(str_replace('_', ' ', $key));
    }


    public static function default_settings() {
        return [
            'enabled' => 0,
            'allow_delivery' => 1,
            'allow_pickup' => 1,
            'min_order_enabled' => 0,
            'min_order_amount' => 0,
            'tax_enabled' => 0,
            'tax_type' => 'percent', // percent|fixed
            'tax_value' => 0,
            'tip_enabled' => 0,
            'tip_type' => 'percent',
            'tip_value' => 0,
            'delivery_fee_mode' => 'zone', // zone|fixed
            'delivery_fee_fixed' => 0,
            'payment_methods' => self::default_payment_methods(),
            'poll_interval' => 8,
        ];
    }

    public static function get_settings() {
        $opt = get_option(self::OPTION_KEY, []);
        $opt = is_array($opt) ? $opt : [];

        $needs_update = false;
        if (!array_key_exists('payment_methods', $opt)) {
            $opt['payment_methods'] = self::default_payment_methods();
            $needs_update = true;
        } else {
            $normalized_methods = self::normalize_payment_methods($opt['payment_methods']);
            if ($normalized_methods !== array_values((array) $opt['payment_methods'])) {
                $opt['payment_methods'] = $normalized_methods;
                $needs_update = true;
            }
        }

        if ($needs_update) {
            update_option(self::OPTION_KEY, $opt, false);
        }

        return wp_parse_args($opt, self::default_settings());
    }

    public static function update_settings($data) {
        $s = self::get_settings();
        $s['enabled'] = !empty($data['enabled']) ? 1 : 0;
        $s['allow_delivery'] = !empty($data['allow_delivery']) ? 1 : 0;
        $s['allow_pickup'] = !empty($data['allow_pickup']) ? 1 : 0;

        // If ordering is enabled, at least one order type must be allowed.
        if (!empty($s['enabled']) && empty($s['allow_delivery']) && empty($s['allow_pickup'])) {
            $s['allow_delivery'] = 1;
        }

        $s['min_order_enabled'] = !empty($data['min_order_enabled']) ? 1 : 0;
        $s['min_order_amount'] = isset($data['min_order_amount']) ? (float) $data['min_order_amount'] : 0;

        $s['tax_enabled'] = !empty($data['tax_enabled']) ? 1 : 0;
        $s['tax_type'] = (isset($data['tax_type']) && in_array($data['tax_type'], ['percent','fixed'], true)) ? $data['tax_type'] : 'percent';
        $s['tax_value'] = isset($data['tax_value']) ? (float) $data['tax_value'] : 0;

        $s['tip_enabled'] = !empty($data['tip_enabled']) ? 1 : 0;
        $s['tip_type'] = (isset($data['tip_type']) && in_array($data['tip_type'], ['percent','fixed'], true)) ? $data['tip_type'] : 'percent';
        $s['tip_value'] = isset($data['tip_value']) ? (float) $data['tip_value'] : 0;

        $s['delivery_fee_mode'] = (isset($data['delivery_fee_mode']) && in_array($data['delivery_fee_mode'], ['zone','fixed'], true)) ? $data['delivery_fee_mode'] : 'zone';
        $s['delivery_fee_fixed'] = isset($data['delivery_fee_fixed']) ? (float) $data['delivery_fee_fixed'] : 0;

        $methods_raw = isset($data['payment_methods']) && is_array($data['payment_methods']) ? $data['payment_methods'] : [];
        $methods = [];
        foreach ($methods_raw as $idx => $row) {
            if (!is_array($row)) {
                continue;
            }
            $key = isset($row['key']) ? sanitize_key($row['key']) : '';
            if ($key === '') {
                continue;
            }
            $methods[] = [
                'key' => $key,
                'label' => isset($row['label']) ? sanitize_text_field($row['label']) : ucfirst($key),
                'description' => isset($row['description']) ? sanitize_text_field($row['description']) : '',
                'enabled' => !isset($row['enabled']) || !empty($row['enabled']) ? 1 : 0,
                'delivery_enabled' => !empty($row['delivery_enabled']) ? 1 : 0,
                'pickup_enabled' => !empty($row['pickup_enabled']) ? 1 : 0,
                'sort_order' => isset($row['sort_order']) ? absint($row['sort_order']) : ($idx * 10),
            ];
        }
        $s['payment_methods'] = self::normalize_payment_methods($methods);

        $s['poll_interval'] = isset($data['poll_interval']) ? max(3, min(60, absint($data['poll_interval']))) : $s['poll_interval'];

        update_option(self::OPTION_KEY, $s, false);
        // Auto-create/attach checkout page when ordering is enabled.
        if (!empty($s['enabled'])) {
            self::ensure_checkout_page();
            self::ensure_order_status_page();
        }

        return $s;
    }

    public static function default_checkout_fields() {
        // Default fields are inspired by Snoonu-style checkout.
        // Restaurant owners can add/remove/reorder fields in MimaMenu → Ordering.
        return [
            ['key' => 'name',  'label' => 'Name',  'type' => 'text',  'required' => 1, 'enabled' => 1],
            ['key' => 'phone', 'label' => 'Phone Number', 'type' => 'tel', 'required' => 1, 'enabled' => 1],
            ['key' => 'address', 'label' => 'Address', 'type' => 'textarea', 'required' => 1, 'enabled' => 1],
            ['key' => 'address_name', 'label' => 'Address Name', 'type' => 'text', 'required' => 0, 'enabled' => 1],
            ['key' => 'place_type', 'label' => 'Place Type', 'type' => 'select', 'required' => 0, 'enabled' => 1, 'options' => ['House','Apartment','Office']],
            ['key' => 'building_number', 'label' => 'Building Number', 'type' => 'text', 'required' => 0, 'enabled' => 1],
            ['key' => 'door_number', 'label' => 'Name / Number on door', 'type' => 'text', 'required' => 0, 'enabled' => 1],
            ['key' => 'driver_instructions', 'label' => 'Other instructions for the driver', 'type' => 'textarea', 'required' => 0, 'enabled' => 1],
            ['key' => 'contact_method', 'label' => 'Preferred contact method', 'type' => 'select', 'required' => 0, 'enabled' => 1, 'options' => ['Phone Call','WhatsApp']],
        ];
    }

    public static function get_checkout_fields() {
        $f = get_option('mimamenu_checkout_fields', []);
        $f = is_array($f) ? $f : [];
        if (!$f) {
            $f = self::default_checkout_fields();
            update_option('mimamenu_checkout_fields', $f, false);
        }
        // sanitize structure
        $out = [];
        foreach ($f as $row) {
            if (!is_array($row)) continue;
            $key = isset($row['key']) ? sanitize_key($row['key']) : '';
            if ($key === '') continue;
            $type = isset($row['type']) ? sanitize_key($row['type']) : 'text';
            if (!in_array($type, ['text','tel','email','textarea','select','number'], true)) $type = 'text';
            $out[] = [
                'key' => $key,
                'label' => isset($row['label']) ? sanitize_text_field($row['label']) : ucfirst($key),
                'type' => $type,
                'required' => !empty($row['required']) ? 1 : 0,
                'enabled' => !isset($row['enabled']) || !empty($row['enabled']) ? 1 : 0,
                'options' => (isset($row['options']) && is_array($row['options'])) ? array_values(array_map('sanitize_text_field', $row['options'])) : [],
            ];
        }
        return $out;
    }

    public static function update_checkout_fields($fields) {
        $fields = is_array($fields) ? $fields : [];
        update_option('mimamenu_checkout_fields', $fields, false);
    }

    public static function list_zones() {
        global $wpdb;
        $t = MimaMenu_Orders_DB::tables();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin-owned dynamic SQL; values are sanitized/prepared and direct query is intentional.
        return $wpdb->get_results("SELECT * FROM {$t['zones']} ORDER BY sort_order ASC, id ASC");
    }


    public static function get_restaurant_profile_location() {
        $profile = get_option('mimamenu_restaurant_profile', []);
        $profile = is_array($profile) ? $profile : [];

        $lat = isset($profile['lat']) ? (float) $profile['lat'] : 0.0;
        $lng = isset($profile['lng']) ? (float) $profile['lng'] : 0.0;

        return [
            'name' => isset($profile['name']) ? sanitize_text_field((string) $profile['name']) : '',
            'address' => isset($profile['address']) ? sanitize_text_field((string) $profile['address']) : '',
            'lat' => $lat,
            'lng' => $lng,
            'has_location' => ($lat !== 0.0 || $lng !== 0.0) ? 1 : 0,
        ];
    }

    public static function get_delivery_zones() {
        $zones = get_option('mimamenu_delivery_zones_v1', []);
        $zones = is_array($zones) ? array_values($zones) : [];
        $out = [];

        foreach ($zones as $index => $zone) {
            if (!is_array($zone)) {
                continue;
            }

            $zone_type = isset($zone['zone_type']) ? sanitize_key((string) $zone['zone_type']) : 'radius';
            if (!in_array($zone_type, ['radius', 'polygon'], true)) {
                $zone_type = 'radius';
            }

            $polygon_coords = [];
            if ($zone_type === 'polygon' && !empty($zone['polygon_coords']) && is_array($zone['polygon_coords'])) {
                foreach ($zone['polygon_coords'] as $point) {
                    if (!is_array($point)) {
                        continue;
                    }
                    $lat = isset($point['lat']) ? (float) $point['lat'] : 0.0;
                    $lng = isset($point['lng']) ? (float) $point['lng'] : 0.0;
                    if ($lat === 0.0 && $lng === 0.0) {
                        continue;
                    }
                    $polygon_coords[] = [
                        'lat' => round($lat, 6),
                        'lng' => round($lng, 6),
                    ];
                }
            }

            $radius_km = isset($zone['radius_km']) ? (float) $zone['radius_km'] : 0.0;
            if ($zone_type === 'radius' && $radius_km <= 0) {
                continue;
            }
            if ($zone_type === 'polygon' && count($polygon_coords) < 3) {
                continue;
            }

            $out[] = [
                'index' => (int) $index,
                'name' => isset($zone['name']) ? sanitize_text_field((string) $zone['name']) : sprintf(
                    /* translators: %d: delivery zone number. */
                    __('Zone %d', 'mima-menu-builder'),
                    $index + 1
                ),
                'zone_type' => $zone_type,
                'radius_km' => round($radius_km, 3),
                'polygon_coords' => $polygon_coords,
                'fee' => isset($zone['fee']) ? round((float) $zone['fee'], 2) : 0.0,
                'min_order' => isset($zone['min_order']) ? round((float) $zone['min_order'], 2) : 0.0,
                'eta' => isset($zone['eta']) ? sanitize_text_field((string) $zone['eta']) : '',
                'is_active' => !isset($zone['is_active']) || !empty($zone['is_active']) ? 1 : 0,
                'sort_order' => isset($zone['sort_order']) ? absint($zone['sort_order']) : $index,
            ];
        }

        usort($out, function($a, $b){
            if ($a['zone_type'] !== $b['zone_type']) {
                return $a['zone_type'] === 'polygon' ? -1 : 1;
            }
            if ($a['zone_type'] === 'radius') {
                if ((float) $a['radius_km'] === (float) $b['radius_km']) {
                    return ((int) $a['sort_order']) <=> ((int) $b['sort_order']);
                }
                return ((float) $a['radius_km'] <=> (float) $b['radius_km']);
            }
            return ((int) $a['sort_order']) <=> ((int) $b['sort_order']);
        });

        return $out;
    }

    public static function get_radius_delivery_zones() {
        return array_values(array_filter(self::get_delivery_zones(), function($zone){
            return isset($zone['zone_type']) && $zone['zone_type'] === 'radius';
        }));
    }

    public static function haversine_distance_km($lat1, $lng1, $lat2, $lng2) {
        $lat1 = deg2rad((float) $lat1);
        $lng1 = deg2rad((float) $lng1);
        $lat2 = deg2rad((float) $lat2);
        $lng2 = deg2rad((float) $lng2);

        $dlat = $lat2 - $lat1;
        $dlng = $lng2 - $lng1;
        $a = sin($dlat / 2) * sin($dlat / 2)
            + cos($lat1) * cos($lat2) * sin($dlng / 2) * sin($dlng / 2);
        $c = 2 * atan2(sqrt($a), sqrt(max(0, 1 - $a)));
        return 6371 * $c;
    }

    public static function point_in_polygon($lat, $lng, $polygon_coords) {
        $lat = (float) $lat;
        $lng = (float) $lng;
        $polygon_coords = is_array($polygon_coords) ? array_values($polygon_coords) : [];
        $count = count($polygon_coords);
        if ($count < 3) {
            return false;
        }

        $inside = false;
        for ($i = 0, $j = $count - 1; $i < $count; $j = $i++) {
            $pi = $polygon_coords[$i];
            $pj = $polygon_coords[$j];
            $xi = isset($pi['lng']) ? (float) $pi['lng'] : 0.0;
            $yi = isset($pi['lat']) ? (float) $pi['lat'] : 0.0;
            $xj = isset($pj['lng']) ? (float) $pj['lng'] : 0.0;
            $yj = isset($pj['lat']) ? (float) $pj['lat'] : 0.0;

            $intersects = (($yi > $lat) !== ($yj > $lat))
                && ($lng < (($xj - $xi) * ($lat - $yi) / (($yj - $yi) ?: 0.0000001) + $xi));
            if ($intersects) {
                $inside = !$inside;
            }
        }
        return $inside;
    }

    public static function match_delivery_zone_for_coordinates($lat, $lng) {
        $restaurant = self::get_restaurant_profile_location();
        $distance_km = !empty($restaurant['has_location']) ? self::haversine_distance_km($restaurant['lat'], $restaurant['lng'], (float) $lat, (float) $lng) : 0.0;
        $zones = self::get_delivery_zones();
        if (!$zones) {
            return null;
        }

        foreach ($zones as $zone) {
            if (empty($zone['is_active']) || $zone['zone_type'] !== 'polygon') {
                continue;
            }
            if (self::point_in_polygon($lat, $lng, isset($zone['polygon_coords']) ? $zone['polygon_coords'] : [])) {
                $zone['distance_km'] = round($distance_km, 3);
                return $zone;
            }
        }

        foreach ($zones as $zone) {
            if (empty($zone['is_active']) || $zone['zone_type'] !== 'radius') {
                continue;
            }
            if ($distance_km <= (float) $zone['radius_km']) {
                $zone['distance_km'] = round($distance_km, 3);
                return $zone;
            }
        }

        return null;
    }

    public static function match_radius_zone_for_coordinates($lat, $lng) {
        return self::match_delivery_zone_for_coordinates($lat, $lng);
    }

    public static function upsert_zones($zones) {
        global $wpdb;
        $t = MimaMenu_Orders_DB::tables();
        $zones = is_array($zones) ? $zones : [];

        // For simplicity: replace all
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin-owned dynamic SQL; values are sanitized/prepared and direct query is intentional.
        $wpdb->query("TRUNCATE TABLE {$t['zones']}");

        $i = 0;
        foreach ($zones as $z) {
            if (!is_array($z)) continue;
            $name = isset($z['zone_name']) ? sanitize_text_field($z['zone_name']) : '';
            if ($name === '') continue;
            $fee = isset($z['fee']) ? (float) $z['fee'] : 0;
            $active = !isset($z['is_active']) || !empty($z['is_active']) ? 1 : 0;
            $sort = $i;
            $i++;

            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
            $wpdb->insert(
                $t['zones'],
                ['zone_name' => $name, 'fee' => $fee, 'is_active' => $active, 'sort_order' => $sort],
                ['%s','%f','%d','%d']
            );
        }
    }

    public static function get_item_details($item_id, $currency, $lang = '') {
        global $wpdb;

        $item_id = absint($item_id);
        $currency = strtoupper(sanitize_text_field($currency));
        if (!$item_id) return null;

        $tbl_items = $wpdb->prefix . 'mimamenu_items';
        $tbl_links = $wpdb->prefix . 'mimamenu_item_addons';
        $tbl_addon_items = $wpdb->prefix . 'mimamenu_addon_items';
        $tbl_groups = $wpdb->prefix . 'mimamenu_addon_groups';

        // Item
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin-owned dynamic SQL; values are sanitized/prepared and direct query is intentional.
        $it = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$tbl_items} WHERE id = %d", $item_id));
        if (!$it) return null;

        // Pick the item text using the active front-end language.
        $lang = is_string($lang) ? strtolower(substr(sanitize_key($lang), 0, 2)) : '';
        if ($lang === '') {
            $lang = function_exists('determine_locale') ? determine_locale() : get_locale();
            $lang = is_string($lang) && $lang !== '' ? strtolower(substr($lang, 0, 2)) : 'en';
        }

        $pick_field = function($row, $prefix, $lang_key) {
            $direct = $prefix . '_' . $lang_key;
            if (isset($row->$direct) && trim((string) $row->$direct) !== '') {
                return (string) $row->$direct;
            }

            $fallbacks = ['en', 'ar', 'fa'];
            foreach ($fallbacks as $fallback_lang) {
                $key = $prefix . '_' . $fallback_lang;
                if (isset($row->$key) && trim((string) $row->$key) !== '') {
                    return (string) $row->$key;
                }
            }

            foreach ((array) $row as $key => $value) {
                if (strpos((string) $key, $prefix . '_') === 0 && trim((string) $value) !== '') {
                    return (string) $value;
                }
            }

            return '';
        };

        $name = $pick_field($it, 'name', $lang);
        if ($name === '' && isset($it->display_name) && $it->display_name) {
            $name = (string) $it->display_name;
        }
        $name = sanitize_text_field($name ? $name : ('Item #' . $item_id));

        // Price map: reuse logic from public shortcode (json or price_* columns)
        $price = 0;
        $price_json = isset($it->price) ? $it->price : '';
        if (is_string($price_json) && $price_json !== '') {
            $tmp = json_decode($price_json, true);
            if (is_array($tmp)) {
                $upper = array_change_key_case($tmp, CASE_UPPER);
                if (isset($upper[$currency])) {
                    $price = (float) $upper[$currency];
                }
            }
        }

        // Legacy columns
        if ($price <= 0) {
            $col = 'price_' . strtoupper($currency);
            if (isset($it->$col) && is_numeric($it->$col)) {
                $price = (float) $it->$col;
            } elseif (is_numeric($it->price)) {
                $price = (float) $it->price;
            }
        }

        // Add-ons: canonical source is item → add-on GROUP links.
        // mimamenu_item_addons.addon_id stores the group ID only.
        // This keeps the item list, item edit screen and front-end modal perfectly synced.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned dynamic SQL; values are sanitized/prepared and direct query is intentional.
        $group_ids = $wpdb->get_col(
            $wpdb->prepare(
                "SELECT DISTINCT ia.addon_id
                 FROM {$tbl_links} ia
                 INNER JOIN {$tbl_groups} ag ON ag.id = ia.addon_id
                 WHERE ia.item_id = %d
                 ORDER BY ag.group_order ASC, ag.id ASC",
                $item_id
            )
        );

        $group_ids = array_map('absint', (array) $group_ids);
        $group_ids = array_values(array_filter($group_ids));

        // Pick localized add-on names from JSON maps.
        $pick_name = function($raw, $lang) {
            if (!is_string($raw) || $raw === '') {
                return '';
            }

            $j = json_decode($raw, true);

            if (is_array($j)) {
                if (isset($j[$lang]) && $j[$lang] !== '') {
                    return (string) $j[$lang];
                }

                foreach (['en', 'ar', 'fa'] as $k) {
                    if (isset($j[$k]) && $j[$k] !== '') {
                        return (string) $j[$k];
                    }
                }

                $first = reset($j);
                return is_string($first) ? $first : '';
            }

            return $raw;
        };

        $groups = [];

        if (!empty($group_ids)) {
            $in = implode(',', array_map('absint', $group_ids));

            // Detect optional legacy/alternate name columns safely.
            $group_name_col = 'names';
            $item_name_col  = 'names';

            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin-owned dynamic SQL; values are sanitized/prepared and direct query is intentional.
            $has_group_names = $wpdb->get_var("SHOW COLUMNS FROM {$tbl_groups} LIKE 'group_names'");
            if (!empty($has_group_names)) {
                $group_name_col = 'group_names';
            }

            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin-owned dynamic SQL; values are sanitized/prepared and direct query is intentional.
            $has_item_names = $wpdb->get_var("SHOW COLUMNS FROM {$tbl_addon_items} LIKE 'item_names'");
            if (!empty($has_item_names)) {
                $item_name_col = 'item_names';
            }

            // Canonical structure: addon_id stores add-on group IDs.
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned dynamic SQL; values are sanitized/prepared and direct query is intentional.
            $rows = $wpdb->get_results(
                "SELECT ai.*, ag.min_choice, ag.max_choice, ag.{$group_name_col} AS group_names, ag.id AS group_id, ag.group_order
                 FROM {$tbl_groups} ag
                 INNER JOIN {$tbl_addon_items} ai ON ai.group_id = ag.id
                 WHERE ag.id IN ({$in})
                   AND ai.available = 1
                   AND ag.available = 1
                 ORDER BY ag.group_order ASC, ai.sort_order ASC, ai.id ASC"
            );

            $seen_options = [];

            foreach ($rows as $r) {
                $gid = isset($r->group_id) ? absint($r->group_id) : 0;
                $option_id = isset($r->id) ? absint($r->id) : 0;

                if (!$gid || !$option_id) {
                    continue;
                }

                $unique_key = $gid . ':' . $option_id;
                if (isset($seen_options[$unique_key])) {
                    continue;
                }
                $seen_options[$unique_key] = true;

                if (!isset($groups[$gid])) {
                    $gname = $pick_name((string) $r->group_names, $lang);

                    $min = isset($r->min_choice) ? max(0, absint($r->min_choice)) : 0;
                    $max = isset($r->max_choice) ? max(0, absint($r->max_choice)) : 1;

                    if ($max === 0 && $min > 0) {
                        $max = $min;
                    } elseif ($max > 0 && $max < $min) {
                        $max = $min;
                    }

                    $groups[$gid] = [
                        'id'    => $gid,
                        'name'  => sanitize_text_field($gname ? $gname : 'Add-ons'),
                        'min'   => $min,
                        'max'   => $max,
                        'items' => [],
                    ];
                }

                $raw_name = '';

                if (isset($r->$item_name_col) && $r->$item_name_col !== '') {
                    $raw_name = (string) $r->$item_name_col;
                } elseif (isset($r->names) && $r->names !== '') {
                    $raw_name = (string) $r->names;
                } elseif (isset($r->name) && $r->name !== '') {
                    $raw_name = (string) $r->name;
                } elseif (isset($r->title) && $r->title !== '') {
                    $raw_name = (string) $r->title;
                }

                $addon_name = $pick_name($raw_name, $lang);

                $addon_price = 0;

                if (!empty($r->price)) {
                    $tmp = json_decode((string) $r->price, true);

                    if (is_array($tmp)) {
                        $upper = array_change_key_case($tmp, CASE_UPPER);
                        if (isset($upper[$currency])) {
                            $addon_price = (float) $upper[$currency];
                        }
                    } elseif (is_numeric($r->price)) {
                        $addon_price = (float) $r->price;
                    }
                }

                if ($addon_price <= 0) {
                    $c = strtoupper($currency);
                    $c_lower = strtolower($currency);
                    $try_cols = [
                        'price_' . $c,
                        'price_' . $c_lower,
                        'price_' . $currency,
                    ];

                    if ($c === 'QAR') {
                        $try_cols[] = 'price_QR';
                        $try_cols[] = 'price_qr';
                    }

                    foreach ($try_cols as $col) {
                        if (isset($r->$col) && is_numeric($r->$col)) {
                            $addon_price = (float) $r->$col;
                            break;
                        }
                    }
                }

                $groups[$gid]['items'][] = [
                    'id'    => $option_id,
                    'name'  => sanitize_text_field($addon_name ? $addon_name : 'Option'),
                    'price' => $addon_price,
                ];
            }
        }

        // Description (supports multilingual fields)
        $desc = $pick_field($it, 'desc', $lang);
        if ($desc === '' && isset($it->display_desc) && $it->display_desc !== '') {
            $desc = (string) $it->display_desc;
        } elseif ($desc === '' && isset($it->desc) && $it->desc !== '') {
            $desc = (string) $it->desc;
        } elseif ($desc === '' && isset($it->description) && $it->description !== '') {
            $desc = (string) $it->description;
        }

        // Image (fallback to common column names)
        $image = '';
        if (isset($it->image) && $it->image) {
            $image = (string) $it->image;
        } elseif (isset($it->image_url) && $it->image_url) {
            $image = (string) $it->image_url;
        } elseif (isset($it->img) && $it->img) {
            $image = (string) $it->img;
        }


        return [
            'id' => $item_id,
            'name' => $name,
            'desc' => $desc,
            'description' => $desc,
            'price' => $price,
            // Item image URL (used for cart thumbnails and add-ons modal preview)
            'image' => $image,
            'currency' => $currency,
            'groups' => array_values($groups),
        ];
    }

    /**
     * Calculate order totals for a submitted cart.
     *
     * Cart item schema (minimum):
     * - item_id (int)
     * - qty (int)
     * - unit_price (float)
     * - addons (array) each addon may include price (float)
     */
    public static function calculate_totals($cart, $currency, $order_type, $zone_id, $tip_amount = null) {
        $cart = is_array($cart) ? $cart : [];
        $currency = strtoupper(sanitize_text_field($currency ?: ''));
        if (!$currency) {
            $currs = get_option('mimamenu_active_currencies', ['USD']);
            $currs = is_array($currs) ? array_values(array_filter(array_map('trim', (array) $currs))) : ['USD'];
            $currency = strtoupper((string) ($currs[0] ?? 'USD'));
        }
        $order_type = sanitize_key($order_type);
        if (!in_array($order_type, ['delivery','pickup'], true)) {
            $order_type = 'delivery';
        }

        $s = self::get_settings();

        // Subtotal
        $subtotal = 0.0;
        foreach ($cart as $ci) {
            if (!is_array($ci)) continue;
            $qty = isset($ci['qty']) ? max(1, absint($ci['qty'])) : 1;
            $unit = isset($ci['base_price']) ? (float) $ci['base_price'] : (isset($ci['unit_price']) ? (float) $ci['unit_price'] : 0.0);

            $addons_total = isset($ci['addons_total']) ? (float) $ci['addons_total'] : 0.0;
            if ($addons_total <= 0 && isset($ci['addons']) && is_array($ci['addons'])) {
                foreach ($ci['addons'] as $a) {
                    if (!is_array($a)) continue;
                    $addons_total += isset($a['price']) ? (float) $a['price'] : 0.0;
                }
            }

            $line = ($unit + $addons_total) * $qty;
            $subtotal += $line;
        }

        // Delivery fee
        $delivery_fee = 0.0;
        if ($order_type === 'delivery') {
            $mode = isset($s['delivery_fee_mode']) ? sanitize_key($s['delivery_fee_mode']) : 'zone';
            if ($mode === 'fixed') {
                $delivery_fee = (float) ($s['delivery_fee_fixed'] ?? 0);
            } else {
                // zone-based
                $zone_id = absint($zone_id);
                if ($zone_id) {
                    global $wpdb;
                    $t = MimaMenu_Orders_DB::tables();
                    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin-owned dynamic SQL; values are sanitized/prepared and direct query is intentional.
                    $fee = $wpdb->get_var($wpdb->prepare("SELECT fee FROM {$t['zones']} WHERE id = %d", $zone_id));
                    $delivery_fee = $fee !== null ? (float) $fee : 0.0;
                }
            }
        }

        // Tax
        $tax_amount = 0.0;
        if (!empty($s['tax_enabled'])) {
            $tax_type = isset($s['tax_type']) ? sanitize_key($s['tax_type']) : 'percent';
            $tax_value = (float) ($s['tax_value'] ?? 0);
            if ($tax_type === 'fixed') {
                $tax_amount = max(0.0, $tax_value);
            } else {
                $tax_amount = max(0.0, ($subtotal * $tax_value) / 100.0);
            }
        }

        // Tip
        $tip_out = 0.0;
        if ($tip_amount !== null && $tip_amount !== '') {
            $tip_out = max(0.0, (float) $tip_amount);
        } elseif (!empty($s['tip_enabled'])) {
            $tip_type = isset($s['tip_type']) ? sanitize_key($s['tip_type']) : 'percent';
            $tip_value = (float) ($s['tip_value'] ?? 0);
            if ($tip_type === 'fixed') {
                $tip_out = max(0.0, $tip_value);
            } else {
                $tip_out = max(0.0, ($subtotal * $tip_value) / 100.0);
            }
        }

        $total = $subtotal + $delivery_fee + $tax_amount + $tip_out;

        // Keep 2-decimal monetary values
        return [
            'currency' => $currency,
            'subtotal' => round($subtotal, 2),
            'delivery_fee' => round($delivery_fee, 2),
            'tax_amount' => round($tax_amount, 2),
            'tip_amount' => round($tip_out, 2),
            'total' => round($total, 2),
        ];
    }

    public static function calc_totals($cart_items, $order_type, $currency, $zone_id = 0, $tip_amount = null) {
        $settings = self::get_settings();

        $currency = strtoupper(sanitize_text_field($currency));
        $order_type = sanitize_key($order_type);
        if (!in_array($order_type, ['delivery','pickup'], true)) $order_type = 'delivery';

        $subtotal = 0;
        $lines = [];

        foreach ((array) $cart_items as $ci) {
            if (!is_array($ci)) continue;
            $qty = isset($ci['qty']) ? max(1, absint($ci['qty'])) : 1;
            $unit = isset($ci['base_price']) ? (float) $ci['base_price'] : (isset($ci['unit_price']) ? (float) $ci['unit_price'] : 0);
            $addons_total = isset($ci['addons_total']) ? (float) $ci['addons_total'] : 0;
            if ($addons_total <= 0 && isset($ci['addons']) && is_array($ci['addons'])) {
                foreach ($ci['addons'] as $a) {
                    if (!is_array($a)) continue;
                    $addons_total += isset($a['price']) ? (float) $a['price'] : 0;
                }
            }
            $line = ($unit + $addons_total) * $qty;
            $subtotal += $line;
            $lines[] = $line;
        }

        $delivery_fee = 0;
        if ($order_type === 'delivery') {
            if ($settings['delivery_fee_mode'] === 'fixed') {
                $delivery_fee = (float) $settings['delivery_fee_fixed'];
            } else {
                $zones = self::list_zones();
                foreach ($zones as $z) {
                    if ((int) $z->id === (int) $zone_id && !empty($z->is_active)) {
                        $delivery_fee = (float) $z->fee;
                        break;
                    }
                }
            }
        }

        $tax_amount = 0;
        if (!empty($settings['tax_enabled']) && $settings['tax_value'] > 0) {
            if ($settings['tax_type'] === 'fixed') {
                $tax_amount = (float) $settings['tax_value'];
            } else {
                $tax_amount = ($subtotal * (float) $settings['tax_value']) / 100;
            }
        }

        $tip = 0;
        if ($tip_amount !== null) {
            $tip = (float) $tip_amount;
        } elseif (!empty($settings['tip_enabled']) && $settings['tip_value'] > 0) {
            if ($settings['tip_type'] === 'fixed') {
                $tip = (float) $settings['tip_value'];
            } else {
                $tip = ($subtotal * (float) $settings['tip_value']) / 100;
            }
        }

        $total = $subtotal + $tax_amount + $delivery_fee + $tip;

        return [
            'currency' => $currency,
            'subtotal' => round($subtotal, 2),
            'tax_amount' => round($tax_amount, 2),
            'delivery_fee' => round($delivery_fee, 2),
            'tip_amount' => round($tip, 2),
            'total' => round($total, 2),
        ];
    }

    public static function get_checkout_page_id() {
        return absint(get_option('mimamenu_checkout_page_id', 0));
    }

    public static function get_checkout_url() {
        $page_id = self::get_checkout_page_id();
        if ($page_id && get_post_status($page_id)) {
            $link = get_permalink($page_id);
            if ($link) return $link;
        }
        // Fallback to standard slug.
        return home_url('/checkout/');
    }

    
public static function get_order_status_page_id() {
    return absint(get_option('mimamenu_order_status_page_id', 0));
}

public static function get_order_status_url() {
    $page_id = self::get_order_status_page_id();
    if ($page_id && get_post_status($page_id)) {
        $link = get_permalink($page_id);
        if ($link) return $link;
    }
    return home_url('/order-status/');
}

public static function ensure_order_status_page() {
    $settings = self::get_settings();
    if (empty($settings['enabled'])) {
        return 0;
    }

    $page_id = self::get_order_status_page_id();
    if ($page_id && get_post_status($page_id)) {
        $post = get_post($page_id);
        if ($post && strpos((string)$post->post_content, '[mima_menu_order_status]') === false) {
            wp_update_post([
                'ID' => $page_id,
                'post_content' => "[mima_menu_order_status]\n",
            ]);
        }
        return $page_id;
    }

    $existing = get_page_by_path('order-status');
    if ($existing && !empty($existing->ID)) {
        update_option('mimamenu_order_status_page_id', (int)$existing->ID);
        if (strpos((string)$existing->post_content, '[mima_menu_order_status]') === false) {
            wp_update_post([
                'ID' => (int)$existing->ID,
                'post_content' => "[mima_menu_order_status]\n",
            ]);
        }
        return (int)$existing->ID;
    }

    $new_id = wp_insert_post([
        'post_title'   => 'Order Status',
        'post_name'    => 'order-status',
        'post_status'  => 'publish',
        'post_type'    => 'page',
        'post_content' => "[mima_menu_order_status]\n",
    ], true);

    if (!is_wp_error($new_id) && $new_id) {
        update_option('mimamenu_order_status_page_id', (int)$new_id);
        return (int)$new_id;
    }
    return 0;
}

public static function ensure_checkout_page() {
        $settings = self::get_settings();
        if (empty($settings['enabled'])) {
            return 0;
        }

        $page_id = self::get_checkout_page_id();
        if ($page_id && get_post_status($page_id)) {
            // Ensure shortcode exists.
            $post = get_post($page_id);
            if ($post && strpos((string)$post->post_content, '[mima_menu_checkout]') === false) {
                wp_update_post([
                    'ID' => $page_id,
                    'post_content' => "[mima_menu_checkout]\n",
                ]);
            }
            return $page_id;
        }

        // Try to find an existing page by slug.
        $existing = get_page_by_path('checkout');
        if ($existing && !empty($existing->ID)) {
            update_option('mimamenu_checkout_page_id', (int) $existing->ID);
            if (strpos((string)$existing->post_content, '[mima_menu_checkout]') === false) {
                wp_update_post([
                    'ID' => (int) $existing->ID,
                    'post_content' => "[mima_menu_checkout]\n",
                ]);
            }
            return (int) $existing->ID;
        }

        // Create the page.
        $new_id = wp_insert_post([
            'post_title'   => 'Checkout',
            'post_name'    => 'checkout',
            'post_status'  => 'publish',
            'post_type'    => 'page',
            'post_content' => "[mima_menu_checkout]\n",
        ], true);

        if (!is_wp_error($new_id) && $new_id) {
            update_option('mimamenu_checkout_page_id', (int) $new_id);
            return (int) $new_id;
        }

        return 0;
    }

    public static function normalize_public_page_shortcodes() {
        $replacements = [
            '[easymenu_checkout]' => '[mima_menu_checkout]',
            '[mimamenu_checkout]' => '[mima_menu_checkout]',
            '[easymenu_order_status]' => '[mima_menu_order_status]',
            '[mimamenu_order_status]' => '[mima_menu_order_status]',
            '[easymenu_thankyou]' => '[mima_menu_thankyou]',
            '[mimamenu_thankyou]' => '[mima_menu_thankyou]',
        ];

        $page_ids = [
            absint(get_option('mimamenu_checkout_page_id', 0)),
            absint(get_option('mimamenu_order_status_page_id', 0)),
            absint(get_option('mimamenu_thankyou_page_id', 0)),
        ];

        foreach (array_filter(array_unique($page_ids)) as $page_id) {
            $post = get_post($page_id);
            if (!$post || $post->post_type !== 'page') {
                continue;
            }

            $content = (string) $post->post_content;
            $updated = str_replace(array_keys($replacements), array_values($replacements), $content);

            if ($updated !== $content) {
                wp_update_post([
                    'ID' => $page_id,
                    'post_content' => $updated,
                ]);
            }
        }
    }

}

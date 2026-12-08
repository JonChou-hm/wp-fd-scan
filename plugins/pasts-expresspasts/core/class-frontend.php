<?php
if (!defined('ABSPATH')) {
    exit;
}

class Pasts_Express_Frontend
{
    public static function pasts_express_add_logo_to_method($label, $method)
    {
        $settings = Pasts_Express_Core::get_settings();
        $image = '';

        if (isset($settings['show_logo']) && $settings['show_logo'] === 'yes') {
            $image = '<img src="' . PASTS_EXPRESS_URL . 'assets/img/post_logo_s.png" alt="Post"/>';
        }
        if (in_array($method->method_id, array('post', 'pasts-expresspasts', 'post_c'))) {
            $label = $image . $label;
        }

        return $label;
    }

    public static function pasts_express_change_methods_position($rates, $package)
    {
        if (!is_array($rates)) {
            return array();
        }

        $settings = Pasts_Express_Core::get_settings();
        $replaced_key = "_%02d";

        if (empty($settings['position'])) return $rates;
        if (empty(json_decode($settings['position']))) return $rates;

        $new_rates = array();
        $positions = json_decode($settings['position']);
        $new_positions = array();

        foreach ($positions as $position_key => $position) {
            $rate_key = 'post_' . $position_key;
            foreach ($rates as $r_key => $rate) {
                if (strpos($r_key, $rate_key) !== false) {
                    $position = ($position > 0) ? (int)$position - 1 : 0;
                    while (isset($new_positions[sprintf($replaced_key, $position)])) {
                        $position++;
                    }
                    $position = sprintf($replaced_key, $position);
                    $new_positions[$position] = $r_key;
                }
            }
        }

        $next_position = 0;
        foreach ($rates as $rate_key => $rate) {
            if (!in_array($rate_key, $new_positions, true)) {
                while (isset($new_positions[sprintf($replaced_key, $next_position)])) {
                    $next_position++;
                }
                $new_positions[sprintf($replaced_key, $next_position)] = $rate_key;
                $next_position++;
            }
        }
        ksort($new_positions);
        foreach ($new_positions as $rate_key) {
            $new_rates[$rate_key] = $rates[$rate_key];
        }

        return $new_rates;
    }
}

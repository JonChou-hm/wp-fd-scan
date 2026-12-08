<?php
if (!defined('ABSPATH')) {
    exit;
}

class Pasts_Express_Helper
{
    public static function get_methods_asociations()
    {
        $asociations = array();
        $shipping_methods = Pasts_Express_Core::get_configs('method_params');
        foreach ($shipping_methods as $method_name => $method_params) {
            if (!isset($method_params['key']) || !$method_params['is_shipping_method']) continue;
            if ($method_name === 'terminal') $method_name = 'pickup'; //Fix old value

            $asociations[$method_params['key']] = $method_name;
        }
        return $asociations;
    }

    public static function get_allowed_methods($set_name)
    {
        $configs = Pasts_Express_Core::get_configs();

        if (!isset($configs['shipping_sets'][$set_name])) {
            return array('status' => 'error', 'error_code' => '003');
        }

        $allowed_methods = array();
        foreach ($configs['shipping_sets'][$set_name] as $combination => $service) {
            if ($combination === 'courier_call') continue;
            $exploded = explode(' ', $combination);
            if (!isset($exploded[1])) continue;
            if (!in_array($exploded[1], $allowed_methods)) {
                $allowed_methods[] = $exploded[1];
            }
        }
        return $allowed_methods;
    }

    public static function add_msg($msg, $type)
    {
        $user_id = get_current_user_id();
        if ($user_id < 1) {
            return;
        }

        $transient_key = 'pasts_express_notices_' . $user_id;
        $notices = get_transient($transient_key);
        if (!is_array($notices)) {
            $notices = array();
        }

        $notices[] = array(
            'msg' => (string) $msg,
            'type' => (string) $type,
        );

        set_transient($transient_key, $notices, 30 * MINUTE_IN_SECONDS);
    }

    public static function get_allowed_html($allow_scripts = false)
    {
        $allowed_html = wp_kses_allowed_html('post');
        if (!isset($allowed_html['a']) || !is_array($allowed_html['a'])) {
            $allowed_html['a'] = array();
        }
        $allowed_html['a'] = array_merge($allowed_html['a'], array(
            'id' => true,
            'class' => true,
            'style' => true,
            'aria-label' => true,
            'hidden' => true,
        ));

        $allowed_html['form'] = array(
            'action' => true,
            'method' => true,
            'id' => true,
            'class' => true,
            'style' => true,
        );
        $allowed_html['fieldset'] = array(
            'id' => true,
            'class' => true,
            'style' => true,
        );
        $allowed_html['select'] = array(
            'id' => true,
            'class' => true,
            'name' => true,
            'style' => true,
            'hidden' => true,
            'order' => true,
            'data-order' => true,
            'data-id' => true,
            'data-name' => true,
            'data-step1' => true,
            'data-step2' => true,
        );
        $allowed_html['option'] = array(
            'value' => true,
            'selected' => true,
            'id' => true,
            'class' => true,
            'style' => true,
        );
        $allowed_html['optgroup'] = array(
            'label' => true,
            'data-id' => true,
            'id' => true,
            'class' => true,
        );
        $allowed_html['textarea'] = array(
            'id' => true,
            'class' => true,
            'name' => true,
            'rows' => true,
            'style' => true,
            'readonly' => true,
        );
        $allowed_html['input'] = array(
            'type' => true,
            'name' => true,
            'value' => true,
            'id' => true,
            'class' => true,
            'style' => true,
            'checked' => true,
            'selected' => true,
            'placeholder' => true,
            'min' => true,
            'max' => true,
            'step' => true,
            'readonly' => true,
            'disabled' => true,
            'data-id' => true,
            'data-name' => true,
            'data-step1' => true,
            'data-step2' => true,
            'data-step' => true,
            'data-action' => true,
            'order' => true,
        );
        $allowed_html['button'] = array(
            'type' => true,
            'id' => true,
            'class' => true,
            'style' => true,
        );
        $allowed_html['table'] = array(
            'id' => true,
            'class' => true,
            'style' => true,
            'data-id' => true,
            'data-name' => true,
            'data-step1' => true,
            'data-step2' => true,
        );
        $allowed_html['tr'] = array(
            'id' => true,
            'class' => true,
            'style' => true,
            'valign' => true,
        );
        $allowed_html['td'] = array(
            'id' => true,
            'class' => true,
            'style' => true,
            'colspan' => true,
            'scope' => true,
        );
        $allowed_html['th'] = array(
            'id' => true,
            'class' => true,
            'style' => true,
            'colspan' => true,
            'scope' => true,
        );
        $allowed_html['label'] = array(
            'for' => true,
            'class' => true,
            'style' => true,
        );
        $allowed_html['div'] = array(
            'id' => true,
            'class' => true,
            'style' => true,
            'title' => true,
            'data-id' => true,
            'data-action' => true,
            'data-step' => true,
        );
        $allowed_html['span'] = array(
            'id' => true,
            'class' => true,
            'style' => true,
            'hidden' => true,
            'title' => true,
            'data-id' => true,
            'data-step' => true,
        );

        if ($allow_scripts) {
            $allowed_html['script'] = array(
                'id' => true,
                'class' => true,
                'style' => true,
                'type' => true,
            );
        }

        return $allowed_html;
    }

    public static function get_formated_time($value, $value_if_not)
    {
        if (!preg_match("/^(?:2[0-3]|[01][0-9]):[0-5][0-9]$/", $value)) {
            if ((string)(int)$value === $value || is_int($value)) {
                return $value . ':00';
            } else {
                return $value_if_not;
            }
        }

        return $value;
    }

    public static function convert_method_name_to_short($asociations, $method_name, $reverse = false)
    {
        foreach ($asociations as $key => $value) {
            if (!$reverse) {
                if ($method_name === $value) {
                    return $key;
                }
            } else {
                if ($method_name === $key) {
                    return $value;
                }
            }
        }

        return $method_name;
    }
}

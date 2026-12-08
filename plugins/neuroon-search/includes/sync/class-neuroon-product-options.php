<?php
if (!defined('ABSPATH')) {
    exit;
}

final class Neuroon_Product_Options {

    const MAX_AXES = 5;
    const MAX_VALUES_PER_AXIS = 100;
    const MAX_TEXT_LENGTH = 100;

    public static function axes_for($product) {
        $axes = array();

        foreach ($product->get_attributes() as $attribute) {
            if (!is_object($attribute) || !$attribute->get_variation()) {
                continue;
            }

            $attribute_name = (string) $attribute->get_name();
            $slug = sanitize_title($attribute_name);

            $axes[] = array(
                'name' => $attribute_name,
                'slug' => $slug,
                'key' => 'attribute_' . $slug,
                'label' => self::clip(wc_attribute_label($attribute_name, $product)),
                'values' => self::values_for($product, $attribute),
            );
        }

        return $axes;
    }

    public static function fits_limits(array $axes) {
        if (count($axes) > self::MAX_AXES) {
            return false;
        }

        foreach ($axes as $axis) {
            if (count($axis['values']) > self::MAX_VALUES_PER_AXIS) {
                return false;
            }
        }

        return true;
    }

    public static function defaults_for($product) {
        $defaults = array();
        $default_attributes = $product->get_default_attributes();

        if (empty($default_attributes)) {
            return $defaults;
        }

        foreach (self::axes_for($product) as $axis) {
            if (!isset($default_attributes[$axis['slug']])) {
                continue;
            }

            $default_value = (string) $default_attributes[$axis['slug']];
            $name = self::name_for_wc_value($axis['values'], $default_value);

            if ($name !== null) {
                $defaults[] = array('name' => $axis['label'], 'value' => $name);
            }
        }

        return $defaults;
    }

    public static function has_any_option($variation) {
        foreach ($variation->get_variation_attributes() as $value) {
            if ((string) $value === '') {
                return true;
            }
        }

        return false;
    }

    public static function is_directly_purchasable($product) {
        return !in_array($product->get_type(), array('variable', 'grouped', 'external'), true);
    }

    public static function name_for_wc_value(array $values, $wc_value) {
        foreach ($values as $value) {
            if ($value['wc_value'] === $wc_value) {
                return $value['name'];
            }
        }

        return null;
    }

    private static function values_for($product, $attribute) {
        $values = array();

        if ($attribute->is_taxonomy()) {
            $terms = wc_get_product_terms($product->get_id(), $attribute->get_name(), array('fields' => 'all'));

            if (empty($terms) || is_wp_error($terms)) {
                return $values;
            }

            foreach ($terms as $term) {
                $values = self::append_value($values, $term->name, $term->slug);
            }

            return $values;
        }

        $options = $attribute->get_options();

        foreach ((array) $options as $option) {
            $text = self::clip((string) $option);
            $values = self::append_value($values, $text, $text);
        }

        return $values;
    }

    private static function append_value(array $values, $name, $wc_value) {
        $name = self::clip((string) $name);
        $wc_value = self::clip((string) $wc_value);

        if ($name === '' || $wc_value === '') {
            return $values;
        }

        $values[] = array('name' => $name, 'wc_value' => $wc_value);

        return $values;
    }

    private static function clip($text) {
        return mb_substr(trim((string) $text), 0, self::MAX_TEXT_LENGTH);
    }
}

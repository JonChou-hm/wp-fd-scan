<?php
if (!defined('ABSPATH')) {
    exit;
}

final class Neuroon_Product_Combinations {

    const MAX_COMBINATIONS = 500;

    private static $batchFamilies = null;

    public static function begin_batch() {
        self::$batchFamilies = array();
    }

    public static function end_batch() {
        self::$batchFamilies = null;
    }

    public static function for_family($parent) {
        $parent_id = (int) $parent->get_id();

        if (is_array(self::$batchFamilies) && isset(self::$batchFamilies[$parent_id])) {
            return self::$batchFamilies[$parent_id];
        }

        $family = self::build_family($parent);

        if (is_array(self::$batchFamilies)) {
            self::$batchFamilies[$parent_id] = $family;
        }

        return $family;
    }

    private static function build_family($parent) {
        $axes = Neuroon_Product_Options::axes_for($parent);
        $combinations = array();
        $fits = Neuroon_Product_Options::fits_limits($axes) && self::collect_variations($parent, $axes, $combinations);

        return $fits ? array('overflow' => false, 'combinations' => $combinations) : self::overflow();
    }

    private static function collect_variations($parent, array $axes, array &$combinations) {
        $earlier_fixed_sets = array();

        foreach (self::published_variations($parent) as $variation) {
            $fixed = self::fixed_values($variation, $axes);
            $wildcard_axes = self::wildcard_axes($fixed, $axes);

            if (self::expansion_size($wildcard_axes) > self::MAX_COMBINATIONS) {
                return false;
            }

            foreach (self::expand($fixed, $wildcard_axes) as $candidate) {
                if (self::is_covered($candidate, $earlier_fixed_sets)) {
                    continue;
                }

                $combinations[] = self::describe($variation, $candidate, $axes, $wildcard_axes !== array());

                if (count($combinations) > self::MAX_COMBINATIONS) {
                    return false;
                }
            }

            $earlier_fixed_sets[] = $fixed;
        }

        return true;
    }

    private static function expansion_size(array $wildcard_axes) {
        $size = 1;

        foreach ($wildcard_axes as $axis) {
            $size *= count($axis['values']);
        }

        return $size;
    }

    public static function combination_id($variation_id, array $attributes) {
        ksort($attributes);

        return (string) $variation_id . ':' . hash('sha256', http_build_query($attributes));
    }

    public static function resolve($external_id) {
        $variation = self::published_variation_for((string) $external_id);
        $parent = $variation ? wc_get_product($variation->get_parent_id()) : null;
        $matches = $parent ? self::combinations_with_external_id($parent, (string) $external_id) : array();

        if (empty($matches)) {
            return null;
        }

        $combination = array_shift($matches);

        return array(
            'variation_id' => (int) strtok((string) $external_id, ':'),
            'attributes' => $combination['attributes'],
            'selected_options' => $combination['selected_options'],
        );
    }

    private static function published_variation_for($external_id) {
        $variation_id = (int) strtok($external_id, ':');
        $variation = $variation_id > 0 ? wc_get_product($variation_id) : null;
        $is_published_child = $variation && 'publish' === $variation->get_status() && $variation->get_parent_id();

        return $is_published_child ? $variation : null;
    }

    private static function combinations_with_external_id($parent, $external_id) {
        return array_filter(self::for_family($parent)['combinations'], function ($combination) use ($external_id) {
            return $combination['external_id'] === $external_id;
        });
    }

    private static function overflow() {
        return array('overflow' => true, 'combinations' => array());
    }

    private static function published_variations($parent) {
        $variations = array();

        foreach ($parent->get_children() as $child_id) {
            $variation = wc_get_product($child_id);

            if ($variation && $variation->get_status() === 'publish') {
                $variations[] = $variation;
            }
        }

        usort($variations, function ($first, $second) {
            if ($first->get_menu_order() !== $second->get_menu_order()) {
                return $first->get_menu_order() <=> $second->get_menu_order();
            }

            return $first->get_id() <=> $second->get_id();
        });

        return $variations;
    }

    private static function fixed_values($variation, array $axes) {
        $fixed = array();
        $variation_attributes = $variation->get_variation_attributes();

        foreach ($axes as $axis) {
            $value = isset($variation_attributes[$axis['key']]) ? (string) $variation_attributes[$axis['key']] : '';

            if ($value !== '') {
                $fixed[$axis['key']] = $value;
            }
        }

        return $fixed;
    }

    private static function wildcard_axes(array $fixed, array $axes) {
        $wildcards = array();

        foreach ($axes as $axis) {
            if (!array_key_exists($axis['key'], $fixed)) {
                $wildcards[] = $axis;
            }
        }

        return $wildcards;
    }

    private static function expand(array $fixed, array $wildcard_axes) {
        $candidates = array($fixed);

        foreach ($wildcard_axes as $axis) {
            $expanded = array();

            foreach ($candidates as $candidate) {
                foreach ($axis['values'] as $value) {
                    $candidate[$axis['key']] = $value['wc_value'];
                    $expanded[] = $candidate;
                }
            }

            $candidates = $expanded;
        }

        return $candidates;
    }

    private static function is_covered(array $candidate, array $fixed_sets) {
        foreach ($fixed_sets as $fixed) {
            $matches = true;

            foreach ($fixed as $key => $value) {
                if (!isset($candidate[$key]) || $candidate[$key] !== $value) {
                    $matches = false;
                    break;
                }
            }

            if ($matches) {
                return true;
            }
        }

        return false;
    }

    private static function describe($variation, array $candidate, array $axes, $expanded) {
        $attributes = array();
        $selected_options = array();

        foreach ($axes as $axis) {
            $wc_value = $candidate[$axis['key']];
            $attributes[$axis['key']] = $wc_value;
            $selected_options[] = array(
                'name' => $axis['label'],
                'value' => Neuroon_Product_Options::name_for_wc_value($axis['values'], $wc_value) ?? $wc_value,
            );
        }

        $variation_id = (int) $variation->get_id();

        return array(
            'owner_variation_id' => $variation_id,
            'attributes' => $attributes,
            'selected_options' => $selected_options,
            'external_id' => $expanded ? self::combination_id($variation_id, $attributes) : (string) $variation_id,
            'expanded' => $expanded,
        );
    }
}

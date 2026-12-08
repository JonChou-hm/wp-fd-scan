<?php

/**
 * Finds shippable products that have no weight.
 *
 * Freight prices and weight limits depend on the package weight, so a
 * product without a weight is priced with the "Default package weight"
 * setting at checkout, or cannot be priced at all when that setting is
 * empty. The WildRobot settings page uses this report to flag them.
 *
 * @link       https://wildrobot.no
 * @since      1.4.0
 *
 * @package    Wildrobot
 * @subpackage Wildrobot/includes
 */

if (!defined('ABSPATH')) {
    exit;
}

class Wildrobot_Weightless_Products
{
    /**
     * How many products to name in the report.
     */
    const LIST_LIMIT = 5;

    /**
     * How many variations to inspect for an inherited parent weight.
     */
    const VARIATION_SCAN_LIMIT = 200;

    /**
     * Published, non-virtual products without a weight.
     *
     * @return array{count:int, items:array<int, array{id:int, name:string, editUrl:string}>}
     *               `count` is the total; `items` names the first few.
     */
    public static function report()
    {
        $ids = array_merge(self::simple_product_ids(), self::variation_ids());
        $ids = array_values(array_unique($ids));

        $items = [];
        foreach (array_slice($ids, 0, self::LIST_LIMIT) as $id) {
            $product = wc_get_product($id);
            if (!$product) {
                continue;
            }
            $items[] = [
                'id' => (int) $id,
                'name' => $product->get_name(),
                'editUrl' => admin_url(
                    'post.php?post=' . ($product->get_parent_id() ?: $id) . '&action=edit',
                ),
            ];
        }

        return [
            'count' => count($ids),
            'items' => $items,
        ];
    }

    /**
     * Meta query matching an empty, zero or missing `_weight`, on a
     * product that is not virtual.
     *
     * @return array
     */
    private static function meta_query()
    {
        return [
            'relation' => 'AND',
            [
                'relation' => 'OR',
                ['key' => '_weight', 'compare' => 'NOT EXISTS'],
                ['key' => '_weight', 'value' => '', 'compare' => '='],
                ['key' => '_weight', 'value' => 0, 'type' => 'DECIMAL(10,3)', 'compare' => '<='],
            ],
            [
                'relation' => 'OR',
                ['key' => '_virtual', 'compare' => 'NOT EXISTS'],
                ['key' => '_virtual', 'value' => 'yes', 'compare' => '!='],
            ],
        ];
    }

    /**
     * Simple products without a weight. Variable, grouped and external
     * products are not shipped themselves, so they are skipped.
     *
     * @return int[]
     */
    private static function simple_product_ids()
    {
        $query = new WP_Query([
            'post_type' => 'product',
            'post_status' => 'publish',
            'posts_per_page' => -1,
            'fields' => 'ids',
            'no_found_rows' => true,
            'orderby' => 'title',
            'order' => 'ASC',
            'tax_query' => [
                [
                    'taxonomy' => 'product_type',
                    'field' => 'slug',
                    'terms' => ['simple'],
                ],
            ],
            'meta_query' => self::meta_query(),
        ]);

        return array_map('intval', $query->posts);
    }

    /**
     * Variations without a weight of their own whose parent has none
     * either (a variation inherits the parent weight).
     *
     * @return int[]
     */
    private static function variation_ids()
    {
        $query = new WP_Query([
            'post_type' => 'product_variation',
            'post_status' => 'publish',
            'posts_per_page' => self::VARIATION_SCAN_LIMIT,
            'fields' => 'ids',
            'no_found_rows' => true,
            'orderby' => 'ID',
            'order' => 'ASC',
            'meta_query' => self::meta_query(),
        ]);

        $ids = [];
        foreach ($query->posts as $id) {
            $variation = wc_get_product($id);
            if ($variation && (float) $variation->get_weight() <= 0) {
                $ids[] = (int) $id;
            }
        }

        return $ids;
    }
}

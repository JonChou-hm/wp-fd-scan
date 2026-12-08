<?php
/**
 * Plan templates: pure helpers (no WordPress calls), covered by the standalone tests.
 *
 * @package ReordereLite
 */

if (!defined('ABSPATH')) {
    exit;
}

/** Final plan price for a product: flat price, percent off or amount off its regular price. Null when not above 0. */
function rorder_lite_pt_final_price($type, $value, $regular, $decimals = 2) {
    $value = (float) $value;
    $regular = (float) $regular;
    if ('percentage' === $type) {
        $price = $regular - $regular * min(100, $value) / 100;
    } elseif ('amount_off' === $type) {
        $price = $regular - $value;
    } else {
        $price = $value;
    }
    $price = round($price, max(0, (int) $decimals));
    return $price > 0 ? $price : null;
}

/**
 * The product's _subscription_fields after applying a template.
 *
 * Row keys and uids are what subscriptions and shared links remember a plan by, so both are kept: a template plan
 * keeps the row key and uid it was given on this product ($map: template plan uid => array(row key, row uid)), also
 * while it is a draft or cannot be priced (its row is then kept in the map, so its trial and benefits come back with it). On the first link a template plan takes over the existing row with the
 * same schedule (keeping its trial, benefits and uid). New plans get keys never used on this product ($next_key).
 * Rows the template does not have (or has as draft) are removed.
 *
 * @param array $tpl      discount_type, plans (uid, title, count, unit, value, status, badge).
 * @param array $rows     Current _subscription_fields of the product.
 * @param array $map      Saved template-uid => array(key, uid) map of this product (empty on the first link).
 * @param float $regular  Product regular price.
 * @param int   $next_key Smallest key never used on this product.
 * @return array{rows: array, map: array, next_key: int, skipped: string[]}
 */
function rorder_lite_pt_build_rows(array $tpl, array $rows, array $map, $regular, $next_key, $decimals = 2) {
    $keys = array_map('intval', array_keys($rows));
    $next_key = max((int) $next_key, $keys ? max($keys) + 1 : 0);
    $out = array();
    $new_map = array();
    $skipped = array();
    $taken = array();
    foreach ($tpl['plans'] as $plan) {
        $saved = isset($map[$plan['uid']]) ? (array) $map[$plan['uid']] : null;
        if (!$saved && !$map) {
            // First link: the existing row with the same schedule becomes this plan's row (also while hidden).
            foreach ($rows as $k => $row) {
                if (!isset($taken[(int) $k]) && is_array($row) && isset($row['_subs_period'], $row['_subs_period_interval'])
                    && (int) $row['_subs_period'] === (int) $plan['count'] && rtrim((string) $row['_subs_period_interval'], 's') === $plan['unit']) {
                    $saved = array((int) $k, isset($row['_subs_uid']) ? (string) $row['_subs_uid'] : '', $row);
                    break;
                }
            }
        }
        $price = 'active' === $plan['status'] ? rorder_lite_pt_final_price($tpl['discount_type'], $plan['value'], $regular, $decimals) : null;
        if (null === $price) {
            if ('active' === $plan['status']) {
                $skipped[] = $plan['title'];
            }
            if ($saved) {
                // Not offered now: keep its key, uid and product-only fields (trial, benefits) for when it comes back.
                $k = (int) $saved[0];
                $new_map[$plan['uid']] = array($k, isset($saved[1]) ? $saved[1] : '', isset($rows[$k]) && is_array($rows[$k]) ? $rows[$k] : (isset($saved[2]) && is_array($saved[2]) ? $saved[2] : array()));
                $taken[$k] = true;
            }
            continue;
        }
        $key = $saved ? (int) $saved[0] : null;
        if (null === $key || isset($taken[$key])) {
            $key = $next_key++;
        }
        $taken[$key] = true;
        $base = isset($rows[$key]) && is_array($rows[$key]) ? $rows[$key] : ($saved && isset($saved[2]) && is_array($saved[2]) ? $saved[2] : array());
        $uid = !empty($base['_subs_uid']) ? $base['_subs_uid'] : (!empty($saved[1]) ? $saved[1] : $plan['uid']);
        $out[$key] = array_merge($base, array(
            '_subs_uid'             => $uid,
            '_subs_title'           => $plan['title'],
            '_subs_period'          => (string) (int) $plan['count'],
            '_subs_period_interval' => $plan['unit'],
            '_subs_price_field'     => (string) $plan['value'],
            '_subs_price'           => (string) $price,
            '_subs_badge'           => $plan['badge'],
        ));
        $new_map[$plan['uid']] = array($key, $uid);
    }
    // Template order is display order (array order, not key order).
    return array('rows' => $out, 'map' => $new_map, 'next_key' => $next_key, 'skipped' => $skipped);
}

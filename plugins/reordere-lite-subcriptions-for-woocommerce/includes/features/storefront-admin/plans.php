<?php
/**
 * Plans of a simple subscription product, normalised, with the price worked out exactly like the
 * 1.0 add-to-cart (plan price field + the product's discount type against its regular price), so
 * the price shown is the price charged. Plan rows get a stable uid that shared links point at.
 *
 * @package ReordereLite
 */

if (!defined('ABSPATH')) {
    exit;
}

/** Billing units the renewal engine understands. */
function rorder_lite_sf_units() {
    return array('day', 'week', 'month', 'year');
}

/**
 * Normalise one stored plan row of a simple product. Pure (no WordPress calls).
 *
 * @param array  $row           Row of _subscription_fields (_subs_title, _subs_period = count,
 *                              _subs_period_interval = unit, _subs_price_field, _subs_price).
 * @param string $discount_type flat|percentage|amount_off (product meta _subscription_discount_type).
 * @param float  $regular       Regular price of the product.
 * @return array|null uid, title (may be ''), count, unit, price, badge, benefits.
 */
function rorder_lite_sf_normalize_plan(array $row, $discount_type, $regular) {
    if (!isset($row['_subs_period'], $row['_subs_period_interval'])) {
        return null;
    }
    $count = (int) $row['_subs_period'];
    $unit  = rtrim(strtolower(trim((string) $row['_subs_period_interval'])), 's');
    $raw   = isset($row['_subs_price_field']) && '' !== $row['_subs_price_field'] ? (float) $row['_subs_price_field'] : (isset($row['_subs_price']) ? (float) $row['_subs_price'] : 0.0);
    $regular = (float) $regular;
    if ('percentage' === $discount_type) {
        $price = $regular - $regular * $raw / 100;
    } elseif ('amount_off' === $discount_type) {
        $price = max(0, $regular - $raw);
    } else {
        $price = $raw;
    }
    if ($count < 1 || !in_array($unit, rorder_lite_sf_units(), true) || $price <= 0) {
        return null; // the 1.0 checkout would not create a subscription from it
    }
    $title = isset($row['_subs_title']) ? trim((string) $row['_subs_title']) : '';
    // The 1.0 editor pre-fills "Every {{period}} {{interval}}": use the readable default wording instead.
    if (false !== strpos($title, '{{')) {
        $title = '';
    }
    $benefits = array();
    for ($i = 1; $i <= 5; $i++) {
        if (isset($row['_subs_benefit_' . $i]) && '' !== trim((string) $row['_subs_benefit_' . $i])) {
            $benefits[] = trim((string) $row['_subs_benefit_' . $i]);
        }
    }
    $badge = isset($row['_subs_badge']) ? trim((string) $row['_subs_badge']) : '';
    // Free trial of this plan (1.2.0): length and unit, none when the length is 0 or the unit unknown.
    $trial_count = isset($row['_subs_trial_count']) ? (int) $row['_subs_trial_count'] : 0;
    $trial_unit  = isset($row['_subs_trial_unit']) ? rtrim(strtolower(trim((string) $row['_subs_trial_unit'])), 's') : '';
    if ($trial_count < 1 || $trial_count > 999 || !in_array($trial_unit, rorder_lite_sf_units(), true)) {
        $trial_count = 0;
        $trial_unit  = '';
    }
    return array(
        'uid'      => isset($row['_subs_uid']) ? preg_replace('/[^a-z0-9]/', '', strtolower((string) $row['_subs_uid'])) : '',
        'title'    => $title,
        'count'    => $count,
        'unit'     => $unit,
        'price'    => round($price, 4),
        'badge'    => function_exists('mb_substr') ? mb_substr($badge, 0, 30) : substr($badge, 0, 30),
        'benefits' => $benefits,
        'trial'    => $trial_count ? array('count' => $trial_count, 'unit' => $trial_unit) : null,
        'learn_more' => isset($row['_subs_learn_more']) ? trim((string) $row['_subs_learn_more']) : '',
    );
}

/** Whole percent saved by $price against $base (floored so it never over-claims), 0 when none. Pure. */
function rorder_lite_sf_save_percent($price, $base) {
    $price = (float) $price;
    $base  = (float) $base;
    if ($base <= 0 || $price >= $base) {
        return 0;
    }
    return (int) floor((1 - $price / $base) * 100 + 1e-9);
}

/**
 * Product whose plan settings apply: the product itself, or for a WPML/Polylang translation that
 * has no subscription settings of its own, the product in the default language.
 */
function rorder_lite_sf_plan_source_id($id) {
    $id = (int) $id;
    if ('' !== (string) get_post_meta($id, '_enable_subscription', true)) {
        return $id;
    }
    $src = 0;
    if (function_exists('pll_get_post') && function_exists('pll_default_language')) {
        $src = (int) pll_get_post($id, pll_default_language());
    }
    if (!$src) {
        $src = (int) apply_filters('wpml_object_id', $id, 'product', false, apply_filters('wpml_default_language', null));
    }
    return $src > 0 ? $src : $id;
}

/** Plan text in the shopper's language (WPML String Translation / Polylang strings). */
function rorder_lite_sf_translate($text, $name) {
    if ('' === $text) {
        return $text;
    }
    if (function_exists('pll__')) {
        return pll__($text);
    }
    return (string) apply_filters('wpml_translate_single_string', $text, 'ReordeRe plans', $name);
}

/**
 * Plans of a simple product, keyed by the stored row key.
 *
 * @param WC_Product|int $product
 * @return array[]
 */
function rorder_lite_sf_get_plans($product) {
    $product = is_object($product) ? $product : wc_get_product($product);
    if (!$product || !$product->is_type('simple')) {
        return array();
    }
    $src = rorder_lite_sf_plan_source_id($product->get_id());
    if ('yes' !== get_post_meta($src, '_enable_subscription', true)) {
        return array();
    }
    $rows = get_post_meta($src, '_subscription_fields', true);
    if (!is_array($rows) || !$rows) {
        return array();
    }
    $type    = (string) get_post_meta($src, '_subscription_discount_type', true);
    $regular = (float) $product->get_regular_price('edit');
    $plans   = array();
    foreach ($rows as $key => $row) {
        $plan = is_array($row) ? rorder_lite_sf_normalize_plan($row, $type, $regular) : null;
        if (!$plan) {
            continue;
        }
        $plan['key'] = (string) $key;
        $plan['title'] = '' === $plan['title'] ? ucfirst(rorder_lite_sf_every($plan['count'], $plan['unit'])) : $plan['title'];
        if ($plan['uid']) {
            $plan['title'] = rorder_lite_sf_translate($plan['title'], 'plan_' . $plan['uid'] . '_title');
            $plan['badge'] = rorder_lite_sf_translate($plan['badge'], 'plan_' . $plan['uid'] . '_badge');
            foreach ($plan['benefits'] as $i => $b) {
                $plan['benefits'][$i] = rorder_lite_sf_translate($b, 'plan_' . $plan['uid'] . '_benefit_' . ($i + 1));
            }
            $plan['learn_more'] = rorder_lite_sf_translate($plan['learn_more'], 'plan_' . $plan['uid'] . '_learn_more');
        }
        $plans[(string) $key] = $plan;
    }
    return apply_filters('rorder_lite_storefront_plans', $plans, $product);
}

/** "every month", "every 3 weeks". */
function rorder_lite_sf_every($count, $unit) {
    $count = (int) $count;
    switch ($unit) {
        case 'day':
            /* translators: %d: number of days */
            return 1 === $count ? __('every day', 'reordere-lite-subcriptions-for-woocommerce') : sprintf(_n('every %d day', 'every %d days', $count, 'reordere-lite-subcriptions-for-woocommerce'), $count);
        case 'week':
            /* translators: %d: number of weeks */
            return 1 === $count ? __('every week', 'reordere-lite-subcriptions-for-woocommerce') : sprintf(_n('every %d week', 'every %d weeks', $count, 'reordere-lite-subcriptions-for-woocommerce'), $count);
        case 'year':
            /* translators: %d: number of years */
            return 1 === $count ? __('every year', 'reordere-lite-subcriptions-for-woocommerce') : sprintf(_n('every %d year', 'every %d years', $count, 'reordere-lite-subcriptions-for-woocommerce'), $count);
        default:
            /* translators: %d: number of months */
            return 1 === $count ? __('every month', 'reordere-lite-subcriptions-for-woocommerce') : sprintf(_n('every %d month', 'every %d months', $count, 'reordere-lite-subcriptions-for-woocommerce'), $count);
    }
}

/** "/ month", "/ 3 months" (short suffix after a price). */
function rorder_lite_sf_per($count, $unit) {
    $count = (int) $count;
    switch ($unit) {
        case 'day':
            /* translators: %d: number of days */
            return 1 === $count ? __('/ day', 'reordere-lite-subcriptions-for-woocommerce') : sprintf(_n('/ %d day', '/ %d days', $count, 'reordere-lite-subcriptions-for-woocommerce'), $count);
        case 'week':
            /* translators: %d: number of weeks */
            return 1 === $count ? __('/ week', 'reordere-lite-subcriptions-for-woocommerce') : sprintf(_n('/ %d week', '/ %d weeks', $count, 'reordere-lite-subcriptions-for-woocommerce'), $count);
        case 'year':
            /* translators: %d: number of years */
            return 1 === $count ? __('/ year', 'reordere-lite-subcriptions-for-woocommerce') : sprintf(_n('/ %d year', '/ %d years', $count, 'reordere-lite-subcriptions-for-woocommerce'), $count);
        default:
            /* translators: %d: number of months */
            return 1 === $count ? __('/ month', 'reordere-lite-subcriptions-for-woocommerce') : sprintf(_n('/ %d month', '/ %d months', $count, 'reordere-lite-subcriptions-for-woocommerce'), $count);
    }
}

/**
 * First renewal of a plan bought now: same arithmetic as the 1.0 thank-you handler, or the end of the
 * free trial when the line has one (array count, unit).
 */
function rorder_lite_sf_next_payment_ts($plan, $now = null, $trial = null) {
    $now = null === $now ? time() : (int) $now;
    if ($trial) {
        return strtotime('+' . (int) $trial['count'] . ' ' . $trial['unit'], $now);
    }
    return strtotime('+' . (int) $plan['count'] . ' ' . $plan['unit'], $now);
}

/** "14 days", "1 month" (a trial length). */
function rorder_lite_sf_duration($count, $unit) {
    $count = (int) $count;
    switch ($unit) {
        case 'day':
            /* translators: %d: number of days */
            return sprintf(_n('%d day', '%d days', $count, 'reordere-lite-subcriptions-for-woocommerce'), $count);
        case 'week':
            /* translators: %d: number of weeks */
            return sprintf(_n('%d week', '%d weeks', $count, 'reordere-lite-subcriptions-for-woocommerce'), $count);
        case 'year':
            /* translators: %d: number of years */
            return sprintf(_n('%d year', '%d years', $count, 'reordere-lite-subcriptions-for-woocommerce'), $count);
        default:
            /* translators: %d: number of months */
            return sprintf(_n('%d month', '%d months', $count, 'reordere-lite-subcriptions-for-woocommerce'), $count);
    }
}

/** Price as the shop shows it (tax display setting applied). */
function rorder_lite_sf_price_html($product, $amount) {
    return wc_price(wc_get_price_to_display($product, array('price' => (float) $amount, 'qty' => 1)));
}

function rorder_lite_sf_plain($html) {
    return trim(html_entity_decode(wp_strip_all_tags((string) $html), ENT_QUOTES, 'UTF-8'));
}

/** One-time purchase allowed for this product (per-product toggle, on by default). */
function rorder_lite_sf_one_time_allowed($product) {
    return 'yes' !== get_post_meta(rorder_lite_sf_plan_source_id($product->get_id()), '_hide_one_time_subscription', true) && (float) $product->get_price('edit') > 0;
}

/**
 * Every purchase option of a simple product, in display order, with the wording ready.
 *
 * @return array{options: array[], selected: string}
 */
function rorder_lite_sf_purchase_options($product) {
    $plans = rorder_lite_sf_get_plans($product);
    if (!$plans) {
        return array('options' => array(), 'selected' => '');
    }
    $one_time = (float) $product->get_price('edit');
    $regular  = (float) $product->get_regular_price('edit');
    $savings  = 'yes' === rorder_lite_setting('show_savings');
    $options  = array();
    foreach ($plans as $key => $plan) {
        $save = $savings ? rorder_lite_sf_save_percent($plan['price'], $one_time) : 0;
        $per  = rorder_lite_sf_per($plan['count'], $plan['unit']);
        // Free trial shown only to customers who can still have it (one per customer and product).
        $trial = function_exists('rorder_lite_fp_trial_offer') ? rorder_lite_fp_trial_offer($plan, $product) : null;
        $option = array(
            'key'        => (string) $key,
            'type'       => 'plan',
            'title'      => $plan['title'],
            'badge'      => (string) apply_filters('rorder_lite_plan_card_badge', $plan['badge'], $plan, $product),
            'price_html' => rorder_lite_sf_price_html($product, $plan['price']),
            'per'        => $per,
            'was_html'   => $save > 0 ? rorder_lite_sf_price_html($product, $one_time) : '',
            'save'       => $save,
            'terms'      => sprintf(
                /* translators: 1: price, 2: "every month" */
                __('%1$s %2$s until you cancel.', 'reordere-lite-subcriptions-for-woocommerce'),
                rorder_lite_sf_price_html($product, $plan['price']),
                rorder_lite_sf_every($plan['count'], $plan['unit'])
            ),
            'benefits'   => $plan['benefits'],
            'label'      => $plan['title'] . ' - ' . rorder_lite_sf_plain(rorder_lite_sf_price_html($product, $plan['price'])) . ' ' . $per,
            'learn_more' => $plan['learn_more'],
            'trial'      => $trial,
        );
        if ($trial) {
            $option['terms'] = sprintf(
                /* translators: 1: trial length such as "14 days", 2: price, 3: "every month" */
                __('Free for %1$s, then %2$s %3$s until you cancel.', 'reordere-lite-subcriptions-for-woocommerce'),
                rorder_lite_sf_duration($trial['count'], $trial['unit']),
                rorder_lite_sf_price_html($product, $plan['price']),
                rorder_lite_sf_every($plan['count'], $plan['unit'])
            );
            /* translators: %s: trial length such as "14 days" */
            $free = sprintf(__('%s free', 'reordere-lite-subcriptions-for-woocommerce'), rorder_lite_sf_duration($trial['count'], $trial['unit']));
            $option['badge'] = '' === $option['badge'] ? $free : $option['badge'];
            $option['label'] .= ' (' . $free . ')';
        }
        $options[] = $option;
    }
    if (rorder_lite_sf_one_time_allowed($product)) {
        $title = (string) get_option('rorder_one_time_purchase_title', '');
        $title = '' !== $title && 'Default One-Time Purchase' !== $title ? $title : __('One-time purchase', 'reordere-lite-subcriptions-for-woocommerce');
        $one = array(
            'key'        => 'one-time-purchase',
            'type'       => 'one-time',
            'title'      => $title,
            'badge'      => '',
            'price_html' => rorder_lite_sf_price_html($product, $one_time),
            'per'        => '',
            'was_html'   => $product->is_on_sale('edit') && $regular > $one_time ? rorder_lite_sf_price_html($product, $regular) : '',
            'save'       => 0,
            'terms'      => __('Pay once, no subscription.', 'reordere-lite-subcriptions-for-woocommerce'),
            'benefits'   => array(),
            'label'      => $title . ' - ' . rorder_lite_sf_plain(rorder_lite_sf_price_html($product, $one_time)),
            'learn_more' => '',
            'trial'      => null,
        );
        if ('one-time' === rorder_lite_setting('default_choice')) {
            array_unshift($options, $one);
        } else {
            $options[] = $one;
        }
    }
    $want = 'one-time' === rorder_lite_setting('default_choice') ? 'one-time' : 'plan';
    $selected = '';
    foreach (array($want, 'plan', 'one-time') as $type) {
        foreach ($options as $o) {
            if ($type === $o['type']) {
                $selected = $o['key'];
                break 2;
            }
        }
    }
    return array('options' => $options, 'selected' => $selected);
}

/* ---------------------------------------------------------------- Stable plan ids for links */

/** Reference used in shared links: the plan's uid, or its row key when it has none yet. Pure. */
function rorder_lite_sf_plan_ref(array $plan) {
    return '' !== $plan['uid'] ? $plan['uid'] : (string) $plan['key'];
}

/**
 * Plan key a shared-link reference points to, or null when that exact plan no longer exists. Pure.
 * A row key only counts for plans without a uid, so renumbered rows never match old links.
 */
function rorder_lite_sf_plan_key_from_ref(array $plans, $ref) {
    $ref = (string) $ref;
    if ('' === $ref) {
        return null;
    }
    foreach ($plans as $key => $plan) {
        if ('' !== $plan['uid'] && $plan['uid'] === $ref) {
            return (string) $key;
        }
    }
    return isset($plans[$ref]) && '' === $plans[$ref]['uid'] ? $ref : null;
}

/**
 * Give every stored plan row a stable uid and register its texts for translation. Runs whenever
 * the plans are saved, whatever saved them (product editor, bulk tool, wizard).
 */
function rorder_lite_sf_ensure_plan_uids($post_id) {
    $rows = get_post_meta($post_id, '_subscription_fields', true);
    if (!is_array($rows)) {
        return;
    }
    $seen = array();
    $changed = false;
    foreach ($rows as $k => $row) {
        if (!is_array($row)) {
            continue;
        }
        $uid = isset($row['_subs_uid']) ? preg_replace('/[^a-z0-9]/', '', strtolower((string) $row['_subs_uid'])) : '';
        if ('' === $uid || isset($seen[$uid])) { // missing, or duplicated by a copied row
            $uid = strtolower(wp_generate_password(10, false, false));
        }
        $seen[$uid] = true;
        if (!isset($row['_subs_uid']) || $row['_subs_uid'] !== $uid) {
            $rows[$k]['_subs_uid'] = $uid;
            $changed = true;
        }
        rorder_lite_sf_register_strings($uid, $rows[$k]);
    }
    if ($changed) {
        update_post_meta($post_id, '_subscription_fields', $rows); // re-enters once; every row has a uid then
    }
}
add_action('added_post_meta', 'rorder_lite_sf_plan_uids_on_save', 10, 3);
add_action('updated_post_meta', 'rorder_lite_sf_plan_uids_on_save', 10, 3);
function rorder_lite_sf_plan_uids_on_save($meta_id, $post_id, $meta_key) {
    if ('_subscription_fields' === $meta_key && 'product' === get_post_type($post_id)) {
        rorder_lite_sf_ensure_plan_uids($post_id);
    }
}

/** Register a plan's title, badge and benefits with WPML String Translation (no-op without it). */
function rorder_lite_sf_register_strings($uid, array $row) {
    if (!has_action('wpml_register_single_string')) {
        return;
    }
    $texts = array('title' => isset($row['_subs_title']) ? $row['_subs_title'] : '', 'badge' => isset($row['_subs_badge']) ? $row['_subs_badge'] : '', 'learn_more' => isset($row['_subs_learn_more']) ? $row['_subs_learn_more'] : '');
    for ($i = 1; $i <= 5; $i++) {
        $texts['benefit_' . $i] = isset($row['_subs_benefit_' . $i]) ? $row['_subs_benefit_' . $i] : '';
    }
    foreach ($texts as $field => $text) {
        if ('' !== trim((string) $text) && false === strpos((string) $text, '{{')) {
            do_action('wpml_register_single_string', 'ReordeRe plans', 'plan_' . $uid . '_' . $field, (string) $text);
        }
    }
}

// Polylang lists strings registered during the admin request that shows them.
add_action('admin_init', function () {
    if (!function_exists('pll_register_string')) {
        return;
    }
    $ids = get_posts(array('post_type' => 'product', 'posts_per_page' => 300, 'fields' => 'ids', 'meta_key' => '_enable_subscription', 'meta_value' => 'yes', 'lang' => ''));
    foreach ($ids as $id) {
        foreach ((array) get_post_meta($id, '_subscription_fields', true) as $row) {
            if (!is_array($row)) {
                continue;
            }
            foreach (array('_subs_title', '_subs_badge', '_subs_learn_more', '_subs_benefit_1', '_subs_benefit_2', '_subs_benefit_3', '_subs_benefit_4', '_subs_benefit_5') as $f) {
                if (!empty($row[$f]) && false === strpos((string) $row[$f], '{{')) {
                    pll_register_string('plan' . $f, (string) $row[$f], 'ReordeRe plans');
                }
            }
        }
    }
});

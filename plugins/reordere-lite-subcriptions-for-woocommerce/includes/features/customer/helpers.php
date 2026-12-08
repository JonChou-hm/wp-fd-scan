<?php
/**
 * Customer features: pure helpers (no WordPress state), covered by the standalone tests.
 *
 * @package ReordereLite
 */

if (!defined('ABSPATH')) {
    exit;
}

/** Cancellation reasons from the settings textarea: one per line, trimmed, unique, no blanks. */
function rorder_lite_parse_reasons($text) {
    $lines = array_map('trim', preg_split('/\r\n|\r|\n/', (string) $text));
    return array_values(array_unique(array_filter($lines, 'strlen')));
}

/**
 * Next payment after a customer pause ends early. Pausing moved the date on by the whole pause,
 * so the days not used (from today to the pause end) are given back.
 */
function rorder_lite_pause_settled_end($end_ts, $paused_until_ts, $now_ts) {
    if (!$paused_until_ts) {
        return (int) $end_ts;
    }
    $today = strtotime(gmdate('Y-m-d', $now_ts) . ' 00:00:00 UTC');
    $left = max(0, (int) round(($paused_until_ts - $today) / 86400));
    return (int) $end_ts - $left * 86400;
}

/**
 * Next payment after a low-stock pause ends. The paid time that was left when the pause started
 * is kept: resume time + (old next payment - pause start), never earlier than now.
 */
function rorder_lite_stock_resume_end($end_ts, $paused_at_ts, $now_ts) {
    return (int) $now_ts + max(0, (int) $end_ts - (int) $paused_at_ts);
}

/** Next payment when a cancelled subscription is reactivated: the paid-through date, or now if it has passed. */
function rorder_lite_reactivation_end($end_ts, $now_ts) {
    return max((int) $end_ts, (int) $now_ts);
}

/**
 * When a customer cancellation takes effect (free plan: fixed timing, end of the paid period).
 *
 * @return int Timestamp the subscription ends, or 0 for immediately (period already over, not paid, or not running).
 */
function rorder_lite_cancel_effective($status, $end_ts, $now_ts, $period_unpaid) {
    if ($period_unpaid || !in_array($status, array('active', 'paused'), true) || (int) $end_ts <= (int) $now_ts) {
        return 0;
    }
    return (int) $end_ts;
}

/** Low stock: out of stock, or managed stock at or below the threshold. */
function rorder_lite_is_low_stock($in_stock, $manages_stock, $quantity, $threshold) {
    if (!$in_stock) {
        return true;
    }
    return $manages_stock && null !== $quantity && (float) $quantity <= (float) $threshold;
}

/** First locale that is set: WPML order language, Polylang order language, locale saved at checkout, user locale. */
function rorder_lite_pick_locale(array $candidates) {
    foreach ($candidates as $locale) {
        if (is_string($locale) && preg_match('/^[a-z]{2,3}(_[A-Za-z0-9]{2,8})*$/', $locale)) {
            return $locale;
        }
    }
    return '';
}

/** Is a renewal unpaid long enough to expire the subscription? $days 0 = never. */
function rorder_lite_unpaid_expired($order_created_ts, $now_ts, $days) {
    return (int) $days > 0 && (int) $order_created_ts > 0 && ((int) $now_ts - (int) $order_created_ts) >= (int) $days * 86400;
}

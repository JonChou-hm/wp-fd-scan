<?php
/**
 * Free / Pro boundary: plan limits and monthly usage.
 */

if (!defined('ABSPATH')) {
    exit;
}

class PowArticle_Plans {

    /**
     * Features that require an active Pro licence.
     */
    const PRO_FEATURES = array('gsc_recommendations', 'bulk_generation', 'scheduling', 'seo_integration');

    /**
     * Freemius plan name for this site (free, prostarter, proagency).
     */
    public static function plan() {
        return powarticle_is_pro() ? powarticle_plan_name() : 'free';
    }

    /**
     * Human readable plan title.
     */
    public static function plan_title() {
        $titles = array(
            'free'       => __('Free', 'powarticle'),
            'prostarter' => __('Pro Starter', 'powarticle'),
            'proagency'  => __('Pro Agency', 'powarticle'),
        );
        $plan = self::plan();
        return isset($titles[$plan]) ? $titles[$plan] : ucfirst($plan);
    }

    /**
     * Option name holding this month's usage counter.
     */
    private static function usage_option() {
        return 'powarticle_usage_' . gmdate('Y_m');
    }

    /**
     * Articles generated so far this month (informational statistic only —
     * generation with your own key is never limited).
     */
    public static function used() {
        return (int) get_option(self::usage_option(), 0);
    }

    /**
     * Count one generated article in this month's statistics.
     */
    public static function record_generation() {
        update_option(self::usage_option(), self::used() + 1, false);
    }

    /**
     * Articles and ideas counters for the dashboard. Pro sites read the API's
     * usage block (cached); Free sites report the local counter with no quota
     * (quota 0 = unlimited, generation uses the user's own key).
     *
     * @return array{plan:string, articles:array{used:int,quota:int}, ideas:?array{used:int,quota:int}}
     */
    public static function usage() {
        if (PowArticle_Backend::is_available()) {
            $usage = PowArticle_Backend::usage();
            if (is_wp_error($usage)) {
                $usage = PowArticle_Backend::cached_usage();
            }
            if (is_array($usage) && isset($usage['articles'], $usage['ideas'])) {
                return array(
                    'plan'     => self::plan(),
                    'articles' => array('used' => (int) $usage['articles']['used'], 'quota' => (int) $usage['articles']['quota']),
                    'ideas'    => array('used' => (int) $usage['ideas']['used'], 'quota' => (int) $usage['ideas']['quota']),
                );
            }
        }
        return array(
            'plan'     => self::plan(),
            'articles' => array('used' => self::used(), 'quota' => 0),
            'ideas'    => null,
        );
    }

    public static function has_feature($feature) {
        if (!in_array($feature, self::PRO_FEATURES, true)) {
            return true;
        }
        return powarticle_is_pro();
    }

    /**
     * URL of the Freemius pricing page.
     */
    public static function upgrade_url() {
        return function_exists('powarticle_fs') ? powarticle_fs()->get_upgrade_url() : admin_url('admin.php?page=powarticle-pricing');
    }

}

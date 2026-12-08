<?php

if (!defined('ABSPATH')) {
    exit;
}

class Neuroon_Families_Reconciler {

    const STATE_OPTION = 'neuroon_product_families_served';
    const JOB_OPTION = 'neuroon_families_reconcile_job';
    const BATCH_SIZE = 100;

    public static function reconcile() {
        if (!self::is_real_admin_screen()) {
            return false;
        }

        $state = Neuroon_Widget_Source::serves_product_families() ? 'on' : 'off';
        $job = self::pending_job();

        if (!self::plan_needed($state, $job)) {
            return false;
        }

        update_option(self::JOB_OPTION, array('target' => $state, 'page' => 0), false);

        self::kick_pending_drain_if_work();

        return true;
    }

    private static function plan_needed($state, $job) {
        if ($job && $job['target'] === $state) {
            return false;
        }

        $stored = get_option(self::STATE_OPTION, '');

        if ($stored !== $state && !('' === $stored && 'off' === $state)) {
            return true;
        }

        if ($job && class_exists('Neuroon_Cron_Manager')) {
            Neuroon_Cron_Manager::mark_release_state($state);
        }

        update_option(self::STATE_OPTION, $state, true);
        self::forget_job($job);
        self::kick_pending_drain_if_work();

        return false;
    }

    public static function release_abandoned($state) {
        $alive = array();
        $parents = array();
        $families = array();

        foreach (Neuroon_Combination_Index::queued() as $queued_id) {
            $variation = wc_get_product((int) strtok($queued_id, ':'));

            if (!self::is_published_variation($variation) || !self::is_still_served($state, $queued_id, $variation, $families)) {
                continue;
            }

            $alive[] = $queued_id;

            if ('on' === $state) {
                $parents[(int) $variation->get_parent_id()] = true;
            }
        }

        Neuroon_Combination_Index::release_queued($alive);

        foreach (array_keys($parents) as $parent_id) {
            Neuroon_Product_Sync_Manager::queue_products(array($parent_id));
        }
    }

    private static function is_published_variation($variation) {
        return $variation && 'variation' === $variation->get_type() && 'publish' === $variation->get_status();
    }

    private static function is_still_served($state, $queued_id, $variation, array &$families) {
        $variation_id = (string) $variation->get_id();

        if ('off' === $state) {
            return $queued_id === $variation_id;
        }

        if ('on' !== $state || $queued_id === $variation_id || !Neuroon_Product_Options::has_any_option($variation)) {
            return false;
        }

        $parent_id = (int) $variation->get_parent_id();

        if (!isset($families[$parent_id])) {
            $families[$parent_id] = self::existing_combination_ids(wc_get_product($parent_id));
        }

        return in_array($queued_id, $families[$parent_id], true);
    }

    private static function existing_combination_ids($parent) {
        if (!$parent) {
            return array();
        }

        $family = Neuroon_Product_Combinations::for_family($parent);

        return array_values(array_map(function ($combination) {
            return $combination['external_id'];
        }, array_filter($family['combinations'], function ($combination) {
            return $combination['expanded'];
        })));
    }

    private static function kick_pending_drain_if_work() {
        if (class_exists('Neuroon_Cron_Manager')) {
            Neuroon_Cron_Manager::kick_pending_drain_if_work();
        }
    }

    public static function advance($batch_size = self::BATCH_SIZE) {
        $job = self::pending_job();

        if (!$job) {
            return false;
        }

        $parent_ids = self::parent_page($job['page'] + 1, $batch_size);

        foreach ($parent_ids as $parent_id) {
            self::move_parent($job['target'], (int) $parent_id);
        }

        if (count($parent_ids) < $batch_size) {
            update_option(self::STATE_OPTION, $job['target'], true);
            delete_option(self::JOB_OPTION);

            return true;
        }

        $job['page']++;
        update_option(self::JOB_OPTION, $job, false);

        return true;
    }

    public static function pending_job() {
        $job = get_option(self::JOB_OPTION, array());

        if (!is_array($job) || empty($job['target']) || !isset($job['page'])) {
            return null;
        }

        return array('target' => (string) $job['target'], 'page' => (int) $job['page']);
    }

    private static function move_parent($target, $parent_id) {
        $parent = wc_get_product($parent_id);

        if (!$parent || !$parent->is_type('variable')) {
            return;
        }

        if ('off' === $target) {
            Neuroon_Combination_Index::retire($parent_id);
        } else {
            foreach ($parent->get_children() as $child_id) {
                $variation = wc_get_product($child_id);

                if ($variation && Neuroon_Product_Options::has_any_option($variation) && Neuroon_Product_Sync_DB::get_product_status($child_id)) {
                    Neuroon_Combination_Index::enqueue(array((string) $child_id));
                }
            }
        }

        Neuroon_Product_Sync_Manager::queue_products(array($parent_id));
    }

    private static function parent_page($page, $batch_size) {
        return array_map('intval', wc_get_products(array(
            'type' => 'variable',
            'limit' => (int) $batch_size,
            'page' => (int) $page,
            'orderby' => 'ID',
            'order' => 'ASC',
            'return' => 'ids',
        )));
    }

    private static function forget_job($job) {
        if ($job) {
            delete_option(self::JOB_OPTION);
        }
    }

    private static function is_real_admin_screen() {
        return is_admin() && !wp_doing_ajax() && !wp_doing_cron() && !(defined('REST_REQUEST') && REST_REQUEST);
    }
}

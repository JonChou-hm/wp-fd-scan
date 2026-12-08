<?php

if (!defined('ABSPATH')) {
    exit;
}

class Neuroon_Combination_Index {

    const META_KEY = '_neuroon_combination_ids';
    const QUEUE_OPTION = 'neuroon_combination_deletes';
    const DRAIN_LIMIT = 200;

    public static function owned_ids($parent_id, $owner_variation_id = null) {
        $ids = self::indexed_ids($parent_id);

        if (null === $owner_variation_id) {
            return $ids;
        }

        $prefix = (int) $owner_variation_id . ':';

        return array_values(array_filter($ids, function ($id) use ($prefix) {
            return 0 === strpos((string) $id, $prefix);
        }));
    }

    public static function record($parent_id, $owner_variation_id, array $expanded_ids) {
        $parent_id = (int) $parent_id;

        if ($parent_id <= 0) {
            return;
        }

        $owned = self::owned_ids($parent_id, $owner_variation_id);
        $stale = array_values(array_diff($owned, $expanded_ids));

        self::release_queued($expanded_ids);

        if (!empty($stale)) {
            self::enqueue($stale);
        }

        $indexed = self::indexed_ids($parent_id);
        $kept = array_values(array_diff($indexed, $stale));
        $next = array_values(array_unique(array_merge($kept, $expanded_ids)));

        if ($next !== $indexed) {
            self::store($parent_id, $next);
        }
    }

    public static function retire($parent_id, $owner_variation_id = null) {
        $parent_id = (int) $parent_id;
        $owned = self::owned_ids($parent_id, $owner_variation_id);

        if (empty($owned)) {
            return 0;
        }

        self::enqueue($owned);
        self::store($parent_id, array_values(array_diff(self::indexed_ids($parent_id), $owned)));

        return count($owned);
    }

    public static function enqueue(array $ids) {
        $queue = self::queued();
        $merged = array_values(array_unique(array_merge($queue, array_map('strval', $ids))));

        if ($merged !== $queue) {
            update_option(self::QUEUE_OPTION, $merged, false);

            if (empty($queue) && class_exists('Neuroon_Cron_Manager')) {
                Neuroon_Cron_Manager::kick_pending_drain_if_work();
            }
        }
    }

    public static function queued() {
        $queue = get_option(self::QUEUE_OPTION, array());

        return is_array($queue) ? array_values(array_map('strval', $queue)) : array();
    }

    public static function release_queued(array $alive_ids) {
        $queue = self::queued();
        $kept  = array_values(array_diff($queue, array_map('strval', $alive_ids)));

        if ($kept === $queue) {
            return 0;
        }

        if (empty($kept)) {
            delete_option(self::QUEUE_OPTION);
        } else {
            update_option(self::QUEUE_OPTION, $kept, false);
        }

        return count($queue) - count($kept);
    }

    public static function drain() {
        $queue = self::queued();

        if (empty($queue)) {
            return 0;
        }

        $batch = array_slice($queue, 0, self::DRAIN_LIMIT);
        $remaining = array_slice($queue, self::DRAIN_LIMIT);
        $deleted = 0;

        foreach ($batch as $id) {
            if (is_wp_error(Neuroon_Product_Sync_Manager::delete_product_from_api($id))) {
                $remaining[] = $id;
            } else {
                $deleted++;
            }
        }

        if (empty($remaining)) {
            delete_option(self::QUEUE_OPTION);
        } else {
            update_option(self::QUEUE_OPTION, array_values($remaining), false);
        }

        return $deleted;
    }

    private static function indexed_ids($parent_id) {
        $ids = get_post_meta((int) $parent_id, self::META_KEY, true);

        return is_array($ids) ? array_values(array_map('strval', $ids)) : array();
    }

    private static function store($parent_id, array $ids) {
        if (empty($ids)) {
            delete_post_meta((int) $parent_id, self::META_KEY);
            return;
        }

        update_post_meta((int) $parent_id, self::META_KEY, array_values($ids));
    }
}

<?php
namespace ArrkhiveMemory;

defined('ABSPATH') || exit;

/** Changes the record type in place. IDs, contents, attachments and role assignments are unchanged. */
final class RecordSchema
{
    public const LEGACY_RECORD = 'cap_archive_item';
    private const LEGACY_ACTIVITY = 'cap_activity_log';
    private const VERSION = 'arrkhive_memory_record_schema';
    private const ACTIVITY_TARGET = '_cap_activity_object_type';

    public static function reconcile(bool $paid): bool
    {
        $target = $paid ? 'paid-legacy-v1' : 'free-namespaced-v1';
        if (get_option(self::VERSION) === $target) return true;
        $oldRecord = $paid ? Core::TYPE : self::LEGACY_RECORD;
        $newRecord = $paid ? self::LEGACY_RECORD : Core::TYPE;
        $oldActivity = $paid ? Core::ACTIVITY_TYPE : self::LEGACY_ACTIVITY;
        $newActivity = $paid ? self::LEGACY_ACTIVITY : Core::ACTIVITY_TYPE;
        if (! self::rewriteType($oldRecord, $newRecord) || ! self::rewriteType($oldActivity, $newActivity)
            || ! self::rewriteActivityTargets($newActivity, $oldRecord, $newRecord)) return false;

        // Save only after every batch succeeded. An interrupted upgrade can re-run without new IDs.
        update_option(self::VERSION, $target, false);
        return get_option(self::VERSION) === $target;
    }

    private static function rewriteType(string $old, string $new): bool
    {
        global $wpdb;
        for (;;) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Non-destructive schema migration cannot query an unregistered legacy type through the post editor.
            $ids = $wpdb->get_col($wpdb->prepare("SELECT ID FROM {$wpdb->posts} WHERE post_type = %s ORDER BY ID LIMIT 250", $old));
            if ($wpdb->last_error !== '') return false;
            if (! $ids) return true;
            foreach ($ids as $id) {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Keep the original ID, publication time and metadata without firing edit or publish hooks.
                if ($wpdb->update($wpdb->posts, ['post_type' => $new], ['ID' => (int) $id, 'post_type' => $old], ['%s'], ['%d', '%s']) === false) return false;
                clean_post_cache((int) $id);
            }
        }
    }

    private static function rewriteActivityTargets(string $activity, string $old, string $new): bool
    {
        global $wpdb;
        for (;;) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Narrow versioned migration of existing activity pointers, preserving their original record IDs.
            $ids = $wpdb->get_col($wpdb->prepare(
                "SELECT DISTINCT p.ID FROM {$wpdb->posts} AS p JOIN {$wpdb->postmeta} AS m ON m.post_id = p.ID WHERE p.post_type = %s AND m.meta_key = %s AND m.meta_value = %s ORDER BY p.ID LIMIT 250",
                $activity, self::ACTIVITY_TARGET, $old
            ));
            if ($wpdb->last_error !== '') return false;
            if (! $ids) return true;
            foreach ($ids as $id) {
                $id = (int) $id;
                if (update_post_meta($id, self::ACTIVITY_TARGET, $new, $old) === false
                    && in_array($old, get_post_meta($id, self::ACTIVITY_TARGET, false), true)) return false;
            }
        }
    }
}

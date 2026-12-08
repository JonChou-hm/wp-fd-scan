<?php

if (!defined('ABSPATH')) {
    exit;
}

class Neuroon_Autosync_Settings
{
    public static function interval_from_post(array $post, array &$validation_warnings)
    {
        $requested_interval = isset($post['autosync_interval']) ? absint(sanitize_text_field(wp_unslash($post['autosync_interval']))) : 5;
        if ($requested_interval < 5 || $requested_interval > 60 || $requested_interval % 5 !== 0) {
            $validation_warnings[] = sprintf(
                /* translators: %1$d: original (invalid) interval submitted, %2$d: corrected interval in minutes */
                __('Interval %1$d was invalid (must be 5-60 in steps of 5). Set to %2$d minutes.', 'neuroon-search'),
                $requested_interval,
                5
            );
            return 5;
        }
        return $requested_interval;
    }

    public static function batch_size_from_post(array $post, array &$validation_warnings)
    {
        $requested_batch_size = Neuroon_Constants::batch_size_from_request(isset($post['neuroon_batch_size']) ? sanitize_text_field(wp_unslash($post['neuroon_batch_size'])) : null);
        $new_batch_size = max(10, min(500, $requested_batch_size));
        if ($requested_batch_size !== $new_batch_size) {
            $validation_warnings[] = sprintf(
                /* translators: %1$d: original (out-of-range) batch size submitted, %2$d: corrected batch size */
                __('Batch size %1$d was out of range (10-500). Set to %2$d.', 'neuroon-search'),
                $requested_batch_size,
                $new_batch_size
            );
        }
        return $new_batch_size;
    }

    public static function saved_notice($old_enabled, $new_enabled, $new_interval)
    {
        if (!$old_enabled && $new_enabled) {
            return array(
                sprintf(
                    /* translators: %d: auto-sync interval in minutes */
                    __('Auto-sync enabled! Your products will be synced automatically every %d minutes. Pending products and changes will be processed in the background.', 'neuroon-search'),
                    $new_interval
                ),
                'success',
            );
        }
        if ($old_enabled && !$new_enabled) {
            return array(__('Auto-sync disabled. Pending products will not be synced automatically.', 'neuroon-search'), 'warning');
        }
        return array(__('Auto-sync configuration saved successfully.', 'neuroon-search'), 'success');
    }
}

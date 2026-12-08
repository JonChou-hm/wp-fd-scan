<?php

if (!defined('ABSPATH')) {
    exit;
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- A backup must read live, uncached data (and take locks); caching would be wrong here.

/**
 * Persists the single active (or most recent) backup job.
 *
 * Reads bypass the in-request option cache: a long-running worker must see a
 * cancel request written by another request while it is working.
 */
final class SWPB_Job_Store
{
    public const OPTION = 'swpb_job';
    public const CANCEL_OPTION = 'swpb_job_cancel';

    public function load(): ?array
    {
        $job = $this->read(self::OPTION);
        return is_array($job) && !empty($job['id']) ? $job : null;
    }

    public function save(array $job): void
    {
        $job['updated'] = time();
        update_option(self::OPTION, $job, false);
    }

    public function request_cancel(string $job_id): void
    {
        update_option(self::CANCEL_OPTION, $job_id, false);
    }

    public function is_cancel_requested(string $job_id): bool
    {
        return (string)$this->read(self::CANCEL_OPTION) === $job_id;
    }

    public function clear_cancel(): void
    {
        delete_option(self::CANCEL_OPTION);
    }

    /**
     * @return mixed
     */
    private function read(string $name)
    {
        global $wpdb;
        wp_cache_delete($name, 'options');
        $raw = $wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name = %s LIMIT 1", $name));
        return $raw === null ? null : maybe_unserialize($raw);
    }
}

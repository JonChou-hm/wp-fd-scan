<?php
namespace OwnerTrail\Support;
defined('OWNERTRAIL_TESTING') || defined('ABSPATH') || exit;

interface SettingsInterface
{
    const DEFAULTS = array(
        'email_enabled' => false,
        'email_address' => '',
        'notify_severity' => 'high',
        'chunk_size' => 10,
        'retention_days' => 90,
        'last_digest_at' => 0,
        'weekly_summary' => false,
        'last_weekly_at' => 0,
        'last_alert_at' => 0,
        'open_areas' => array(),
        'code_lock' => 'editors',
        'unlock_until' => 0,
    );

    /** @return mixed */
    public function get(string $key, $default = null);

    /** @param mixed $value */
    public function set(string $key, $value): void;

    public function all(): array;
}

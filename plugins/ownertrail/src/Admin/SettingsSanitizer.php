<?php
namespace OwnerTrail\Admin;
defined('OWNERTRAIL_TESTING') || defined('ABSPATH') || exit;

use OwnerTrail\Model\Event;
use OwnerTrail\Support\SettingsInterface;

final class SettingsSanitizer
{
    const MIN_CHUNK = 1;
    const MAX_CHUNK = 50;
    const MIN_RETENTION = 7;
    const MAX_RETENTION = 3650;

    /**
     * Returns only known keys, every value validated or clamped.
     *
     * last_digest_at is deliberately never a key of the returned array: it
     * is internal rate-limit bookkeeping, not a setting a request can ever
     * supply, and omitting it here (rather than forcing it to 0) means
     * Actions::handleSaveSettings() writes every key this method returns
     * without needing to separately remember to preserve it.
     */
    public static function sanitize(array $raw): array
    {
        $defaults = SettingsInterface::DEFAULTS;

        $address = self::email(isset($raw['email_address']) ? $raw['email_address'] : null);
        $flag = RequestGuard::flag(isset($raw['email_enabled']) ? $raw['email_enabled'] : null);

        // A blank address still allows email_enabled to survive when the
        // site has an administration address to fall back on --
        // EmailDigest::maybeSend() already knows how to resolve that
        // fallback. Without this, ticking the box and leaving the address
        // blank (exactly what the settings page tells the admin they can
        // do) would silently save as disabled.
        $hasFallback = (string) get_option('admin_email') !== '';

        $clean = array(
            'email_address' => $address,
            'email_enabled' => $flag && ($address !== '' || $hasFallback),
            'open_areas' => self::openAreas(isset($raw['open_areas']) ? $raw['open_areas'] : null),
            'weekly_summary' => RequestGuard::flag(isset($raw['weekly_summary']) ? $raw['weekly_summary'] : null) && ($address !== '' || $hasFallback),
            'notify_severity' => RequestGuard::enumValue(
                isset($raw['notify_severity']) ? $raw['notify_severity'] : null,
                array(Event::SEVERITY_INFO, Event::SEVERITY_LOW, Event::SEVERITY_MEDIUM, Event::SEVERITY_HIGH),
                $defaults['notify_severity']
            ),
            'chunk_size' => self::clamp($raw, 'chunk_size', $defaults['chunk_size'], self::MIN_CHUNK, self::MAX_CHUNK),
            'retention_days' => self::clamp($raw, 'retention_days', $defaults['retention_days'], self::MIN_RETENTION, self::MAX_RETENTION),
        );

        return $clean;
    }

    /** @param mixed $raw Raw value for the single email_address key (any type; only a string can validate). */
    /**
     * Areas open to change: WordPress core, all themes, all plugins, or one
     * plugin by slug. Anything else is dropped.
     *
     * @param mixed $raw
     *
     * @return string[]
     */
    private static function openAreas($raw): array
    {
        $out = array();
        foreach (is_array($raw) ? $raw : array() as $area) {
            if (!is_string($area)) {
                continue;
            }
            if (in_array($area, array('core', 'themes', 'plugins'), true) || preg_match('/^plugin:[a-z0-9][a-z0-9_-]{0,119}$/', $area)) {
                $out[] = $area;
            }
        }

        return array_values(array_unique($out));
    }

    private static function email($raw): string
    {
        if (!is_string($raw)) {
            return '';
        }

        $trimmed = trim(wp_unslash($raw));
        $value = sanitize_email($trimmed);

        // Rejected rather than repaired. sanitize_email() strips illegal
        // characters, so "ops@example.test\r\nBcc: evil@test" comes back as
        // "ops@example.testBcceviltest" - no header injection survives, but
        // that string is a syntactically valid address and would be saved
        // and used. The admin would think alerts were configured while every
        // digest went to a mailbox that does not exist, which for the one
        // channel this plugin uses to reach anyone is a worse failure than
        // refusing the input. If sanitising changed it, it was not an
        // address.
        if ($value === '' || $value !== $trimmed || !is_email($value)) {
            return '';
        }

        return $value;
    }

    /** @param array<string, mixed> $raw The full raw settings array, keyed by settings key. */
    private static function clamp(array $raw, string $key, int $default, int $min, int $max): int
    {
        if (!isset($raw[$key]) || (!is_string($raw[$key]) && !is_int($raw[$key]))) {
            return $default;
        }

        $value = is_int($raw[$key]) ? (string) $raw[$key] : trim(wp_unslash($raw[$key]));

        if ($value === '' || preg_match('/^-?\d+$/', $value) !== 1) {
            return $default;
        }

        return (int) max($min, min($max, (int) $value));
    }
}

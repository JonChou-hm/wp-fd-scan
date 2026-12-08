<?php

namespace ArrkhiveMemory;

defined('ABSPATH') || exit;

class RoleRegistry
{
    /**
     * @return array<string, string>
     */
    public static function get_roles(): array
    {
        return [
            'secretary' => __('Secretary', 'arrkhive-memory'),
            'treasurer' => __('Treasurer', 'arrkhive-memory'),
            'membership_officer' => __('Membership Officer', 'arrkhive-memory'),
            'events_coordinator' => __('Events Coordinator', 'arrkhive-memory'),
            'webmaster' => __('Webmaster', 'arrkhive-memory'),
            'communications' => __('Communications', 'arrkhive-memory'),
            'archivist' => __('Archivist', 'arrkhive-memory'),
            'president' => __('President', 'arrkhive-memory'),
            'vice_president' => __('Vice President', 'arrkhive-memory'),
            'committee_member' => __('Committee Member', 'arrkhive-memory'),
            'contractor' => __('Contractor', 'arrkhive-memory'),
            'other' => __('Other', 'arrkhive-memory'),
        ];
    }

    public static function get_role_label(string $role_key): string
    {
        $slug = sanitize_key($role_key);
        $roles = self::get_roles();

        if ($slug !== '' && isset($roles[$slug])) {
            return $roles[$slug];
        }

        return '—';
    }

    public static function render_role_options(string $selected = ''): void
    {
        $selected = sanitize_key($selected);

        foreach (self::get_roles() as $slug => $label) {
            printf(
                '<option value="%1$s" %2$s>%3$s</option>',
                esc_attr($slug),
                selected($selected, $slug, false),
                esc_html($label)
            );
        }
    }

    public static function is_valid_role(string $role_key): bool
    {
        $slug = sanitize_key($role_key);

        return $slug !== '' && isset(self::get_roles()[$slug]);
    }

    /**
     * Map a stored steward-role value to a registry slug when it matches exactly.
     */
    public static function resolve_stored_role_key(string $stored): string
    {
        $stored = trim($stored);
        if ($stored === '') {
            return '';
        }

        if (self::is_valid_role($stored)) {
            return sanitize_key($stored);
        }

        foreach (self::get_roles() as $slug => $label) {
            if ($stored === $slug || $stored === $label) {
                return $slug;
            }
        }

        return '';
    }

    /**
     * Stored value that does not match any registry role (free-text legacy).
     */
    public static function get_legacy_stored_role_value(string $stored): string
    {
        $stored = trim($stored);
        if ($stored === '' || self::resolve_stored_role_key($stored) !== '') {
            return '';
        }

        return $stored;
    }

    /**
     * Label for display; registry roles use translated labels, legacy values pass through.
     */
    public static function format_stored_role_label(string $stored): string
    {
        $stored = trim($stored);
        if ($stored === '') {
            return '—';
        }

        $slug = self::resolve_stored_role_key($stored);
        if ($slug !== '') {
            return self::get_role_label($slug);
        }

        return $stored;
    }
}

<?php
/**
 * Settings Versioning, Schema Migration Registry, and Migration Runner.
 *
 * Implements a non-destructive, idempotent migration pipeline that runs safely
 * on admin_init and activation without incurring runtime overhead on frontend requests.
 *
 * @package    Mobile_Footer_Builder
 * @subpackage Mobile_Footer_Builder/includes
 */

defined('ABSPATH') || exit;

class DesignMatra_Mobile_Footer_Builder_Migration {

    /**
     * Current target schema / database version.
     */
    public const TARGET_VERSION = '1.4.0';

    /**
     * Option key storing the installed database version.
     */
    public const OPTION_DB_VERSION = 'designmatra_mobile_footer_builder_db_version';
    public const LEGACY_OPTION_DB_VERSION = 'dmfb_db_version';
    public const OLDER_OPTION_DB_VERSION = 'mfb_db_version';

    /**
     * Backup option key prefix.
     */
    public const BACKUP_KEY_PREFIX = 'designmatra_mobile_footer_builder_settings_backup_';

    /**
     * Retrieve the currently installed schema version.
     *
     * @return string
     */
    public static function get_installed_version(): string {
        $version = get_option(self::OPTION_DB_VERSION);
        if (! empty($version)) {
            return (string) $version;
        }

        // Check legacy db version key
        $legacy_version = get_option(self::LEGACY_OPTION_DB_VERSION);
        if (! empty($legacy_version)) {
            return (string) $legacy_version;
        }

        $older_version = get_option(self::OLDER_OPTION_DB_VERSION);
        if (! empty($older_version)) {
            return (string) $older_version;
        }

        // Check if settings option exists to detect pre-versioning installs
        // Check schema_version in existing or legacy settings
        $existing_settings = get_option(DesignMatra_Mobile_Footer_Builder_Settings::OPTION_KEY);
        if (is_array($existing_settings) && ! empty($existing_settings['schema_version'])) {
            return (string) $existing_settings['schema_version'];
        }

        $legacy_settings = get_option(DesignMatra_Mobile_Footer_Builder_Settings::LEGACY_OPTION_KEY);
        $older_settings = get_option(DesignMatra_Mobile_Footer_Builder_Settings::OLDER_OPTION_KEY);
        if (is_array($legacy_settings) && ! empty($legacy_settings['schema_version'])) {
            return (string) $legacy_settings['schema_version'];
        }
        if (is_array($older_settings) && ! empty($older_settings['schema_version'])) {
            return (string) $older_settings['schema_version'];
        }

        if (! empty($existing_settings) || ! empty($legacy_settings) || ! empty($older_settings)) {
            // Unversioned legacy installs prior to schema versioning need baseline normalization
            return '0.0.0';
        }

        return '0.0.0';
    }

    /**
     * Check if the database requires an upgrade migration.
     *
     * @return bool
     */
    public static function needs_migration(): bool {
        // Migration is needed if current version is less than target,
        // OR if legacy option exists but modern option does not yet exist.
        if (version_compare(self::get_installed_version(), self::TARGET_VERSION, '<')) {
            return true;
        }

        $modern_settings = get_option(DesignMatra_Mobile_Footer_Builder_Settings::OPTION_KEY, null);
        $legacy_settings = get_option(DesignMatra_Mobile_Footer_Builder_Settings::LEGACY_OPTION_KEY, null);
        $older_settings = get_option(DesignMatra_Mobile_Footer_Builder_Settings::OLDER_OPTION_KEY, null);
        if ((null === $modern_settings || empty($modern_settings)) && (! empty($legacy_settings) || ! empty($older_settings))) {
            return true;
        }

        return false;
    }

    /**
     * Admin lifecycle hook: checks and executes migrations safely.
     *
     * Only executes on admin_init for authorized administrators, completely
     * avoiding overhead on public frontend page requests.
     *
     * @return void
     */
    public static function check_and_run(): void {
        if (! current_user_can('manage_options')) {
            return;
        }

        if (! self::needs_migration()) {
            return;
        }

        self::run_migrations();
    }

    /**
     * Registered migrations list ordered by version.
     *
     * @return array<string, callable>
     */
    protected static function get_migration_registry(): array {
        return [
            '1.0.0' => [self::class, 'migrate_to_1_0_0'],
            '1.1.0' => [self::class, 'migrate_to_1_1_0'],
            '1.2.0' => [self::class, 'migrate_to_1_2_0'],
            '1.3.0' => [self::class, 'migrate_to_1_3_0'],
            '1.3.1' => [self::class, 'migrate_to_1_3_1'],
            '1.4.0' => [self::class, 'migrate_to_1_4_0'],
        ];
    }

    /**
     * Run all pending migrations in ascending version sequence.
     *
     * @return bool True if migrations ran successfully or no migration was needed.
     */
    public static function run_migrations(): bool {
        $installed = self::get_installed_version();
        $target    = self::TARGET_VERSION;

        $current_settings = get_option(DesignMatra_Mobile_Footer_Builder_Settings::OPTION_KEY, null);
        $legacy_settings  = get_option(DesignMatra_Mobile_Footer_Builder_Settings::LEGACY_OPTION_KEY, null);
        $older_settings   = get_option(DesignMatra_Mobile_Footer_Builder_Settings::OLDER_OPTION_KEY, null);

        // If canonical settings are empty, adopt the newest legacy settings first, then older settings.
        if (null === $current_settings || (is_array($current_settings) && empty($current_settings))) {
            if (is_array($legacy_settings) && ! empty($legacy_settings)) {
                $current_settings = $legacy_settings;
            } elseif (is_array($older_settings) && ! empty($older_settings)) {
                $current_settings = $older_settings;
            }
        }

        if (! is_array($current_settings)) {
            $current_settings = [];
        }

        // If target version is already satisfied AND modern settings exist, no work needed
        $modern_exists = get_option(self::OPTION_DB_VERSION, null);
        if (! version_compare($installed, $target, '<') && ! empty($modern_exists) && ! empty(get_option(DesignMatra_Mobile_Footer_Builder_Settings::OPTION_KEY, null))) {
            return true;
        }

        // 1. Create a collision-safe, non-destructive safety backup before mutating settings
        if (! empty($current_settings)) {
            $backup_key = self::create_collision_safe_backup($installed, $current_settings);
            if (false === $backup_key) {
                // If saving fails, do not proceed with a migration that requires this backup.
                // Preserve the original legacy settings and return a safe failure result.
                return false;
            }
        }

        $registry = self::get_migration_registry();
        $working_settings = $current_settings;

        // Run each migration in memory. Never advance the stored schema version
        // when a callback throws or returns an invalid result.
        foreach ($registry as $version => $callback) {
            if (version_compare($installed, $version, '<')) {
                if (! is_callable($callback)) {
                    return false;
                }

                try {
                    $migrated_settings = call_user_func($callback, $working_settings);
                } catch (Throwable $exception) {
                    do_action('designmatra_mobile_footer_builder_migration_failed', $installed, $version, $exception);
                    return false;
                }

                if (! is_array($migrated_settings)) {
                    do_action('designmatra_mobile_footer_builder_migration_failed', $installed, $version, 'Migration callback did not return an array.');
                    return false;
                }

                $working_settings = $migrated_settings;
            }
        }

        // 2. Validate and ensure all canonical keys exist.
        $working_settings['schema_version'] = $target;

        // 3. Persist settings first, then verify the actual stored value before
        // updating the database schema version.
        $settings_option = DesignMatra_Mobile_Footer_Builder_Settings::OPTION_KEY;
        $original_canonical_settings = get_option($settings_option, null);
        update_option($settings_option, $working_settings);
        $persisted_settings = get_option($settings_option, null);

        if (! is_array($persisted_settings) || $persisted_settings !== $working_settings) {
            // Restore the pre-migration canonical value if the write did not
            // round-trip exactly. Keep legacy settings untouched for retry.
            if (null === $original_canonical_settings) {
                delete_option($settings_option);
            } else {
                update_option($settings_option, $original_canonical_settings);
            }
            do_action('designmatra_mobile_footer_builder_migration_failed', $installed, $target, 'Migrated settings could not be verified after saving.');
            return false;
        }

        // Only mark the schema as migrated after the settings write is verified.
        update_option(self::OPTION_DB_VERSION, $target);
        $persisted_db_version = get_option(self::OPTION_DB_VERSION, null);

        if ((string) $persisted_db_version !== $target) {
            // Restore the previous canonical settings when the version marker
            // cannot be committed, so a retry starts from the pre-migration state.
            if (null === $original_canonical_settings) {
                delete_option($settings_option);
            } else {
                update_option($settings_option, $original_canonical_settings);
            }
            do_action('designmatra_mobile_footer_builder_migration_failed', $installed, $target, 'Database schema version could not be verified after saving.');
            return false;
        }

        // 4. Invalidate transient caches
        delete_transient('designmatra_mobile_footer_builder_cached_svgs');
        delete_transient('dmfb_cached_svgs');
        delete_transient('mfb_cached_svgs');
        delete_transient('designmatra_mobile_footer_builder_active_conditions');
        delete_transient('dmfb_active_conditions');
        delete_transient('mfb_active_conditions');

        do_action('designmatra_mobile_footer_builder_schema_migrated', $installed, $target, $working_settings);

        return true;
    }

    /**
     * Create a deterministic, collision-safe settings backup.
     *
     * Ensures an existing backup is never overwritten, write verification succeeds,
     * and backups remain non-autoloaded.
     *
     * @param string               $installed_version
     * @param array<string, mixed> $settings
     * @return string|false The option key used for the backup, or false on failure.
     */
    public static function create_collision_safe_backup(string $installed_version, array $settings): string|false {
        $base_key = self::BACKUP_KEY_PREFIX . str_replace('.', '_', $installed_version);
        $candidate_key = $base_key;
        $counter = 1;

        while (false !== get_option($candidate_key, false)) {
            $candidate_key = $base_key . '_' . $counter;
            $counter++;
            if ($counter > 1000) {
                return false;
            }
        }

        // Always save as non-autoloaded option to prevent memory bloat on every page request
        $saved = add_option($candidate_key, $settings, '', 'no');
        if (! $saved) {
            return false;
        }

        // Read back and validate the saved backup
        $verified = get_option($candidate_key, null);
        if ($verified !== $settings) {
            return false;
        }

        return $candidate_key;
    }

    /**
     * Migration 1.0.0: Baseline structure initialization.
     *
     * Maps legacy flat options into structured categories (general, appearance, navigation).
     *
     * @param array<string, mixed> $settings
     * @return array<string, mixed>
     */
    public static function migrate_to_1_0_0(array $settings): array {
        $defaults = DesignMatra_Mobile_Footer_Builder_Settings::get_defaults();

        if (empty($settings)) {
            return $defaults;
        }

        // Migrate flat legacy 'enabled' to general.enabled
        if (isset($settings['enabled']) && ! isset($settings['general']['enabled'])) {
            $settings['general']['enabled'] = (bool) $settings['enabled'];
            unset($settings['enabled']);
        }

        // Migrate flat legacy 'items' to navigation.items
        if (isset($settings['items']) && is_array($settings['items'])) {
            if (! isset($settings['navigation']) || ! is_array($settings['navigation'])) {
                $settings['navigation'] = [];
            }
            if (! isset($settings['navigation']['items'])) {
                $settings['navigation']['items'] = $settings['items'];
            }
            unset($settings['items']);
        }

        // Migrate flat legacy 'bg_color' or 'text_color' to appearance
        if (isset($settings['bg_color']) && ! isset($settings['appearance']['background_color'])) {
            if (! isset($settings['appearance'])) {
                $settings['appearance'] = [];
            }
            $settings['appearance']['background_color'] = $settings['bg_color'];
            unset($settings['bg_color']);
        }
        if (isset($settings['text_color']) && ! isset($settings['appearance']['text_color'])) {
            if (! isset($settings['appearance'])) {
                $settings['appearance'] = [];
            }
            $settings['appearance']['text_color'] = $settings['text_color'];
            unset($settings['text_color']);
        }

        // Migrate flat legacy 'style' array to appearance
        if (isset($settings['style']) && is_array($settings['style'])) {
            if (! isset($settings['appearance'])) {
                $settings['appearance'] = [];
            }
            if (isset($settings['style']['bg_color'])) {
                $settings['appearance']['background_color'] = $settings['style']['bg_color'];
            }
            if (isset($settings['style']['text_color'])) {
                $settings['appearance']['text_color'] = $settings['style']['text_color'];
            }
            unset($settings['style']);
        }

        return $settings;
    }

    /**
     * Migration 1.1.0: Navigation Items normalization and Badge support.
     *
     * Ensures all navigation items contain badge properties and normalizes WooCommerce link types.
     *
     * @param array<string, mixed> $settings
     * @return array<string, mixed>
     */
    public static function migrate_to_1_1_0(array $settings): array {
        if (! isset($settings['navigation']) || ! is_array($settings['navigation'])) {
            return $settings;
        }

        $items_key = isset($settings['navigation']['items']) && is_array($settings['navigation']['items']) ? 'items' : null;
        $items_to_loop = $items_key ? $settings['navigation']['items'] : $settings['navigation'];

        $legacy_alias_map = [
            'wc_shop'       => 'shop',
            'wc_cart'       => 'cart',
            'wc_checkout'   => 'checkout',
            'wc_account'    => 'account',
            'wc_orders'     => 'checkout',
            'wc_categories' => 'categories',
        ];

        foreach ($items_to_loop as $idx => $item) {
            if (! is_array($item)) {
                continue;
            }

            // Normalize legacy link_type aliases
            if (isset($item['link_type']) && isset($legacy_alias_map[$item['link_type']])) {
                $item['link_type'] = $legacy_alias_map[$item['link_type']];
            }

            // Ensure badge fields exist
            if (! array_key_exists('badge_enabled', $item)) {
                $item['badge_enabled'] = false;
            }
            if (! array_key_exists('badge_type', $item)) {
                $item['badge_type'] = 'none';
            }
            if (! array_key_exists('custom_badge_value', $item)) {
                $item['custom_badge_value'] = '';
            }
            if (! array_key_exists('target', $item)) {
                $item['target'] = '_self';
            }

            if ($items_key) {
                $settings['navigation']['items'][$idx] = $item;
            } else {
                $settings['navigation'][$idx] = $item;
            }
        }

        return $settings;
    }

    /**
     * Migration 1.2.0: Dynamic Actions, WooCommerce Integration, and CSS hardening.
     *
     * Ensures modern dynamic actions resolution keys and complete appearance settings.
     *
     * @param array<string, mixed> $settings
     * @return array<string, mixed>
     */
    public static function migrate_to_1_2_0(array $settings): array {
        $defaults = DesignMatra_Mobile_Footer_Builder_Settings::get_defaults();

        // 1. Ensure appearance settings are complete
        if (! isset($settings['appearance']) || ! is_array($settings['appearance'])) {
            $settings['appearance'] = $defaults['appearance'];
        } else {
            $settings['appearance'] = array_merge($defaults['appearance'], $settings['appearance']);
        }

        // 2. Ensure general settings are complete
        if (! isset($settings['general']) || ! is_array($settings['general'])) {
            $settings['general'] = $defaults['general'];
        } else {
            $settings['general'] = array_merge($defaults['general'], $settings['general']);
        }

        // 3. Ensure WooCommerce partition exists
        if (! isset($settings['woocommerce']) || ! is_array($settings['woocommerce'])) {
            $settings['woocommerce'] = $defaults['woocommerce'];
        } else {
            $settings['woocommerce'] = array_merge($defaults['woocommerce'], $settings['woocommerce']);
        }

        // 4. Ensure navigation items have dynamic URLs cleanly computed
        if (isset($settings['navigation']) && is_array($settings['navigation'])) {
            $items_key = isset($settings['navigation']['items']) && is_array($settings['navigation']['items']) ? 'items' : null;
            $items_to_loop = $items_key ? $settings['navigation']['items'] : $settings['navigation'];

            foreach ($items_to_loop as $idx => $item) {
                if (! is_array($item)) {
                    continue;
                }
                $link_type = $item['link_type'] ?? 'custom_url';
                if ($link_type !== 'custom_url' && class_exists('DesignMatra_Mobile_Footer_Builder_Actions')) {
                    $item['url'] = DesignMatra_Mobile_Footer_Builder_Actions::resolve_url($link_type);
                }
                if ($items_key) {
                    $settings['navigation']['items'][$idx] = $item;
                } else {
                    $settings['navigation'][$idx] = $item;
                }
            }
        }

        return $settings;
    }

    /**
     * Migration 1.3.0: Presets, Advanced Appearance, and Glassmorphism schema extension.
     *
     * Non-destructively populates new visual styling controls while preserving all existing user settings.
     *
     * @param array<string, mixed> $settings
     * @return array<string, mixed>
     */
    public static function migrate_to_1_3_0(array $settings): array {
        $defaults = DesignMatra_Mobile_Footer_Builder_Settings::get_defaults();

        if (! isset($settings['appearance']) || ! is_array($settings['appearance'])) {
            $settings['appearance'] = $defaults['appearance'];
        } else {
            // Preserve existing user active color for the new active icon & text fields if not set
            $existing_active = $settings['appearance']['active_color'] ?? '#2563eb';
            if (! isset($settings['appearance']['active_icon_color'])) {
                $settings['appearance']['active_icon_color'] = $existing_active;
            }
            if (! isset($settings['appearance']['active_text_color'])) {
                $settings['appearance']['active_text_color'] = $existing_active;
            }

            // Merge missing keys with canonical defaults
            $settings['appearance'] = array_merge($defaults['appearance'], $settings['appearance']);
        }

        return $settings;
    }

    /**
     * Migration 1.3.1: Defect-fix maintenance schema validation.
     *
     * Idempotently verifies canonical integrity without overwriting existing configurations.
     *
     * @param array<string, mixed> $settings
     * @return array<string, mixed>
     */
    public static function migrate_to_1_3_1(array $settings): array {
        return self::migrate_to_1_3_0($settings);
    }

    /**
     * Migration 1.4.0: Smart Navigation, Drawer Position, and Menu Source schema extension.
     *
     * Populates drawer_menu_id and drawer_position safely if missing, and ensures
     * dynamic action URLs are cleanly synchronized.
     *
     * @param array<string, mixed> $settings
     * @return array<string, mixed>
     */
    public static function migrate_to_1_4_0(array $settings): array {
        $defaults = DesignMatra_Mobile_Footer_Builder_Settings::get_defaults();

        if (! isset($settings['general']) || ! is_array($settings['general'])) {
            $settings['general'] = $defaults['general'];
        } else {
            if (! isset($settings['general']['drawer_menu_id'])) {
                $settings['general']['drawer_menu_id'] = 0;
            }
            if (! isset($settings['general']['drawer_position'])) {
                $settings['general']['drawer_position'] = 'left';
            }
        }

        // Refresh dynamic action URLs in both supported navigation formats:
        // the current navigation.items structure and the older flat structure.
        if (isset($settings['navigation']) && is_array($settings['navigation'])) {
            $items_key = isset($settings['navigation']['items']) && is_array($settings['navigation']['items']) ? 'items' : null;
            $navigation_items = $items_key ? $settings['navigation']['items'] : $settings['navigation'];

            foreach ($navigation_items as $idx => $item) {
                if (! is_array($item)) {
                    continue;
                }

                $link_type = $item['link_type'] ?? 'custom_url';
                if ('custom_url' !== $link_type && class_exists('DesignMatra_Mobile_Footer_Builder_Actions')) {
                    $item['url'] = DesignMatra_Mobile_Footer_Builder_Actions::resolve_url($link_type);
                }

                if ($items_key) {
                    $settings['navigation']['items'][$idx] = $item;
                } else {
                    $settings['navigation'][$idx] = $item;
                }
            }
        }

        return self::migrate_to_1_3_0($settings);
    }
}

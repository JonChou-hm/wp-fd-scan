<?php
/**
 * Procedural helper functions and template tags for Mobile Footer Builder.
 *
 * Provides a clean, standard public API for themes and extensions.
 *
 * @package Mobile_Footer_Builder
 */

defined('ABSPATH') || exit;

/**
 * Retrieve all plugin settings or a specific section.
 *
 * @param string|null $section Optional section key ('general', 'appearance', 'navigation').
 * @param mixed       $default Fallback value if section does not exist.
 * @return mixed
 */
function designmatra_mobile_footer_builder_get_settings(?string $section = null, mixed $default = null): mixed {
        if (null === $section) {
            return DesignMatra_Mobile_Footer_Builder_Settings::get_all();
        }
        return DesignMatra_Mobile_Footer_Builder_Settings::get($section, $default);
    }

/**
 * Check whether the mobile footer is globally enabled.
 *
 * @return bool
 */
function designmatra_mobile_footer_builder_is_footer_enabled(): bool {
        return DesignMatra_Mobile_Footer_Builder_Settings::is_enabled();
    }

/**
 * Retrieve general settings partition.
 *
 * @return array<string, mixed>
 */
function designmatra_mobile_footer_builder_get_general_settings(): array {
        return DesignMatra_Mobile_Footer_Builder_Settings::get_general();
    }

/**
 * Retrieve appearance settings partition.
 *
 * @return array<string, mixed>
 */
function designmatra_mobile_footer_builder_get_appearance(): array {
        return DesignMatra_Mobile_Footer_Builder_Settings::get_appearance();
    }

/**
 * Retrieve the list of configured footer navigation items.
 *
 * @param bool $only_enabled Only return items that are set to enabled. Default true.
 * @return array<int, array<string, mixed>>
 */
function designmatra_mobile_footer_builder_get_footer_items(bool $only_enabled = true): array {
        return DesignMatra_Mobile_Footer_Builder_Settings::get_navigation_items($only_enabled);
    }

/**
 * Get the configured mobile breakpoint in pixels.
 *
 * @return int
 */
function designmatra_mobile_footer_builder_get_breakpoint(): int {
        return DesignMatra_Mobile_Footer_Builder_Settings::get_breakpoint();
    }

/**
 * Get the configured footer height in pixels.
 *
 * @return int
 */
function designmatra_mobile_footer_builder_get_footer_height(): int {
        return DesignMatra_Mobile_Footer_Builder_Settings::get_footer_height();
    }

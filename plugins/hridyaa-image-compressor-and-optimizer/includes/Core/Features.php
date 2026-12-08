<?php
/**
 * Feature Entitlement & Capability Abstraction.
 *
 * Provides a clean internal abstraction for feature gates and commercial entitlement.
 *
 * @package NextGen\Core
 */

namespace NextGen\Core;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Features {

    /**
     * Check if AVIF conversion feature is enabled.
     *
     * In the Free plugin, AVIF is DISABLED by default ($enabled = false).
     * Pro plugin enables AVIF only upon valid cryptographic entitlement.
     *
     * @return bool
     */
    public static function isAvifEnabled(): bool {
        $enabled = false;

        if (defined('NEXTGEN_ENABLE_AVIF')) {
            $enabled = (bool) NEXTGEN_ENABLE_AVIF;
        }

        if (function_exists('apply_filters')) {
            $enabled = (bool) apply_filters('nextgen_enable_avif', $enabled);
        }

        return $enabled;
    }

    /**
     * Check if Hridyaa Pro is active and cryptographically verified.
     *
     * Queries authoritative commercial entitlement state directly.
     *
     * @return bool True if Pro license is active and cryptographically verified.
     */
    public static function isProActive(): bool {
        $active = false;

        if (function_exists('apply_filters')) {
            $active = (bool) apply_filters('nextgen_pro_is_active', false);
        }

        // Backward compatibility fallback if ProEntitlement only hooks nextgen_enable_avif
        if (!$active && function_exists('apply_filters')) {
            $active = (bool) apply_filters('nextgen_enable_avif', false);
        }

        return $active;
    }

    /**
     * Check if Hridyaa Pro add-on is installed and active in WordPress.
     *
     * Queries optional Pro presence via filter hook with safe constant fallback.
     * Does NOT perform licensing, network requests, or database queries.
     *
     * @return bool True if Pro plugin is present and booted.
     */
    public static function isProInstalled(): bool {
        $installed = false;

        if (function_exists('apply_filters')) {
            $installed = (bool) apply_filters('nextgen_pro_is_installed', false);
        }

        if (!$installed && defined('NEXTGEN_PRO_VERSION')) {
            $installed = true;
        }

        return $installed;
    }

    /**
     * Check if WebP conversion feature is enabled (always free).
     *
     * @return bool
     */
    public static function isWebpEnabled(): bool {
        return true;
    }
}

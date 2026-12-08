<?php
/**
 * Feature flags for the workspace UI.
 *
 * Every feature bundled in this plugin is always on. There are no plans,
 * licenses, quotas or usage limits on local CRM features. A separate add-on
 * can announce extra features of its own through the
 * `clientcrafter_addon_features` filter; this plugin never checks a license.
 *
 * @package ClientCrafter
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Feature flags.
 */
class ClientCrafter_Features {

    /**
     * Feature flags passed to the workspace UI.
     *
     * @return array<string, bool|int>
     */
    public static function all() {
        $bundled = array(
            'maxPipelines'       => 0,
            'unlimitedPipelines' => true,
            'customFields'       => true,
            'wpForms'            => true,
            'mrrView'            => true,
        );

        $addon_defaults = array(
            'customObjects'         => false,
            'webhooks'              => false,
            'automations'           => false,
            'whiteLabel'            => false,
            'contractorPermissions' => false,
            'weeklyDigest'          => false,
        );

        /**
         * Lets a separately installed add-on announce the extra features it provides.
         *
         * @param array<string, bool> $addon_defaults Add-on feature flags (all false without an add-on).
         */
        $addon = apply_filters( 'clientcrafter_addon_features', $addon_defaults );
        if ( ! is_array( $addon ) ) {
            $addon = $addon_defaults;
        }
        $flags = $addon_defaults;
        foreach ( $addon_defaults as $key => $default ) {
            if ( array_key_exists( $key, $addon ) ) {
                $flags[ $key ] = (bool) $addon[ $key ];
            }
        }

        // Bundled features cannot be switched off by a filter.
        return array_merge( $flags, $bundled );
    }

    /**
     * Whether an add-on provides network-wide settings inheritance on multisite.
     *
     * @return bool
     */
    public static function multisite_inherit() {
        return (bool) apply_filters( 'clientcrafter_multisite_inherit', false );
    }
}

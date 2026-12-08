<?php

/**
 * Freemius SDK Integration Wrapper
 *
 * Handles initialization of Freemius licensing, automated updates,
 * trial management, and developer dashboard integration.
 *
 * @package Shotgun_Pro_Golf
 */
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
if ( !function_exists( 'shotgun_pro_fs' ) ) {
    /**
     * Create a helper function for easy SDK access.
     *
     * @return Freemius|object
     */
    function shotgun_pro_fs() {
        global $shotgun_pro_fs;
        if ( !isset( $shotgun_pro_fs ) ) {
            // Locate Freemius SDK in vendor or freemius directory
            $sdk_candidates = [dirname( __DIR__ ) . '/vendor/freemius/wordpress-sdk-master/start.php', dirname( __DIR__ ) . '/vendor/freemius/start.php', dirname( __DIR__ ) . '/freemius/start.php'];
            $freemius_sdk_path = null;
            foreach ( $sdk_candidates as $candidate ) {
                if ( file_exists( $candidate ) ) {
                    $freemius_sdk_path = $candidate;
                    break;
                }
            }
            if ( $freemius_sdk_path ) {
                require_once $freemius_sdk_path;
                $shotgun_pro_fs = fs_dynamic_init( [
                    'id'               => '42189',
                    'slug'             => 'shotgun-golf-pro',
                    'type'             => 'plugin',
                    'public_key'       => 'pk_0efeaa6b31b1007a62eafa3e2b5ce',
                    'is_premium'       => false,
                    'has_addons'       => false,
                    'has_paid_plans'   => true,
                    'is_org_compliant' => true,
                    'trial'            => [
                        'days'               => 14,
                        'is_require_payment' => true,
                    ],
                    'menu'             => [
                        'slug'       => 'shotgun-golf-pro',
                        'first-path' => 'admin.php?page=shotgun-golf-pro',
                        'account'    => true,
                        'pricing'    => true,
                        'contact'    => true,
                        'support'    => false,
                    ],
                    'is_live'          => true,
                ] );
            } else {
                /**
                 * Lightweight Fallback Shim for development when Freemius SDK is not yet bundled.
                 * Simulates the Freemius API surface so the codebase never breaks.
                 */
                $shotgun_pro_fs = new class {
                    public function is_paying() : bool {
                        return (bool) apply_filters( 'shotgun_pro_is_paying', false );
                    }

                    public function can_use_premium_code() : bool {
                        return $this->is_paying();
                    }

                    public function is_plan( string $plan ) : bool {
                        return false;
                    }

                    public function get_upgrade_url() : string {
                        return admin_url( 'admin.php?page=shotgun-golf-pro-pricing' );
                    }

                    public function get_account_url() : string {
                        return admin_url( 'admin.php?page=shotgun-golf-pro-account' );
                    }

                    public function is_registered() : bool {
                        return false;
                    }

                    public function add_filter(
                        string $tag,
                        callable $function_to_add,
                        int $priority = 10,
                        int $accepted_args = 1
                    ) : void {
                        add_filter(
                            'fs_' . $tag,
                            $function_to_add,
                            $priority,
                            $accepted_args
                        );
                    }

                }
;
            }
        }
        return $shotgun_pro_fs;
    }

    // Initialize Freemius
    shotgun_pro_fs();
    // Signal that SDK was initiated
    do_action( 'shotgun_pro_fs_loaded' );
}
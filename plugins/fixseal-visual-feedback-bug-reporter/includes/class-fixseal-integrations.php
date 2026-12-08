<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Deprecated compatibility shim.
 *
 * Project-management integrations are provided by separate add-on plugins and
 * are not included in the WordPress.org build.
 */
class FixSeal_Integrations {
    const OPTION_KEY = 'fixseal_integrations';

    public static function platforms(): array {
        return apply_filters( 'fixseal_integration_platforms', [] );
    }

    public static function get_config(): array {
        $config = get_option( self::OPTION_KEY, [] );
        return is_array( $config ) ? $config : [];
    }

    public static function get_active_platform(): string {
        return '';
    }

    public static function build_ticket_data( int $post_id ): array {
        return apply_filters( 'fixseal_ticket_data', [], $post_id );
    }

    public static function push( int $post_id, array $overrides = [] ): array {
        return apply_filters( 'fixseal_integration_push_result', [
            'success' => false,
            'message' => 'No FixSeal integration add-on is active.',
        ], $post_id, $overrides );
    }
}

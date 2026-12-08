<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class FixSeal_Check_Updates {

    public $id = 'updates';

    public function run() {
        if ( ! function_exists( 'wp_get_update_data' ) ) {
            require_once ABSPATH . 'wp-admin/includes/update.php';
        }
        if ( ! function_exists( 'get_plugin_data' ) ) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }

        // Refresh transients to get accurate data
        wp_version_check( [], true );
        wp_update_plugins();
        wp_update_themes();

        $update_data = wp_get_update_data();
        $total       = (int) ( $update_data['counts']['total']     ?? 0 );
        $core        = (int) ( $update_data['counts']['wordpress'] ?? 0 );

        // Collect plugin names with pending updates
        $plugin_updates = get_site_transient( 'update_plugins' );
        $pending_plugins = [];

        if ( ! empty( $plugin_updates->response ) ) {
            foreach ( array_keys( $plugin_updates->response ) as $plugin_file ) {
                $path = WP_PLUGIN_DIR . '/' . $plugin_file;
                if ( file_exists( $path ) ) {
                    $data              = get_plugin_data( $path, false, false );
                    $pending_plugins[] = $data['Name'] ?: $plugin_file;
                }
            }
        }

        if ( $total === 0 ) {
            return $this->result( 'ok', 100, 'All plugins, themes, and WordPress core are up to date', [ 'total' => 0, 'core' => 0, 'plugins' => [] ] );
        }

        if ( $core > 0 || $total >= 5 ) {
            $msg = $core > 0
                ? "WordPress core update available + {$total} total updates pending"
                : "{$total} updates pending — potential security risk";
            return $this->result( 'critical', 20, $msg, [ 'total' => $total, 'core' => $core, 'plugins' => $pending_plugins ] );
        }

        return $this->result( 'warning', 60, "{$total} update(s) available", [ 'total' => $total, 'core' => $core, 'plugins' => $pending_plugins ] );
    }

    private function result( $status, $score, $message, $detail ) {
        return [
            'check'    => $this->id,
            'status'   => $status,
            'score'    => $score,
            'message'  => $message,
            'detail'   => $detail,
            'fixed_at' => null,
        ];
    }
}

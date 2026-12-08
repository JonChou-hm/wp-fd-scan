<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class FixSeal_Check_Elementor {

    public $id = 'elementor';

    public function run() {
        $elementor_active = defined( 'ELEMENTOR_VERSION' )
            || ( function_exists( 'is_plugin_active' ) && is_plugin_active( 'elementor/elementor.php' ) );

        if ( ! $elementor_active ) {
            return [
                'check'    => $this->id,
                'status'   => 'skip',
                'score'    => 100,
                'message'  => 'Elementor is not active',
                'detail'   => [],
                'fixed_at' => null,
            ];
        }

        global $wpdb;

        // Count total Elementor pages for the skip heuristic
        $total_pages = (int) $wpdb->get_var( // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            "SELECT COUNT(*) FROM {$wpdb->postmeta}
             WHERE meta_key = '_elementor_edit_mode' AND meta_value = 'builder'"
        );

        // If more than 50 pages, only check homepage (too slow to crawl all)
        if ( $total_pages > 50 ) {
            $pages_to_check = [ [ 'post_title' => 'Homepage', 'url' => get_home_url() ] ];
        } else {
            $rows = $wpdb->get_results( // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                "SELECT p.ID, p.post_title, p.guid
                 FROM {$wpdb->posts} p
                 INNER JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id
                 WHERE pm.meta_key = '_elementor_edit_mode' AND pm.meta_value = 'builder'
                   AND p.post_status = 'publish'
                 ORDER BY p.post_modified DESC LIMIT 10",
                ARRAY_A
            );
            $pages_to_check = array_map( fn( $r ) => [
                'post_title' => $r['post_title'],
                'url'        => get_permalink( $r['ID'] ) ?: $r['guid'],
            ], $rows ?: [] );
        }

        if ( empty( $pages_to_check ) ) {
            return [
                'check'    => $this->id,
                'status'   => 'ok',
                'score'    => 100,
                'message'  => 'No published Elementor pages found',
                'detail'   => [],
                'fixed_at' => null,
            ];
        }

        $issues = [];

        foreach ( $pages_to_check as $page ) {
            $response = wp_remote_get( $page['url'], [
                'timeout'    => 10,
                'sslverify'  => false,
                'user-agent' => 'FixSeal-Monitor/1.0',
            ] );

            if ( is_wp_error( $response ) ) {
                continue;
            }

            $body = wp_remote_retrieve_body( $response );

            $has_empty_widget = (bool) preg_match( '/<div[^>]+elementor-widget-container[^>]*>\s*<\/div>/i', $body );
            $has_error_class  = ( false !== strpos( $body, 'elementor-error' ) );

            if ( $has_empty_widget || $has_error_class ) {
                $issues[] = $page['post_title'];
            }
        }

        $count = count( $issues );

        if ( $count === 0 ) {
            return [
                'check'    => $this->id,
                'status'   => 'ok',
                'score'    => 100,
                'message'  => 'All checked Elementor pages render correctly',
                'detail'   => [ 'pages_checked' => count( $pages_to_check ) ],
                'fixed_at' => null,
            ];
        }

        $is_homepage = in_array( 'Homepage', $issues, true );

        if ( $count >= 3 || $is_homepage ) {
            $status = 'critical'; $score = 10;
            $msg    = $is_homepage
                ? 'Homepage has Elementor render failures'
                : "{$count} Elementor pages have render issues";
        } else {
            $status = 'warning'; $score = 50;
            $msg    = "{$count} Elementor page(s) may have render issues";
        }

        return [
            'check'    => $this->id,
            'status'   => $status,
            'score'    => $score,
            'message'  => $msg,
            'detail'   => [ 'affected_pages' => $issues ],
            'fixed_at' => null,
        ];
    }
}

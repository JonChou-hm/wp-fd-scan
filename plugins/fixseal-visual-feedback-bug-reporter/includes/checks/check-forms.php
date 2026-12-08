<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class FixSeal_Check_Forms {

    public $id = 'forms';

    public function run() {
        $has_gf  = class_exists( 'GFAPI' );
        $has_cf7 = class_exists( 'WPCF7' );
        $has_wpf = class_exists( 'WPForms' );

        if ( ! $has_gf && ! $has_cf7 && ! $has_wpf ) {
            return [
                'check'    => $this->id,
                'status'   => 'skip',
                'score'    => 100,
                'message'  => 'No supported form plugins active (Gravity Forms, CF7, WPForms)',
                'detail'   => [],
                'fixed_at' => null,
            ];
        }

        global $wpdb;

        $issues      = [];
        $form_health = get_option( 'fixseal_form_health', [] );
        $now         = time();
        $week_ago    = $now - WEEK_IN_SECONDS;
        $three_days  = $now - ( 3 * DAY_IN_SECONDS );

        // ─── Gravity Forms ────────────────────────────────────────────────────
        if ( $has_gf ) {
            $entry_table = $wpdb->prefix . 'gf_entry'; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
            if ( $wpdb->get_var( "SHOW TABLES LIKE '{$entry_table}'" ) === $entry_table ) { // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                $forms = GFAPI::get_forms( true ); // active only
                foreach ( $forms as $form ) {
                    $fid  = $form['id'];
                    $last = $wpdb->get_var( $wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
                        "SELECT MAX(date_created) FROM {$entry_table} WHERE form_id = %d", // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
                        $fid
                    ) );
                    $last_ts = $last ? strtotime( $last ) : 0;
                    $key     = 'gf_' . $fid;

                    if ( $last_ts > 0 ) {
                        $form_health[ $key ]['ever_had_entries'] = true;
                        $form_health[ $key ]['last_entry']       = $last_ts;
                    }

                    $had_entries = ! empty( $form_health[ $key ]['ever_had_entries'] );

                    if ( $had_entries && $last_ts < $week_ago ) {
                        $issues[] = [ 'form' => $form['title'], 'severity' => 'critical', 'plugin' => 'Gravity Forms' ];
                    } elseif ( $had_entries && $last_ts < $three_days ) {
                        $issues[] = [ 'form' => $form['title'], 'severity' => 'warning',  'plugin' => 'Gravity Forms' ];
                    }
                }
            }
        }

        // ─── CF7 / WPForms (hook-tracked) ────────────────────────────────────
        foreach ( [ 'cf7' => 'Contact Form 7', 'wpf' => 'WPForms' ] as $key => $label ) {
            if ( ! isset( $form_health[ $key . '_last' ] ) ) {
                continue; // no data yet
            }
            $last_ts = (int) $form_health[ $key . '_last' ];
            if ( $last_ts < $week_ago ) {
                $issues[] = [ 'form' => $label, 'severity' => 'critical', 'plugin' => $label ];
            } elseif ( $last_ts < $three_days ) {
                $issues[] = [ 'form' => $label, 'severity' => 'warning',  'plugin' => $label ];
            }
        }

        update_option( 'fixseal_form_health', $form_health, false );

        if ( empty( $issues ) ) {
            return [
                'check'    => $this->id,
                'status'   => 'ok',
                'score'    => 100,
                'message'  => 'Form submissions appear healthy',
                'detail'   => [],
                'fixed_at' => null,
            ];
        }

        $has_critical = ! empty( array_filter( $issues, fn( $i ) => $i['severity'] === 'critical' ) );
        $status = $has_critical ? 'critical' : 'warning';
        $score  = $has_critical ? 20 : 60;

        return [
            'check'    => $this->id,
            'status'   => $status,
            'score'    => $score,
            'message'  => count( $issues ) . ' form(s) appear to have stopped receiving submissions',
            'detail'   => [ 'issues' => $issues ],
            'fixed_at' => null,
        ];
    }
}

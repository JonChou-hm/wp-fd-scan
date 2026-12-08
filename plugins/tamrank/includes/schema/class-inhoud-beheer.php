<?php
/**
 * What the admin sees of the background check (1.3.11): one line on the
 * Schema tab with "Check now", a Site Health test, a dashboard notice and a
 * WP-CLI command. See TAMRANK_Inhoud_Uitkomst.
 *
 * @package TamRank
 * @subpackage Schema
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class TAMRANK_Inhoud_Beheer {

    /** Transient (plus user ID): start the full scan on the next audit page load. */
    const SCAN_START = 'tamrank_scan_start_';

    /**
     * Hooks. Admin, AJAX and WP-CLI only.
     */
    public static function init() {
        add_action( 'wp_ajax_tamrank_inhoud_controleer', array( __CLASS__, 'ajax_controleer' ) );
        add_action( 'wp_ajax_tamrank_inhoud_opnieuw', array( __CLASS__, 'ajax_opnieuw' ) );
        add_filter( 'site_status_tests', array( __CLASS__, 'site_health' ) );
        if ( defined( 'WP_CLI' ) && WP_CLI && class_exists( 'WP_CLI' ) ) {
            WP_CLI::add_command( 'tamrank schema check', array( __CLASS__, 'cli_check' ) );
        }
    }

    /**
     * A reason in plain language.
     *
     * @param string $reden Reason code.
     * @return string
     */
    public static function reden_tekst( $reden ) {
        switch ( (string) $reden ) {
            case 'geblokkeerd':
                return tamrank__( 'inhoud_reden_geblokkeerd', 'your server refused the request to its own page' );
            case 'auth':
                return tamrank__( 'inhoud_reden_auth', 'the page asks for a login (basic authentication), as on a staging site' );
            case 'server':
                return tamrank__( 'inhoud_reden_server', 'the page returned a server error' );
            case 'timeout':
                return tamrank__( 'inhoud_reden_timeout', 'the page took longer than 10 seconds to load' );
            case 'niet-gevonden':
                return tamrank__( 'inhoud_reden_niet_gevonden', 'the page answered that it was not found (404 or 410)' );
            case 'onverwacht':
                return tamrank__( 'inhoud_reden_onverwacht', 'the page gave an answer TamRank did not expect' );
            case 'pagecache':
                return tamrank__( 'inhoud_reden_pagecache', 'the answer came from a page cache, not from WordPress' );
            case 'ander-object':
                return tamrank__( 'inhoud_reden_ander_object', 'the page redirects to another page' );
            case 'andere-host':
                return tamrank__( 'inhoud_reden_andere_host', 'the page is on another domain than this site' );
            case 'gewijzigd':
                return tamrank__( 'inhoud_reden_gewijzigd', 'the page changed while it was being checked' );
            case 'te-groot':
                return tamrank__( 'inhoud_reden_te_groot', 'the page is too large to check' );
            case 'onleesbaar':
                return tamrank__( 'inhoud_reden_onleesbaar', 'the page could not be read to the end' );
            case 'bewijs':
                return tamrank__( 'inhoud_reden_bewijs', 'the content was not found back in the page' );
            case 'afgeschermd':
                return tamrank__( 'inhoud_reden_afgeschermd', 'the page is password protected' );
            case 'uitgezet':
                return tamrank__( 'inhoud_reden_uitgezet', 'turned off with the tamrank_schema_render_late filter' );
        }
        return tamrank__( 'inhoud_reden_onbekend', 'unknown reason' );
    }

    /**
     * The status line of one post, as HTML.
     *
     * @param WP_Post $post Post object.
     * @return string
     */
    public static function regel_html( WP_Post $post ) {
        $staat = TAMRANK_Inhoud_Uitkomst::staat( $post );
        if ( 'niet-nodig' === $staat['staat'] ) {
            return '';
        }
        $datum = $staat['tijd'] ? wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $staat['tijd'] ) : '';
        switch ( $staat['staat'] ) {
            case 'gecontroleerd':
                /* translators: %s: date and time */
                $tekst = sprintf( tamrank__( 'inhoud_gecontroleerd_op', 'Content checked on %s' ), $datum );
                $soort = 'success';
                break;
            case 'geen':
                /* translators: 1: date and time, 2: reason */
                $tekst = sprintf( tamrank__( 'inhoud_gecontroleerd_zonder', 'Content checked on %1$s, nothing taken from it: %2$s' ), $datum, self::reden_tekst( $staat['reden'] ) );
                $soort = 'info';
                break;
            case 'mislukt':
                /* translators: %s: reason */
                $tekst = sprintf( tamrank__( 'inhoud_controle_mislukt', 'Check failed: %s' ), self::reden_tekst( $staat['reden'] ) );
                $soort = 'warning';
                break;
            default:
                $tekst = tamrank__( 'inhoud_nog_niet', 'Not checked yet' );
                $soort = 'info';
        }
        return '<div class="tr-notice tr-notice--' . esc_attr( $soort ) . ' tamrank-inhoud-regel" id="tamrank-inhoud-regel"><span class="tamrank-inhoud-regel__tekst">' . esc_html( $tekst ) . '</span> '
            . '<button type="button" class="tr-btn tr-btn--ghost tr-btn--sm tamrank-inhoud-regel__knop" id="tamrank-inhoud-controleer">'
            . '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M21 12a9 9 0 1 1-2.64-6.36" /><polyline points="21 3 21 9 15 9" /></svg>'
            . '<span>' . esc_html( tamrank__( 'inhoud_nu_controleren', 'Check now' ) ) . '</span></button>'
            . '<p class="description">' . esc_html( tamrank__( 'inhoud_uitleg', 'FAQ, HowTo, video, images and a description from your content are taken from a check of this page as a logged-out visitor.' ) ) . '</p></div>';
    }

    /**
     * Print the status line on the Schema tab.
     *
     * @param WP_Post $post Post object.
     */
    public static function print_regel( $post ) {
        if ( $post instanceof WP_Post ) {
            echo self::regel_html( $post ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built with esc_html()/esc_attr() above.
        }
    }

    /**
     * AJAX "Check now": a blocking check of one post, for its editor.
     */
    public static function ajax_controleer() {
        if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'tamrank_schema_detectie' ) ) {
            wp_send_json_error( array( 'message' => tamrank__( 'error_nonce_invalid', 'Invalid security token. Please refresh the page.' ) ) );
        }
        $post_id = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
        if ( ! $post_id || ! current_user_can( 'edit_post', $post_id ) ) {
            wp_send_json_error( array( 'message' => tamrank__( 'error_permission_denied', 'You do not have permission for this action.' ) ) );
        }
        delete_post_meta( $post_id, TAMRANK_Inhoud_Uitkomst::POGING_META );
        // An automatic outcome is detected again first, so the check stores the
        // graph of the current detection; a choice of the user stays as it is.
        $herkend = null;
        $post    = get_post( $post_id );
        if ( $post instanceof WP_Post && TAMRANK_Inhoud_Uitkomst::heeft_automatische_uitkomst( $post ) ) {
            // A click gets one real fetch attempt, as a re-detect does.
            delete_transient( 'tamrank_rendered_source_fail_' . $post_id );
            $resultaat = TAMRANK_Inhoud_Uitkomst::herken( $post );
            if ( $resultaat ) {
                $herkend = TAMRANK_Schema_Detector_Manager::krijg_instantie()->krijg_ui_gegevens( $resultaat, get_post( $post_id ) );
            }
        }
        $uit  = TAMRANK_Inhoud_Uitkomst::proef( $post_id );
        $post = get_post( $post_id );
        wp_send_json_success( array(
            'status'  => $uit['status'],
            'reden'   => $uit['reden'],
            'html'    => $post ? self::regel_html( $post ) : '',
            'herkend' => $herkend,
        ) );
    }

    /**
     * AJAX "Site live? Check again now" on the dashboard (1.3.12): the failed
     * posts go back in the sweep's queue, and the answer carries the audit
     * page that starts the full scan, as "Run scan again" does.
     */
    public static function ajax_opnieuw() {
        if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'tamrank_inhoud_opnieuw' ) ) {
            wp_send_json_error( array( 'message' => tamrank__( 'error_nonce_invalid', 'Invalid security token. Please refresh the page.' ) ) );
        }
        // The capability of the scan itself.
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => tamrank__( 'error_permission_denied', 'You do not have permission for this action.' ) ) );
        }
        // The admin takes over: no second scan start once the site is live.
        delete_option( TAMRANK_Inhoud_Uitkomst::NIET_PUBLIEK_OPTIE );
        // One portion per call (1.3.14); the dashboard calls again while
        // 'over' is above 0.
        $uit = TAMRANK_Inhoud_Uitkomst::herhaal_mislukte();
        wp_send_json_success( array(
            'aantal'   => $uit['gedaan'],
            'over'     => $uit['over'],
            'scan_url' => $uit['over'] > 0 ? '' : self::scan_url(),
        ) );
    }

    /**
     * The audit page, which starts the full scan once on its next load by this
     * user (a short transient, not a token in the address: links the page
     * builds from its own address would carry it along). '' when the audit is
     * switched off.
     *
     * @return string
     */
    public static function scan_url() {
        if ( class_exists( 'TamRank_Features' ) && ! TamRank_Features::is_enabled( 'seo_audit' ) ) {
            return '';
        }
        set_transient( self::SCAN_START . get_current_user_id(), 1, 5 * MINUTE_IN_SECONDS );
        return admin_url( 'admin.php?page=tam-rank-audit' );
    }

    /**
     * Take the one-time scan start of the current user, if there is one, or
     * the one the site's first good check after going live left for the
     * next admin (1.3.13). The caller checks manage_options.
     *
     * @return bool
     */
    public static function neem_scan_start() {
        $sleutel = self::SCAN_START . get_current_user_id();
        if ( get_transient( $sleutel ) ) {
            delete_transient( $sleutel );
            delete_option( TAMRANK_Inhoud_Uitkomst::SCAN_NA_LIVE_OPTIE );
            return true;
        }
        if ( get_option( TAMRANK_Inhoud_Uitkomst::SCAN_NA_LIVE_OPTIE ) ) {
            delete_option( TAMRANK_Inhoud_Uitkomst::SCAN_NA_LIVE_OPTIE );
            return true;
        }
        return false;
    }

    /**
     * Site Health: can TamRank check pages in the background?
     *
     * @param array $tests Tests.
     * @return array
     */
    public static function site_health( $tests ) {
        $tests['direct']['tamrank_achtergrondcontrole'] = array(
            'label' => tamrank__( 'inhoud_health_label', 'TamRank can check your pages in the background' ),
            'test'  => array( __CLASS__, 'site_health_test' ),
        );
        return $tests;
    }

    /**
     * The Site Health result.
     *
     * @return array
     */
    public static function site_health_test() {
        $laatste = get_option( TAMRANK_Inhoud_Uitkomst::LAATSTE_OPTIE );
        $uitleg  = tamrank__( 'inhoud_health_uitleg', 'After you save a page, TamRank opens it once as a logged-out visitor and keeps what is visible there for FAQ, HowTo, video, images and descriptions. Until that works, those parts are left out of the structured data; the rest stays.' );
        $result  = array(
            'label'       => tamrank__( 'inhoud_health_label', 'TamRank can check your pages in the background' ),
            'status'      => 'good',
            'badge'       => array( 'label' => 'TamRank', 'color' => 'blue' ),
            'description' => '<p>' . esc_html( $uitleg ) . '</p>',
            'actions'     => '',
            'test'        => 'tamrank_achtergrondcontrole',
        );
        $probleem = '';
        if ( TAMRANK_Inhoud_Uitkomst::cron_hangt() ) {
            $probleem = tamrank__( 'inhoud_cron_hangt', 'Scheduled tasks of WordPress (WP-Cron) are not running, so TamRank cannot check your pages in the background.' );
        } elseif ( is_array( $laatste ) && 'fout' === $laatste['status'] ) {
            /* translators: %s: reason */
            $probleem = sprintf( tamrank__( 'inhoud_health_mislukt', 'The last check failed: %s.' ), self::reden_tekst( $laatste['reden'] ) );
            if ( 'auth' === $laatste['reden'] ) {
                $probleem .= ' ' . tamrank__( 'inhoud_health_auth', 'On a staging site behind a password, add the login to requests to your own site with the http_request_args filter.' );
            }
        }
        if ( '' !== $probleem ) {
            $result['status']       = 'recommended';
            $result['label']        = tamrank__( 'inhoud_health_label_fout', 'TamRank cannot check your pages in the background' );
            $result['badge']['color'] = 'orange';
            $result['description'] .= '<p>' . esc_html( $probleem ) . '</p>';
        }
        return $result;
    }

    /**
     * The notice on the TamRank dashboard: more than 3 failed posts, the
     * catch-up progress, or WP-Cron not running.
     */
    public static function print_dashboard_melding() {
        if ( ! current_user_can( 'edit_posts' ) ) {
            return;
        }
        $regels = array();
        $soort  = 'info';
        if ( TAMRANK_Inhoud_Uitkomst::cron_hangt() ) {
            $regels[] = esc_html( tamrank__( 'inhoud_cron_hangt', 'Scheduled tasks of WordPress (WP-Cron) are not running, so TamRank cannot check your pages in the background.' ) );
            $soort    = 'warning';
        }
        $fout = TAMRANK_Inhoud_Uitkomst::aantal_fout();
        // Site Health is for those who may open it (1.3.12: a link, not a path in words).
        $sitestatus = current_user_can( 'view_site_health_checks' )
            ? ' <a href="' . esc_url( admin_url( 'site-health.php' ) ) . '">' . esc_html( tamrank__( 'inhoud_sitestatus_link', 'View Site Health' ) ) . '</a>'
            : '';
        $knop = '';
        if ( TAMRANK_Inhoud_Uitkomst::lijkt_niet_publiek() ) {
            // Nearly every check met a server error or a login: the site is not
            // open to visitors yet, which is no fault of the pages themselves.
            // Noted, so its first good check once live starts the scan (1.3.13).
            TAMRANK_Inhoud_Uitkomst::noteer_niet_publiek( true );
            $regels[] = esc_html( tamrank__( 'inhoud_dashboard_niet_publiek', 'Your site is not public yet (maintenance or coming-soon page). TamRank checks your pages as soon as it is live.' ) ) . $sitestatus;
            $soort    = 'warning';
            // Once it is live: the failed checks again, and the full scan.
            if ( current_user_can( 'manage_options' ) ) {
                $knop = '<p class="tr-alert__desc tamrank-inhoud-melding__acties">'
                    . '<button type="button" class="tr-btn tr-btn--ghost tr-btn--sm" id="tamrank-inhoud-opnieuw"'
                    . ' data-nonce="' . esc_attr( wp_create_nonce( 'tamrank_inhoud_opnieuw' ) ) . '"'
                    . ' data-bezig="' . esc_attr( tamrank__( 'inhoud_opnieuw_bezig', 'Queuing the checks…' ) ) . '"'
                    . ' data-gestart="' . esc_attr( tamrank__( 'inhoud_opnieuw_gestart', 'Started: %d pages back in the queue' ) ) . '"'
                    . ' data-voortgang="' . esc_attr( tamrank__( 'inhoud_opnieuw_voortgang', 'Queuing the checks: %1$d of %2$d…' ) ) . '"'
                    . ' data-fout="' . esc_attr( tamrank__( 'inhoud_opnieuw_fout', 'Could not start. Try again.' ) ) . '">'
                    . '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M21 12a9 9 0 1 1-2.64-6.36" /><polyline points="21 3 21 9 15 9" /></svg>'
                    . '<span>' . esc_html( tamrank__( 'inhoud_opnieuw_knop', 'Site live? Check again now' ) ) . '</span></button>'
                    . ' <span class="tamrank-inhoud-melding__status" role="status" aria-live="polite"></span></p>';
            }
        } elseif ( $fout > 3 ) {
            /* translators: %d: number of pages */
            $regels[] = esc_html( sprintf( tamrank__( 'inhoud_dashboard_fout', '%d pages could not be checked in the background, so their FAQ and other content-based schema are left out.' ), $fout ) ) . $sitestatus;
            $soort    = 'warning';
        }
        $voortgang = TAMRANK_Inhoud_Uitkomst::voortgang();
        if ( $voortgang ) {
            if ( $voortgang['schema_blijft'] ) {
                /* translators: 1: published pages gone through this round, 2: total published pages */
                $regels[] = esc_html( sprintf( tamrank__( 'inhoud_dashboard_voortgang_blijft', 'Background check: %1$d of %2$d pages gone through. The schema of checked pages stays in place meanwhile.' ), $voortgang['bekeken'], $voortgang['totaal'] ) );
            } else {
                /* translators: 1: published pages gone through this round, 2: total published pages */
                $regels[] = esc_html( sprintf( tamrank__( 'inhoud_dashboard_voortgang', 'Background check: %1$d of %2$d pages gone through. FAQ and other content-based schema return as each page is checked.' ), $voortgang['bekeken'], $voortgang['totaal'] ) );
            }
        }
        if ( ! $regels ) {
            return;
        }
        echo '<div class="tr-alert tr-alert--' . esc_attr( $soort ) . ' tamrank-inhoud-melding"><div class="tr-alert__content">';
        foreach ( $regels as $regel ) {
            echo '<p class="tr-alert__desc">' . $regel . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- each line built with esc_html()/esc_url() above.
        }
        echo $knop; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built with esc_attr()/esc_html() above.
        echo '</div></div>';
    }

    /**
     * Check content-based schema of posts in the background way, now.
     *
     * ## OPTIONS
     *
     * [<id>...]
     * : Post IDs to check.
     *
     * [--all]
     * : Check every published post that needs it.
     *
     * @param array $args       Post IDs.
     * @param array $assoc_args Flags.
     */
    public static function cli_check( $args, $assoc_args ) {
        $ids = array_map( 'absint', (array) $args );
        if ( ! empty( $assoc_args['all'] ) ) {
            $ids = get_posts( array( 'post_type' => 'any', 'post_status' => 'publish', 'fields' => 'ids', 'posts_per_page' => -1, 'orderby' => 'modified', 'order' => 'DESC' ) );
        }
        if ( ! $ids ) {
            WP_CLI::error( 'Give one or more post IDs, or --all.' );
        }
        $teller = array();
        foreach ( $ids as $id ) {
            $uit = TAMRANK_Inhoud_Uitkomst::proef( $id );
            if ( 'niet-nodig' === $uit['status'] && ! empty( $assoc_args['all'] ) ) {
                continue;
            }
            $teller[ $uit['status'] ] = isset( $teller[ $uit['status'] ] ) ? $teller[ $uit['status'] ] + 1 : 1;
            WP_CLI::log( sprintf( '%d %s%s', $id, $uit['status'], '' !== $uit['reden'] ? ' (' . $uit['reden'] . ')' : '' ) );
        }
        WP_CLI::success( wp_json_encode( $teller ) );
    }
}

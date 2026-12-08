<?php
/**
 * GreenOrbStatistics_Inline_Script
 *
 * Routes every scrap of admin-page JavaScript through wp_add_inline_script()
 * instead of a literal <script> tag in a template.
 *
 * WHY THIS EXISTS
 *   WordPress.org requires all JS to go through the enqueue API (guideline:
 *   "Use wp_enqueue commands"). Our report templates each ended up with a small
 *   <script> block for a toggle or a tab, which is exactly what that rule
 *   targets: nothing dequeues them, nothing can filter them, and they print
 *   wherever the template happens to sit rather than with the other scripts.
 *
 * HOW IT WORKS
 *   Templates render long before admin_print_footer_scripts fires, so an inline
 *   script attached here still lands in the footer with everything else. The
 *   attachment point is a deliberately empty registered handle: there is no
 *   shared runtime to load, and giving it a real file would mean shipping an
 *   empty .js just to have something to hang from.
 *
 * PASSING PHP VALUES
 *   Never interpolate into the JS string. Pass an array to data() and read it
 *   from the emitted object — wp_json_encode() handles the escaping, and the
 *   script body stays a constant that a human (and a reviewer) can read.
 */

if ( ! defined( 'ABSPATH' ) ) exit;

class GreenOrbStatistics_Inline_Script {

    /** Handle every inline snippet attaches to. */
    const HANDLE = 'greenorb-statistics-inline';

    /** @var bool Has the anchor handle been registered and enqueued this request? */
    private static $registered = false;

    /** @var bool Has the shared comparison-toggle handler been emitted? */
    private static $comparison_handler_added = false;

    /** @var array<string,bool> Dedupe keys already emitted this request. */
    private static $emitted = array();

    /**
     * Register + enqueue the anchor handle. Idempotent.
     *
     * wp_register_script() with a false src is the documented way to declare a
     * dependency-only handle; WordPress prints its inline attachments and never
     * requests a file.
     */
    private static function anchor(): void {
        if ( self::$registered ) {
            return;
        }
        self::$registered = true;

        wp_register_script( self::HANDLE, false, array(), GREENORB_STATISTICS_VERSION, true );
        wp_enqueue_script( self::HANDLE );
    }

    /**
     * Queue a snippet of JavaScript for the admin footer.
     *
     * The snippet is wrapped in an IIFE so template-local variable names can
     * never collide with another snippet on the same page.
     *
     * @param string $js  Raw JavaScript, without <script> tags.
     * @param string $key Optional dedupe key. Pass one for a snippet that lives
     *                    in a partial two templates could both pull in on the
     *                    same request, so it is emitted once rather than twice.
     */
    public static function add( string $js, string $key = '' ): void {
        $js = trim( $js );
        if ( $js === '' ) {
            return;
        }
        if ( $key !== '' ) {
            if ( isset( self::$emitted[ $key ] ) ) {
                return;
            }
            self::$emitted[ $key ] = true;
        }
        self::anchor();
        wp_add_inline_script( self::HANDLE, "( function() {\n" . $js . "\n}() );" );
    }

    /**
     * Wire up a "Show previous period" checkbox for a comparison chart.
     *
     * Nine report templates each carried their own copy of this handler,
     * differing only in the two element IDs. One registration keeps them in
     * step: the datasets-from-index-2 convention below is shared by every
     * comparison chart the plugin builds, and it was previously restated in
     * nine places where a change to it would have had to be found nine times.
     *
     * On most charts datasets 0 and 1 are the current period (line plus its
     * fill), so the comparison series start at index 2. The WooCommerce revenue
     * chart draws a single current-period dataset and starts at 1 -- hence
     * $from_index rather than a hard-coded 2.
     *
     * @param string $toggle_id  Checkbox element id.
     * @param string $canvas_id  Canvas element id holding the chart.
     * @param int    $from_index First dataset index belonging to the comparison period.
     */
    public static function comparison_toggle( string $toggle_id, string $canvas_id, int $from_index = 2 ): void {
        self::anchor();
        wp_add_inline_script(
            self::HANDLE,
            'window.greenorbStatisticsInline = window.greenorbStatisticsInline || {};'
            . 'window.greenorbStatisticsInline.comparisonToggles = window.greenorbStatisticsInline.comparisonToggles || [];'
            . 'window.greenorbStatisticsInline.comparisonToggles.push('
            . wp_json_encode( array(
                'toggle' => $toggle_id,
                'canvas' => $canvas_id,
                'from'   => max( 0, $from_index ),
            ) ) . ');',
            'before'
        );

        if ( self::$comparison_handler_added ) {
            return;
        }
        self::$comparison_handler_added = true;

        self::add( <<<'JS'
document.addEventListener( 'DOMContentLoaded', function() {
    var pairs = ( window.greenorbStatisticsInline || {} ).comparisonToggles || [];
    pairs.forEach( function( pair ) {
        var toggle = document.getElementById( pair.toggle );
        if ( ! toggle ) return;
        toggle.addEventListener( 'change', function() {
            var canvas = document.getElementById( pair.canvas );
            var chart  = canvas && canvas._greenorbStatisticsChart;
            if ( ! chart ) return;
            var show = toggle.checked;
            var from = typeof pair.from === 'number' ? pair.from : 2;
            for ( var i = from; i < chart.data.datasets.length; i++ ) {
                chart.setDatasetVisibility( i, show );
            }
            chart.update();
        } );
    } );
} );
JS );
    }

    /**
     * Expose PHP values to the snippets as a single global object.
     *
     * Merges on repeat calls, so several panels on one page can each contribute
     * their own key without clobbering the others.
     *
     * @param string $key  Property name on window.greenorbStatisticsInline.
     * @param mixed  $data Anything wp_json_encode() can represent.
     */
    public static function data( string $key, $data ): void {
        self::anchor();
        wp_add_inline_script(
            self::HANDLE,
            'window.greenorbStatisticsInline = window.greenorbStatisticsInline || {};'
            . 'window.greenorbStatisticsInline[' . wp_json_encode( $key ) . '] = '
            . wp_json_encode( $data ) . ';',
            'before'
        );
    }
}

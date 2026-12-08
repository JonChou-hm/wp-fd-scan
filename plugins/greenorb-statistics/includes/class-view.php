<?php
/**
 * GreenOrbStatistics_View — Template loader.
 *
 * Loads PHP template files from the plugin's templates/ directory, with
 * support for theme-level overrides and a WordPress filter for white-label
 * add-on plugins to redirect the template base directory.
 *
 * Usage
 * ─────
 *   GreenOrbStatistics_View::render( 'reports/dashboard', $data );
 *   GreenOrbStatistics_View::component( 'stat-card', $data );
 *   $html = GreenOrbStatistics_View::get( 'reports/dashboard', $data );
 *
 * Template variables
 * ──────────────────
 *   Data is passed as an array and accessed inside templates as $data['key'].
 *   No extract() is used — this keeps the variable scope explicit and safe.
 *
 * Override lookup order
 * ─────────────────────
 *   1. Child theme:  {stylesheet_dir}/greenorb-statistics/{template}.php
 *   2. Parent theme: {template_dir}/greenorb-statistics/{template}.php
 *   3. Plugin:       {plugin_dir}/templates/{template}.php
 *
 * White-label redirect (via filter)
 * ──────────────────────────────────
 *   add_filter( 'greenorb_statistics_template_path', function( $path, $slug ) {
 *       $custom = WP_PLUGIN_DIR . '/my-brand/templates/' . $slug . '.php';
 *       return file_exists( $custom ) ? $custom : $path;
 *   }, 10, 2 );
 *
 * @package GreenOrbStatistics
 */

if ( ! defined( 'ABSPATH' ) ) exit;

class GreenOrbStatistics_View {

    /**
     * Render a template, echoing its output.
     *
     * @param string $template Slug relative to templates/ (no .php extension).
     *                         e.g. 'reports/dashboard', 'components/stat-card'
     * @param array  $data     Data available inside the template as $data['key'].
     */
    public static function render( string $template, array $data = [] ): void {
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        echo self::get( $template, $data );
    }

    /**
     * Render a full admin page: outputs the persistent header component first,
     * then renders the page template.  Use this instead of render() for any
     * top-level admin page; keep render() for sub-components and widgets.
     *
     * If $data contains a 'range' key the header shows the date-range picker
     * and the current range is persisted to user meta for cross-page continuity.
     *
     * @param string $template  Slug relative to templates/ (no .php extension).
     * @param array  $data      Data available inside the template as $data['key'].
     */
    public static function page( string $template, array $data = [] ): void {
        if ( isset( $data['range'] ) && $data['range'] !== '' ) {
            self::save_range_pref(
                $data['range'],
                $data['from'] ?? '',
                $data['to']   ?? ''
            );
        }

        $current_page = sanitize_key( wp_unslash( $_GET['page'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended

        self::component( 'page-header', array(
            'brand_name'      => greenorb_statistics_brand_name(),
            'logo_url'        => greenorb_statistics_brand_logo(),
            'current_page'    => $current_page,
            'show_datepicker' => isset( $data['range'] ),
            'range'           => $data['range'] ?? '',
            'from'            => $data['from']  ?? '',
            'to'              => $data['to']    ?? '',
            'ajax_url'        => admin_url( 'admin-ajax.php' ),
            'live_nonce'      => wp_create_nonce( 'greenorb_statistics_live_visitors' ),
            'can_manage'      => current_user_can( 'greenorb_statistics_manage_stats' ),
            'nav'             => self::build_nav(),
        ) );

        self::render( $template, $data );
    }

    /**
     * Return the navigation groups definition used by the page header.
     * Each item is filtered against the current user's capabilities.
     */
    private static function build_nav(): array {
        $can_manage = current_user_can( 'greenorb_statistics_manage_stats' );
        $can_view   = current_user_can( 'greenorb_statistics_view_stats' );

        if ( ! $can_view ) {
            return array();
        }

        $groups = array(
            'traffic' => array(
                'label' => 'Traffic',
                'items' => array(
                    array( 'slug' => 'greenorb-reports',    'label' => 'Reports' ),
                    array( 'slug' => 'greenorb-visitors',   'label' => 'Visitors' ),
                    array( 'slug' => 'greenorb-sessions',   'label' => 'Sessions' ),
                    array( 'slug' => 'greenorb-entry-exit', 'label' => 'Entry &amp; Exit' ),
                    array( 'slug' => 'greenorb-journeys',   'label' => 'Journeys' ),
                    array( 'slug' => 'greenorb-yoy',        'label' => 'Year-on-Year' ),
                ),
            ),
            'audience' => array(
                'label' => 'Audience',
                'items' => array(
                    array( 'slug' => 'greenorb-geography', 'label' => 'Geography' ),
                    array( 'slug' => 'greenorb-devices',   'label' => 'Devices' ),
                    array( 'slug' => 'greenorb-referrers', 'label' => 'Referrers' ),
                    array( 'slug' => 'greenorb-authors',   'label' => 'Authors' ),
                    array( 'slug' => 'greenorb-bot-filtering', 'label' => '🛡 Bot Filtering' ),
                ),
            ),
            // Content is a direct link to the hub page (like Ask AI below), not a
            // dropdown: the hub's cards need post_type query args that the slug-only
            // nav items can't carry, so the hub itself is the content index.
            'content' => array(
                'label' => 'Content',
                'link'  => 'greenorb-content',
            ),
            'behaviour' => array(
                'label' => 'Behaviour',
                'items' => array(
                    array( 'slug' => 'greenorb-broken-pages',  'label' => 'Broken Pages' ),
                ),
            ),
        );




        if ( $can_manage ) {
            $groups['admin'] = array(
                'label' => 'Admin',
                'items' => array(
                    array( 'slug' => 'greenorb-email-reports', 'label' => 'Email Reports' ),
                    array( 'slug' => 'greenorb-settings',      'label' => 'Settings' ),
                ),
            );
        }

        return self::apply_feature_visibility( $groups );
    }

    /**
     * Hide nav items for features the site owner has switched off, dropping any
     * group left empty, so the nav stays in sync with the Settings feature
     * toggles without ever loading a switched-off module's code.
     *
     * @param array<string, mixed> $groups Nav groups from build_nav().
     * @return array<string, mixed>
     */
    private static function apply_feature_visibility( array $groups ): array {
        $features = GreenOrbStatistics_Module_Loader::feature_pages();
        foreach ( $groups as $gkey => $group ) {
            // Direct top-level links (e.g. Ask AI) carry no dropdown items;
            // their availability is decided where they're added in build_nav().
            if ( isset( $group['link'] ) ) {
                continue;
            }
            $items = array();
            foreach ( $group['items'] as $item ) {
                $feat = $features[ $item['slug'] ] ?? null;
                if ( $feat === null ) {
                    $items[] = $item; // core / always-on page — never gated
                    continue;
                }
                if ( GreenOrbStatistics_Module_Loader::is_enabled( $feat['module'] ) ) {
                    $items[] = $item; // enabled free feature
                }
                // else: user-disabled free feature → omitted from the nav.
            }
            if ( $items ) {
                $groups[ $gkey ]['items'] = $items;
            } else {
                unset( $groups[ $gkey ] );
            }
        }
        return $groups;
    }

    /**
     * Map hidden/detail page slugs to their visible parent slug so the nav
     * can highlight the correct item when on a drill-down page.
     */
    public static function nav_parent_slug( string $page_slug ): string {
        // Session detail is reachable from both Journeys and Sessions —
        // highlight the originating page when back_page hints at it.
        if ( $page_slug === 'greenorb-session-detail' ) {
            $back = isset( $_GET['back_page'] ) ? sanitize_key( wp_unslash( $_GET['back_page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            if ( in_array( $back, array( 'greenorb-sessions', 'greenorb-journeys' ), true ) ) {
                return $back;
            }
            return 'greenorb-journeys';
        }

        // Only drill-down pages that are NOT themselves dropdown items are remapped
        // to their parent nav item. The WooCommerce Funnel/Products/Insights pages
        // ARE first-class items in the WooCommerce dropdown, so they map to
        // themselves — otherwise the dropdown would highlight Overview instead of
        // the page actually open.
        $map = array(
            'greenorb-post-detail'     => 'greenorb-reports',
            'greenorb-visits'          => 'greenorb-reports',
            // Content hub and its sub-reports highlight the Content nav link.
            'greenorb-all-posts'       => 'greenorb-content',
            'greenorb-categories'      => 'greenorb-content',
            'greenorb-tags'            => 'greenorb-content',
            'greenorb-taxonomy-detail' => 'greenorb-content',
            'greenorb-search-terms'    => 'greenorb-content',
            'greenorb-outbound'        => 'greenorb-content',
            'greenorb-affiliates'      => 'greenorb-content',
            'greenorb-visitor-detail'  => 'greenorb-visitors',
            'greenorb-journey-detail'  => 'greenorb-journeys',
        );
        return $map[ $page_slug ] ?? $page_slug;
    }

    /**
     * Read the date range from the current request, falling back to the last
     * range the user chose (stored in user meta).  All date-range modules
     * should call this instead of reading $_GET['range'] directly.
     *
     * @return array{range: string, from: string, to: string}
     */
    public static function get_range_from_request(): array {
        // "Last N days" quick input from the date bar — resolves server-side to
        // a custom range ending today (no JavaScript needed), so it persists
        // and renders exactly like any custom range.
        $days = isset( $_GET['days'] ) ? absint( wp_unslash( $_GET['days'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        if ( $days > 0 ) {
            $days  = min( $days, 1825 );
            $today = current_time( 'Y-m-d' );
            return array(
                'range' => 'custom',
                'from'  => gmdate( 'Y-m-d', (int) strtotime( $today . ' -' . ( $days - 1 ) . ' days' ) ),
                'to'    => $today,
            );
        }

        if ( isset( $_GET['range'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            return array(
                'range' => sanitize_key( wp_unslash( $_GET['range'] ) ), // phpcs:ignore
                'from'  => isset( $_GET['from'] ) ? sanitize_text_field( wp_unslash( $_GET['from'] ) ) : '', // phpcs:ignore
                'to'    => isset( $_GET['to'] )   ? sanitize_text_field( wp_unslash( $_GET['to'] ) )   : '', // phpcs:ignore
            );
        }

        $saved = get_user_meta( get_current_user_id(), 'greenorb_statistics_range_pref', true );
        if ( is_array( $saved ) && isset( $saved['range'] ) ) {
            return $saved;
        }

        return array( 'range' => '30days', 'from' => '', 'to' => '' );
    }

    /**
     * Read the period-comparison selection (from the date bar's "vs:" control).
     * Defaults to 'previous_period' so pages behave exactly as before when the
     * visitor hasn't explicitly chosen a comparison.
     *
     * @return array{mode:string, from:string, to:string}
     */
    public static function get_compare_from_request(): array {
        $allowed = array( 'none', 'previous_period', 'previous_year', 'custom' );
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $mode = isset( $_GET['compare'] ) ? sanitize_key( wp_unslash( $_GET['compare'] ) ) : 'previous_period';
        if ( ! in_array( $mode, $allowed, true ) ) {
            $mode = 'previous_period';
        }
        return array(
            'mode' => $mode,
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            'from' => isset( $_GET['comp_from'] ) ? sanitize_text_field( wp_unslash( $_GET['comp_from'] ) ) : '',
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            'to'   => isset( $_GET['comp_to'] )   ? sanitize_text_field( wp_unslash( $_GET['comp_to'] ) )   : '',
        );
    }

    /**
     * Persist the user's chosen date range to user meta.
     */
    public static function save_range_pref( string $range, string $from, string $to ): void {
        update_user_meta( get_current_user_id(), 'greenorb_statistics_range_pref', array(
            'range' => $range,
            'from'  => $from,
            'to'    => $to,
        ) );
    }

    /**
     * Return rendered template output as a string.
     *
     * @param string $template Slug relative to templates/ (no .php extension).
     * @param array  $data     Data available inside the template as $data['key'].
     * @return string Rendered output, or empty string if template not found.
     */
    public static function get( string $template, array $data = [] ): string {
        $path = self::resolve( $template );

        if ( null === $path ) {
            if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
                // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_trigger_error
                trigger_error( 'GreenOrbStatistics_View: template not found — ' . esc_html( $template ), E_USER_WARNING );
            }
            return '';
        }

        ob_start();

        // Load the template in an isolated closure scope so that no variables
        // from this method leak into the template.  $data is the only thing
        // the template receives; values are accessed as $data['key'].
        ( static function ( $__tpl_path, $data ) {
            include $__tpl_path;
        } )( $path, $data );

        return (string) ob_get_clean();
    }

    /**
     * Emit a WordPress submit button, ensuring wp-admin's helpers are loaded.
     *
     * submit_button() lives in wp-admin/includes/template.php, which WordPress
     * loads for normal admin page requests but NOT for every context a template
     * can be rendered from — admin-ajax and REST handlers among them. Calling it
     * bare therefore fatals with "Call to undefined function submit_button()",
     * which is exactly what was recorded in the plugin's own error log on
     * 2026-07-21 from templates/ai-assistant/settings-form.php.
     *
     * Requiring the file here rather than globally keeps the cost at the moment a
     * form button is actually emitted — inherently an admin-form context — instead
     * of loading wp-admin machinery on every front-end request.
     *
     * @param string $text  Button label (already translated by the caller).
     * @param string $type  WP button type, e.g. 'primary'.
     * @param string $name  Submit input name.
     * @param bool   $wrap  Wrap in a <p class="submit"> block.
     * @return void
     */
    public static function submit_button( string $text, string $type = 'primary', string $name = 'submit', bool $wrap = true ): void {
        if ( ! function_exists( 'submit_button' ) ) {
            require_once ABSPATH . 'wp-admin/includes/template.php';
        }
        submit_button( $text, $type, $name, $wrap );
    }

    /**
     * Render a shared component from templates/components/.
     *
     * @param string $name Component slug (no .php extension), e.g. 'stat-card'.
     * @param array  $data Data available inside the template as $data['key'].
     */
    public static function component( string $name, array $data = [] ): void {
        self::render( 'components/' . $name, $data );
    }

    /**
     * Resolve a template slug to an absolute, validated file path.
     *
     * Returns null if the template cannot be found or if the resolved path
     * falls outside all permitted base directories (prevents path traversal).
     *
     * @param string $template Template slug (e.g. 'reports/dashboard').
     * @return string|null Absolute path to the template file, or null.
     */
    public static function resolve( string $template ): ?string {
        // Sanitise: strip leading slashes, collapse any traversal sequences.
        $template = ltrim( $template, '/' );
        $template = preg_replace( '#\.{2,}[/\\\\]#', '', $template );
        $file     = $template . '.php';

        // Resolve permitted base directories once.
        $plugin_base = realpath( GREENORB_STATISTICS_DIR . 'templates' );
        $child_base  = realpath( get_stylesheet_directory() );
        $parent_base = realpath( get_template_directory() );

        $candidates = array(
            get_stylesheet_directory() . '/greenorb-statistics/' . $file,
            get_template_directory()   . '/greenorb-statistics/' . $file,
            GREENORB_STATISTICS_DIR . 'templates/' . $file,
        );

        foreach ( $candidates as $candidate ) {
            if ( ! file_exists( $candidate ) ) {
                continue;
            }

            $real = realpath( $candidate );
            if ( ! $real ) {
                continue;
            }

            // Verify the resolved path is inside a permitted directory.
            $sep           = DIRECTORY_SEPARATOR;
            $in_plugin     = $plugin_base && ( strpos( $real, $plugin_base . $sep ) === 0 );
            $in_child      = $child_base  && ( strpos( $real, $child_base  . $sep ) === 0 );
            $in_parent     = $parent_base && ( strpos( $real, $parent_base . $sep ) === 0 );

            if ( ! $in_plugin && ! $in_child && ! $in_parent ) {
                continue; // Path traversal — skip silently.
            }

            /**
             * Filters the resolved absolute path before the template is loaded.
             *
             * Return a different absolute path to redirect the template, or
             * return the original $path to use the default.
             *
             * @param string $real     Resolved absolute path.
             * @param string $template Template slug (e.g. 'reports/dashboard').
             */
            return (string) apply_filters( 'greenorb_statistics_template_path', $real, $template );
        }

        return null;
    }
}

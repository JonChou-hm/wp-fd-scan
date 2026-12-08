<?php
/**
 * GreenOrbStatistics Layout Helper
 *
 * Centralised drag-to-reorder panel customiser shared across all admin pages.
 * Each page passes a $page_key (e.g. 'overview', 'referrers', 'devices') and
 * its own panel registry.  User preferences are stored in user_meta under the
 * key  greenorb_statistics_layout_{page_key}.
 *
 * Width support: each panel can be 'full' (default), 'half' (2-col grid), or
 * 'third' (3-col grid).  Consecutive same-width panels are grouped into shared
 * grid rows.  A single orphan half or third panel renders alone in its grid.
 */

if ( ! defined( 'ABSPATH' ) ) exit;

class GreenOrbStatistics_Layout_Helper {

    // ── Bootstrap ──────────────────────────────────────────────────────────────

    public static function init(): void {
        add_action( 'wp_ajax_greenorb_statistics_save_page_layout',  array( __CLASS__, 'ajax_save' ) );
        add_action( 'wp_ajax_greenorb_statistics_reset_page_layout', array( __CLASS__, 'ajax_reset' ) );
    }

    // ── Enqueue customiser assets for a page ───────────────────────────────────

    /**
     * Enqueue the customiser JS and pass page-specific config to it.
     *
     * @param string $page_key   Short identifier for this admin page (e.g. 'referrers').
     */
    public static function enqueue( string $page_key ): void {
        wp_enqueue_script(
            'greenorb-statistics-page-customizer',
            GREENORB_STATISTICS_URL . 'assets/js/admin-page-customizer.js',
            array( 'jquery', 'jquery-ui-sortable' ),
            GREENORB_STATISTICS_VERSION,
            true
        );
        wp_localize_script( 'greenorb-statistics-page-customizer', 'greenorbStatisticsLayout', array(
            'ajaxUrl' => admin_url( 'admin-ajax.php' ),
            'nonce'   => wp_create_nonce( 'greenorb_statistics_page_layout' ),
            'pageKey' => sanitize_key( $page_key ),
        ) );
    }

    // ── Read user layout from meta, merging with registry defaults ─────────────

    /**
     * Return the resolved layout for the current user on $page_key.
     *
     * @param string $page_key  Identifier for this page.
     * @param array  $registry  id => ['label','can_hide','default_order'] map.
     * @return array{
     *   order:        string[],
     *   hidden:       string[],
     *   widths:       array<string,string>,
     *   visible_rows: array[]
     * }
     */
    public static function get_user_layout( string $page_key, array $registry ): array {
        $meta_key  = 'greenorb_statistics_layout_' . sanitize_key( $page_key );
        $uid       = get_current_user_id();
        $saved     = $uid ? get_user_meta( $uid, $meta_key, true ) : '';
        $saved     = is_array( $saved ) ? $saved : array();

        $default_order = array_keys(
            array_filter( $registry, fn( $v ) => true )
        );
        usort( $default_order, fn( $a, $b ) =>
            ( $registry[$a]['default_order'] ?? 99 ) <=> ( $registry[$b]['default_order'] ?? 99 )
        );

        // Resolve order: saved (filtered to known panels) + any new panels appended.
        $saved_order = isset( $saved['order'] ) && is_array( $saved['order'] )
            ? array_values( array_intersect( $saved['order'], array_keys( $registry ) ) )
            : array();
        $order = array_unique( array_merge( $saved_order, $default_order ) );

        // Resolve hidden: when no saved layout exists, apply registry default_hidden flags.
        if ( empty( $saved ) ) {
            $default_hidden = array_keys( array_filter( $registry, fn( $v ) => ! empty( $v['default_hidden'] ) ) );
            $hidden = array_values( array_filter( $default_hidden, fn( $id ) => ! empty( $registry[ $id ]['can_hide'] ) ) );
        } else {
            $saved_hidden = isset( $saved['hidden'] ) && is_array( $saved['hidden'] )
                ? array_values( array_intersect( $saved['hidden'], array_keys( $registry ) ) )
                : array();
            $hidden = array_values( array_filter(
                $saved_hidden,
                fn( $id ) => ! empty( $registry[ $id ]['can_hide'] )
            ) );
        }

        // Resolve widths: only 'full', 'half', 'third' are valid values.
        $allowed_widths = array( 'full', 'half', 'third' );
        $saved_widths   = isset( $saved['widths'] ) && is_array( $saved['widths'] ) ? $saved['widths'] : array();
        $widths         = array();
        foreach ( $saved_widths as $panel_id => $width ) {
            $panel_id = sanitize_key( (string) $panel_id );
            if ( isset( $registry[ $panel_id ] ) && in_array( $width, $allowed_widths, true ) ) {
                $widths[ $panel_id ] = $width;
            }
        }

        $hidden_map   = array_flip( $hidden );
        $rows         = self::get_layout_rows( $order, $widths );
        $visible_rows = self::visible_rows( $rows, $hidden_map );

        return array(
            'order'        => $order,
            'hidden'       => $hidden,
            'widths'       => $widths,
            'visible_rows' => $visible_rows,
        );
    }

    // ── Group panels into rows by width ───────────────────────────────────────

    /**
     * Group panels into display rows based on their assigned widths.
     *
     * Rules:
     *  - 'full'  panels always occupy their own row.
     *  - 'half'  panels are grouped in pairs  (2-column CSS grid).
     *  - 'third' panels are grouped in triples (3-column CSS grid).
     *  - Mixed-width runs flush the current buffer and start a new group.
     *  - Orphan partial-width panels at the end form their own shorter row.
     *
     * @param string[] $order  Panel IDs in user-defined order.
     * @param array    $widths panel_id => 'full'|'half'|'third'
     * @return array[]  Each element: [ 'type' => string, 'panels' => string[] ]
     */
    public static function get_layout_rows( array $order, array $widths ): array {
        $rows     = array();
        $buffer   = array();
        $buf_type = null;

        $flush = static function () use ( &$rows, &$buffer, &$buf_type ) {
            if ( empty( $buffer ) ) {
                return;
            }
            $rows[]   = array( 'type' => $buf_type, 'panels' => $buffer );
            $buffer   = array();
            $buf_type = null;
        };

        foreach ( $order as $panel_id ) {
            $width = $widths[ $panel_id ] ?? 'full';

            if ( $width === 'full' ) {
                $flush();
                $rows[] = array( 'type' => 'full', 'panels' => array( $panel_id ) );

            } elseif ( $width === 'half' ) {
                if ( $buf_type !== 'half' ) {
                    $flush();
                    $buf_type = 'half';
                }
                $buffer[] = $panel_id;
                if ( count( $buffer ) >= 2 ) {
                    $flush();
                }

            } elseif ( $width === 'third' ) {
                if ( $buf_type !== 'third' ) {
                    $flush();
                    $buf_type = 'third';
                }
                $buffer[] = $panel_id;
                if ( count( $buffer ) >= 3 ) {
                    $flush();
                }
            }
        }

        $flush(); // flush any trailing partial row

        return $rows;
    }

    // ── Filter rows removing hidden panels ─────────────────────────────────────

    /**
     * Remove hidden panels from every row; drop rows that become empty.
     *
     * @param array[] $rows       Output of get_layout_rows().
     * @param array   $hidden_map array_flip() of the hidden panel-ID list.
     * @return array[]
     */
    public static function visible_rows( array $rows, array $hidden_map ): array {
        $visible = array();
        foreach ( $rows as $row ) {
            $panels = array_values(
                array_filter( $row['panels'], fn( $id ) => ! isset( $hidden_map[ $id ] ) )
            );
            if ( empty( $panels ) ) {
                continue;
            }
            $visible[] = array( 'type' => $row['type'], 'panels' => $panels );
        }
        return $visible;
    }

    // ── Render the customiser drawer HTML ──────────────────────────────────────

    /**
     * Output the full customiser drawer markup.
     * Call this from within a template immediately after the date picker.
     *
     * @param array    $layout_order  Panel IDs in current order.
     * @param array    $registry      id => ['label','can_hide','default_order'] map.
     * @param string[] $hidden        Panel IDs currently hidden.
     * @param array    $widths        panel_id => 'full'|'half'|'third'  (default: all full).
     */
    public static function render_drawer( array $layout_order, array $registry, array $hidden, array $widths = array() ): void {
        $hidden_map = array_flip( $hidden );
        ?>
        <div id="greenorb-layout-drawer" class="greenorb-layout-drawer" role="region" aria-label="Layout customiser">
            <div class="greenorb-layout-drawer-header">
                <div>
                    <h3>Customize Layout</h3>
                    <p class="description greenorb-layout-drawer-desc">Drag panels to reorder. Click the eye to show or hide. Use the width buttons to place panels side by side. Saved per-user.</p>
                </div>
            </div>
            <ul id="greenorb-layout-list">
                <?php foreach ( $layout_order as $panel_id ) :
                    $meta      = $registry[ $panel_id ] ?? null;
                    if ( ! $meta ) continue;
                    $is_hidden = isset( $hidden_map[ $panel_id ] );
                    $can_hide  = ! empty( $meta['can_hide'] );
                    $width     = $widths[ $panel_id ] ?? 'full';
                ?>
                <li class="greenorb-layout-item<?php echo $is_hidden ? ' is-hidden' : ''; ?>"
                    data-panel="<?php echo esc_attr( $panel_id ); ?>"
                    data-can-hide="<?php echo $can_hide ? 'true' : 'false'; ?>"
                    data-width="<?php echo esc_attr( $width ); ?>">
                    <span class="greenorb-layout-drag" aria-hidden="true" title="Drag to reorder">⠿</span>
                    <span class="greenorb-layout-label"><?php echo esc_html( $meta['label'] ); ?></span>
                    <div class="greenorb-layout-widths" role="group" aria-label="Panel width">
                        <button type="button" class="greenorb-layout-width-btn<?php echo $width === 'full'  ? ' is-active' : ''; ?>" data-width="full"  title="Full width">▰</button>
                        <button type="button" class="greenorb-layout-width-btn<?php echo $width === 'half'  ? ' is-active' : ''; ?>" data-width="half"  title="Half width — 2 columns">▰▰</button>
                        <button type="button" class="greenorb-layout-width-btn<?php echo $width === 'third' ? ' is-active' : ''; ?>" data-width="third" title="One third — 3 columns">▰▰▰</button>
                    </div>
                    <?php if ( $can_hide ) : ?>
                    <button type="button" class="greenorb-layout-eye" title="<?php echo $is_hidden ? 'Show panel' : 'Hide panel'; ?>">
                        <?php echo $is_hidden ? '🙈' : '👁'; ?>
                    </button>
                    <?php else : ?>
                    <span class="greenorb-layout-lock" title="This panel is always visible">🔒</span>
                    <?php endif; ?>
                </li>
                <?php endforeach; ?>
            </ul>
            <div class="greenorb-layout-actions">
                <button type="button" id="greenorb-layout-save" class="button button-primary">Save Layout</button>
                <button type="button" id="greenorb-layout-reset" class="greenorb-layout-reset-link">Reset to defaults</button>
            </div>
        </div>
        <?php
    }

    // ── AJAX: save layout ──────────────────────────────────────────────────────

    public static function ajax_save(): void {
        check_ajax_referer( 'greenorb_statistics_page_layout', '_wpnonce' );

        if ( ! current_user_can( GreenOrbStatistics_Capabilities::VIEW ) ) {
            wp_send_json_error( 'Insufficient permissions', 403 );
        }

        $page_key = sanitize_key( wp_unslash( $_POST['page_key'] ?? '' ) );
        if ( ! $page_key ) {
            wp_send_json_error( 'Missing page_key' );
        }

        $order  = isset( $_POST['order'] )  && is_array( $_POST['order'] )
            ? array_map( 'sanitize_key', wp_unslash( $_POST['order'] ) )  : array();
        $hidden = isset( $_POST['hidden'] ) && is_array( $_POST['hidden'] )
            ? array_map( 'sanitize_key', wp_unslash( $_POST['hidden'] ) ) : array();

        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each panel id (key) and width (value) is sanitised with sanitize_key() in the loop below.
        $raw_widths = isset( $_POST['widths'] ) && is_array( $_POST['widths'] ) ? wp_unslash( $_POST['widths'] ) : array();

        $allowed_widths = array( 'full', 'half', 'third' );
        $widths         = array();
        foreach ( $raw_widths as $panel_id => $width ) {
            $panel_id = sanitize_key( (string) $panel_id );
            $width    = sanitize_key( (string) $width );
            if ( $panel_id && in_array( $width, $allowed_widths, true ) ) {
                $widths[ $panel_id ] = $width;
            }
        }

        $uid = get_current_user_id();
        if ( ! $uid ) {
            wp_send_json_error( 'Not logged in' );
        }

        update_user_meta( $uid, 'greenorb_statistics_layout_' . $page_key, array(
            'order'  => $order,
            'hidden' => $hidden,
            'widths' => $widths,
        ) );

        wp_send_json_success();
    }

    // ── AJAX: reset layout ─────────────────────────────────────────────────────

    public static function ajax_reset(): void {
        check_ajax_referer( 'greenorb_statistics_page_layout', '_wpnonce' );

        if ( ! current_user_can( GreenOrbStatistics_Capabilities::VIEW ) ) {
            wp_send_json_error( 'Insufficient permissions', 403 );
        }

        $page_key = sanitize_key( wp_unslash( $_POST['page_key'] ?? '' ) );
        if ( ! $page_key ) {
            wp_send_json_error( 'Missing page_key' );
        }

        $uid = get_current_user_id();
        if ( ! $uid ) {
            wp_send_json_error( 'Not logged in' );
        }

        delete_user_meta( $uid, 'greenorb_statistics_layout_' . $page_key );
        wp_send_json_success();
    }
}

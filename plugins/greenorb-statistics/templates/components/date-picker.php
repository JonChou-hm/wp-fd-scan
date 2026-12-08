<?php
/**
 * Component: Date Range Picker
 *
 * Renders the single date bar shown at the top of every report page:
 * preset range buttons, a "last N days" quick input, the custom From/To
 * range, and — on pages with period-over-period charts — the inline "vs:"
 * comparison selector that controls the dashed overlay.
 *
 * Expected $data keys:
 *   active_range  (string)  Current range key: 'today'|'7days'|'30days'|'90days'|'custom'
 *   ranges        (array)   Map of range key => label, excluding 'custom' entry
 *   from          (string)  Current period start date (Y-m-d)
 *   to            (string)  Current period end date (Y-m-d)
 *   base_url      (string)  Base admin URL for range button links
 *   page_slug     (string)  Admin page slug for the form hidden fields
 *   extra_params  (array)   Additional hidden inputs for the forms
 *   today         (string)  Today's date (Y-m-d) — used as max on the To input
 *   days          (int)     "Last N days" value the visitor typed (0 = none)
 *   show_compare  (bool)    Render the "vs:" comparison selector
 *   compare       (string)  Active comparison mode (none|previous_period|previous_year|custom)
 *   comp_from     (string)  Custom comparison start (Y-m-d)
 *   comp_to       (string)  Custom comparison end (Y-m-d)
 *
 * Override: copy to {theme}/greenorb-statistics/components/date-picker.php
 */

if ( ! defined( 'ABSPATH' ) ) exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template is included within a GreenOrbStatistics_View render method; its top-level variables are function-scoped locals, not globals.

$greenorb_show_compare = ! empty( $data['show_compare'] );
$greenorb_compare      = (string) ( $data['compare'] ?? 'previous_period' );

// Collapsed-summary text shown on mobile: the active preset label plus the
// concrete dates. On desktop the summary is hidden and the bar is unchanged.
$greenorb_range_label = $data['ranges'][ $data['active_range'] ] ?? 'Custom range';
$greenorb_range_dates = '';
if ( ! empty( $data['from'] ) && ! empty( $data['to'] ) ) {
    $greenorb_fmt_day = static function ( string $d ): string {
        $ts = strtotime( $d );
        return $ts ? date_i18n( 'M j', $ts ) : $d;
    };
    $greenorb_range_dates = ( $data['from'] === $data['to'] )
        ? $greenorb_fmt_day( $data['from'] )
        : $greenorb_fmt_day( $data['from'] ) . ' – ' . $greenorb_fmt_day( $data['to'] );
}
// Hidden fields shared by every form in the bar.
$greenorb_dp_hidden = function () use ( $data ) {
    ?>
    <input type="hidden" name="page" value="<?php echo esc_attr( $data['page_slug'] ); ?>">
    <?php if ( ! empty( $data['greenorb_crumbs'] ) ) : ?>
    <input type="hidden" name="greenorb_crumbs" value="<?php echo esc_attr( $data['greenorb_crumbs'] ); ?>">
    <?php endif; ?>
    <?php foreach ( $data['extra_params'] as $ep_name => $ep_val ) : ?>
    <input type="hidden"
           name="<?php echo esc_attr( $ep_name ); ?>"
           value="<?php echo esc_attr( $ep_val ); ?>">
    <?php endforeach;
};
// Comparison state carried as hidden fields so applying a new range keeps
// the visitor's "vs:" choice (only when it differs from the default).
$greenorb_dp_compare_hidden = function () use ( $greenorb_show_compare, $greenorb_compare, $data ) {
    if ( ! $greenorb_show_compare || $greenorb_compare === 'previous_period' ) {
        return;
    }
    ?>
    <input type="hidden" name="compare" value="<?php echo esc_attr( $greenorb_compare ); ?>">
    <?php if ( $greenorb_compare === 'custom' ) : ?>
    <input type="hidden" name="comp_from" value="<?php echo esc_attr( $data['comp_from'] ); ?>">
    <input type="hidden" name="comp_to"   value="<?php echo esc_attr( $data['comp_to'] ); ?>">
    <?php endif;
};
?>
<details class="greenorb-date-bar" open>

    <summary class="greenorb-date-summary">
        <span class="dashicons dashicons-calendar-alt greenorb-date-summary-icon" aria-hidden="true"></span>
        <span class="greenorb-date-summary-label"><?php echo esc_html( $greenorb_range_label ); ?></span>
        <?php if ( $greenorb_range_dates !== '' ) : ?>
        <span class="greenorb-date-summary-sub"><?php echo esc_html( $greenorb_range_dates ); ?></span>
        <?php endif; ?>
        <span class="dashicons dashicons-arrow-down-alt2 greenorb-date-chevron" aria-hidden="true"></span>
    </summary>

    <div class="greenorb-date-controls">

    <div class="greenorb-range-btns">
        <?php foreach ( $data['ranges'] as $key => $label ) :
            $btn_url = add_query_arg( array( 'range' => $key ), $data['base_url'] );
            // add_query_arg() does not URL-encode; the trail JSON must be
            // rawurlencode'd onto the URL (matching GreenOrbStatistics_Breadcrumbs::stamp()).
            if ( ! empty( $data['greenorb_crumbs'] ) ) {
                $btn_url = add_query_arg( 'greenorb_crumbs', rawurlencode( $data['greenorb_crumbs'] ), $btn_url );
            }
            // Preset clicks keep the visitor's non-default "vs:" choice.
            if ( $greenorb_show_compare && $greenorb_compare !== 'previous_period' ) {
                $btn_url = add_query_arg( 'compare', $greenorb_compare, $btn_url );
                if ( $greenorb_compare === 'custom' ) {
                    $btn_url = add_query_arg( array( 'comp_from' => $data['comp_from'], 'comp_to' => $data['comp_to'] ), $btn_url );
                }
            }
            $btn_class = $data['active_range'] === $key ? 'button button-primary' : 'button button-secondary';
        ?>
        <a href="<?php echo esc_url( $btn_url ); ?>"
           class="<?php echo esc_attr( $btn_class ); ?>"><?php echo esc_html( $label ); ?></a>
        <?php endforeach; ?>
    </div>

    <form method="get"
          action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>"
          class="greenorb-days-range">
        <?php $greenorb_dp_hidden(); $greenorb_dp_compare_hidden(); ?>
        <label class="greenorb-days-label">Last
            <input type="number"
                   name="days"
                   class="greenorb-days-input"
                   min="1" max="1825"
                   placeholder="180"
                   value="<?php echo ! empty( $data['days'] ) ? esc_attr( (int) $data['days'] ) : ''; ?>">
            days
        </label>
        <button type="submit" class="greenorb-days-go" aria-label="Apply" title="Apply">
            <span class="dashicons dashicons-arrow-right-alt2" aria-hidden="true"></span>
        </button>
    </form>

    <form method="get"
          action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>"
          class="greenorb-custom-range">
        <?php $greenorb_dp_hidden(); $greenorb_dp_compare_hidden(); ?>
        <input type="hidden" name="range" value="custom">

        <label>From
            <input type="date"
                   name="from"
                   value="<?php echo esc_attr( $data['from'] ); ?>"
                   max="<?php echo esc_attr( $data['to'] ); ?>">
        </label>
        <label>To
            <input type="date"
                   name="to"
                   value="<?php echo esc_attr( $data['to'] ); ?>"
                   max="<?php echo esc_attr( $data['today'] ); ?>">
        </label>

        <button type="submit" class="button button-secondary">Apply</button>
    </form>

    <?php if ( $greenorb_show_compare ) : ?>
    <form method="get"
          action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>"
          class="greenorb-compare-form greenorb-vs-form">
        <?php
        $greenorb_dp_hidden();
        // Carry the CURRENT range so changing "vs:" keeps the period as-is.
        ?>
        <input type="hidden" name="range" value="<?php echo esc_attr( $data['active_range'] ); ?>">
        <?php if ( $data['active_range'] === 'custom' ) : ?>
        <input type="hidden" name="from" value="<?php echo esc_attr( $data['from'] ); ?>">
        <input type="hidden" name="to"   value="<?php echo esc_attr( $data['to'] ); ?>">
        <?php endif; ?>

        <label class="greenorb-vs-label">vs:
            <select name="compare" class="greenorb-compare-select" title="Comparison shown as the dashed line on the chart">
                <option value="previous_period" <?php selected( $greenorb_compare, 'previous_period' ); ?>>Previous period</option>
                <option value="previous_year"   <?php selected( $greenorb_compare, 'previous_year' ); ?>>Previous year</option>
                <option value="none"            <?php selected( $greenorb_compare, 'none' ); ?>>&mdash; None &mdash;</option>
                <option value="custom"          <?php selected( $greenorb_compare, 'custom' ); ?>>Custom range&hellip;</option>
            </select>
        </label>
        <span class="greenorb-compare-custom" <?php echo $greenorb_compare === 'custom' ? '' : 'style="display:none"'; ?>>
            <label>From <input type="date" name="comp_from" value="<?php echo esc_attr( $data['comp_from'] ); ?>"></label>
            <label>To <input type="date" name="comp_to" value="<?php echo esc_attr( $data['comp_to'] ); ?>"></label>
        </span>
        <button type="submit" class="button button-secondary greenorb-vs-apply">Go</button>
    </form>
    <?php endif; ?>

    </div><?php // .greenorb-date-controls ?>
</details>
<?php
GreenOrbStatistics_Inline_Script::add( <<<'JS'
if ( ! window.matchMedia || ! window.matchMedia( '(max-width: 782px)' ).matches ) { return; }
var greenorb_bar = document.querySelector( '.greenorb-date-bar' );
if ( greenorb_bar ) { greenorb_bar.open = false; }
JS );
?>

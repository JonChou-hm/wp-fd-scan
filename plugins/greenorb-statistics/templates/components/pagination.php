<?php
/**
 * Component: Pagination
 *
 * Renders a WordPress-style pagination bar for any multi-page table.
 * Only rendered when there is more than one page ($data['total_pgs'] > 1
 * is enforced by the caller before this template is loaded).
 *
 * Expected $data keys:
 *   current_pg  (int)     Current page number (1-based)
 *   total_pgs   (int)     Total number of pages
 *   total_rows  (int)     Total row count — shown as "X items"
 *   base_url    (string)  Base URL for page links (paged= will be appended)
 *
 * Override: copy to {theme}/greenorb-statistics/components/pagination.php
 */

if ( ! defined( 'ABSPATH' ) ) exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template is included within a GreenOrbStatistics_View render method; its top-level variables are function-scoped locals, not globals.

$_pag_cur  = (int) $data['current_pg'];
$_pag_tot  = (int) $data['total_pgs'];
$_pag_rows = (int) $data['total_rows'];
$_pag_base = $data['base_url'];
?>
<div class="tablenav bottom greenorb-tablenav-pagination">
    <div class="tablenav-pages">

        <span class="displaying-num">
            <?php echo number_format( $_pag_rows ); ?> items
        </span>

        <span class="pagination-links">

            <?php if ( $_pag_cur > 1 ) : ?>
            <a class="button"
               href="<?php echo esc_url( add_query_arg( 'paged', 1, $_pag_base ) ); ?>">«</a>
            <a class="button"
               href="<?php echo esc_url( add_query_arg( 'paged', $_pag_cur - 1, $_pag_base ) ); ?>">‹</a>
            <?php endif; ?>

            <span class="paging-input">
                Page <?php echo (int) $_pag_cur; ?> of <?php echo (int) $_pag_tot; ?>
            </span>

            <?php if ( $_pag_cur < $_pag_tot ) : ?>
            <a class="button"
               href="<?php echo esc_url( add_query_arg( 'paged', $_pag_cur + 1, $_pag_base ) ); ?>">›</a>
            <a class="button"
               href="<?php echo esc_url( add_query_arg( 'paged', $_pag_tot, $_pag_base ) ); ?>">»</a>
            <?php endif; ?>

        </span>
    </div>
</div>

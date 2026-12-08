<?php
/**
 * Template: Content hub
 *
 * A landing page that groups every content report (posts/pages/CPTs by traffic,
 * taxonomies, authors, on-site search, outbound/affiliate clicks) as clickable
 * cards. Cards whose report has no data in the range are omitted upstream, so
 * a group only appears when it has at least one card.
 *
 * Expected $data keys:
 *   breadcrumbs (array), range (string), from (string), to (string)
 *   range_label (string), base_url (string)
 *   groups (array)  [ { label, cards: [ { label, display, sub_label, link } ] } ]
 *
 * Override: copy to {theme}/greenorb-statistics/reports/content-hub.php
 */

if ( ! defined( 'ABSPATH' ) ) exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template is included within a GreenOrbStatistics_View render method; its top-level variables are function-scoped locals, not globals.
?>
<div class="wrap greenorb-wrap">

    <div class="greenorb-header">
        <?php GreenOrbStatistics_Breadcrumbs::render( $data['breadcrumbs'], 'Content' ); ?>
        <div>
            <h1>📋 Content</h1>
            <p class="greenorb-subtitle">
                What people read and click — <strong><?php echo esc_html( $data['range_label'] ); ?></strong>
            </p>
        </div>
    </div>

    <?php GreenOrbStatistics_Reports_Module::render_date_picker( $data['range'], $data['from'], $data['to'], $data['base_url'] ); ?>

    <?php if ( empty( $data['groups'] ) ) : ?>
    <div class="greenorb-panel greenorb-panel--empty-state">
        <p class="greenorb-empty-primary">No content activity recorded for this date range.</p>
        <p class="greenorb-empty-secondary">Posts, pages, categories, tags, authors, on-site searches and outbound clicks appear here once they have views in the selected period.</p>
    </div>
    <?php else : ?>
        <?php foreach ( $data['groups'] as $greenorb_group ) : ?>
        <div class="greenorb-panel greenorb-panel--mt">
            <div class="greenorb-panel-header">
                <h2><?php echo esc_html( $greenorb_group['label'] ); ?></h2>
            </div>
            <div class="greenorb-cards greenorb-cards--mb">
                <?php foreach ( $greenorb_group['cards'] as $greenorb_card ) : ?>
                <?php GreenOrbStatistics_View::component( 'stat-card', array(
                    'label'     => $greenorb_card['label'],
                    'display'   => $greenorb_card['display'],
                    'trend'     => '',
                    'sub_label' => $greenorb_card['sub_label'],
                    'link'      => $greenorb_card['link'],
                ) ); ?>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endforeach; ?>
    <?php endif; ?>

</div>

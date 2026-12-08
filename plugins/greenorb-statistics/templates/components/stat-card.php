<?php
/**
 * Component: Stat Card
 *
 * Renders a single metric card with an optional trend indicator and
 * sub-label.  Used on every report page and shared between stat_card()
 * (integer values) and stat_card_decimal() (float values).  The only
 * difference between the two callers is how they pre-format $display
 * and $trend before passing them here.
 *
 * Expected $data keys:
 *   label      (string)  Card heading, e.g. '📊 Total Views'
 *   display    (string)  Pre-formatted value string, e.g. '1,234' or '3.45s'
 *   trend      (string)  Pre-built trend HTML (arrow + percentage), or ''
 *   sub_label  (string)  Optional second line of smaller text, or ''
 *
 * Override: copy to {theme}/greenorb-statistics/components/stat-card.php
 */

if ( ! defined( 'ABSPATH' ) ) exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template is included within a GreenOrbStatistics_View render method; its top-level variables are function-scoped locals, not globals.

$greenorb_card_has_link = ! empty( $data['link'] );
$greenorb_card_tag      = $greenorb_card_has_link ? 'a' : 'div';
$greenorb_card_class    = 'greenorb-card' . ( $greenorb_card_has_link ? ' greenorb-card--link' : '' );
?>
<<?php echo tag_escape( $greenorb_card_tag ); ?> class="<?php echo esc_attr( $greenorb_card_class ); ?>"<?php echo $greenorb_card_has_link ? ' href="' . esc_url( $data['link'] ) . '"' : ''; ?>>
    <div class="greenorb-card-label"><?php echo esc_html( $data['label'] ); ?></div>
    <div class="greenorb-card-value"><?php echo esc_html( $data['display'] ); ?></div>
    <?php if ( $data['trend'] ) : ?>
    <div class="greenorb-card-trend">
        <?php echo wp_kses_post( $data['trend'] ); ?>
        vs prev period
    </div>
    <?php endif; ?>
    <?php if ( $data['sub_label'] ) : ?>
    <div class="greenorb-card-sub"><?php echo esc_html( $data['sub_label'] ); ?></div>
    <?php endif; ?>
    <?php if ( $greenorb_card_has_link ) : ?>
    <span class="greenorb-card-link-indicator" aria-hidden="true">Details →</span>
    <?php endif; ?>
</<?php echo tag_escape( $greenorb_card_tag ); ?>>

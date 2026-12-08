<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- template/local variables use conventional names (course_id, lesson_id, etc.) for override compatibility
/**
 * Learn-page slide-in drawer shell (PHP render path).
 *
 * Reusable shell for the curriculum / progress / Q&A / announcements drawers so
 * the markup lives in one overridable place. A child theme can override this
 * partial (or the whole learn page) without touching the plugin.
 *
 * Expected args (passed via Helper::get_template):
 *
 * @var string $drawer   Drawer name — matches the top-bar trigger's
 *                        data-academy-drawer-open value (e.g. "curriculum").
 * @var string $side     'left' | 'right'. Which edge it slides from. Default 'right'.
 * @var string $mode     Optional. 'overlay' | 'push' (curriculum drawer only).
 * @var bool   $below_topbar Optional. Dock under the topbar on desktop (curriculum drawer only).
 * @var string $title    Drawer heading.
 * @var string $subtitle Optional sub-heading (usually the course title).
 * @var string $body     Pre-rendered inner HTML (shortcode output / panel markup).
 *
 * @package Academy
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$academy_side       = isset( $side ) && 'left' === $side ? 'left' : ( isset( $side ) && 'right' === $side ? 'right' : 'right' );
$academy_side_class = 'right' === $academy_side ? 'academy-learn-drawer--right' : 'academy-learn-drawer--left';
// Desktop-only docking under the topbar (CSS gates it behind a min-width query,
// so mobile keeps the full-height overlay). Same class the React drawer uses.
if ( ! empty( $below_topbar ) ) {
	$academy_side_class .= ' academy-learn-drawer--below-topbar';
}
$academy_drawer_title = isset( $title ) ? $title : '';
$academy_subtitle   = isset( $subtitle ) ? $subtitle : '';
$academy_body       = isset( $body ) ? $body : '';
?>
<aside class="academy-learn-drawer <?php echo esc_attr( $academy_side_class ); ?>" data-academy-drawer="<?php echo esc_attr( $drawer ); ?>"<?php if ( ! empty( $mode ) ) :
	?> data-academy-drawer-mode="<?php echo esc_attr( $mode ); ?>"<?php endif; ?>>
	<div class="academy-learn-drawer__head">
		<div class="academy-learn-drawer__titles">
			<b><?php echo esc_html( $academy_drawer_title ); ?></b>
			<?php if ( ! empty( $academy_subtitle ) ) : ?>
				<small><?php echo esc_html( $academy_subtitle ); ?></small>
			<?php endif; ?>
		</div>
		<button type="button" class="academy-learn-drawer__close" data-academy-drawer-close aria-label="<?php esc_attr_e( 'Close', 'academy' ); ?>">
			<span class="academy-icon academy-icon--close"></span>
		</button>
	</div>
	<div class="academy-learn-drawer__body">
		<?php
		// $body is already-rendered shortcode / panel markup from the plugin.
		echo \Academy\Helper::kses_rendered( $academy_body ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped with wp_kses() in kses_rendered().
		?>
	</div>
	<?php if ( ! empty( $below_topbar ) ) : ?>
		<?php // Collapse tab on the docked drawer's outer edge (CSS shows it on laptop and up). ?>
		<button type="button" class="academy-learn-drawer__edge-close" data-academy-drawer-close aria-label="<?php esc_attr_e( 'Hide course content', 'academy' ); ?>" title="<?php esc_attr_e( 'Hide course content', 'academy' ); ?>">
			<span class="academy-icon academy-icon--angle-left"></span>
		</button>
	<?php endif; ?>
</aside>
<?php if ( ! empty( $below_topbar ) ) : ?>
	<?php // Expand tab at the screen edge; CSS shows it only while the docked drawer above is closed (laptop and up). ?>
	<button type="button" class="academy-learn-drawer-open-tab" data-academy-drawer-open="<?php echo esc_attr( $drawer ); ?>" aria-label="<?php esc_attr_e( 'Show course content', 'academy' ); ?>" title="<?php esc_attr_e( 'Show course content', 'academy' ); ?>">
		<span class="academy-icon academy-icon--angle-right"></span>
	</button>
<?php endif; ?>

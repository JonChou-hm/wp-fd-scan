<?php
/**
 * Scrolling market ticker view (presentation only).
 *
 * @var int    $ticker_speed Pixels per second.
 * @var string $report_date  Latest report date text.
 * @var array  $ticker_items Items: text, class, change.
 *
 * @package SpindleMarketResearch
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="cbah-price-ticker cbah-ticker-full-bleed" data-ticker-speed="<?php echo esc_attr( $ticker_speed ); ?>">
	<div class="cbah-ticker-date">
		<span class="dashicons dashicons-clock"></span>
		<?php echo esc_html( $report_date ); ?>
	</div>

	<div class="cbah-ticker-wrapper">
		<div class="cbah-ticker-track">
			<?php foreach ( array( 'primary', 'secondary' ) as $cbah_group ) : ?>
				<div class="cbah-ticker-group cbah-ticker-group-<?php echo esc_attr( $cbah_group ); ?>"<?php echo ( 'secondary' === $cbah_group ) ? ' aria-hidden="true"' : ''; ?>>
					<?php foreach ( $ticker_items as $cbah_item ) : ?>
						<div class="cbah-ticker-item"><?php echo esc_html( $cbah_item['text'] ); ?> <span class="<?php echo esc_attr( $cbah_item['class'] ); ?>"><?php echo esc_html( $cbah_item['change'] ); ?></span></div>
					<?php endforeach; ?>
				</div>
			<?php endforeach; ?>
		</div>
	</div>
</div>

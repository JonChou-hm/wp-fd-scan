<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Variables are scoped to the template include.
/**
 * Countdown timer storefront template (Lite).
 *
 * @package WPEXT_Dealpulse
 *
 * @var array<string, mixed> $timer
 * @var array<string, mixed> $payload
 * @var array<string, mixed> $display_parts
 * @var string               $skin
 * @var string               $style
 * @var string               $timer_html
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$parts = is_array( $display_parts ?? null ) ? $display_parts : array( 'mode' => 'empty' );
$has_wrap_border = is_array( $timer ?? null )
	&& 'none' !== ( $timer['border_style'] ?? 'none' )
	&& (int) ( $timer['border_width'] ?? 0 ) > 0;
$wrap_class = 'wpext-dealpulse-timer-wrap wpext-dealpulse-timer-wrap--' . esc_attr( $skin );
if ( $has_wrap_border ) {
	$wrap_class .= ' wpext-dealpulse-timer-wrap--has-wrap-border';
}
if ( ! empty( $timer['seconds_pulse'] ) ) {
	$wrap_class .= ' wpext-dealpulse-timer-wrap--pulse-seconds';
}

/**
 * Filter the timer wrapper CSS class.
 *
 * @param string               $wrap_class CSS class string.
 * @param array<string, mixed> $timer      Timer config.
 * @param array<string, mixed> $payload    Payload.
 */
$wrap_class = apply_filters( 'wpext_dealpulse_timer_wrap_class', $wrap_class, $timer, $payload );

/**
 * Filter the timer HTML before output.
 *
 * @param string               $timer_html Rendered timer HTML.
 * @param array<string, mixed> $timer      Timer config.
 * @param array<string, mixed> $payload    Payload.
 * @param string               $skin       Timer skin.
 */
$timer_html = apply_filters( 'wpext_dealpulse_timer_html', $timer_html, $timer, $payload, $skin );
?>
<div class="<?php echo esc_attr( $wrap_class ); ?>" style="<?php echo esc_attr( $style ); ?>">
	<?php if ( 'split' === ( $parts['mode'] ?? '' ) ) : ?>
		<?php if ( ! empty( $parts['before'] ) ) : ?>
			<?php
			$before_text = WPEXT_Dealpulse_Security::sanitize_storefront_html( $parts['before'] );
			$before_text = apply_filters( 'wpext_dealpulse_timer_before_text', $before_text, $timer, $payload );
			?>
			<div class="wpext-dealpulse-timer__text wpext-dealpulse-timer__text--before"><?php echo wp_kses( $before_text, WPEXT_Dealpulse_Security::storefront_allowed_html() ); ?></div>
		<?php endif; ?>
		<div class="wpext-dealpulse-timer wpext-dealpulse-timer--<?php echo esc_attr( $skin ); ?>"><?php echo $timer_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
		<?php if ( ! empty( $parts['after'] ) ) : ?>
			<?php
			$after_text = WPEXT_Dealpulse_Security::sanitize_storefront_html( $parts['after'] );
			$after_text = apply_filters( 'wpext_dealpulse_timer_after_text', $after_text, $timer, $payload );
			?>
			<div class="wpext-dealpulse-timer__text wpext-dealpulse-timer__text--after"><?php echo wp_kses( $after_text, WPEXT_Dealpulse_Security::storefront_allowed_html() ); ?></div>
		<?php endif; ?>
	<?php else : ?>
		<?php if ( ! empty( $parts['text'] ) ) : ?>
			<?php
			$full_text = WPEXT_Dealpulse_Security::sanitize_storefront_html( $parts['text'] );
			$full_text = apply_filters( 'wpext_dealpulse_timer_full_text', $full_text, $timer, $payload );
			?>
			<div class="wpext-dealpulse-timer__text"><?php echo wp_kses( $full_text, WPEXT_Dealpulse_Security::storefront_allowed_html() ); ?></div>
		<?php endif; ?>
		<div class="wpext-dealpulse-timer wpext-dealpulse-timer--<?php echo esc_attr( $skin ); ?>"><?php echo $timer_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
	<?php endif; ?>
</div>

<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Variables are scoped to the template include.
/**
 * Counter bar storefront template (Lite).
 *
 * @package WPEXT_Dealpulse
 *
 * @var array<string, mixed> $bar
 * @var string               $headline
 * @var array<string, mixed> $display_parts
 * @var float                $fill_width
 * @var string               $style
 * @var int                  $delay
 * @var string               $edges
 * @var string               $skin
 * @var string               $skin_slug
 * @var bool                 $has_wrap_border
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$skin_raw   = isset( $skin ) ? (string) $skin : ( isset( $bar['skin'] ) ? (string) $bar['skin'] : 'fill' );
$skin       = esc_attr( sanitize_key( $skin_raw ) );
$skin_slug  = class_exists( 'WPEXT_Dealpulse_Bar_Component' )
	? esc_attr( WPEXT_Dealpulse_Bar_Component::get_bar_skin_class_slug( $skin_raw ) )
	: $skin;
$edges      = isset( $edges ) ? esc_attr( (string) $edges ) : ( isset( $bar['edges'] ) ? esc_attr( (string) $bar['edges'] ) : 'rounded' );
$width_pct  = isset( $bar['width'] ) ? max( 1, min( 100, (int) $bar['width'] ) ) : 100;
$offset_pct = isset( $bar['position_offset'] ) ? max( 1, min( 100, (int) $bar['position_offset'] ) ) : 50;
$delay      = isset( $delay ) ? absint( $delay ) : 0;
$parts      = is_array( $display_parts ?? null ) ? $display_parts : array( 'mode' => 'empty' );
$headline   = isset( $headline ) ? trim( (string) $headline ) : '';
$headline_font_size = isset( $bar['headline_font_size'] ) ? max( 10, min( 48, (int) $bar['headline_font_size'] ) ) : 16;

if ( $width_pct >= 100 ) {
	$wrapper_style = 'width:100%;';
} else {
	$wrapper_style = sprintf(
		'width:%1$d%%;margin-left:%2$d%%;transform:translateX(-50%%);',
		$width_pct,
		$offset_pct
	);
}

$fill_class = 'wpext-dealpulse-bar__fill';
$fill_modifier = class_exists( 'WPEXT_Dealpulse_Bar_Component' )
	? WPEXT_Dealpulse_Bar_Component::get_bar_fill_skin_class( $skin_raw )
	: '';
if ( ! $fill_modifier && in_array( $skin, array( 'stripe', 'stripe_animate' ), true ) ) {
	$fill_modifier = 'stripe_animate' === $skin
		? 'wpext-dealpulse-bar__fill--striped-animate'
		: 'wpext-dealpulse-bar__fill--striped';
}
if ( $fill_modifier ) {
	$fill_class .= ' ' . $fill_modifier;
}

/**
 * Filter the bar fill CSS class.
 *
 * @param string               $fill_class Fill class string.
 * @param array<string, mixed> $bar        Bar config.
 */
$fill_class = apply_filters( 'wpext_dealpulse_bar_fill_class', $fill_class, $bar );

$fill_style = sprintf( 'width:%s%%;', esc_attr( (string) $fill_width ) );

/**
 * Filter the bar fill inline style.
 *
 * @param string               $fill_style Inline style.
 * @param float                $fill_width Fill width percentage.
 * @param array<string, mixed> $bar        Bar config.
 */
$fill_style = apply_filters( 'wpext_dealpulse_bar_fill_style', $fill_style, $fill_width, $bar );

/**
 * Filter the bar headline text.
 *
 * @param string               $headline Headline.
 * @param array<string, mixed> $bar      Bar config.
 */
$headline = apply_filters( 'wpext_dealpulse_bar_headline', $headline, $bar );

$inner_class = 'wpext-dealpulse-bar__inner';
if ( ! empty( $has_wrap_border ) ) {
	$inner_class .= ' wpext-dealpulse-bar__inner--has-wrap-border';
}
?>
<div class="wpext-dealpulse-bar wpext-dealpulse-bar--<?php echo esc_attr( $edges ); ?> wpext-dealpulse-bar--skin-<?php echo esc_attr( $skin_slug ); ?><?php echo $delay > 0 ? ' wpext-dealpulse-bar--delayed' : ''; ?>" data-wpext-dealpulse-bar data-edges="<?php echo esc_attr( $edges ); ?>" data-skin="<?php echo esc_attr( $skin ); ?>" data-percent="<?php echo esc_attr( (string) ( $bar['percent'] ?? 0 ) ); ?>" data-delay="<?php echo esc_attr( (string) $delay ); ?>" style="<?php echo esc_attr( $style ); ?>">
	<?php if ( '' !== $headline ) : ?>
		<div class="wpext-dealpulse-bar__headline" style="font-size:<?php echo esc_attr( (string) $headline_font_size ); ?>px;">
			<?php echo wp_kses( $headline, WPEXT_Dealpulse_Security::storefront_allowed_html() ); ?>
		</div>
	<?php endif; ?>
	<div class="<?php echo esc_attr( $inner_class ); ?>" style="<?php echo esc_attr( $wrapper_style ); ?>">
		<?php if ( 'split' === ( $parts['mode'] ?? '' ) ) : ?>
			<?php if ( ! empty( $parts['before'] ) ) : ?>
				<?php
				$bar_before_text = WPEXT_Dealpulse_Security::sanitize_storefront_html( $parts['before'] );
				$bar_before_text = apply_filters( 'wpext_dealpulse_bar_before_text', $bar_before_text, $bar );
				?>
				<div class="wpext-dealpulse-bar__text wpext-dealpulse-bar__text--before"><?php echo wp_kses( $bar_before_text, WPEXT_Dealpulse_Security::storefront_allowed_html() ); ?></div>
			<?php endif; ?>
			<div class="wpext-dealpulse-bar__track"><div class="<?php echo esc_attr( trim( $fill_class ) ); ?>" style="<?php echo esc_attr( $fill_style ); ?>"></div></div>
			<?php if ( ! empty( $parts['after'] ) ) : ?>
				<?php
				$bar_after_text = WPEXT_Dealpulse_Security::sanitize_storefront_html( $parts['after'] );
				$bar_after_text = apply_filters( 'wpext_dealpulse_bar_after_text', $bar_after_text, $bar );
				?>
				<div class="wpext-dealpulse-bar__text wpext-dealpulse-bar__text--after"><?php echo wp_kses( $bar_after_text, WPEXT_Dealpulse_Security::storefront_allowed_html() ); ?></div>
			<?php endif; ?>
		<?php else : ?>
			<?php if ( ! empty( $parts['text'] ) ) : ?>
				<?php
				$bar_text = WPEXT_Dealpulse_Security::sanitize_storefront_html( $parts['text'] );
				$bar_text = apply_filters( 'wpext_dealpulse_bar_text', $bar_text, $bar );
				?>
				<div class="wpext-dealpulse-bar__label"><?php echo wp_kses( $bar_text, WPEXT_Dealpulse_Security::storefront_allowed_html() ); ?></div>
			<?php endif; ?>
			<div class="wpext-dealpulse-bar__track"><div class="<?php echo esc_attr( trim( $fill_class ) ); ?>" style="<?php echo esc_attr( $fill_style ); ?>"></div></div>
		<?php endif; ?>
	</div>
</div>

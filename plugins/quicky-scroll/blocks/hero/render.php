<?php
/**
 * Quicky Scroll hero — sticky canvas that scrubs through the frames as the visitor
 * scrolls. Captions are inner Quicky Scroll Caption blocks; view.js times them evenly.
 * The editor draws its own preview (assets/editor.js); this is the front end only.
 *
 * @var array    $attributes
 * @var string   $content    Rendered caption blocks.
 * @var WP_Block $block
 */

defined( 'ABSPATH' ) || exit;

use function Quicky_Scroll\color_value;
use function Quicky_Scroll\css_vars;
use function Quicky_Scroll\frame_urls;
use function Quicky_Scroll\hero_settings;

$quicky_scroll        = hero_settings( $attributes );
$quicky_scroll_urls   = frame_urls( $quicky_scroll['frames'] );
$quicky_scroll_mobile = frame_urls( $quicky_scroll['mobileFrames'] );
if ( $quicky_scroll['reverse'] ) {
	$quicky_scroll_urls   = array_reverse( $quicky_scroll_urls );
	$quicky_scroll_mobile = array_reverse( $quicky_scroll_mobile );
}

// One scroll "step" per caption.
$quicky_scroll_captions = 0;
foreach ( $block->parsed_block['innerBlocks'] ?? [] as $quicky_scroll_inner ) {
	if ( 'quicky-scroll/caption' === ( $quicky_scroll_inner['blockName'] ?? '' ) ) {
		$quicky_scroll_captions++;
	}
}

$quicky_scroll_classes = [
	'ssh-hero',
	'ssh-pos-' . $quicky_scroll['captionPosition'],
	'ssh-cap-' . $quicky_scroll['captionStyle'],
	'ssh-fit-' . $quicky_scroll['fit'],
];
if ( '' !== $quicky_scroll['mobileCaptionPosition'] ) {
	$quicky_scroll_classes[] = 'ssh-mpos-' . $quicky_scroll['mobileCaptionPosition'];
}

$quicky_scroll_color   = $attributes['style']['color'] ?? [];
$quicky_scroll_wrapper = get_block_wrapper_attributes( array_filter( [
	'class'              => implode( ' ', $quicky_scroll_classes ),
	'style'              => css_vars( [
		'--ssh-steps'  => max( 1, $quicky_scroll_captions ),
		'--ssh-step'   => $quicky_scroll['step'] . 'vh',
		'--ssh-step-m' => $quicky_scroll['mobileStep'] !== $quicky_scroll['step'] ? $quicky_scroll['mobileStep'] . 'vh' : '',
		'--ssh-focus'  => $quicky_scroll['mobileFocus'] . '%',
		'--ssh-scrim'  => 100 !== $quicky_scroll['overlay'] ? (string) ( $quicky_scroll['overlay'] / 100 ) : '',
		'--ssh-offset' => $quicky_scroll['stickyOffset'] ? $quicky_scroll['stickyOffset'] . 'px' : '',
		'--ssh-base'   => color_value( $attributes['backgroundColor'] ?? '', $quicky_scroll_color['background'] ?? '' ),
		'--ssh-text'   => color_value( $attributes['textColor'] ?? '', $quicky_scroll_color['text'] ?? '' ),
		'--ssh-accent' => color_value( '', $quicky_scroll['accentColor'] ),
	] ),
	'data-frames'        => wp_json_encode( $quicky_scroll_urls ),
	'data-frames-mobile' => $quicky_scroll_mobile ? wp_json_encode( $quicky_scroll_mobile ) : '',
	'data-focus'         => (string) $quicky_scroll['mobileFocus'],
	'data-rail'          => $quicky_scroll['showRail'] ? '1' : '0',
	'data-fade'          => $quicky_scroll['fadeOut'] ? '1' : '0',
	'data-lite'          => $quicky_scroll['mobileLite'] ? '1' : '',
	'data-effect'        => $quicky_scroll['captionEffect'],
	'data-smooth'        => (string) $quicky_scroll['smoothing'],
	'data-fit'           => $quicky_scroll['fit'],
], 'strlen' ) );

// The first frame shows as a plain background until the canvas draws.
$quicky_scroll_poster = css_vars( [
	'--ssh-poster'   => $quicky_scroll_urls ? 'url("' . esc_url_raw( $quicky_scroll_urls[0] ) . '")' : '',
	'--ssh-poster-m' => $quicky_scroll_mobile ? 'url("' . esc_url_raw( $quicky_scroll_mobile[0] ) . '")' : '',
] );
?>
<div <?php echo $quicky_scroll_wrapper; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped by core ?>>
	<div class="ssh-hero__stage"<?php echo '' !== $quicky_scroll_poster ? ' style="' . esc_attr( $quicky_scroll_poster ) . '"' : ''; ?>>
	<?php if ( '' !== $quicky_scroll['footageDescription'] ) : ?>
		<canvas class="ssh-hero__canvas" role="img" aria-label="<?php echo esc_attr( $quicky_scroll['footageDescription'] ); ?>"></canvas>
	<?php else : ?>
		<canvas class="ssh-hero__canvas" aria-hidden="true"></canvas>
	<?php endif; ?>
		<div class="ssh-hero__captions"><?php echo $content; // phpcs:ignore WordPress.Security.EscapeOutput -- rendered blocks ?></div>
		<div class="ssh-hero__rail" aria-hidden="true" hidden><span class="ssh-hero__rail-fill"></span><ol></ol></div>
	<?php if ( '' !== $quicky_scroll['scrollHint'] ) : ?>
		<div class="ssh-hero__hint" aria-hidden="true"><span></span><?php echo esc_html( $quicky_scroll['scrollHint'] ); ?></div>
	<?php endif; ?>
		<div class="ssh-hero__fade"></div>
		<div class="ssh-hero__loader" aria-hidden="true"><i></i></div>
	</div>
</div>

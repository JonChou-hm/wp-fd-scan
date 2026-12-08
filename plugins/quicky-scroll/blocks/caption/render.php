<?php
/**
 * Quicky Scroll Caption — one caption inside a Quicky Scroll hero.
 * Its content is ordinary blocks; the hero's script decides when it shows.
 *
 * @var array  $attributes
 * @var string $content    Rendered inner blocks.
 */

defined( 'ABSPATH' ) || exit;

$quicky_scroll_label = trim( (string) ( $attributes['label'] ?? '' ) );

$quicky_scroll_extra = [ 'class' => 'ssh-caption' ];
if ( '' !== $quicky_scroll_label ) {
	$quicky_scroll_extra['data-label'] = $quicky_scroll_label;
}
?>
<div <?php echo get_block_wrapper_attributes( $quicky_scroll_extra ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped by core ?>>
	<div class="ssh-caption__body"><?php echo $content; // phpcs:ignore WordPress.Security.EscapeOutput -- rendered blocks ?></div>
</div>

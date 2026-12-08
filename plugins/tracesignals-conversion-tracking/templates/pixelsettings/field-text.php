<?php
// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/**
 * Generic text field template.
 *
 * @var array $args Template arguments.
 */
?>
<input type="text" 
       name="tracesig_pixel_data[<?php echo esc_attr( $args['id'] ); ?>]" 
       value="<?php echo esc_attr( $args['value'] ); ?>" 
       class="regular-text" 
       placeholder="<?php echo esc_attr( $args['placeholder'] ); ?>" />
<?php if ( ! empty( $args['description'] ) ) : ?>
    <p class="description"><?php echo esc_html( $args['description'] ); ?></p>
<?php endif; ?>

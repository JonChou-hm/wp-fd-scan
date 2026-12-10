<?php

defined('ABSPATH') || exit;

?>

<p>
    <?php echo esc_html($title); ?>
</p>

<?php if ( ! empty( $confirmation ) ) : ?>
	<?php foreach ( $confirmation['choices'] as $choice => $details ) : ?>
		<form method="post">
			<?php if ( '' !== $details ) : ?>
				<p><?php echo nl2br( esc_html( $details ) ); ?></p>
			<?php endif; ?>
			<input type="hidden" name="mailerpress_choice" value="<?php echo esc_attr( $choice ); ?>">
			<?php wp_nonce_field( $confirmation['nonce_action'] . $choice, 'mailerpress_confirm_nonce', false ); ?>
			<button type="submit"><?php echo esc_html( $confirmation['button'] ?? __( 'Confirm subscription', 'mailerpress' ) ); ?></button>
		</form>
	<?php endforeach; ?>
<?php endif; ?>

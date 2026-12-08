<?php
/**
 * Complete installation view.
 *
 * Variables: $cta_type ('link' or 'connect'), $button_link (link URL or form
 * action), $button_text, $connect_action (connect only), $redirect_destination,
 * $logo_url and $success_url.
 *
 * @package   Skydropx
 * @subpackage Skydropx/admin
 * @since     1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>

<div class="center-div">
	<div class="skydropx-content">
		<div class="skydropx-logo-container">
			<img src="<?php echo esc_url( isset( $logo_url ) ? $logo_url : '' ); ?>" alt="<?php echo esc_attr__( 'Skydropx logo', 'skydropx' ); ?>" decoding="async" />
		</div>
		<div class="skydropx-description-container">
			<h2 class="skydropx-title">
				<?php
				// translators: Title message after plugin activation.
				esc_html_e( 'Activación completada, solo queda un paso', 'skydropx' );
				?>
			</h2>
			<p class="skydropx-description-sub-content">
				<?php
				// translators: Message guiding the user to link their store to use the integration.
				esc_html_e( 'Para disfrutar de los beneficios de esta integración, vincula tu tienda.', 'skydropx' );
				?>
			</p>
			<p class="skydropx-description-sub-content">
				<?php
				// translators: Message advising the user to try again if the store is not visible yet.
				esc_html_e( 'Si ya lo hiciste y aún no puedes verla, vuelve a intentarlo.', 'skydropx' );
				?>
			</p>
		</div>
		<?php if ( ! empty( $button_link ) && ! empty( $button_text ) ) : ?>
			<?php if ( isset( $cta_type ) && 'connect' === $cta_type ) : ?>
				<form class="skydropx-connect-form" method="post" action="<?php echo esc_url( $button_link ); ?>" target="_blank" rel="noopener noreferrer">
					<input type="hidden" name="action" value="<?php echo esc_attr( $connect_action ); ?>" />
					<?php wp_nonce_field( $connect_action ); ?>
					<button type="submit" class="skydropx-btn" aria-label="<?php echo esc_attr( $button_text ); ?>">
						<?php
						// translators: Text for the integration action button.
						echo esc_html( $button_text );
						?>
					</button>
				</form>
			<?php else : ?>
				<a class="skydropx-btn" href="<?php echo esc_url( $button_link ); ?>" aria-label="<?php echo esc_attr( $button_text ); ?>">
					<?php
					// translators: Text for the integration action button.
					echo esc_html( $button_text );
					?>
				</a>
			<?php endif; ?>
			<?php if ( ! empty( $redirect_destination ) ) : ?>
				<script>
					(function () {
						try {
							const form = document.querySelector('.skydropx-connect-form');
							if (!form) { return; }
							const handler = function () {
								// A second submit would rotate the API keys again.
								const button = form.querySelector('button[type="submit"]');
								if (button) {
									button.disabled = true;
								}
								const destination = '<?php echo esc_js( esc_url( $redirect_destination ) ); ?>';
								if (destination) {
									setTimeout(function () {
										window.location.href = destination;
									}, 3000);
								}
							};
							form.addEventListener('submit', handler, { once: true });
						} catch (e) {}
					})();
				</script>
			<?php endif; ?>
		<?php endif; ?>
		<div class="skydropx-image-container" aria-hidden="true">
			<img src="<?php echo esc_url( isset( $success_url ) ? $success_url : '' ); ?>" alt="" loading="lazy" decoding="async" />
		</div>
	</div>
</div>

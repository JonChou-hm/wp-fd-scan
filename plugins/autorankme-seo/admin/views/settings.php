<?php
/**
 * Settings page view.
 *
 * @var bool   $connected
 * @var string $site_id
 * @var string $builder
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wrap">
	<h1><?php esc_html_e( 'AutoRankMe SEO', 'autorankme-seo' ); ?></h1>
	<p class="description">
		<?php esc_html_e( 'Connect this WordPress site to AutoRankMe to publish AI-generated articles, apply SEO fixes, and inject schema markup directly — no copy-pasting.', 'autorankme-seo' ); ?>
	</p>

	<?php
	if ( ! empty( $_GET['autorankme_notice'] ) ) {
		$type    = sanitize_key( $_GET['autorankme_notice'] );
		$message = isset( $_GET['autorankme_message'] ) ? sanitize_text_field( rawurldecode( wp_unslash( $_GET['autorankme_message'] ) ) ) : '';
		$class   = 'success' === $type ? 'notice-success' : 'notice-error';
		printf(
			'<div class="notice %1$s is-dismissible"><p>%2$s</p></div>',
			esc_attr( $class ),
			esc_html( $message )
		);
	}
	?>

	<table class="form-table">
		<tr>
			<th scope="row"><?php esc_html_e( 'Status', 'autorankme-seo' ); ?></th>
			<td>
				<?php if ( $connected ) : ?>
					<span style="color:#16a34a;font-weight:600;">● <?php esc_html_e( 'Connected', 'autorankme-seo' ); ?></span>
					<br><small><?php echo esc_html( sprintf( /* translators: %s site id */ __( 'Site ID: %s', 'autorankme-seo' ), $site_id ) ); ?></small>
				<?php else : ?>
					<span style="color:#dc2626;font-weight:600;">● <?php esc_html_e( 'Not connected', 'autorankme-seo' ); ?></span>
				<?php endif; ?>
			</td>
		</tr>
		<tr>
			<th scope="row"><?php esc_html_e( 'Detected page builder', 'autorankme-seo' ); ?></th>
			<td><code><?php echo esc_html( $builder ); ?></code></td>
		</tr>
	</table>

	<?php if ( ! $connected ) : ?>
		<?php
		$prefill_token = isset( $_GET['autorankme_token'] ) ? sanitize_text_field( wp_unslash( $_GET['autorankme_token'] ) ) : '';
		if ( $prefill_token ) :
			?>
			<div class="notice notice-info">
				<p>
					<strong><?php esc_html_e( 'AutoRankMe sent a token for this site.', 'autorankme-seo' ); ?></strong>
					<?php esc_html_e( 'Click Connect below to finish — no copy-pasting needed.', 'autorankme-seo' ); ?>
				</p>
			</div>
		<?php else : ?>
			<h2><?php esc_html_e( 'Connect', 'autorankme-seo' ); ?></h2>
			<p>
				<?php
				printf(
					/* translators: %s: link to AutoRankMe Settings */
					esc_html__( 'The easiest way is to go to %s, click "Install Plugin" next to your site, and follow the link back here. We will pre-fill the token automatically.', 'autorankme-seo' ),
					'<a href="https://autorankme.com/settings" target="_blank" rel="noopener">autorankme.com → Settings</a>'
				);
				?>
			</p>
		<?php endif; ?>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<?php wp_nonce_field( 'autorankme_connect' ); ?>
			<input type="hidden" name="action" value="autorankme_connect">
			<table class="form-table">
				<tr>
					<th scope="row"><label for="autorankme_token"><?php esc_html_e( 'API token', 'autorankme-seo' ); ?></label></th>
					<td>
						<input
							type="<?php echo $prefill_token ? 'text' : 'password'; ?>"
							id="autorankme_token"
							name="autorankme_token"
							class="regular-text"
							autocomplete="off"
							value="<?php echo esc_attr( $prefill_token ); ?>"
							required
						>
						<?php if ( $prefill_token ) : ?>
							<p class="description"><?php esc_html_e( 'Token received from AutoRankMe. Just click Connect.', 'autorankme-seo' ); ?></p>
						<?php endif; ?>
					</td>
				</tr>
			</table>
			<?php submit_button( $prefill_token ? __( 'Connect', 'autorankme-seo' ) : __( 'Connect', 'autorankme-seo' ) ); ?>
		</form>
	<?php else : ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<?php wp_nonce_field( 'autorankme_disconnect' ); ?>
			<input type="hidden" name="action" value="autorankme_disconnect">
			<?php submit_button( __( 'Disconnect', 'autorankme-seo' ), 'delete', 'submit', false ); ?>
		</form>
	<?php endif; ?>
</div>

<?php
/**
 * View per la pagina delle impostazioni DKIM
 *
 * @package    Eraclito_DMARC
 * @subpackage Eraclito_DMARC/views
 */

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

// Ottiene i valori salvati
$eraclito_dmarc_sender       = get_option( 'eraclito_dcp_Sender', '' );
$eraclito_dmarc_domain       = get_option( 'eraclito_dcp_DIKIM_domain', '' );
$eraclito_dmarc_selector     = get_option( 'eraclito_dcp_DKIM_selector', '' );
$eraclito_dmarc_identity     = get_option( 'eraclito_dcp_DKIM_identity', '' );
$eraclito_dmarc_private_key  = get_option( 'eraclito_dcp_DKIM_private_string', '' );

// Determina lo stato del checkbox
$eraclito_dmarc_checkbox_disabled = ! $eraclito_dmarc_firma_abilitabile ? 'disabled' : '';
$eraclito_dmarc_tooltip_text      = $eraclito_dmarc_firma_abilitabile
	? __( 'You can enable signing', 'eraclito-dmarc-compliance' )
	: sprintf(
		/* translators: %s: URL della pagina di controllo */
		__( 'Before you can enable signing, <a href="%s">check that the settings</a> are correct', 'eraclito-dmarc-compliance' ),
		admin_url( 'admin.php?page=eraclito-dmarc-check' )
	);
?>

<div class="wrap erdmarc-wrap">
	<?php
	Eraclito_DMARC_Admin::render_header(
		__( 'DKIM Settings', 'eraclito-dmarc-compliance' ),
		__( 'Configure the DKIM parameters used to sign the emails sent by your site.', 'eraclito-dmarc-compliance' ),
		'dashicons-email-alt'
	);
	settings_errors( 'eraclito_dmarc_messages' );
	?>

	<form method="post" action="" class="eraclito-dmarc-settings-form erdmarc-track-changes">
		<?php wp_nonce_field( 'eraclito_dmarc_settings', 'eraclito_dmarc_nonce' ); ?>

		<div class="erdmarc-panel">
			<div class="erdmarc-panel-head">
				<h2 class="erdmarc-panel-title"><?php esc_html_e( 'Signing status', 'eraclito-dmarc-compliance' ); ?></h2>
				<span class="erdmarc-status">
					<img src="<?php echo esc_url( ERACLITO_DCP_PLUGIN_URL . 'img/' . ( $eraclito_dmarc_firma_abilitata ? 'firma_abilitata.png' : 'firma_non_abilitata.png' ) ); ?>"
					     alt="<?php echo esc_attr( $eraclito_dmarc_firma_abilitata ? __( 'Signing enabled', 'eraclito-dmarc-compliance' ) : __( 'Signing not enabled', 'eraclito-dmarc-compliance' ) ); ?>">
					<?php if ( $eraclito_dmarc_firma_abilitata ) : ?>
						<span class="erdmarc-badge erdmarc-badge--ok"><?php esc_html_e( 'Signing is enabled', 'eraclito-dmarc-compliance' ); ?></span>
					<?php else : ?>
						<span class="erdmarc-badge erdmarc-badge--error"><?php esc_html_e( 'Signing is NOT enabled', 'eraclito-dmarc-compliance' ); ?></span>
					<?php endif; ?>
				</span>
			</div>
		</div>

		<div class="erdmarc-panel">
			<h2 class="erdmarc-panel-title"><?php esc_html_e( 'DKIM Parameters', 'eraclito-dmarc-compliance' ); ?></h2>
			<p class="erdmarc-panel-sub"><?php esc_html_e( 'All fields are required.', 'eraclito-dmarc-compliance' ); ?></p>
			<div class="erdmarc-fields">
				<div class="erdmarc-field">
					<label for="eraclito_dcp_DIKIM_domain"><?php esc_html_e( 'DKIM Domain', 'eraclito-dmarc-compliance' ); ?> <span class="required">*</span></label>
					<input type="text" id="eraclito_dcp_DIKIM_domain" name="eraclito_dcp_DIKIM_domain" class="eraclito_dcp_DIKIM_domain"
					       value="<?php echo esc_attr( $eraclito_dmarc_domain ); ?>" maxlength="60" required>
					<p class="description"><?php esc_html_e( 'Enter the root domain (usually without www), for example example.com', 'eraclito-dmarc-compliance' ); ?></p>
				</div>
				<div class="erdmarc-field">
					<label for="eraclito_dcp_Sender"><?php esc_html_e( 'DKIM Sender', 'eraclito-dmarc-compliance' ); ?> <span class="required">*</span></label>
					<input type="email" id="eraclito_dcp_Sender" name="eraclito_dcp_Sender" class="eraclito_dcp_Sender"
					       value="<?php echo esc_attr( $eraclito_dmarc_sender ); ?>" maxlength="80" required>
					<p class="description"><?php esc_html_e( 'The sender is the email address that sends the emails', 'eraclito-dmarc-compliance' ); ?></p>
				</div>
				<div class="erdmarc-field">
					<label for="eraclito_dcp_DKIM_selector"><?php esc_html_e( 'DKIM Selector', 'eraclito-dmarc-compliance' ); ?> <span class="required">*</span></label>
					<input type="text" id="eraclito_dcp_DKIM_selector" name="eraclito_dcp_DKIM_selector" class="eraclito_dcp_DKIM_selector"
					       value="<?php echo esc_attr( $eraclito_dmarc_selector ); ?>" maxlength="30" required>
					<p class="description"><?php esc_html_e( 'The DKIM selector is a label that identifies where the public key published in your DNS is located', 'eraclito-dmarc-compliance' ); ?></p>
				</div>
				<div class="erdmarc-field">
					<label for="eraclito_dcp_DKIM_identity"><?php esc_html_e( 'DKIM Identity', 'eraclito-dmarc-compliance' ); ?> <span class="required">*</span></label>
					<input type="email" id="eraclito_dcp_DKIM_identity" name="eraclito_dcp_DKIM_identity" class="eraclito_dcp_DKIM_identity"
					       value="<?php echo esc_attr( $eraclito_dmarc_identity ); ?>" maxlength="80" required>
					<p class="description"><?php esc_html_e( 'Enter the email address used to verify the authenticity of the message (usually the same as the DKIM Sender)', 'eraclito-dmarc-compliance' ); ?></p>
				</div>
				<div class="erdmarc-field erdmarc-field-full">
					<label for="eraclito_dcp_DKIM_private_string"><?php esc_html_e( 'DKIM Private Key', 'eraclito-dmarc-compliance' ); ?> <span class="required">*</span></label>
					<textarea id="eraclito_dcp_DKIM_private_string" name="eraclito_dcp_DKIM_private_string" class="eraclito_dcp_DKIM_private_string erdmarc-mono"
					          rows="5" required><?php echo esc_textarea( $eraclito_dmarc_private_key ); ?></textarea>
					<p class="description"><?php esc_html_e( 'Enter your DKIM private key (generated on the Fix DMARC page or provided by your email provider)', 'eraclito-dmarc-compliance' ); ?></p>
				</div>
			</div>
		</div>

		<div class="erdmarc-panel">
			<h2 class="erdmarc-panel-title"><a id="abilitazione"></a><?php esc_html_e( 'Enable DKIM signing', 'eraclito-dmarc-compliance' ); ?></h2>
			<label>
				<input type="checkbox" name="abilita_firma" class="abilita_firma eraclito_dcp_firma_abilitata" value="true"
				       <?php disabled( ! $eraclito_dmarc_firma_abilitabile ); ?> <?php checked( $eraclito_dmarc_firma_abilitata, true ); ?>>
				<?php esc_html_e( 'Sign outgoing emails with DKIM', 'eraclito-dmarc-compliance' ); ?>
			</label>
			<p class="description" id="eraclito-dmarc-abilita-tooltip"><?php echo wp_kses_post( $eraclito_dmarc_tooltip_text ); ?></p>
		</div>

		<div class="erdmarc-actions">
			<?php submit_button( __( 'Update DKIM settings', 'eraclito-dmarc-compliance' ), 'primary', 'eraclito_dmarc_update_settings', false ); ?>
			<button type="button" class="button erdmarc-btn-soft-danger" data-erdmarc-modal="eraclito-dmarc-conferma-modal">
				<?php esc_html_e( 'Delete all parameters', 'eraclito-dmarc-compliance' ); ?>
			</button>
		</div>
	</form>

	<!-- Modal conferma cancellazione -->
	<div class="erdmarc-modal" id="eraclito-dmarc-conferma-modal" hidden>
		<div class="erdmarc-modal-overlay"></div>
		<div class="erdmarc-modal-dialog erdmarc-modal-dialog--sm" role="dialog" aria-modal="true" aria-labelledby="erdmarc-delete-title">
			<form method="post" action="" class="erdmarc-modal-content">
				<?php wp_nonce_field( 'eraclito_dmarc_delete', 'eraclito_dmarc_delete_nonce' ); ?>
				<div class="erdmarc-modal-header">
					<h2 id="erdmarc-delete-title"><?php esc_html_e( 'Confirm deletion', 'eraclito-dmarc-compliance' ); ?></h2>
					<button type="button" class="erdmarc-modal-close" aria-label="<?php esc_attr_e( 'Close', 'eraclito-dmarc-compliance' ); ?>">&times;</button>
				</div>
				<div class="erdmarc-modal-body">
					<p><?php esc_html_e( 'By clicking the confirm button, all DKIM configuration data will be deleted!', 'eraclito-dmarc-compliance' ); ?></p>
				</div>
				<div class="erdmarc-modal-footer">
					<button type="button" class="button" data-erdmarc-close><?php esc_html_e( 'Cancel', 'eraclito-dmarc-compliance' ); ?></button>
					<button type="submit" name="eraclito_dmarc_delete_settings" class="button button-primary erdmarc-btn-danger"><?php esc_html_e( 'Confirm deletion', 'eraclito-dmarc-compliance' ); ?></button>
				</div>
			</form>
		</div>
	</div>
</div>

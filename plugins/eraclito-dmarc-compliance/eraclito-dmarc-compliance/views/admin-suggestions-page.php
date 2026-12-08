<?php
/**
 * View per la pagina dei suggerimenti DNS
 *
 * @package    Eraclito_DMARC
 * @subpackage Eraclito_DMARC/views
 */

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

// Crea nonce per AJAX
$eraclito_dmarc_ajax_nonce = wp_create_nonce( 'eraclito_dmarc_copy_key' );

// Ottieni la chiave privata - priorità alle chiavi generate, poi quelle salvate
$eraclito_dmarc_private_key = '';
if ( ! empty( $eraclito_dmarc_suggestions['generated_keys']['private'] ) ) {
	// Usa le chiavi appena generate
	$eraclito_dmarc_private_key = $eraclito_dmarc_suggestions['generated_keys']['private'];
} else {
	// Usa la chiave salvata nelle impostazioni
	$eraclito_dmarc_private_key = get_option( 'eraclito_dcp_DKIM_private_string', '' );
}
?>

<div class="wrap erdmarc-wrap">
	<?php
	Eraclito_DMARC_Admin::render_header(
		__( 'Fix DMARC', 'eraclito-dmarc-compliance' ),
		__( 'Analyzes your current DNS configuration and suggests the records to add or change.', 'eraclito-dmarc-compliance' ),
		'dashicons-admin-tools'
	);
	settings_errors( 'eraclito_dmarc_messages' );
	?>

	<!-- Campi nascosti usati dal JavaScript per il salvataggio automatico della chiave privata -->
	<textarea id="eraclito-dmarc-private-key-holder" hidden><?php echo esc_textarea( $eraclito_dmarc_private_key ); ?></textarea>
	<input type="hidden" id="eraclito-dmarc-ajax-nonce" value="<?php echo esc_attr( $eraclito_dmarc_ajax_nonce ); ?>">

	<div class="erdmarc-alert">
		<h3><?php esc_html_e( 'How to use these suggestions', 'eraclito-dmarc-compliance' ); ?></h3>
		<ul class="erdmarc-list">
			<li><?php esc_html_e( 'Click the "Copy" button to copy the record value to your clipboard', 'eraclito-dmarc-compliance' ); ?></li>
			<li><?php esc_html_e( 'Log in to your domain\'s DNS management panel (e.g. cPanel, Plesk, DNS provider)', 'eraclito-dmarc-compliance' ); ?></li>
			<li><?php esc_html_e( 'Add or edit the records as shown below', 'eraclito-dmarc-compliance' ); ?></li>
			<li><?php esc_html_e( 'Wait for DNS propagation (it can take up to 48 hours)', 'eraclito-dmarc-compliance' ); ?></li>
		</ul>
	</div>

	<?php if ( empty( $eraclito_dmarc_suggestions['domain'] ) ) : ?>
		<div class="erdmarc-alert erdmarc-alert--error">
			<h3><?php esc_html_e( 'Warning!', 'eraclito-dmarc-compliance' ); ?></h3>
			<p><?php esc_html_e( 'First set the domain in Settings to get DNS suggestions.', 'eraclito-dmarc-compliance' ); ?></p>
			<p>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=eraclito-dmarc-settings' ) ); ?>" class="button button-primary">
					<?php esc_html_e( 'Go to Settings', 'eraclito-dmarc-compliance' ); ?>
				</a>
			</p>
		</div>
	<?php else : ?>
		<?php
		$eraclito_dmarc_checker       = new Eraclito_DMARC_DNS_Checker();
		$eraclito_dmarc_dns_check     = $eraclito_dmarc_checker->check_all_records();
		$eraclito_dmarc_nameservers   = $eraclito_dmarc_dns_check['nameservers'];
		$eraclito_dmarc_provider_info = isset( $eraclito_dmarc_nameservers['provider_info'] ) ? $eraclito_dmarc_nameservers['provider_info'] : null;

		$eraclito_dmarc_flag_countries = array(
			'🇮🇹' => __( 'Italy', 'eraclito-dmarc-compliance' ),
			'🇺🇸' => __( 'United States', 'eraclito-dmarc-compliance' ),
			'🇫🇷' => __( 'France', 'eraclito-dmarc-compliance' ),
			'🇩🇪' => __( 'Germany', 'eraclito-dmarc-compliance' ),
			'🇧🇬' => __( 'Bulgaria', 'eraclito-dmarc-compliance' ),
			'🇷🇴' => __( 'Romania', 'eraclito-dmarc-compliance' ),
			'🌐' => __( 'International', 'eraclito-dmarc-compliance' ),
			'🌍' => __( 'Global', 'eraclito-dmarc-compliance' ),
		);
		?>

		<?php if ( ! empty( $eraclito_dmarc_nameservers['servers'] ) ) : ?>
			<div class="erdmarc-panel">
				<h2 class="erdmarc-panel-title"><?php esc_html_e( 'DNS Provider Information', 'eraclito-dmarc-compliance' ); ?></h2>
				<dl class="erdmarc-details">
					<?php if ( $eraclito_dmarc_provider_info ) : ?>
						<?php $eraclito_dmarc_country_name = ( ! empty( $eraclito_dmarc_provider_info['flag'] ) && isset( $eraclito_dmarc_flag_countries[ $eraclito_dmarc_provider_info['flag'] ] ) ) ? $eraclito_dmarc_flag_countries[ $eraclito_dmarc_provider_info['flag'] ] : ''; ?>
						<dt><?php esc_html_e( 'Provider', 'eraclito-dmarc-compliance' ); ?></dt>
						<dd>
							<strong><?php echo esc_html( $eraclito_dmarc_provider_info['name'] ); ?></strong>
						</dd>
						<?php if ( '' !== $eraclito_dmarc_country_name ) : ?>
							<dt><?php esc_html_e( 'Country', 'eraclito-dmarc-compliance' ); ?></dt>
							<dd><span title="<?php echo esc_attr( $eraclito_dmarc_country_name ); ?>"><?php echo esc_html( $eraclito_dmarc_provider_info['flag'] . ' ' . $eraclito_dmarc_country_name ); ?></span></dd>
						<?php endif; ?>
					<?php else : ?>
						<dt><?php esc_html_e( 'DNS Provider', 'eraclito-dmarc-compliance' ); ?></dt>
						<dd><?php echo esc_html( $eraclito_dmarc_nameservers['provider_name'] ); ?></dd>
					<?php endif; ?>
					<dt><?php esc_html_e( 'Nameservers', 'eraclito-dmarc-compliance' ); ?></dt>
					<dd><code><?php echo esc_html( implode( ', ', $eraclito_dmarc_nameservers['servers'] ) ); ?></code></dd>
				</dl>
				<?php if ( $eraclito_dmarc_provider_info && ! empty( $eraclito_dmarc_provider_info['dns_url'] ) ) : ?>
					<p>
						<a href="<?php echo esc_url( $eraclito_dmarc_provider_info['dns_url'] ); ?>" class="button button-primary" target="_blank" rel="noopener noreferrer">
							<span class="dashicons dashicons-external" aria-hidden="true"></span>
							<?php esc_html_e( 'Open your DNS panel', 'eraclito-dmarc-compliance' ); ?>
						</a>
					</p>
				<?php endif; ?>
			</div>
		<?php endif; ?>

		<div class="erdmarc-panel">
			<h2 class="erdmarc-panel-title"><?php esc_html_e( 'Domain Information', 'eraclito-dmarc-compliance' ); ?></h2>
			<dl class="erdmarc-details">
				<dt><?php esc_html_e( 'Domain', 'eraclito-dmarc-compliance' ); ?></dt>
				<dd><strong><?php echo esc_html( $eraclito_dmarc_suggestions['domain'] ); ?></strong></dd>
				<dt><?php esc_html_e( 'Server IP', 'eraclito-dmarc-compliance' ); ?></dt>
				<dd><code><?php echo esc_html( $eraclito_dmarc_suggestions['server_ip'] ); ?></code></dd>
			</dl>
		</div>

		<?php
		$eraclito_dmarc_records = array(
			'spf'   => array( 'data' => $eraclito_dmarc_suggestions['spf'], 'id' => 'spf-value', 'textarea' => false ),
			'dkim'  => array( 'data' => $eraclito_dmarc_suggestions['dkim'], 'id' => 'dkim-value', 'textarea' => true ),
			'dmarc' => array( 'data' => $eraclito_dmarc_suggestions['dmarc'], 'id' => 'dmarc-value', 'textarea' => false ),
		);
		$eraclito_dmarc_status_class = array(
			'missing' => array( 'erdmarc-badge--error', 'erdmarc-alert--error' ),
			'invalid' => array( 'erdmarc-badge--warn', 'erdmarc-alert--warn' ),
			'warning' => array( 'erdmarc-badge--warn', 'erdmarc-alert--warn' ),
			'ok'      => array( 'erdmarc-badge--ok', 'erdmarc-alert--ok' ),
		);
		$eraclito_dmarc_status_icon  = array(
			'missing' => 'dashicons-warning',
			'invalid' => 'dashicons-info',
			'warning' => 'dashicons-info',
			'ok'      => 'dashicons-yes-alt',
		);
		?>

		<?php foreach ( $eraclito_dmarc_records as $eraclito_dmarc_key => $eraclito_dmarc_rec ) : ?>
			<?php
			$eraclito_dmarc_d      = $eraclito_dmarc_rec['data'];
			$eraclito_dmarc_status = isset( $eraclito_dmarc_status_class[ $eraclito_dmarc_d['status'] ] ) ? $eraclito_dmarc_d['status'] : 'invalid';
			?>
			<div class="erdmarc-panel">
				<div class="erdmarc-panel-head">
					<h2 class="erdmarc-panel-title">
						<span class="dashicons <?php echo esc_attr( $eraclito_dmarc_status_icon[ $eraclito_dmarc_status ] ); ?>" aria-hidden="true"></span>
						<?php echo esc_html( $eraclito_dmarc_d['title'] ); ?>
					</h2>
					<?php if ( 'none' !== $eraclito_dmarc_d['priority'] ) : ?>
						<span class="erdmarc-badge <?php echo esc_attr( $eraclito_dmarc_status_class[ $eraclito_dmarc_status ][0] ); ?>">
							<?php echo esc_html( 'high' === $eraclito_dmarc_d['priority'] ? __( 'High Priority', 'eraclito-dmarc-compliance' ) : __( 'Medium Priority', 'eraclito-dmarc-compliance' ) ); ?>
						</span>
					<?php endif; ?>
				</div>

				<p><?php echo esc_html( $eraclito_dmarc_d['description'] ); ?></p>

				<?php if ( ! empty( $eraclito_dmarc_d['current'] ) ) : ?>
					<h3 class="erdmarc-subtitle"><?php esc_html_e( 'Current Record', 'eraclito-dmarc-compliance' ); ?></h3>
					<div class="erdmarc-dns-record"><?php echo esc_html( $eraclito_dmarc_d['current'] ); ?></div>
				<?php endif; ?>

				<?php if ( 'ok' !== $eraclito_dmarc_d['status'] ) : ?>
					<h3 class="erdmarc-subtitle"><?php esc_html_e( 'Suggested Configuration', 'eraclito-dmarc-compliance' ); ?></h3>
					<dl class="erdmarc-details">
						<dt><?php esc_html_e( 'Record Type', 'eraclito-dmarc-compliance' ); ?></dt>
						<dd><span class="erdmarc-badge erdmarc-badge--info"><?php echo esc_html( $eraclito_dmarc_d['record_type'] ); ?></span></dd>
						<dt><?php esc_html_e( 'Record Name', 'eraclito-dmarc-compliance' ); ?></dt>
						<dd>
							<code><?php echo esc_html( $eraclito_dmarc_d['record_name'] ); ?></code>
							<?php if ( 'spf' === $eraclito_dmarc_key ) : ?>
								<span class="erdmarc-muted">(<?php esc_html_e( 'or the root domain', 'eraclito-dmarc-compliance' ); ?>)</span>
							<?php endif; ?>
						</dd>
						<dt><?php esc_html_e( 'Value', 'eraclito-dmarc-compliance' ); ?></dt>
						<dd>
							<?php if ( $eraclito_dmarc_rec['textarea'] ) : ?>
								<textarea class="erdmarc-mono" id="<?php echo esc_attr( $eraclito_dmarc_rec['id'] ); ?>" rows="3" readonly><?php echo esc_textarea( $eraclito_dmarc_d['record_value'] ); ?></textarea>
							<?php else : ?>
								<div class="erdmarc-copy-row">
									<input type="text" class="erdmarc-mono" id="<?php echo esc_attr( $eraclito_dmarc_rec['id'] ); ?>" value="<?php echo esc_attr( $eraclito_dmarc_d['record_value'] ); ?>" readonly>
									<button class="button button-primary erdmarc-copy" type="button" data-clipboard-target="#<?php echo esc_attr( $eraclito_dmarc_rec['id'] ); ?>">
										<span class="dashicons dashicons-clipboard" aria-hidden="true"></span>
										<?php esc_html_e( 'Copy', 'eraclito-dmarc-compliance' ); ?>
									</button>
								</div>
							<?php endif; ?>
						</dd>
					</dl>

					<?php if ( 'dkim' === $eraclito_dmarc_key ) : ?>
						<?php if ( ! empty( $eraclito_dmarc_suggestions['generated_keys']['private'] ) ) : ?>
							<div class="erdmarc-alert erdmarc-alert--warn">
								<h3>
									<span class="dashicons dashicons-lock" aria-hidden="true"></span>
									<?php esc_html_e( 'Private Key Generated', 'eraclito-dmarc-compliance' ); ?>
								</h3>
								<p><?php esc_html_e( 'A new secure RSA (2048-bit) private key has been generated automatically. This key must be kept secret and must not be shared.', 'eraclito-dmarc-compliance' ); ?></p>
								<textarea class="erdmarc-mono" id="dkim-private-key-display" rows="4" readonly><?php echo esc_textarea( $eraclito_dmarc_suggestions['generated_keys']['private'] ); ?></textarea>
								<p>
									<button class="button button-primary erdmarc-copy save-private-key-btn" type="button" data-clipboard-target="#dkim-value">
										<span class="dashicons dashicons-clipboard" aria-hidden="true"></span>
										<?php esc_html_e( 'Copy DNS Record and Save Private Key', 'eraclito-dmarc-compliance' ); ?>
									</button>
								</p>
								<p class="description">
									<strong><?php esc_html_e( 'Note:', 'eraclito-dmarc-compliance' ); ?></strong>
									<?php esc_html_e( 'Clicking this button copies the DNS record to your clipboard and automatically saves the private key above in the plugin settings.', 'eraclito-dmarc-compliance' ); ?>
								</p>
							</div>
						<?php endif; ?>

						<?php if ( ! empty( $eraclito_dmarc_suggestions['public_key'] ) ) : ?>
							<div class="erdmarc-alert erdmarc-alert--warn">
								<h3>
									<span class="dashicons dashicons-info" aria-hidden="true"></span>
									<?php esc_html_e( 'Alternative: Public Key Only', 'eraclito-dmarc-compliance' ); ?>
								</h3>
								<p><?php esc_html_e( 'Some DNS providers only require the public key part (without v=DKIM1; k=rsa; p=). In that case, use the button below:', 'eraclito-dmarc-compliance' ); ?></p>
								<input type="text" class="erdmarc-mono" id="dkim-key-only" value="<?php echo esc_attr( $eraclito_dmarc_suggestions['public_key'] ); ?>" readonly>
								<p>
									<button class="button button-primary erdmarc-copy save-private-key-btn" type="button" data-clipboard-target="#dkim-key-only">
										<span class="dashicons dashicons-clipboard" aria-hidden="true"></span>
										<?php esc_html_e( 'Copy Key Only and Save', 'eraclito-dmarc-compliance' ); ?>
									</button>
								</p>
								<p class="description">
									<strong><?php esc_html_e( 'Note:', 'eraclito-dmarc-compliance' ); ?></strong>
									<?php esc_html_e( 'This button also saves the private key automatically in the settings.', 'eraclito-dmarc-compliance' ); ?>
								</p>
							</div>
						<?php endif; ?>
					<?php endif; ?>

					<div class="erdmarc-alert">
						<strong><?php esc_html_e( 'Action:', 'eraclito-dmarc-compliance' ); ?></strong> <?php echo esc_html( $eraclito_dmarc_d['action'] ); ?>
					</div>
				<?php else : ?>
					<div class="erdmarc-alert erdmarc-alert--ok">
						<span class="dashicons dashicons-yes" aria-hidden="true"></span>
						<strong><?php echo esc_html( $eraclito_dmarc_d['action'] ); ?></strong>
					</div>
				<?php endif; ?>
			</div>
		<?php endforeach; ?>

		<div class="erdmarc-panel">
			<h2 class="erdmarc-panel-title"><?php esc_html_e( 'Next Steps', 'eraclito-dmarc-compliance' ); ?></h2>
			<ol class="erdmarc-list">
				<li><?php esc_html_e( 'Copy the suggested record values using the "Copy" buttons', 'eraclito-dmarc-compliance' ); ?></li>
				<li><?php esc_html_e( 'Log in to your domain\'s DNS management panel', 'eraclito-dmarc-compliance' ); ?></li>
				<li><?php esc_html_e( 'Add or edit the TXT records as shown', 'eraclito-dmarc-compliance' ); ?></li>
				<li><?php esc_html_e( 'Wait for DNS propagation (15 minutes - 48 hours)', 'eraclito-dmarc-compliance' ); ?></li>
				<li>
					<?php
					printf(
						/* translators: %s: URL pagina controllo */
						wp_kses_post( __( 'Go back to the <a href="%s">DMARC Check</a> page to verify that the records were applied correctly', 'eraclito-dmarc-compliance' ) ),
						esc_url( admin_url( 'admin.php?page=eraclito-dmarc-check' ) )
					);
					?>
				</li>
				<li>
					<?php
					printf(
						/* translators: %s: URL pagina impostazioni */
						wp_kses_post( __( 'Enable DKIM signing on the <a href="%s">Settings</a> page', 'eraclito-dmarc-compliance' ) ),
						esc_url( admin_url( 'admin.php?page=eraclito-dmarc-settings#abilitazione' ) )
					);
					?>
				</li>
			</ol>
		</div>
	<?php endif; ?>
</div>

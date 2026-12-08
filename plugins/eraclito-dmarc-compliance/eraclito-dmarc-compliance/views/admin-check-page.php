<?php
/**
 * View per la pagina di controllo DMARC
 *
 * @package    Eraclito_DMARC
 * @subpackage Eraclito_DMARC/views
 */

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

$eraclito_dmarc_domain = get_option( 'eraclito_dcp_DIKIM_domain', '' );
?>

<div class="wrap erdmarc-wrap">
	<?php
	Eraclito_DMARC_Admin::render_header(
		__( 'DMARC Check', 'eraclito-dmarc-compliance' ),
		__( 'Results of the SPF, DKIM and DMARC record check for your domain.', 'eraclito-dmarc-compliance' ),
		'dashicons-yes-alt'
	);
	settings_errors( 'eraclito_dmarc_messages' );

	$eraclito_dmarc_solve_url    = admin_url( 'admin.php?page=eraclito-dmarc-suggestions' );
	$eraclito_dmarc_settings_url = admin_url( 'admin.php?page=eraclito-dmarc-settings' );
	?>

	<?php if ( strlen( $eraclito_dmarc_domain ) < 3 ) : ?>
		<div class="erdmarc-alert erdmarc-alert--error">
			<h3><?php esc_html_e( 'Warning!', 'eraclito-dmarc-compliance' ); ?></h3>
			<p><?php esc_html_e( 'Your domain cannot be analyzed.', 'eraclito-dmarc-compliance' ); ?></p>
			<p>
				<?php
				printf(
					/* translators: %s: URL della pagina impostazioni */
					wp_kses_post( __( 'Go to the <a href="%s">settings</a> page to configure your email security parameters', 'eraclito-dmarc-compliance' ) ),
					esc_url( $eraclito_dmarc_settings_url )
				);
				?>
			</p>
		</div>
	<?php else : ?>
		<?php
		// Stato di ciascun record: [ titolo, presente, ok, titolo esito, testo introduttivo, record, nota, mostra "Risolvi" ].
		$eraclito_dmarc_checks = array();

		$eraclito_dmarc_checks[] = array(
			'title'   => __( 'SPF RECORD', 'eraclito-dmarc-compliance' ),
			'present' => $eraclito_dmarc_results['spf']['present'],
			'ok'      => $eraclito_dmarc_results['spf']['present'],
			'missing' => __( 'No SPF record found', 'eraclito-dmarc-compliance' ),
			'found'   => __( 'SPF record present and correct', 'eraclito-dmarc-compliance' ),
			/* translators: %s: nome del dominio */
			'intro'   => __( 'The SPF record for the domain %s is correct:', 'eraclito-dmarc-compliance' ),
			'record'  => $eraclito_dmarc_results['spf']['record'],
			'note'    => '',
		);

		$eraclito_dmarc_checks[] = array(
			'title'   => __( 'DKIM RECORD', 'eraclito-dmarc-compliance' ),
			'present' => $eraclito_dmarc_results['dkim']['present'],
			'ok'      => $eraclito_dmarc_results['dkim']['present'] && $eraclito_dmarc_results['dkim']['valid'],
			'missing' => __( 'No DKIM record found!', 'eraclito-dmarc-compliance' ),
			'found'   => __( 'DKIM record present', 'eraclito-dmarc-compliance' ),
			/* translators: %s: nome del dominio */
			'intro'   => __( 'The DKIM record for the domain %s is present:', 'eraclito-dmarc-compliance' ),
			'record'  => $eraclito_dmarc_results['dkim']['record'],
			'note'    => $eraclito_dmarc_results['dkim']['present'] ? $eraclito_dmarc_results['dkim']['message'] : '',
		);

		$eraclito_dmarc_dmarc_note = '';
		if ( $eraclito_dmarc_results['dmarc']['present'] && $eraclito_dmarc_results['dmarc']['improvement'] ) {
			$eraclito_dmarc_dmarc_note = __( 'The p and sp fields must be present and set to reject. The rua and ruf fields must be present and contain a valid email address.', 'eraclito-dmarc-compliance' );
		}
		$eraclito_dmarc_checks[] = array(
			'title'   => __( 'DMARC RECORD', 'eraclito-dmarc-compliance' ),
			'present' => $eraclito_dmarc_results['dmarc']['present'],
			'ok'      => $eraclito_dmarc_results['dmarc']['present'] && ! $eraclito_dmarc_results['dmarc']['improvement'],
			'missing' => __( 'No DMARC record found', 'eraclito-dmarc-compliance' ),
			'found'   => $eraclito_dmarc_results['dmarc']['improvement']
				? __( 'DMARC record present but not correct', 'eraclito-dmarc-compliance' )
				: __( 'DMARC record present and correct', 'eraclito-dmarc-compliance' ),
			/* translators: %s: nome del dominio */
			'intro'   => __( 'The DMARC record for the domain %s:', 'eraclito-dmarc-compliance' ),
			'record'  => $eraclito_dmarc_results['dmarc']['record'],
			'note'    => $eraclito_dmarc_dmarc_note,
		);
		?>

		<?php foreach ( $eraclito_dmarc_checks as $eraclito_dmarc_check ) : ?>
			<?php
			if ( ! $eraclito_dmarc_check['present'] ) {
				$eraclito_dmarc_badge = array( 'erdmarc-badge--error', __( 'Missing', 'eraclito-dmarc-compliance' ) );
			} elseif ( $eraclito_dmarc_check['ok'] ) {
				$eraclito_dmarc_badge = array( 'erdmarc-badge--ok', __( 'Correct', 'eraclito-dmarc-compliance' ) );
			} else {
				$eraclito_dmarc_badge = array( 'erdmarc-badge--warn', __( 'Needs improvement', 'eraclito-dmarc-compliance' ) );
			}
			?>
			<div class="erdmarc-panel">
				<div class="erdmarc-panel-head">
					<h2 class="erdmarc-panel-title"><?php echo esc_html( $eraclito_dmarc_check['title'] ); ?></h2>
					<span class="erdmarc-badge <?php echo esc_attr( $eraclito_dmarc_badge[0] ); ?>"><?php echo esc_html( $eraclito_dmarc_badge[1] ); ?></span>
				</div>

				<?php if ( ! $eraclito_dmarc_check['present'] ) : ?>
					<div class="erdmarc-alert erdmarc-alert--error">
						<h3><?php echo esc_html( $eraclito_dmarc_check['missing'] ); ?></h3>
						<p><?php esc_html_e( 'Urgent action is needed to secure your domain', 'eraclito-dmarc-compliance' ); ?></p>
					</div>
				<?php else : ?>
					<h3 class="erdmarc-subtitle"><?php echo esc_html( $eraclito_dmarc_check['found'] ); ?></h3>
					<p>
						<?php
						printf(
							esc_html( $eraclito_dmarc_check['intro'] ),
							'<strong>' . esc_html( $eraclito_dmarc_domain ) . '</strong>'
						);
						?>
					</p>
					<div class="erdmarc-dns-record"><?php echo esc_html( $eraclito_dmarc_check['record'] ); ?></div>
					<?php if ( '' !== $eraclito_dmarc_check['note'] ) : ?>
						<p><strong><?php echo esc_html( $eraclito_dmarc_check['note'] ); ?></strong></p>
					<?php endif; ?>
				<?php endif; ?>

				<?php if ( ! $eraclito_dmarc_check['ok'] ) : ?>
					<p>
						<a href="<?php echo esc_url( $eraclito_dmarc_solve_url ); ?>" class="button button-primary">
							<span class="dashicons dashicons-admin-tools" aria-hidden="true"></span>
							<?php esc_html_e( 'Fix', 'eraclito-dmarc-compliance' ); ?>
						</a>
					</p>
				<?php endif; ?>
			</div>
		<?php endforeach; ?>

		<?php if ( $eraclito_dmarc_results['spf']['valid'] && $eraclito_dmarc_results['dkim']['valid'] && $eraclito_dmarc_results['dmarc']['valid'] ) : ?>
			<div class="erdmarc-alert erdmarc-alert--ok">
				<?php if ( get_option( 'eraclito_dcp_firma_abilitata' ) === 'true' ) : ?>
					<p><?php esc_html_e( 'Great! Your configuration is correct and signing is enabled', 'eraclito-dmarc-compliance' ); ?></p>
				<?php else : ?>
					<p>
						<?php
						printf(
							/* translators: %s: URL della pagina impostazioni con anchor */
							wp_kses_post( __( 'Great! Your configuration is correct. You can now <a href="%s">enable signing</a>.', 'eraclito-dmarc-compliance' ) ),
							esc_url( $eraclito_dmarc_settings_url . '#abilitazione' )
						);
						?>
					</p>
				<?php endif; ?>
			</div>
		<?php endif; ?>
	<?php endif; ?>
</div>

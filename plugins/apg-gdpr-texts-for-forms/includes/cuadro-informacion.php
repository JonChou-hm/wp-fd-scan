<?php
/**
 * Information box for APG GDPR texts for forms.
 *
 * Muestra enlaces de donación, redes sociales, soporte y valoración del plugin.
 *
 * @package APG_GDPR_texts_for_forms
 */

// Evita el acceso directo al archivo.
defined( 'ABSPATH' ) || exit;
?>
<div class="informacion">
	<div class="fila">
		<div class="columna">
			<p>
				<?php esc_html_e( 'If you enjoy this plugin and find it helpful, please make a donation:', 'apg-gdpr-texts-for-forms' ); ?>
			</p>
			<p><a href="<?php echo esc_url( $apg_rgpd['donacion'] ); ?>" target="_blank" title="<?php esc_attr_e( 'Make a donation by ', 'apg-gdpr-texts-for-forms' ); ?>APG"><span class="genericon genericon-cart"></span></a></p>
		</div>
		<div class="columna">
			<p>Art Project Group:</p>
			<p><a href="http://www.artprojectgroup.es" title="Art Project Group" target="_blank"><strong class="artprojectgroup">APG</strong></a></p>
		</div>
	</div>
	<div class="fila">
		<div class="columna">
			<p>
				<?php esc_html_e( 'Follow us:', 'apg-gdpr-texts-for-forms' ); ?>
			</p>
			<p><a href="https://www.facebook.com/artprojectgroup" title="<?php esc_attr_e( 'Follow us on ', 'apg-gdpr-texts-for-forms' ); ?>Facebook" target="_blank"><span class="genericon genericon-facebook-alt"></span></a> <a href="https://x.com/artprojectgroup" title="<?php esc_attr_e( 'Follow us on ', 'apg-gdpr-texts-for-forms' ); ?>X" target="_blank"><span class="genericon genericon-x"></span></a> <a href="http://es.linkedin.com/in/artprojectgroup" title="<?php esc_attr_e( 'Follow us on ', 'apg-gdpr-texts-for-forms' ); ?>LinkedIn" target="_blank"><span class="genericon genericon-linkedin"></span></a></p>
		</div>
		<div class="columna">
			<p>
				<?php esc_html_e( 'More plugins:', 'apg-gdpr-texts-for-forms' ); ?>
			</p>
			<p><a href="http://profiles.wordpress.org/artprojectgroup/" title="<?php esc_attr_e( 'More plugins on ', 'apg-gdpr-texts-for-forms' ); ?>WordPress" target="_blank"><span class="genericon genericon-wordpress"></span></a></p>
		</div>
	</div>
	<div class="fila final">
		<div class="columna">
			<p>
				<?php esc_html_e( 'Contact us:', 'apg-gdpr-texts-for-forms' ); ?>
			</p>
			<p><a href="mailto:info@artprojectgroup.es" title="<?php esc_attr_e( 'Contact us by ', 'apg-gdpr-texts-for-forms' ); ?>e-mail"><span class="genericon genericon-mail"></span></a></p>
		</div>
		<div class="columna">
			<p>
				<?php esc_html_e( 'Documentation and Support:', 'apg-gdpr-texts-for-forms' ); ?>
			</p>
			<p><a href="<?php echo esc_url( $apg_rgpd['plugin_url'] ); ?>" title="<?php echo esc_attr( $apg_rgpd['plugin'] ); ?>"><span class="genericon genericon-book"></span></a> <a href="<?php echo esc_url( $apg_rgpd['soporte'] ); ?>" title="<?php esc_attr_e( 'Support', 'apg-gdpr-texts-for-forms' ); ?>"><span class="genericon genericon-cog"></span></a></p>
		</div>
	</div>
	<div class="fila final">
		<div class="columna">
			<p>
				<?php
				// translators: %s is the plugin name (e.g., APG GDPR texts for forms).
				echo esc_html( sprintf( __( 'Please, rate %s:', 'apg-gdpr-texts-for-forms' ), $apg_rgpd['plugin'] ) );
				?>
			</p>
			<?php echo wp_kses_post( apg_rgpd_plugin( $apg_rgpd['plugin_uri'] ) ); ?> </div>
		<div class="columna final"></div>
	</div>
</div>

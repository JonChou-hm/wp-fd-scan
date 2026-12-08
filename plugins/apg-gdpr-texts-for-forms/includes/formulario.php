<?php
/**
 * Admin settings form for APG GDPR Texts for Forms.
 *
 * Renders settings fields and persists options under 'apg_rgpd'.
 *
 * @package APG_GDPR_texts_for_forms
 */

// Igual no deberías poder abrirme.
defined( 'ABSPATH' ) || exit;

global $apg_rgpd_settings;
/** @var array<string, mixed> $apg_rgpd_settings Global plugin settings cargadas desde la opción 'apg_rgpd'. */
/** @var array<string, int|string> $css_defecto Valores por defecto de las opciones de estilo. */

// Variables.
/** @var array<string, string> $textos Conjunto de textos por defecto. */
/** @var array{plugin:string, plugin_url:string} $apg_rgpd Metadatos del plugin usados en la UI de admin. */
/** @var string $comments Texto por defecto para comentarios, resuelto desde ajustes o valores por defecto. */
/** @var string $woocommerce Texto por defecto para WooCommerce, resuelto desde ajustes o valores por defecto. */
$textos         = apg_rgpd_dame_textos();
$apg_rgpd       = apg_rgpd_textos();
$comments       = ( isset( $apg_rgpd_settings['comentarios'] ) && ! empty( $apg_rgpd_settings['comentarios'] ) ? esc_attr( $apg_rgpd_settings['comentarios'] ) : esc_attr( $textos['comentarios'] ) );
$woocommerce    = ( isset( $apg_rgpd_settings['woocommerce'] ) && ! empty( $apg_rgpd_settings['woocommerce'] ) ? esc_attr( $apg_rgpd_settings['woocommerce'] ) : esc_attr( $textos['woocommerce'] ) );
$privacy_page_id = isset( $apg_rgpd_settings['privacy_page_id'] ) ? absint( $apg_rgpd_settings['privacy_page_id'] ) : 0;
$privacy_custom_url = isset( $apg_rgpd_settings['privacy_custom_url'] ) ? esc_url( $apg_rgpd_settings['privacy_custom_url'] ) : '';
$privacy_selected  = $privacy_custom_url ? 'custom' : ( $privacy_page_id ? (string) $privacy_page_id : '' );
$mostrar_textos    = isset( $apg_rgpd_settings['mostrar_textos'] ) ? (bool) $apg_rgpd_settings['mostrar_textos'] : true;

// Opciones de estilo. Un tamaño a 0 dejaría el texto invisible, así que cae en el valor por defecto.
$css_defecto         = apg_rgpd_css_por_defecto();
$css_tamano_cabecera = isset( $apg_rgpd_settings['css_tamano_cabecera'] ) ? apg_rgpd_valida_medida( $apg_rgpd_settings['css_tamano_cabecera'] ) : '';
$css_tamano_cabecera = ( 0.0 !== (float) $css_tamano_cabecera ) ? $css_tamano_cabecera : $css_defecto['css_tamano_cabecera'];
$css_tamano_texto    = isset( $apg_rgpd_settings['css_tamano_texto'] ) ? apg_rgpd_valida_medida( $apg_rgpd_settings['css_tamano_texto'] ) : '';
$css_tamano_texto    = ( 0.0 !== (float) $css_tamano_texto ) ? $css_tamano_texto : $css_defecto['css_tamano_texto'];
$css_color           = isset( $apg_rgpd_settings['css_color'] ) ? (string) sanitize_hex_color( $apg_rgpd_settings['css_color'] ) : '';
$css_separacion      = isset( $apg_rgpd_settings['css_separacion'] ) ? apg_rgpd_valida_medida( $apg_rgpd_settings['css_separacion'], 'px' ) : '';
$tab = 1;
?>
<div class="wrap woocommerce">
	<h2>
		<?php
		// translators: Plugin name.
		echo sprintf( esc_html__( 'Options for %s.', 'apg-gdpr-texts-for-forms' ), esc_html( $apg_rgpd['plugin'] ) );
		?>
	</h2>
	<h3><a href="<?php echo esc_url( $apg_rgpd['plugin_url'] ); ?>" title="Art Project Group">
		<?php echo esc_html( $apg_rgpd['plugin'] ); ?>
		</a> </h3>
	<p>
		<?php esc_html_e( 'Add the legal texts to adapt WordPress and WooCommerce to the GDPR.', 'apg-gdpr-texts-for-forms' ); ?>
	</p>
	<?php require __DIR__ . '/cuadro-informacion.php'; ?>
	<form method="post" action="options.php">
		<?php settings_fields( 'apg_rgpd_settings_group' ); ?>
		<?php // phpcs:ignore PluginCheck.CodeAnalysis.ImageFunctions.NonEnqueuedImage -- Static plugin image does not require attachment ID ?>
		<div class="cabecera"> <a href="<?php echo esc_url( $apg_rgpd['plugin_url'] ); ?>" title="<?php echo esc_attr( $apg_rgpd['plugin'] ); ?>" target="_blank"><img src="<?php echo esc_url( plugins_url( 'assets/images/cabecera.jpg', DIRECCION_apg_rgpd ) ); ?>" class="imagen" alt="<?php echo esc_attr( $apg_rgpd['plugin'] ); ?>" /></a> </div>
		<table class="form-table apg-table">
			<tbody>
				<?php if ( empty( get_the_privacy_policy_link() ) ) : ?>
				<tr valign="top">
					<th colspan="2"> <h2 class="title">
							<?php esc_html_e( 'Privacy Policy link', 'apg-gdpr-texts-for-forms' ); ?>
						</h2>
					</th>
				</tr>
				<tr valign="top">
					<th scope="row"><label for="apg_rgpd_privacy_page_id">
							<?php esc_html_e( 'Select a page', 'apg-gdpr-texts-for-forms' ); echo ":"; ?>
						</label></th>
					<td class="forminp">
						<select name="apg_rgpd[privacy_page_id]" id="apg_rgpd_privacy_page_id" class="apg-select2">
							<option value=""><?php esc_html_e( 'None', 'apg-gdpr-texts-for-forms' ); ?></option>
							<option value="custom" <?php selected( 'custom', $privacy_selected ); ?>><?php esc_html_e( 'Custom page', 'apg-gdpr-texts-for-forms' ); ?></option>
							<?php
							$paginas = get_pages( [
								'sort_order'  => 'ASC',
								'sort_column' => 'post_title',
							] );
							foreach ( $paginas as $pagina ) {
								printf(
									'<option value="%1$d"%2$s>%3$s</option>',
									absint( $pagina->ID ),
									selected( (string) $pagina->ID, $privacy_selected, false ),
									esc_html( $pagina->post_title )
								);
							}
							?>
						</select>
						<p class="description">
							<?php esc_html_e( 'Choose a page to use as the Privacy Policy link when the site setting is not available.', 'apg-gdpr-texts-for-forms' ); ?>
						</p>
					</td>
				</tr>
				<tr valign="top" class="apg-privacy-custom-url" <?php echo ( 'custom' === $privacy_selected ? '' : 'style="display:none;"' ); ?>>
					<th scope="row" class="titledesc"><label for="apg_rgpd_privacy_custom_url">
							<?php esc_html_e( 'Custom URL', 'apg-gdpr-texts-for-forms' ); echo ":"; ?>
						</label></th>
					<td class="forminp">
						<input id="apg_rgpd_privacy_custom_url" name="apg_rgpd[privacy_custom_url]" type="url" value="<?php echo esc_attr( $privacy_custom_url ); ?>" class="regular-text" tabindex="<?php echo esc_attr( $tab++ ); ?>" placeholder="<?php esc_attr_e( 'https://example.com/privacy', 'apg-gdpr-texts-for-forms' ); ?>" />
						<p class="description">
							<?php esc_html_e( 'If set, this URL has priority over the selected page.', 'apg-gdpr-texts-for-forms' ); ?>
						</p>
					</td>
				</tr>
				<?php endif; ?>
				<tr valign="top">
					<th colspan="2"><h2 class="title">
							<?php esc_html_e( 'GDPR information block', 'apg-gdpr-texts-for-forms' ); ?>
						</h2>
					</th>
				</tr>
				<tr valign="top">
					<th scope="row"><label for="apg_rgpd_mostrar_textos">
							<?php esc_html_e( 'Show information block:', 'apg-gdpr-texts-for-forms' ); ?>
						</label></th>
					<td class="forminp">
						<label>
							<input type="checkbox" id="apg_rgpd_mostrar_textos" name="apg_rgpd[mostrar_textos]" value="1" <?php checked( $mostrar_textos ); ?> tabindex="<?php echo esc_attr( $tab++ ); ?>" />
							<?php esc_html_e( 'Enable', 'apg-gdpr-texts-for-forms' ); ?>
						</label>
						<p class="description"><?php esc_html_e( 'If disabled, only the acceptance checkbox will be shown, without the GDPR information block, CSS or JavaScript.', 'apg-gdpr-texts-for-forms' ); ?></p>
					</td>
				</tr>
				<tr valign="top" class="apg-textos-row">
					<th colspan="2"> <h2 class="title">
							<?php esc_html_e( 'Title', 'apg-gdpr-texts-for-forms' ); ?>
						</h2>
					</th>
				</tr>
				<tr valign="top" class="apg-textos-row">
					<th scope="row"><label for="apg_rgpd[titulo]">
							<?php esc_html_e( 'Title', 'apg-gdpr-texts-for-forms' ); echo ":"; ?>
						</label></th>
					<td class="forminp"><input id="apg_rgpd[titulo]" name="apg_rgpd[titulo]" type="text" value="<?php echo ( isset( $apg_rgpd_settings['titulo'] ) && ! empty( $apg_rgpd_settings['titulo'] ) ? esc_attr( $apg_rgpd_settings['titulo'] ) : esc_attr(  $textos['titulo'] ) ); ?>" tabindex="<?php echo esc_attr( $tab++ ); ?>" placeholder="<?php esc_attr_e( 'Value for ', 'apg-gdpr-texts-for-forms' ); esc_attr_e( 'Title', 'apg-gdpr-texts-for-forms' ); ?>" /></td>
				</tr>
				<tr valign="top" class="apg-textos-row">
					<th scope="row" class="titledesc"><label for="apg_rgpd[conformidad]">
							<?php esc_html_e( 'Title description', 'apg-gdpr-texts-for-forms' ); echo ":"; ?>
						</label></th>
					<td class="forminp"><textarea name="apg_rgpd[conformidad]" id="apg_rgpd[conformidad]" class="large-text" rows="3" tabindex="<?php echo esc_attr( $tab++ ); ?>" placeholder="<?php esc_attr_e( 'Value for ', 'apg-gdpr-texts-for-forms' ); esc_attr_e( 'Title description', 'apg-gdpr-texts-for-forms' ); ?>"><?php echo ( isset( $apg_rgpd_settings['conformidad'] ) && ! empty( $apg_rgpd_settings['conformidad'] ) ? esc_attr( $apg_rgpd_settings['conformidad'] ) : esc_attr( $textos['conformidad'] ) ); ?></textarea></td>
				</tr>
				<tr valign="top" class="apg-textos-row">
					<th colspan="2"> <h2 class="title">
							<?php esc_html_e( 'Responsible', 'apg-gdpr-texts-for-forms' ); ?>
						</h2>
					</th>
				</tr>
				<tr valign="top" class="apg-textos-row">
					<th scope="row"><label for="apg_rgpd[responsable]">
							<?php esc_html_e( 'Label for ', 'apg-gdpr-texts-for-forms' ); esc_html_e( 'Responsible', 'apg-gdpr-texts-for-forms' ); echo ":"; ?>
						</label></th>
					<td class="forminp"><input id="apg_rgpd[responsable]" name="apg_rgpd[responsable]" type="text" value="<?php echo ( isset( $apg_rgpd_settings['responsable'] ) && ! empty( $apg_rgpd_settings['responsable'] ) ? esc_attr( $apg_rgpd_settings['responsable'] ) : esc_attr( $textos['responsable'] ) ); ?>" tabindex="<?php echo esc_attr( $tab++ ); ?>" placeholder="<?php esc_attr_e( 'Value for ', 'apg-gdpr-texts-for-forms' ); esc_attr_e( 'Responsible', 'apg-gdpr-texts-for-forms' ); ?>" /></td>
				</tr>
				<tr valign="top" class="apg-textos-row">
					<th scope="row" class="titledesc"><label for="apg_rgpd[empresa]">
							<?php esc_html_e( 'Company/Individual:', 'apg-gdpr-texts-for-forms' ); ?>
						</label></th>
					<td class="forminp"><input id="apg_rgpd[empresa]" name="apg_rgpd[empresa]" type="text" value="<?php echo ( isset( $apg_rgpd_settings['empresa'] ) && ! empty( $apg_rgpd_settings['empresa'] ) ? esc_attr( $apg_rgpd_settings['empresa'] ) : esc_attr( get_bloginfo( 'name' ) ) ); ?>" tabindex="<?php echo esc_attr( $tab++ ); ?>" placeholder="<?php esc_attr_e( 'Name of Company/Individual', 'apg-gdpr-texts-for-forms' ); ?>" /></td>
				</tr>
				<tr valign="top" class="apg-textos-row">
					<th colspan="2"> <h2 class="title">
							<?php esc_html_e( 'Treatment purposes', 'apg-gdpr-texts-for-forms' ); ?>
						</h2>
					</th>
				</tr>
				<tr valign="top" class="apg-textos-row">
					<th scope="row"><label for="apg_rgpd[fines]">
							<?php esc_html_e( 'Label for ', 'apg-gdpr-texts-for-forms' ); esc_html_e( 'Treatment purposes', 'apg-gdpr-texts-for-forms' ); echo ":"; ?>
						</label></th>
					<td class="forminp"><input id="apg_rgpd[fines]" name="apg_rgpd[fines]" type="text" value="<?php echo ( isset( $apg_rgpd_settings['fines'] ) && ! empty( $apg_rgpd_settings['fines'] ) ? esc_attr( $apg_rgpd_settings['fines'] ) : esc_attr( $textos['fines'] ) ); ?>" tabindex="<?php echo esc_attr( $tab++ ); ?>" placeholder="<?php esc_attr_e( 'Value for ', 'apg-gdpr-texts-for-forms' ); esc_attr_e( 'Treatment purposes', 'apg-gdpr-texts-for-forms' ); ?>" /></td>
				</tr>
				<?php if ( get_default_comment_status() === 'open' ) : ?>
				<tr valign="top" class="apg-textos-row">
					<th scope="row" class="titledesc"><label for="apg_rgpd[comentarios]">
							<?php esc_html_e( 'Description for ', 'apg-gdpr-texts-for-forms' ); esc_html_e( 'Treatment purposes', 'apg-gdpr-texts-for-forms' ); echo " (" . esc_attr__( 'Comments', 'apg-gdpr-texts-for-forms' ) . "):"; ?>
						</label></th>
					<td class="forminp"><textarea name="apg_rgpd[comentarios]" id="apg_rgpd[comentarios]" class="large-text" rows="3" tabindex="<?php echo esc_attr( $tab++ ); ?>" placeholder="<?php esc_attr_e( 'Value for ', 'apg-gdpr-texts-for-forms' ); esc_attr_e( 'Treatment purposes', 'apg-gdpr-texts-for-forms' ); echo " (" . esc_attr__( 'Comments', 'apg-gdpr-texts-for-forms' ) . ")"; ?>"><?php echo esc_attr( $comments ); ?></textarea></td>
				</tr>
				<?php endif; ?>
				<?php if ( class_exists( 'woocommerce' ) ) : ?>
				<tr valign="top" class="apg-textos-row">
					<th scope="row" class="titledesc"><label for="apg_rgpd[woocommerce]">
							<?php esc_html_e( 'Description for ', 'apg-gdpr-texts-for-forms' ); esc_html_e( 'Treatment purposes', 'apg-gdpr-texts-for-forms' ); echo " (WooCommerce):"; ?>
						</label></th>
					<td class="forminp"><textarea name="apg_rgpd[woocommerce]" id="apg_rgpd[woocommerce]" class="large-text" rows="3" tabindex="<?php echo esc_attr( $tab++ ); ?>" placeholder="<?php esc_attr_e( 'Value for ', 'apg-gdpr-texts-for-forms' ); esc_attr_e( 'Treatment purposes', 'apg-gdpr-texts-for-forms' ); echo " (WooCommerce)"; ?>"><?php echo esc_attr( $woocommerce ); ?></textarea></td>
				</tr>
				<?php endif; ?>
				<tr valign="top" class="apg-textos-row">
					<th scope="row" class="titledesc"><label for="apg_rgpd[contacto]">
							<?php esc_html_e( 'Description for ', 'apg-gdpr-texts-for-forms' ); esc_html_e( 'Treatment purposes', 'apg-gdpr-texts-for-forms' ); echo " (" . esc_attr__( 'Default', 'apg-gdpr-texts-for-forms' ) . "):"; ?>
						</label></th>
					<td class="forminp"><textarea name="apg_rgpd[contacto]" id="apg_rgpd[contacto]" class="large-text" rows="3" tabindex="<?php echo esc_attr( $tab++ ); ?>" placeholder="<?php esc_attr_e( 'Value for ', 'apg-gdpr-texts-for-forms' ); esc_attr_e( 'Treatment purposes', 'apg-gdpr-texts-for-forms' ); echo " (" . esc_attr__( 'Default', 'apg-gdpr-texts-for-forms' ) . ")"; ?>"><?php echo ( isset( $apg_rgpd_settings['contacto'] ) && ! empty( $apg_rgpd_settings['contacto'] ) ? esc_attr( $apg_rgpd_settings['contacto'] ) : esc_attr( $textos['contacto'] ) ); ?></textarea></td>
				</tr>
				<tr valign="top" class="apg-textos-row">
					<th colspan="2"> <h2 class="title">
							<?php esc_html_e( 'Your rights', 'apg-gdpr-texts-for-forms' ); ?>
						</h2>
					</th>
				</tr>
				<tr valign="top" class="apg-textos-row">
					<th scope="row"><label for="apg_rgpd[derechos]">
							<?php esc_html_e( 'Label for ', 'apg-gdpr-texts-for-forms' ); esc_html_e( 'Your rights', 'apg-gdpr-texts-for-forms' ); echo ":"; ?>
						</label></th>
					<td class="forminp"><input id="apg_rgpd[derechos]" name="apg_rgpd[derechos]" type="text" value="<?php echo ( isset( $apg_rgpd_settings['derechos'] ) && ! empty( $apg_rgpd_settings['derechos'] ) ? esc_attr( $apg_rgpd_settings['derechos'] ) : esc_attr( $textos['derechos'] ) ); ?>" tabindex="<?php echo esc_attr( $tab++ ); ?>" placeholder="<?php esc_attr_e( 'value for ', 'apg-gdpr-texts-for-forms' ); esc_attr_e( 'Your rights', 'apg-gdpr-texts-for-forms' ) ?>" /></td>
				</tr>
				<tr valign="top" class="apg-textos-row">
					<th scope="row" class="titledesc"><label for="apg_rgpd[acceso]">
							<?php  esc_html_e( 'Description for ', 'apg-gdpr-texts-for-forms' ); esc_html_e( 'Your rights', 'apg-gdpr-texts-for-forms' ); echo ":"; ?>
						</label></th>
					<td class="forminp"><textarea name="apg_rgpd[acceso]" id="apg_rgpd[acceso]" class="large-text" rows="3" tabindex="<?php echo esc_attr( $tab++ ); ?>" placeholder="<?php esc_attr_e( 'Value for Treatment purposes description comments', 'apg-gdpr-texts-for-forms' ); ?>"><?php echo ( isset( $apg_rgpd_settings['acceso'] ) && ! empty( $apg_rgpd_settings['acceso'] ) ? esc_textarea( $apg_rgpd_settings['acceso'] ) : esc_attr( $textos['acceso'] ) ); ?></textarea>
						<p class="description" id="apg_rgpd[acceso]-description">
							<?php
							if ( empty( get_the_privacy_policy_link() ) ) {
								if ( $privacy_custom_url || $privacy_page_id ) {
									echo wp_kses_post( esc_attr__( '<code>[privacy_policy]</code> will be automatically replaced by the link you have configured in this plugin.', 'apg-gdpr-texts-for-forms' ) );
								} else {
									/* translators: Privacy. */
									echo wp_kses_post( sprintf( html_entity_decode( esc_attr__( '<code>[privacy_policy]</code> will be automatically replaced by the link to the privacy page you set in %s or the custom page/URL configured here.', 'apg-gdpr-texts-for-forms' ) ), '<a href="' . esc_url( admin_url( 'options-privacy.php' ) ) . '">' . esc_attr__( 'Privacy', 'apg-gdpr-texts-for-forms' ) . '</a>' ) );
								}
							} else {
								/* translators: Privacy. */
								echo wp_kses_post( sprintf( html_entity_decode( esc_attr__( '<code>[privacy_policy]</code> will be automatically replaced by the link to the privacy page you have set up in %s.', 'apg-gdpr-texts-for-forms' ) ), '<a href="' . esc_url( admin_url( 'options-privacy.php' ) ) . '">' . esc_attr__( 'Privacy', 'apg-gdpr-texts-for-forms' ) . '</a>' ) );
							}
							?>
						</p></td>
				</tr>
				<?php if ( get_default_comment_status() === 'open' || class_exists( 'woocommerce' ) ) : ?>
				<tr valign="top">
					<th colspan="2"> <h2 class="title">
							<?php esc_html_e( 'Checkbox', 'apg-gdpr-texts-for-forms' ); ?>
						</h2>
					</th>
				</tr>
				<tr valign="top">
					<th scope="row"><label for="apg_rgpd[checkbox]">
							<?php esc_html_e( 'Label for ', 'apg-gdpr-texts-for-forms' ); esc_html_e( 'checkbox', 'apg-gdpr-texts-for-forms' ); echo ":"; ?>
						</label></th>
					<td class="forminp"><input id="apg_rgpd[checkbox]" name="apg_rgpd[checkbox]" type="text" value="<?php echo ( isset( $apg_rgpd_settings['checkbox'] ) && ! empty( $apg_rgpd_settings['checkbox'] ) ? esc_attr( $apg_rgpd_settings['checkbox'] ) : esc_attr( $textos['checkbox'] ) ); ?>" tabindex="<?php echo esc_attr( $tab++ ); ?>" placeholder="<?php esc_attr_e( 'value for ', 'apg-gdpr-texts-for-forms' ); esc_attr_e( 'checkbox', 'apg-gdpr-texts-for-forms' ) ?>" /></td>
				</tr>
				<tr valign="top">
					<th colspan="2"> <h2 class="title">
							<?php esc_html_e( 'Validation', 'apg-gdpr-texts-for-forms' ); ?>
						</h2>
					</th>
				</tr>
				<tr valign="top">
					<th scope="row"><label for="apg_rgpd[validacion]">
							<?php esc_html_e( 'Description for ', 'apg-gdpr-texts-for-forms' ); esc_html_e( 'validation', 'apg-gdpr-texts-for-forms' ); echo ":"; ?>
						</label></th>
					<td class="forminp"><input id="apg_rgpd[validacion]" name="apg_rgpd[validacion]" type="text" value="<?php echo ( isset( $apg_rgpd_settings['validacion'] ) && ! empty( $apg_rgpd_settings['validacion'] ) ? esc_attr( $apg_rgpd_settings['validacion'] ) : esc_attr( $textos['validacion'] ) ); ?>" tabindex="<?php echo esc_attr( $tab++ ); ?>" placeholder="<?php esc_attr_e( 'value for ', 'apg-gdpr-texts-for-forms' ); esc_attr_e( 'validation', 'apg-gdpr-texts-for-forms' ) ?>" /></td>
				</tr>
				<?php endif; ?>
				<?php if ( class_exists( 'woocommerce' ) ) : ?>
				<tr valign="top">
					<th colspan="2"> <h2 class="title">WooCommerce</h2>
					</th>
				</tr>
				<tr valign="top">
					<th scope="row"><label for="apg_rgpd[cuenta]">
							<?php esc_html_e( 'Label for ', 'apg-gdpr-texts-for-forms' ); esc_html_e( 'account deletion', 'apg-gdpr-texts-for-forms' ); echo ":"; ?>
						</label></th>
					<td class="forminp"><input id="apg_rgpd[cuenta]" name="apg_rgpd[cuenta]" type="text" value="<?php echo ( isset( $apg_rgpd_settings['cuenta'] ) && ! empty( $apg_rgpd_settings['cuenta'] ) ? esc_attr( $apg_rgpd_settings['cuenta'] ) : esc_attr( $textos['cuenta'] ) ); ?>" tabindex="<?php echo esc_attr( $tab++ ); ?>" placeholder="<?php esc_attr_e( 'value for ', 'apg-gdpr-texts-for-forms' ); esc_attr_e( 'account deletion', 'apg-gdpr-texts-for-forms' ) ?>" /></td>
				</tr>
				<tr valign="top">
					<th scope="row"><label for="apg_rgpd[seguro]">
							<?php esc_html_e( 'Description for ', 'apg-gdpr-texts-for-forms' ); esc_html_e( 'deletion confirmation', 'apg-gdpr-texts-for-forms' ); echo ":"; ?>
						</label></th>
					<td class="forminp"><textarea name="apg_rgpd[seguro]" id="apg_rgpd[seguro]" class="large-text" rows="3" tabindex="<?php echo esc_attr( $tab++ ); ?>" placeholder="<?php esc_attr_e( 'Value for ', 'apg-gdpr-texts-for-forms' ); esc_attr_e( 'deletion confirmation', 'apg-gdpr-texts-for-forms' ); ?>"><?php echo ( isset( $apg_rgpd_settings['seguro'] ) && ! empty( $apg_rgpd_settings['seguro'] ) ? esc_attr( $apg_rgpd_settings['seguro'] ) : esc_attr( $textos['seguro'] ) ); ?></textarea></td>
				</tr>
				<?php endif; ?>
				<tr valign="top" class="apg-textos-row">
					<th colspan="2"> <h2 class="title">CSS</h2>
					</th>
				</tr>
				<tr valign="top" class="apg-textos-row">
					<th scope="row"><label for="apg_rgpd[css_tamano_cabecera]">
							<?php esc_html_e( 'Header size', 'apg-gdpr-texts-for-forms' ); echo ":"; ?>
						</label></th>
					<td class="forminp"><input id="apg_rgpd[css_tamano_cabecera]" name="apg_rgpd[css_tamano_cabecera]" type="text" class="small-text" value="<?php echo esc_attr( $css_tamano_cabecera ); ?>" tabindex="<?php echo esc_attr( $tab++ ); ?>" placeholder="100%" />
						<p class="description">
							<?php esc_html_e( 'Size of the line that opens and closes the information block.', 'apg-gdpr-texts-for-forms' ); ?>
							<?php esc_html_e( 'You can use %, px, em, rem, pt, vw, vh, ch or ex. Without a unit, % is assumed.', 'apg-gdpr-texts-for-forms' ); ?>
						</p></td>
				</tr>
				<tr valign="top" class="apg-textos-row">
					<th scope="row"><label for="apg_rgpd[css_tamano_texto]">
							<?php esc_html_e( 'Information text size', 'apg-gdpr-texts-for-forms' ); echo ":"; ?>
						</label></th>
					<td class="forminp"><input id="apg_rgpd[css_tamano_texto]" name="apg_rgpd[css_tamano_texto]" type="text" class="small-text" value="<?php echo esc_attr( $css_tamano_texto ); ?>" tabindex="<?php echo esc_attr( $tab++ ); ?>" placeholder="80%" />
						<p class="description">
							<?php esc_html_e( 'Size of the text that appears once the information block is unfolded.', 'apg-gdpr-texts-for-forms' ); ?>
							<?php esc_html_e( 'You can use %, px, em, rem, pt, vw, vh, ch or ex. Without a unit, % is assumed.', 'apg-gdpr-texts-for-forms' ); ?>
						</p></td>
				</tr>
				<tr valign="top" class="apg-textos-row">
					<th scope="row"><label for="apg_rgpd[css_color]">
							<?php esc_html_e( 'Text colour', 'apg-gdpr-texts-for-forms' ); echo ":"; ?>
						</label></th>
					<td class="forminp"><input id="apg_rgpd[css_color]" name="apg_rgpd[css_color]" type="text" class="apg-color" value="<?php echo esc_attr( $css_color ); ?>" tabindex="<?php echo esc_attr( $tab++ ); ?>" placeholder="#666666" />
						<p class="description">
							<?php esc_html_e( 'Leave it empty to inherit the colour of your theme.', 'apg-gdpr-texts-for-forms' ); ?>
						</p></td>
				</tr>
				<tr valign="top" class="apg-textos-row">
					<th scope="row"><label for="apg_rgpd[css_separacion]">
							<?php esc_html_e( 'Top spacing', 'apg-gdpr-texts-for-forms' ); echo ":"; ?>
						</label></th>
					<td class="forminp"><input id="apg_rgpd[css_separacion]" name="apg_rgpd[css_separacion]" type="text" class="small-text" value="<?php echo esc_attr( $css_separacion ); ?>" tabindex="<?php echo esc_attr( $tab++ ); ?>" placeholder="16px" />
						<p class="description">
							<?php esc_html_e( 'Space between the information block and whatever is above it. Leave it empty to not add any.', 'apg-gdpr-texts-for-forms' ); ?>
							<?php esc_html_e( 'You can use px, em, rem, %, pt, vw, vh, ch or ex. Without a unit, px is assumed.', 'apg-gdpr-texts-for-forms' ); ?>
						</p></td>
				</tr>
			</tbody>
		</table>
		<div id="apg-css-info">
			<h2 class="title">
				<?php esc_html_e( 'CSS information', 'apg-gdpr-texts-for-forms' ); ?>
			</h2>
			<div class="shortcode-desciption">
				<p> <?php esc_html_e( 'This plugin injects custom CSS when adding the legal texts. With the options above, the following CSS is injected alongside the text:', 'apg-gdpr-texts-for-forms' ); ?> </p>
				<pre style="background:#f8f8f8;border:1px solid #ccc;padding:12px;max-width:250px;"><?php echo esc_textarea( apg_rgpd_dame_css() ); ?></pre>
			</div>
		</div>
		<div id="apg-shortcode-info"<?php echo $mostrar_textos ? '' : ' style="display:none;"'; ?>>
			<h2 class="title">
				<?php esc_html_e( 'Shortcode information', 'apg-gdpr-texts-for-forms' ); ?>
			</h2>
			<div class="shortcode-desciption">
				<p> <?php echo wp_kses_post( __( 'This plugin includes the shortcode <code>[apg_rgpd]</code> that allows you to display these texts in any form. You can customize it with the <em>type</em> and <em>class</em> attributes.', 'apg-gdpr-texts-for-forms' ) ); ?> </p>
				<blockquote>
					<p> <?php echo wp_kses_post( __( 'The <em>type</em> attribute can be used with these values:', 'apg-gdpr-texts-for-forms' ) ); ?> </p>
					<ol>
						<li>comments:
							<?php esc_html_e( 'to display this text', 'apg-gdpr-texts-for-forms' ); echo esc_html( " '$comments'." ); ?>
						</li>
						<li>woocommerce:
							<?php esc_html_e( 'to display this text', 'apg-gdpr-texts-for-forms' ); echo esc_html( " '$woocommerce'." ); ?>
						</li>
					</ol>
					<p> <?php echo wp_kses_post( __( 'The <em>class</em> attribute can be used to customize the appearance using custom CSS.', 'apg-gdpr-texts-for-forms' ) ); ?> </p>
					<p>
						<?php esc_html_e( 'Example of use:', 'apg-gdpr-texts-for-forms' ); ?>
						<code>[apg_rgpd type="woocommerce" class="custom_class"]</code> </p>
				</blockquote>
				<p> <?php echo wp_kses_post( __( 'Preview of the shortcode <code>[apg_rgpd]</code>:', 'apg-gdpr-texts-for-forms' ), [ 'code' => [] ] ); ?> </p>
				<?php
				$_bk = isset( $apg_rgpd_settings['mostrar_textos'] ) ? $apg_rgpd_settings['mostrar_textos'] : null;
				$apg_rgpd_settings['mostrar_textos'] = 1;
				echo wp_kses_post( apg_carga_texto_rgpd() );
				if ( null !== $_bk ) {
					$apg_rgpd_settings['mostrar_textos'] = $_bk;
				} else {
					unset( $apg_rgpd_settings['mostrar_textos'] );
				}
				apg_rgpd_enqueue_assets();
				?>
			</div>
		</div>
		<?php submit_button(); ?>
	</form>
	<?php
	/*
	 * Fuera del formulario de ajustes: es una descarga por admin-post.php, con su propio nonce, y
	 * un formulario no puede ir dentro de otro.
	 */
	?>
	<div id="apg-consentimientos">
		<h2 class="title">
			<?php esc_html_e( 'Consent log', 'apg-gdpr-texts-for-forms' ); ?>
		</h2>
		<p>
			<?php esc_html_e( 'Every acceptance given in the comments, the WooCommerce registration and the checkout is recorded with its date and time in UTC and the version of the texts that was shown. Changing the texts creates a new version, so earlier consents still say what they said when they were given.', 'apg-gdpr-texts-for-forms' ); ?>
		</p>
		<p>
			<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=apg_rgpd_exporta_consentimientos' ), 'apg_rgpd_exporta_consentimientos' ) ); ?>"><?php esc_html_e( 'Export consent log (CSV)', 'apg-gdpr-texts-for-forms' ); ?></a>
		</p>
	</div>
</div>

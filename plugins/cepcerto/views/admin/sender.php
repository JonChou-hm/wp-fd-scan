<?php
/** Sender setup view. @var array $model */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<form method="post" action="options.php" class="cepcerto-sender-form" id="cepcerto-sender-form">
	<?php settings_fields( 'cepcerto_settings_sender' ); ?><?php settings_errors( 'cepcerto_settings_sender' ); ?>
	<div class="cepcerto-sender-grid">
		<section class="cepcerto-sender-card" aria-labelledby="cepcerto-contact-title">
			<div class="cepcerto-sender-card-heading"><span class="dashicons dashicons-businessperson" aria-hidden="true"></span><div><h3 id="cepcerto-contact-title">Responsável pela loja</h3><p>Dados de identificação e contato.</p></div></div>
			<div class="cepcerto-field"><label for="cepcerto_nome_remetente">Nome completo <span>*</span></label><input name="cepcerto_nome_remetente" id="cepcerto_nome_remetente" type="text" value="<?php echo esc_attr( $model['name'] ); ?>" required autocomplete="name" /></div>
			<div class="cepcerto-field"><label for="cepcerto_cpf_cnpj_remetente">CPF ou CNPJ <span>*</span></label><input name="cepcerto_cpf_cnpj_remetente" id="cepcerto_cpf_cnpj_remetente" type="text" value="<?php echo esc_attr( $model['document'] ); ?>" required inputmode="numeric" autocomplete="off" /></div>
			<div class="cepcerto-field"><label for="cepcerto_whatsapp_remetente">WhatsApp <span>*</span></label><input name="cepcerto_whatsapp_remetente" id="cepcerto_whatsapp_remetente" type="text" value="<?php echo esc_attr( $model['whatsapp'] ); ?>" required inputmode="numeric" autocomplete="tel" /></div>
			<div class="cepcerto-field"><label for="cepcerto_email_remetente">E-mail <span>*</span></label><input name="cepcerto_email_remetente" id="cepcerto_email_remetente" type="email" value="<?php echo esc_attr( $model['email'] ); ?>" required autocomplete="email" /></div>
		</section>
		<section class="cepcerto-sender-card" aria-labelledby="cepcerto-address-title">
			<div class="cepcerto-sender-card-heading"><span class="dashicons dashicons-location-alt" aria-hidden="true"></span><div><h3 id="cepcerto-address-title">Endereço de origem</h3><p>Local de postagem e coleta dos pedidos.</p></div></div>
			<div class="cepcerto-field"><label for="cepcerto_origin_cep">CEP de origem <span>*</span></label><input name="cepcerto_origin_cep" id="cepcerto_origin_cep" type="text" value="<?php echo esc_attr( $model['postal_code'] ); ?>" required inputmode="numeric" autocomplete="postal-code" /><p class="cepcerto-field-help">Este CEP será utilizado como origem no cálculo do frete.</p><p id="cepcerto_cep_status" class="cepcerto-field-status" aria-live="polite"></p></div>
			<div class="cepcerto-field"><label for="cepcerto_logradouro_remetente">Logradouro <span>*</span></label><input name="cepcerto_logradouro_remetente" id="cepcerto_logradouro_remetente" type="text" value="<?php echo esc_attr( $model['street'] ); ?>" required autocomplete="address-line1" /></div>
			<div class="cepcerto-field-row cepcerto-field-row-address">
				<div class="cepcerto-field"><label for="cepcerto_bairro_remetente">Bairro <span>*</span></label><input name="cepcerto_bairro_remetente" id="cepcerto_bairro_remetente" type="text" value="<?php echo esc_attr( $model['neighborhood'] ); ?>" required autocomplete="address-level3" /></div>
				<div class="cepcerto-field cepcerto-field-number"><label for="cepcerto_numero_endereco_remetente">Número <span>*</span></label><input name="cepcerto_numero_endereco_remetente" id="cepcerto_numero_endereco_remetente" type="text" value="<?php echo esc_attr( $model['number'] ); ?>" required autocomplete="address-line2" /></div>
				<div class="cepcerto-field"><label for="cepcerto_complemento_remetente">Complemento <small>opcional</small></label><input name="cepcerto_complemento_remetente" id="cepcerto_complemento_remetente" type="text" value="<?php echo esc_attr( $model['complement'] ); ?>" /></div>
			</div>
			<div class="cepcerto-field-row"><div class="cepcerto-field"><label for="cepcerto_cidade_remetente">Cidade</label><input name="cepcerto_cidade_remetente" id="cepcerto_cidade_remetente" type="text" value="<?php echo esc_attr( $model['city'] ); ?>" readonly aria-readonly="true" autocomplete="address-level2" /></div><div class="cepcerto-field"><label for="cepcerto_uf_remetente">UF</label><input name="cepcerto_uf_remetente" id="cepcerto_uf_remetente" type="text" value="<?php echo esc_attr( $model['state'] ); ?>" readonly aria-readonly="true" maxlength="2" autocomplete="address-level1" /></div></div>
		</section>
	</div>
	<div class="cepcerto-sender-actions"><div><p><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span> Campos com * são obrigatórios.</p><p id="cepcerto-save-feedback" class="cepcerto-save-feedback" role="status" aria-live="polite"></p></div><?php submit_button( 'Salvar alterações', 'primary cepcerto-save-button', 'submit', false ); ?></div>
</form>

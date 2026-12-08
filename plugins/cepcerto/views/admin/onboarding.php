<?php
/** First-run basic configuration. @var array $model */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wrap cepcerto-onboarding">
	<div class="cepcerto-onboarding-brand"><img src="<?php echo esc_url( CEPCERTO_PLUGIN_URL . 'assets/logo-cepcerto.svg' ); ?>" alt="CepCerto" /></div>
	<div class="cepcerto-onboarding-card">
		<span class="cepcerto-onboarding-step">Configuração básica</span>
		<h1>Prepare sua loja para calcular fretes</h1>
		<p class="description">Para começar, informe somente o CEP de origem e escolha as transportadoras que deseja oferecer. As configurações completas estarão disponíveis no Painel central após esta etapa.</p>
		<?php settings_errors( 'cepcerto_setup' ); ?>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin.php?page=cepcerto' ) ); ?>">
			<?php wp_nonce_field( 'cepcerto_consent_action', 'cepcerto_consent_nonce' ); ?>
			<div class="cepcerto-onboarding-field">
				<label for="cepcerto-origin-cep">CEP do remetente <span>*</span></label>
				<div class="cepcerto-onboarding-cep-row">
					<div class="cepcerto-onboarding-cep-control">
						<input id="cepcerto-origin-cep" name="cepcerto_origin_cep" type="text" inputmode="numeric" autocomplete="postal-code" maxlength="9" pattern="[0-9]{5}-?[0-9]{3}" value="<?php echo esc_attr( $model['postal_code'] ); ?>" placeholder="00000-000" required />
						<small>Este será o CEP de origem usado nas cotações.</small>
					</div>
					<div id="cepcerto-onboarding-address" class="cepcerto-onboarding-address" aria-live="polite" hidden></div>
				</div>
			</div>

			<fieldset class="cepcerto-onboarding-carriers">
				<legend>Transportadoras <span>*</span></legend>
				<p>Selecione uma ou mais opções.</p>
				<div class="cepcerto-onboarding-carrier-grid">
					<?php foreach ( $model['carrier_options'] as $cepcerto_carrier_key => $cepcerto_carrier ) : ?>
						<label><input class="cepcerto-onboarding-carrier-checkbox" type="checkbox" name="cepcerto_enabled_carriers[]" value="<?php echo esc_attr( $cepcerto_carrier_key ); ?>" <?php checked( in_array( $cepcerto_carrier_key, $model['carriers'], true ) ); ?> /><span><img src="<?php echo esc_url( CEPCERTO_PLUGIN_URL . 'assets/carriers/' . $cepcerto_carrier['image'] ); ?>" alt="<?php echo esc_attr( $cepcerto_carrier['label'] ); ?>" /><small><?php echo esc_html( $cepcerto_carrier['services'] ); ?></small></span></label>
					<?php endforeach; ?>
				</div>
			</fieldset>

			<label class="cepcerto-onboarding-consent">
				<input id="cepcerto-onboarding-consent" type="checkbox" name="cepcerto_consent" value="yes" required />
				<span><?php echo wp_kses( sprintf( 'Concordo com os <a href="%s" target="_blank" rel="noopener noreferrer">Termos de Uso</a> e autorizo o registro desta instalação usando nome da loja, URL e e-mail administrativo (%s).', esc_url( 'https://cepcerto.com/termo-servico' ), esc_html( $model['email'] ) ), array( 'a' => array( 'href' => array(), 'target' => array(), 'rel' => array() ) ) ); ?></span>
			</label>

			<button id="cepcerto-onboarding-submit" type="submit" class="button button-primary button-hero" disabled>Salvar e abrir o Painel central</button>
		</form>
	</div>
</div>

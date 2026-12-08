<?php
/** Integration settings view. @var array $model */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$cepcerto_display_locations = $model['display_locations'];
$cepcerto_enabled_carriers  = $model['enabled_carriers'];
?>
<form method="post" action="options.php" class="cepcerto-settings-form cepcerto-integration-form">
	<?php settings_fields( 'cepcerto_settings' ); ?>
	<?php settings_errors( 'cepcerto_settings' ); ?>
	<input type="hidden" name="cepcerto_debug" value="1" />
	<section class="cepcerto-sender-card cepcerto-integration-card">
		<div class="cepcerto-sender-card-heading"><span class="dashicons dashicons-admin-links" aria-hidden="true"></span><div><h3>Como o frete aparecerá na sua loja</h3><p>Defina os pontos de exibição e as transportadoras oferecidas aos seus clientes.</p></div></div>
		<div class="cepcerto-integration-flow" aria-label="Como funciona a cotação">
			<div><span class="dashicons dashicons-location" aria-hidden="true"></span><strong>1. Cliente informa o CEP</strong><small>No produto, carrinho ou checkout.</small></div><span class="dashicons dashicons-arrow-right-alt2" aria-hidden="true"></span>
			<div><span class="dashicons dashicons-update" aria-hidden="true"></span><strong>2. CepCerto compara</strong><small>Consultamos apenas as transportadoras escolhidas.</small></div><span class="dashicons dashicons-arrow-right-alt2" aria-hidden="true"></span>
			<div><span class="dashicons dashicons-cart" aria-hidden="true"></span><strong>3. O cliente escolhe</strong><small>Preço e prazo aparecem no WooCommerce.</small></div>
		</div>
		<div class="cepcerto-integration-section">
			<div class="cepcerto-integration-section-title"><strong>Onde exibir o cálculo de frete</strong></div><input type="hidden" name="cepcerto_display_locations" value="" />
			<div class="cepcerto-location-grid">
				<label class="cepcerto-choice-card"><input type="checkbox" name="cepcerto_display_locations[]" value="product" <?php checked( in_array( 'product', $cepcerto_display_locations, true ) ); ?> /><span><i class="cepcerto-store-preview"><b></b><b></b><b></b></i><strong>Página do produto</strong></span></label>
				<label class="cepcerto-choice-card is-required"><input type="hidden" name="cepcerto_display_locations[]" value="checkout" /><input type="checkbox" value="checkout" checked disabled /><span><i class="cepcerto-checkout-preview"><b></b><b></b><b></b></i><strong>Carrinho e checkout</strong><em>Obrigatório</em></span></label>
			</div>
		</div>
		<div class="cepcerto-integration-section">
			<div class="cepcerto-integration-section-title"><strong>Quais transportadoras deseja oferecer?</strong><small>Marque uma ou mais. Somente as selecionadas aparecerão nas cotações.</small></div><input type="hidden" name="cepcerto_enabled_carriers" value="" />
			<div class="cepcerto-carrier-grid">
				<label class="cepcerto-carrier-card correios"><input type="checkbox" name="cepcerto_enabled_carriers[]" value="correios" <?php checked( in_array( 'correios', $cepcerto_enabled_carriers, true ) ); ?> /><span><i><img src="<?php echo esc_url( CEPCERTO_PLUGIN_URL . 'assets/carriers/correios.png' ); ?>" alt="Correios" /></i><small>PAC e SEDEX</small><em>Selecionada</em></span></label>
				<label class="cepcerto-carrier-card jadlog"><input type="checkbox" name="cepcerto_enabled_carriers[]" value="jadlog" <?php checked( in_array( 'jadlog', $cepcerto_enabled_carriers, true ) ); ?> /><span><i><img src="<?php echo esc_url( CEPCERTO_PLUGIN_URL . 'assets/carriers/jadlog.png' ); ?>" alt="Jadlog" /></i><small>Package e .Com</small><em>Selecionada</em></span></label>
				<label class="cepcerto-carrier-card loggi"><input type="checkbox" name="cepcerto_enabled_carriers[]" value="loggi" <?php checked( in_array( 'loggi', $cepcerto_enabled_carriers, true ) ); ?> /><span><i><img src="<?php echo esc_url( CEPCERTO_PLUGIN_URL . 'assets/carriers/loggi.png' ); ?>" alt="Loggi" /></i><small>Entrega Loggi</small><em>Selecionada</em></span></label>
			</div>
		</div>
	</section>
	<div class="cepcerto-sender-actions"><p><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span> Integração protegida pelo token individual da instalação.</p><?php submit_button( 'Salvar integração', 'primary', 'submit', false ); ?></div>
</form>

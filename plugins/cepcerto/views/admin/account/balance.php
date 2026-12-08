<?php
/** Balance and credit view. */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div id="cepcerto-saldo-notices"></div>
<div class="cepcerto-pix-grid">
	<section class="cepcerto-sender-card cepcerto-saldo-card">
		<div class="cepcerto-sender-card-heading"><span class="dashicons dashicons-money-alt" aria-hidden="true"></span><div><h3>Adicionar saldo para etiquetas</h3><p>Use este saldo para etiquetas e envios. O pagamento é realizado via PIX.</p></div></div>
		<div class="cepcerto-field"><label for="cepcerto_valor_credito">Valor (R$)</label><input type="text" id="cepcerto_valor_credito" placeholder="R$ 0,00" inputmode="numeric" autocomplete="off" data-min="5" data-max="5000" /><p class="description">De R$ 5,00 a R$ 5.000,00</p></div>
		<p class="cepcerto-saldo-primary-action"><button type="button" class="button button-primary" id="cepcerto-btn-credito">Gerar PIX para etiquetas</button></p>
	</section>
	<section class="cepcerto-sender-card cepcerto-pix-payment-card" id="cepcerto-credito-resultado">
		<div class="cepcerto-sender-card-heading"><span class="dashicons dashicons-smartphone" aria-hidden="true"></span><div><h3 id="cepcerto-pix-title">Pagamento via PIX</h3><p>Gere uma cobrança para visualizar o QR Code e o código de pagamento.</p></div></div>
		<div class="cepcerto-pix-empty" id="cepcerto-pix-empty"><span class="dashicons dashicons-lock" aria-hidden="true"></span><p>O QR Code será exibido aqui com segurança.</p></div>
		<div id="cepcerto-pix-section" class="cepcerto-pix-section" hidden>
			<div id="cepcerto-qrcode-container" class="cepcerto-pix-qrcode"></div>
			<div class="cepcerto-pix-copy"><label for="cepcerto_copia_cola">PIX copia e cola</label><textarea id="cepcerto_copia_cola" rows="5" readonly></textarea><button type="button" class="button" id="cepcerto-btn-copiar">Copiar código PIX</button></div>
			<div class="cepcerto-pix-timers" aria-live="polite"><span>QR Code expira em <strong id="cepcerto-pix-expiration">10:00</strong></span><span>Próxima confirmação em <strong id="cepcerto-pix-next-check">15s</strong></span></div>
		</div>
	</section>
</div>

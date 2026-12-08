<?php
/** Financial statement view. */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div id="cepcerto-saldo-notices"></div>
<div class="cepcerto-extrato-dashboard">
	<section class="cepcerto-sender-card cepcerto-extrato-filter-card">
		<div class="cepcerto-extrato-filters">
			<label>De<input type="date" id="cepcerto-extrato-date-from" /></label><label>Até<input type="date" id="cepcerto-extrato-date-to" /></label>
			<label class="cepcerto-extrato-search">Objeto ou descrição<input type="search" id="cepcerto-extrato-search" placeholder="Ex.: código, postagem ou crédito" /></label>
			<label>Tipo<select id="cepcerto-extrato-type"><option value="all">Todos</option><option value="positivo">Créditos</option><option value="negativo">Débitos</option></select></label>
			<div class="cepcerto-extrato-filter-actions"><button type="button" class="button button-primary" id="cepcerto-extrato-filter">Filtrar</button><button type="button" class="button" id="cepcerto-extrato-clear">Limpar</button><button type="button" class="button cepcerto-extrato-export" id="cepcerto-extrato-export">Exportar CSV</button></div>
		</div>
	</section>
	<div class="cepcerto-extrato-summary"><div><span>Saldo atual</span><strong id="cepcerto-extrato-current-balance">—</strong></div><div><span>Lançamentos</span><strong id="cepcerto-extrato-count">0</strong></div><div><span>Créditos</span><strong id="cepcerto-extrato-credits">R$ 0,00</strong></div><div><span>Débitos</span><strong id="cepcerto-extrato-debits">R$ 0,00</strong></div><div><span>Período</span><strong id="cepcerto-extrato-period">Período total</strong></div></div>
	<section class="cepcerto-sender-card cepcerto-extrato-table-card">
		<div class="cepcerto-table-wrap cepcerto-extrato-table-wrap"><table class="widefat" id="cepcerto-extrato-table"><thead><tr><th>Data</th><th>Descrição</th><th>Tipo</th><th>Valor</th><th>Saldo</th></tr></thead><tbody><tr><td colspan="5" class="cepcerto-extrato-empty">Carregando lançamentos…</td></tr></tbody></table></div>
		<div class="cepcerto-extrato-actions"><button type="button" class="button" id="cepcerto-extrato-reload">Recarregar</button><button type="button" class="button" id="cepcerto-extrato-load-more">Carregar mais</button><span id="cepcerto-extrato-status"></span></div>
	</section>
</div>

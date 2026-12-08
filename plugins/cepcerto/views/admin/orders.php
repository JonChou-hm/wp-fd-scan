<?php
/** Admin order list. @var array $model */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$cepcerto_orders       = $model['orders'];
$cepcerto_order_status = $model['status'];
$cepcerto_order_page   = $model['page'];
$cepcerto_order_pages  = $model['pages'];
$cepcerto_order_total  = $model['total'];
$cepcerto_order_ctrl   = $model['controller'];
?>
<div class="cepcerto-orders-layout">
	<section class="cepcerto-sender-card cepcerto-orders-filter-card">
		<div class="cepcerto-sender-card-heading"><span class="dashicons dashicons-filter" aria-hidden="true"></span><div><h3>Filtrar pedidos</h3><p>Localize os pedidos pelo status do WooCommerce.</p></div></div>
		<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="cepcerto-orders-filter-form">
			<input type="hidden" name="page" value="cepcerto" /><input type="hidden" name="tab" value="pedidos" />
			<label for="cepcerto_orders_status">Status</label><select name="status" id="cepcerto_orders_status"><option value="all" <?php selected( '' === $cepcerto_order_status ); ?>>Todos</option>
			<?php foreach ( $model['statuses'] as $cepcerto_status_key => $cepcerto_status_label ) : ?>
				<?php $cepcerto_clean_status = is_string( $cepcerto_status_key ) ? str_replace( 'wc-', '', $cepcerto_status_key ) : ''; ?>
				<option value="<?php echo esc_attr( $cepcerto_clean_status ); ?>" <?php selected( $cepcerto_clean_status, $cepcerto_order_status ); ?>><?php echo esc_html( $cepcerto_status_label ); ?></option>
			<?php endforeach; ?></select><input type="submit" class="button" value="Filtrar" />
		</form>
	</section>
	<section class="cepcerto-sender-card cepcerto-orders-results-card">
		<div class="cepcerto-sender-card-heading"><span class="dashicons dashicons-list-view" aria-hidden="true"></span><div><h3>Pedidos da loja</h3><p><?php echo esc_html( 1 === $cepcerto_order_total ? '1 pedido encontrado.' : $cepcerto_order_total . ' pedidos encontrados.' ); ?></p></div></div>
		<?php if ( empty( $cepcerto_orders ) ) : ?>
			<div class="cepcerto-empty-state"><span class="dashicons dashicons-cart" aria-hidden="true"></span><strong>Nenhum pedido encontrado</strong><p>Quando sua loja receber pedidos, eles aparecerão aqui.</p></div>
		<?php else : ?>
		<div class="cepcerto-table-wrap"><table class="widefat striped" id="cepcerto-orders-table"><thead><tr><th>Pedido</th><th>Data</th><th>Cliente</th><th>Total</th><th>Envio</th><th>Valor do frete</th><th>Etiqueta</th><th>DCE</th><th>Rastreio</th><th>Ações</th></tr></thead><tbody>
		<?php foreach ( $cepcerto_orders as $cepcerto_order ) : ?>
			<?php
			if ( ! is_object( $cepcerto_order ) || ! method_exists( $cepcerto_order, 'get_id' ) ) { continue; }
			$cepcerto_order_id = $cepcerto_order->get_id();
			$cepcerto_edit_url = method_exists( $cepcerto_order, 'get_edit_order_url' ) ? $cepcerto_order->get_edit_order_url() : get_edit_post_link( $cepcerto_order_id, '' );
			$cepcerto_date = $cepcerto_order->get_date_created();
			$cepcerto_customer = trim( $cepcerto_order->get_formatted_billing_full_name() ) ?: (string) $cepcerto_order->get_billing_email();
			$cepcerto_shipping = trim( (string) $cepcerto_order->get_shipping_method() ) ?: '-';
			$cepcerto_shipping_total = (float) $cepcerto_order->get_shipping_total() + (float) $cepcerto_order->get_shipping_tax();
			$cepcerto_label = $cepcerto_order->get_meta( '_cepcerto_etiqueta', true );
			$cepcerto_has_label = is_array( $cepcerto_label ) && ! empty( $cepcerto_label['codigoObjeto'] );
			$cepcerto_code = $cepcerto_has_label ? (string) $cepcerto_label['codigoObjeto'] : '';
			$cepcerto_dce_url = $cepcerto_has_label ? (string) ( $cepcerto_label['pdfUrlDCE'] ?? $cepcerto_label['declaracaoUrl'] ?? '' ) : '';
			$cepcerto_document = '';
			foreach ( array( '_billing_cpf', '_billing_cnpj', '_billing_cpf_cnpj', 'billing_cpf' ) as $cepcerto_document_key ) {
				$cepcerto_document = (string) $cepcerto_order->get_meta( $cepcerto_document_key, true );
				if ( '' !== trim( $cepcerto_document ) ) { break; }
			}
			$cepcerto_recipient = array(
				'name' => trim( (string) $cepcerto_order->get_shipping_first_name() . ' ' . (string) $cepcerto_order->get_shipping_last_name() ) ?: (string) $cepcerto_order->get_formatted_billing_full_name(),
				'document' => $cepcerto_document,
				'phone' => (string) $cepcerto_order->get_billing_phone(),
				'email' => (string) $cepcerto_order->get_billing_email(),
				'postcode' => (string) ( $cepcerto_order->get_shipping_postcode() ?: $cepcerto_order->get_billing_postcode() ),
				'street' => (string) ( $cepcerto_order->get_shipping_address_1() ?: $cepcerto_order->get_billing_address_1() ),
				'number' => (string) ( $cepcerto_order->get_meta( '_shipping_number', true ) ?: $cepcerto_order->get_meta( '_billing_number', true ) ),
				'complement' => (string) ( $cepcerto_order->get_shipping_address_2() ?: $cepcerto_order->get_billing_address_2() ),
				'neighborhood' => (string) ( $cepcerto_order->get_meta( '_shipping_neighborhood', true ) ?: $cepcerto_order->get_meta( '_billing_neighborhood', true ) ),
				'city' => (string) ( $cepcerto_order->get_shipping_city() ?: $cepcerto_order->get_billing_city() ),
				'state' => (string) ( $cepcerto_order->get_shipping_state() ?: $cepcerto_order->get_billing_state() ),
			);
			?>
			<tr data-order-id="<?php echo esc_attr( (string) $cepcerto_order_id ); ?>" data-freight-amount="<?php echo esc_attr( number_format( $cepcerto_shipping_total, 2, '.', '' ) ); ?>" data-refund="<?php echo esc_attr( wp_strip_all_tags( wc_price( $cepcerto_shipping_total, array( 'currency' => $cepcerto_order->get_currency() ) ) ) ); ?>" data-recipient="<?php echo esc_attr( wp_json_encode( $cepcerto_recipient ) ); ?>">
				<td><a href="<?php echo esc_url( $cepcerto_edit_url ); ?>"><strong>#<?php echo esc_html( (string) $cepcerto_order->get_order_number() ); ?></strong></a></td>
				<td><?php echo esc_html( $cepcerto_date ? $cepcerto_date->date_i18n( 'd/m/Y H:i' ) : '' ); ?></td><td><?php echo esc_html( $cepcerto_customer ); ?></td>
				<td><?php echo wp_kses_post( wc_price( $cepcerto_order->get_total(), array( 'currency' => $cepcerto_order->get_currency() ) ) ); ?></td><td><?php echo esc_html( $cepcerto_shipping ); ?></td><td class="cepcerto-col-frete"><?php echo wp_kses_post( wc_price( $cepcerto_shipping_total, array( 'currency' => $cepcerto_order->get_currency() ) ) ); ?></td>
				<td class="cepcerto-col-etiqueta"><?php if ( $cepcerto_has_label && ! empty( $cepcerto_label['pdfUrlEtiqueta'] ) ) : ?><a class="button cepcerto-order-link" href="<?php echo esc_url( $cepcerto_label['pdfUrlEtiqueta'] ); ?>" target="_blank" rel="noopener noreferrer" title="Abrir etiqueta" aria-label="Abrir etiqueta"><span class="dashicons dashicons-tag" aria-hidden="true"></span></a><?php else : ?>—<?php endif; ?></td>
				<td class="cepcerto-col-dce"><?php if ( '' !== $cepcerto_dce_url ) : ?><a class="button cepcerto-order-link" href="<?php echo esc_url( $cepcerto_dce_url ); ?>" target="_blank" rel="noopener noreferrer" title="Abrir declaração de conteúdo (DCE)" aria-label="Abrir declaração de conteúdo (DCE)"><span class="dashicons dashicons-media-document" aria-hidden="true"></span></a><?php else : ?>—<?php endif; ?></td>
				<td class="cepcerto-col-rastreio"><?php if ( $cepcerto_has_label ) : ?><a class="button cepcerto-order-link" href="<?php echo esc_url( \CEPCERTO_Api::URL_RASTREIO_ENCOMENDA . rawurlencode( $cepcerto_code ) ); ?>" target="_blank" rel="noopener noreferrer" title="Rastrear <?php echo esc_attr( $cepcerto_code ); ?>" aria-label="Rastrear encomenda"><span class="dashicons dashicons-location-alt" aria-hidden="true"></span></a><?php else : ?>—<?php endif; ?></td>
				<td class="cepcerto-col-acoes"><?php if ( $cepcerto_has_label ) : ?><button type="button" class="button cepcerto-btn-cancelar cepcerto-icon-button" data-order-id="<?php echo esc_attr( (string) $cepcerto_order_id ); ?>" data-cod-objeto="<?php echo esc_attr( $cepcerto_code ); ?>" data-refund="<?php echo esc_attr( wp_strip_all_tags( wc_price( $cepcerto_shipping_total, array( 'currency' => $cepcerto_order->get_currency() ) ) ) ); ?>" title="Cancelar etiqueta" aria-label="Cancelar etiqueta"><span class="dashicons dashicons-trash" aria-hidden="true"></span></button><?php else : ?><button type="button" class="button button-primary cepcerto-btn-gerar" data-order-id="<?php echo esc_attr( (string) $cepcerto_order_id ); ?>">Gerar Etiqueta</button><?php endif; ?></td>
			</tr>
		<?php endforeach; ?>
		</tbody></table></div>
		<?php endif; ?>
		<?php if ( 1 < $cepcerto_order_pages ) : ?>
			<?php $cepcerto_prev_url = add_query_arg( array( 'orders_page' => max( 1, $cepcerto_order_page - 1 ), 'status' => $cepcerto_order_status ?: 'all' ), $model['base_url'] ); $cepcerto_next_url = add_query_arg( array( 'orders_page' => min( $cepcerto_order_pages, $cepcerto_order_page + 1 ), 'status' => $cepcerto_order_status ?: 'all' ), $model['base_url'] ); ?>
			<div class="cepcerto-pagination"><a class="button" href="<?php echo esc_url( $cepcerto_prev_url ); ?>" <?php echo 1 >= $cepcerto_order_page ? 'aria-disabled="true" style="pointer-events:none;opacity:.6"' : ''; ?>>Anterior</a><span>Página <strong><?php echo esc_html( (string) $cepcerto_order_page ); ?></strong> de <strong><?php echo esc_html( (string) $cepcerto_order_pages ); ?></strong> (<?php echo esc_html( (string) $cepcerto_order_total ); ?> pedidos)</span><a class="button" href="<?php echo esc_url( $cepcerto_next_url ); ?>" <?php echo $cepcerto_order_pages <= $cepcerto_order_page ? 'aria-disabled="true" style="pointer-events:none;opacity:.6"' : ''; ?>>Próxima</a></div>
		<?php endif; ?>
	</section>
</div>
<div class="cepcerto-label-pix-modal" id="cepcerto-label-pix-modal" hidden aria-hidden="true">
	<div class="cepcerto-label-pix-modal__backdrop" data-label-pix-close></div>
	<div class="cepcerto-label-pix-modal__dialog" role="dialog" aria-modal="true" aria-labelledby="cepcerto-label-pix-title">
		<button type="button" class="cepcerto-order-modal__close" data-label-pix-close aria-label="Fechar">&times;</button>
		<div class="cepcerto-label-pix-modal__heading"><span class="cepcerto-order-modal__icon"><span class="dashicons dashicons-money-alt" aria-hidden="true"></span></span><div><h2 id="cepcerto-label-pix-title">Saldo insuficiente</h2><p>Faça o PIX e aguarde a confirmação. A etiqueta será gerada automaticamente.</p></div></div>
		<div class="cepcerto-label-pix-modal__body">
			<div class="cepcerto-label-pix-modal__qr" id="cepcerto-label-pix-qr"><span class="spinner is-active" aria-hidden="true"></span></div>
			<div class="cepcerto-label-pix-modal__details"><strong id="cepcerto-label-pix-amount">—</strong><label for="cepcerto-label-pix-code">PIX copia e cola</label><textarea id="cepcerto-label-pix-code" rows="4" readonly></textarea><button type="button" class="button" id="cepcerto-label-pix-copy">Copiar código PIX</button></div>
		</div>
		<div class="cepcerto-label-pix-modal__status" id="cepcerto-label-pix-status" role="status" aria-live="polite">Gerando cobrança PIX…</div>
		<div class="cepcerto-label-pix-modal__timers"><span>Expira em <strong id="cepcerto-label-pix-expiration">10:00</strong></span><span>Próxima confirmação em <strong id="cepcerto-label-pix-next">5s</strong></span></div>
	</div>
</div>
<div class="cepcerto-cancel-modal" id="cepcerto-cancel-modal" hidden aria-hidden="true">
	<div class="cepcerto-cancel-modal__backdrop" data-cancel-modal-close></div>
	<div class="cepcerto-cancel-modal__dialog" role="alertdialog" aria-modal="true" aria-labelledby="cepcerto-cancel-modal-title">
		<div class="cepcerto-cancel-modal__heading"><span class="cepcerto-cancel-modal__icon"><span class="dashicons dashicons-warning" aria-hidden="true"></span></span><h2 id="cepcerto-cancel-modal-title">Tem certeza?</h2></div>
		<div class="cepcerto-cancel-modal__message">
			<p>Ao cancelar, esta etiqueta não poderá mais ser postada.</p>
			<p>Se houver tentativa de postagem, ela será rejeitada pela transportadora.</p>
			<p>O valor de <strong id="cepcerto-cancel-refund">—</strong> será creditado no seu saldo.</p>
		</div>
		<div class="cepcerto-cancel-modal__actions"><button type="button" class="button" data-cancel-modal-close>Não</button><button type="button" class="button" id="cepcerto-cancel-confirm">Sim, cancelar</button></div>
	</div>
</div>
<div class="cepcerto-order-modal" id="cepcerto-phone-modal" hidden aria-hidden="true">
	<div class="cepcerto-order-modal__backdrop" data-phone-modal-close></div>
	<div class="cepcerto-order-modal__dialog" role="dialog" aria-modal="true" aria-labelledby="cepcerto-phone-modal-title">
		<button type="button" class="cepcerto-order-modal__close" data-phone-modal-close aria-label="Fechar">&times;</button>
		<div class="cepcerto-order-modal__icon"><span class="dashicons dashicons-id-alt" aria-hidden="true"></span></div>
		<h2 id="cepcerto-phone-modal-title">Confirmar dados do destinatário</h2>
		<p>Revise os dados obrigatórios antes de gerar a etiqueta.</p>
		<div class="cepcerto-order-modal__fields">
			<label class="span-3">Nome completo <span>*</span><input type="text" data-recipient-field="name" autocomplete="name"></label>
			<label class="span-3">CPF ou CNPJ <span>*</span><input type="text" data-recipient-field="document" inputmode="numeric" maxlength="18"></label>
			<label class="span-3">Telefone com DDD <span>*</span><input type="tel" data-recipient-field="phone" inputmode="numeric" autocomplete="tel" maxlength="16" placeholder="(11) 99999-9999"></label>
			<label class="span-3">E-mail <input type="email" data-recipient-field="email" autocomplete="email"></label>
			<label class="span-2">CEP <span>*</span><input type="text" data-recipient-field="postcode" inputmode="numeric" maxlength="9"></label>
			<label class="span-4">Logradouro <span>*</span><input type="text" data-recipient-field="street" maxlength="40"></label>
			<label class="span-2">Bairro <span>*</span><input type="text" data-recipient-field="neighborhood" maxlength="30"></label>
			<label class="span-1">Número <span>*</span><input type="text" data-recipient-field="number" maxlength="10"></label>
			<label class="span-3">Complemento <input type="text" data-recipient-field="complement" maxlength="20"></label>
			<label class="span-5">Cidade <span>*</span><input type="text" data-recipient-field="city" readonly aria-readonly="true"></label>
			<label class="span-1">UF <span>*</span><input type="text" data-recipient-field="state" maxlength="2" readonly aria-readonly="true"></label>
		</div>
		<span class="cepcerto-order-modal__hint">Os campos com * são obrigatórios.</span>
		<div class="cepcerto-order-modal__error" id="cepcerto-phone-error" role="alert"></div>
		<div class="cepcerto-order-modal__actions">
			<button type="button" class="button" data-phone-modal-close>Cancelar</button>
			<button type="button" class="button button-primary" id="cepcerto-phone-confirm">Salvar e gerar etiqueta</button>
		</div>
	</div>
</div>

<?php
/** Package presets view. @var array $model */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$cepcerto_package_notices = array(
	'deleted' => 'Embalagem excluída.', 'default' => 'Embalagem padrão atualizada.', 'created' => 'Embalagem adicionada.', 'updated' => 'Embalagem atualizada.',
	'limit' => 'O limite de 20 embalagens foi atingido.', 'invalid' => 'Revise o nome, as medidas e o peso informados.', 'last' => 'É necessário manter pelo menos uma embalagem.', 'missing' => 'Embalagem não encontrada.',
);
$cepcerto_editing = $model['editing'];
?>
<?php if ( isset( $cepcerto_package_notices[ $model['notice'] ] ) ) : ?><div class="notice <?php echo 'error' === $model['notice_type'] ? 'notice-error' : 'notice-success'; ?> is-dismissible"><p><?php echo esc_html( $cepcerto_package_notices[ $model['notice'] ] ); ?></p></div><?php endif; ?>
<div class="cepcerto-packages-layout">
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="cepcerto-package-form">
		<input type="hidden" name="action" value="cepcerto_save_package" /><input type="hidden" name="package_id" value="<?php echo esc_attr( $cepcerto_editing['id'] ); ?>" /><?php wp_nonce_field( 'cepcerto_save_package' ); ?>
		<section class="cepcerto-sender-card">
			<div class="cepcerto-sender-card-heading"><span class="dashicons dashicons-archive" aria-hidden="true"></span><div><h3><?php echo $model['is_editing'] ? 'Editar embalagem' : 'Cadastrar embalagem'; ?></h3><p>Cadastre até 20 modelos. A embalagem padrão será usada como parâmetro inicial no cálculo do frete.</p></div></div>
			<div class="cepcerto-field cepcerto-package-name"><label for="package_name">Nome da embalagem</label><input id="package_name" name="package_name" type="text" maxlength="60" required value="<?php echo esc_attr( $cepcerto_editing['name'] ); ?>" placeholder="Ex.: Caixa pequena" /></div>
			<div class="cepcerto-settings-fields">
				<div class="cepcerto-field"><label for="package_width">Largura</label><input id="package_width" name="package_width" type="text" inputmode="decimal" data-mask="dimension" data-min="15.2" data-max="100" required value="<?php echo esc_attr( $cepcerto_editing['width'] ); ?>" /><p class="description">De 15,2 a 100 cm</p></div>
				<div class="cepcerto-field"><label for="package_height">Altura</label><input id="package_height" name="package_height" type="text" inputmode="decimal" data-mask="dimension" data-min="10.5" data-max="100" required value="<?php echo esc_attr( $cepcerto_editing['height'] ); ?>" /><p class="description">De 10,5 a 100 cm</p></div>
				<div class="cepcerto-field"><label for="package_length">Comprimento</label><input id="package_length" name="package_length" type="text" inputmode="decimal" data-mask="dimension" data-min="20" data-max="100" required value="<?php echo esc_attr( $cepcerto_editing['length'] ); ?>" /><p class="description">De 20 a 100 cm</p></div>
				<div class="cepcerto-field"><label for="package_weight">Peso</label><input id="package_weight" name="package_weight" type="text" inputmode="decimal" data-mask="weight" data-min="0.01" data-max="30" required value="<?php echo esc_attr( $cepcerto_editing['weight'] ); ?>" /><p class="description">De 0,010 a 30 kg</p></div>
			</div>
			<p class="description cepcerto-package-dimensions-status" aria-live="polite">A soma máxima permitida para as três dimensões é 200 cm.</p>
			<div class="cepcerto-package-form-actions"><button type="submit" class="button button-primary" <?php disabled( $model['limit_reached'] ); ?>><?php echo $model['is_editing'] ? 'Salvar embalagem' : 'Adicionar embalagem'; ?></button><?php if ( $model['is_editing'] ) : ?><a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=cepcerto&tab=settings' ) ); ?>">Cancelar</a><?php endif; ?></div>
			<p class="cepcerto-package-save-status" aria-live="polite"></p><div class="cepcerto-package-insurance"><span class="dashicons dashicons-shield" aria-hidden="true"></span><p><strong>Seguro calculado automaticamente</strong><br>O valor declarado será o valor dos produtos da compra, respeitando o mínimo de R$ 50,00 e o máximo de R$ 35.000,00.</p></div>
			<?php if ( $model['limit_reached'] ) : ?><p class="description cepcerto-package-limit-message">Limite de 20 embalagens atingido. Edite ou exclua uma embalagem para cadastrar outra.</p><?php endif; ?>
		</section>
	</form>
	<section class="cepcerto-sender-card cepcerto-packages-list-card"><div class="cepcerto-sender-card-heading"><span class="dashicons dashicons-list-view" aria-hidden="true"></span><div><h3>Embalagens cadastradas</h3><p><span class="cepcerto-packages-count"><?php echo esc_html( count( $model['packages'] ) ); ?></span> de 20 modelos cadastrados.</p></div></div><div class="cepcerto-packages-list"><?php echo $model['list_html']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by PackageListView. ?></div></section>
</div>
<div class="cepcerto-package-modal" hidden aria-hidden="true"><div class="cepcerto-package-modal-backdrop"></div><div class="cepcerto-package-modal-dialog" role="dialog" aria-modal="true" aria-labelledby="cepcerto-package-modal-title"><span class="dashicons dashicons-warning" aria-hidden="true"></span><h3 id="cepcerto-package-modal-title">Excluir embalagem?</h3><p>A embalagem será removida permanentemente. Esta ação não pode ser desfeita.</p><div class="cepcerto-package-modal-actions"><button type="button" class="button cepcerto-package-modal-cancel">Cancelar</button><button type="button" class="button cepcerto-package-modal-confirm">Excluir embalagem</button></div></div></div>

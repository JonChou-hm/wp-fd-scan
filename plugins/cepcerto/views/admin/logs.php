<?php
/** @var array $model Sanitized log view model. */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$cepcerto_log_rows = $model['rows'];
$cepcerto_log_view = $model['view'];
?>
<div class="cepcerto-logs-layout">
	<section class="cepcerto-sender-card cepcerto-logs-controls-card">
		<div class="cepcerto-sender-card-heading">
			<span class="dashicons dashicons-admin-tools" aria-hidden="true"></span>
			<div><h3>Diagnóstico</h3><p>Consulte e exporte os eventos técnicos do plugin.</p></div>
			<span class="cepcerto-log-status is-active">Log ativo</span>
		</div>
		<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="cepcerto-logs-filter-form">
			<input type="hidden" name="page" value="cepcerto" />
			<input type="hidden" name="tab" value="logs" />
			<input type="hidden" name="view" value="<?php echo esc_attr( $cepcerto_log_view ); ?>" />
			<label for="cepcerto_logs_minutes">Exibir últimos</label>
			<div class="cepcerto-logs-minutes-field"><input type="number" min="1" max="10080" step="1" id="cepcerto_logs_minutes" name="minutes" value="<?php echo esc_attr( (string) $model['minutes'] ); ?>" /><span>minutos</span></div>
			<input type="submit" class="button" value="Aplicar" />
			<div class="cepcerto-view-switch">
				<a class="button <?php echo 'table' === $cepcerto_log_view ? 'button-primary' : ''; ?>" href="<?php echo esc_url( $model['table_url'] ); ?>">Tabela</a>
				<a class="button <?php echo 'raw' === $cepcerto_log_view ? 'button-primary' : ''; ?>" href="<?php echo esc_url( $model['raw_url'] ); ?>">Raw higienizado</a>
			</div>
			<a class="button cepcerto-download-log" href="<?php echo esc_url( $model['download_url'] ); ?>"><span class="dashicons dashicons-download" aria-hidden="true"></span> Baixar log higienizado</a>
		</form>
	</section>
	<section class="cepcerto-sender-card cepcerto-logs-results-card">
		<div class="cepcerto-sender-card-heading"><span class="dashicons dashicons-media-text" aria-hidden="true"></span><div><h3><?php echo 'raw' === $cepcerto_log_view ? 'Conteúdo bruto higienizado' : 'Eventos registrados'; ?></h3><p><?php echo esc_html( count( $cepcerto_log_rows ) . ( 1 === count( $cepcerto_log_rows ) ? ' registro no período.' : ' registros no período.' ) ); ?></p></div></div>
		<?php if ( empty( $cepcerto_log_rows ) ) : ?>
			<div class="cepcerto-empty-state"><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span><strong>Nenhum evento encontrado</strong><p>Não há registros para o período selecionado.</p></div>
		<?php elseif ( 'raw' === $cepcerto_log_view ) : ?>
			<textarea class="cepcerto-logs-raw" readonly><?php echo esc_textarea( $model['raw'] ); ?></textarea>
		<?php else : ?>
			<div class="cepcerto-table-wrap cepcerto-logs-table-wrap"><table class="widefat striped"><thead><tr><th style="width:170px">Data</th><th style="width:90px">Nível</th><th>Endpoint</th><th style="width:35%">Contexto</th></tr></thead><tbody>
			<?php foreach ( array_reverse( $cepcerto_log_rows ) as $cepcerto_log_row ) : ?>
				<?php $cepcerto_log_level = strtoupper( (string) $cepcerto_log_row['level'] ); $cepcerto_log_style = in_array( $cepcerto_log_level, array( 'ERROR', 'CRITICAL' ), true ) ? 'background:#fbeaea;' : ( 'WARNING' === $cepcerto_log_level ? 'background:#fff8e5;' : '' ); ?>
				<tr style="<?php echo esc_attr( $cepcerto_log_style ); ?>"><td><code><?php echo esc_html( $cepcerto_log_row['ts_str'] ); ?></code></td><td><strong><?php echo esc_html( $cepcerto_log_level ); ?></strong></td><td style="white-space:pre-wrap"><code><?php echo esc_html( $cepcerto_log_row['endpoint'] ?: $cepcerto_log_row['message'] ); ?></code></td><td style="white-space:pre-wrap"><code><?php echo esc_html( $cepcerto_log_row['context'] ); ?></code></td></tr>
			<?php endforeach; ?>
			</tbody></table></div>
		<?php endif; ?>
	</section>
</div>

<?php
/** Main CepCerto admin page. @var array $model */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$cepcerto_admin_tab      = $model['tab'];
$cepcerto_admin_complete = $model['setup_complete'];
?>
<div class="wrap cepcerto-admin-page">
	<div class="cepcerto-admin-header">
		<div class="cepcerto-admin-brand"><img src="<?php echo esc_url( CEPCERTO_PLUGIN_URL . 'assets/logo-cepcerto.svg' ); ?>" alt="CepCerto" /></div>
		<div id="cepcerto-header-saldo" class="cepcerto-admin-balance"><span>Saldo disponível</span><span id="cepcerto-header-saldo-value">---</span></div>
	</div>
	<h2 class="nav-tab-wrapper">
		<?php foreach ( $model['routes'] as $cepcerto_route_key => $cepcerto_route ) : ?>
			<?php $cepcerto_route_url = add_query_arg( array( 'tab' => $cepcerto_route_key ), $model['base_url'] ); $cepcerto_route_class = $cepcerto_route_key === $cepcerto_admin_tab ? 'nav-tab nav-tab-active' : 'nav-tab'; $cepcerto_route_locked = 'sender' !== $cepcerto_route_key && ! $cepcerto_admin_complete; if ( $cepcerto_route_locked ) { $cepcerto_route_class .= ' cepcerto-tab-disabled'; } ?>
			<a href="<?php echo esc_url( $cepcerto_route_url ); ?>" class="<?php echo esc_attr( $cepcerto_route_class ); ?>"<?php echo $cepcerto_route_locked ? ' aria-disabled="true" title="Preencha e salve os dados do remetente para liberar esta aba."' : ''; ?>><?php echo esc_html( $cepcerto_route['label'] ); ?></a>
		<?php endforeach; ?>
	</h2>
	<div class="cepcerto-admin-content"><?php call_user_func( $model['render'] ); ?></div>
</div>

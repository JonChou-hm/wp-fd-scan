<?php
/**
 * Arquivo de desinstalação do plugin.
 * Executado quando o usuário exclui o plugin pelo painel do WordPress.
 *
 * @package i9_Monitoramento_Cliques
 */

// Se a desinstalação não foi acionada pelo WordPress, aborta.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

( function() {
	// Limpeza de agendamento cron sempre ocorre
	wp_clear_scheduled_hook( 'i9mc_daily_cleanup' );
	wp_clear_scheduled_hook( 'smc_daily_cleanup' );

	// Verifica se o administrador configurou a exclusão definitiva dos dados
	$monitoramento_cliques_options = get_option( 'i9mc_options' );
	if ( false === $monitoramento_cliques_options || ! is_array( $monitoramento_cliques_options ) ) {
		$monitoramento_cliques_options = get_option( 'smc_options', [] );
	}
	$monitoramento_cliques_delete = ! empty( $monitoramento_cliques_options['delete_on_uninstall'] );

	if ( $monitoramento_cliques_delete ) {
		global $wpdb;

		// Remoção da tabela customizada
		$monitoramento_cliques_table = $wpdb->prefix . 'salvata_cliques';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $monitoramento_cliques_table is safely derived from $wpdb->prefix.
		$wpdb->query( "DROP TABLE IF EXISTS {$monitoramento_cliques_table}" );

		// Remoção das opções do banco de dados
		delete_option( 'i9mc_options' );
		delete_option( 'smc_options' );
		delete_option( 'i9mc_schema_version' );
		delete_option( 'smc_schema_version' );

		// Limpeza de transients do plugin
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_i9mc_%' OR option_name LIKE '_transient_timeout_i9mc_%' OR option_name LIKE '_transient_smc_%' OR option_name LIKE '_transient_timeout_smc_%'" );
	}
} )();

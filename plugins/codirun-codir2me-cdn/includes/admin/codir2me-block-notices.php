<?php
/**
 * Bloqueador simples de notices administrativos
 *
 * Remove todas as notices de outros plugins nas páginas do nosso plugin
 *
 * @package Codirun_R2_Media_Static_CDN
 * @since 1.0.0
 */

// Evitar acesso direto ao arquivo.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Bloqueia notices nas páginas do plugin
 *
 * @since 1.0.0
 * @return void
 */
function codir2me_block_external_notices() {
	// Verificar se temos permissão e se é página admin.
	if ( ! current_user_can( 'manage_options' ) || ! is_admin() ) {
		return;
	}

	// Verificar se estamos em uma página do nosso plugin.
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Apenas verificação de página, não ação
	if ( ! isset( $_GET['page'] ) ) {
		return;
	}

	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Apenas verificação de página, não ação
	$current_page = sanitize_text_field( wp_unslash( $_GET['page'] ) );

	// Se a página começar com 'codirun-codir2me-cdn', é nossa.
	if ( strpos( $current_page, 'codirun-codir2me-cdn' ) !== 0 ) {
		return;
	}

	// Remover TODAS as notices de outros plugins.
	remove_all_actions( 'admin_notices' );
	remove_all_actions( 'all_admin_notices' );
	remove_all_actions( 'network_admin_notices' );
	remove_all_actions( 'user_admin_notices' );

	// Adicionar apenas as nossas notices.
	add_action( 'admin_notices', 'codir2me_show_our_notices', 10 );
}

/**
 * Mostra apenas as notices do nosso plugin
 *
 * @since 1.0.0
 * @return void
 */
function codir2me_show_our_notices() {
	// Verificar se há mensagens específicas do nosso plugin.
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Apenas exibição de mensagens, não ação
	if ( isset( $_GET['codir2me_message'] ) ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Apenas exibição de mensagens, não ação
		$message_type = sanitize_text_field( wp_unslash( $_GET['codir2me_message'] ) );

		switch ( $message_type ) {
			case 'success':
				echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Operação realizada com sucesso!', 'codirun-codir2me-cdn' ) . '</p></div>';
				break;
			case 'error':
				echo '<div class="notice notice-error is-dismissible"><p>' . esc_html__( 'Ocorreu um erro na operação.', 'codirun-codir2me-cdn' ) . '</p></div>';
				break;
			case 'config_saved':
				echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Configurações salvas com sucesso!', 'codirun-codir2me-cdn' ) . '</p></div>';
				break;
			case 'connection_error':
				echo '<div class="notice notice-error is-dismissible"><p>' . esc_html__( 'Erro ao conectar com o R2. Verifique suas configurações.', 'codirun-codir2me-cdn' ) . '</p></div>';
				break;
		}
	}

	// Outras notices específicas do plugin.
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Apenas exibição de mensagens, não ação
	if ( isset( $_GET['files_cleared'] ) && '1' === $_GET['files_cleared'] ) {
		echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Lista de arquivos limpa com sucesso!', 'codirun-codir2me-cdn' ) . '</p></div>';
	}

	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Apenas exibição de mensagens, não ação
	if ( isset( $_GET['log_cleared'] ) && '1' === $_GET['log_cleared'] ) {
		echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Arquivo de log limpo com sucesso!', 'codirun-codir2me-cdn' ) . '</p></div>';
	}

	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Apenas exibição de mensagens, não ação
	if ( isset( $_GET['quick_delete_complete'] ) && '1' === $_GET['quick_delete_complete'] ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Apenas exibição de mensagens, não ação
		$count = isset( $_GET['count'] ) ? absint( $_GET['count'] ) : 0;
		/* translators: %d: número de arquivos excluídos */
		echo '<div class="notice notice-success is-dismissible"><p>' . sprintf( esc_html__( '%d arquivos foram excluídos do R2 com sucesso!', 'codirun-codir2me-cdn' ), absint( $count ) ) . '</p></div>';
	}
}

// Executar no momento certo.
add_action( 'admin_init', 'codir2me_block_external_notices', 1 );

<?php
/**
 * Interface de usuário para a aba de escaneamento R2 - Versão Promocional
 *
 * @package codir2me-cdn
 * @subpackage Admin
 * @since 1.0.0
 */

// Impedir acesso direto.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Classe para gerenciar a interface de usuário da aba de escaneamento R2
 * Versão promocional que direciona para a versão completa do plugin
 */
class CODIR2ME_Admin_UI_Scanner {

	/**
	 * Instância da classe de administração
	 *
	 * @var codir2me_Admin
	 */
	private $admin;

	/**
	 * Construtor
	 *
	 * @param codir2me_Admin $admin Instância da classe de administração.
	 */
	public function __construct( $admin ) {
		$this->admin = $admin;
	}

	/**
	 * Renderiza a página de escaneamento R2 promocional
	 * MÉTODO PRINCIPAL que era chamado pelo sistema
	 *
	 * @return void
	 */
	public function codir2me_render() {
		// Verificar permissões.
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Você não tem permissão para acessar esta página.', 'codirun-codir2me-cdn' ) );
		}

		// Verificar nonce para segurança.
		if ( isset( $_POST['codir2me_scanner_action'] ) ) {
			if ( ! isset( $_POST['codir2me_scanner_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['codir2me_scanner_nonce'] ) ), 'codir2me_scanner_action' ) ) {
				wp_die( esc_html__( 'Erro de segurança. Tente novamente.', 'codirun-codir2me-cdn' ) );
			}
		}

		?>
		<div class="wrap codir2me-admin-wrapper">
			<!-- Banner promocional principal -->
			<div class="codir2me-promotion-banner">
				<div class="codir2me-promotion-content">
					<div class="codir2me-promotion-icon">
						<span class="dashicons dashicons-search"></span>
					</div>
					<div class="codir2me-promotion-text">
						<h2><?php esc_html_e( 'Funcionalidade Premium: Escaneamento R2', 'codirun-codir2me-cdn' ); ?></h2>
						<p><?php esc_html_e( 'Esta funcionalidade premium permite escanear seu bucket R2 para identificar e sincronizar arquivos com o WordPress.', 'codirun-codir2me-cdn' ); ?></p>
					</div>
				</div>
			</div>

			<!-- Benefícios da versão completa -->
			<div class="codir2me-benefits-section">
				<h3><?php esc_html_e( 'Benefícios da Versão Premium:', 'codirun-codir2me-cdn' ); ?></h3>
				<div class="codir2me-benefits-grid">
					<div class="codir2me-benefit-card">
						<div class="codir2me-benefit-icon">
							<span class="dashicons dashicons-search"></span>
						</div>
						<h4><?php esc_html_e( 'Identificação de Arquivos', 'codirun-codir2me-cdn' ); ?></h4>
						<p><?php esc_html_e( 'Identifique arquivos no R2 que não estão registrados no WordPress', 'codirun-codir2me-cdn' ); ?></p>
					</div>

					<div class="codir2me-benefit-card">
						<div class="codir2me-benefit-icon">
							<span class="dashicons dashicons-update"></span>
						</div>
						<h4><?php esc_html_e( 'Sincronização Automática', 'codirun-codir2me-cdn' ); ?></h4>
						<p><?php esc_html_e( 'Sincronize automaticamente arquivos entre as plataformas', 'codirun-codir2me-cdn' ); ?></p>
					</div>

					<div class="codir2me-benefit-card">
						<div class="codir2me-benefit-icon">
							<span class="dashicons dashicons-admin-tools"></span>
						</div>
						<h4><?php esc_html_e( 'Correção de Inconsistências', 'codirun-codir2me-cdn' ); ?></h4>
						<p><?php esc_html_e( 'Corrija inconsistências entre o WordPress e o R2', 'codirun-codir2me-cdn' ); ?></p>
					</div>

					<div class="codir2me-benefit-card">
						<div class="codir2me-benefit-icon">
							<span class="dashicons dashicons-download"></span>
						</div>
						<h4><?php esc_html_e( 'Importação de Arquivos', 'codirun-codir2me-cdn' ); ?></h4>
						<p><?php esc_html_e( 'Importe arquivos existentes no R2 para o WordPress', 'codirun-codir2me-cdn' ); ?></p>
					</div>
				</div>
			</div>

			<!-- Seção de call to action -->
			<div class="codir2me-cta-section">
				<h3><?php esc_html_e( 'Obtenha Acesso Completo', 'codirun-codir2me-cdn' ); ?></h3>
				<p><?php esc_html_e( 'Tenha controle total sobre a sincronização entre WordPress e R2 com escaneamento inteligente.', 'codirun-codir2me-cdn' ); ?></p>
				<a href="https://codirun.com/plugin/r2cdn" class="button button-primary button-hero" target="_blank">
					<?php esc_html_e( 'Adquirir Versão Completa', 'codirun-codir2me-cdn' ); ?>
				</a>
			</div>
		</div>
		<?php
	}
}